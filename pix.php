<?php
declare(strict_types=1);
// Página do Pix direto do combo: mostra o QR e o "copia e cola" e confere o pagamento.
// A confirmação oficial continua sendo o webhook (mercadopago-webhook.php).
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/mercadopago.php';

header('Referrer-Policy: strict-origin-when-cross-origin');
header('Cache-Control: no-store');
$pedidoId = (int)($_GET['pedido'] ?? 0);
$paymentId = (string)($_GET['p'] ?? '');
$token = (string)($_GET['t'] ?? '');
$autorizado = $pedidoId > 0 && $paymentId !== '' && preg_match('/^\d+$/', $paymentId) === 1
    && hash_equals(pix_pagina_token($pedidoId, $paymentId), $token);

$payment = $autorizado ? mercadopago_get_payment($paymentId) : null;
$apiFalhou = $autorizado && $payment === null; // erro/timeout na consulta: não convidar a gerar outro Pix
if ($payment && (string)($payment['external_reference'] ?? '') !== 'PEDIDO-' . $pedidoId) $payment = null;
$status = $payment ? (string)($payment['status'] ?? '') : '';
$destino = $autorizado ? pedido_retorno_caminho($pedidoId) : '/login.php';

if (isset($_GET['status'])) {
    header('Content-Type: application/json');
    echo json_encode(['status' => $status, 'destino' => $destino]);
    exit;
}
if ($status === 'approved') { header('Location: ' . $destino); exit; }

