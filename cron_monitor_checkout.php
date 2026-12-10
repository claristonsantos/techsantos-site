<?php
declare(strict_types=1);

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/promo_black_friday.php';

const MONITOR_TEST_EMAIL = 'monitor.checkout@techsantos.com.br';
const MONITOR_ALERT_TO = 'claristonsantos@hotmail.com';
// CPF matematicamente valido reservado ao teste sintetico. O pedido criado
// pelo monitor e removido ao final da execucao e nunca vira matricula.
const MONITOR_TEST_CPF = '52998224725';

/**
 * Simula uma compra real de ponta a ponta (abre a página, extrai o token
 * CSRF, envia o formulário) e confere se o resultado é o esperado: um
 * redirecionamento real pro Mercado Pago. Detecta tanto "a página não
 * carrega" quanto bugs mais sutis como o de hoje (sessão iniciada tarde
 * demais, quebrando o CSRF em todo POST) — algo que só aparece numa compra
 * de verdade, não num simples "a página abre".
 */
function checar_checkout(string $pagina, ?string $metodo = null): array
{
    $jar = tempnam(sys_get_temp_dir(), 'ts_monitor_');
    $baseOpts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADER => true,
    ];

    // O CDN da Hostinger (hcdn) às vezes responde 307 apontando pra própria URL;
    // o navegador segue sozinho, então o monitor também segue.
    $ch = curl_init('https://techsantos.com.br/' . $pagina);
    curl_setopt_array($ch, $baseOpts + [CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3]);
    $getResponse = curl_exec($ch);
    $getError = curl_error($ch);
    curl_close($ch);

    if ($getResponse === false) {
        @unlink($jar);
        return [false, "GET em {$pagina} falhou: {$getError}"];
    }

    if (!preg_match('/name="csrf" value="([^"]+)"/', $getResponse, $m)) {
        @unlink($jar);
        return [false, 'Formulário de checkout não apareceu na página (sem campo csrf) — provavelmente o preço/curso não foi encontrado.'];
    }
    $token = $m[1];

    $campos = [
        'csrf' => $token,
        'nome' => 'Monitor Automatico',
        'email' => MONITOR_TEST_EMAIL,
        'cpf' => MONITOR_TEST_CPF,
        'telefone' => '64999999999',
    ];
    if ($metodo !== null) $campos['metodo'] = $metodo;
    $postFields = http_build_query($campos);

    $ch = curl_init('https://techsantos.com.br/' . $pagina);
    curl_setopt_array($ch, $baseOpts + [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    $postResponse = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $postError = curl_error($ch);
    curl_close($ch);
    @unlink($jar);

    if ($postResponse === false) {
        return [false, "POST em {$pagina} falhou: {$postError}"];
    }

    // Cartão: o POST volta com redirect pro Mercado Pago. Pix: volta com
    // redirect pra /pix.php (o QR é gerado no próprio site).
    $esperado = $metodo === 'pix' ? '/pix.php' : 'mercadopago.com.br';
    if ($httpCode !== 302 || !preg_match('/Location:\s*(\S+)/i', $postResponse, $loc) || !str_contains($loc[1], $esperado)) {
        $trecho = strip_tags(substr($postResponse, 0, 500));
        return [false, "Checkout" . ($metodo === 'pix' ? ' Pix' : '') . " não redirecionou para {$esperado} (HTTP {$httpCode}). O formulário pode ter rejeitado algum campo ou a criação do pagamento pode ter falhado. Resposta: " . trim($trecho)];
    }

    return [true, 'ok'];
}

// Até 3 tentativas: um 307 avulso do CDN no POST (ou uma falha de rede passageira)
// não é checkout quebrado. Só alerta se falhar as 3 vezes.
$comboAtivo = bf_ativa();
$paginas = ['comprar.php'];
if ($comboAtivo) $paginas[] = 'combo-natal.php'; // oferta encerrada: a página redireciona, não há o que testar

// A rota Pix cria um Pix real no Mercado Pago: testa só uma vez por dia (9h BRT).
$horaBrt = (int)(new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo')))->format('G');

$falhas = [];
foreach ($paginas as $pagina) {
    // No combo, testa as duas rotas: cartão (sem metodo) e Pix (metodo=pix).
    $metodos = ($pagina === 'combo-natal.php' && $horaBrt === 9) ? [null, 'pix'] : [null];
    foreach ($metodos as $metodo) {
        $chave = $metodo === 'pix' ? $pagina . ' (Pix)' : $pagina;
        for ($tentativa = 1; $tentativa <= 3; $tentativa++) {
            [$ok, $detalhe] = checar_checkout($pagina, $metodo);
            if ($ok) break;
            if ($tentativa < 3) sleep(10);
        }
        if (!$ok) $falhas[$chave] = $detalhe;
    }
}

// O teste bem-sucedido cria um pedido real (e chama a API de produção do
// Mercado Pago) — limpa esse rastro de teste a cada execução.
$pdo = db();

// A rota Pix cria um pagamento Pix de verdade no Mercado Pago (pendente, expira
// em 1 dia) e ele aparecia no painel/app do MP a cada hora. Cancela esses
// pagamentos de teste antes de apagar os pedidos.
$stmt = $pdo->prepare('SELECT mercadopago_payment_id FROM pedidos WHERE email = ? AND mercadopago_payment_id IS NOT NULL');
$stmt->execute([MONITOR_TEST_EMAIL]);
foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $paymentId) {
    $paymentId = (string)$paymentId;
    if (!ctype_digit($paymentId)) continue;
    $ch = curl_init('https://api.mercadopago.com/v1/payments/' . $paymentId);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS => json_encode(['status' => 'cancelled']),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN,
            'Content-Type: application/json',
        ],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) {
        echo date('Y-m-d H:i:s') . " - aviso: não cancelou o Pix de teste {$paymentId} (HTTP {$code})\n";
    }
}

$pdo->prepare('DELETE FROM pedidos WHERE email = ?')->execute([MONITOR_TEST_EMAIL]);

if (!$falhas) {
    $testados = $paginas;
    if ($comboAtivo && $horaBrt === 9) $testados[] = 'combo-natal.php (Pix)';
    echo date('Y-m-d H:i:s') . " - checkout ok (" . implode(', ', $testados) . ")\n";
    exit;
}

$nomes = implode(', ', array_keys($falhas));
$detalhe = '';
foreach ($falhas as $pagina => $texto) $detalhe .= "{$pagina}: {$texto}\n";

echo date('Y-m-d H:i:s') . " - FALHA: {$detalhe}";

$html = '<p style="font-family:Arial,sans-serif; font-size:15px;">'
    . '<strong>O checkout parou de funcionar (' . htmlspecialchars($nomes, ENT_QUOTES) . ').</strong></p>'
    . '<p style="font-family:Arial,sans-serif; font-size:14px; color:#48546A;">' . nl2br(htmlspecialchars($detalhe, ENT_QUOTES)) . '</p>'
    . '<p style="font-family:Arial,sans-serif; font-size:13px; color:#7C8798;">Detectado automaticamente em ' . date('d/m/Y H:i:s') . '. Enquanto isso, quem tenta comprar por essa página não consegue pagar.</p>';
$text = "O checkout parou de funcionar ({$nomes}).\n\n{$detalhe}\nDetectado automaticamente em " . date('d/m/Y H:i:s') . '. Enquanto isso, quem tenta comprar por essa página não consegue pagar.';

send_html_email(MONITOR_ALERT_TO, '[URGENTE] Checkout quebrado — techsantos.com.br', $html, $text);
