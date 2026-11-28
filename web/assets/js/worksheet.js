/* CONNEX Arbeitsblätter: field editor for teachers, autosave while students fill in. */
(() => {
  'use strict';

  const csrf = document.body.dataset.csrf || '';
  const post = async (url, params) => {
    const res = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': csrf }, body: new URLSearchParams(params) });
    const json = await res.json().catch(() => ({ ok: false, error: 'Unerwartete Antwort.' }));
    if (!res.ok || json.ok === false) throw new Error(json.error || 'Fehler');
    return json;
  };

  /* =========================================================
     Editor: draw, move, resize, configure answer fields
     ========================================================= */
  const editor = document.getElementById('ws-editor');
  if (editor) {
    let fields = [];
    try { fields = JSON.parse(editor.dataset.fields || '[]'); } catch { /* none */ }
    const pages = [...editor.querySelectorAll('.ws-page')];
    const panel = editor.querySelector('[data-ws-panel]');
    const statusEl = editor.querySelector('[data-ws-status]');
    const solInput = panel.querySelector('[data-sol]');
    const ptInput = panel.querySelector('[data-pt]');
    let selected = null;
    let saveTimer = null;
    const uid = () => Math.random().toString(36).slice(2, 10);
    const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
    const round = (v) => Math.round(v * 100) / 100;

    const status = (t) => { statusEl.textContent = t; };
    function save() {
      clearTimeout(saveTimer);
      status(`${fields.length} Felder · speichert …`);
      saveTimer = setTimeout(async () => {
        try {
          await post(editor.dataset.url, { do: 'save_fields', fields: JSON.stringify(fields) });
          status(`${fields.length} Felder · gespeichert`);
        } catch (err) { status(`Nicht gespeichert: ${err.message}`); }
      }, 600);
    }

    function nodeFor(f) {
      let n = editor.querySelector(`.ws-box[data-id="${f.id}"]`);
      if (!n) {
        n = document.createElement('div');
        n.className = 'ws-box';
        n.dataset.id = f.id;
        n.innerHTML = '<span class="ws-box-label"></span><span class="ws-handle" aria-hidden="true"></span>';
        pages[f.p]?.appendChild(n);
      }
      return n;
    }
    function paint(f) {
      const n = nodeFor(f);
      if (n.parentElement !== pages[f.p]) pages[f.p]?.appendChild(n);
      Object.assign(n.style, { left: `${f.x}%`, top: `${f.y}%`, width: `${f.w}%`, height: `${f.h}%` });
      n.className = `ws-box k-${f.k}${selected === f.id ? ' selected' : ''}${f.s ? ' has-sol' : ''}`;
      n.querySelector('.ws-box-label').textContent = f.k === 'check' ? (f.s ? (['1', 'x', 'ja', 'true', '✓'].includes(f.s.toLowerCase()) ? '☑' : '☐') : '') : (f.s || '');
    }
    const paintAll = () => {
      editor.querySelectorAll('.ws-box').forEach((n) => { if (!fields.some((f) => f.id === n.dataset.id)) n.remove(); });
      fields.forEach(paint);
    };

    function select(id) {
      selected = id;
      const f = fields.find((x) => x.id === id);
      panel.hidden = !f;
      if (f) {
        panel.querySelectorAll('input[name=ws-kind]').forEach((r) => { r.checked = r.value === f.k; });
        solInput.value = f.s || '';
        ptInput.value = f.pt ?? 1;
        panel.querySelector('[data-sol-label]').textContent = f.k === 'check' ? 'Lösung: x = soll angekreuzt sein, 0 = nicht (leer = ohne Bewertung)' : 'Lösung (optional, Alternativen mit | trennen)';
        solInput.placeholder = f.k === 'check' ? 'x oder 0' : 'z. B. Volt|V';
      }
      paintAll();
    }

    // Pointer: draw a new field on empty paper, move a field, or resize it with the corner.
    let drag = null;
    const pos = (page, e) => {
      const r = page.getBoundingClientRect();
      return { x: clamp(((e.clientX - r.left) / r.width) * 100, 0, 100), y: clamp(((e.clientY - r.top) / r.height) * 100, 0, 100) };
    };
    pages.forEach((page, pi) => {
      page.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) return;
        const box = e.target.closest('.ws-box');
        const p = pos(page, e);
        if (box) {
          const f = fields.find((x) => x.id === box.dataset.id);
          select(f.id);
          drag = { mode: e.target.closest('.ws-handle') ? 'resize' : 'move', f, start: p, orig: { ...f }, page, moved: false };
        } else {
          const f = { id: uid(), p: pi, x: round(p.x), y: round(p.y), w: 0, h: 0, k: 'text', s: '', pt: 1 };
          drag = { mode: 'draw', f, start: p, page, moved: false };
        }
        try { page.setPointerCapture(e.pointerId); } catch { /* pointer already gone */ }
        e.preventDefault();
      });
      page.addEventListener('pointermove', (e) => {
        if (!drag || drag.page !== page) return;
        const p = pos(page, e);
        const dx = p.x - drag.start.x;
        const dy = p.y - drag.start.y;
        if (Math.abs(dx) + Math.abs(dy) > 0.6) drag.moved = true;
        const f = drag.f;
        if (drag.mode === 'draw') {
          if (!drag.moved) return;
          if (!fields.includes(f)) { fields.push(f); }
          f.x = round(Math.min(drag.start.x, p.x)); f.y = round(Math.min(drag.start.y, p.y));
          f.w = round(Math.abs(dx)); f.h = round(Math.abs(dy));
          selected = f.id;
        } else if (drag.mode === 'move') {
          f.x = round(clamp(drag.orig.x + dx, 0, 100 - f.w));
          f.y = round(clamp(drag.orig.y + dy, 0, 100 - f.h));
        } else {
          f.w = round(clamp(drag.orig.w + dx, 1, 100 - f.x));
          f.h = round(clamp(drag.orig.h + dy, 0.8, 100 - f.y));
        }
        paint(f);
      });
      const end = () => {
        if (!drag || drag.page !== page) return;
        const { f, mode, moved } = drag;
        drag = null;
        if (mode === 'draw') {
          if (!moved || f.w < 1.5 || f.h < 0.8) {
            // A simple tap on paper: place a standard-size text field there.
            if (!moved) {
              const n = { ...f, w: 22, h: 3.2, x: round(clamp(f.x - 1, 0, 78)), y: round(clamp(f.y - 1.6, 0, 96.8)) };
              const i = fields.indexOf(f);
              if (i >= 0) fields.splice(i, 1);
              fields.push(n);
              select(n.id);
              save();
              return;
            }
            const i = fields.indexOf(f);
            if (i >= 0) fields.splice(i, 1);
            paintAll();
            return;
          }
          // Measured on screen: tall boxes are multi-line, small squares are checkboxes.
          const r = page.getBoundingClientRect();
          const wpx = (f.w / 100) * r.width;
          const hpx = (f.h / 100) * r.height;
          if (wpx < r.width * 0.06 && hpx < r.width * 0.06 && wpx / hpx > 0.6 && wpx / hpx < 1.6) f.k = 'check';
          else if (hpx > r.width * 0.07) f.k = 'area';
          select(f.id);
        }
        if (moved || mode === 'draw') save();
      };
      page.addEventListener('pointerup', end);
      page.addEventListener('pointercancel', end);
    });

    panel.addEventListener('change', (e) => {
      const f = fields.find((x) => x.id === selected);
      if (!f) return;
      if (e.target.name === 'ws-kind') {
        f.k = e.target.value;
        if (f.k === 'check') { f.w = Math.min(f.w, 3.5); f.h = Math.min(f.h, 3.5) || 2.5; }
        select(f.id);
      }
      save();
    });
    solInput.addEventListener('input', () => { const f = fields.find((x) => x.id === selected); if (f) { f.s = solInput.value.slice(0, 300); paint(f); save(); } });
    ptInput.addEventListener('input', () => { const f = fields.find((x) => x.id === selected); if (f) { f.pt = clamp(Number(ptInput.value) || 0, 0, 100); save(); } });
    panel.querySelector('[data-del]').addEventListener('click', () => {
      fields = fields.filter((x) => x.id !== selected);
      select(null); save();
    });
    panel.querySelector('[data-dup]').addEventListener('click', () => {
      const f = fields.find((x) => x.id === selected);
      if (!f) return;
      const n = { ...f, id: uid(), y: round(clamp(f.y + f.h + 1, 0, 100 - f.h)) };
      fields.push(n); select(n.id); save();
    });
    panel.querySelector('[data-done]').addEventListener('click', () => select(null));
    document.addEventListener('keydown', (e) => {
      if (!selected || e.target.closest('input, textarea')) return;
      if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); panel.querySelector('[data-del]').click(); }
      if (e.key === 'Escape') select(null);
    });
    paintAll();
  }

  /* =========================================================
     Filling in: autosave a few seconds after typing
     ========================================================= */
  const fill = document.getElementById('ws-fill');
  if (fill && !fill.hasAttribute('data-locked')) {
    const savedEl = fill.querySelector('[data-ws-saved]');
    let timer = null;
    let dirty = false;
    const collect = () => {
      const out = {};
      fill.querySelectorAll('[data-fid]').forEach((n) => { out[n.dataset.fid] = n.type === 'checkbox' ? n.checked : n.value; });
      return out;
    };
    const save = async () => {
      if (!dirty) return;
      dirty = false;
      try {
        const res = await post(fill.dataset.url, { do: 'save', answers: JSON.stringify(collect()) });
        if (savedEl) savedEl.textContent = `Zwischengespeichert ${res.saved.slice(0, 5)}`;
      } catch (err) {
        dirty = true;
        if (savedEl) savedEl.textContent = `Nicht gespeichert: ${err.message}`;
      }
    };
    fill.addEventListener('input', () => {
      dirty = true;
      if (savedEl) savedEl.textContent = 'Ungespeicherte Änderungen …';
      clearTimeout(timer);
      timer = setTimeout(save, 2500);
    });
    document.addEventListener('visibilitychange', () => { if (document.hidden) save(); });
    addEventListener('pagehide', () => {
      if (!dirty) return;
      const body = new URLSearchParams({ do: 'save', answers: JSON.stringify(collect()), _csrf: csrf });
      navigator.sendBeacon?.(fill.dataset.url, body);
    });
    // Enter in a one-line field jumps to the next field instead of submitting.
    fill.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || e.target.type !== 'text') return;
      e.preventDefault();
      const all = [...fill.querySelectorAll('[data-fid]')];
      all[all.indexOf(e.target) + 1]?.focus();
    });
    fill.addEventListener('submit', () => { dirty = false; });
  }
})();
