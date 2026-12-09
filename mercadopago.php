<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

/**
 * Creates a Mercado Pago Checkout Pro preference.
 * Returns ['id' => string, 'checkout_url' => string] on success, or null on failure.
 */
function mercadopago_create_preference(array $pedido, array $curso, string $backUrl, string $notificationUrl): ?array
{
    $payer = [
        'name' => $pedido['nome'],
        'email' => $pedido['email'],
    ];
    if (!empty($pedido['cpf'])) {
        // CPF é opcional no nosso formulário — se não coletamos, o Mercado
        // Pago pede dentro do próprio checkout dele.
        $payer['identification'] = [
            'type' => 'CPF',
            'number' => $pedido['cpf'],
        ];
    }

    $body = [
        'items' => [
            [
                'title' => $curso['nome'],
                'quantity' => 1,
                'unit_price' => round($pedido['valor_centavos'] / 100, 2),
                'currency_id' => 'BRL',
            ],
        ],
        'payer' => $payer,
        'back_urls' => [
            'success' => $backUrl,
            'failure' => $backUrl,
            'pending' => $backUrl,
        ],
        'auto_return' => 'approved',
        'external_reference' => 'PEDIDO-' . $pedido['id'],
        'notification_url' => $notificationUrl,
        'payment_methods' => [
            // Boleto fora: quem escolhe boleto sai do fluxo e quase nunca volta
            // para pagar — o pedido fica pendente e a venda se perde. O saldo em
            // conta (account_money) não pode ser excluído no Checkout Pro.
            'excluded_payment_types' => [['id' => 'ticket']],
            'installments' => MERCADOPAGO_MAX_INSTALLMENTS,
        ],
    ];

    $ch = curl_init('https://api.mercadopago.com/checkout/preferences');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN,
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        error_log('MercadoPago create_preference failed: HTTP ' . $httpCode . ' ' . $curlError . ' body=' . (string)$response);
        return null;
    }

    $data = json_decode($response, true);
    if (!is_array($data) || empty($data['id'])) {
        return null;
    }

    // Em modo de teste o checkout precisa do sandbox_init_point; em produção, do init_point.
    $checkoutUrl = MERCADOPAGO_ENV === 'production'
        ? ($data['init_point'] ?? null)
        : ($data['sandbox_init_point'] ?? $data['init_point'] ?? null);

    if (!$checkoutUrl) {
        return null;
    }

    return ['id' => $data['id'], 'checkout_url' => $checkoutUrl];
}

/** Returns the checkout URL for an existing preference, or null on failure. */
function mercadopago_get_preference_checkout_url(string $preferenceId): ?string
{
    if ($preferenceId === '') return null;
    $ch = curl_init('https://api.mercadopago.com/checkout/preferences/' . rawurlencode($preferenceId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN, 'Accept: application/json'],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        error_log('MercadoPago get_preference failed: HTTP ' . $httpCode . ' ' . $curlError);
        return null;
    }
    $data = json_decode($response, true);
    if (!is_array($data)) return null;
    $checkoutUrl = MERCADOPAGO_ENV === 'production' ? ($data['init_point'] ?? null) : ($data['sandbox_init_point'] ?? $data['init_point'] ?? null);
    return is_string($checkoutUrl) && $checkoutUrl !== '' ? $checkoutUrl : null;
}

/**
 * Cria um pagamento Pix direto (sem passar pela tela do Checkout Pro). O webhook
 * existente confirma pelo external_reference PEDIDO-<id>, como no cartão.
 * Retorna ['id','qr_code','qr_base64','expira'] ou null.
 */
