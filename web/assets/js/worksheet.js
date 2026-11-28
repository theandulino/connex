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
    const tableOpts = panel.querySelector('[data-table-opts]');
    const solRow = panel.querySelector('[data-sol-row]');
    const rowsIn = panel.querySelector('[data-rows]');
    const colsIn = panel.querySelector('[data-cols]');
    const tptIn = panel.querySelector('[data-tpt]');
    const hrIn = panel.querySelector('[data-hr]');
    const hcIn = panel.querySelector('[data-hc]');
    const tableSol = panel.querySelector('[data-table-sol]');
    const cellOpen = (f, r, c) => !(f.hr && r === 0) && !(f.hc && c === 0);
    // Keeps the solution grid the same size as the table.
    const fitTable = (f) => {
      f.r = clamp(Number(f.r) || 3, 1, 20);
      f.c = clamp(Number(f.c) || 3, 1, 10);
      const s = Array.isArray(f.s) ? f.s : [];
      f.s = Array.from({ length: f.r }, (_, r) => Array.from({ length: f.c }, (_, c) => String(s[r]?.[c] ?? '')));
      const shares = (a, n) => (Array.isArray(a) && a.length === n ? a.map(Number) : Array(n).fill(100 / n));
      f.cw = shares(f.cw, f.c);
      f.rh = shares(f.rh, f.r);
    };
    const tracks = (a) => a.map((v) => `${v}fr`).join(' ');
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
      const hasSol = f.k === 'table' ? f.s.some((row) => row.some(Boolean)) : !!f.s;
      n.className = `ws-box k-${f.k}${selected === f.id ? ' selected' : ''}${hasSol ? ' has-sol' : ''}`;
      const label = n.querySelector('.ws-box-label');
      if (f.k === 'table') {
        // grid preview: heading cells shaded, solutions shown small
        label.className = 'ws-box-label ws-box-grid';
        label.style.gridTemplateColumns = tracks(f.cw);
        label.style.gridTemplateRows = tracks(f.rh);
        // draggable lines between columns/rows (only while selected)
        n.querySelectorAll('.ws-div').forEach((d) => d.remove());
        if (selected === f.id) {
          let sum = 0;
          f.cw.slice(0, -1).forEach((v, i) => {
            sum += v;
            const d = document.createElement('span');
            d.className = 'ws-div col'; d.dataset.i = i; d.style.left = `${sum}%`;
            n.appendChild(d);
          });
          sum = 0;
          f.rh.slice(0, -1).forEach((v, i) => {
            sum += v;
            const d = document.createElement('span');
            d.className = 'ws-div row'; d.dataset.i = i; d.style.top = `${sum}%`;
            n.appendChild(d);
          });
        }
        label.replaceChildren(...f.s.flatMap((row, r) => row.map((v, c) => {
          const cell = document.createElement('span');
          cell.className = cellOpen(f, r, c) ? '' : 'head';
          cell.textContent = cellOpen(f, r, c) ? v : '';
          return cell;
        })));
      } else {
        label.className = 'ws-box-label';
        label.style.gridTemplateColumns = '';
        label.style.gridTemplateRows = '';
        n.querySelectorAll('.ws-div').forEach((d) => d.remove());
        label.textContent = f.k === 'check' ? (f.s ? (['1', 'x', 'ja', 'true', '✓'].includes(f.s.toLowerCase()) ? '☑' : '☐') : '') : (f.s || '');
      }
    }
    fields.filter((f) => f.k === 'table').forEach(fitTable);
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
        const isTable = f.k === 'table';
        tableOpts.hidden = !isTable;
        solRow.hidden = isTable;
        if (isTable) {
          rowsIn.value = f.r; colsIn.value = f.c; tptIn.value = f.pt ?? 1;
          hrIn.checked = !!f.hr; hcIn.checked = !!f.hc;
          buildSolGrid(f);
        }
        solInput.value = isTable ? '' : (f.s || '');
        ptInput.value = f.pt ?? 1;
        panel.querySelector('[data-sol-label]').textContent = f.k === 'check' ? 'Lösung: x = soll angekreuzt sein, 0 = nicht (leer = ohne Bewertung)' : 'Lösung (optional, Alternativen mit | trennen)';
        solInput.placeholder = f.k === 'check' ? 'x oder 0' : 'z. B. Volt|V';
      }
      paintAll();
    }

    function buildSolGrid(f) {
      tableSol.style.setProperty('--c', f.c);
      tableSol.replaceChildren(...f.s.flatMap((row, r) => row.map((v, c) => {
        const i = document.createElement('input');
        i.type = 'text';
        i.maxLength = 100;
        if (!cellOpen(f, r, c)) { i.disabled = true; i.placeholder = 'Titel'; return i; }
        i.value = v;
        i.placeholder = `${r + 1}/${c + 1}`;
        i.setAttribute('aria-label', `Lösung Zeile ${r + 1}, Spalte ${c + 1}`);
        i.addEventListener('input', () => { f.s[r][c] = i.value.slice(0, 100); paint(f); save(); });
        return i;
      })));
    }
    const tableChange = () => {
      const f = fields.find((x) => x.id === selected);
      if (!f || f.k !== 'table') return;
      f.r = rowsIn.value; f.c = colsIn.value;
      f.hr = hrIn.checked ? 1 : 0; f.hc = hcIn.checked ? 1 : 0;
      f.pt = clamp(Number(tptIn.value) || 0, 0, 100);
      if (Number(f.r) !== f.rh.length) f.rh = null;
      if (Number(f.c) !== f.cw.length) f.cw = null;
      fitTable(f);
      rowsIn.value = f.r; colsIn.value = f.c;
      buildSolGrid(f); paint(f); save();
    };
    [rowsIn, colsIn, tptIn, hrIn, hcIn].forEach((n) => n.addEventListener('change', tableChange));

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
          const div = e.target.closest('.ws-div');
          if (div && selected === f.id) {
            drag = { mode: div.classList.contains('col') ? 'col' : 'row', i: Number(div.dataset.i), f, start: p, orig: { cw: [...f.cw], rh: [...f.rh] }, page, moved: false };
          } else {
            select(f.id);
            drag = { mode: e.target.closest('.ws-handle') ? 'resize' : 'move', f, start: p, orig: { ...f }, page, moved: false };
          }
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
        } else if (drag.mode === 'col' || drag.mode === 'row') {
          // move one line: the two neighbouring columns/rows share the space
          const key = drag.mode === 'col' ? 'cw' : 'rh';
          const a = [...drag.orig[key]];
          const delta = ((drag.mode === 'col' ? dx / f.w : dy / f.h) * 100);
          const i = drag.i;
          const pair = a[i] + a[i + 1];
          a[i] = round(clamp(a[i] + delta, 3, pair - 3));
          a[i + 1] = round(pair - a[i]);
          f[key] = a;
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
        const was = f.k;
        f.k = e.target.value;
        if (f.k === 'check') { f.w = Math.min(f.w, 3.5); f.h = Math.min(f.h, 3.5) || 2.5; }
        if (f.k === 'table') {
          f.s = []; f.hr = f.hr || 0; f.hc = f.hc || 0;
          fitTable(f);
          // a table needs room: at least a few lines high
          f.w = Math.max(f.w, 30); f.h = Math.max(f.h, 9);
          f.w = Math.min(f.w, 100 - f.x); f.h = Math.min(f.h, 100 - f.y);
        } else if (was === 'table') {
          f.s = ''; delete f.r; delete f.c; delete f.hr; delete f.hc; delete f.cw; delete f.rh;
        }
        select(f.id);
        save();
        return;
      }
      if (e.target.closest('[data-table-opts]')) return;   // handled by tableChange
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
      const n = { ...f, id: uid(), y: round(clamp(f.y + f.h + 1, 0, 100 - f.h)), s: f.k === 'table' ? f.s.map((row) => [...row]) : f.s, cw: f.cw && [...f.cw], rh: f.rh && [...f.rh] };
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
      fill.querySelectorAll('[data-fid]').forEach((n) => {
        if (n.dataset.r !== undefined) {
          // table cell → answers[id][row][col]
          const t = (out[n.dataset.fid] ||= []);
          (t[n.dataset.r] ||= [])[n.dataset.c] = n.value;
          return;
        }
        out[n.dataset.fid] = n.type === 'checkbox' ? n.checked : n.value;
      });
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
      const t = e.target;
      if (t.dataset?.r !== undefined && ['ArrowUp', 'ArrowDown'].includes(e.key)) {
        const r = Number(t.dataset.r) + (e.key === 'ArrowDown' ? 1 : -1);
        const next = fill.querySelector(`[data-fid="${t.dataset.fid}"][data-r="${r}"][data-c="${t.dataset.c}"]`);
        if (next) { e.preventDefault(); next.focus(); }
        return;
      }
      if (e.key !== 'Enter' || e.target.tagName !== 'INPUT' || e.target.type !== 'text') return;
      e.preventDefault();
      const all = [...fill.querySelectorAll('[data-fid]')];
      all[all.indexOf(e.target) + 1]?.focus();
    });
    fill.addEventListener('submit', () => { dirty = false; });
  }
})();
