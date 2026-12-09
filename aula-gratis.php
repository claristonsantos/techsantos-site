<?php
declare(strict_types=1);
require_once __DIR__ . '/promo_combo.php';
$comboAtivo = promo_combo_ativa();
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<link rel="canonical" href="https://techsantos.com.br/aula-gratis.php" />
<script type="application/ld+json">
{"@context":"https://schema.org","@type":"WebPage","name":"3 aulas grátis — Curso Power BI","description":"Assista grátis a 3 aulas completas do curso de Power BI da TECH SANTOS BR: as mais longas do curso, com quase 1h30 de conteúdo.","url":"https://techsantos.com.br/aula-gratis.php","inLanguage":"pt-BR","isPartOf":{"@type":"WebSite","url":"https://techsantos.com.br/"}}
</script>
<title>3 aulas grátis — Curso Power BI — TECH SANTOS BR</title>
<meta name="description" content="Assista de graça a 3 aulas completas do curso de Power BI da TECH SANTOS BR, as mais longas do curso (quase 1h30), dentro da mesma área do aluno que você usa depois de se matricular." />
<meta property="og:type" content="website" />
<meta property="og:locale" content="pt_BR" />
<meta property="og:url" content="https://techsantos.com.br/aula-gratis.php" />
<meta property="og:title" content="3 aulas grátis — Curso Power BI — TECH SANTOS BR" />
<meta property="og:description" content="Assista de graça a 3 aulas completas do curso de Power BI: as mais longas do curso, quase 1h30 de conteúdo." />
<meta property="og:image" content="https://techsantos.com.br/assets/img/promo-curso-1.jpg" />
<meta property="og:image:width" content="1080" />
<meta property="og:image:height" content="1080" />
<meta name="twitter:card" content="summary_large_image" />
<link rel="icon" type="image/png" href="/assets/img/favicon-32.png" />
<link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png" />
<link rel="stylesheet" href="/assets/css/style.css?v=20261207" />
<?php require_once __DIR__ . '/inc/meta-pixel.php'; ?>
<?php require_once __DIR__ . '/inc/google-analytics.php'; ?>
<style>
  body { overflow-x: hidden; }

  .student-topbar {
    position: sticky; top: 0; z-index: 30;
    display: flex; align-items: center; justify-content: space-between; gap: 1rem;
    padding: 0.75rem 1.25rem; border-bottom: 1px solid var(--line);
    background: var(--surface);
  }
  .student-brand { display: flex; align-items: center; gap: 0.6rem; text-decoration: none; color: var(--ink); }
  .student-brand img { width: 31px; height: 24px; object-fit: contain; border-radius: 4px; }
  .student-brand span { font-family: 'Plex Sans', sans-serif; font-weight: 700; font-size: 0.92rem; }
  .student-brand em { font-style: normal; color: var(--green-strong); }
  .topbar-actions { display: flex; align-items: center; gap: 0.9rem; }
  .topbar-actions .who { font-size: 0.85rem; color: var(--ink-soft); }
  .sidebar-toggle {
    display: none; background: none; border: 1px solid var(--line); border-radius: 5px;
    width: 36px; height: 34px; align-items: center; justify-content: center; color: var(--ink); cursor: pointer;
  }

  .app-shell { display: grid; grid-template-columns: 340px 1fr; align-items: start; }
  .app-sidebar { border-right: 1px solid var(--line); background: var(--surface); height: calc(100vh - 53px); position: sticky; top: 53px; overflow-y: auto; }
  .sidebar-progress { padding: 1rem 1.25rem; border-bottom: 1px solid var(--line); }
  .sidebar-progress .label { display: flex; justify-content: space-between; font-size: 0.78rem; color: var(--ink-soft); margin-bottom: 0.5rem; font-weight: 600; }
  .sidebar-progress .label span:last-child { font-family: 'Plex Mono', monospace; color: var(--ink-faint); font-weight: 400; }
  .sidebar-progress .bar { height: 5px; border-radius: 3px; background: var(--surface-2); overflow: hidden; }
  .sidebar-progress .bar > span { display: block; height: 100%; background: var(--green); border-radius: 3px; }

  .sidebar-module { border-bottom: 1px solid var(--line); }
  .sidebar-module-head {
    padding: 0.9rem 1.25rem; font-size: 0.83rem; font-weight: 600; color: var(--ink);
    display: flex; justify-content: space-between; align-items: center; gap: 0.5rem;
    cursor: pointer; background: none; border: none; width: 100%; text-align: left; font-family: 'Plex Sans', sans-serif;
  }
  .sidebar-module-head:hover { background: var(--surface-2); }
  .sidebar-module-head .count { font-family: 'Plex Mono', monospace; font-size: 0.68rem; color: var(--ink-faint); font-weight: 400; white-space: nowrap; }
  .sidebar-module-head .chev { width: 13px; height: 13px; color: var(--ink-faint); flex: none; transition: transform 0.15s ease; }
  .sidebar-module.open .chev { transform: rotate(90deg); }
  .sidebar-module-lessons { display: none; padding-bottom: 0.4rem; }
  .sidebar-module.open .sidebar-module-lessons { display: block; }

  .sidebar-lesson {
    display: flex; align-items: center; gap: 0.6rem; padding: 0.45rem 1.25rem 0.45rem 1.5rem;
    font-size: 0.85rem; color: var(--ink-soft); cursor: pointer; border-left: 2px solid transparent;
    background: none; width: 100%; text-align: left; font-family: 'Plex Sans', sans-serif;
  }
  .sidebar-lesson:hover { background: var(--surface-2); }
  .sidebar-lesson.active { background: var(--green-soft); border-left-color: var(--green); color: var(--ink); font-weight: 600; }
  .sidebar-lesson .check {
    width: 15px; height: 15px; border-radius: 50%; border: 1.5px solid var(--line); flex: none;
    display: flex; align-items: center; justify-content: center; color: transparent;
  }
  .sidebar-lesson .check svg { width: 8px; height: 8px; }
  .sidebar-lesson.free .check { background: var(--green); border-color: var(--green); color: #08210A; }
  .sidebar-lesson .type-icon { width: 12px; height: 12px; color: var(--ink-faint); flex: none; }
  .sidebar-lesson .lbl { flex: 1; line-height: 1.3; }
  .sidebar-lesson.locked { color: var(--ink-faint); }

  .app-main { padding: clamp(1.5rem, 4vw, 3rem) clamp(1.25rem, 4vw, 3.5rem) 5rem; max-width: 760px; min-width: 0; } /* sem min-width:0 o item do grid cresce além da tela no celular */
  .app-shell { max-width: 100vw; overflow-x: hidden; }
  .lesson-breadcrumb { font-size: 0.78rem; color: var(--ink-faint); font-weight: 500; }
  .lesson-title { font-size: clamp(1.35rem, 1.2vw + 1rem, 1.85rem); margin: 0.4rem 0 1.5rem; font-family: 'Plex Sans', sans-serif; font-weight: 700; letter-spacing: 0; }

  .player {
    aspect-ratio: 16 / 9; background: #14161A;
    border-radius: 6px;
    position: relative; overflow: hidden; margin-bottom: 1.5rem;
  }
  .player-video { display: block; width: 100%; height: 100%; object-fit: contain; background: #000; }
  .player-video::cue { font-size: 1.15em; font-weight: 600; background: rgba(0,0,0,.78); color: #fff; }
  .player-placeholder { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; cursor: pointer; background: #14161A; }
  .player-placeholder .play-btn {
    width: 56px; height: 56px; border-radius: 50%; background: rgba(255,255,255,.12);
    border: 1.5px solid rgba(255,255,255,.4); display: flex; align-items: center; justify-content: center; color: #fff;
  }
  .player-placeholder .play-btn svg { width: 18px; height: 18px; margin-left: 3px; }
  .player-placeholder .caption {
    position: absolute; bottom: 0.85rem; left: 1rem; right: 1rem;
    font-size: 0.72rem; color: rgba(255,255,255,.55);
    display: flex; justify-content: space-between; gap: 0.5rem;
  }

  .free-steps { display: flex; gap: 0.5rem; flex-wrap: wrap; margin: -0.6rem 0 1.1rem; }
  .free-steps span { font-size: 0.78rem; font-weight: 600; color: var(--ink-soft); background: var(--surface-2); border-radius: 999px; padding: 0.35rem 0.75rem; }
  .free-steps span b { color: var(--green-strong); margin-right: 0.3rem; }
  .unmute-btn { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); z-index: 3; display: flex; align-items: center; gap: 0.5rem;
    background: var(--green); color: #08210A; border: none; border-radius: 999px; padding: 1rem 1.6rem; font-weight: 800; font-size: 1.15rem; cursor: pointer;
    box-shadow: 0 8px 24px rgba(0,0,0,.35); animation: pulse-un 1.6s ease-in-out infinite; }
  @keyframes pulse-un { 0%,100% { transform: translate(-50%, -50%) scale(1); } 50% { transform: translate(-50%, -50%) scale(1.06); } }
  .combo-cta { margin: 0.6rem 0 1.4rem; }
  /* Repetido aqui de style.css: o CSS global fica 7 dias em cache no navegador. */
  .promo-combo { margin-top: 1.1rem; padding: 0.85rem 1rem; border-radius: 10px; border: 1px solid #f5b301; background: rgba(245, 179, 1, 0.14); font-size: 0.95rem; line-height: 1.45; }
  .objectives { background: var(--surface-2); border-radius: 6px; padding: 1.1rem 1.3rem; margin-bottom: 1.5rem; }
  .objectives .kicker { font-size: 0.78rem; font-weight: 700; color: var(--ink); margin-bottom: 0.65rem; }
  .objectives ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.45rem; }
  .objectives li { display: flex; align-items: flex-start; gap: 0.55rem; font-size: 0.88rem; color: var(--ink-soft); line-height: 1.4; }
  .objectives li svg { width: 14px; height: 14px; color: var(--green-strong); flex: none; margin-top: 0.18rem; }

  .lesson-body { margin-bottom: 1.5rem; }
  .lesson-body h2 { font-size: 0.95rem; font-weight: 700; font-family: 'Plex Sans', sans-serif; margin-bottom: 0.7rem; }
  .lesson-body p { color: var(--ink-soft); font-size: 0.96rem; line-height: 1.65; margin-bottom: 0.85rem; }

  .lesson-nav { display: flex; justify-content: space-between; align-items: center; gap: 1rem; margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--line); }
  .lesson-nav .side { min-width: 0; }
  .lesson-nav .side.right { text-align: right; }
  .lesson-nav a { display: block; text-decoration: none; }
  .lesson-nav .dir { font-size: 0.7rem; color: var(--ink-faint); font-weight: 500; }
  .lesson-nav .t { font-size: 0.88rem; color: var(--ink); font-weight: 600; margin-top: 0.15rem; }
  .lesson-nav a:hover .t { color: var(--green-strong); }

  .locked-lesson { background: var(--surface-2); border-radius: 8px; padding: 2rem 1.5rem; text-align: center; }
  .locked-lesson svg { width: 32px; height: 32px; color: var(--ink-faint); margin-bottom: 0.9rem; }
  .locked-lesson p { color: var(--ink-soft); font-size: 0.95rem; margin-bottom: 1.25rem; max-width: 42ch; margin-left: auto; margin-right: auto; }

  .preview-cta { background: var(--navy); color: var(--navy-ink); border-radius: 10px; padding: clamp(1.75rem, 5vw, 2.5rem); text-align: center; margin-top: 2.5rem; }
  .preview-cta h2 { color: var(--navy-ink); font-size: 1.3rem; margin-bottom: 0.6rem; }
  .preview-cta p { color: var(--navy-ink-soft); font-size: 0.95rem; margin-bottom: 1.5rem; max-width: 50ch; margin-left: auto; margin-right: auto; }
  .preview-cta .hero-cta { justify-content: center; margin-top: 0; }

  .whats-capture {
    display: flex; align-items: center; gap: 0.9rem; flex-wrap: wrap;
    background: var(--surface-2); border: 1px solid var(--line); border-radius: 8px;
    padding: 0.9rem 1.1rem; margin-bottom: 1.5rem;
  }
  .whats-capture.is-deferred { display: none; }
  .whats-capture.is-visible { display: flex; animation: capture-in .22s ease-out; }
  .whats-capture .txt { flex: 1; min-width: 220px; }
  .whats-capture .txt strong { display: block; font-size: 0.9rem; color: var(--ink); margin-bottom: 0.15rem; }
  .whats-capture .txt span { font-size: 0.8rem; color: var(--ink-soft); }
  .whats-capture form { display: flex; gap: 0.5rem; flex-wrap: wrap; }
  .whats-capture input[type="tel"], .whats-capture input[type="email"] {
    font-family: 'Plex Sans', sans-serif; font-size: 0.88rem; padding: 0.55rem 0.75rem;
    border: 1px solid var(--line); border-radius: 6px; background: var(--surface); color: var(--ink); width: 170px; max-width: 100%; flex: 1 1 150px;
  }
  .whats-capture .dismiss {
    font-size: 0.78rem; color: var(--ink-faint); background: none; border: none; cursor: pointer; text-decoration: underline;
  }
  .whats-capture.done { color: var(--green-strong); font-weight: 600; }
  @keyframes capture-in { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

  .sidebar-backdrop { display: none; }
  @media (max-width: 560px) {
    .student-topbar { padding-inline: 0.75rem; }
    .student-brand span { font-size: 0.8rem; }
    .student-brand { min-width: 0; }
    .student-brand span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .student-topbar > div:first-child { min-width: 0; }
    .topbar-actions { gap: 0.4rem; }
    .topbar-actions .btn-ghost { display: none; }
    .topbar-actions .btn-primary { padding: 0.55rem 0.75rem; font-size: 0.8rem; }
  }
  @media (max-width: 900px) {
    .app-shell { grid-template-columns: 1fr; }
    .app-sidebar {
      position: fixed; top: 53px; bottom: 0; left: 0; width: 320px; max-width: 88vw;
      transform: translateX(-100%); transition: transform 0.22s ease; z-index: 50; height: auto;
    }
    .app-sidebar.open { transform: translateX(0); }
    .sidebar-toggle { display: flex; }
    .sidebar-backdrop.open { display: block; position: fixed; inset: 53px 0 0 0; background: rgba(6,10,20,0.5); z-index: 45; }
  }
</style>
</head>
<body>
<?php require_once __DIR__ . '/inc/banner_black_friday.php'; echo bf_banner('aula-gratis'); ?>

<div class="student-topbar">
  <div style="display:flex; align-items:center; gap:0.75rem;">
    <button class="sidebar-toggle" id="sidebarToggle" aria-label="Abrir módulos" aria-expanded="false">
      <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
    </button>
    <a class="student-brand" href="/curso-power-bi.php">
      <img src="/assets/img/logo.jpg" alt="Tech Santos BR" width="500" height="392" />
      <span>TECH <em>SANTOS BR</em> · Prévia gratuita</span>
    </a>
  </div>
  <div class="topbar-actions">
    <a class="btn btn-ghost on-light" href="/login.php">Já é aluno? Entrar</a>
    <a class="btn btn-primary" href="/comprar.php">Matricule-se</a>
  </div>
</div>

<div class="sidebar-backdrop" id="sidebarBackdrop"></div>

<div class="app-shell">
  <aside class="app-sidebar" id="appSidebar">
    <div class="sidebar-progress">
      <div class="label"><span>Prévia gratuita</span><span id="progressCount">3/46 liberadas</span></div>
      <div class="bar"><span style="width:6.5%"></span></div>
    </div>
    <nav id="sidebarNav"></nav>
  </aside>

  <main class="app-main" id="appMain"></main>
</div>

<script>
// Combo Mês dos Professores: faixa + botão de compra abaixo do player enquanto a promo vale.
const COMBO_HTML = <?= json_encode($comboAtivo ? promo_combo_banner() . '<div class="combo-cta"><a class="btn btn-primary" href="/comprar.php" data-course-cta="aula_gratis_combo">Quero o combo Power BI + Excel</a></div>' : '', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
// Aula 1 é uma aula prática (mesclar consultas, o "PROCV do Power Query") e não o tour do curso:
// quem chega por um Reel de técnica precisa ver técnica logo de cara (36 visitas e 1 play em 14 dias com o tour).
// 09/12/2026: as 3 aulas grátis passam a ser as mais longas do curso (37, 30 e 20 min), a pedido do dono.
const FREE_LESSON_IDS = ['construindo-visualizacoes', 'enriquecendo-relatorios', 'importancia-modelagem'];
// Só estas aulas têm legenda em /assets/legendas/; sem o arquivo, o <track> vira 404.
const LEGENDA_IDS = ['mesclar-consultas'];
</script>
<script src="/assets/js/course-data.js"></script>
<script>

const flat = [];
COURSE.forEach(m => m.lessons.forEach(l => flat.push({ moduleId: m.id, moduleTitle: m.title, kind: m.kind, ...l })));

let openModule = COURSE[0].id;

const ICON_PLAY = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M10 9l5 3-5 3z" fill="currentColor" stroke="none"/></svg>';
const ICON_CHECK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12l5 5 11-11"/></svg>';
const ICON_CHEV = '<svg class="chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>';
const ICON_LOCK = '<svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 018 0v3"/></svg>';

function isFree(lessonId) { return FREE_LESSON_IDS.includes(lessonId); }

// Aula 1 é aberta; as outras aulas grátis pedem o WhatsApp antes (portão
// leve, via localStorage — o objetivo é gerar lead, não proteger o vídeo).
const GATED_LESSON_IDS = FREE_LESSON_IDS.slice(1);
const WHATS_DONE_KEY = 'ts_whats_lead_done';
function storageGet(key) { try { return localStorage.getItem(key); } catch { return null; } }
function storageSet(key, value) { try { localStorage.setItem(key, value); } catch {} }
// Link dos e-mails de nutrição (?liberado=1): o lead já deixou o contato, então libera as aulas em qualquer aparelho.
if (new URLSearchParams(location.search).get('liberado') === '1') { try { localStorage.setItem(WHATS_DONE_KEY, '1'); } catch (e) {} }
function isUnlocked() { return !!storageGet(WHATS_DONE_KEY); }
function isGated(lessonId) { return GATED_LESSON_IDS.includes(lessonId) && !isUnlocked(); }
function leadAttribution() {
  const params = new URLSearchParams(window.location.search);
  const stored = typeof window.techSantosAttribution === 'function' ? window.techSantosAttribution() : {};
  const safeValue = (value, fallback) => (value || fallback).toLowerCase().replace(/[^a-z0-9_-]/g, '').slice(0, 60);
  const source = safeValue(params.get('utm_source') || stored.campaign_source, 'direct');
  const medium = safeValue(params.get('utm_medium') || stored.campaign_medium, 'none');
  const campaign = safeValue(params.get('utm_campaign') || stored.campaign_name, 'none');
  const content = safeValue(params.get('utm_content') || stored.campaign_content, 'none');
  return {
    origin: ['aula-gratis', source, medium, campaign, content].join('|').slice(0, 100),
    source, medium, campaign, content
  };
}

function whatsCaptureHtml(gate) {
  if (isUnlocked()) return '';
  const title = gate ? 'Libere esta aula grátis' : 'Libere as próximas 2 aulas grátis';
  const text = gate
    ? 'Deixe seu WhatsApp e assista agora às aulas 2 e 3 do curso — sem cadastro, sem cartão.'
    : 'Deixe seu WhatsApp para liberar as aulas 2 e 3 agora e receber dicas práticas de Power BI.';
  return `
    <div class="whats-capture is-visible${gate ? ' whats-gate' : ''}" id="whatsCapture" aria-live="polite">
      <div class="txt">
        <strong>${title}</strong>
        <span>${text}</span>
      </div>
      <form id="whatsCaptureForm">
        <input type="tel" id="whatsCaptureInput" aria-label="WhatsApp com DDD" placeholder="(DDD) 9xxxx-xxxx" autocomplete="tel" required>
        <input type="email" id="whatsCaptureEmail" aria-label="E-mail (opcional)" placeholder="E-mail (opcional)" autocomplete="email">
        <button class="btn btn-primary" type="submit" style="font-size:0.85rem;padding:0.55rem 1rem;">Liberar aulas</button>
        ${gate ? '' : '<button class="dismiss" type="button" id="whatsCaptureDismiss">Agora não</button>'}
      </form>
    </div>
  `;
}

function revealWhatsCapture() {
  const card = document.getElementById('whatsCapture');
  if (card) card.classList.add('is-visible');
}

function wireWhatsCapture() {
  const form = document.getElementById('whatsCaptureForm');
  const dismissBtn = document.getElementById('whatsCaptureDismiss');
  const card = document.getElementById('whatsCapture');
  if (!form || !card) return;

  if (dismissBtn) dismissBtn.addEventListener('click', () => card.remove());
  document.getElementById('whatsCaptureInput').addEventListener('input', (e) => e.target.setCustomValidity(''));

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const input = document.getElementById('whatsCaptureInput');
    const telefone = input.value.trim();
    const emailInput = document.getElementById('whatsCaptureEmail');
    const email = emailInput ? emailInput.value.trim() : '';
    const submitBtn = form.querySelector('button[type="submit"]');
    submitBtn.disabled = true;
    try {
      const attribution = leadAttribution();
      const res = await fetch('/capturar_whatsapp_lead.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ telefone, email, origem: attribution.origin }),
      });
      if (res.ok) {
        if (typeof window.techSantosTrack === 'function') {
          window.techSantosTrack('generate_lead', {
            method: 'whatsapp',
            lead_source: attribution.source,
            campaign_medium: attribution.medium,
            campaign_name: attribution.campaign,
            campaign_content: attribution.content
          }, 'Lead', true);
        }
        storageSet(WHATS_DONE_KEY, '1');
        const currentId = currentLessonId();
        if (GATED_LESSON_IDS.includes(currentId)) {
          renderLesson(currentId);
          return;
        }
        card.classList.add('done');
        card.innerHTML = `<div class="txt"><strong>Aulas liberadas! ✓</strong><span>As aulas 2 e 3 já estão disponíveis. <a href="#${GATED_LESSON_IDS[0]}">Assistir a próxima aula →</a></span></div>`;
      } else {
        submitBtn.disabled = false;
        input.setCustomValidity('Confere o número e tenta de novo.');
        input.reportValidity();
      }
    } catch {
      submitBtn.disabled = false;
    }
  });
}

// Monta o caminho por partes: um literal "/assets/legendas/${...}.vtt" no HTML vira 404 no Search Console.
function legendaUrl(id) {
  return ['', 'assets', 'legendas', id].join('/') + '.vtt?v=20261016';
}

function renderSidebar(currentId) {
  const nav = document.getElementById('sidebarNav');
  nav.innerHTML = COURSE.map(mod => {
    const isOpen = mod.id === openModule;
    const freeCount = mod.lessons.filter(l => isFree(l.id)).length;
    return `
    <div class="sidebar-module${isOpen ? ' open' : ''}" data-module="${mod.id}">
      <button class="sidebar-module-head" data-toggle="${mod.id}">
        <span>${mod.title}</span>
        <span style="display:flex;align-items:center;gap:0.5rem;">
          ${freeCount ? `<span class="count">${freeCount} grátis</span>` : ''}
          ${ICON_CHEV}
        </span>
      </button>
      <div class="sidebar-module-lessons">
        ${mod.lessons.map(l => {
          const free = isFree(l.id);
          const active = l.id === currentId;
          return `<button class="sidebar-lesson${active ? ' active' : ''}${free ? ' free' : ' locked'}" data-lesson="${l.id}">
            <span class="check">${free ? ICON_CHECK : ICON_LOCK}</span>
            <span class="type-icon">${ICON_PLAY}</span>
            <span class="lbl">${l.title}</span>
          </button>`;
        }).join('')}
      </div>
    </div>`;
  }).join('');

  nav.querySelectorAll('.sidebar-lesson').forEach(btn => {
    btn.addEventListener('click', () => { location.hash = btn.dataset.lesson; closeSidebarMobile(); });
  });
  nav.querySelectorAll('[data-toggle]').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = btn.dataset.toggle;
      openModule = openModule === id ? null : id;
      renderSidebar(currentId);
    });
  });
}

