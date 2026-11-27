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

  /* ---------- Confirm dialogs ---------- */
  document.addEventListener('submit', (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  }, true);

  /* ---------- Back button: behave like a native app ---------- */
  document.querySelectorAll('[data-back]').forEach((a) => {
    a.addEventListener('click', (e) => {
      if (document.referrer && new URL(document.referrer).origin === location.origin && history.length > 1) {
        e.preventDefault();
        history.back();
      }
    });
  });

  /* ---------- Floating action button ---------- */
  document.querySelectorAll('[data-focus]').forEach((btn) => {
    btn.addEventListener('click', (e) => {
      const target = document.querySelector(btn.dataset.focus);
      if (!target) return;
      e.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'center' });
      setTimeout(() => target.focus(), 250);
    });
  });

  /* ---------- Auto-growing textareas ---------- */
  function grow(t) {
    t.style.height = 'auto';
    t.style.height = `${Math.min(t.scrollHeight + 2, 240)}px`;
  }
  document.querySelectorAll('textarea[data-autogrow]').forEach((t) => {
    t.addEventListener('input', () => grow(t));
  });

  /* ---------- Character counters ---------- */
  document.querySelectorAll('[data-counter]').forEach((t) => {
    const out = document.querySelector(t.dataset.counter);
    const max = Number(t.getAttribute('maxlength')) || 0;
    const update = () => { if (out) out.textContent = `${t.value.length} / ${max}`; };
    t.addEventListener('input', update);
    update();
  });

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

  /* ---------- Badges (unread messages / friend requests) ---------- */
  async function refreshBadges() {
    if (!body.classList.contains('has-tabbar') || document.hidden) return;
    try {
      const res = await fetch(api({ action: 'badges' }), { credentials: 'same-origin' });
      if (!res.ok) return;
      const data = await res.json();
      for (const [key, count] of Object.entries({ chat: data.unread, friends: data.requests })) {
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
    } catch { /* offline */ }
  }
  setInterval(refreshBadges, 30000);
  document.addEventListener('visibilitychange', refreshBadges);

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
    setInterval(poll, 3000);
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

  document.querySelectorAll('input[type=file][data-resize]').forEach((input) => {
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
  const onboarding = document.querySelector('[data-onboarding]');
  if (onboarding) {
    try { if (localStorage.getItem('connex-onboarding-hidden') === '1') onboarding.hidden = true; } catch { /* private mode */ }
    onboarding.querySelector('[data-dismiss-onboarding]')?.addEventListener('click', () => {
      onboarding.hidden = true;
      try { localStorage.setItem('connex-onboarding-hidden', '1'); } catch { /* ignore */ }
      toast('Ausgeblendet. Hilfe findest du jederzeit unter MyLBS → Hilfe.');
    });
  }

  /* ---------- "Link einfügen" buttons (clipboard) ---------- */
  document.querySelectorAll('[data-paste-into]').forEach((btn) => {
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

  /* ---------- Live check for digi4school links ---------- */
  document.querySelectorAll('input[data-d4s-check]').forEach((input) => {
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

  /* ---------- "Install app" prompt ---------- */
  // The browser may announce "installable" before this script runs — an inline
  // snippet in <head> keeps that event in window.__bip so it is never lost.
  let deferredPrompt = window.__bip || null;
  const ua = navigator.userAgent;
  const isIOS = /iphone|ipad|ipod/i.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const platform = isIOS ? 'ios' : /SamsungBrowser/i.test(ua) ? 'samsung' : /android/i.test(ua) ? 'android' : 'desktop';
  const installCards = document.querySelectorAll('.install-card');
  const installPage = document.querySelector('[data-install-state]');

  function refreshInstallUI(installed = isStandalone) {
    // Small cards (start page, settings): always visible until installed.
    installCards.forEach((c) => c.classList.toggle('show', !installed));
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

  document.querySelectorAll('[data-install]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (!deferredPrompt) { location.href = `${base}/install/`; return; }
      deferredPrompt.prompt();
      const { outcome } = await deferredPrompt.userChoice;
      deferredPrompt = null;
      refreshInstallUI(outcome === 'accepted');
      if (outcome !== 'accepted') toast('Kein Problem – du kannst CONNEX jederzeit über das Browser-Menü installieren.');
    });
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
