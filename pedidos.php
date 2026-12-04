<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/lead_pipeline.php';
require_once __DIR__ . '/matriculas.php';
require_once __DIR__ . '/promo_combo.php';
require_once __DIR__ . '/promo_black_friday.php';

/**
 * Guarda de onde veio a venda (src/sck/utm/afiliado/parcelas) informado pelas
 * plataformas (Hotmart, Kiwify) no webhook. Cria a coluna pedidos.origem_venda
 * na primeira vez. Nunca derruba o webhook: erro aqui só vai pro log.
 */
function pedido_registrar_origem(PDO $pdo, int $pedidoId, array $partes): void
{
    $partes = array_filter(array_map(fn($v) => trim((string)$v), $partes), fn($v) => $v !== '');
    if ($pedidoId <= 0 || !$partes) return;
    $texto = implode(' ', array_map(fn($k, $v) => $k . '=' . $v, array_keys($partes), $partes));
    try {
        if (!$pdo->query("SHOW COLUMNS FROM pedidos LIKE 'origem_venda'")->fetch()) {
            $pdo->exec('ALTER TABLE pedidos ADD COLUMN origem_venda VARCHAR(255) NULL');
        }
        $pdo->prepare('UPDATE pedidos SET origem_venda = ? WHERE id = ?')->execute([mb_substr($texto, 0, 255), $pedidoId]);
    } catch (Throwable $e) {
        error_log('pedido_registrar_origem #' . $pedidoId . ': ' . $e->getMessage());
    }
}

