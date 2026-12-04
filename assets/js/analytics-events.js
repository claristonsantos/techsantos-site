(function () {
  'use strict';

  // Algumas páginas (ex.: comprar.php) incluem este arquivo 2x — via
  // inc/google-analytics.php e no fim do body — o que duplicava eventos.
  if (window.techSantosTrack) return;

  const sent = new Set();
  const attributionKey = 'ts_campaign_attribution_v1';
  const campaignMap = {
    utm_source: 'campaign_source',
    utm_medium: 'campaign_medium',
    utm_campaign: 'campaign_name',
    utm_content: 'campaign_content',
    utm_term: 'campaign_term'
  };

  const clean = (params) => Object.fromEntries(Object.entries(params || {}).filter(([, value]) => value !== undefined && value !== null && value !== ''));
  const safeCampaignValue = (value) => String(value || '').toLowerCase().replace(/[^a-z0-9_-]/g, '').slice(0, 100);

  function readStoredAttribution(storage) {
    try {
      const raw = storage.getItem(attributionKey);
      if (!raw) return {};
      const value = JSON.parse(raw);
      const maxAge = 90 * 24 * 60 * 60 * 1000;
      if (!value._stored_at || Date.now() - value._stored_at > maxAge) {
        storage.removeItem(attributionKey);
        return {};
      }
      const { _stored_at, ...publicAttribution } = value;
      return publicAttribution;
    } catch (_) {
      return {};
    }
  }

  function saveAttribution(value) {
    const serialized = JSON.stringify({ ...value, _stored_at: Date.now() });
    try { sessionStorage.setItem(attributionKey, serialized); } catch (_) {}
    try { localStorage.setItem(attributionKey, serialized); } catch (_) {}
  }

  function captureAttribution() {
    const query = new URLSearchParams(window.location.search);
    const current = {};
    Object.entries(campaignMap).forEach(([utm, property]) => {
      const value = safeCampaignValue(query.get(utm));
      if (value) current[property] = value;
    });

    if (Object.keys(current).length) {
      const value = {
        ...current,
        campaign_landing_page: window.location.pathname
      };
      saveAttribution(value);
      return value;
    }

    return {
      ...readStoredAttribution(localStorage),
      ...readStoredAttribution(sessionStorage)
    };
  }

  const attribution = captureAttribution();
  window.techSantosAttribution = function () { return { ...attribution }; };

  // Primeiro contato (sem UTM): de onde a pessoa chegou ao site pela 1ª vez.
  // Fica separado da atribuição de campanha para não poluir os eventos do GA4;
  // só o formulário de compra lê (comprar.php grava no pedido quando não há UTM).
  const firstTouchKey = 'ts_first_touch_v1';
  function captureFirstTouch() {
    try {
      const raw = localStorage.getItem(firstTouchKey);
      if (raw) {
        const v = JSON.parse(raw);
        if (v && v.at && Date.now() - v.at < 90 * 24 * 60 * 60 * 1000) return v;
      }
    } catch (_) {}
    let ref = '';
    try {
      const host = document.referrer ? new URL(document.referrer).hostname.toLowerCase() : '';
      if (host && !/(^|\.)techsantos\.com\.br$/.test(host)) ref = host;
    } catch (_) {}
    const ua = navigator.userAgent || '';
    const app = /Instagram/i.test(ua) ? 'instagram-app' : /FBAN|FBAV|FB_IAB/i.test(ua) ? 'facebook-app'
      : /musical_ly|BytedanceWebview|TikTok/i.test(ua) ? 'tiktok-app' : /LinkedInApp/i.test(ua) ? 'linkedin-app'
      : /WhatsApp/i.test(ua) ? 'whatsapp-app' : /Threads/i.test(ua) ? 'threads-app' : '';
    const v = { ref: ref.slice(0, 100), app, landing: window.location.pathname.slice(0, 150), at: Date.now() };
    try { localStorage.setItem(firstTouchKey, JSON.stringify(v)); } catch (_) {}
    return v;
  }
  const firstTouch = captureFirstTouch();
  window.techSantosFirstTouch = function () { return { ...firstTouch }; };

  window.techSantosTrack = function (eventName, params, metaEventName, metaStandard, metaOptions) {
    const eventParams = clean({ ...attribution, ...(params || {}) });
    if (typeof window.gtag === 'function') window.gtag('event', eventName, eventParams);
    if (typeof window.fbq === 'function' && metaEventName) window.fbq(metaStandard ? 'track' : 'trackCustom', metaEventName, eventParams, metaOptions || {});
    if (typeof window.tsTikTok === 'function' && metaEventName && metaStandard) window.tsTikTok(metaEventName, eventParams, metaOptions && metaOptions.eventID);
  };

  // Links/forms que saem da página na mesma aba descarregam antes do gtag
  // despachar o hit — o evento se perde (course_cta_click nunca chegou ao GA4).
  // Segura a navegação até o event_callback, com timeout caso o gtag esteja
  // bloqueado (adblock) e o callback nunca venha.
  function trackThenGo(eventName, params, go) {
    let done = false;
    const proceed = () => { if (!done) { done = true; go(); } };
    if (typeof window.gtag !== 'function') return proceed();
    window.gtag('event', eventName, clean({ ...attribution, ...(params || {}), event_callback: proceed, event_timeout: 800 }));
    setTimeout(proceed, 1000);
  }

  function once(key, eventName, params, metaEventName, metaStandard) {
    if (sent.has(key)) return;
    sent.add(key);
    window.techSantosTrack(eventName, params, metaEventName, metaStandard);
  }

  const path = window.location.pathname.toLowerCase();
  const course = { currency: 'BRL', items: [{ item_id: 'power-bi', item_name: 'Curso Power BI', item_category: 'Curso online' }] };
  if (path.endsWith('/curso-power-bi.php')) once('course_view', 'view_item', course);
  if (path.endsWith('/aula-gratis.php')) once('free_preview_view', 'free_preview_viewed', { content_name: '3 aulas grátis — Curso Power BI' }, 'ViewContent', true);
  const checkoutData = window.tsCheckout || course;
  if (path.endsWith('/comprar.php')) once('checkout_view', 'view_item', checkoutData);

  document.addEventListener('click', function (event) {
    const link = event.target.closest('a[href]');
    if (!link) return;
    const href = link.getAttribute('href') || '';
    const courseCta = link.getAttribute('data-course-cta');
    if (courseCta) {
      const ctaParams = {
        cta_position: courseCta,
        link_url: link.href,
        link_text: (link.textContent || '').trim().slice(0, 100),
        page_path: path
      };
      const leavesPage = !href.startsWith('#') && link.target !== '_blank' &&
        !event.metaKey && !event.ctrlKey && !event.shiftKey && event.button === 0;
      if (leavesPage) {
        event.preventDefault();
        trackThenGo('course_cta_click', ctaParams, function () { window.location.href = link.href; });
      } else {
        window.techSantosTrack('course_cta_click', ctaParams);
      }
    }
    if (/^(https?:\/\/)?(wa\.me|api\.whatsapp\.com)\//i.test(href)) {
      window.techSantosTrack('contact', {
        method: 'whatsapp',
        link_url: link.href,
        link_text: (link.textContent || '').trim().slice(0, 100),
        page_path: path
      }, 'Contact', true);
    }
  });

  // Envio do formulário de matrícula = passo final antes do redirect para o
  // Mercado Pago. Só conta com os campos obrigatórios preenchidos (a validação
  // de CPF/telefone continua no servidor).
  if (path.endsWith('/comprar.php')) {
    const form = document.querySelector('form[method="post"]');
    if (form) {
      const begin = () => once('checkout_start', 'begin_checkout', checkoutData, 'InitiateCheckout', true);
      form.addEventListener('focusin', begin);
      form.addEventListener('submit', function (event) {
        if (form.dataset.tracked) return;
        const filled = ['nome', 'email', 'telefone'].every((name) => (form.elements[name] && form.elements[name].value.trim() !== ''));
        if (!filled) return;
        begin(); // aluno logado vem com os campos preenchidos e pode enviar sem focar nenhum
        event.preventDefault();
        form.dataset.tracked = '1';
        trackThenGo('add_payment_info', checkoutData, function () { form.submit(); });
      });
    }
  }

  // Combo dos 4 cursos (Natal; URL antiga da Black Friday continua valendo): visita e checkout.
  if (path.endsWith('/combo-natal.php') || path.endsWith('/black-friday.php')) {
    const combo = { currency: 'BRL', value: 119.9, items: [{ item_id: 'combo-natal-2026', item_name: 'Combo de Natal 4 cursos', item_category: 'Combo' }] };
    once('bf_view', 'view_item', combo);
    const checkout = document.querySelector('form[method="post"]:not(.bf-lform)');
    if (checkout) {
      let started = false;
      checkout.addEventListener('focusin', function () {
        if (started) return;
        started = true;
        once('bf_begin', 'begin_checkout', { ...combo, content_name: 'Combo de Natal 4 cursos' }, 'InitiateCheckout', true);
      });
      checkout.addEventListener('submit', function (event) {
        if (checkout.dataset.tracked) return;
        const filled = ['nome', 'email', 'telefone'].every((name) => (checkout.elements[name] && checkout.elements[name].value.trim() !== ''));
        if (!filled) return;
        event.preventDefault();
        checkout.dataset.tracked = '1';
        trackThenGo('add_payment_info', combo, function () { checkout.submit(); });
      });
    }
    const lembrete = document.querySelector('form.bf-lform');
    if (lembrete) {
      lembrete.addEventListener('submit', function (event) {
        if (lembrete.dataset.tracked) return;
        if (!lembrete.elements.l_email || lembrete.elements.l_email.value.trim() === '') return;
        event.preventDefault();
        lembrete.dataset.tracked = '1';
        trackThenGo('generate_lead', { lead_source: 'black_friday_me_avise' }, function () { lembrete.submit(); });
      });
    }
  }
})();
