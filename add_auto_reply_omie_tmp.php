<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
if (!hash_equals(SETUP_KEY, (string)($_GET['key'] ?? ''))) { http_response_code(403); exit('Forbidden.'); }
// Uso único (09/12/2026, aprovado pelo dono): regra de auto-resposta OMIE para o Reel "Painel da Semana #1".
header('Content-Type: text/plain; charset=utf-8');
@unlink(__FILE__);
$pdo = db();
$msg = "Oi! Aqui está o template de Power BI para Omie ERP: https://go.hotmart.com/M108684943N?dp=1 — R\$ 147, licença para 1 empresa, 30 dias de garantia pela Hotmart. Só precisa do Power BI Desktop (gratuito) e vem com manual passo a passo. Se travar na instalação, me chama aqui.";
$ex = $pdo->prepare('SELECT id FROM social_auto_reply_rules WHERE palavra_chave = ?');
$ex->execute(['OMIE']);
$id = $ex->fetchColumn();
if ($id) {
    $pdo->prepare('UPDATE social_auto_reply_rules SET mensagem = ?, ativo = 1, prioridade = 5 WHERE id = ?')->execute([$msg, $id]);
    echo "regra OMIE atualizada (id $id)\n";
} else {
    $pdo->prepare('INSERT INTO social_auto_reply_rules (palavra_chave, mensagem, ativo, prioridade) VALUES (?, ?, 1, 5)')->execute(['OMIE', $msg]);
    echo "regra OMIE criada (id " . $pdo->lastInsertId() . ")\n";
}
echo "regras ativas (prioridade, id, palavra):\n";
foreach ($pdo->query('SELECT id, palavra_chave, prioridade FROM social_auto_reply_rules WHERE ativo = 1 ORDER BY prioridade, id') as $r) {
    echo "  {$r['prioridade']} #{$r['id']} {$r['palavra_chave']}\n";
}
