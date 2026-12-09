<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/promo_black_friday.php';
require_once __DIR__ . '/mercadopago.php';
require_once __DIR__ . '/pedidos.php';

header('Referrer-Policy: strict-origin-when-cross-origin');
$pedidoId = (int)($_GET['pedido'] ?? 0);
$token = (string)($_GET['t'] ?? '');
// Sem o token do próprio comprador não se consulta o pedido: o id é sequencial.
$autorizado = $pedidoId > 0 && hash_equals(pedido_retorno_token($pedidoId), $token);
$pedido = null;
if ($autorizado) {
    $stmt = db()->prepare('SELECT p.*, c.nome AS curso_nome, TIMESTAMPDIFF(HOUR, COALESCE(p.webhook_processado_em, p.criado_em), NOW()) AS horas_pago FROM pedidos p JOIN cursos c ON c.id = p.curso_id WHERE p.id = ?');
    $stmt->execute([$pedidoId]);
    $pedido = $stmt->fetch();
}
// Pedido ainda pendente? Consulta o Mercado Pago na hora: o webhook pode
// atrasar ou falhar, e o comprador está olhando esta tela. Se a consulta
// falhar, a página continua mostrando "Confirmando seu pagamento…".
if ($pedido && $pedido['status'] === 'pendente') {
    try {
        $payment = null;
        if (!empty($pedido['mercadopago_payment_id'])) {
            $payment = mercadopago_get_payment((string)$pedido['mercadopago_payment_id']);
        }
        if ($payment === null) {
            $payment = mercadopago_search_approved_payment('PEDIDO-' . $pedidoId);
        }
        if ($payment && ($payment['status'] ?? '') === 'approved' && pagamento_cobre_pedido((int)$pedidoId, $payment)) {
            compra_ensure_schema(db());
            marcar_pedido_pago($pedidoId, $payment['payer']['identification']['number'] ?? null, (string)$payment['id']);
            compra_avisar(db(), $pedidoId);
            // Relê o pedido para a página renderizar "Pagamento confirmado!".
            $stmt->execute([$pedidoId]);
            $pedido = $stmt->fetch();
        }
    } catch (Throwable $e) {
        error_log('Retorno pedido ' . $pedidoId . ': ' . $e->getMessage());
    }
}

if ($pedido && bf_pedido_e_combo($pedido)) $pedido['curso_nome'] = 'Combo de 4 cursos (Excel, Inglês, Power BI e Python)';
$pago = $pedido && $pedido['status'] === 'pago';
// Purchase no navegador só enquanto a Meta ainda junta com o envio do servidor (48h).
$contarCompra = $pago && (int)$pedido['horas_pago'] < 48;
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Pagamento — TECH SANTOS BR</title>
<link rel="icon" type="image/png" href="assets/img/favicon-32.png" />
<link rel="stylesheet" href="assets/css/style.css" />
<?php require_once __DIR__ . '/inc/meta-pixel.php'; ?>
<?php require_once __DIR__ . '/inc/google-analytics.php'; ?>
<?php if ($contarCompra): ?>
<script>
(function () {
  var chave = 'ts_compra_<?= (int)$pedido['id'] ?>';
  try { if (localStorage.getItem(chave)) return; localStorage.setItem(chave, '1'); } catch (e) {}
  var dados = {value: <?= json_encode(round($pedido['valor_centavos'] / 100, 2)) ?>, currency: 'BRL', content_name: <?= json_encode($pedido['curso_nome'], JSON_HEX_TAG) ?>};
  fbq('track', 'Purchase', dados, {eventID: 'pedido_<?= (int)$pedido['id'] ?>'});
  if (window.tsTikTok) tsTikTok('Purchase', dados, 'pedido_<?= (int)$pedido['id'] ?>');
})();
</script>
<?php endif; ?>
<style>
  .ret-shell { max-width: 520px; margin: 0 auto; padding: clamp(3rem, 8vw, 6rem) 1.25rem; text-align: center; }
  .ret-icon { width: 56px; height: 56px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 1.5rem; }
  .ret-icon.ok { background: var(--green-soft); color: var(--green-strong); }
  .ret-icon.pending { background: var(--surface-2); color: var(--ink-soft); }
  .ret-shell h1 { font-size: 1.4rem; margin-bottom: 0.75rem; }
  .ret-shell p { color: var(--ink-soft); font-size: 0.96rem; }
</style>
</head>
<body>
<div class="ret-shell">
  <?php if ($pago): ?>
    <div class="ret-icon ok"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12l5 5 11-11"/></svg></div>
    <h1>Pagamento confirmado!</h1>
    <?php if (($pedido['email_status'] ?? '') === 'nao_necessario'): ?>
    <p>Seu acesso ao curso <?= htmlspecialchars($pedido['curso_nome'], ENT_QUOTES) ?> já está liberado. Como você já é aluno, entre com o mesmo login e senha de sempre — o curso novo aparece na sua Área do Aluno.</p>
    <?php else: ?>
    <p>Seu acesso ao curso <?= htmlspecialchars($pedido['curso_nome'], ENT_QUOTES) ?> já está liberado. Enviamos um e-mail para <strong><?= htmlspecialchars($pedido['email'], ENT_QUOTES) ?></strong> com as instruções de acesso. Se você já era aluno, entre com o mesmo login e senha de sempre.</p>
    <?php endif; ?>
    <p style="margin-top:1.5rem;"><a class="btn btn-primary" href="/login.php">Acessar a Área do Aluno</a></p>
  <?php elseif (!$autorizado): ?>
    <h1>Obrigado!</h1>
    <p>Assim que o pagamento for confirmado, você recebe um e-mail com o seu acesso. Se já é aluno, o curso aparece na sua Área do Aluno.</p>
    <p style="margin-top:1.5rem;"><a class="btn btn-primary" href="/login.php">Acessar a Área do Aluno</a> <a class="btn btn-ghost on-light" href="https://wa.me/5564992905785?text=Ol%C3%A1%21%20Quero%20confirmar%20meu%20pagamento." target="_blank" rel="noopener">Falar no WhatsApp</a></p>
  <?php else: ?>
    <div class="ret-icon pending"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg></div>
    <h1>Confirmando seu pagamento…</h1>
    <p>Isso pode levar alguns instantes, especialmente no Pix. Assim que confirmarmos, você recebe um e-mail com seu acesso. Se preferir, fale com a gente pelo WhatsApp.</p>
    <p id="status-atualizacao" style="font-size:.82rem;margin-top:1rem;">Esta página verifica a confirmação automaticamente.</p>
    <p style="margin-top:1.5rem;"><button class="btn btn-primary" type="button" onclick="location.reload()">Verificar novamente</button> <a class="btn btn-ghost on-light" href="https://wa.me/5564992905785?text=Ol%C3%A1%21%20Meu%20pagamento%20est%C3%A1%20em%20confirma%C3%A7%C3%A3o." target="_blank" rel="noopener">Falar no WhatsApp</a></p>
    <script>
      // O contador fica no sessionStorage: uma variável zeraria a cada recarga.
      (function(){
        var chave='ts_espera_<?= $pedidoId ?>', limite=12, tentativas=limite;
        try{tentativas=parseInt(sessionStorage.getItem(chave)||'0',10);sessionStorage.setItem(chave,String(tentativas+1));}catch(e){}
        if(tentativas>=limite){document.getElementById('status-atualizacao').textContent='A confirmação ainda não chegou. Use “Verificar novamente” ou fale conosco.';return;}
        setTimeout(function(){location.reload();},5000);
      })();
    </script>
  <?php endif; ?>
</div>
</body>
</html>
