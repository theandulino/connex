/* CONNEX client script — progressive enhancement; every feature also works without JS. */
(() => {
  'use strict';

  const body = document.body;
  const csrf = body.dataset.csrf || '';
  const base = body.dataset.base || '';
  const api = (params) => `${base}/api/?${new URLSearchParams(params)}`;
  const isStandalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

  /* ---------- Service worker (offline + installable) ---------- */
  if ('serviceWorker' in navigator) {
    addEventListener('load', () => {
      navigator.serviceWorker.register(`${base}/sw.js`, { scope: `${base}/` }).catch(() => {});
    });
  }

  // Installed app opened on the marketing page → jump straight into the app.
  if (isStandalone && location.pathname === `${base}/` && body.classList.contains('landing')) {
    location.replace(`${base}/home/`);
  }

  async function postJSON(url, data) {
    const res = await fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf },
      body: data instanceof FormData ? data : new URLSearchParams(data),
    });
    const json = await res.json().catch(() => ({ ok: false, error: 'Unerwartete Antwort.' }));
    if (!res.ok || json.ok === false) throw new Error(json.error || 'Fehler');
    return json;
  }

  function toast(message, type = 'info') {
    const box = document.querySelector('.toasts');
    if (!box) return;
    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.textContent = message;
    box.appendChild(el);
    setTimeout(() => el.remove(), 4500);
  }

  document.querySelectorAll('.toast').forEach((t) => setTimeout(() => t.remove(), 4500));

  /* ---------- Selects that save right away (admin role picker) ---------- */
  document.addEventListener('change', (e) => {
    if (e.target.matches?.('select[data-autosubmit-select]')) e.target.form?.requestSubmit ? e.target.form.requestSubmit() : e.target.form?.submit();
  });

  /* ---------- Page enter animation runs once, never for content added later ---------- */
  setTimeout(() => document.documentElement.classList.remove('enter'), 900);

  /* ---------- Liquid Glass tab bar: the glass drop glides to the tapped tab ---------- */
  const tabbar = document.querySelector('.tabbar');
  if (tabbar) {
    const drop = tabbar.querySelector('.tab-glass');
    const here = tabbar.dataset.tab;
    const from = sessionStorage.getItem('connex-tab');
    const glide = (toIdx) => {
      drop.classList.add('moving');
      tabbar.style.setProperty('--tab', toIdx);
    };
    // Came from another tab: start where we were and glide over.
    if (here !== undefined && from !== null && from !== here && drop) {
      drop.style.transition = 'none';
      tabbar.style.setProperty('--tab', from);
      void drop.offsetWidth;
      drop.style.transition = '';
      requestAnimationFrame(() => glide(here));
    }
    if (here !== undefined) sessionStorage.setItem('connex-tab', here);
    else sessionStorage.removeItem('connex-tab');
    drop?.addEventListener('animationend', () => drop.classList.remove('moving'));
  }

  /* ---------- Confirm dialogs ---------- */
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  }, true);

  /* ---------- Back button: behave like a native app ---------- */
  document.querySelectorAll('a[data-back]').forEach((a) => {   // only real links (the app bar's back arrow)
    a.addEventListener('click', (e) => {
      if (document.referrer && new URL(document.referrer).origin === location.origin && history.length > 1) {
        e.preventDefault();
        history.back();
      }
    });
  });

  // Runs fn once per element matching sel — again after live updates, only for new elements.
  const once = (sel, key, fn) => document.querySelectorAll(sel).forEach((el) => {
    if (el[key]) return;
    el[key] = true;
    fn(el);
  });

  /* ---------- Floating action button ---------- */
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-focus]');
    const target = btn && document.querySelector(btn.dataset.focus);
    if (!target) return;
    e.preventDefault();
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });
    setTimeout(() => target.focus(), 250);
  });

  /* ---------- Auto-growing textareas + character counters ---------- */
  function grow(t) {
    t.style.height = 'auto';
    t.style.height = `${Math.min(t.scrollHeight + 2, 240)}px`;
  }
  const updateCounter = (t) => {
    const out = document.querySelector(t.dataset.counter);
    if (out) out.textContent = `${t.value.length} / ${Number(t.getAttribute('maxlength')) || 0}`;
  };
  document.addEventListener('input', (e) => {
    if (e.target.matches?.('textarea[data-autogrow]')) grow(e.target);
    if (e.target.matches?.('[data-counter]')) updateCounter(e.target);
  });
  const bindCounters = () => once('[data-counter]', '__counter', updateCounter);
  bindCounters();

  /* ---------- Likes ---------- */
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest('form.like-form');
    if (!form || e.defaultPrevented) return;
    e.preventDefault();
    const btn = form.querySelector('button');
    btn.disabled = true;
    try {
      const res = await postJSON(api({ action: 'like' }), new FormData(form));
      btn.classList.toggle('liked', res.liked);
      btn.setAttribute('aria-pressed', String(res.liked));
      btn.querySelector('.like-count').textContent = res.count;
    } catch (err) {
      toast(err.message, 'error');
    } finally {
      btn.disabled = false;
    }
  });

  /* ---------- Live updates ---------- */
  // Every few seconds the page asks the server whether anything changed (see includes/live.php).
  // If so, it loads itself again in the background and merges only the differences into the
  // page — text people are typing, open sections, photo previews and the scroll position stay.
  const PULSE_MS = 4000;          // "anything new?" check
  // The more people are online, the longer the gap between background reloads — so the server
  // load stays about the same with 30 or 600 open pages (the WebSocket tells us how many: "n").
  let minRefreshMs = 4000;        // at most one background reload per 4 s (bursts of changes)
  let maxAgeMs = 60000;           // reload at least once a minute (times like "vor 2 Min.", "Jetzt")
  const setLoad = (n) => {
    if (typeof n !== 'number') return;
    // Measured: the server renders ~70 pages/s. n × 40 ms keeps background reloads at ≤ ~25/s.
    minRefreshMs = Math.min(45000, Math.max(4000, n * 40));
    maxAgeMs = Math.max(60000, n * 200);
  };
  // Which kinds of content this page shows (data-topics on <body>); '*' = everything.
  const pageTopics = (body.dataset.topics || '*').split(',');
  const concernsPage = (topics) => !Array.isArray(topics) || topics.includes('*') || pageTopics.includes('*') || topics.some((t) => pageTopics.includes(t));
  // Small changes the page can apply itself, without reloading.
  function applyPatch(patch) {
    if (patch?.like) {
      document.querySelectorAll(`#post-${Number(patch.like.post)} .like-count`).forEach((el) => { el.textContent = patch.like.count; });
    }
  }
  const live = body.dataset.live === '1';
  let rev = body.dataset.rev || '';
  let lastRefresh = Date.now();
  let refreshing = false;
  let refreshQueued = false;
  let pulsing = false;

  // Forms someone has started to fill in are never touched by a refresh.
  const markDirty = (e) => { const f = e.target.closest?.('form'); if (f) f.dataset.liveDirty = '1'; };
  document.addEventListener('input', markDirty, true);
  document.addEventListener('change', markDirty, true);

  function setBadges(data) {
    for (const [key, count] of Object.entries({ chat: (data.unread || 0) + (data.requests || 0), friends: data.requests || 0 })) {
      document.querySelectorAll(`[data-badge="${key}"]`).forEach((el) => {
        el.textContent = count;
        el.hidden = !count;
        if (el.classList.contains('count')) el.style.display = count ? '' : 'none';
      });
    }
    if ('setAppBadge' in navigator) {
      const total = (data.unread || 0) + (data.requests || 0);
      total ? navigator.setAppBadge(total).catch(() => {}) : navigator.clearAppBadge().catch(() => {});
    }
  }

  // Elements whose visibility/classes this script manages itself (install UI, paste buttons, …).
  const JS_OWNED = '[data-paste-into],[data-install],[data-install-help],.ios-hint,[data-state],[data-platform],[data-onboarding],[data-guest-only],[data-user-only],.install-card,[data-badge]';
  const KEEP_ATTRS = new Set(['value', 'checked', 'selected', 'open']);

  const keyOf = (el) => (el.nodeType === 1 ? (el.id || el.dataset.key || el.dataset.mid || '') : '');

  function syncAttrs(from, to) {
    const owned = from.matches(JS_OWNED);
    const isControl = /^(INPUT|TEXTAREA|SELECT|OPTION|DETAILS)$/.test(from.tagName) && from.type !== 'hidden';
    const skip = (name) => (owned && (name === 'hidden' || name === 'class' || name === 'style'))
      || (isControl && KEEP_ATTRS.has(name))
      || (from.tagName === 'TEXTAREA' && name === 'style');
    for (const { name } of [...from.attributes]) {
      if (!to.hasAttribute(name) && !skip(name)) from.removeAttribute(name);
    }
    for (const { name, value } of [...to.attributes]) {
      if (from.getAttribute(name) !== value && !skip(name)) from.setAttribute(name, value);
    }
    if (from.tagName === 'INPUT' && from.type === 'hidden' && from.value !== to.value) from.value = to.value;
  }

  const typing = () => !!document.activeElement?.matches?.('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea, select, [contenteditable]');

  function untouchable(el) {
    return el.nodeType === 1 && (
      el.hasAttribute('data-live-skip')
      || el.tagName === 'TEXTAREA'
      || (el.tagName === 'FORM' && (el.dataset.liveDirty === '1' || (typing() && el.contains(document.activeElement))))
      || el.classList.contains('photo-preview')
    );
  }

  function morph(from, to) {
    if (from.nodeType !== to.nodeType || from.nodeName !== to.nodeName) {
      from.replaceWith(to);
      return;
    }
    if (from.nodeType === 3 || from.nodeType === 8) {
      if (from.nodeValue !== to.nodeValue) from.nodeValue = to.nodeValue;
      return;
    }
    if (untouchable(from)) return;
    syncAttrs(from, to);
    morphChildren(from, to);
  }

  function morphChildren(from, to) {
    const oldKids = [...from.childNodes];
    const newKids = [...to.childNodes];
    const keyed = new Map();
    oldKids.forEach((n) => { const k = keyOf(n); if (k) keyed.set(k, n); });
    const used = new Set();
    let pointer = 0;
    const nextFree = () => {
      while (pointer < oldKids.length && (used.has(oldKids[pointer]) || keyOf(oldKids[pointer]))) pointer++;
      return oldKids[pointer];
    };
    let ref = from.firstChild;
    for (const n of newKids) {
      const k = keyOf(n);
      let match = k ? keyed.get(k) : nextFree();
      if (match && (used.has(match) || match.nodeName !== n.nodeName || (k && keyOf(match) !== k))) match = null;
      if (match) {
        used.add(match);
        if (match !== ref) from.insertBefore(match, ref);
        morph(match, n);
        ref = match.nextSibling;
      } else {
        if (n.nodeName === 'SCRIPT') continue;   // never run scripts from a background update
        const fresh = document.importNode(n, true);
        if (fresh.nodeType === 1 && k && from.isConnected) fresh.classList.add('live-new');
        from.insertBefore(fresh, ref);
        ref = fresh.nextSibling;
      }
    }
    oldKids.forEach((n) => {
      if (!used.has(n) && n.parentNode === from && !(n.nodeType === 1 && (n.hasAttribute('data-live-skip') || n.classList.contains('app-hint')))) n.remove();
    });
  }

  // Keeps what you are looking at in place when something is added above it.
  function keepScroll(run) {
    if (CSS.supports?.('overflow-anchor', 'auto')) { run(); return; }
    const anchor = [...document.querySelectorAll('main [id], main .card, main .post')].find((el) => el.getBoundingClientRect().top >= 0);
    const before = anchor?.getBoundingClientRect().top;
    run();
    if (anchor?.isConnected && before !== undefined) scrollBy(0, anchor.getBoundingClientRect().top - before);
  }

  async function refreshPage() {
    if (refreshing) { refreshQueued = true; return; }
    if (document.querySelector('.lightbox')) return;   // don't change the page under the photo viewer
    refreshing = true;
    lastRefresh = Date.now();
    try {
      const res = await fetch(location.href, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Live': '1' } });
      // Logged out, page gone or moved: leave the page as it is.
      if (!res.ok || res.redirected || !(res.headers.get('Content-Type') || '').includes('text/html')) return;
      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      if (doc.body.dataset.live !== '1') return;
      keepScroll(() => {
        for (const sel of ['#live-announcement', '#main', '.topbar nav', '.tabbar']) {
          const now = document.querySelector(sel);
          const next = doc.querySelector(sel);
          if (now && next) morphChildren(now, next);
          if (now && next && sel !== '#main') syncAttrs(now, next);
        }
      });
      rev = doc.body.dataset.rev || rev;
      if (doc.body.dataset.ws) document.body.dataset.ws = doc.body.dataset.ws;
      enhance();
      document.dispatchEvent(new CustomEvent('connex:refreshed'));
    } catch { /* offline */ } finally {
      refreshing = false;
      if (refreshQueued) { refreshQueued = false; setTimeout(refreshPage, minRefreshMs); }
    }
  }

  let refreshTimer = null;
  function scheduleRefresh() {
    if (refreshTimer) return;
    const wait = Math.max(0, minRefreshMs - (Date.now() - lastRefresh)) + Math.random() * Math.min(5000, 800 + minRefreshMs / 4);
    refreshTimer = setTimeout(() => { refreshTimer = null; refreshPage(); }, wait);
  }

  let lastPulse = 0;
  async function pulse() {
    if (!body.classList.contains('has-tabbar') || document.hidden || pulsing) return;
    pulsing = true;
    lastPulse = Date.now();
    try {
      const res = await fetch(api({ action: 'pulse' }), { credentials: 'same-origin', cache: 'no-store' });
      if (res.ok) {
        const data = await res.json();
        setBadges(data);
        if (data.rev && data.rev !== rev) {
          rev = data.rev;
          document.dispatchEvent(new CustomEvent('connex:changed'));
          if (live) scheduleRefresh();
        } else if (live && Date.now() - lastRefresh > maxAgeMs) {
          scheduleRefresh();
        }
      }
    } catch { /* offline */ }
    pulsing = false;
  }
  // WebSocket (bin/connex-ws.php): the server says "change" the moment something happens.
  // While it is connected, polling drops to a slow safety check; if it fails, polling takes over.
  let wsUrl = body.dataset.ws || '';
  let ws = null;
  let wsUp = false;
  let wsRetry = 1000;
  let wsTimer = null;
  function connectWS() {
    // A running video call needs the connection even while the tab is in the background.
    if (!wsUrl || ws || !('WebSocket' in window) || (document.hidden && !body.classList.contains('call-page')) || !navigator.onLine) return;
    try { ws = new WebSocket(wsUrl); } catch { ws = null; return; }
    // On (re)connect: one check, in case something changed while we were offline.
    ws.onopen = () => { wsUp = true; wsRetry = 1000; pulse(); document.dispatchEvent(new CustomEvent('connex:ws-open')); };
    ws.onmessage = (e) => {
      let m;
      try { m = JSON.parse(e.data); } catch { return; }
      setLoad(m.n);
      if (m.t === 'change') {
        applyPatch(m.patch);
        if (live && concernsPage(m.topics)) scheduleRefresh();
      } else if (m.t === 'user') {
        // Something of mine changed: badge counts (and e.g. the chat message) come right along.
        if (m.badges) setBadges(m.badges);
        document.dispatchEvent(new CustomEvent('connex:ws', { detail: m }));
        if (live) scheduleRefresh();
      } else if (m.t === 'typing') {
        document.dispatchEvent(new CustomEvent('connex:typing', { detail: m }));
      }
      // Everything else (e.g. video call signaling) goes to whoever listens (assets/js/call.js).
      document.dispatchEvent(new CustomEvent('connex:ws-msg', { detail: m }));
    };
    ws.onclose = () => {
      ws = null;
      wsUp = false;
      clearTimeout(wsTimer);
      wsTimer = setTimeout(connectWS, wsRetry + Math.random() * 1000);
      wsRetry = Math.min(wsRetry * 2, 60000);
    };
    ws.onerror = () => { try { ws?.close(); } catch { /* ignore */ } };
  }
  document.addEventListener('connex:refreshed', () => {
    // The page carries a fresh token; use it for the next (re)connect.
    wsUrl = document.body.dataset.ws || wsUrl;
  });
  if (body.classList.contains('has-tabbar')) connectWS();

  // Polling only while the WebSocket is not connected.
  setInterval(() => { if (!wsUp) pulse(); }, PULSE_MS);
  // Relative times ("vor 2 Min.", "Jetzt") still need a fresh copy now and then.
  setInterval(() => { if (live && !document.hidden && Date.now() - lastRefresh > maxAgeMs) scheduleRefresh(); }, 5000);
  const wsSend = (obj) => { if (wsUp && ws?.readyState === 1) { ws.send(JSON.stringify(obj)); return true; } return false; };
  window.connexWS = { send: wsSend, up: () => wsUp && ws?.readyState === 1, enabled: () => !!wsUrl };
  document.addEventListener('visibilitychange', () => { pulse(); if (!document.hidden) connectWS(); });
  addEventListener('online', () => { pulse(); connectWS(); });
  // Coming back from the back/forward cache: the page may be old.
  addEventListener('pageshow', (e) => { if (e.persisted) { lastRefresh = 0; pulse(); connectWS(); } });

  /* ---------- Chat ---------- */
  const log = document.getElementById('chat-log');
  if (log) {
    const withId = log.dataset.with;
    const form = document.getElementById('chat-form');
    const input = form.querySelector('textarea');
    let lastId = Number(log.dataset.last || 0);
    let lastDay = log.dataset.lastDay || '';
    let busy = false;

    const scrollDown = () => { log.scrollTop = log.scrollHeight; };
    scrollDown();

    const linkify = (text) => {
      const frag = document.createDocumentFragment();
      const parts = text.split(/(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/g);
      parts.forEach((part, i) => {
        if (i % 2) {
          const a = document.createElement('a');
          a.href = part; a.textContent = part; a.target = '_blank'; a.rel = 'noopener noreferrer nofollow';
          frag.appendChild(a);
        } else {
          part.split('\n').forEach((line, j) => {
            if (j) frag.appendChild(document.createElement('br'));
            frag.appendChild(document.createTextNode(line));
          });
        }
      });
      return frag;
    };

    const render = (m) => {
      if (document.querySelector(`[data-mid="${m.id}"]`)) return;
      if (m.day !== lastDay) {
        const sep = document.createElement('div');
        sep.className = 'day-sep';
        sep.textContent = m.day_label;
        log.appendChild(sep);
        lastDay = m.day;
      }
      const b = document.createElement('div');
      b.className = `bubble${m.mine ? ' mine' : ''}`;
      b.dataset.mid = m.id;
      b.appendChild(linkify(m.body));
      const t = document.createElement('time');
      t.textContent = m.time;
      b.appendChild(t);
      log.appendChild(b);
      lastId = Math.max(lastId, m.id);
    };

    const poll = async () => {
      if (busy || document.hidden) return;
      busy = true;
      try {
        const res = await fetch(api({ action: 'messages', with: withId, after: lastId }), { credentials: 'same-origin' });
        if (res.ok) {
          const data = await res.json();
          const nearBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 120;
          (data.messages || []).forEach(render);
          if (data.messages?.length && nearBottom) scrollDown();
        }
      } catch { /* offline */ }
      busy = false;
    };
    // New messages are announced by the live pulse; a slow poll is the safety net.
    document.addEventListener('connex:changed', poll);
    setInterval(() => { if (!wsUp) poll(); }, 15000);

    // Messages arrive over the WebSocket — no request needed to show them.
    const typingEl = document.getElementById('typing');
    const otherName = document.querySelector('.chat-head strong')?.textContent || '';
    let typingTimer = null;
    const showTyping = (on) => {
      if (!typingEl) return;
      clearTimeout(typingTimer);
      typingEl.textContent = on ? `${otherName} schreibt …` : '';
      if (on) typingTimer = setTimeout(() => { typingEl.textContent = ''; }, 4000);
    };
    document.addEventListener('connex:ws', (e) => {
      const m = e.detail.msg;
      if (!m || String(m.with) !== String(withId)) return;
      const nearBottom = log.scrollHeight - log.scrollTop - log.clientHeight < 120;
      render(m);
      if (nearBottom || m.mine) scrollDown();
      if (!m.mine) {
        showTyping(false);
        if (document.hidden) unreadWhileHidden = true;
        else postJSON(api({ action: 'read' }), { with: withId }).catch(() => {});
      }
    });
    let unreadWhileHidden = false;
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && unreadWhileHidden) {
        unreadWhileHidden = false;
        postJSON(api({ action: 'read' }), { with: withId }).catch(() => {});
      }
    });
    document.addEventListener('connex:typing', (e) => { if (String(e.detail.from) === String(withId)) showTyping(true); });
    let lastTypingSent = 0;
    input.addEventListener('input', () => {
      if (!log.dataset.typing || !input.value.trim() || Date.now() - lastTypingSent < 2000) return;
      lastTypingSent = Date.now();
      wsSend({ t: 'typing', to: Number(withId), sig: log.dataset.typing });
    });
    document.addEventListener('visibilitychange', poll);

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const text = input.value.trim();
      if (!text) return;
      const btn = form.querySelector('button');
      btn.disabled = true;
      try {
        const res = await postJSON(api({ action: 'send' }), { to: withId, body: text });
        input.value = '';
        grow(input);
        render(res.message);
        scrollDown();
      } catch (err) {
        toast(err.message, 'error');
      } finally {
        btn.disabled = false;
        input.focus();
      }
    });

    // Enter sends on desktop, Shift+Enter = new line. On touch devices Enter is a new line.
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter' && !e.shiftKey && !matchMedia('(pointer: coarse)').matches) {
        e.preventDefault();
        form.requestSubmit();
      }
    });

    // Keep the newest message visible when the mobile keyboard opens.
    if (window.visualViewport) {
      visualViewport.addEventListener('resize', () => {
        if (matchMedia('(max-width: 768px)').matches) {
          // The page shrinks with the keyboard; the chat (flex: 1) takes whatever is left.
          document.body.style.height = `${visualViewport.height}px`;
          scrollDown();
        }
      });
    }
  }

  /* ---------- Photo inputs: shrink in the browser, preview, remove ---------- */
  // Phone photos are 3–8 MB; shrinking them before upload makes posting fast on mobile data.
  const canSetFiles = (() => { try { return !!new DataTransfer(); } catch { return false; } })();

  async function shrinkImage(file, maxSide) {
    if (!/^image\/(jpeg|png|webp|heic|heif)$/i.test(file.type) || typeof createImageBitmap !== 'function') return file;
    try {
      const bmp = await createImageBitmap(file, { imageOrientation: 'from-image' });
      const scale = Math.min(1, maxSide / Math.max(bmp.width, bmp.height));
      if (scale === 1 && file.size < 900 * 1024) { bmp.close?.(); return file; }
      const canvas = document.createElement('canvas');
      canvas.width = Math.round(bmp.width * scale);
      canvas.height = Math.round(bmp.height * scale);
      const ctx = canvas.getContext('2d');
      ctx.fillStyle = '#fff';
      ctx.fillRect(0, 0, canvas.width, canvas.height);
      ctx.drawImage(bmp, 0, 0, canvas.width, canvas.height);
      bmp.close?.();
      const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', 0.86));
      if (!blob || blob.size >= file.size) return file;
      return new File([blob], file.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg', lastModified: Date.now() });
    } catch {
      return file; // e.g. HEIC on browsers that can't decode it → server decides
    }
  }

  const bindPhotoInputs = () => once('input[type=file][data-resize]', '__photos', (input) => {
    const maxSide = Number(input.dataset.resize) || 2000;
    const max = Number(input.dataset.max) || (input.multiple ? 10 : 1);
    const preview = input.dataset.preview ? document.querySelector(input.dataset.preview) : null;
    const form = input.form;
    let files = [];
    let pending = 0;

    const sync = () => {
      if (!canSetFiles) return;
      const dt = new DataTransfer();
      files.forEach((f) => dt.items.add(f));
      input.files = dt.files;
    };

    const render = () => {
      if (!preview) return;
      preview.querySelectorAll('img').forEach((img) => URL.revokeObjectURL(img.src));
      preview.innerHTML = '';
      files.forEach((f, i) => {
        const fig = document.createElement('figure');
        const img = document.createElement('img');
        img.src = URL.createObjectURL(f);
        img.alt = '';
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.setAttribute('aria-label', 'Foto entfernen');
        rm.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
        rm.addEventListener('click', () => { files.splice(i, 1); sync(); render(); });
        fig.append(img, rm);
        preview.appendChild(fig);
      });
    };

    const add = async (list) => {
      let incoming = [...list].filter((f) => f.type.startsWith('image/'));
      if (!input.multiple) files = [];
      if (files.length + incoming.length > max) {
        toast(`Höchstens ${max} Foto${max > 1 ? 's' : ''}.`, 'error');
        incoming = incoming.slice(0, Math.max(0, max - files.length));
      }
      if (!incoming.length) { sync(); return; }
      pending++;
      const submit = form?.querySelector('button:not([type=button])');
      if (submit) submit.disabled = true;
      if (preview) preview.insertAdjacentHTML('beforeend', '<figure><span class="busy">…</span></figure>'.repeat(incoming.length));
      const shrunk = await Promise.all(incoming.map((f) => shrinkImage(f, maxSide)));
      files = files.concat(shrunk);
      pending--;
      if (submit && !pending) submit.disabled = false;
      sync();
      render();
      if (input.hasAttribute('data-autosubmit') && !pending) form.requestSubmit ? form.requestSubmit() : form.submit();
    };

    input.addEventListener('change', () => {
      if (!canSetFiles) {
        if (input.hasAttribute('data-autosubmit')) form.submit();
        return; // old browser: upload originals, the server shrinks them
      }
      add(input.files);
    });

    // Drag & drop onto the matching drop zone
    const zone = document.querySelector(`label.photo-drop[for="${input.id}"]`);
    if (zone && canSetFiles) {
      zone.addEventListener('dragover', (e) => { e.preventDefault(); zone.classList.add('dragover'); });
      zone.addEventListener('dragleave', () => zone.classList.remove('dragover'));
      zone.addEventListener('drop', (e) => { e.preventDefault(); zone.classList.remove('dragover'); add(e.dataTransfer.files); });
    }

    // Paste screenshots straight into the post composer
    if (form && canSetFiles && form.querySelector('textarea')) {
      form.querySelector('textarea').addEventListener('paste', (e) => {
        const pasted = [...(e.clipboardData?.files || [])].filter((f) => f.type.startsWith('image/'));
        if (pasted.length) { e.preventDefault(); add(pasted); }
      });
    }
  });
  bindPhotoInputs();

  /* ---------- Lightbox (full-screen photo viewer with swipe) ---------- */
  document.addEventListener('click', (e) => {
    const link = e.target.closest('a[data-lightbox]');
    if (!link || e.ctrlKey || e.metaKey) return;
    e.preventDefault();
    const group = [...document.querySelectorAll(`a[data-lightbox="${CSS.escape(link.dataset.lightbox)}"]`)];
    openLightbox(group.map((a) => a.href), group.indexOf(link));
  });

  function openLightbox(urls, index) {
    const box = document.createElement('div');
    box.className = 'lightbox';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    const chevron = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>';
    box.innerHTML = `<img alt="">
      <button class="lb-close" aria-label="Schließen"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
      ${urls.length > 1 ? `<button class="lb-prev" aria-label="Vorheriges Foto">${chevron}</button><button class="lb-next" aria-label="Nächstes Foto">${chevron}</button><span class="lb-count"></span>` : ''}`;
    const img = box.querySelector('img');
    const count = box.querySelector('.lb-count');
    const show = (i) => {
      index = (i + urls.length) % urls.length;
      img.src = urls[index];
      if (count) count.textContent = `${index + 1} / ${urls.length}`;
    };
    const close = () => {
      box.remove();
      document.removeEventListener('keydown', onKey);
      removeEventListener('popstate', onPop);
      document.body.style.overflow = '';
    };
    const onKey = (e) => {
      if (e.key === 'Escape') history.back();
      if (e.key === 'ArrowRight') show(index + 1);
      if (e.key === 'ArrowLeft') show(index - 1);
    };
    const onPop = () => close();

    box.addEventListener('click', (e) => {
      if (e.target.closest('.lb-next')) show(index + 1);
      else if (e.target.closest('.lb-prev')) show(index - 1);
      else if (e.target === box || e.target.closest('.lb-close')) history.back();
    });
    let startX = null;
    box.addEventListener('touchstart', (e) => { startX = e.touches[0].clientX; }, { passive: true });
    box.addEventListener('touchend', (e) => {
      if (startX === null || urls.length < 2) return;
      const dx = e.changedTouches[0].clientX - startX;
      if (Math.abs(dx) > 50) show(index + (dx < 0 ? 1 : -1));
      startX = null;
    });

    // The phone's back button closes the viewer instead of leaving the page.
    history.pushState({ lightbox: true }, '');
    addEventListener('popstate', onPop);
    document.addEventListener('keydown', onKey);
    document.body.style.overflow = 'hidden';
    document.body.appendChild(box);
    show(index);
    box.querySelector('.lb-close').focus();
  }

  /* ---------- "Öffnen mit → CONNEX" (manifest file_handlers) ---------- */
  // Files opened with the installed app land on the upload form, ready to share.
  if ('launchQueue' in window && document.getElementById('upload')) {
    window.launchQueue.setConsumer(async (params) => {
      if (!params.files?.length || !canSetFiles) return;
      const files = await Promise.all(params.files.map((h) => h.getFile()));
      const images = files.filter((f) => f.type.startsWith('image/'));
      const docs = files.filter((f) => !f.type.startsWith('image/'));
      document.getElementById('upload').open = true;
      if (images.length) {
        const dt = new DataTransfer();
        images.forEach((f) => dt.items.add(f));
        const input = document.getElementById('images');
        input.files = dt.files;
        input.dispatchEvent(new Event('change'));
      }
      if (docs.length) {
        const dt = new DataTransfer();
        dt.items.add(docs[0]);
        document.getElementById('file').files = dt.files;
      }
      const title = document.getElementById('title');
      if (title && !title.value) title.value = files[0].name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ');
      document.getElementById('upload').scrollIntoView({ behavior: 'smooth' });
      title?.focus();
    });
  }

  /* ---------- "Neuer Beitrag" shortcut / shared text: jump to the composer ---------- */
  const composeField = document.querySelector('textarea[data-compose]');
  if (composeField) {
    composeField.scrollIntoView({ block: 'center' });
    composeField.focus();
    composeField.setSelectionRange(composeField.value.length, composeField.value.length);
    grow(composeField);
  }

  /* ---------- "Erste Schritte" checklist: can be hidden ---------- */
  const bindOnboarding = () => once('[data-onboarding]', '__onboarding', (box) => {
    try { if (localStorage.getItem('connex-onboarding-hidden') === '1') box.hidden = true; } catch { /* private mode */ }
  });
  bindOnboarding();
  document.addEventListener('click', (e) => {
    if (!e.target.closest('[data-dismiss-onboarding]')) return;
    document.querySelectorAll('[data-onboarding]').forEach((box) => { box.hidden = true; });
    try { localStorage.setItem('connex-onboarding-hidden', '1'); } catch { /* ignore */ }
    toast('Ausgeblendet. Hilfe findest du jederzeit unter MyLBS → Hilfe.');
  });

  /* ---------- "Link einfügen" buttons (clipboard) ---------- */
  const bindPaste = () => once('[data-paste-into]', '__paste', (btn) => {
    const target = document.querySelector(btn.dataset.pasteInto);
    if (!target || !navigator.clipboard?.readText) return; // not supported → button stays hidden
    btn.hidden = false;
    btn.addEventListener('click', async () => {
      try {
        const text = (await navigator.clipboard.readText()).trim();
        if (!text) { toast('Die Zwischenablage ist leer. Kopiere zuerst die Adresse des Buchs.', 'error'); return; }
        target.value = text;
        target.dispatchEvent(new Event('input', { bubbles: true }));
        target.focus();
      } catch {
        toast('Einfügen wurde nicht erlaubt. Tippe lange ins Feld und wähle „Einfügen“.', 'error');
      }
    });
  });
  bindPaste();

  /* ---------- Live check for digi4school links ---------- */
  const bindD4s = () => once('input[data-d4s-check]', '__d4s', (input) => {
    const out = document.querySelector(input.dataset.d4sCheck);
    if (!out) return;
    const help = out.innerHTML;
    const check = () => {
      const v = input.value.trim();
      out.classList.remove('ok', 'bad');
      if (!v) { out.innerHTML = help; input.setCustomValidity(''); return; }
      let host = '';
      try { host = new URL(/^https?:\/\//i.test(v) ? v : `https://${v}`).hostname.toLowerCase(); } catch { /* invalid */ }
      const good = host === 'digi4school.at' || host.endsWith('.digi4school.at');
      out.classList.add(good ? 'ok' : 'bad');
      out.textContent = good
        ? '✓ Passt! Das ist ein digi4school-Link.'
        : '✗ Das ist kein digi4school-Link. Er muss mit https://digi4school.at oder https://….digi4school.at beginnen.';
      input.setCustomValidity(good ? '' : 'Bitte einen Link von digi4school.at einfügen.');
    };
    input.addEventListener('input', check);
    check();
  });
  bindD4s();

  /* ---------- "Install app" prompt ---------- */
  // The browser may announce "installable" before this script runs — an inline
  // snippet in <head> keeps that event in window.__bip so it is never lost.
  let deferredPrompt = window.__bip || null;
  const ua = navigator.userAgent;
  const isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const platform = isIOS ? 'ios' : /SamsungBrowser/i.test(ua) ? 'samsung' : /android/i.test(ua) ? 'android' : 'desktop';
  const installPage = document.querySelector('[data-install-state]');
  let installedKnown = isStandalone;

  function refreshInstallUI(installed = installedKnown) {
    installedKnown = installed;
    // Small cards (start page, settings): always visible until installed.
    document.querySelectorAll('.install-card').forEach((c) => c.classList.toggle('show', !installed));
    document.querySelectorAll('[data-install]').forEach((b) => { b.hidden = !deferredPrompt; });
    document.querySelectorAll('[data-install-help]').forEach((a) => { a.hidden = !!deferredPrompt; });
    document.querySelectorAll('.ios-hint').forEach((h) => { h.hidden = platform !== 'ios'; });
    // Full guide page
    if (installPage) {
      const state = installed ? 'installed' : deferredPrompt ? 'prompt' : 'manual';
      installPage.querySelectorAll('[data-state]').forEach((el) => { el.hidden = el.dataset.state !== state; });
    }
  }

  addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
    refreshInstallUI();
  });

  document.addEventListener('click', async (e) => {
    if (!e.target.closest('[data-install]')) return;
    if (!deferredPrompt) { location.href = `${base}/install/`; return; }
    deferredPrompt.prompt();
    const { outcome } = await deferredPrompt.userChoice;
    deferredPrompt = null;
    refreshInstallUI(outcome === 'accepted');
    if (outcome !== 'accepted') toast('Kein Problem – du kannst CONNEX jederzeit über das Browser-Menü installieren.');
  });

  addEventListener('appinstalled', () => { deferredPrompt = null; refreshInstallUI(true); });

  // Guide page: preselect the visitor's device, switch steps with the tabs.
  if (installPage) {
    const show = (key) => {
      document.querySelectorAll('[data-platform]').forEach((s) => { s.hidden = s.dataset.platform !== key; });
      const radio = document.querySelector(`.install-tabs input[value="${key}"]`);
      if (radio) radio.checked = true;
    };
    document.querySelectorAll('.install-tabs input').forEach((r) => r.addEventListener('change', () => show(r.value)));
    show(platform);
    // Chrome can tell whether this PWA is already installed on the device.
    navigator.getInstalledRelatedApps?.().then((apps) => { if (apps.length) refreshInstallUI(true); }).catch(() => {});
  }
  refreshInstallUI();

  /* ---------- Push notifications ---------- */
  // Switched on per device (Einstellungen → Benachrichtigungen, or the card in the feed).
  const pushSupported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const b64uToBytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/') + '='.repeat((4 - (s.length % 4)) % 4)), (c) => c.charCodeAt(0));
  const bytesToB64u = (buf) => btoa(String.fromCharCode(...new Uint8Array(buf))).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const pushKey = () => document.querySelector('[data-push]')?.dataset.key || document.querySelector('[data-push-on][data-key]')?.dataset.key || '';
  // A device subscription belongs to the account that switched it on (shared PCs, account switch).
  const uid = body.dataset.uid || '';
  const ls = (k, v) => { try { if (v === undefined) return localStorage.getItem(k) || ''; if (v === null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch { /* private mode */ } return ''; };
  const pushIsMine = (sub) => !!sub && !!uid && ls('connex-push-owner') === uid;
  const pushLog = (msg) => postJSON(api({ action: 'push_log' }), { msg: String(msg).slice(0, 300) }).catch(() => {});

  function swReady() {
    return Promise.race([
      navigator.serviceWorker.ready,
      new Promise((_, no) => setTimeout(() => no(new Error('Die App-Funktionen (Service Worker) laufen in diesem Browser nicht.')), 8000)),
    ]);
  }

  async function currentSub() {
    if (!pushSupported) return null;
    try { return await (await swReady()).pushManager.getSubscription(); } catch { return null; }
  }

  async function saveSub(sub) {
    const j = sub.toJSON();
    await postJSON(api({ action: 'push_subscribe' }), { endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth });
    ls('connex-push-sync', new Date().toDateString());
    ls('connex-push-owner', uid);
  }

  async function pushEnable() {
    const key = pushKey();
    if (!pushSupported || !key) throw new Error('Dieses Gerät unterstützt keine Benachrichtigungen.');
    const perm = await Notification.requestPermission();
    if (perm !== 'granted') {
      throw new Error(perm === 'denied'
        ? 'Benachrichtigungen sind für CONNEX blockiert. Erlaube sie in den Einstellungen deines Browsers bzw. Handys.'
        : 'Du hast die Benachrichtigungen nicht erlaubt.');
    }
    let sub;
    try {
      const reg = await swReady();
      sub = await reg.pushManager.getSubscription();
      const subKey = sub?.options?.applicationServerKey;
      if (sub && subKey && bytesToB64u(subKey) !== key) { await sub.unsubscribe(); sub = null; }
      sub = sub || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64uToBytes(key) });
    } catch (err) {
      pushLog(`${err.name}: ${err.message}`);
      if (err.name === 'AbortError' || /push service/i.test(err.message)) {
        throw new Error('Dein Gerät konnte sich nicht beim Push-Dienst anmelden. Häufige Gründe: Energie- oder Datensparmodus, kein Google-Konto/keine Google-Dienste am Handy, oder ein Browser ohne Push. Probier es in Chrome und ohne Sparmodus noch einmal.');
      }
      if (err.name === 'NotAllowedError') throw new Error('Benachrichtigungen sind für CONNEX blockiert. Erlaube sie in den Einstellungen deines Browsers bzw. Handys.');
      throw new Error(`Einschalten hat nicht geklappt (${err.message || err.name}).`);
    }
    try {
      await saveSub(sub);
    } catch (err) {
      pushLog(`save: ${err.message}`);
      throw err;
    }
  }

  async function renderPushBox() {
    const box = document.querySelector('[data-push]');
    if (!box) return;
    const status = box.querySelector('[data-push-status]');
    const show = (sel, on) => { const el = box.querySelector(sel); if (el) el.hidden = !on; };
    const set = (text, cls = '') => { status.textContent = text; status.className = `push-status ${cls}`; };
    show('[data-push-on]', false); show('[data-push-off]', false);
    if (!pushSupported) {
      const iosBrowser = /iphone|ipad|ipod/i.test(navigator.userAgent) && !isStandalone;
      set(iosBrowser
        ? 'Auf dem iPhone/iPad gehen Benachrichtigungen nur in der installierten App: Teilen → „Zum Home-Bildschirm“, dann CONNEX vom Home-Bildschirm öffnen und hier einschalten.'
        : 'Dieser Browser unterstützt leider keine Benachrichtigungen.', 'bad');
      return;
    }
    if (Notification.permission === 'denied') {
      set('Benachrichtigungen sind für CONNEX blockiert. Erlaube sie in den Einstellungen deines Browsers bzw. Handys (Website-Einstellungen → Benachrichtigungen).', 'bad');
      return;
    }
    const sub = await currentSub();
    if (sub && Notification.permission === 'granted' && pushIsMine(sub)) {
      set('✓ Auf diesem Gerät für dein Konto eingeschaltet.', 'ok');
      show('[data-push-off]', true);
    } else {
      set('Auf diesem Gerät ausgeschaltet.');
      show('[data-push-on]', true);
    }
  }

  async function renderPushCta() {
    const cta = document.querySelector('[data-push-cta]');
    if (!cta) return;
    let dismissed = false;
    dismissed = ls('connex-push-cta') === uid;
    cta.hidden = !(pushSupported && Notification.permission !== 'denied' && !dismissed && !pushIsMine(await currentSub()));
  }

  document.addEventListener('click', async (e) => {
    const on = e.target.closest('[data-push-on]');
    const off = e.target.closest('[data-push-off]');
    const later = e.target.closest('[data-push-dismiss]');
    const btn = on || off || later;
    if (!btn) return;
    btn.disabled = true;
    try {
      if (on) {
        await pushEnable();
        toast('Benachrichtigungen sind eingeschaltet. 🔔', 'success');
      } else if (off) {
        const sub = await currentSub();
        if (sub) {
          await postJSON(api({ action: 'push_unsubscribe' }), { endpoint: sub.endpoint }).catch(() => {});
          await sub.unsubscribe();
        }
        ls('connex-push-owner', null);
        toast('Benachrichtigungen auf diesem Gerät ausgeschaltet.');
      } else if (later) {
        ls('connex-push-cta', uid);
      }
    } catch (err) {
      toast(err.message, 'error');
    } finally {
      btn.disabled = false;
      renderPushBox();
      renderPushCta();
    }
  });
  renderPushBox();
  renderPushCta();

  // Once a day: tell the server this device's subscription again (it may change or get lost).
  if (pushSupported && body.classList.contains('has-tabbar') && Notification.permission === 'granted' && ls('connex-push-sync') !== new Date().toDateString()) {
    currentSub().then((sub) => pushIsMine(sub) && saveSub(sub)).catch(() => {});
  }

  // Logging out: this device stops receiving this account's notifications (the next person
  // who signs in here switches them on for themselves — one tap, no new browser prompt).
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    if (!form.action || !form.action.includes('/account/logout/') || form.dataset.pushDone) return;
    e.preventDefault();
    form.dataset.pushDone = '1';
    try {
      const sub = await Promise.race([currentSub(), new Promise((r) => setTimeout(() => r(null), 1500))]);
      if (pushIsMine(sub)) {
        await Promise.race([postJSON(api({ action: 'push_unsubscribe' }), { endpoint: sub.endpoint }), new Promise((r) => setTimeout(r, 1500))]).catch(() => {});
      }
    } catch { /* log out anyway */ }
    ls('connex-push-owner', null);
    form.submit();
  });

  // A notification arrived while CONNEX is open and visible: show it inside the app instead.
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.addEventListener('message', (e) => {
      const d = e.data?.type === 'push' ? e.data.data : null;
      if (!d) return;
      const path = String(d.url || '').replace(/^https?:\/\/[^/]+/, '');
      if (path && location.pathname + location.search === path.split('#')[0]) return;   // already looking at it
      toast(d.body ? `${d.title}: ${d.body}` : d.title);
    });
  }

  /* ---------- After a live update: set up elements that are new on the page ---------- */
  function enhance() {
    bindCounters();
    bindPhotoInputs();
    bindPaste();
    bindD4s();
    bindOnboarding();
    refreshInstallUI();
  }

  /* ---------- Started from the home screen, but running in the browser? ---------- */
  // The manifest's start_url carries ?source=app. Seeing it outside standalone mode means the
  // phone saved CONNEX as a bookmark instead of installing it (then an address bar shows).
  if (new URLSearchParams(location.search).get('source') === 'app' && !isStandalone) {
    let dismissed = false;
    try { dismissed = sessionStorage.getItem('connex-bookmark-hint') === '1'; } catch { /* ignore */ }
    if (!dismissed) {
      const hint = document.createElement('div');
      hint.className = 'app-hint';
      hint.setAttribute('role', 'status');
      hint.innerHTML = '<p><strong>CONNEX läuft gerade im Browser.</strong> Dein Handy hat nur ein Lesezeichen gespeichert – deshalb siehst du die Adressleiste. Installier CONNEX richtig, dann öffnet es sich wie eine App.</p>';
      const actions = document.createElement('div');
      actions.className = 'app-hint-actions';
      const go = document.createElement('a');
      go.className = 'btn btn-sm';
      go.href = `${base}/install/`;
      go.textContent = 'So geht’s';
      const close = document.createElement('button');
      close.type = 'button';
      close.className = 'btn btn-sm btn-secondary';
      close.textContent = 'Später';
      close.addEventListener('click', () => {
        hint.remove();
        try { sessionStorage.setItem('connex-bookmark-hint', '1'); } catch { /* ignore */ }
      });
      actions.append(go, close);
      hint.appendChild(actions);
      document.querySelector('main')?.prepend(hint);
    }
  }

  /* ---------- Landing page: show who is signed in ---------- */
  const loginLinks = document.querySelectorAll('.landing .login');
  if (loginLinks.length) {
    fetch(`${base}/api/me.php`, { credentials: 'same-origin' })
      .then((r) => (r.ok ? r.json() : null))
      .then((user) => {
        if (user?.loggedIn) {
          loginLinks.forEach((a) => { a.textContent = 'Zur App'; a.href = `${base}/home/`; });
          document.querySelectorAll('[data-guest-only]').forEach((el) => { el.hidden = true; });
          document.querySelectorAll('[data-user-only]').forEach((el) => { el.hidden = false; });
        }
      })
      .catch(() => {});
  }
})();
