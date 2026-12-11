<?php
declare(strict_types=1);
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mercadopago.php';
require_once __DIR__ . '/cursos_catalogo.php';
require_once __DIR__ . '/matriculas.php';
require_once __DIR__ . '/promo_black_friday.php';

// Combo de Natal (também aberto por /combo-natal.php). Oferta encerrada (31/12 23:59 BRT): quem chegar por link antigo (DM, e-mail, posts) vai para o catálogo.
if (!bf_ativa()) { header('Location: /cursos.php', true, 302); exit; }

// Sessão antes de qualquer saída: sem isso o cookie do CSRF se perde (ver comprar.php).
csrf_token();

$pdo = db();
$ativa = bf_ativa();
$cursos = bf_cursos($pdo);
$ancora = null;
foreach ($cursos as $c) if ($c['slug'] === BF_CURSO_ANCORA) $ancora = $c;
$somaCentavos = array_sum(array_map(fn($c) => (int)$c['preco_centavos'], $cursos));
$economiaPct = $somaCentavos > 0 ? (int)round(100 - BF_PRECO_CENTAVOS * 100 / $somaCentavos) : 0;
$fmt = fn(int $c) => number_format($c / 100, 2, ',', '.');
$precoBF = $fmt(BF_PRECO_CENTAVOS);
$whatsMsg = rawurlencode('Olá! Quero o combo de Natal com os 4 cursos.');