function renderLesson(id) {
  let idx = flat.findIndex(l => l.id === id);
  if (idx === -1) idx = 0;
  const lesson = flat[idx];
  const prev = flat[idx - 1];
  const next = flat[idx + 1];
  const main = document.getElementById('appMain');
  openModule = lesson.moduleId;

  let mediaBlock;
  if (isFree(lesson.id) && isGated(lesson.id)) {
    mediaBlock = `
      <div class="locked-lesson">
        ${ICON_LOCK.replace('width="13" height="13"', 'width="32" height="32"')}
        <p><strong>${lesson.title}</strong><br>Aula grátis — falta só um passo para assistir.</p>
      </div>
      ${whatsCaptureHtml(true)}
    `;
  } else if (isFree(lesson.id)) {
    const autoMuted = lesson.id === FREE_LESSON_IDS[0];
    mediaBlock = `
      <div class="free-steps"><span><b>1</b>Assista à aula 1 agora</span><span><b>2</b>Deixe seu WhatsApp</span><span><b>3</b>Libere as aulas 2 e 3</span></div>
      <div class="player">
        <video class="player-video" controls preload="${autoMuted ? 'auto' : 'metadata'}" playsinline ${autoMuted ? 'muted autoplay' : ''}>
          <source src="https://media.techsantos.com.br/previews/${lesson.id}.mp4#t=0.5" type="video/mp4">
          ${LEGENDA_IDS.includes(lesson.id) ? `<track kind="captions" srclang="pt-BR" label="Português" src="${legendaUrl(lesson.id)}" ${autoMuted ? 'default' : ''}>` : ''}
        </video>
        <div class="player-placeholder">
          <div class="play-btn">${ICON_PLAY.replace('<svg ', '<svg width="18" height="18" ')}</div>
          <div class="caption"><span>${lesson.title}</span><span>Amostra gratuita</span></div>
        </div>
        ${autoMuted ? '<button class="unmute-btn" type="button" id="unmuteBtn">🔊 Toque para ouvir a aula</button>' : ''}
      </div>
      ${COMBO_HTML}
      ${whatsCaptureHtml()}
      ${lesson.objetivos ? `
      <div class="objectives">
        <div class="kicker">O que você vai aprender</div>
        <ul>${lesson.objetivos.map(o => `<li>${ICON_CHECK}<span>${o}</span></li>`).join('')}</ul>
      </div>` : ''}
      <div class="lesson-body">
        <h2>Sobre esta aula</h2>
        <p>${lesson.desc}</p>
        ${lesson.body ? `<p>${lesson.body}</p>` : ''}
      </div>
    `;
  } else {
    mediaBlock = `
      <div class="locked-lesson">
        ${ICON_LOCK.replace('width="13" height="13"', 'width="32" height="32"')}
        <p><strong>${lesson.title}</strong><br>${lesson.desc || 'Esta aula é exclusiva para quem já se matriculou.'}</p>
        <a class="btn btn-primary" href="/comprar.php">Matricule-se pra desbloquear</a>
      </div>
    `;
  }

  main.innerHTML = `
    <p class="lesson-breadcrumb">${lesson.moduleTitle}</p>
    <h1 class="lesson-title">${lesson.title}</h1>
    ${mediaBlock}
    <div class="lesson-nav">
      <div class="side">${prev ? `<a href="#${prev.id}"><span class="dir">← Anterior</span><span class="t">${prev.title}</span></a>` : ''}</div>
      <div class="side right">${next ? `<a href="#${next.id}"><span class="dir">Próxima →</span><span class="t">${next.title}</span></a>` : ''}</div>
    </div>
    <div class="preview-cta">
      <h2>Gostou? O curso completo tem mais 43 aulas como essas.</h2>
      ${COMBO_HTML ? '<p><strong>Até 31/10:</strong> comprando o Power BI, o curso de Excel completo vem junto, de presente.</p>' : ''}
      <p>13 módulos, do primeiro conceito de modelagem até relatórios publicados — com avaliações por módulo e certificado de conclusão.</p>
      <div class="hero-cta">
        <a class="btn btn-primary" href="/comprar.php" data-course-cta="aula_gratis_final_buy">${COMBO_HTML ? 'Comprar e levar o Excel de presente' : 'Comprar o curso'}</a>
        <a class="btn btn-ghost" href="https://wa.me/5564992905785?text=${encodeURIComponent('Olá! Assisti a aula grátis do curso de Power BI e tenho uma dúvida antes de comprar.')}" target="_blank" rel="noopener">Falar no WhatsApp</a>
      </div>
    </div>
  `;

  const videoEl = main.querySelector('.player-video');
  // Legenda ligada enquanto o vídeo está mudo (autoplay); com som, fica no botão CC do player.
  if (videoEl && videoEl.textTracks && videoEl.textTracks[0]) {
    const syncCaptions = () => { videoEl.textTracks[0].mode = videoEl.muted ? 'showing' : 'hidden'; };
    syncCaptions();
    videoEl.addEventListener('volumechange', syncCaptions);
  }
  const placeholderEl = main.querySelector('.player-placeholder');
  if (videoEl && placeholderEl) {
    const progressSent = new Set();
    const hidePlaceholder = () => { placeholderEl.style.display = 'none'; };
    const lessonParams = () => ({
      lesson_id: lesson.id,
      lesson_title: lesson.title,
      content_type: 'free_lesson'
    });
    const unmuteBtn = main.querySelector('#unmuteBtn');
    const userStarted = () => !videoEl.muted || !unmuteBtn;
    if (unmuteBtn) {
      unmuteBtn.addEventListener('click', () => {
        videoEl.muted = false;
        videoEl.currentTime = 0;
        unmuteBtn.remove();
        hidePlaceholder();
        const p = videoEl.play();
        if (p && typeof p.catch === 'function') p.catch(() => {});
        if (!progressSent.has('start')) {
          progressSent.add('start');
          if (typeof window.techSantosTrack === 'function') window.techSantosTrack('video_start', lessonParams(), 'FreeLessonStarted', false);
        }
      });
      videoEl.addEventListener('volumechange', () => { if (!videoEl.muted && unmuteBtn.isConnected) unmuteBtn.remove(); });
    }
    videoEl.addEventListener('play', () => {
      if (!userStarted()) return;
      if (progressSent.has('start')) return;
      progressSent.add('start');
      if (typeof window.techSantosTrack === 'function') {
        window.techSantosTrack('video_start', lessonParams(), 'FreeLessonStarted', false);
      }
    });
    videoEl.addEventListener('timeupdate', () => {
      if (!videoEl.duration) return;
      const percent = Math.floor((videoEl.currentTime / videoEl.duration) * 100);
      // Quem assiste sem som (autoplay mudo com legenda) também conta: antes isso não era medido.
      if (!userStarted()) {
        [10, 30, 60].forEach((sec) => {
          const key = 'm' + sec;
          if (videoEl.currentTime >= sec && !progressSent.has(key)) {
            progressSent.add(key);
            if (typeof window.techSantosTrack === 'function') window.techSantosTrack('video_muted_watch', { ...lessonParams(), seconds: sec });
          }
        });
        return;
      }
      [25, 50, 75].forEach((milestone) => {
        const key = String(milestone);
        if (percent >= milestone && !progressSent.has(key)) {
          progressSent.add(key);
          if (typeof window.techSantosTrack === 'function') {
            window.techSantosTrack('video_progress', { ...lessonParams(), video_percent: milestone });
          }
        }
      });
      if (percent >= 25) revealWhatsCapture();
    });
    videoEl.addEventListener('ended', () => {
      if (progressSent.has('complete')) return;
      progressSent.add('complete');
      if (typeof window.techSantosTrack === 'function') {
        window.techSantosTrack('video_complete', lessonParams(), 'FreeLessonCompleted', false);
      }
      revealWhatsCapture();
    });
    // Antes o <video> ficava display:none até o 'loadedmetadata' e a capa
    // não era clicável. No navegador interno do Instagram/Facebook e no
    // Chrome mobile com economia de dados o preload não acontece antes de um
    // toque, então o vídeo nunca aparecia: 25 visitantes em 90 dias, 2 plays.
    // Agora o vídeo fica sempre no DOM e a capa é o botão de play.
    placeholderEl.addEventListener('click', () => {
      hidePlaceholder();
      const p = videoEl.play();
      if (p && typeof p.catch === 'function') p.catch(() => {});
    });
    videoEl.addEventListener('loadedmetadata', hidePlaceholder);
    videoEl.addEventListener('play', hidePlaceholder);
  }
  // O pedido de WhatsApp não pode depender só do vídeo: aparece também
  // depois de 20s na aula, mesmo sem play.
  clearTimeout(window.__tsCaptureTimer);
  window.__tsCaptureTimer = setTimeout(revealWhatsCapture, 20000);
  wireWhatsCapture();

  renderSidebar(lesson.id);
  document.title = `${lesson.title} — Prévia gratuita — TECH SANTOS BR`;
  window.scrollTo({ top: 0, behavior: 'instant' in window ? 'instant' : 'auto' });
}

function currentLessonId() {
  const h = location.hash.replace('#', '');
  const lesson = flat.find(l => l.id === h);
  return lesson ? h : FREE_LESSON_IDS[0];
}

window.addEventListener('hashchange', () => renderLesson(currentLessonId()));
renderLesson(currentLessonId());

const sidebarEl = document.getElementById('appSidebar');
const backdropEl = document.getElementById('sidebarBackdrop');
const toggleBtn = document.getElementById('sidebarToggle');
function openSidebarMobile() { sidebarEl.classList.add('open'); backdropEl.classList.add('open'); toggleBtn.setAttribute('aria-expanded', 'true'); }
function closeSidebarMobile() { sidebarEl.classList.remove('open'); backdropEl.classList.remove('open'); toggleBtn.setAttribute('aria-expanded', 'false'); }
toggleBtn.addEventListener('click', () => sidebarEl.classList.contains('open') ? closeSidebarMobile() : openSidebarMobile());
backdropEl.addEventListener('click', closeSidebarMobile);
</script>
</body>
</html>
