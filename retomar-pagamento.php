<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mercadopago.php';

$pedidoId = filter_input(INPUT_GET, 'pedido', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$token = trim((string)($_GET['token'] ?? ''));
if (!$pedidoId || !preg_match('/^[a-f0-9]{64}$/', $token)) {
    http_response_code(400);
    exit('Link de pagamento inválido.');
}

$stmt = db()->prepare('SELECT id, status, mercadopago_preference_id, mercadopago_payment_id FROM pedidos WHERE id = ? LIMIT 1');
$stmt->execute([$pedidoId]);
$pedido = $stmt->fetch();
if (!$pedido) {
    http_response_code(404);
    exit('Pedido não encontrado.');
}

$preferenceId = (string)($pedido['mercadopago_preference_id'] ?? '');
$paymentId = (string)($pedido['mercadopago_payment_id'] ?? '');

if ($preferenceId !== '') {
    // Rota cartão (comportamento atual): volta ao checkout do Mercado Pago.
    if (!hash_equals(mercadopago_resume_token((int)$pedido['id'], $preferenceId), $token)) {
        http_response_code(403);
        exit('Link de pagamento inválido.');
    }
    if ((string)$pedido['status'] === 'pago') {
        header('Location: ' . pedido_retorno_caminho((int)$pedido['id']), true, 302);
        exit;
    }
    $checkoutUrl = mercadopago_get_preference_checkout_url($preferenceId);
    if ($checkoutUrl === null) {
        header('Location: /comprar.php?retomar=indisponivel', true, 302);
        exit;
    }
    header('Location: ' . $checkoutUrl, true, 302);
    exit;
}

if ($paymentId !== '') {
    // Rota Pix: o token usa o mesmo esquema, com o payment_id no lugar da
    // preferência. O e-mail de abandono do combo leva para combo-natal.php;
    // este caminho cobre links diretos de retomada do Pix.
    if (!hash_equals(mercadopago_resume_token((int)$pedido['id'], $paymentId), $token)) {
        http_response_code(403);
        exit('Link de pagamento inválido.');
    }
    if ((string)$pedido['status'] === 'pago') {
        header('Location: ' . pedido_retorno_caminho((int)$pedido['id']), true, 302);
        exit;
    }
    $payment = mercadopago_get_payment($paymentId);
    $status = $payment ? (string)($payment['status'] ?? '') : '';
    if ($status === 'approved') {
        // Pago, mas o pedido ainda está pendente: a página de retorno
        // se reconcilia sozinha ao carregar.
        header('Location: ' . pedido_retorno_caminho((int)$pedido['id']), true, 302);
        exit;
    }
    if ($payment && in_array($status, ['pending', 'in_process'], true)) {
        header('Location: /pix.php?pedido=' . (int)$pedido['id'] . '&p=' . rawurlencode($paymentId) . '&t=' . pix_pagina_token((int)$pedido['id'], $paymentId), true, 302);
        exit;
    }
    // Pix expirado, cancelado ou recusado (ou não encontrado): gerar um novo no combo.
    header('Location: /combo-natal.php', true, 302);
    exit;
}

http_response_code(404);
exit('Pedido não encontrado.');