function marcar_pedido_pago(int $pedidoId, ?string $cpfDoPagamento = null, ?string $paymentId = null): array
{
    $pdo = db(); $senhaGerada = null; $pedido = null; $alunoId = null; $bonusId = null; $comboIds = [];
    // Fora da transação: CREATE TABLE faria commit implícito no MySQL.
    matriculas_ensure_schema($pdo);
    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('SELECT * FROM pedidos WHERE id = ? FOR UPDATE');
        $stmt->execute([$pedidoId]); $pedido = $stmt->fetch();
        if (!$pedido) throw new RuntimeException('Pedido não encontrado: ' . $pedidoId);
        if ($pedido['status'] === 'pago') {
            if ($paymentId !== null && empty($pedido['mercadopago_payment_id'])) {
                $pdo->prepare('UPDATE pedidos SET mercadopago_payment_id = ?, webhook_processado_em = NOW() WHERE id = ?')->execute([$paymentId, $pedidoId]);
            }
            $pdo->commit();
            try { lead_pipeline_mark_purchase($pdo, (string)$pedido['telefone']); }
            catch (Throwable $pipelineError) { error_log('Pipeline lead pedido ' . $pedidoId . ': ' . $pipelineError->getMessage()); }
            return ['status'=>'ja_processado','pedido_id'=>$pedidoId,'aluno_id'=>(int)$pedido['aluno_id']];
        }
        $cpf = preg_replace('/\D/', '', (string)($pedido['cpf'] ?: ($cpfDoPagamento ?? ''))) ?: null;
        if ($cpf !== ($pedido['cpf'] ?: null)) $pdo->prepare('UPDATE pedidos SET cpf = ? WHERE id = ?')->execute([$cpf, $pedidoId]);
        $dup = $pdo->prepare("SELECT id, email FROM alunos WHERE email = ? OR (cpf IS NOT NULL AND cpf != '' AND cpf = ?)");
        $dup->execute([$pedido['email'], $cpf]); $existing = $dup->fetch();
        if ($existing) {
            $alunoId = (int)$existing['id'];
            // Não sobrescreve mais o curso principal: quem já tem um curso e
            // compra outro ganha uma matrícula nova e mantém o acesso antigo.
            $pdo->prepare("UPDATE alunos SET curso_id = COALESCE(curso_id, ?), ativo = 1, cpf = IF(cpf IS NULL OR cpf = '', ?, cpf) WHERE id = ?")->execute([$pedido['curso_id'], $cpf, $alunoId]);
        } else {
            $senhaGerada = bin2hex(random_bytes(5));
            $pdo->prepare('INSERT INTO alunos (nome,email,cpf,senha_hash,curso_id,senha_temporaria) VALUES (?,?,?,?,?,1)')->execute([$pedido['nome'],$pedido['email'],$cpf,password_hash($senhaGerada,PASSWORD_DEFAULT),$pedido['curso_id']]);
            $alunoId = (int)$pdo->lastInsertId();
        }
        matricular($pdo, $alunoId, (int)$pedido['curso_id']);
        $bonusId = promo_combo_aplicar($pdo, $pedido, $alunoId);
        $comboIds = bf_aplicar($pdo, $pedido, $alunoId);
        $pdo->prepare("UPDATE pedidos SET status='pago', aluno_id=?, mercadopago_payment_id=COALESCE(?,mercadopago_payment_id), webhook_processado_em=NOW(), webhook_ultimo_erro=NULL, atualizado_em=NOW() WHERE id=?")->execute([$alunoId,$paymentId,$pedidoId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        try { $pdo->prepare('UPDATE pedidos SET webhook_ultimo_erro=?, atualizado_em=NOW() WHERE id=?')->execute([mb_substr($e->getMessage(),0,1000),$pedidoId]); } catch (Throwable $ignored) {}
        throw $e;
    }
    try { lead_pipeline_mark_purchase($pdo, (string)$pedido['telefone']); }
    catch (Throwable $pipelineError) { error_log('Pipeline lead pedido ' . $pedidoId . ': ' . $pipelineError->getMessage()); }
    $cursoStmt=$pdo->prepare('SELECT nome, slug FROM cursos WHERE id=?'); $cursoStmt->execute([$pedido['curso_id']]);
    $cursoRow=$cursoStmt->fetch() ?: [];
    $cursoNome=$cursoRow['nome'] ?? 'Power BI Completo';
    $cursoSlug=(string)($cursoRow['slug'] ?? 'power-bi');
    if ($bonusId !== null) $cursoNome .= ' + curso de Excel (bônus Mês dos Professores)';
    if ($comboIds) { $cursoNome = BF_NOME; $cursoSlug = 'combo'; }
    $curso = ['nome'=>$cursoNome,'slug'=>$cursoSlug];
    // Conta nova recebe login e senha; quem já era aluno recebe o aviso de liberação, sem trocar a senha.
    $ok = $senhaGerada !== null
        ? send_enrollment_email($pedido['email'],$pedido['nome'],$senhaGerada,$curso)
        : send_access_released_email($pedido['email'],$pedido['nome'],$curso);
    $pdo->prepare("UPDATE pedidos SET email_status=?, email_tentativas=email_tentativas+1, email_enviado_em=IF(?,NOW(),email_enviado_em), email_ultimo_erro=? WHERE id=?")->execute([$ok?'enviado':'falha',$ok?1:0,$ok?null:'SMTP não confirmou o envio',$pedidoId]);
    try {
        $outraConta = !empty($existing['email']) && strcasecmp((string)$existing['email'], (string)$pedido['email']) !== 0 ? (string)$existing['email'] : null;
        send_sale_notice_email($pedido, $cursoNome, $senhaGerada !== null, $ok, $outraConta);
    } catch (Throwable $noticeError) { error_log('Aviso de venda pedido ' . $pedidoId . ': ' . $noticeError->getMessage()); }
    return ['status'=>'processado','pedido_id'=>$pedidoId,'aluno_id'=>$alunoId,'email_enviado'=>$ok];
}

function reenviar_acesso_pedido(int $pedidoId): bool
{
    $pdo=db(); $stmt=$pdo->prepare("SELECT p.*,c.nome AS curso_nome,c.slug AS curso_slug FROM pedidos p JOIN cursos c ON c.id=p.curso_id WHERE p.id=? AND p.status='pago' LIMIT 1");
    $stmt->execute([$pedidoId]); $pedido=$stmt->fetch();
    if (!$pedido || empty($pedido['aluno_id'])) return false;
    $senha=bin2hex(random_bytes(5));
    $curso = bf_pedido_e_combo($pedido) ? ['nome'=>BF_NOME,'slug'=>'combo'] : ['nome'=>$pedido['curso_nome'],'slug'=>$pedido['curso_slug']];
    $ok=send_enrollment_email($pedido['email'],$pedido['nome'],$senha,$curso);
    if($ok){
        $pdo->prepare('UPDATE alunos SET senha_hash=?, senha_temporaria=1, ativo=1 WHERE id=?')->execute([password_hash($senha,PASSWORD_DEFAULT),$pedido['aluno_id']]);
    }
    $pdo->prepare("UPDATE pedidos SET email_status=?, email_tentativas=email_tentativas+1, email_enviado_em=IF(?,NOW(),email_enviado_em), email_ultimo_erro=? WHERE id=?")->execute([$ok?'enviado':'falha',$ok?1:0,$ok?null:'SMTP não confirmou o reenvio',$pedidoId]);
    return $ok;
}
