<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/_partials.php';
require_once __DIR__ . '/../config_writer.php';
require_admin();

// Grava GEMINI_API_KEY no config.php do servidor (usada pelo reconhecimento de
// aparelhos do app Treino). A chave é testada na API antes de gravar e nunca é exibida.

$erro = null;
$ok = isset($_GET['ok']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $chave = trim((string)($_POST['chave'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9._\-]{20,200}$/', $chave)) {
        $erro = 'Isso não parece uma chave do Google AI Studio.';
    } else {
        $ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models?pageSize=1');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['x-goog-api-key: ' . $chave],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
        ]);
        curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $falha = null;
        if ($code !== 200) {
            $erro = 'O Google recusou a chave (HTTP ' . $code . '). Confira se copiou inteira.';
        } elseif (!config_set_define('GEMINI_API_KEY', $chave, $falha)) {
            $erro = 'Chave válida, mas não consegui gravar no servidor: ' . $falha;
        } else {
            header('Location: /admin/chave_gemini.php?ok=1');
            exit;
        }
    }
}

$configurada = defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '';

admin_head('Chave do Gemini');
admin_topbar('social');
?>
<main class="admin-main">
  <div class="admin-head"><h1>Chave do Gemini (app Treino)</h1></div>

  <div class="buy-card" style="max-width:760px; margin-bottom:1.5rem;">
    <p style="color:var(--ink-soft); font-size:0.9rem; margin-bottom:1rem;">
      Usada pelo reconhecimento de aparelhos por foto no app Treino. Gere em
      <code>aistudio.google.com/apikey</code>, cole abaixo e salve. A chave é testada no Google antes de ser gravada no
      <code>config.php</code> e não aparece na tela.
    </p>
    <p style="margin-bottom:1rem;">Situação atual:
      <?php if ($configurada): ?>
        <strong style="color:var(--green-strong);">configurada</strong>
      <?php else: ?>
        <strong>não configurada</strong>
      <?php endif; ?>
    </p>
    <?php if ($erro): ?><div class="alert alert-error"><?= htmlspecialchars($erro, ENT_QUOTES) ?></div><?php endif; ?>
    <?php if ($ok): ?><div class="alert alert-success">Chave salva no servidor. O reconhecimento por foto já usa o Gemini.</div><?php endif; ?>
    <form method="post" novalidate autocomplete="off">
      <?= csrf_field() ?>
      <label for="chave" style="display:block; font-weight:600; margin-bottom:0.4rem;">Chave da API</label>
      <input id="chave" name="chave" type="password" required autocomplete="off" style="width:100%; margin-bottom:1rem;">
      <button class="btn btn-primary" type="submit"><?= $configurada ? 'Trocar chave' : 'Salvar chave' ?></button>
    </form>
  </div>
</main>
<?php admin_foot(); ?>