// Aluno logado: preenche os dados e mostra quais cursos ele já tem.
$alunoLogado = null; $jaTem = []; $telefoneAnterior = '';
if ($alunoLogadoId = aluno_logged_id()) {
    $st = $pdo->prepare('SELECT id, nome, email FROM alunos WHERE id = ? AND ativo = 1');
    $st->execute([$alunoLogadoId]);
    $alunoLogado = $st->fetch() ?: null;
    if ($alunoLogado) {
        foreach (matriculas_do_aluno($pdo, (int)$alunoLogado['id']) as $m) $jaTem[(int)$m['id']] = true;
        $st = $pdo->prepare("SELECT telefone FROM pedidos WHERE email = ? AND telefone <> '' ORDER BY id DESC LIMIT 1");
        $st->execute([$alunoLogado['email']]);
        $telefoneAnterior = (string)($st->fetchColumn() ?: '');
    }
}
$temTodos = $alunoLogado && $cursos && count(array_filter($cursos, fn($c) => isset($jaTem[(int)$c['id']]))) === count($cursos);
$valorCampo = static function (string $campo, string $padrao) { return htmlspecialchars((string)($_POST[$campo] ?? $padrao), ENT_QUOTES); };

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $nome = trim((string)($_POST['nome'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $telefoneDigits = preg_replace('/\D/', '', (string)($_POST['telefone'] ?? '')) ?? '';

    if (!$ativa) {
        $error = 'A oferta de Natal foi encerrada.';
    } elseif (!$ancora || count($cursos) !== count(BF_CURSOS)) {
        $error = 'O combo está indisponível no momento. Fale conosco pelo WhatsApp.';
    } elseif ($nome === '' || $email === '') {
        $error = 'Preencha nome e e-mail.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'E-mail inválido.';
    } elseif ($telefoneDigits !== '' && strlen($telefoneDigits) < 10) {
        // Telefone é opcional: cada campo obrigatório antes do pagamento perde comprador.
        $error = 'Telefone inválido. Use DDD + número, ex.: 64999998888.';
    } else {
        bf_ensure_schema($pdo);
        $ga4ClientId = null;
        if (isset($_COOKIE['_ga']) && preg_match('/^GA\d\.\d\.(\d+\.\d+)$/', $_COOKIE['_ga'], $mGa)) $ga4ClientId = $mGa[1];
        $utm = [];
        foreach (['utm_source','utm_medium','utm_campaign','utm_content','utm_term','landing_page'] as $field) {
            $utm[$field] = mb_substr(trim((string)($_POST[$field] ?? '')), 0, $field === 'landing_page' ? 255 : 150);
        }
        // Duplo clique ou Pix que falhou e depois cartão: reaproveita o pedido pendente do mesmo
        // e-mail (15 min). A chave de idempotência do Pix é por pedido, então não gera 2 Pix.
        $reuse = $pdo->prepare("SELECT id FROM pedidos WHERE email = ? AND oferta = ? AND status = 'pendente' AND criado_em >= DATE_SUB(NOW(), INTERVAL 15 MINUTE) ORDER BY id DESC LIMIT 1");
        $reuse->execute([$email, BF_OFERTA]);
        $pedidoId = (int)$reuse->fetchColumn();
        if ($pedidoId === 0) {
        $ins = $pdo->prepare('INSERT INTO pedidos (nome,email,cpf,telefone,curso_id,valor_centavos,oferta,ga4_client_id,utm_source,utm_medium,utm_campaign,utm_content,utm_term,landing_page) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $ins->execute([$nome,$email,'',$telefoneDigits,$ancora['id'],BF_PRECO_CENTAVOS,BF_OFERTA,$ga4ClientId,$utm['utm_source'] ?: null,$utm['utm_medium'] ?: null,$utm['utm_campaign'] ?: 'natal-2026',$utm['utm_content'] ?: null,$utm['utm_term'] ?: null,$utm['landing_page'] ?: null]);
        $pedidoId = (int)$pdo->lastInsertId();
        compra_guardar_contexto($pdo, $pedidoId);
        }

        $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'];
        // Sem JavaScript o onclick não roda: o botão Pix usa formaction com
        // ?metodo=pix, e o servidor aceita o GET como fallback do POST.
        $metodo = (string)($_POST['metodo'] ?? '');
        if ($metodo === '') $metodo = (string)($_GET['metodo'] ?? '');
        if ($metodo === 'pix') {
            // Pix direto: QR na própria página, sem login nem CPF. Cartão segue no botão normal.
            $pix = mercadopago_create_pix_payment(
                ['id' => $pedidoId, 'nome' => $nome, 'email' => $email, 'cpf' => '', 'valor_centavos' => BF_PRECO_CENTAVOS, 'descricao' => BF_NOME],
                $scheme . '://' . $host . '/mercadopago-webhook.php'
            );
            if ($pix !== null) {
                $pdo->prepare('UPDATE pedidos SET mercadopago_payment_id = ? WHERE id = ? AND mercadopago_payment_id IS NULL')->execute([$pix['id'], $pedidoId]);
                header('Location: /pix.php?pedido=' . $pedidoId . '&p=' . rawurlencode($pix['id']) . '&t=' . pix_pagina_token($pedidoId, $pix['id']));
                exit;
            }
            $error = 'Não foi possível gerar o Pix agora. Tente o botão de cartão ou Pix pelo Mercado Pago, ou fale conosco pelo WhatsApp.';
        }
        if ($error === null) $checkout = mercadopago_create_preference(
            ['id' => $pedidoId, 'nome' => $nome, 'email' => $email, 'cpf' => '', 'telefone_digits' => $telefoneDigits, 'valor_centavos' => BF_PRECO_CENTAVOS],
            ['id' => $ancora['id'], 'nome' => BF_NOME, 'slug' => 'combo-natal'],
            $scheme . '://' . $host . pedido_retorno_caminho($pedidoId),
            $scheme . '://' . $host . '/mercadopago-webhook.php'
        );
        if ($error !== null) {
            // erro do Pix já definido acima
        } elseif ($checkout === null) {
            $error = 'Não foi possível iniciar o pagamento agora. Tente novamente em instantes ou fale conosco pelo WhatsApp.';
        } else {
            $pdo->prepare('UPDATE pedidos SET mercadopago_preference_id = ? WHERE id = ?')->execute([$checkout['id'], $pedidoId]);
            header('Location: ' . $checkout['checkout_url']);
            exit;
        }
    }
}
$titulo = 'Combo de Natal: 4 cursos por R$ ' . $precoBF . ' — TECH SANTOS BR';
$descricao = 'Excel, Inglês, Power BI e Python completos, com certificado, por R$ ' . $precoBF . ' à vista ou parcelado no cartão. Oferta válida até ' . BF_FIM_TEXTO . '.';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= htmlspecialchars($titulo, ENT_QUOTES) ?></title>
<meta name="description" content="<?= htmlspecialchars($descricao, ENT_QUOTES) ?>" />
<meta property="og:type" content="website" />
<meta property="og:locale" content="pt_BR" />
<meta property="og:url" content="https://techsantos.com.br/combo-natal.php" />
<meta property="og:title" content="<?= htmlspecialchars($titulo, ENT_QUOTES) ?>" />
<meta property="og:description" content="<?= htmlspecialchars($descricao, ENT_QUOTES) ?>" />
<meta property="og:image" content="https://techsantos.com.br/assets/img/combo-natal-og.jpg?v=2" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />
<meta name="twitter:card" content="summary_large_image" />
<link rel="canonical" href="https://techsantos.com.br/combo-natal.php" />
<?php if ($ativa): ?>
<script type="application/ld+json"><?= json_encode(['@context'=>'https://schema.org','@type'=>'Product','name'=>BF_NOME,'description'=>'Os 4 cursos completos de Excel, Inglês, Power BI e Python, com acesso vitalício e certificado.','image'=>'https://techsantos.com.br/assets/img/combo-natal-og.jpg','brand'=>['@type'=>'Organization','name'=>'TECH SANTOS BR'],'offers'=>['@type'=>'Offer','price'=>number_format(BF_PRECO_CENTAVOS/100,2,'.',''),'priceCurrency'=>'BRL','availability'=>'https://schema.org/InStock','url'=>'https://techsantos.com.br/combo-natal.php','priceValidUntil'=>'2026-12-31']], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG) ?></script>
<?php endif; ?>
<link rel="icon" type="image/png" href="assets/img/favicon-32.png" />
<link rel="apple-touch-icon" href="assets/img/apple-touch-icon.png" />
<link rel="stylesheet" href="assets/css/style.css?v=20261207" />
<?php require_once __DIR__ . '/inc/meta-pixel.php'; ?>
<?php require_once __DIR__ . '/inc/google-analytics.php'; ?>
<?php if ($ativa): ?>
<script>
// Abrir a página é só visualização; InitiateCheckout dispara no envio do formulário (analytics-events.js).
fbq('track', 'ViewContent', {value: <?= json_encode(BF_PRECO_CENTAVOS / 100) ?>, currency: 'BRL', content_name: <?= json_encode(BF_NOME, JSON_UNESCAPED_UNICODE) ?>}); if (window.tsTikTok) tsTikTok('ViewContent', {value: <?= json_encode(BF_PRECO_CENTAVOS / 100) ?>, currency: 'BRL', content_name: <?= json_encode(BF_NOME, JSON_UNESCAPED_UNICODE) ?>});
</script>
<?php endif; ?>
<style>
  body.bf { background: radial-gradient(ellipse at 50% 0%, #16324F 0%, #0F2440 35%, #050B16 75%) fixed; color: #F4F4F5; }
  .bf-shell { max-width: 980px; margin: 0 auto; padding: clamp(1.25rem, 4vw, 3rem) 1rem 4rem; }
  .bf-top { display: flex; justify-content: space-between; align-items: center; gap: 1rem; font-size: 0.85rem; }
  .bf-top a { color: #A9B8CC; text-decoration: none; }
  .bf-top strong { letter-spacing: 0.08em; }
  .bf-top strong span { color: #6DC24D; }
  .bf-form { scroll-margin-top: 1rem; }
  .bf-sticky a { min-height: 44px; display: inline-flex; align-items: center; }
  @media (max-width: 760px) { .bf-top a.bf-top-out { display: none; } }
  .bf-hero { text-align: center; padding: clamp(2rem, 6vw, 3.5rem) 0 1.5rem; }
  .bf-tag { display: inline-block; background: #6DC24D; color: #08210A; font-weight: 800; letter-spacing: 0.14em; font-size: 0.8rem; padding: 0.4rem 0.9rem; border-radius: 6px; }
  .bf-hero h1 { font-size: clamp(2rem, 6vw, 3.4rem); line-height: 1.05; margin: 1rem 0 0.75rem; color: #fff; font-weight: 800; }
  .bf-hero h1 em { font-style: normal; color: #6DC24D; }
  .bf-hero p { color: #D4D4D8; font-size: clamp(1rem, 2.4vw, 1.2rem); max-width: 640px; margin: 0 auto; }
  .bf-timer { display: flex; justify-content: center; gap: 0.6rem; margin-top: 1.5rem; }
  .bf-timer div { background: #101E33; border: 1px solid #233551; border-radius: 6px; padding: 0.55rem 0.8rem; min-width: 64px; }
  .bf-timer b { display: block; font-family: 'Plex Mono', monospace; font-size: 1.5rem; color: #6DC24D; }
  .bf-timer small { color: #A9B8CC; font-size: 0.7rem; text-transform: uppercase; letter-spacing: 0.08em; }
  .bf-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 0.9rem; margin: 2rem 0; }
  .bf-card { background: #101E33; border: 1px solid #233551; border-radius: 6px; overflow: hidden; display: flex; flex-direction: column; }
  .bf-card img { width: 100%; aspect-ratio: 16 / 9; height: auto; object-fit: cover; object-position: top center; display: block; }
  .bf-card div { padding: 0.9rem 1rem 1rem; display: flex; flex-direction: column; gap: 0.35rem; flex: 1; }
  .bf-card h3 { font-size: 1rem; color: #fff; margin: 0; }
  .bf-card p { font-size: 0.82rem; color: #A9B8CC; margin: 0; line-height: 1.45; flex: 1; }
  .bf-card s { font-family: 'Plex Mono', monospace; color: #7C8CA2; font-size: 0.85rem; }
  .bf-card .tem { color: #6DC24D; font-size: 0.78rem; font-weight: 600; }
  .bf-offer { display: grid; grid-template-columns: 1fr 1fr; gap: 1.25rem; align-items: start; }
  @media (max-width: 760px) { .bf-offer { grid-template-columns: 1fr; } }
  .bf-price { background: #101E33; border: 2px solid #6DC24D; border-radius: 6px; padding: 1.5rem; text-align: center; }
  .bf-price .de { color: #A9B8CC; font-size: 1rem; }
  .bf-price .de s { font-family: 'Plex Mono', monospace; }
  .bf-price .por { font-family: 'Plex Mono', monospace; font-size: clamp(2.4rem, 7vw, 3.2rem); color: #6DC24D; font-weight: 700; line-height: 1.1; margin: 0.35rem 0; }
  .bf-price .parc { color: #D4D4D8; font-size: 0.95rem; }
  .bf-price .eco { display: inline-block; margin-top: 0.8rem; background: #16324F; color: #6DC24D; font-weight: 700; font-size: 0.85rem; padding: 0.3rem 0.7rem; border-radius: 999px; }
  .bf-price ul { list-style: none; padding: 0; margin: 1.2rem 0 0; text-align: left; display: grid; gap: 0.5rem; font-size: 0.88rem; color: #D4D4D8; }
  .bf-price li::before { content: "✓ "; color: #6DC24D; font-weight: 700; }
  /* Cores explícitas: as variáveis do tema mudam no modo escuro e deixavam rótulo branco em fundo branco. */
  .bf-form { background: #101E33; color: #F4F4F5; border: 1px solid #233551; border-radius: 6px; padding: 1.5rem; }
  .bf-form h2 { font-size: 1.2rem; margin: 0 0 1rem; color: #fff; }
  .bf-form label { color: #E4E4E7; font-weight: 600; }
  .bf-form input { background: #0A1524; color: #fff; border: 1px solid #2A4665; }
  .bf-form input::placeholder { color: #7C8CA2; }
  .bf-form input:focus { border-color: #6DC24D; outline: 2px solid rgba(109, 194, 77, 0.35); outline-offset: 0; }
  .bf-form input[readonly] { color: #A9B8CC; }
  .bf-form .bf-note { color: #A9B8CC; }
  .bf-form .bf-note strong { color: #F4F4F5; }
  .bf-form .btn-primary { background: #6DC24D; border-color: #6DC24D; color: #08210A; font-weight: 800; font-size: 1.05rem; }
  .bf-form .btn-primary:hover { background: #7FDD5E; border-color: #7FDD5E; }
  .bf-note { font-size: 0.78rem; color: #2A4665; margin-top: 0.8rem; }
  .bf-guarantee { display: flex; gap: 0.75rem; margin-top: 1.5rem; font-size: 0.88rem; color: #D4D4D8; background: #101E33; border: 1px solid #233551; border-radius: 6px; padding: 1rem 1.2rem; }
  .bf-guarantee svg { width: 22px; height: 22px; color: #6DC24D; flex: none; }
  .bf-faq { margin-top: 2.5rem; display: grid; gap: 0.6rem; }
  .bf-faq details { background: #101E33; border: 1px solid #233551; border-radius: 6px; padding: 0.85rem 1rem; }
  .bf-faq summary { cursor: pointer; font-weight: 600; color: #fff; }
  .bf-faq p { color: #A9B8CC; font-size: 0.9rem; margin: 0.6rem 0 0; }
  .bf-alt { text-align: center; margin-top: 2rem; font-size: 0.88rem; }
  .bf-alt a { color: #A9B8CC; }
  .bf-closed { text-align: center; background: #101E33; border: 1px solid #233551; border-radius: 6px; padding: 2rem; margin-top: 1.5rem; }
  .bf-closed a { color: #6DC24D; }
  .bf-sec { background: rgba(15,36,64,0.6); border: 1px solid #233551; border-radius: 6px; padding: 1.5rem; margin: 1.25rem 0; }
  .bf-sec h2 { color: #fff; font-size: 1.3rem; margin: 0 0 1rem; }
  .bf-res { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0.8rem; }
  .bf-res div { background: #15263F; border-left: 3px solid #6DC24D; border-radius: 6px; padding: 0.85rem 1rem; }
  .bf-res b { display: block; color: #6DC24D; margin-bottom: 0.3rem; }
  .bf-res span { color: #CBD5E1; font-size: 0.88rem; line-height: 1.45; }
  .bf-nums { display: grid; grid-template-columns: repeat(4, 1fr); gap: 0.6rem; margin-top: 1rem; text-align: center; }
  @media (max-width: 560px) { .bf-nums { grid-template-columns: repeat(2, 1fr); } }
  .bf-nums b { display: block; color: #fff; font-size: 1.35rem; }
  .bf-nums span { color: #A9B8CC; font-size: 0.78rem; }
  .bf-stars { color: #E2E8F0; font-size: 0.92rem; margin-bottom: 1rem; }
  .bf-stars span { color: #E3A008; letter-spacing: 2px; }
  .bf-depo { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0.8rem; }
  .bf-depo blockquote { margin: 0; background: #15263F; border-radius: 6px; padding: 1rem; color: #CBD5E1; font-size: 0.88rem; line-height: 1.5; }
  .bf-depo cite { display: block; margin-top: 0.5rem; color: #6DC24D; font-style: normal; font-weight: 700; }
  .bf-link { display: inline-block; margin-top: 0.9rem; color: #6DC24D; font-size: 0.88rem; }
  .bf-quem { display: flex; gap: 1.1rem; align-items: flex-start; }
  .bf-quem img { border-radius: 50%; border: 3px solid #fff; flex: none; }
  .bf-quem p { color: #CBD5E1; font-size: 0.92rem; line-height: 1.55; margin: 0; }
  .bf-lembrete p { color: #CBD5E1; font-size: 0.92rem; margin: 0 0 0.9rem; }
  .bf-lform { display: grid; grid-template-columns: 1fr 1.3fr 1fr auto; gap: 0.5rem; }
  @media (max-width: 720px) { .bf-lform { grid-template-columns: 1fr; } }
  .bf-lform input { background: #15263F; color: #fff; border: 1px solid #233551; border-radius: 6px; padding: 0.7rem 0.8rem; font-size: 1rem; }
  .bf-lform input::placeholder { color: #7C8CA2; }
  .bf-lform button { background: #6DC24D; color: #08210A; border: 0; border-radius: 6px; padding: 0.7rem 1.2rem; font-weight: 800; cursor: pointer; }
  .bf-cupom { display: flex; width: fit-content; align-items: center; gap: 0.4rem; margin: 0.8rem auto 0; border: 1px dashed #6DC24D; color: #EAF0EC; font-size: 0.85rem; font-weight: 600; padding: 0.35rem 0.8rem; border-radius: 6px; }
  .bf-cupom span { color: #6DC24D; font-weight: 800; }
  .bf-stack { display: grid; gap: 0; margin-bottom: 1.2rem; }
  .bf-stack div { display: flex; justify-content: space-between; gap: 1rem; padding: 0.65rem 0; border-bottom: 1px solid #233551; color: #E2E8F0; font-size: 0.92rem; }
  .bf-stack s { font-family: 'Plex Mono', monospace; color: #A9B8CC; white-space: nowrap; }
  .bf-stack em { font-style: normal; color: #6DC24D; font-weight: 600; white-space: nowrap; }
  .bf-stack .tot { color: #CBD5E1; font-weight: 600; }
  .bf-stack .hoje { border-bottom: 0; font-size: 1.1rem; font-weight: 800; color: #fff; }
  .bf-stack .hoje b { font-family: 'Plex Mono', monospace; color: #6DC24D; font-size: 1.4rem; }
  footer.site { background: #050B16; border-top: 1px solid #233551; }
  /* Primeira tela no celular: preço de/por, botão e confiança antes de rolar (87% saíam sem rolar). */
  .bf-hero-de { color: #D4D4D8; font-size: 1rem; margin: 0 0 0.75rem; }
  .bf-hero .bf-hero-pix { color: #EAF0EC; font-size: .9rem; line-height: 1.45; max-width: 20rem; margin: -.25rem auto .9rem; text-wrap: balance; }
  .bf-hero-de s { font-family: 'Plex Mono', monospace; color: #A9B8CC; }
  .bf-hero-de span { background: #6DC24D; color: #08210A; font-weight: 800; font-size: 0.8rem; padding: 0.15rem 0.45rem; border-radius: 6px; }
  .bf-hero-cta { display: inline-block; margin-top: 1.25rem; background: #6DC24D; color: #08210A; font-weight: 800; font-size: 1.1rem; padding: 0.95rem 1.6rem; border-radius: 6px; text-decoration: none; box-shadow: 0 6px 24px rgba(109, 194, 77, 0.35); }
  .bf-hero-cta:hover { background: #7FDD5E; }
  .bf-trust { display: flex; flex-wrap: wrap; justify-content: center; gap: 0.35rem 1rem; margin-top: 0.9rem; font-size: 0.85rem; color: #CBD5E1; }
  .bf-trust b { color: #E3A008; }
  .bf-sticky { position: fixed; left: 0; right: 0; bottom: 0; z-index: 50; display: none; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.7rem 1rem calc(0.7rem + env(safe-area-inset-bottom)); background: #0A1524; border-top: 2px solid #6DC24D; }
  .bf-sticky.on { display: flex; }
  .bf-sticky span { color: #fff; font-weight: 700; font-size: 0.95rem; }
  .bf-sticky span s { color: #A9B8CC; font-weight: 400; font-size: 0.8rem; margin-right: 0.3rem; }
  .bf-sticky a { background: #6DC24D; color: #08210A; font-weight: 800; padding: 0.65rem 1rem; border-radius: 6px; text-decoration: none; white-space: nowrap; }
  @media (min-width: 761px) { .bf-sticky.on { display: none; } }
  /* WhatsApp flutuante: no celular sobe acima da barra fixa quando ela aparece. */
  .wa-float { position: fixed; right: 16px; bottom: 16px; z-index: 60; display: flex; align-items: center; gap: .5rem; background: #25D366; color: #fff; font-weight: 700; padding: .8rem 1.1rem; border-radius: 999px; box-shadow: 0 8px 24px rgba(0,0,0,.35); text-decoration: none; transition: bottom .2s; }
  .wa-float svg { width: 22px; height: 22px; }
  @media (max-width: 760px) { .wa-float { padding: .75rem; } .wa-float span { display: none; } .bf-sticky.on ~ .wa-float { bottom: calc(76px + env(safe-area-inset-bottom)); } }
  @media (max-width: 760px) { body.bf { padding-bottom: 64px; } }
</style>
</head>
<body class="bf">
<div class="bf-shell">
  <div class="bf-top">
    <strong style="display:flex;align-items:center;gap:.5rem"><img src="/assets/img/combo/logo.webp" alt="" width="34" height="27" style="border-radius:4px;border:2px solid #fff">TECH <span>SANTOS</span> BR</strong>
    <a<?= $alunoLogado ? '' : ' class="bf-top-out"' ?> href="<?= $alunoLogado ? '/aluno/' : '/cursos.php' ?>"><?= $alunoLogado ? '← Área do Aluno' : 'Ver todos os cursos →' ?></a>
  </div>

  <section class="bf-hero">
    <span class="bf-tag">COMBO DE NATAL</span>
    <?php if ($ativa): ?><div class="bf-cupom"><span>✓</span> Preço de Natal já aplicado · sem cupom para digitar</div><?php endif; ?>
    <h1>A trilha completa para trabalhar com dados por <em>R$&nbsp;<?= $precoBF ?></em></h1>
    <?php if ($ativa): ?><div class="bf-hero-de">De <s>R$ <?= $fmt($somaCentavos) ?></s><?php if ($economiaPct > 0): ?> <span><?= $economiaPct ?>% OFF</span><?php endif; ?> · até 12x no cartão</div><?php endif; ?>
    <?php if ($ativa): ?><div class="bf-hero-pix">Pague com Pix no próprio site: QR Code e copia e cola, sem login e sem CPF.</div><?php endif; ?>
    <p>Excel, Power BI, Python e Inglês: os 4 cursos completos, com <strong>acesso vitalício</strong> e certificado. E as trilhas práticas liberadas por completo, no estilo app de idiomas.</p>
    <?php if ($ativa): ?>
    <a class="bf-hero-cta" href="#pagar" data-course-cta="bf-hero">Quero os 4 cursos por R$&nbsp;<?= $precoBF ?></a>
    <div class="bf-trust"><span><b>★ 5,0</b> · 29 avaliações de aulas particulares no Superprof, todas 5 estrelas</span><span>Garantia incondicional de 30 dias</span><span>Acesso na hora</span></div>
    <div class="bf-timer" id="bf-timer" data-fim="<?= htmlspecialchars(str_replace(' ', 'T', BF_FIM_UTC) . 'Z', ENT_QUOTES) ?>" aria-label="Tempo até o fim da oferta">
      <div><b data-u="d">--</b><small>dias</small></div>
      <div><b data-u="h">--</b><small>horas</small></div>
      <div><b data-u="m">--</b><small>min</small></div>
      <div><b data-u="s">--</b><small>seg</small></div>
    </div>
    <?php endif; ?>
  </section>

  <?php if (!$ativa): ?>
  <div class="bf-closed">
    <h2>A oferta de Natal foi encerrada.</h2>
    <p>Os cursos continuam à venda separadamente. <a href="/cursos.php">Ver os cursos →</a></p>
  </div>
  <?php else: ?>
  <div class="bf-offer" id="comprar">
    <div class="bf-price">
      <div class="de">De <s>R$ <?= $fmt($somaCentavos) ?></s> por</div>
      <div class="por">R$&nbsp;<?= $precoBF ?></div>
      <div class="parc">à vista no Pix, ou parcelado em até 12x no cartão</div>
      <?php if ($economiaPct > 0): ?><span class="eco">Economia de <?= $economiaPct ?>%</span><?php endif; ?>
      <ul>
        <li>Os 4 cursos completos, com todas as videoaulas e exercícios</li>
        <li><strong>Acesso vitalício</strong>: sem prazo para terminar</li>
        <li>Certificado de conclusão em cada curso</li>
        <li>Acesso liberado na hora, no mesmo login, assim que o pagamento é confirmado</li>
        <li>Oferta válida para pedidos feitos até <?= BF_FIM_TEXTO ?></li>
      </ul>
    </div>

    <div class="bf-form" id="pagar">
      <h2>Garanta o combo</h2>
      <?php if ($error): ?><div class="alert alert-error"><?= htmlspecialchars($error, ENT_QUOTES) ?></div><?php endif; ?>
      <?php if ($temTodos): ?>
      <div class="alert alert-success">Você já tem os 4 cursos. <a href="/aluno/">Ir para a Área do Aluno →</a></div>
      <?php else: ?>
      <?php if ($alunoLogado): ?><p class="bf-note" style="margin:0 0 1rem;">Comprando como <strong><?= htmlspecialchars($alunoLogado['email'], ENT_QUOTES) ?></strong>: os cursos novos aparecem na sua Área do Aluno com o mesmo login.</p><?php endif; ?>
      <form method="post" action="#comprar">
        <?= csrf_field() ?>
        <input type="hidden" name="utm_source"><input type="hidden" name="utm_medium">
        <input type="hidden" name="utm_campaign"><input type="hidden" name="utm_content">
        <input type="hidden" name="utm_term"><input type="hidden" name="landing_page">
        <div class="field">
          <label for="nome">Nome completo</label>
          <input type="text" id="nome" name="nome" autocomplete="name" autocapitalize="words" required value="<?= $valorCampo('nome', (string)($alunoLogado['nome'] ?? '')) ?>">
        </div>
        <div class="field">
          <label for="email">E-mail</label>
          <input type="email" id="email" name="email" autocomplete="email" inputmode="email" autocapitalize="off" required value="<?= $valorCampo('email', (string)($alunoLogado['email'] ?? '')) ?>"<?= $alunoLogado ? ' readonly' : '' ?>>
        </div>
        <div class="field">
          <label for="telefone">WhatsApp com DDD <span style="font-weight:400;color:#A9B8CC">(opcional)</span></label>
          <input type="tel" id="telefone" name="telefone" autocomplete="tel-national" inputmode="tel" maxlength="15" placeholder="(64) 99999-8888" value="<?= $valorCampo('telefone', $telefoneAnterior) ?>">
        </div>
        <input type="hidden" name="metodo" value="">
        <button type="submit" class="btn btn-primary btn-block" formaction="/combo-natal.php?metodo=pix#comprar" onclick="this.form.elements.metodo.value='pix'">Pagar com Pix: R$&nbsp;<?= $precoBF ?></button>
        <p class="bf-note" style="margin:.5rem 0 .9rem;text-align:center;">Pix na hora, sem login e sem CPF. O QR aparece aqui mesmo.</p>
        <button type="submit" class="btn btn-ghost btn-block" onclick="this.form.elements.metodo.value=''">Prefiro cartão (até 12x)</button>
        <p class="bf-note">O cartão abre o ambiente seguro do Mercado Pago. O acesso chega por e-mail assim que o pagamento é confirmado.</p>
        <p class="bf-note">Ao continuar, você concorda com os <a href="/termos.html">Termos de Uso</a> e a <a href="/privacidade.html">Política de Privacidade</a>.</p>
      </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="bf-guarantee">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2l8 4v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V6l8-4z"/><path d="M9 12l2 2 4-4"/></svg>
    <span><strong>Garantia incondicional de 30 dias:</strong> se em até 30 dias você achar que não é para você, é só pedir pelo WhatsApp ou e-mail e devolvemos 100% do valor, sem perguntas.</span>
  </div>

  <?php endif; ?>

  <div class="bf-grid">
    <?php
    // Capas leves só desta página; os originais continuam em uso nas outras páginas e nas aulas.
    $capasLeves = [
        '/assets/img/promo-curso-1.jpg' => '/assets/img/combo/power-bi.webp',
        '/assets/img/curso-excel/m09/procx-basico.jpg' => '/assets/img/combo/excel.webp',
        '/assets/img/curso-python/capa.jpg' => '/assets/img/combo/python.webp',
        '/assets/img/curso-ingles/capa-dados-tecnologia.jpg' => '/assets/img/combo/ingles.webp',
    ];
    foreach ($cursos as $c): $v = curso_vitrine($c['slug']); ?>
    <article class="bf-card">
      <img src="<?= htmlspecialchars($capasLeves[$v['imagem']] ?? $v['imagem'], ENT_QUOTES) ?>" alt="Capa do curso <?= htmlspecialchars($c['nome'], ENT_QUOTES) ?>" loading="lazy" width="640" height="360">
      <div>
        <h3><?= htmlspecialchars($c['nome'], ENT_QUOTES) ?></h3>
        <p><?= htmlspecialchars($v['etiqueta'], ENT_QUOTES) ?></p>
        <?php if (isset($jaTem[(int)$c['id']])): ?><span class="tem">Você já tem este curso</span><?php endif; ?>
        <s>R$ <?= $fmt((int)$c['preco_centavos']) ?></s>
      </div>
    </article>
    <?php endforeach; ?>
  </div>

  <section class="bf-sec">
    <h2>O que você sai sabendo fazer</h2>
    <div class="bf-res">
      <div><b>Excel</b><span>Fórmulas, PROCX, tabelas dinâmicas, gráficos e macros, preparatório para as provas Microsoft MO-210 e MO-211.</span></div>
      <div><b>Power BI</b><span>Power Query, modelagem, DAX e dashboards prontos para apresentar, do zero ao projeto de portfólio.</span></div>
      <div><b>Python</b><span>pandas para limpar e cruzar dados, gráficos e relatórios Excel automáticos, com 54 desafios de cenário real.</span></div>
      <div><b>Inglês para Dados</b><span>Do A1 ao C1: o vocabulário de Excel e Power BI, documentação e mensagens de erro em inglês, reuniões e entrevista de emprego.</span></div>
    </div>
    <div class="bf-nums">
      <div><b>235</b><span>videoaulas</span></div>
      <div><b>4</b><span>certificados</span></div>
      <div><b>Vitalício</b><span>acesso sem prazo</span></div>
      <div><b>30 dias</b><span>garantia incondicional</span></div>
    </div>
  </section>

  <section class="bf-sec">
    <h2>Quem já estudou com o professor</h2>
    <div class="bf-stars"><span>★★★★★</span> 5.0 · 29 avaliações de aulas particulares de Power BI no Superprof, todas 5 estrelas · canal no YouTube com mais de 22 mil visualizações</div>
    <div class="bf-depo">
      <blockquote>“Amei a aula de Power BI do professor Clariston! Ele me ensinou de forma clara e objetiva e demonstrou domínio total do assunto!”<cite>Thamirys</cite></blockquote>
      <blockquote>“Ótimo professor que realmente entende de Power BI. Recomendo a todos que queiram aprender ou se especializar nesta ferramenta. Aulas conceituais e práticas para a melhor fixação do conteúdo lecionado. Nota 10 !”<cite>Leandro</cite></blockquote>
      <blockquote>“O Clariston é um professor extraordinário, sua forma de transmitir o conhecimento é diferenciada, ele consegue transformar em algo simples, o que antes era incompreensível, recomendo para todos aqueles que desejam aprender Power BI de verdade.”<cite>Joice</cite></blockquote>
    </div>
    <a class="bf-link" href="https://www.superprof.com.br/power-dax-linguagem-criacao-automacao-relatorios-com-integracao-share-point-one-drive-outros-banco.html" target="_blank" rel="noopener">Ver todas as avaliações no Superprof →</a>
  </section>

  <section class="bf-sec bf-quem">
    <img src="/assets/img/clariston.jpg" alt="Clariston Santos" width="96" height="96">
    <div>
      <h2>Quem ensina</h2>
      <p><strong>Clariston Santos</strong>, fundador da TECH SANTOS BR. Trabalha com Business Intelligence e Power BI desde 2018, é parceiro Microsoft (Microsoft Partner Network) desde 2021 e já entregou dashboards para empresas de agronegócio, varejo, contabilidade e gestão de pessoas. Os cursos ensinam o que ele usa no dia a dia de projetos reais.</p>
    </div>
  </section>

  <?php if ($ativa): ?>
  <section class="bf-sec">
    <h2>Tudo o que você recebe hoje</h2>
    <div class="bf-stack">
      <?php foreach ($cursos as $c): ?>
      <div><span>Curso completo de <?= htmlspecialchars($c['nome'], ENT_QUOTES) ?>, com certificado</span><s>R$ <?= $fmt((int)$c['preco_centavos']) ?></s></div>
      <?php endforeach; ?>
      <div><span>Apostila completa de Power BI em PDF</span><em>incluso</em></div>
      <div><span>Trilhas práticas completas, no estilo app de idiomas: Excel, VBA, Power BI, DAX, Linguagem M, Python e Inglês (177 etapas; metade de cada uma é grátis para quem se cadastra)</span><em>incluso</em></div>
      <div><span>54 desafios de Python com cenários reais de empresa</span><em>incluso</em></div>
      <div><span>Acesso vitalício, sem prazo para terminar</span><em>incluso</em></div>
      <div class="tot"><span>Valor somando os cursos separados</span><s>R$ <?= $fmt($somaCentavos) ?></s></div>
      <div class="hoje"><span>Hoje, no combo de Natal</span><b>R$&nbsp;<?= $precoBF ?></b></div>
    </div>
    <a class="bf-hero-cta" href="#pagar" data-course-cta="bf-stack" style="display:block;text-align:center">Quero tudo isso por R$&nbsp;<?= $precoBF ?></a>
  </section>
  <?php endif; ?>


  <section class="bf-faq">
    <details><summary>Os 4 cursos ficam na mesma conta?</summary><p>Sim. Depois da confirmação do pagamento, os 4 aparecem juntos na sua Área do Aluno, com o mesmo login e senha.</p></details>
    <details><summary>Já tenho um dos cursos. Posso comprar o combo?</summary><p>Pode. O curso que você já tem continua como está e os outros são liberados na mesma conta.</p></details>
    <details><summary>O acesso tem prazo?</summary><p>Não. O acesso é vitalício: você faz no seu ritmo, e cada curso tem avaliações e certificado de conclusão.</p></details>
    <details><summary>E se eu não gostar?</summary><p>Você tem 30 dias de garantia incondicional. É só pedir pelo WhatsApp ou e-mail dentro desse prazo e devolvemos 100% do valor.</p></details>
    <details><summary>Até quando vale a oferta?</summary><p>Para pedidos feitos até <?= BF_FIM_TEXTO ?> (horário de Brasília). Pix gerado dentro do prazo e pago depois também vale.</p></details>
  </section>

  <div class="bf-alt"><a href="https://wa.me/5564992905785?text=<?= $whatsMsg ?>" target="_blank" rel="noopener">Ficou com dúvida? Fale no WhatsApp →</a></div>
</div>
<footer class="site footer-compact">
  <div class="container">
    <div class="footer-bottom">
      <span>© 2026 TECH SANTOS BR Treinamentos e Aulas Particulares · CNPJ 41.135.509/0001-29</span>
      <span><a href="/termos.html">Termos de Uso</a> · <a href="/privacidade.html">Privacidade</a></span>
    </div>
  </div>
</footer>
<?php if ($ativa): ?>
<div class="bf-sticky" id="bf-sticky"><span><s>R$ <?= $fmt($somaCentavos) ?></s>R$&nbsp;<?= $precoBF ?></span><a href="#pagar" data-course-cta="bf-sticky">Pagar com Pix</a></div>
<a class="wa-float" href="https://wa.me/5564992905785?text=<?= $whatsMsg ?>" target="_blank" rel="noopener" data-course-cta="bf-float-whatsapp" aria-label="Tirar dúvida no WhatsApp"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.3a.5.5 0 0 0 0-.4l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.1 5.1 0 0 0 1.1 2.7 11.7 11.7 0 0 0 4.5 4c1.7.7 2.3.8 3.2.6a2.7 2.7 0 0 0 1.8-1.3 2.2 2.2 0 0 0 .1-1.3c0-.1-.2-.2-.5-.3Z"/></svg><span>Dúvidas? WhatsApp</span></a>
<?php endif; ?>
<script>
(function(){
  // Barra fixa no celular: aparece depois que o botão da primeira tela sai de vista e some quando a oferta está na tela.
  var bar=document.getElementById('bf-sticky'), cta=document.querySelector('.bf-hero-cta'), offer=document.getElementById('comprar');
  if(bar&&cta&&offer&&'IntersectionObserver' in window){
    var ctaVis=true, offerVis=false;
    var upd=function(){bar.classList.toggle('on',!ctaVis&&!offerVis);};
    new IntersectionObserver(function(e){ctaVis=e[0].isIntersecting;upd();}).observe(cta);
    new IntersectionObserver(function(e){offerVis=e[0].isIntersecting;upd();}).observe(offer);
  }
})();
(function(){
  var a=typeof window.techSantosAttribution==='function'?window.techSantosAttribution():{};
  var map={campaign_source:'utm_source',campaign_medium:'utm_medium',campaign_name:'utm_campaign',campaign_content:'utm_content',campaign_term:'utm_term',campaign_landing_page:'landing_page'};
  Object.keys(map).forEach(function(k){var el=document.querySelector('[name="'+map[k]+'"]');if(el&&a[k])el.value=a[k];});
  var t=document.getElementById('bf-timer'); if(!t) return;
  var fim=new Date(t.getAttribute('data-fim')).getTime();
  function pad(n){return (n<10?'0':'')+n;}
  function tick(){
    var s=Math.max(0,Math.floor((fim-Date.now())/1000));
    var v={d:Math.floor(s/86400),h:Math.floor(s%86400/3600),m:Math.floor(s%3600/60),s:s%60};
    Object.keys(v).forEach(function(k){var el=t.querySelector('[data-u="'+k+'"]');if(el)el.textContent=pad(v[k]);});
    if(s===0) clearInterval(iv);
  }
  var iv=setInterval(tick,1000); tick();
})();
</script>
</body>
</html>
