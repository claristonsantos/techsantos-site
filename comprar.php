<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mercadopago.php';
require_once __DIR__ . '/cursos_catalogo.php';
require_once __DIR__ . '/matriculas.php';
require_once __DIR__ . '/promo_combo.php';
require_once __DIR__ . '/cupom.php';

// Precisa iniciar a sessão AQUI, antes de qualquer saída de HTML — o
// formulário só chama csrf_field() lá embaixo, no meio do body, e a essa
// altura os headers HTTP já foram enviados, então o Set-Cookie da sessão
// seria descartado silenciosamente (sem erro nenhum, só sem cookie no
// navegador) e todo POST cairia em "Sessão expirada".
csrf_token();

// Curso escolhido por ?curso=<slug> (padrão: Power BI, para os links antigos).
$slug = (string)($_GET['curso'] ?? 'power-bi');
$curso = curso_a_venda(db(), $slug);
if (!$curso && $slug === 'power-bi') {
    // Compatibilidade: o Power BI sempre foi vendido por aqui, mesmo sem a flag ativo.
    $stmt = db()->prepare("SELECT id, nome, slug, carga_horaria, descricao, modalidade, preco_centavos FROM cursos WHERE slug = 'power-bi'");
    $stmt->execute();
    $curso = $stmt->fetch() ?: null;
}
if (!$curso) {
    http_response_code(404);
    exit('Curso não encontrado ou fora de venda. Veja os cursos em https://techsantos.com.br/');
}
$vitrine = curso_vitrine($slug);
$urlCompra = '/comprar.php' . ($slug === 'power-bi' ? '' : '?curso=' . rawurlencode($slug));
$nomeCurso = $curso['nome'] ?? 'Power BI Completo';
$precoCentavos = $curso['preco_centavos'] ?? null;
$precoFormatado = $precoCentavos ? number_format($precoCentavos / 100, 2, ',', '.') : null;

// Cupom de desconto (TECH10): o código vem do campo do formulário ou de
// ?cupom=TECH10 no link; a validação e o desconto são sempre no servidor.
$cupomDigitado = strtoupper(trim((string)($_POST['cupom'] ?? $_GET['cupom'] ?? '')));
$cupom = $cupomDigitado !== '' ? cupom_validar($cupomDigitado, $slug) : null;
$cupomInvalido = $cupomDigitado !== '' && $cupom === null;
$valorCentavos = ($precoCentavos && $cupom) ? cupom_aplicar($precoCentavos, $cupom['desconto_pct']) : $precoCentavos;
$valorFormatado = $valorCentavos ? number_format($valorCentavos / 100, 2, ',', '.') : null;
$whatsMsg = rawurlencode('Olá! Quero fazer a matrícula no curso ' . $nomeCurso . '.');

