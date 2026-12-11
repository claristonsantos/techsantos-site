<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/_partials.php';
require_once __DIR__ . '/../config_writer.php';
require_admin();

// Chave do Gemini (reconhecimento de aparelhos por foto): testada no Google e gravada no config.php; nunca exibida.
$gemErro = null;
$gemOk = isset($_GET['gemini']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'gemini') {
    csrf_check();
    $chave = trim((string)($_POST['chave'] ?? ''));
    if (!preg_match('/^[A-Za-z0-9._\-]{20,200}$/', $chave)) {
        $gemErro = 'Isso não parece uma chave do Google AI Studio.';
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
            $gemErro = 'O Google recusou a chave (HTTP ' . $code . '). Confira se copiou inteira.';
        } elseif (!config_set_define('GEMINI_API_KEY', $chave, $falha)) {
            $gemErro = 'Chave válida, mas não consegui gravar no servidor: ' . $falha;
        } else {
            header('Location: /admin/app_treino.php?gemini=ok#gemini');
            exit;
        }
    }
}
$gemConfigurada = defined('GEMINI_API_KEY') && GEMINI_API_KEY !== '';

// Usuários do app: liberar assinatura manualmente (até o Play Billing) e zerar fotos grátis.
$usuMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['acao'] ?? '', ['assinar', 'cancelar', 'zerar_fotos'], true)) {
    csrf_check();
    $uid = (int)($_POST['usuario'] ?? 0);
    $pdo = db();
    if ($uid > 0) {
        if ($_POST['acao'] === 'assinar') {
            $meses = max(1, min(24, (int)($_POST['meses'] ?? 12)));
            $pdo->prepare("INSERT INTO treino_assinaturas (usuario_id, ate, origem) VALUES (?, DATE_ADD(NOW(), INTERVAL ? MONTH), 'manual')
                ON DUPLICATE KEY UPDATE ate = DATE_ADD(GREATEST(ate, NOW()), INTERVAL ? MONTH), origem = 'manual', atualizado_em = NOW()")->execute([$uid, $meses, $meses]);
        } elseif ($_POST['acao'] === 'cancelar') {
            $pdo->prepare('DELETE FROM treino_assinaturas WHERE usuario_id = ?')->execute([$uid]);
        } else {
            $pdo->prepare('DELETE FROM treino_fotos_uso WHERE usuario_id = ?')->execute([$uid]);
        }
    }
    header('Location: /admin/app_treino.php?usu=ok#usuarios');
    exit;
}
$usuarios = [];
try {
    $usuarios = db()->query("SELECT u.id, u.nome, u.email, u.criado_em, a.ate, COALESCE(f.n, 0) AS fotos
        FROM treino_usuarios u
        LEFT JOIN treino_assinaturas a ON a.usuario_id = u.id
        LEFT JOIN treino_fotos_uso f ON f.usuario_id = u.id
        ORDER BY u.criado_em DESC LIMIT 200")->fetchAll();
} catch (Throwable $e) {
    $usuarios = []; // tabelas ainda não criadas (app nunca usado)
}

// APKs do app Tech Santos Treino ficam em /private-apps (bloqueado por .htaccess) e só saem por aqui.
$dir = __DIR__ . '/../private-apps';
$apks = glob($dir . '/TechSantosTreino-*.apk') ?: [];
usort($apks, fn($a, $b) => version_compare(
    preg_replace('/^.*TechSantosTreino-|\.apk$/', '', $b),
    preg_replace('/^.*TechSantosTreino-|\.apk$/', '', $a)
));

if (isset($_GET['baixar'])) {
    $nome = basename((string)$_GET['baixar']);
    $arq = $dir . '/' . $nome;
    if (!preg_match('/^TechSantosTreino-[0-9.]+\.apk$/', $nome) || !is_file($arq)) {
        http_response_code(404);
        exit('Arquivo não encontrado.');
    }
    while (ob_get_level()) ob_end_clean();
    header('Content-Type: application/vnd.android.package-archive');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    header('Content-Length: ' . filesize($arq));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    readfile($arq);
    exit;
}

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
admin_head('App Treino');
admin_topbar('app_treino');
?>
<main class="admin-main">
  <div class="admin-head"><h1>App Tech Santos Treino (Android)</h1></div>
  <p style="color:var(--ink-soft); max-width:72ch; margin-bottom:1.5rem;">
    Versão de teste, fora da Play Store. Só administradores logados conseguem baixar.
    Abra esta página no celular Android, baixe o APK e permita "instalar apps desconhecidos" quando o Android pedir.
  </p>

  <?php if (!$apks): ?>
    <div class="alert alert-error">Nenhum APK no servidor.</div>
  <?php else: ?>
    <?php foreach ($apks as $i => $apk): $nome = basename($apk); ?>
      <div class="buy-card" style="max-width:640px; margin-bottom:1rem;">
        <h2 style="font-size:1.05rem; margin-bottom:.4rem;">
          <?= $h(preg_replace('/^TechSantosTreino-|\.apk$/', '', $nome)) ?><?= $i === 0 ? ' · mais recente' : '' ?>
        </h2>
        <p style="color:var(--ink-soft); font-size:.9rem; margin-bottom:.8rem;">
          <?= $h(number_format(filesize($apk) / 1048576, 1, ',', '.')) ?> MB ·
          enviado em <?= $h(date('d/m/Y H:i', filemtime($apk))) ?> ·
          SHA-256 <code style="font-size:.75rem;"><?= $h(substr(hash_file('sha256', $apk), 0, 16)) ?>…</code>
        </p>
        <a class="btn btn-primary" href="/admin/app_treino.php?baixar=<?= urlencode($nome) ?>">Baixar APK</a>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>

  <h2 style="font-size:1.05rem; margin:2rem 0 .6rem;">Como instalar</h2>
  <ol style="color:var(--ink-soft); max-width:72ch; line-height:1.7;">
    <li>No celular, entre no admin e abra este menu (Configurações → App Treino).</li>
    <li>Toque em <strong>Baixar APK</strong> e abra o arquivo baixado.</li>
    <li>Se o Android bloquear, toque em Configurações e ative "Permitir desta fonte". Volte e instale.</li>
    <li>Para atualizar, baixe a versão nova e instale por cima: os treinos continuam no celular.</li>
  </ol>

  <div id="usuarios" class="buy-card" style="max-width:900px; margin-top:2rem;">
    <h2 style="font-size:1.05rem; margin-bottom:.4rem;">Usuários e assinatura</h2>
    <p style="color:var(--ink-soft); font-size:.9rem; margin-bottom:.8rem;">
      Plano grátis: 1º treino do programa, treinos próprios, treino rápido e 3 fotos. Enquanto a cobrança pela Play Store não existe, libere aqui.
    </p>
    <?php if (isset($_GET['usu'])): ?><div class="alert alert-success">Atualizado.</div><?php endif; ?>
    <?php if (!$usuarios): ?>
      <p>Nenhum usuário ainda.</p>
    <?php else: ?>
      <div style="overflow-x:auto;">
      <table style="width:100%; border-collapse:collapse; font-size:.88rem;">
        <tr style="text-align:left;"><th>Nome</th><th>E-mail</th><th>Assinatura</th><th>Fotos usadas</th><th></th></tr>
        <?php foreach ($usuarios as $us): $ativa = $us['ate'] && strtotime((string)$us['ate']) > time(); ?>
          <tr style="border-top:1px solid var(--line);">
            <td style="padding:.5rem .4rem;"><?= $h($us['nome']) ?></td>
            <td style="padding:.5rem .4rem;"><?= $h($us['email']) ?></td>
            <td style="padding:.5rem .4rem;"><?= $ativa ? 'até ' . $h(date('d/m/Y', strtotime((string)$us['ate']))) : 'grátis' ?></td>
            <td style="padding:.5rem .4rem;"><?= (int)$us['fotos'] ?></td>
            <td style="padding:.5rem .4rem; white-space:nowrap;">
              <form method="post" action="/admin/app_treino.php#usuarios" style="display:inline;">
                <?= csrf_field() ?><input type="hidden" name="usuario" value="<?= (int)$us['id'] ?>">
                <select name="meses" aria-label="Meses"><option value="1">1 mês</option><option value="3">3 meses</option><option value="12" selected>12 meses</option></select>
                <button class="btn btn-primary" name="acao" value="assinar" type="submit" style="padding:.3rem .7rem;">Liberar</button>
                <?php if ($ativa): ?><button class="btn btn-ghost on-light" name="acao" value="cancelar" type="submit" style="padding:.3rem .7rem;">Cancelar</button><?php endif; ?>
                <?php if ((int)$us['fotos'] > 0): ?><button class="btn btn-ghost on-light" name="acao" value="zerar_fotos" type="submit" style="padding:.3rem .7rem;">Zerar fotos</button><?php endif; ?>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>
      </div>
    <?php endif; ?>
  </div>

  <div id="gemini" class="buy-card" style="max-width:640px; margin-top:2rem;">
    <h2 style="font-size:1.05rem; margin-bottom:.4rem;">Reconhecimento por foto (chave do Gemini)</h2>
    <p style="color:var(--ink-soft); font-size:.9rem; margin-bottom:.8rem;">
      Gere a chave em <code>aistudio.google.com/apikey</code>, cole abaixo e salve. Ela é testada no Google antes de ser gravada e não aparece na tela.
      Situação: <?php if ($gemConfigurada): ?><strong style="color:var(--green-strong);">configurada</strong><?php else: ?><strong>não configurada</strong><?php endif; ?>
    </p>
    <?php if ($gemErro): ?><div class="alert alert-error"><?= $h($gemErro) ?></div><?php endif; ?>
    <?php if ($gemOk): ?><div class="alert alert-success">Chave salva. O reconhecimento por foto já usa o Gemini.</div><?php endif; ?>
    <form method="post" action="/admin/app_treino.php#gemini" novalidate autocomplete="off">
      <?= csrf_field() ?>
      <input type="hidden" name="acao" value="gemini">
      <input name="chave" type="password" required autocomplete="off" aria-label="Chave da API do Gemini" style="width:100%; margin-bottom:.8rem;">
      <button class="btn btn-primary" type="submit"><?= $gemConfigurada ? 'Trocar chave' : 'Salvar chave' ?></button>
    </form>
  </div>
</main>
<?php admin_foot(); ?>