$td = $payment['point_of_interaction']['transaction_data'] ?? [];
$qrCode = (string)($td['qr_code'] ?? '');
$qrBase64 = (string)($td['qr_code_base64'] ?? '');
$ativo = $payment && $qrCode !== '' && in_array($status, ['pending', 'in_process'], true);
$valor = $payment ? number_format((float)($payment['transaction_amount'] ?? 0), 2, ',', '.') : '';
$expira = '';
if ($payment && !empty($payment['date_of_expiration'])) {
    try { $expira = (new DateTimeImmutable((string)$payment['date_of_expiration']))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m \à\s H:i'); } catch (Throwable $e) {}
}
$whats = 'https://wa.me/5564992905785?text=' . rawurlencode('Olá! Tive um problema para pagar o combo com Pix.');
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<meta name="robots" content="noindex" />
<title>Pague com Pix — TECH SANTOS BR</title>
<link rel="icon" type="image/png" href="assets/img/favicon-32.png" />
<link rel="stylesheet" href="assets/css/style.css" />
<?php require_once __DIR__ . '/inc/meta-pixel.php'; ?>
<?php require_once __DIR__ . '/inc/google-analytics.php'; ?>
<style>
  body { background: #0F1A2B; color: #F4F4F5; }
  .px { max-width: 460px; margin: 0 auto; padding: clamp(2rem, 6vw, 4rem) 1.25rem; text-align: center; }
  .px h1 { font-size: 1.4rem; margin: 0 0 .5rem; color: #fff; }
  .px p { color: #A1A1AA; font-size: .95rem; }
  .px .valor { font-family: 'Plex Mono', monospace; color: #7ED956; font-size: 1.8rem; font-weight: 700; margin: .25rem 0 1rem; }
  .px .qr { background: #fff; border-radius: 12px; padding: 12px; display: inline-block; }
  .px .qr img { width: 240px; height: 240px; display: block; }
  .px textarea { width: 100%; box-sizing: border-box; background: #18181B; color: #E4E4E7; border: 1px solid #3F3F46; border-radius: 8px; padding: .6rem; font: .75rem 'Plex Mono', monospace; resize: none; height: 76px; margin: 1rem 0 .6rem; }
  .px ol { text-align: left; color: #D4D4D8; font-size: .9rem; line-height: 1.6; padding-left: 1.2rem; }
  .px .st { font-size: .82rem; margin-top: 1rem; }
</style>
</head>
<body>
<div class="px">
<?php if ($ativo): ?>
  <h1>Pague com Pix</h1>
  <div class="valor">R$&nbsp;<?= htmlspecialchars($valor, ENT_QUOTES) ?></div>
  <?php if ($qrBase64 !== ''): ?><div class="qr"><img alt="QR Code do Pix" src="data:image/png;base64,<?= htmlspecialchars($qrBase64, ENT_QUOTES) ?>"></div><?php endif; ?>
  <textarea id="cc" readonly><?= htmlspecialchars($qrCode, ENT_QUOTES) ?></textarea>
  <button class="btn btn-primary btn-block" type="button" id="copiar">Copiar código Pix</button>
  <ol style="margin-top:1.25rem">
    <li>Abra o app do seu banco e escolha Pix.</li>
    <li>Leia o QR ou use “Pix copia e cola”.</li>
    <li>Confirme. Esta página libera o acesso sozinha em segundos.</li>
  </ol>
  <p class="st" id="st">Aguardando o pagamento… <?= $expira !== '' ? 'O código vale até ' . htmlspecialchars($expira, ENT_QUOTES) . '.' : '' ?></p>
  <p class="st"><a href="<?= htmlspecialchars($whats, ENT_QUOTES) ?>" target="_blank" rel="noopener" style="color:#A1A1AA">Problema para pagar? Fale no WhatsApp</a></p>
<script>
(function(){
  var b=document.getElementById('copiar'),c=document.getElementById('cc');
  b.addEventListener('click',function(){
    function ok(){b.textContent='Código copiado!';setTimeout(function(){b.textContent='Copiar código Pix';},2500);}
    if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(c.value).then(ok,function(){c.select();document.execCommand('copy');ok();});}
    else{c.select();document.execCommand('copy');ok();}
  });
  var url=location.pathname+location.search+'&status=1',n=0,parado=false;
  function poll(){
    n++; if(n>360){document.getElementById('st').textContent='Se já pagou, aguarde um instante e recarregue a página.';parado=true;return;}
    fetch(url,{cache:'no-store'}).then(function(r){return r.json();}).then(function(d){
      if(d.status==='approved'){location.href=d.destino;return;}
      if(d.status&&d.status!=='pending'&&d.status!=='in_process'){location.reload();return;}
      setTimeout(poll,5000);
    }).catch(function(){setTimeout(poll,8000);});
  }
  poll();
  // O limite de 30 min existe para não consultar para sempre; se o comprador
  // voltar à aba depois disso, a verificação retoma sozinha.
  document.addEventListener('visibilitychange',function(){
    if(!document.hidden&&parado){parado=false;n=0;document.getElementById('st').textContent='Aguardando o pagamento…';poll();}
  });
})();
</script>
<?php elseif ($payment && in_array($status, ['cancelled', 'expired', 'rejected'], true)): ?>
  <h1>Este Pix expirou</h1>
  <p>Volte para a página do combo e gere um novo código.</p>
  <p style="margin-top:1.5rem"><a class="btn btn-primary" href="/combo-natal.php">Gerar novo Pix</a></p>
<?php else: ?>
  <?php if ($apiFalhou): ?>
  <h1>Não conseguimos consultar o Pix agora</h1>
  <p>Foi uma instabilidade momentânea. Recarregue a página em instantes e <strong>não gere outro Pix</strong>. Se você já pagou, o acesso chega por e-mail assim que o pagamento for confirmado.</p>
  <p style="margin-top:1.5rem"><a class="btn btn-primary" href="">Recarregar</a></p>
  <?php else: ?>
  <h1>Não encontramos este Pix</h1>
  <p>O link pode estar incompleto. Se você já pagou, o acesso chega por e-mail assim que o pagamento for confirmado.</p>
  <p style="margin-top:1.5rem"><a class="btn btn-primary" href="<?= htmlspecialchars($whats, ENT_QUOTES) ?>" target="_blank" rel="noopener">Falar no WhatsApp</a></p>
  <?php endif; ?>
<?php endif; ?>
</div>
</body>
</html>