function mercadopago_create_pix_payment(array $pedido, string $notificationUrl): ?array
{
    $nomes = preg_split('/\s+/', trim((string)$pedido['nome']), 2) ?: [];
    $body = [
        'transaction_amount' => round($pedido['valor_centavos'] / 100, 2),
        'description' => (string)($pedido['descricao'] ?? 'TECH SANTOS BR'),
        'payment_method_id' => 'pix',
        'external_reference' => 'PEDIDO-' . $pedido['id'],
        'notification_url' => $notificationUrl,
        'date_of_expiration' => (new DateTimeImmutable('+1 day', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d\TH:i:s.000P'),
        'payer' => [
            'email' => $pedido['email'],
            'first_name' => $nomes[0] ?? '',
            'last_name' => $nomes[1] ?? '',
        ],
    ];
    if (!empty($pedido['cpf'])) {
        $body['payer']['identification'] = ['type' => 'CPF', 'number' => $pedido['cpf']];
    }
    $ch = curl_init('https://api.mercadopago.com/v1/payments');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN,
            'Content-Type: application/json',
            'Accept: application/json',
            'X-Idempotency-Key: pix-pedido-' . $pedido['id'],
        ],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);
    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        error_log('MercadoPago create_pix failed: HTTP ' . $httpCode . ' ' . $curlError . ' body=' . mb_substr((string)$response, 0, 500));
        return null;
    }
    $data = json_decode($response, true);
    $td = is_array($data) ? ($data['point_of_interaction']['transaction_data'] ?? null) : null;
    if (!is_array($td) || empty($data['id']) || empty($td['qr_code'])) {
        error_log('MercadoPago create_pix: resposta sem QR');
        return null;
    }
    return ['id' => (string)$data['id'], 'qr_code' => (string)$td['qr_code'], 'qr_base64' => (string)($td['qr_code_base64'] ?? ''), 'expira' => (string)($data['date_of_expiration'] ?? '')];
}

/** Token que libera a página do Pix (pedido + pagamento). */
function pix_pagina_token(int $pedidoId, string $paymentId): string
{
    return hash_hmac('sha256', 'pix|' . $pedidoId . '|' . $paymentId, MERCADOPAGO_ACCESS_TOKEN);
}

function mercadopago_resume_token(int $pedidoId, string $preferenceId): string
{
    return hash_hmac('sha256', $pedidoId . '|' . $preferenceId, MERCADOPAGO_ACCESS_TOKEN);
}

/** Token que libera os dados do pedido em pagbank-retorno.php (o id sozinho é adivinhável). */
function pedido_retorno_token(int $pedidoId): string
{
    return hash_hmac('sha256', 'retorno|' . $pedidoId, MERCADOPAGO_ACCESS_TOKEN);
}

function pedido_retorno_caminho(int $pedidoId): string
{
    return '/pagbank-retorno.php?pedido=' . $pedidoId . '&t=' . pedido_retorno_token($pedidoId);
}

/** Mesma proteção para aula-pagamento-retorno.php, também aberta por id sequencial. */
function aula_retorno_token(int $leadId): string
{
    return hash_hmac('sha256', 'aula-retorno|' . $leadId, MERCADOPAGO_ACCESS_TOKEN);
}

function aula_retorno_url(int $leadId): string
{
    return 'https://techsantos.com.br/aula-pagamento-retorno.php?id=' . $leadId . '&t=' . aula_retorno_token($leadId);
}

/** Cria pedidos.compra_avisada_em na primeira vez; pedidos já pagos contam como avisados. */
function compra_ensure_schema(PDO $pdo): void
{
    if ($pdo->query("SHOW COLUMNS FROM pedidos LIKE 'compra_avisada_em'")->fetch()) return;
    $pdo->exec('ALTER TABLE pedidos ADD COLUMN compra_avisada_em DATETIME NULL DEFAULT NULL');
    $pdo->exec("UPDATE pedidos SET compra_avisada_em = NOW() WHERE status = 'pago'");
}

/**
 * Dados do navegador que a Conversions API usa para ligar a compra ao anúncio.
 * A confirmação chega pelo webhook, sem o navegador do comprador, então são
 * guardados no pedido na hora do checkout e apagados depois do envio.
 */