// Aluno logado comprando pela Área do Aluno: preenche os dados e avisa se já tem o curso.
$alunoLogado = null; $jaMatriculado = false; $telefoneAnterior = '';
if ($alunoLogadoId = aluno_logged_id()) {
    $st = db()->prepare('SELECT id, nome, email FROM alunos WHERE id = ? AND ativo = 1');
    $st->execute([$alunoLogadoId]);
    $alunoLogado = $st->fetch() ?: null;
    if ($alunoLogado) {
        foreach (matriculas_do_aluno(db(), (int)$alunoLogado['id']) as $m) {
            if ((int)$m['id'] === (int)$curso['id']) { $jaMatriculado = true; }
        }
        $st = db()->prepare("SELECT telefone FROM pedidos WHERE email = ? AND telefone <> '' ORDER BY id DESC LIMIT 1");
        $st->execute([$alunoLogado['email']]);
        $telefoneAnterior = (string)($st->fetchColumn() ?: '');
    }
}
$valorCampo = static function (string $campo, string $padrao) { return htmlspecialchars((string)($_POST[$campo] ?? $padrao), ENT_QUOTES); };

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nome = trim((string)($_POST['nome'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    // CPF não é pedido aqui: o checkout do Mercado Pago já pede, o webhook grava
    // no pedido/aluno (marcar_pedido_pago), e se vier vazio o auth.php força o
    // aluno a informar em /aluno/trocar-senha.php antes de acessar o curso.
    $cpf = '';
    $telefoneDigits = preg_replace('/\D/', '', (string)($_POST['telefone'] ?? '')) ?? '';

    if ($nome === '' || $email === '') {
        $error = 'Preencha nome e e-mail.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'E-mail inválido.';
    } elseif ($telefoneDigits !== '' && strlen($telefoneDigits) < 10) {
        $error = 'Telefone inválido. Use DDD + número, ex.: 64999998888.';
    } elseif ($cupomInvalido) {
        $error = 'Cupom inválido ou expirado. Confira o código ou finalize sem cupom.';
    } elseif (!$valorCentavos) {
        $error = 'Este curso ainda não tem um preço configurado para venda online. Fale conosco pelo WhatsApp.';
    } else {
        // O cookie _ga tem o formato GA1.1.<client_id parte1>.<parte2> — as
        // duas últimas partes juntas são o client_id que o GA4 usa pra ligar
        // esse pedido de volta à sessão/canal que trouxe o visitante.
        $ga4ClientId = null;
        if (isset($_COOKIE['_ga']) && preg_match('/^GA\d\.\d\.(\d+\.\d+)$/', $_COOKIE['_ga'], $mGa)) {
            $ga4ClientId = $mGa[1];
        }

        $utm = [];
        foreach (['utm_source','utm_medium','utm_campaign','utm_content','utm_term','landing_page'] as $field) {
            $utm[$field] = mb_substr(trim((string)($_POST[$field] ?? '')), 0, $field === 'landing_page' ? 255 : 150);
        }
        // Sem UTM: usa o primeiro contato (referrer + app de origem) gravado pelo
        // analytics-events.js. utm_medium 'auto-*' marca que a origem foi inferida.
        if ($utm['utm_source'] === '') {
            $ftRef = strtolower(preg_replace('/[^a-z0-9.\-]/i', '', (string)($_POST['ft_ref'] ?? '')));
            $ftApp = preg_replace('/[^a-z\-]/', '', (string)($_POST['ft_app'] ?? ''));
            $ftLanding = mb_substr(preg_replace('#[^A-Za-z0-9/_.\-]#', '', (string)($_POST['ft_landing'] ?? '')), 0, 150);
            $fonte = '';
            $hosts = ['google' => 'google', 'bing' => 'bing', 'instagram' => 'instagram', 'facebook' => 'facebook', 'fb.' => 'facebook',
                      'whatsapp' => 'whatsapp', 'wa.me' => 'whatsapp', 'tiktok' => 'tiktok', 'youtube' => 'youtube', 'linkedin' => 'linkedin',
                      'threads' => 'threads', 'hotmart' => 'hotmart', 'chatgpt' => 'chatgpt', 'perplexity' => 'perplexity', 'yahoo' => 'yahoo'];
            foreach ($hosts as $needle => $nomeFonte) {
                if ($ftRef !== '' && str_contains($ftRef, $needle)) { $fonte = $nomeFonte; break; }
            }
            if ($fonte === '' && $ftApp !== '') $fonte = substr($ftApp, 0, -4); // 'instagram-app' -> 'instagram'
            if ($fonte === '' && $ftRef !== '') $fonte = $ftRef;
            $utm['utm_source'] = mb_substr($fonte !== '' ? $fonte : 'direto', 0, 150);
            $utm['utm_medium'] = $ftRef !== '' ? 'auto-referral' : ($ftApp !== '' ? 'auto-app' : 'auto-direto');
            $utm['utm_content'] = mb_substr(trim($ftRef . ($ftApp !== '' ? '|' . $ftApp : ''), '|'), 0, 150);
            if ($utm['landing_page'] === '' && $ftLanding !== '') $utm['landing_page'] = $ftLanding;
        }
        cupom_ensure_schema(db());
        $ins = db()->prepare('INSERT INTO pedidos (nome,email,cpf,telefone,curso_id,valor_centavos,cupom,ga4_client_id,utm_source,utm_medium,utm_campaign,utm_content,utm_term,landing_page) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $ins->execute([$nome,$email,$cpf,$telefoneDigits,$curso['id'],$valorCentavos,$cupom['codigo'] ?? null,$ga4ClientId,$utm['utm_source'] ?: null,$utm['utm_medium'] ?: null,$utm['utm_campaign'] ?: null,$utm['utm_content'] ?: null,$utm['utm_term'] ?: null,$utm['landing_page'] ?: null]);
        $pedidoId = (int)db()->lastInsertId();
        compra_guardar_contexto(db(), $pedidoId);

        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        $checkout = mercadopago_create_preference(
            ['id' => $pedidoId, 'nome' => $nome, 'email' => $email, 'cpf' => $cpf, 'telefone_digits' => $telefoneDigits, 'valor_centavos' => $valorCentavos],
            $curso,
            $scheme . '://' . $host . pedido_retorno_caminho($pedidoId),
            $scheme . '://' . $host . '/mercadopago-webhook.php'
        );

        if ($checkout === null) {
            $error = 'Não foi possível iniciar o pagamento agora. Tente novamente em instantes ou fale conosco pelo WhatsApp.';
        } else {
            db()->prepare('UPDATE pedidos SET mercadopago_preference_id = ? WHERE id = ?')->execute([$checkout['id'], $pedidoId]);
            header('Location: ' . $checkout['checkout_url']);
            exit;
        }
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>Matricule-se — <?= htmlspecialchars($nomeCurso, ENT_QUOTES) ?> — TECH SANTOS BR</title>
<meta name="description" content="Matricule-se no curso completo de <?= htmlspecialchars($nomeCurso, ENT_QUOTES) ?> da TECH SANTOS BR — acesso imediato, modalidade EAD." />
<meta property="og:type" content="website" />
<meta property="og:locale" content="pt_BR" />
<meta property="og:url" content="https://techsantos.com.br<?= htmlspecialchars($urlCompra, ENT_QUOTES) ?>" />
<meta property="og:title" content="Matricule-se — <?= htmlspecialchars($nomeCurso, ENT_QUOTES) ?> — TECH SANTOS BR" />
<meta property="og:description" content="Matricule-se no curso completo de <?= htmlspecialchars($nomeCurso, ENT_QUOTES) ?> da TECH SANTOS BR — acesso imediato, modalidade EAD." />
<meta property="og:image" content="https://techsantos.com.br<?= htmlspecialchars($vitrine['imagem'], ENT_QUOTES) ?>" />
<meta property="og:image:width" content="1080" />
<meta property="og:image:height" content="1080" />
<meta name="twitter:card" content="summary_large_image" />
<link rel="canonical" href="https://techsantos.com.br<?= htmlspecialchars($urlCompra, ENT_QUOTES) ?>" />
<link rel="icon" type="image/png" href="assets/img/favicon-32.png" />
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png" />
<link rel="stylesheet" href="assets/css/style.css?v=20261207" />
<?php require_once __DIR__ . '/inc/meta-pixel.php'; ?>
<?php require_once __DIR__ . '/inc/google-analytics.php'; ?>
<?php if ($precoCentavos): ?>
<script>
// Abrir a página é só visualização; InitiateCheckout dispara no envio do formulário (analytics-events.js).
window.tsCheckout = {value: <?= json_encode(round($valorCentavos / 100, 2)) ?>, currency: 'BRL', content_name: <?= json_encode($nomeCurso, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, items: [{item_id: <?= json_encode($slug, JSON_HEX_TAG) ?>, item_name: <?= json_encode($nomeCurso, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>, item_category: 'Curso online'}]};
fbq('track', 'ViewContent', {value: window.tsCheckout.value, currency: 'BRL', content_name: window.tsCheckout.content_name}); if (window.tsTikTok) tsTikTok('ViewContent', {value: window.tsCheckout.value, currency: 'BRL', content_name: window.tsCheckout.content_name});
</script>
<?php endif; ?>
<style>
  .buy-shell { max-width: 640px; margin: 0 auto; padding: clamp(2rem, 5vw, 4rem) 1.25rem 5rem; }
  .buy-top a { font-size: 0.85rem; color: var(--ink-soft); text-decoration: none; }
  .buy-card { background: var(--surface); border: 1px solid var(--line); border-radius: 10px; padding: clamp(1.75rem, 5vw, 2.75rem); margin-top: 1.5rem; }
  .buy-card h1 { font-size: 1.5rem; margin-bottom: 0.5rem; }
  .buy-price { font-family: 'Plex Mono', monospace; font-size: 1.8rem; color: var(--green-strong); font-weight: 500; margin-bottom: 1.5rem; }
  .buy-price small { font-family: 'Plex Sans', sans-serif; font-size: 0.85rem; color: var(--ink-faint); font-weight: 400; }
  .buy-includes { list-style: none; padding: 0; margin: 0 0 2rem; display: grid; gap: 0.65rem; }
  .buy-includes li { display: flex; gap: 0.6rem; font-size: 0.92rem; color: var(--ink); }
  .buy-includes svg { width: 16px; height: 16px; color: var(--green-strong); flex: none; margin-top: 0.15rem; }
  .buy-alt { display: flex; gap: 1.5rem; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--line); }
  .buy-alt a { font-size: 0.85rem; color: var(--ink-soft); text-decoration: none; }
  .buy-alt a:hover { color: var(--green-strong); }
  .buy-note { font-size: 0.78rem; color: var(--ink-faint); margin-top: 1rem; }
  .buy-guarantee { display: flex; gap: 0.75rem; align-items: flex-start; margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid var(--line); font-size: 0.85rem; color: var(--ink-soft); }
  .buy-guarantee svg { width: 22px; height: 22px; color: var(--green-strong); flex: none; margin-top: 0.1rem; }

  .buy-social { background: var(--surface-2); border-radius: 8px; padding: 1.1rem 1.3rem; margin-bottom: 1.75rem; }
  .buy-social-stat { display: flex; align-items: center; gap: 0.6rem; font-size: 0.88rem; font-weight: 600; color: var(--ink); margin-bottom: 0.5rem; flex-wrap: wrap; }
  .buy-social-stat.yt { margin-bottom: 0.9rem; padding-bottom: 0.9rem; border-bottom: 1px solid var(--line); }
  .buy-social-stat .stars { color: #E3A008; letter-spacing: 1px; font-size: 0.95rem; }
  .buy-social-stat a { font-weight: 500; color: var(--green-strong); text-decoration: none; font-size: 0.78rem; margin-left: auto; }
  .buy-social-stat a:hover { text-decoration: underline; }
  .buy-testimonials { display: grid; gap: 0.8rem; }
  .buy-testimonial { font-size: 0.86rem; color: var(--ink-soft); line-height: 1.5; }
  .buy-testimonial strong { color: var(--ink); font-weight: 600; }
</style>
</head>
<body>
<?php require_once __DIR__ . '/inc/banner_black_friday.php'; /* sem a barra de Natal no checkout: o combo vira uma linha discreta abaixo do botão */ ?>
<div class="buy-shell">
  <div class="buy-top"><a href="<?= $alunoLogado ? '/aluno/' : htmlspecialchars($vitrine['pagina'], ENT_QUOTES) ?>">← <?= $alunoLogado ? 'Voltar para a Área do Aluno' : 'Voltar para a página do curso' ?></a></div>
  <div class="buy-card">
    <h1>Matricule-se no <?= htmlspecialchars($nomeCurso, ENT_QUOTES) ?></h1>
    <?php if ($precoFormatado): ?>
      <p class="buy-price"><?php if ($cupom): ?><s style="font-size:1.1rem;color:var(--ink-faint)">R$ <?= $precoFormatado ?></s> <?php endif; ?>R$ <?= $valorFormatado ?> <small>à vista, ou parcelado em até 12x no cartão</small></p>
      <?php if ($cupom): ?><p class="buy-note" style="margin:-1rem 0 1.5rem;color:var(--green-strong)">✓ Cupom <?= htmlspecialchars($cupom['codigo'], ENT_QUOTES) ?> aplicado: <?= (int)$cupom['desconto_pct'] ?>% de desconto.</p><?php endif; ?>
    <?php endif; ?>
    <?= $slug === PROMO_COMBO_CURSO_PAGO ? promo_combo_banner() : '' ?>
    <ul class="buy-includes">
      <?php foreach ($vitrine['itens'] as $item): ?>
      <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12l5 5 11-11"/></svg><span><?= htmlspecialchars($item, ENT_QUOTES) ?></span></li>
      <?php endforeach; ?>
    </ul>

    <div class="buy-social">
      <div class="buy-social-stat yt">
        <span>▶️ Canal no YouTube com mais de 22 mil visualizações em tutoriais de Power BI</span>
        <a href="https://www.youtube.com/@techsantosbr?sub_confirmation=1" target="_blank" rel="noopener">Inscreva-se no canal →</a>
      </div>
      <div class="buy-social-stat">
        <span class="stars">★★★★★</span>
        <span>5.0 · 46 avaliações reais de aulas particulares · 50+ alunos</span>
        <a href="https://www.superprof.com.br/power-dax-linguagem-criacao-automacao-relatorios-com-integracao-share-point-one-drive-outros-banco.html" target="_blank" rel="noopener">Ver todas no Superprof →</a>
      </div>
      <div class="buy-testimonials">
        <p class="buy-testimonial">"Amei a aula de Power BI do professor Clariston! Ele me ensinou de forma clara e objetiva e demonstrou dominar o assunto, além de ser muito atencioso. Super indico!" <strong>— Thamirys</strong></p>
        <p class="buy-testimonial">"Ótimo professor que realmente entende de Power BI. Aulas conceituais e práticas para a melhor fixação do conteúdo lecionado. Nota 10!" <strong>— Leandro</strong></p>
        <p class="buy-testimonial">"O Clariston é um professor extraordinário, tem conhecimento do assunto, tem didática, ensina quantas vezes for necessário até você aprender! Se você realmente deseja aprender, o Clariston é o professor certo!" <strong>— Joice</strong></p>
      </div>
    </div>

    <div id="matricula"></div>
    <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES) ?></div><?php endif; ?>

    <?php if ($jaMatriculado): ?>
    <div class="alert alert-success">Você já tem acesso a este curso. <a href="/aluno/curso.php?id=<?= (int)$curso['id'] ?>">Ir para o curso →</a></div>
    <?php elseif ($precoCentavos): ?>
    <?php if ($alunoLogado): ?><p class="buy-note" style="margin:0 0 1rem;">Comprando como <strong><?= htmlspecialchars($alunoLogado['email'], ENT_QUOTES) ?></strong>: depois do pagamento, o curso aparece na sua Área do Aluno com o mesmo login e senha.</p><?php endif; ?>
    <form method="post" action="#matricula">
      <?= csrf_field() ?>
      <input type="hidden" name="utm_source"><input type="hidden" name="utm_medium">
      <input type="hidden" name="utm_campaign"><input type="hidden" name="utm_content">
      <input type="hidden" name="utm_term"><input type="hidden" name="landing_page">
      <input type="hidden" name="ft_ref"><input type="hidden" name="ft_app"><input type="hidden" name="ft_landing">
      <div class="field">
        <label for="nome">Nome completo</label>
        <input type="text" id="nome" name="nome" autocomplete="name" autocapitalize="words" required value="<?= $valorCampo('nome', (string)($alunoLogado['nome'] ?? '')) ?>">
      </div>
      <div class="field">
        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" autocomplete="email" inputmode="email" autocapitalize="off" required value="<?= $valorCampo('email', (string)($alunoLogado['email'] ?? '')) ?>"<?= $alunoLogado ? ' readonly' : '' ?>>
      </div>
      <div class="field">
        <label for="telefone">Telefone (com DDD) (opcional)</label>
        <input type="tel" id="telefone" name="telefone" autocomplete="tel-national" inputmode="tel" maxlength="15" placeholder="(64) 99999-8888" value="<?= $valorCampo('telefone', $telefoneAnterior) ?>">
      </div>
      <?php if ($cupomDigitado !== ''): ?>
      <div class="field">
        <label for="cupom">Cupom de desconto</label>
        <input type="text" id="cupom" name="cupom" maxlength="20" value="<?= $valorCampo('cupom', $cupomDigitado) ?>">
      </div>
      <?php else: ?>
      <details class="field" style="margin-bottom:1rem"><summary style="cursor:pointer;color:var(--ink-faint);font-size:.9rem;padding:.7rem 0;min-height:44px;box-sizing:border-box">Tenho um cupom</summary>
        <input type="text" id="cupom" name="cupom" maxlength="20" aria-label="Cupom de desconto" style="margin-top:.5rem">
      </details>
      <?php endif; ?>
      <button type="submit" class="btn btn-primary btn-block" id="btn-pagar">Matricular e pagar<?= $valorFormatado ? ' R$ ' . $valorFormatado : '' ?></button>
      <p class="buy-note" style="text-align:center;margin-top:.6rem"><strong>Garantia de 30 dias: devolvemos 100%.</strong> Pagamento pelo Mercado Pago, dados protegidos. Dúvidas: WhatsApp (64) 99290-5785.</p>
      <?php if (function_exists('bf_ativa') && bf_ativa()): ?><p class="buy-note" style="text-align:center"><a href="/combo-natal.php">Prefere levar os 4 cursos? Combo de Natal por R$&nbsp;119,90 até 31/12.</a></p><?php endif; ?>
      <p class="buy-note">Você será redirecionado ao ambiente seguro do Mercado Pago para concluir com cartão ou Pix. O acesso é liberado por e-mail assim que o pagamento for confirmado.</p>
      <p class="buy-note">Ao continuar, você concorda com os <a href="/termos.html">Termos de Uso</a> e a <a href="/privacidade.html">Política de Privacidade</a>.</p>
    </form>
    <?php endif; ?>

    <div class="buy-guarantee">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l8 4v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6l8-4z"/><path d="M9 12l2 2 4-4"/></svg>
      <span><strong>Garantia incondicional de 30 dias:</strong> se em até 30 dias você achar que não é para você, é só pedir pelo WhatsApp ou e-mail e devolvemos 100% do valor, sem perguntas.</span>
    </div>

    <div class="buy-alt">
      <a href="https://wa.me/5564992905785?text=<?= $whatsMsg ?>" target="_blank" rel="noopener">Prefere falar antes? WhatsApp →</a>
      <a href="mailto:contato@techsantos.com.br?subject=Matr%C3%ADcula%20<?= rawurlencode($nomeCurso) ?>">Turma fechada / in company →</a>
    </div>
  </div>
</div>
<footer class="site footer-compact">
  <div class="container">
    <div class="footer-social">
      <a href="https://www.instagram.com/tech_santos_br/" target="_blank" rel="noopener" aria-label="TECH SANTOS BR no Instagram">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/></svg>
      </a>
      <a href="https://www.facebook.com/techsantosbr/" target="_blank" rel="noopener" aria-label="TECH SANTOS BR no Facebook">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor"><path d="M22 12c0-5.52-4.48-10-10-10S2 6.48 2 12c0 4.84 3.44 8.87 8 9.8V15H8v-3h2V9.5C10 7.57 11.57 6 13.5 6H16v3h-2c-.55 0-1 .45-1 1v2h3l-.5 3H13v6.95c5.05-.5 9-4.76 9-9.95z"/></svg>
      </a>
      <a href="https://br.linkedin.com/company/techsantos-br" target="_blank" rel="noopener" aria-label="TECH SANTOS BR no LinkedIn">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor"><path d="M6.94 8.5H3.56V20h3.38V8.5zM5.25 3.5a1.96 1.96 0 100 3.92 1.96 1.96 0 000-3.92zM20.44 20h-3.37v-5.6c0-1.34-.03-3.06-1.87-3.06-1.87 0-2.16 1.46-2.16 2.96V20H9.68V8.5h3.24v1.57h.05c.45-.85 1.55-1.74 3.19-1.74 3.41 0 4.04 2.24 4.04 5.16V20z"/></svg>
      </a>
    </div>
    <div class="footer-bottom">
      <span>© 2026 TECH SANTOS BR Treinamentos e Aulas Particulares · CNPJ 41.135.509/0001-29</span>
      <span><a href="/termos.html">Termos de Uso</a> · <a href="/privacidade.html">Privacidade</a></span>
    </div>
  </div>
</footer>
<script>
(function(){
  var f=document.querySelector('form[action="#matricula"]'),b=document.getElementById('btn-pagar');
  if(!f||!b)return; var t=b.textContent;
  f.addEventListener('submit',function(){b.disabled=true;b.textContent='Abrindo o Mercado Pago…';});
  window.addEventListener('pageshow',function(e){if(e.persisted){b.disabled=false;b.textContent=t;}});
})();
</script>
<script>
(function(){
  var a=typeof window.techSantosAttribution==='function'?window.techSantosAttribution():{};
  var map={campaign_source:'utm_source',campaign_medium:'utm_medium',campaign_name:'utm_campaign',campaign_content:'utm_content',campaign_term:'utm_term',campaign_landing_page:'landing_page'};
  Object.keys(map).forEach(function(k){var el=document.querySelector('[name="'+map[k]+'"]');if(el&&a[k])el.value=a[k];});
  var f=typeof window.techSantosFirstTouch==='function'?window.techSantosFirstTouch():{};
  [['ft_ref','ref'],['ft_app','app'],['ft_landing','landing']].forEach(function(p){var el=document.querySelector('[name="'+p[0]+'"]');if(el&&f[p[1]])el.value=f[p[1]];});
})();
</script>
</body>
</html>
