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

  /* ---------- "Alle auswählen": checks every checkbox with that name (also ones linked by form="…") ---------- */
  document.addEventListener('change', (e) => {
    const all = e.target.closest?.('input[data-check-all]');
    if (!all) return;
    document.querySelectorAll(`input[type=checkbox][name="${CSS.escape(all.dataset.checkAll)}"]`).forEach((c) => { c.checked = all.checked; });
  });

  /* ---------- Noten: "Drucken / PDF" button ---------- */
  document.addEventListener('click', (e) => { if (e.target.closest?.('[data-print]')) window.print(); });

  /* ---------- Noten: grade calculator ("Was wäre, wenn …?") — same rules as includes/grades.php ---------- */
  document.querySelectorAll('[data-gradecalc]').forEach((box) => {
    let data;
    try { data = JSON.parse(box.dataset.gradecalc); } catch { return; }
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
    const pts = data.mode === 'points';
    const rows = box.querySelector('[data-calc-rows]');
    const out = box.querySelector('[data-calc-result]');
    const marks = { '+': 1, 'o+': 2, '0+': 2, 'o': 3, '~': 3, 'o-': 4, '0-': 4, '-': 5, 'fehlt': 5, 'f': 5 };
    const share = { 1: 1, 2: 0.75, 3: 0.5, 4: 0.25, 5: 0 };
    const value = (raw, max) => {   // → [score, out of] or null
      const v = String(raw).trim().toLowerCase().replace(/[−–]/g, '-').replace(',', '.').replace(/\s/g, '');
      if (v === '' || v === 'nb') return null;
      if (v in marks) return pts ? (max ? [max * share[marks[v]], max] : null) : [marks[v], 1];
      const n = Number(v);
      if (!Number.isFinite(n)) return null;
      if (pts) return max && n >= 0 && n <= max ? [n, max] : null;
      return n >= 1 && n <= 5 ? [n, 1] : null;
    };
    const grade = (pct) => { for (let i = 0; i < 4; i++) if (pct >= data.scheme[i]) return i + 1; return 5; };
    const fmt = (n, d) => n.toFixed(d).replace('.', ',');
    const compute = () => {
      const sum = {};
      const add = (c, v, f) => { if (!v) return; sum[c] ??= [0, 0]; sum[c][0] += v[0] * f; sum[c][1] += v[1] * f; };
      data.items.forEach((it, i) => {
        const field = rows.querySelector(`[data-calc-item="${i}"]`);
        add(it.c, value(field ? field.value : it.v, it.max), it.f || 1);
      });
      rows.querySelectorAll('[data-calc-extra]').forEach((r) => {
        add(r.querySelector('select').value, value(r.querySelector('[data-v]').value, Number(r.querySelector('[data-max]')?.value) || null), 1);
      });
      let acc = 0, w = 0;
      data.cats.forEach((c) => { const s = sum[c.k]; if (s && s[1] > 0 && c.w > 0) { acc += (pts ? s[0] / s[1] * 100 : s[0] / s[1]) * c.w; w += c.w; } });
      if (!w) { out.textContent = 'Noch nichts zu rechnen – trag oben etwas ein.'; return; }
      const total = acc / w;
      const g = pts ? grade(total) : Math.min(5, Math.max(1, Math.round(total)));
      out.innerHTML = '';
      const big = el('span', `grade-big grade-${g}`, String(g));
      const txt = el('span', '', ` ${data.labels[g]} – ${pts ? fmt(total, 1) + ' %' : 'Ø ' + fmt(total, 2)}`);
      out.append('Ergebnis: ', big, txt);
    };
    // one field per Leistung that has no value yet (the others count as they are)
    const open = data.items.map((it, i) => [it, i]).filter(([it]) => it.v === '' || it.v === 'nb');
    if (!open.length) rows.append(el('p', 'muted small', 'Alle bisherigen Leistungen sind bewertet – rechne mit „+ Leistung dazurechnen“ weiter.'));
    open.forEach(([it, i]) => {
      const cat = data.cats.find((c) => c.k === it.c);
      const r = el('label', 'calc-row');
      const inp = el('input'); inp.type = 'text'; inp.dataset.calcItem = i; inp.placeholder = pts ? `0–${it.max} oder + o+ o o− −` : '1–5 oder + o+ o o− −'; inp.inputMode = 'decimal';
      r.append(el('span', '', `${cat ? cat.name : ''} (noch offen)`), inp);
      rows.append(r);
    });
    box.querySelector('[data-calc-add]')?.addEventListener('click', () => {
      const r = el('div', 'calc-row'); r.dataset.calcExtra = '1';
      const sel = el('select'); data.cats.forEach((c) => { const o = el('option', '', c.name); o.value = c.k; sel.append(o); });
      const inp = el('input'); inp.type = 'text'; inp.dataset.v = '1'; inp.placeholder = pts ? 'Punkte' : 'Note 1–5 oder + o+ o o− −'; inp.inputMode = 'decimal';
      r.append(sel, inp);
      if (pts) { const m = el('input'); m.type = 'number'; m.min = '1'; m.dataset.max = '1'; m.placeholder = 'von max.'; r.append(m); }
      const x = el('button', 'icon-btn', '×'); x.type = 'button'; x.setAttribute('aria-label', 'Entfernen'); x.addEventListener('click', () => { r.remove(); compute(); });
      r.append(x);
      rows.append(r);
      inp.focus();
    });
    box.addEventListener('input', compute);
    box.addEventListener('change', compute);
    compute();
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

  /* ---------- Schwarzes Brett: car pools ask "when" instead of a price ---------- */
  const boardForm = document.querySelector('[data-board-form]');
  if (boardForm) {
    const sync = () => {
      const ride = boardForm.querySelector('input[name=kind]:checked')?.value === 'ride';
      boardForm.querySelectorAll('[data-ride]').forEach((n) => { n.hidden = !ride; });
      boardForm.querySelectorAll('[data-not-ride]').forEach((n) => { n.hidden = ride; });
      const when = boardForm.querySelector('[name=ride_at]');
      if (when) when.required = ride;
    };
    boardForm.addEventListener('change', sync);
    sync();
  }

  /* ---------- Termine: tick off homework without reloading ---------- */
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest?.('form[data-event-done]');
    if (!form) return;
    e.preventDefault();
    const btn = form.querySelector('button');
    const item = form.closest('.event');
    const on = !btn.classList.contains('on');
    btn.classList.toggle('on', on);
    item?.classList.toggle('done', on);
    btn.setAttribute('aria-pressed', String(on));
    try {
      const res = await postJSON(location.href, new FormData(form));
      btn.classList.toggle('on', !!res.done);
      item?.classList.toggle('done', !!res.done);
    } catch (err) {
      btn.classList.toggle('on', !on);
      item?.classList.toggle('done', !on);
      toast(err.message, 'error');
    }
  });

  /* ---------- Password fields: eye button to show / hide what you typed ---------- */
  const EYE = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  const EYE_OFF = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.6 5.1A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.8 8.4 2 12 2 12s3.6 7 10 7a9.7 9.7 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/><path d="m2 2 20 20"/></svg>';
  const bindPasswordToggles = () => once('input[type=password]', '__pwToggle', (input) => {
    const wrap = document.createElement('span');
    wrap.className = 'pw-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.setAttribute('aria-pressed', 'false');
    btn.setAttribute('aria-label', 'Passwort anzeigen');
    btn.title = 'Passwort anzeigen';
    btn.innerHTML = EYE;
    wrap.appendChild(btn);
    const show = (on) => {
      input.type = on ? 'text' : 'password';
      btn.innerHTML = on ? EYE_OFF : EYE;
      btn.setAttribute('aria-pressed', String(on));
      btn.setAttribute('aria-label', on ? 'Passwort verbergen' : 'Passwort anzeigen');
      btn.title = btn.getAttribute('aria-label');
    };
    // mousedown: keep the cursor in the field (no keyboard flicker on phones)
    btn.addEventListener('mousedown', (e) => e.preventDefault());
    btn.addEventListener('click', () => {
      const pos = input.selectionStart;
      show(input.type === 'password');
      if (document.activeElement === input || pos !== null) {
        input.focus({ preventScroll: true });
        try { input.setSelectionRange(pos, pos); } catch { /* ignore */ }
      }
    });
    // Hidden again before sending, so password managers save it as a password.
    input.form?.addEventListener('submit', () => show(false));
  });

  /* ---------- Confirm dialogs ---------- */
  document.addEventListener('submit', (e) => {
    const msg = e.submitter?.dataset.confirm || e.target.dataset.confirm;   // a button can ask on its own (e.g. "Löschen")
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
  bindPasswordToggles();   // defined above, needs once()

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
    if (patch?.poll) document.querySelectorAll(`.poll[data-poll="${Number(patch.poll.post)}"]`).forEach((f) => paintPoll(f, patch.poll));
  }
  /* Poll results: bars, percentages, my answers */
  function paintPoll(form, data) {
    const sum = Math.max(1, Object.values(data.counts || {}).reduce((a, b) => a + b, 0));
    const max = Math.max(0, ...Object.values(data.counts || {}));
    form.querySelectorAll('.poll-opt').forEach((b) => {
      const n = data.counts?.[b.dataset.opt] ?? 0;
      const pct = Math.round((n / sum) * 100);
      b.style.setProperty('--p', `${pct}%`);
      b.querySelector('.poll-pct').textContent = `${pct} %`;
      b.classList.toggle('lead', n > 0 && n === max);
      if (data.mine) b.classList.toggle('mine', data.mine.includes(Number(b.dataset.opt)));
    });
    if (data.mine) form.classList.toggle('voted', data.mine.length > 0);
    const t = form.querySelector('.poll-total');
    if (t) t.textContent = `${data.total} ${data.total === 1 ? 'Stimme' : 'Stimmen'}`;
  }
  document.addEventListener('submit', async (e) => {
    const form = e.target.closest?.('form.poll');
    if (!form) return;
    e.preventDefault();
    const fd = new FormData(form);
    fd.set('option', e.submitter?.value || '');
    try {
      paintPoll(form, await postJSON(form.action, fd));
    } catch (err) { toast(err.message, 'error'); }
  });
  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-poll-toggle]');
    if (!t) return;
    const ed = document.getElementById(t.getAttribute('aria-controls'));
    ed.open = !ed.open;
    t.classList.toggle('on', ed.open);
    if (ed.open) ed.querySelector('input')?.focus();
    else ed.querySelectorAll('input[type=text]').forEach((i) => { i.value = ''; });
  });
  document.addEventListener('input', (e) => {
    // Next answer field appears once the one before is filled in.
    const i = e.target.closest?.('.poll-fields input[type=text]');
    if (i?.value && i.nextElementSibling?.matches('[data-more]')) i.nextElementSibling.classList.add('shown');
  });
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

  /*
   * ---------- Mobile keyboard ----------
   * The keyboard should make the page smaller, not push it (and the app bar) away.
   * Android does that with "interactive-widget=resizes-content" in the viewport tag; the iPhone
   * only shrinks the *visible* area, so its size and position go into --vvh / --vvt, and
   * html.kb-open tells the CSS that the keyboard is up.
   */
  if (window.visualViewport) {
    const vv = window.visualViewport;
    const root = document.documentElement;
    const full = {};   // height without keyboard, per orientation
    const typingNow = () => !!document.activeElement?.matches?.('input:not([type=checkbox]):not([type=radio]):not([type=button]):not([type=submit]):not([type=file]), textarea, select, [contenteditable]');
    const fit = () => {
      const o = innerWidth > innerHeight ? 'l' : 'p';
      if (!typingNow() || !full[o]) full[o] = Math.max(full[o] || 0, vv.height);
      const kb = typingNow() && full[o] - vv.height > 120;
      root.classList.toggle('kb-open', kb);
      root.style.setProperty('--vvh', `${Math.round(vv.height)}px`);
      root.style.setProperty('--vvt', `${Math.max(0, Math.round(vv.offsetTop))}px`);
    };
    vv.addEventListener('resize', fit);
    vv.addEventListener('scroll', fit);
    addEventListener('orientationchange', () => setTimeout(fit, 300));
    document.addEventListener('focusin', () => setTimeout(fit, 350));
    document.addEventListener('focusout', () => setTimeout(fit, 150));
    fit();
  }

  /* ---------- Chat (friends + groups): text, photos, voice, reactions, read ticks ---------- */
  const log = document.getElementById('chat-log');
  if (log) {
    const scope = log.dataset.scope;          // 'd' = friend, 'g' = group
    const target = log.dataset.target;
    const isGroup = scope === 'g';
    const who = isGroup ? { g: target } : { with: target, to: target };
    const form = document.getElementById('chat-form');
    const input = form?.querySelector('textarea');
    const sendBtn = form?.querySelector('.chat-send');
    const micBtn = form?.querySelector('[data-chat-mic]');
    const REACTIONS = (log.dataset.reactions || '').split(' ').filter(Boolean);
    let lastId = Number(log.dataset.last || 0);
    let lastDay = log.dataset.lastDay || '';
    let busy = false;
    let setReply = () => {};   // answer a message (set up with the message form below)

    const scrollDown = () => { log.scrollTop = log.scrollHeight; };
    scrollDown();
    const nearBottom = () => log.scrollHeight - log.scrollTop - log.clientHeight < 120;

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
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };
    const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
    const svg = (name) => document.querySelector(`#chat-icons [data-i="${name}"]`)?.innerHTML || '';

    function renderReacts(box, list) {
      box.replaceChildren(...(list || []).map((r) => el('span', `react${r.mine ? ' mine' : ''}`, r.e + (r.n > 1 ? ` ${r.n}` : ''))));
    }

    function bubble(m) {
      if (m.kind === 'info') return el('div', 'day-sep info', m.body);
      const b = el('div', `bubble${m.mine ? ' mine' : ''}${m.kind !== 'text' ? ` kind-${m.kind}` : ''}`);
      if (isGroup && !m.mine && m.from) {
        const f = el('div', 'bubble-from', m.from.name);
        f.style.color = m.from.color;
        b.appendChild(f);
      }
      if (m.reply) {
        const q = el('button', 'bubble-reply');
        q.type = 'button'; q.dataset.jump = m.reply.id;
        q.append(el('b', '', m.reply.name), el('span', '', m.reply.text));
        b.appendChild(q);
      }
      if (m.kind === 'image') {
        const a = el('a', 'bubble-photo');
        a.href = m.file; a.dataset.lightbox = 'chat';
        const img = el('img');
        img.src = m.thumb; img.alt = 'Foto'; img.loading = 'lazy';
        if (m.w && m.h) { img.width = m.w; img.height = m.h; }
        img.addEventListener('load', () => { if (nearBottom()) scrollDown(); }, { once: true });
        a.appendChild(img);
        b.appendChild(a);
      } else if (m.kind === 'voice') {
        const v = el('div', 'voice');
        v.dataset.src = m.file; v.dataset.dur = m.dur;
        const play = el('button', 'voice-play');
        play.type = 'button'; play.setAttribute('aria-label', 'Abspielen'); play.innerHTML = svg('play');
        const bar = el('div', 'voice-bar'); bar.appendChild(el('span'));
        v.append(play, bar, el('span', 'voice-time', fmt(m.dur || 0)));
        b.appendChild(v);
      } else if (m.kind === 'deleted') {
        b.appendChild(el('em', 'bubble-deleted', m.by_admin ? 'Von einem Admin gelöscht' : 'Nachricht gelöscht'));
      }
      if (m.body && m.kind !== 'deleted') {
        const t = el('div', 'bubble-text');
        t.appendChild(linkify(m.body));
        b.appendChild(t);
      }
      const time = el('time', '', m.time);
      if (m.mine && m.kind !== 'deleted') {
        const ticks = el('span', `ticks${m.read ? ' read' : ''}`, m.read ? '✓✓' : '✓');
        ticks.setAttribute('aria-label', m.read ? 'Gelesen' : 'Gesendet');
        time.appendChild(ticks);
      }
      b.appendChild(time);
      const reacts = el('div', 'reacts');
      renderReacts(reacts, m.reactions);
      b.appendChild(reacts);
      return b;
    }

    const render = (m) => {
      if (log.querySelector(`[data-mid="${m.id}"]`)) return;
      if (m.day !== lastDay) {
        log.appendChild(el('div', 'day-sep', m.day_label));
        lastDay = m.day;
      }
      const b = bubble(m);
      b.dataset.mid = m.id;
      b.dataset.s = m.s || scope;
      log.appendChild(b);
      lastId = Math.max(lastId, m.id);
    };

    const markRead = () => postJSON(api({ action: 'read' }), who).catch(() => {});

    const poll = async () => {
      if (busy || document.hidden) return;
      busy = true;
      try {
        const res = await fetch(api({ action: 'messages', ...(isGroup ? { g: target } : { with: target }), after: lastId }), { credentials: 'same-origin' });
        if (res.ok) {
          const data = await res.json();
          const down = nearBottom();
          (data.messages || []).forEach(render);
          if (data.messages?.length && down) scrollDown();
        }
      } catch { /* offline */ }
      busy = false;
    };
    document.addEventListener('connex:changed', poll);
    setInterval(() => { if (!wsUp) poll(); }, 15000);
    document.addEventListener('visibilitychange', poll);

    /* typing (friends only) */
    const typingEl = document.getElementById('typing');
    const otherName = document.querySelector('.chat-head strong')?.textContent || '';
    let typingTimer = null;
    const showTyping = (on) => {
      if (!typingEl) return;
      clearTimeout(typingTimer);
      typingEl.textContent = on ? `${otherName} schreibt …` : '';
      if (on) typingTimer = setTimeout(() => { typingEl.textContent = ''; }, 4000);
    };
    document.addEventListener('connex:typing', (e) => { if (!isGroup && String(e.detail.from) === String(target)) showTyping(true); });

    /* everything that arrives over the WebSocket */
    let unreadWhileHidden = false;
    const mine = (s, id) => log.querySelector(`.bubble[data-s="${s}"][data-mid="${id}"]`);
    document.addEventListener('connex:ws', (e) => {
      const d = e.detail;
      const m = d.msg;
      const here = m && (isGroup ? String(m.group) === String(target) : String(m.with) === String(target));
      if (here) {
        const down = nearBottom();
        render(m);
        if (down || m.mine) scrollDown();
        if (!m.mine) {
          showTyping(false);
          if (document.hidden) unreadWhileHidden = true; else markRead();
        }
      }
      // The other side read my messages → blue ticks.
      if (d.read && !isGroup && String(d.read.with) === String(target)) {
        log.querySelectorAll('.bubble.mine .ticks').forEach((t) => { t.classList.add('read'); t.textContent = '✓✓'; t.setAttribute('aria-label', 'Gelesen'); });
      }
      if (d.gread && isGroup && String(d.gread.g) === String(target)) {
        log.querySelectorAll('.bubble.mine').forEach((b) => {
          if (Number(b.dataset.mid) <= Number(d.gread.upto)) {
            const t = b.querySelector('.ticks');
            if (t) { t.classList.add('read'); t.textContent = '✓✓'; t.setAttribute('aria-label', 'Gelesen'); }
          }
        });
      }
      if (d.react) {
        const b = mine(d.react.s, d.react.id);
        if (b) renderReacts(b.querySelector('.reacts'), d.react.r);
      }
      if (d.unsend) {
        const b = mine(d.unsend.s, d.unsend.id);
        if (b) {
          const n = bubble({ id: d.unsend.id, s: d.unsend.s, mine: b.classList.contains('mine'), kind: 'deleted', by_admin: !!d.unsend.admin, body: '', time: b.querySelector('time')?.firstChild?.textContent || '', reactions: [] });
          n.dataset.mid = d.unsend.id; n.dataset.s = d.unsend.s;
          b.replaceWith(n);
        }
      }
    });
    document.addEventListener('visibilitychange', () => {
      if (!document.hidden && unreadWhileHidden) { unreadWhileHidden = false; markRead(); }
    });

    /* voice player */
    let playing = null;
    log.addEventListener('click', (e) => {
      const btn = e.target.closest('.voice-play');
      if (!btn) return;
      const v = btn.closest('.voice');
      if (!v.__audio) {
        const a = new Audio(v.dataset.src);
        a.preload = 'auto';
        const bar = v.querySelector('.voice-bar span');
        const time = v.querySelector('.voice-time');
        const dur = () => (Number.isFinite(a.duration) && a.duration > 0 ? a.duration : Number(v.dataset.dur) || 1);
        a.addEventListener('timeupdate', () => { bar.style.width = `${Math.min(100, (a.currentTime / dur()) * 100)}%`; time.textContent = fmt(a.currentTime); });
        a.addEventListener('ended', () => { btn.innerHTML = svg('play'); bar.style.width = '0'; time.textContent = fmt(Number(v.dataset.dur) || 0); playing = null; });
        a.addEventListener('pause', () => { btn.innerHTML = svg('play'); });
        a.addEventListener('play', () => { btn.innerHTML = svg('pause'); });
        a.addEventListener('error', () => toast('Die Sprachnachricht kann auf diesem Gerät nicht abgespielt werden.', 'error'));
        v.__audio = a;
        v.querySelector('.voice-bar').addEventListener('click', (ev) => {
          const r = ev.currentTarget.getBoundingClientRect();
          a.currentTime = ((ev.clientX - r.left) / r.width) * dur();
        });
      }
      const a = v.__audio;
      if (a.paused) {
        if (playing && playing !== a) playing.pause();
        playing = a;
        a.play().catch(() => {});
      } else a.pause();
    });

    /* reactions + delete: long press (phone) or right click / double click (computer) */
    let menu = null;
    const closeMenu = () => { menu?.remove(); menu = null; log.querySelector('.bubble.picked')?.classList.remove('picked'); };
    const openMenu = (b) => {
      closeMenu();
      if (b.querySelector('.bubble-deleted')) return;
      b.classList.add('picked');
      menu = el('div', 'react-menu');
      menu.setAttribute('role', 'menu');
      REACTIONS.forEach((emo) => {
        const btn = el('button', 'react-pick', emo);
        btn.type = 'button';
        btn.addEventListener('click', async () => {
          closeMenu();
          try {
            const res = await postJSON(api({ action: 'react' }), { s: b.dataset.s, id: b.dataset.mid, emoji: emo });
            renderReacts(b.querySelector('.reacts'), res.reactions);
          } catch (err) { toast(err.message, 'error'); }
        });
        menu.appendChild(btn);
      });
      if (form) {
        const rep = el('button', 'react-reply');
        rep.type = 'button'; rep.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 0 11H11"/></svg>'; rep.setAttribute('aria-label', 'Antworten');
        rep.addEventListener('click', () => { closeMenu(); setReply(b); });
        menu.appendChild(rep);
      }
      if (log.dataset.canPin === '1') {
        const pinned = log.dataset.pinned === b.dataset.mid;
        const pin = el('button', 'react-reply', '📌');
        pin.type = 'button'; pin.setAttribute('aria-label', pinned ? 'Lösen' : 'Anpinnen'); pin.title = pinned ? 'Lösen' : 'Anpinnen';
        pin.addEventListener('click', async () => {
          closeMenu();
          try {
            await postJSON(api({ action: 'pin' }), { id: b.dataset.mid });
            location.reload();
          } catch (err) { toast(err.message, 'error'); }
        });
        menu.appendChild(pin);
      }
      const own = b.classList.contains('mine');
      if (!own && !b.classList.contains('kind-deleted')) {   // report someone else's message to the admins
        const flag = el('button', 'react-reply', '⚑');
        flag.type = 'button'; flag.setAttribute('aria-label', 'Melden'); flag.title = 'Melden';
        flag.addEventListener('click', () => {
          closeMenu();
          const q = new URLSearchParams({ k: b.dataset.s === 'g' ? 'msg_g' : 'msg_d', id: b.dataset.mid, back: location.pathname + location.search });
          location.href = `${document.body.dataset.base || ''}/account/report/?${q}`;
        });
        menu.appendChild(flag);
      }
      if (own || log.dataset.admin === '1') {   // admins may delete any message they can see
        const del = el('button', 'react-del');
        del.type = 'button'; del.innerHTML = svg('trash'); del.setAttribute('aria-label', own ? 'Für alle löschen' : 'Als Admin löschen');
        del.addEventListener('click', async () => {
          closeMenu();
          if (!confirm(own ? 'Nachricht für alle löschen?' : 'Diese Nachricht als Admin für alle löschen?')) return;
          try { await postJSON(api({ action: 'unsend' }), { s: b.dataset.s, id: b.dataset.mid }); } catch (err) { toast(err.message, 'error'); }
        });
        menu.appendChild(del);
      }
      document.body.appendChild(menu);
      const r = b.getBoundingClientRect();
      const w = menu.offsetWidth;
      menu.style.left = `${Math.max(8, Math.min(innerWidth - w - 8, b.classList.contains('mine') ? r.right - w : r.left))}px`;
      menu.style.top = `${Math.max(8, r.top - menu.offsetHeight - 8)}px`;
      navigator.vibrate?.(10);
    };
    // Long press works on photos too (the photo is a link to the viewer; other links keep their own menu).
    const pressable = (t) => !t.closest('a:not(.bubble-photo), .voice');
    let pressTimer = null;
    let pressed = false;
    log.addEventListener('touchstart', (e) => {
      const b = e.target.closest('.bubble');
      pressed = false;
      if (!b || !pressable(e.target)) return;
      pressTimer = setTimeout(() => { pressed = true; openMenu(b); }, 450);
    }, { passive: true });
    ['touchmove', 'touchcancel'].forEach((t) => log.addEventListener(t, () => clearTimeout(pressTimer), { passive: true }));
    log.addEventListener('touchend', (e) => {
      clearTimeout(pressTimer);
      if (pressed) { pressed = false; e.preventDefault(); }   // after a long press: don't also open the photo
    });
    log.addEventListener('contextmenu', (e) => { const b = e.target.closest('.bubble'); if (b && pressable(e.target)) { e.preventDefault(); openMenu(b); } });
    log.addEventListener('dblclick', (e) => { const b = e.target.closest('.bubble'); if (b && !e.target.closest('.bubble-reply')) openMenu(b); });
    document.querySelector('.chat-pinned')?.addEventListener('click', async (e) => {
      const un = e.target.closest('[data-unpin]');
      if (un) {
        try { await postJSON(api({ action: 'pin' }), { id: un.dataset.unpin }); location.reload(); } catch (err) { toast(err.message, 'error'); }
        return;
      }
      const j = e.target.closest('[data-jump]');
      const orig = j && log.querySelector(`.bubble[data-mid="${CSS.escape(j.dataset.jump)}"]`);
      if (!j) return;
      if (!orig) { toast('Die Nachricht ist weiter oben – älter als hier geladen.'); return; }
      orig.scrollIntoView({ behavior: 'smooth', block: 'center' });
      orig.classList.remove('flash'); void orig.offsetWidth; orig.classList.add('flash');
    });
    log.addEventListener('click', (e) => {
      const q = e.target.closest('.bubble-reply');
      if (!q) return;
      const orig = log.querySelector(`.bubble[data-mid="${CSS.escape(q.dataset.jump)}"]`);
      if (!orig) { toast('Die Nachricht ist weiter oben – älter als hier geladen.'); return; }
      orig.scrollIntoView({ behavior: 'smooth', block: 'center' });
      orig.classList.remove('flash'); void orig.offsetWidth; orig.classList.add('flash');
    });
    let swipe = null;
    log.addEventListener('touchstart', (e) => {
      const b = e.target.closest('.bubble');
      swipe = form && b && !b.querySelector('.bubble-deleted') && e.touches.length === 1 ? { b, x: e.touches[0].clientX, y: e.touches[0].clientY, dx: 0 } : null;
    }, { passive: true });
    log.addEventListener('touchmove', (e) => {
      if (!swipe) return;
      const dx = e.touches[0].clientX - swipe.x;
      const dy = e.touches[0].clientY - swipe.y;
      if (Math.abs(dy) > Math.abs(dx) && !swipe.dx) { swipe = null; return; }   // scrolling
      swipe.dx = Math.max(0, Math.min(80, dx));
      swipe.b.style.transform = `translateX(${swipe.dx}px)`;
      swipe.b.classList.toggle('swipe-ready', swipe.dx > 56);
    }, { passive: true });
    log.addEventListener('touchend', () => {
      if (!swipe) return;
      const { b, dx } = swipe;
      swipe = null;
      b.classList.add('swipe-back'); b.style.transform = '';
      setTimeout(() => b.classList.remove('swipe-back', 'swipe-ready'), 220);
      if (dx > 56) { navigator.vibrate?.(10); setReply(b); }
    }, { passive: true });
    document.addEventListener('click', (e) => { if (menu && !menu.contains(e.target)) closeMenu(); }, true);
    log.addEventListener('scroll', () => { if (menu) closeMenu(); }, { passive: true });

    if (form) {
      /* text */
      let lastTypingSent = 0;
      const sync = () => {
        const empty = !input.value.trim();
        if (micBtn && window.MediaRecorder) { micBtn.hidden = !empty; sendBtn.hidden = empty; }
      };
      input.addEventListener('input', () => {
        sync();
        if (isGroup || !log.dataset.typing || !input.value.trim() || Date.now() - lastTypingSent < 2000) return;
        lastTypingSent = Date.now();
        wsSend({ t: 'typing', to: Number(target), sig: log.dataset.typing });
      });
      sync();

      let replyTo = null;
      const replyBar = el('div', 'chat-replybar');
      replyBar.hidden = true;
      replyBar.setAttribute('data-live-skip', '');
      form.before(replyBar);
      const clearReply = () => { replyTo = null; replyBar.hidden = true; replyBar.replaceChildren(); };
      setReply = (b) => {
        replyTo = b.dataset.mid;
        const name = b.classList.contains('mine') ? 'dir selbst' : (b.querySelector('.bubble-from')?.textContent || log.dataset.peer || '');
        const text = b.querySelector('.bubble-text')?.textContent.trim()
          || (b.querySelector('.bubble-photo') ? '📷 Foto' : b.querySelector('.voice') ? '🎤 Sprachnachricht' : '');
        const x = el('button', 'icon-btn');
        x.type = 'button'; x.setAttribute('aria-label', 'Antwort abbrechen');
        x.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
        x.addEventListener('click', () => { clearReply(); input.focus(); });
        const q = el('div', 'chat-replybar-text');
        q.append(el('b', '', `Antwort an ${name}`), el('span', '', text));
        replyBar.replaceChildren(q, x);
        replyBar.hidden = false;
        input.focus();
      };
      const withReply = (data) => {
        if (!replyTo) return data;
        if (data instanceof FormData) data.append('reply_to', replyTo); else data.reply_to = replyTo;
        return data;
      };

      const sending = async (fn) => {
        sendBtn.disabled = true;
        try {
          const res = await fn();
          clearReply();
          render(res.message);
          scrollDown();
          return true;
        } catch (err) {
          toast(err.message, 'error');
          return false;
        } finally {
          sendBtn.disabled = false;
        }
      };

      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const text = input.value.trim();
        if (!text) return;
        if (await sending(() => postJSON(api({ action: 'send' }), withReply({ ...who, body: text })))) {
          input.value = '';
          grow(input);
          sync();
        }
        input.focus();
      });
      input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey && !matchMedia('(pointer: coarse)').matches) {
          e.preventDefault();
          form.requestSubmit();
        }
      });

      /* photo */
      const photo = form.querySelector('[data-chat-photo]');
      photo?.addEventListener('change', async () => {
        const file = photo.files[0];
        photo.value = '';
        if (!file) return;
        const small = await shrinkImage(file, 1600);
        const fd = new FormData();
        Object.entries(who).forEach(([k, v]) => fd.append(k, v));
        fd.append('kind', 'image');
        withReply(fd);
        fd.append('file', small, small.name || 'foto.jpg');
        fd.append('body', input.value.trim());
        toast('Foto wird gesendet …');
        if (await sending(() => postJSON(api({ action: 'send_file' }), fd))) { input.value = ''; grow(input); sync(); }
      });

      /* voice: tap the mic, talk, tap send */
      const recBox = form.querySelector('[data-chat-rec]');
      let rec = null;
      let chunks = [];
      let recStart = 0;
      let recTimer = null;
      let recStream = null;
      const stopStream = () => { recStream?.getTracks().forEach((t) => t.stop()); recStream = null; };
      const recUI = (on) => {
        recBox.hidden = !on;
        form.classList.toggle('recording', on);
        clearInterval(recTimer);
        if (on) {
          const t = recBox.querySelector('[data-rec-time]');
          t.textContent = '0:00';
          recTimer = setInterval(() => {
            const s = (Date.now() - recStart) / 1000;
            t.textContent = fmt(s);
            if (s >= 179) recBox.querySelector('[data-rec-send]').click();
          }, 250);
        }
      };
      micBtn?.addEventListener('click', async () => {
        try {
          recStream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
        } catch (err) {
          toast(err?.name === 'NotAllowedError' ? 'Mikrofon nicht erlaubt. Erlauben: Schloss-Symbol neben der Adresse → Berechtigungen → Mikrofon.' : 'Kein Mikrofon gefunden.', 'error');
          return;
        }
        const type = ['audio/webm;codecs=opus', 'audio/mp4', 'audio/ogg;codecs=opus', 'audio/webm'].find((t) => MediaRecorder.isTypeSupported?.(t)) || '';
        rec = new MediaRecorder(recStream, type ? { mimeType: type, audioBitsPerSecond: 32000 } : undefined);
        chunks = [];
        rec.ondataavailable = (ev) => { if (ev.data.size) chunks.push(ev.data); };
        rec.start(250);
        recStart = Date.now();
        recUI(true);
      });
      const finish = (send) => new Promise((resolve) => {
        if (!rec) { resolve(); return; }
        const r = rec;
        rec = null;
        r.onstop = async () => {
          stopStream();
          recUI(false);
          const dur = Math.max(1, Math.round((Date.now() - recStart) / 1000));
          if (send && chunks.length) {
            const blob = new Blob(chunks, { type: r.mimeType || 'audio/webm' });
            const ext = /mp4/.test(blob.type) ? 'm4a' : /ogg/.test(blob.type) ? 'ogg' : 'webm';
            const fd = new FormData();
            Object.entries(who).forEach(([k, v]) => fd.append(k, v));
            fd.append('kind', 'voice');
            withReply(fd);
            fd.append('dur', dur);
            fd.append('file', blob, `sprachnachricht.${ext}`);
            await sending(() => postJSON(api({ action: 'send_file' }), fd));
          }
          resolve();
        };
        r.stop();
      });
      recBox?.querySelector('[data-rec-send]').addEventListener('click', () => finish(true));
      recBox?.querySelector('[data-rec-cancel]').addEventListener('click', () => finish(false));
      addEventListener('pagehide', () => { if (rec) finish(false); });
    }

    // Keep the newest message visible when the mobile keyboard opens (the page itself
    // follows the visible area, see "Mobile keyboard" below).
    if (window.visualViewport) {
      visualViewport.addEventListener('resize', () => {
        if (matchMedia('(max-width: 768px)').matches) requestAnimationFrame(scrollDown);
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

  /*
   * Viewer: the photos sit side by side and follow the finger when swiping (with a slide animation).
   * Tap a photo to zoom in (tap again to zoom out), pinch with two fingers or use the mouse wheel;
   * a zoomed photo can be moved around. Tapping next to the photo closes the viewer.
   */
  function openLightbox(urls, index) {
    const box = document.createElement('div');
    box.className = 'lightbox lb-open';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    const chevron = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>';
    box.innerHTML = `<div class="lb-track">${urls.map(() => '<div class="lb-slide"><img alt="" draggable="false"></div>').join('')}</div>
      <button class="lb-close" aria-label="Schließen"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg></button>
      ${urls.length > 1 ? `<button class="lb-prev" aria-label="Vorheriges Foto">${chevron}</button><button class="lb-next" aria-label="Nächstes Foto">${chevron}</button><span class="lb-count"></span>` : ''}`;
    const track = box.querySelector('.lb-track');
    const slides = [...track.children];
    const count = box.querySelector('.lb-count');
    const ZOOM = 2.5;
    const MAX = 5;
    let scale = 1;
    let tx = 0;
    let ty = 0;
    let dragX = 0;

    const img = () => slides[index].firstChild;
    const load = (i) => { const im = slides[i]?.firstChild; if (im && !im.src) im.src = urls[i]; };
    const placeTrack = (animate) => {
      track.classList.toggle('lb-anim', !!animate);
      track.style.transform = `translateX(calc(${-index * 100}% + ${dragX}px))`;
    };
    // keep a zoomed photo from being moved out of view
    const clamp = () => {
      const im = img();
      const sl = slides[index];
      const mx = Math.max(0, (im.offsetWidth * scale - sl.clientWidth) / 2);
      const my = Math.max(0, (im.offsetHeight * scale - sl.clientHeight) / 2);
      tx = Math.min(mx, Math.max(-mx, tx));
      ty = Math.min(my, Math.max(-my, ty));
    };
    const placeImg = (animate) => {
      const im = img();
      im.classList.toggle('lb-anim', !!animate);
      im.style.transform = scale === 1 ? '' : `translate(${tx}px, ${ty}px) scale(${scale})`;
      box.classList.toggle('lb-zoomed', scale > 1);
    };
    // zoom to s, keeping the point (x, y) on the screen where it is
    const zoomAt = (s, x, y, animate) => {
      s = Math.min(MAX, Math.max(1, s));
      const r = slides[index].getBoundingClientRect();
      const px = x - (r.left + r.width / 2);
      const py = y - (r.top + r.height / 2);
      tx = px - (px - tx) * (s / scale);
      ty = py - (py - ty) * (s / scale);
      scale = s;
      if (scale === 1) { tx = 0; ty = 0; }
      clamp();
      placeImg(animate);
    };
    const resetZoom = (animate) => { scale = 1; tx = 0; ty = 0; placeImg(animate); };

    const show = (i, animate = true) => {
      if (i < 0 || i >= urls.length) { dragX = 0; placeTrack(true); return; }
      if (i !== index) resetZoom(false);
      index = i;
      dragX = 0;
      [index - 1, index, index + 1].forEach(load);
      slides.forEach((sl, n) => sl.classList.toggle('cur', n === index));
      placeTrack(animate);
      if (count) count.textContent = `${index + 1} / ${urls.length}`;
      box.querySelector('.lb-prev')?.toggleAttribute('disabled', index === 0);
      box.querySelector('.lb-next')?.toggleAttribute('disabled', index === urls.length - 1);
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
      else if (e.target.closest('.lb-close')) history.back();
    });

    // Fingers and mouse: swipe, pinch, move a zoomed photo, tap
    const pts = new Map();
    let start = null;   // one finger: {x, y, lastX, lastY, moved, t, onImg}
    let pinch = null;   // two fingers: {dist, scale, tx, ty, x, y}
    const mid = () => { const [a, b] = [...pts.values()]; return { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, d: Math.hypot(a.x - b.x, a.y - b.y) }; };
    const startOne = (p, onImg = false) => { start = { x: p.x, y: p.y, lastX: p.x, lastY: p.y, moved: false, t: Date.now(), onImg }; };
    box.addEventListener('pointerdown', (e) => {
      if (e.target.closest('button') || (e.pointerType === 'mouse' && e.button !== 0)) return;
      pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
      try { box.setPointerCapture(e.pointerId); } catch { /* pointer already gone */ }
      if (pts.size === 2) {
        const m = mid();
        pinch = { dist: m.d, scale, tx, ty, x: m.x, y: m.y };
        start = null;
        dragX = 0; placeTrack(true);
      } else if (pts.size === 1) {
        startOne(pts.get(e.pointerId), !!e.target.closest('.lb-slide img'));   // (the pointer is captured, so remember it here)
      }
    });
    box.addEventListener('pointermove', (e) => {
      if (!pts.has(e.pointerId)) return;
      pts.set(e.pointerId, { x: e.clientX, y: e.clientY });
      if (pinch && pts.size >= 2) {
        const m = mid();
        scale = pinch.scale; tx = pinch.tx; ty = pinch.ty;
        zoomAt(pinch.scale * m.d / pinch.dist, pinch.x, pinch.y, false);
        tx += m.x - pinch.x; ty += m.y - pinch.y;   // two fingers also move the photo
        clamp(); placeImg(false);
        return;
      }
      if (!start) return;
      const p = pts.get(e.pointerId);
      if (Math.hypot(p.x - start.x, p.y - start.y) > 8) start.moved = true;
      if (scale > 1) {
        tx += p.x - start.lastX; ty += p.y - start.lastY;
        clamp(); placeImg(false);
      } else if (start.moved && urls.length > 1) {
        dragX = p.x - start.x;
        if ((index === 0 && dragX > 0) || (index === urls.length - 1 && dragX < 0)) dragX /= 3;   // rubber band at the ends
        placeTrack(false);
      }
      start.lastX = p.x; start.lastY = p.y;
    });
    const end = (e) => {
      if (!pts.has(e.pointerId)) return;
      const p = pts.get(e.pointerId);
      pts.delete(e.pointerId);
      if (pinch) {
        if (pts.size < 2) {
          pinch = null;
          if (scale < 1.05) resetZoom(true);
          if (pts.size === 1) { startOne([...pts.values()][0]); start.moved = true; }   // lifting one of two fingers is no tap
          else start = null;
        }
        return;
      }
      if (!start) return;
      const s = start;
      start = null;
      if (!s.moved) {
        if (s.onImg) {
          if (scale > 1) resetZoom(true); else zoomAt(ZOOM, p.x, p.y, true);   // tap = zoom in / out
        } else if (scale === 1) {
          history.back();   // tap next to the photo
        }
        return;
      }
      if (scale === 1 && urls.length > 1) {
        const fast = Math.abs(dragX) / Math.max(1, Date.now() - s.t) > .5;
        if (dragX < -60 || (fast && dragX < -20)) show(index + 1);
        else if (dragX > 60 || (fast && dragX > 20)) show(index - 1);
        else { dragX = 0; placeTrack(true); }
      }
    };
    box.addEventListener('pointerup', end);
    box.addEventListener('pointercancel', end);
    box.addEventListener('wheel', (e) => {
      e.preventDefault();
      zoomAt(scale * Math.exp(-e.deltaY * .0025), e.clientX, e.clientY, false);
    }, { passive: false });

    // The phone's back button closes the viewer instead of leaving the page.
    history.pushState({ lightbox: true }, '');
    addEventListener('popstate', onPop);
    document.addEventListener('keydown', onKey);
    document.body.style.overflow = 'hidden';
    document.body.appendChild(box);
    show(index, false);
    setTimeout(() => box.classList.remove('lb-open'), 400);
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
    bindPasswordToggles();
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

  /* ---------- Phone: big page title in the content, small one in the app bar once it has scrolled away ---------- */
  {
    const bar = document.querySelector('.appbar');
    let ticking = false;
    const update = () => {
      ticking = false;
      const big = document.querySelector('main .page-head h1');   // looked up each time: live updates may replace it
      bar.classList.toggle('big-title', !!big);
      if (big) bar.classList.toggle('title-in', big.getBoundingClientRect().bottom < bar.getBoundingClientRect().bottom + 4);
    };
    if (bar) {
      addEventListener('scroll', () => { if (!ticking) { ticking = true; requestAnimationFrame(update); } }, { passive: true });
      addEventListener('resize', update);
      document.addEventListener('connex:refreshed', update);
      update();
      requestAnimationFrame(() => requestAnimationFrame(() => bar.classList.add('title-anim')));
    }
  }

  /* ---------- Answer a comment: "antworten" prepares the comment field of that post ---------- */
  document.addEventListener('click', (e) => {
    const link = e.target.closest('.comment-reply-link');
    const form = link?.closest('.post')?.querySelector('.comment-form');
    if (!form) return;
    e.preventDefault();
    const field = form.querySelector('input[name="body"]');
    form.querySelector('input[name="parent"]').value = link.dataset.reply;
    form.dataset.liveDirty = '1';   // the live update must not reset it
    let chip = form.querySelector('.replying');
    if (!chip) { chip = document.createElement('span'); chip.className = 'replying'; field.before(chip); }
    const x = document.createElement('button');
    x.type = 'button'; x.textContent = '×'; x.setAttribute('aria-label', 'Antwort abbrechen');
    x.addEventListener('click', () => {
      form.querySelector('input[name="parent"]').value = '';
      chip.remove(); field.placeholder = 'Kommentieren…'; delete form.dataset.liveDirty; field.focus();
    });
    chip.replaceChildren(document.createTextNode(`↩ ${link.dataset.name}`), x);
    field.placeholder = 'Antworten…';
    // answering an answer: the thread stays one level deep, so say whom you mean
    if (link.dataset.nested === '1' && !field.value.startsWith('@')) field.value = `@${link.dataset.user} `;
    field.focus();
    field.setSelectionRange(field.value.length, field.value.length);
  });

  /* ---------- Timetable on the phone: tap a day or swipe sideways ---------- */
  function ttShow(tt, day, dir) {
    const tab = tt.querySelector(`.tt-tab[data-day="${day}"]`);
    if (!tab) return;
    tt.querySelectorAll('.tt-tab, .tt-day').forEach((el) => {
      const on = el.dataset.day === String(day);
      el.classList.toggle('active', on);
      if (el.classList.contains('tt-tab')) el.setAttribute('aria-selected', on ? 'true' : 'false');
      if (on && el.classList.contains('tt-day')) el.style.setProperty('--tt-from', dir ? `${dir * 24}px` : '0');
    });
    // Keep the day in the address, so a refresh (and the live update) shows the same day.
    const u = new URL(location.href);
    u.searchParams.set('d', day);
    history.replaceState(history.state, '', u);
  }
  /* Tap a lesson → details (time, room, teacher, book, Termine of the day, material) */
  function ttDetails(lesson) {
    let info;
    try { info = JSON.parse(lesson.dataset.info); } catch { return; }
    let dlg = document.querySelector('dialog.tt-sheet');
    if (!dlg) {
      dlg = document.createElement('dialog');
      dlg.className = 'tt-sheet';
      dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });   // tap outside
      document.body.append(dlg);
    }
    const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text !== undefined) n.textContent = text; return n; };
    dlg.replaceChildren();
    dlg.style.setProperty('--h', info.h);
    dlg.setAttribute('aria-label', info.s);

    const head = el('div', 'tt-sheet-head');
    head.append(el('span', 'tt-sheet-dot'), el('h2', '', info.s));
    const close = el('button', 'icon-btn tt-sheet-close');
    close.type = 'button';
    close.setAttribute('aria-label', 'Schließen');
    close.innerHTML = '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    close.addEventListener('click', () => dlg.close());
    head.append(close);
    dlg.append(head);
    if (info.c) dlg.append(el('p', 'tt-sheet-status cancel', 'Diese Stunde entfällt.'));
    else if (info.n) dlg.append(el('p', 'tt-sheet-status now', 'Läuft gerade'));

    const dl = el('dl', 'tt-sheet-rows');
    const row = (k, v) => { const d = el('div'); d.append(el('dt', '', k), el('dd', '', v)); dl.append(d); };
    row('Tag', info.day);
    row('Zeit', `${info.time} · ${info.min} Min.`);
    (info.rows || []).forEach(([k, v]) => row(k, v));
    dlg.append(dl);

    if (info.book) {
      const a = el('a', 'book-ref tt-sheet-book', `📘 ${info.book.t}`);
      a.href = info.book.u; a.target = '_blank'; a.rel = 'noopener noreferrer';
      dlg.append(a);
    }
    if (info.ev && info.ev.length) {
      dlg.append(el('h3', 'tt-sheet-sub', 'Termine an diesem Tag'));
      const ul = el('ul', 'tt-sheet-events');
      info.ev.forEach(([emoji, kind, title, time]) => {
        const li = el('li');
        li.append(el('span', 'tt-sheet-emoji', emoji), el('span', '', title), el('span', 'muted small', time ? `${kind} · ${time}` : kind));
        ul.append(li);
      });
      dlg.append(ul);
      const all = el('a', 'small text-link', 'Alle Termine ansehen');
      all.href = info.termine;
      dlg.append(all);
    }
    if (info.week) dlg.append(el('p', 'muted small tt-sheet-week', info.week));
    const actions = el('div', 'tt-sheet-actions');
    if (info.add) {
      const add = el('a', 'btn btn-block', 'Termin eintragen');
      add.href = info.add;
      add.title = 'Hausaufgabe, Test oder Abgabe – Fach und Datum der nächsten Stunde sind schon ausgefüllt';
      actions.append(add);
    }
    const more = el('a', 'btn btn-secondary btn-block', `Lernmaterial zu ${info.s}`);
    more.href = info.more;
    actions.append(more);
    dlg.append(actions);

    dlg.showModal();
    close.focus();
  }
  document.addEventListener('click', (ev) => {
    const lesson = ev.target.closest('.tt .lesson[data-info]');
    if (lesson && !ev.target.closest('form, a, button')) ttDetails(lesson);
  });
  document.addEventListener('keydown', (ev) => {
    const lesson = ev.target.closest?.('.tt .lesson[data-info]');
    if (lesson && ev.target === lesson && (ev.key === 'Enter' || ev.key === ' ')) { ev.preventDefault(); ttDetails(lesson); }
  });

  document.addEventListener('click', (ev) => {
    const tab = ev.target.closest('.tt-tab');
    if (!tab) return;
    const tt = tab.closest('[data-tt]');
    const cur = tt.querySelector('.tt-tab.active');
    ttShow(tt, tab.dataset.day, cur ? Math.sign(Number(tab.dataset.day) - Number(cur.dataset.day)) : 0);
  });
  let ttTouch = null;
  document.addEventListener('touchstart', (ev) => {
    const grid = ev.target.closest('.tt-grid');
    ttTouch = grid && ev.touches.length === 1 ? { grid, x: ev.touches[0].clientX, y: ev.touches[0].clientY } : null;
  }, { passive: true });
  document.addEventListener('touchend', (ev) => {
    if (!ttTouch) return;
    const t = ev.changedTouches[0];
    const dx = t.clientX - ttTouch.x;
    const dy = t.clientY - ttTouch.y;
    const tt = ttTouch.grid.closest('[data-tt]');
    ttTouch = null;
    if (Math.abs(dx) < 50 || Math.abs(dx) < Math.abs(dy) * 1.5) return;   // not a sideways swipe
    const tabs = [...tt.querySelectorAll('.tt-tab')];
    const i = tabs.findIndex((el) => el.classList.contains('active'));
    const next = tabs[i + (dx < 0 ? 1 : -1)];
    if (next) ttShow(tt, next.dataset.day, dx < 0 ? 1 : -1);
  }, { passive: true });
})();