function compra_meta_contexto(): array
{
    $contexto = [];
    foreach (['fbp' => '_fbp', 'fbc' => '_fbc'] as $campo => $cookie) {
        $valor = (string)($_COOKIE[$cookie] ?? '');
        if (preg_match('/^fb\.\d\.\d+\.[A-Za-z0-9_\-.]{1,400}$/', $valor)) $contexto[$campo] = $valor;
    }
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (filter_var($ip, FILTER_VALIDATE_IP)) $contexto['client_ip_address'] = $ip;
    $agente = mb_substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 400);
    if ($agente !== '') $contexto['client_user_agent'] = $agente;
    return $contexto;
}

/** Nunca interrompe o checkout: sem o contexto a compra ainda é enviada com e-mail e telefone. */
function compra_guardar_contexto(PDO $pdo, int $pedidoId): void
{
    try {
        if (!$pdo->query("SHOW COLUMNS FROM pedidos LIKE 'meta_contexto'")->fetch()) {
            $pdo->exec('ALTER TABLE pedidos ADD COLUMN meta_contexto VARCHAR(2000) NULL DEFAULT NULL');
        }
        $json = json_encode(compra_meta_contexto(), JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        $pdo->prepare('UPDATE pedidos SET meta_contexto = ? WHERE id = ?')->execute([$json, $pedidoId]);
    } catch (Throwable $e) {
        error_log('Meta contexto pedido ' . $pedidoId . ': ' . $e->getMessage());
    }
}

/**
 * Avisa Meta e GA4 da compra uma única vez por pedido, venha a confirmação do
 * webhook ou da reconciliação. Chamar compra_ensure_schema() ANTES de
 * marcar_pedido_pago(), senão o próprio pedido entraria como já avisado.
 */
function compra_avisar(PDO $pdo, int $pedidoId): void
{
    $claim = $pdo->prepare("UPDATE pedidos SET compra_avisada_em = NOW() WHERE id = ? AND status = 'pago' AND compra_avisada_em IS NULL");
    $claim->execute([$pedidoId]);
    if ($claim->rowCount() === 0) return;
    // p.* porque meta_contexto só existe depois do primeiro checkout com este código.
    $stmt = $pdo->prepare('SELECT p.*,c.nome AS curso_nome FROM pedidos p JOIN cursos c ON c.id=p.curso_id WHERE p.id=?');
    $stmt->execute([$pedidoId]);
    $pedido = $stmt->fetch();
    if (!$pedido) return;
    $contexto = json_decode((string)($pedido['meta_contexto'] ?? ''), true);
    try { meta_capi_send_purchase($pedidoId, $pedido['email'], $pedido['telefone'], $pedido['valor_centavos'] / 100, $pedido['curso_nome'], is_array($contexto) ? $contexto : []); }
    catch (Throwable $e) { error_log('Meta CAPI pedido ' . $pedidoId . ': ' . $e->getMessage()); }
    if (!empty($pedido['meta_contexto'])) $pdo->prepare('UPDATE pedidos SET meta_contexto = NULL WHERE id = ?')->execute([$pedidoId]);
    try { ga4_send_purchase($pedidoId, $pedido['ga4_client_id'], $pedido['valor_centavos'] / 100, $pedido['curso_nome']); }
    catch (Throwable $e) { error_log('GA4 pedido ' . $pedidoId . ': ' . $e->getMessage()); }
}

/**
 * Sends a server-side Purchase event to Meta's Conversions API. Uses the
 * same event_id the browser pixel fires in pagbank-retorno.php (pedido_<id>)
 * so Meta deduplicates the two into a single conversion — this is a backup
 * signal for buyers whose browser blocks the client-side pixel (ad blockers,
 * Safari ITP), not a replacement for it.
 */
function meta_capi_send_purchase(int $pedidoId, string $email, string $telefoneDigits, float $valor, string $cursoNome, array $contexto = []): void
{
    if (META_CAPI_ACCESS_TOKEN === '') {
        error_log('Meta CAPI Purchase pedido ' . $pedidoId . ' não enviado: META_CAPI_ACCESS_TOKEN vazio');
        return;
    }

    $userData = ['em' => [hash('sha256', strtolower(trim($email)))]];
    if ($telefoneDigits !== '') {
        $telefoneE164 = str_starts_with($telefoneDigits, '55') ? $telefoneDigits : '55' . $telefoneDigits;
        $userData['ph'] = [hash('sha256', $telefoneE164)];
    }
    foreach (['fbp', 'fbc', 'client_ip_address', 'client_user_agent'] as $campo) {
        if (!empty($contexto[$campo])) $userData[$campo] = (string)$contexto[$campo];
    }

    $body = [
        'data' => [[
            'event_name' => 'Purchase',
            'event_time' => time(),
            'event_id' => 'pedido_' . $pedidoId,
            'action_source' => 'website',
            'event_source_url' => 'https://techsantos.com.br/pagbank-retorno.php',
            'user_data' => $userData,
            'custom_data' => [
                'value' => $valor,
                'currency' => 'BRL',
                'content_name' => $cursoNome,
            ],
        ]],
        'access_token' => META_CAPI_ACCESS_TOKEN,
    ];

    $ch = curl_init('https://graph.facebook.com/v23.0/' . META_PIXEL_ID . '/events');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($httpCode < 200 || $httpCode >= 300) {
        error_log('Meta CAPI Purchase failed: HTTP ' . $httpCode . ' body=' . (string)$response);
    }
}

/**
 * Sends Lead and Purchase events for private lessons to Meta CAPI.
 * Email and phone are normalized and SHA-256 hashed before transmission.
 */
function meta_capi_send_lesson_event(string $eventName, int $leadId, string $email, string $telefone, string $interesse, ?float $valor = null, array $requestContext = []): bool
{
    if (META_CAPI_ACCESS_TOKEN === '') {
        error_log('Meta CAPI aula ' . $eventName . ' não enviado: META_CAPI_ACCESS_TOKEN vazio');
        return false;
    }
    $emailNormalized = strtolower(trim($email));
    $phoneDigits = preg_replace('/\D/', '', $telefone) ?? '';
    if ($phoneDigits !== '' && !str_starts_with($phoneDigits, '55')) $phoneDigits = '55' . $phoneDigits;
    $userData = ['em' => [hash('sha256', $emailNormalized)]];
    if ($phoneDigits !== '') $userData['ph'] = [hash('sha256', $phoneDigits)];
    foreach (['fbp','fbc','client_ip_address','client_user_agent'] as $key) {
        if (!empty($requestContext[$key])) $userData[$key] = (string)$requestContext[$key];
    }
    $eventKey = $eventName === 'Purchase' ? 'purchase' : 'lead';
    $customData = ['content_name'=>$interesse,'content_category'=>'Aulas particulares'];
    if ($valor !== null) $customData += ['value'=>$valor,'currency'=>'BRL'];
    $body = ['data'=>[[]],'access_token'=>META_CAPI_ACCESS_TOKEN];
    $body['data'][0] = [
        'event_name'=>$eventName,'event_time'=>time(),'event_id'=>'aula_'.$eventKey.'_'.$leadId,
        'action_source'=>'website','event_source_url'=>'https://techsantos.com.br/aulas-particulares-power-bi.php',
        'user_data'=>$userData,'custom_data'=>$customData,
    ];
    $ch=curl_init('https://graph.facebook.com/v23.0/'.META_PIXEL_ID.'/events');
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body,JSON_UNESCAPED_UNICODE),CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_TIMEOUT=>10]);
    $response=curl_exec($ch);$httpCode=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($httpCode<200||$httpCode>=300){error_log('Meta CAPI aula '.$eventName.' failed: HTTP '.$httpCode.' body='.(string)$response);return false;}
    return true;
}
/**
 * Sends a server-side "purchase" event to GA4 via the Measurement Protocol.
 * GA4 has no client-side purchase event anywhere on the site — without this,
 * every sale is invisible in GA4 regardless of channel, making blended ROAS
 * impossible to compute. $ga4ClientId should be the real visitor's _ga cookie
 * id (captured at checkout, see comprar.php) so the sale attributes back to
 * the session/channel that drove it; when unavailable (e.g. Hotmart's own
 * checkout, outside our domain) a random id is used as a fallback — the
 * purchase still counts, but shows up unattributed ("(not set)") in GA4.
 */
function ga4_send_purchase(int $pedidoId, ?string $ga4ClientId, float $valor, string $cursoNome): void
{
    if (GA4_API_SECRET === '') {
        return;
    }

    $clientId = $ga4ClientId !== null && $ga4ClientId !== '' ? $ga4ClientId : bin2hex(random_bytes(8)) . '.' . time();

    $body = [
        'client_id' => $clientId,
        'events' => [[
            'name' => 'purchase',
            'params' => [
                'transaction_id' => 'pedido_' . $pedidoId,
                'value' => $valor,
                'currency' => 'BRL',
                'items' => [[
                    'item_name' => $cursoNome,
                    'price' => $valor,
                    'quantity' => 1,
                ]],
            ],
        ]],
    ];

    $url = 'https://www.google-analytics.com/mp/collect?measurement_id=' . GA4_MEASUREMENT_ID . '&api_secret=' . GA4_API_SECRET;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // GA4 Measurement Protocol returns 204 with an empty body even for most
    // malformed events — it does not fail loudly. Log unexpected codes only.
    if ($httpCode < 200 || $httpCode >= 300) {
        error_log('GA4 Measurement Protocol purchase failed: HTTP ' . $httpCode . ' body=' . (string)$response);
    }
}

/**
 * Fetches a payment's current state directly from the Mercado Pago API.
 * Webhook notifications only carry an id — the actual status must always be
 * re-confirmed server-to-server against our own token, never trusted from
 * the notification payload alone.
 */
function mercadopago_get_payment(string $paymentId): ?array
{
    $ch = curl_init('https://api.mercadopago.com/v1/payments/' . rawurlencode($paymentId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . MERCADOPAGO_ACCESS_TOKEN,
        ],
        CURLOPT_TIMEOUT => 20,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === false || $httpCode < 200 || $httpCode >= 300) {
        return null;
    }
    $data = json_decode($response, true);
    return is_array($data) ? $data : null;
}

/**
 * Confere se o valor realmente pago cobre o valor do pedido. Sem isso, qualquer
 * pagamento "approved" com o external_reference certo liberaria o curso, mesmo
 * parcial. Aceita >= porque cartão parcelado com juros cobra a mais.
 */
function pagamento_cobre_pedido(int $pedidoId, array $payment): bool
{
    $stmt = db()->prepare('SELECT valor_centavos FROM pedidos WHERE id = ?');
    $stmt->execute([$pedidoId]);
    $esperado = $stmt->fetchColumn();
    if ($esperado === false) return false;
    $pago = (int)round(((float)($payment['transaction_amount'] ?? 0)) * 100);
    if ($pago + 1 >= (int)$esperado) return true;
    error_log('Pagamento ' . ($payment['id'] ?? '?') . ' cobre ' . $pago . ' de ' . (int)$esperado . ' centavos do pedido ' . $pedidoId . ': nao liberado');
    return false;
}

/** Localiza um pagamento aprovado pela referência interna do pedido. */
function mercadopago_search_approved_payment(string $externalReference): ?array
{
    $url='https://api.mercadopago.com/v1/payments/search?'.http_build_query(['external_reference'=>$externalReference,'sort'=>'date_created','criteria'=>'desc']);
    $ch=curl_init($url); curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.MERCADOPAGO_ACCESS_TOKEN],CURLOPT_TIMEOUT=>20]);
    $response=curl_exec($ch); $code=curl_getinfo($ch,CURLINFO_HTTP_CODE); curl_close($ch);
    if($response===false || $code<200 || $code>=300)return null;
    $data=json_decode($response,true);
    foreach(($data['results']??[]) as $payment){if(($payment['status']??'')==='approved')return $payment;}
    return null;
}
