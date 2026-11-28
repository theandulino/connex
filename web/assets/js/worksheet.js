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

    /* ---------- automatic detection: tables, answer lines, empty boxes, checkboxes ---------- */
    const detectBtn = document.querySelector('[data-ws-detect]');
    const detectMsg = document.querySelector('[data-ws-detect-msg]');

    /** Page image → ink map. Photos: straightened first (small tilt), threshold follows the local brightness. */
    function inkMap(img) {
      const W = 1000;
      const H = Math.round((img.naturalHeight * W) / img.naturalWidth);
      const cv = document.createElement('canvas');
      cv.width = W; cv.height = H;
      const g = cv.getContext('2d', { willReadFrequently: true });
      const draw = (deg) => {
        g.setTransform(1, 0, 0, 1, 0, 0);
        g.fillStyle = '#fff'; g.fillRect(0, 0, W, H);
        g.translate(W / 2, H / 2); g.rotate((-deg * Math.PI) / 180);
        g.drawImage(img, -W / 2, -H / 2, W, H);
        g.setTransform(1, 0, 0, 1, 0, 0);
      };
      const binarize = () => {
        const px = g.getImageData(0, 0, W, H).data;
        const lum = new Float32Array(W * H);
        for (let i = 0, j = 0; i < px.length; i += 4, j++) lum[j] = (px[i] * 299 + px[i + 1] * 587 + px[i + 2] * 114) / 1000;
        // local mean over a 41 px window (shadows and uneven light in photos)
        const L = new Float64Array((W + 1) * (H + 1));
        for (let y = 0; y < H; y++) {
          let row = 0;
          for (let x = 0; x < W; x++) { row += lum[y * W + x]; L[(y + 1) * (W + 1) + x + 1] = L[y * (W + 1) + x + 1] + row; }
        }
        const R = 20;
        const ink = new Uint8Array(W * H);
        for (let y = 0; y < H; y++) {
          const y1 = Math.max(0, y - R); const y2 = Math.min(H, y + R + 1);
          for (let x = 0; x < W; x++) {
            const x1 = Math.max(0, x - R); const x2 = Math.min(W, x + R + 1);
            const mean = (L[y2 * (W + 1) + x2] - L[y1 * (W + 1) + x2] - L[y2 * (W + 1) + x1] + L[y1 * (W + 1) + x1]) / ((x2 - x1) * (y2 - y1));
            const v = lum[y * W + x];
            ink[y * W + x] = v < 185 && v < mean * 0.8 ? 1 : 0;
          }
        }
        return ink;
      };
      draw(0);
      let ink = binarize();
      // Tilt: the angle at which the rows of ink are sharpest (projection profile), −4° … 4°.
      const pts = [];
      // every row (skipping rows would leave an artificial comb pattern at 0°), every 2nd column
      for (let y = 0; y < H; y++) for (let x = 0; x < W; x += 2) if (ink[y * W + x]) pts.push(x - W / 2, y - H / 2);
      let best = 0; let bestScore = -1;
      for (let deg = -4; deg <= 4.001; deg += 0.25) {
        const a = (-deg * Math.PI) / 180; const sin = Math.sin(a); const cos = Math.cos(a);
        const hist = new Float64Array(H + 200);
        for (let i = 0; i < pts.length; i += 2) {
          const yy = Math.round(pts[i] * sin + pts[i + 1] * cos + H / 2 + 100);
          if (yy >= 0 && yy < hist.length) hist[yy]++;
        }
        let score = 0;
        for (let k = 1; k < hist.length; k++) score += (hist[k] - hist[k - 1]) ** 2;
        if (score > bestScore * 1.0005) { bestScore = score; best = deg; }
      }
      if (Math.abs(best) >= 0.2) { draw(best); ink = binarize(); }
      const S = new Uint32Array((W + 1) * (H + 1));
      for (let y = 0; y < H; y++) {
        let row = 0;
        for (let x = 0; x < W; x++) { row += ink[y * W + x]; S[(y + 1) * (W + 1) + x + 1] = S[y * (W + 1) + x + 1] + row; }
      }
      const density = (x1, y1, x2, y2) => {
        x1 = clamp(Math.round(x1), 0, W); x2 = clamp(Math.round(x2), 0, W);
        y1 = clamp(Math.round(y1), 0, H); y2 = clamp(Math.round(y2), 0, H);
        const a = (x2 - x1) * (y2 - y1);
        return a > 0 ? (S[y2 * (W + 1) + x2] - S[y1 * (W + 1) + x2] - S[y2 * (W + 1) + x1] + S[y1 * (W + 1) + x1]) / a : 0;
      };
      // point in the straightened picture → point on the real page
      const back = (x, y) => {
        const a = (best * Math.PI) / 180; const dx = x - W / 2; const dy = y - H / 2;
        return [dx * Math.cos(a) - dy * Math.sin(a) + W / 2, dx * Math.sin(a) + dy * Math.cos(a) + H / 2];
      };
      return { W, H, ink, density, back, tilt: best };
    }

    /**
     * Straight lines. Rows are looked at 3 px high (a line that is still a tiny bit crooked stays one line),
     * gap = how many blank pixels may interrupt it (big for dotted lines).
     */
    function lines(A, horizontal, minLen, { maxLen = Infinity, gap: maxGap = 2, band = 1 } = {}) {
      const { W, H, ink } = A;
      const n = horizontal ? H : W;
      const m = horizontal ? W : H;
      const at = (a, b) => {
        for (let k = -band; k <= band; k++) {
          const aa = a + k;
          if (aa >= 0 && aa < n && ink[horizontal ? aa * W + b : b * W + aa]) return 1;
        }
        return 0;
      };
      const out = [];
      for (let a = 0; a < n; a++) {
        let start = -1; let gap = 0;
        for (let b = 0; b <= m; b++) {
          const on = b < m && at(a, b);
          if (on) { if (start < 0) start = b; gap = 0; } else if (start >= 0) {
            gap++;
            if (gap > maxGap || b === m) {
              const end = b - gap;
              const len = end - start + 1;
              if (len >= minLen && len <= maxLen) out.push({ a, s: start, e: end });
              start = -1; gap = 0;
            }
          }
        }
      }
      const merged = [];
      for (const r of out) {
        let L = null;
        for (let k = merged.length - 1; k >= Math.max(0, merged.length - 80); k--) {
          const l = merged[k];
          if (r.a - l.a2 <= 2 && r.a > l.a2 - 1 && Math.min(l.e, r.e) - Math.max(l.s, r.s) > 0.6 * Math.min(l.e - l.s, r.e - r.s)) { L = l; break; }
        }
        if (L) { L.a2 = r.a; L.s = Math.min(L.s, r.s); L.e = Math.max(L.e, r.e); } else merged.push({ a1: r.a, a2: r.a, s: r.s, e: r.e });
      }
      return merged.map((l) => ({ pos: (l.a1 + l.a2) / 2, t: l.a2 - l.a1 + 1 - 2 * band, s: l.s, e: l.e, len: l.e - l.s }));
    }

    const uniq = (vals, tol) => vals.sort((a, b) => a - b).filter((v, i, arr) => i === 0 || v - arr[i - 1] > tol);

    /** Connected blobs of ink (for "o" answer bullets). */
    function blobs(A, maxSide, erase = []) {
      const { W, H } = A;
      const ink = A.ink.slice();
      for (const [x1, y1, x2, y2] of erase) {
        for (let y = Math.max(0, Math.floor(y1)); y <= Math.min(H - 1, Math.ceil(y2)); y++) {
          for (let x = Math.max(0, Math.floor(x1)); x <= Math.min(W - 1, Math.ceil(x2)); x++) ink[y * W + x] = 0;
        }
      }
      const seen = new Uint8Array(W * H);
      const out = [];
      const stack = [];
      for (let i = 0; i < W * H; i++) {
        if (!ink[i] || seen[i]) continue;
        let x1 = W; let y1 = H; let x2 = 0; let y2 = 0; let size = 0; let big = false;
        stack.push(i); seen[i] = 1;
        while (stack.length) {
          const p = stack.pop();
          const x = p % W; const y = (p - x) / W;
          size++;
          if (x < x1) x1 = x; if (x > x2) x2 = x; if (y < y1) y1 = y; if (y > y2) y2 = y;
          if (x2 - x1 > maxSide || y2 - y1 > maxSide) big = true;
          for (const q of [p - 1, p + 1, p - W, p + W]) {
            if (q >= 0 && q < W * H && ink[q] && !seen[q] && Math.abs((q % W) - x) <= 1) { seen[q] = 1; stack.push(q); }
          }
        }
        if (!big) out.push({ x1, y1, x2, y2, size });
      }
      return out;
    }

    function detectPage(img, pi) {
      const A = inkMap(img);
      const { W, H, density, back } = A;
      // nothing printed in this strip, apart from straight vertical lines (box borders)
      const clearLeft = (x1, x2, y1, y2) => {
        let cols = 0;
        for (let x = Math.round(x1); x < x2; x++) {
          const d = density(x, y1 - 2, x + 1, y2 + 2);
          if (d > 0 && d < 0.8) cols++;
        }
        return cols <= 1;
      };
      const found = [];
      const taken = [];   // areas already used (px, straightened picture)
      const hit = (x1, y1, x2, y2) => taken.some((t) => x1 < t[2] && x2 > t[0] && y1 < t[3] && y2 > t[1]);
      const add = (x1, y1, x2, y2, extra) => {
        // back onto the (possibly tilted) page: the centre moves, the size stays
        const [cx, cy] = back((x1 + x2) / 2, (y1 + y2) / 2);
        const w = x2 - x1; const h = y2 - y1;
        found.push({ x: round(((cx - w / 2) / W) * 100), y: round(((cy - h / 2) / H) * 100), w: round((w / W) * 100), h: round((h / H) * 100), ...extra });
        taken.push([x1, y1, x2, y2]);
      };
      const all = lines(A, true, W * 0.04);
      const hl = all.filter((l) => l.len >= W * 0.08 && l.len < W * 0.97);
      const vl = lines(A, false, H * 0.012).filter((l) => l.len < H * 0.97);
      const border = new Set();   // lines that belong to a box or table
      const frames = [];          // boxes and tables found (px)

      // 1. Boxes and tables: horizontal lines with the same ends, closed left and right by vertical lines.
      const groups = [];
      for (const l of [...hl].sort((a, b) => a.pos - b.pos)) {
        const gr = groups.find((x) => Math.abs(x.s - l.s) < W * 0.02 && Math.abs(x.e - l.e) < W * 0.02 && l.pos - x.lines[x.lines.length - 1].pos < H * 0.2);
        if (gr) gr.lines.push(l); else groups.push({ s: l.s, e: l.e, lines: [l] });
      }
      const closes = (s, e, top, bot) => {
        const cov = (v) => v.s <= top + H * 0.01 && v.e >= bot - H * 0.01;
        return vl.some((v) => Math.abs(v.pos - s) < W * 0.015 && cov(v)) && vl.some((v) => Math.abs(v.pos - e) < W * 0.015 && cov(v));
      };
      for (const gr of groups) {
        // split where the sides are open (several boxes under each other look like one group)
        let run = [gr.lines[0]];
        const runs = [];
        for (let k = 1; k < gr.lines.length; k++) {
          const a = gr.lines[k - 1]; const b = gr.lines[k];
          if (b.pos - a.pos > H * 0.008 && closes(Math.min(a.s, b.s), Math.max(a.e, b.e), a.pos, b.pos)) run.push(b);
          else { if (run.length > 1) runs.push(run); run = [b]; }
        }
        if (run.length > 1) runs.push(run);
        for (const ls of runs) {
          const s = Math.min(...ls.map((l) => l.s)); const e = Math.max(...ls.map((l) => l.e));
          const top = ls[0].pos; const bot = ls[ls.length - 1].pos;
          ls.forEach((l) => border.add(l));
          frames.push([s, top, e, bot]);
          const cov = (v) => v.s <= top + H * 0.01 && v.e >= bot - H * 0.01;
          const xs = [s, ...uniq(vl.filter((v) => v.pos > s + W * 0.02 && v.pos < e - W * 0.02 && cov(v)).map((v) => v.pos), W * 0.012), e];
          const ys = uniq(ls.map((l) => l.pos), H * 0.006);
          const r = ys.length - 1; const c = xs.length - 1;
          if (r < 1 || c < 1 || r > 20 || c > 10) continue;
          if (r === 1 && c === 1) {
            // A box: the answer goes into the empty part below the printed question.
            const ix1 = s + W * 0.012; const ix2 = e - W * 0.012;
            let y = bot - H * 0.006;
            while (y > top + H * 0.006 && density(ix1, y - 3, ix2, y) < 0.004) y -= 3;
            const freeTop = y + H * 0.004; const freeBot = bot - H * 0.005;
            const free = freeBot - freeTop;
            if (free >= H * 0.022) add(ix1, freeTop, ix2, freeBot, { k: free > H * 0.045 ? 'area' : 'text' });
            else if (free >= H * 0.014) add(ix1, freeTop, ix2, freeBot, { k: 'text' });
            continue;
          }
          const printed = (ri, ci) => {
            const x1 = xs[ci]; const x2 = xs[ci + 1]; const y1 = ys[ri]; const y2 = ys[ri + 1];
            const mx = Math.max(4, (x2 - x1) * 0.05); const my = Math.max(3, (y2 - y1) * 0.18);
            return density(x1 + mx, y1 + my, x2 - mx, y2 - my) > 0.01;
          };
          const hr = r > 1 && Array.from({ length: c }, (_, ci) => printed(0, ci)).filter(Boolean).length >= Math.ceil(c * 0.6) ? 1 : 0;
          const hc = c > 1 && Array.from({ length: r - hr }, (_, k) => printed(k + hr, 0)).every(Boolean) ? 1 : 0;
          let open = 0;
          for (let ri = hr; ri < r; ri++) for (let ci = hc; ci < c; ci++) if (!printed(ri, ci)) open++;
          if (!open) continue;   // all printed: just information
          const share = (arr) => arr.slice(1).map((v, i) => round(((v - arr[i]) / (arr[arr.length - 1] - arr[0])) * 100));
          add(s, top, e, bot, { k: 'table', r, c, hr, hc, cw: share(xs), rh: share(ys), s: [] });
        }
      }

      // 2. + 3. Small shapes on the page without its long lines: squares and "o" rings.
      const longLines = [
        ...hl.map((l) => [l.s, l.pos - l.t / 2 - 1.5, l.e, l.pos + l.t / 2 + 1.5]),
        ...vl.filter((l) => l.len > H * 0.035).map((l) => [l.pos - l.t / 2 - 1.5, l.s, l.pos + l.t / 2 + 1.5, l.e]),   // not the sides of small boxes
      ];
      const shapes = blobs(A, W * 0.05, longLines);
      // Squares = checkboxes: four straight, unbroken edges and empty inside (no letter looks like that).
      for (const b of shapes) {
        const w = b.x2 - b.x1 + 1; const h = b.y2 - b.y1 + 1;
        if (w < W * 0.01 || w > W * 0.05 || h < W * 0.01 || h > W * 0.05 || w / h < 0.75 || w / h > 1.33) continue;
        const t = Math.max(2, Math.round(Math.min(w, h) * 0.12));
        const edges = [
          density(b.x1, b.y1, b.x2 + 1, b.y1 + t), density(b.x1, b.y2 + 1 - t, b.x2 + 1, b.y2 + 1),
          density(b.x1, b.y1, b.x1 + t, b.y2 + 1), density(b.x2 + 1 - t, b.y1, b.x2 + 1, b.y2 + 1),
        ];
        if (edges.some((d) => d < 0.7)) continue;
        if (density(b.x1 + t + 1, b.y1 + t + 1, b.x2 - t, b.y2 - t) > 0.12) continue;
        if (hit(b.x1, b.y1, b.x2, b.y2)) continue;
        const pad = Math.max(w, h) * 0.15;
        add(b.x1 - pad, b.y1 - pad, b.x2 + 1 + pad, b.y2 + 1 + pad, { k: 'check' });
      }

      // 3. "o" bullets in front of answers (multiple choice): small ring, nothing to the left, gap, then text.
      for (const b of shapes) {
        const w = b.x2 - b.x1 + 1; const h = b.y2 - b.y1 + 1;
        if (w < W * 0.006 || w > W * 0.022 || h < W * 0.005 || h > W * 0.022 || w / h < 0.65 || w / h > 1.6) continue;   // a bit of leeway: a ring touching a box line gets clipped
        const fill = b.size / (w * h);
        if (fill < 0.15 || fill > 0.65) continue;
        if (density(b.x1 + w * 0.33, b.y1 + h * 0.33, b.x2 - w * 0.33, b.y2 - h * 0.33) > 0.05) continue;   // hollow
        if (!clearLeft(b.x1 - w * 2.5, b.x1 - 2, b.y1, b.y2)) continue;                                    // first thing on the line (box lines don't count)
        if (density(b.x2 + 2, b.y1, b.x2 + w * 0.9, b.y2) > 0.02) continue;                                // a gap after it
        if (density(b.x2 + w, b.y1 - h * 0.3, b.x2 + w * 6, b.y2 + h * 0.3) < 0.03) continue;             // text follows
        if (hit(b.x1, b.y1, b.x2, b.y2)) continue;
        const pad = Math.max(w, h) * 0.35;
        add(b.x1 - pad, b.y1 - pad, b.x2 + pad, b.y2 + pad, { k: 'check' });
      }

      // 4. Answer lines: solid "______" or dotted "………", nothing printed right above or right below.
      const free = (l) => density(l.s, l.pos - H * 0.022, l.e, l.pos - 3) < 0.02 && density(l.s, l.pos + 3, l.e, l.pos + H * 0.008) < 0.02;
      const solid = all.filter((l) => !border.has(l) && l.len < W * 0.9 && l.t <= 5);
      const dotted = lines(A, true, W * 0.04, { gap: 9, band: 0 })
        .filter((l) => l.len < W * 0.9 && l.t <= 4 && density(l.s, l.pos - 1, l.e, l.pos + 2) > 0.15 && density(l.s, l.pos - 1, l.e, l.pos + 2) < 0.7);
      const onFrame = (l) => frames.some(([x1, y1, x2, y2]) => l.s < x2 && l.e > x1 && (Math.abs(l.pos - y1) < H * 0.01 || Math.abs(l.pos - y2) < H * 0.01));
      // Keep only the longest stretch of a line with free space above it ("Datum: ……" → just the dots).
      const trim = (l) => {
        let best = null; let start = -1;
        for (let x = l.s; x <= l.e + 1; x++) {
          const open = x <= l.e && density(x, l.pos - H * 0.02, x + 1, l.pos - 3) === 0;
          if (open && start < 0) start = x;
          if (!open && start >= 0) {
            if (!best || x - start > best[1] - best[0]) best = [start, x - 1];
            start = -1;
          }
        }
        if (!best || best[1] - best[0] < W * 0.04) return null;
        return { ...l, s: best[0], e: best[1], len: best[1] - best[0] };
      };
      // dotted = ink in only part of the columns (a solid line covers nearly all of them)
      const coverage = (l) => {
        let on = 0;
        for (let x = l.s; x <= l.e; x++) if (density(x, l.pos - 1, x + 1, l.pos + 2) > 0) on++;
        return on / Math.max(1, l.e - l.s + 1);
      };
      const dots = dotted.map(trim).filter((l) => l && coverage(l) < 0.8);
      const answer = [...solid, ...dots]
        .filter((l) => free(l) && !onFrame(l) && !hit(l.s, l.pos - 3, l.e, l.pos + 3))
        .sort((a, b) => b.len - a.len)   // the same line found twice: keep the longer one
        .filter((l, i, arr) => !arr.slice(0, i).some((o) => Math.abs(o.pos - l.pos) < 6 && o.s < l.e && o.e > l.s))
        .sort((a, b) => a.pos - b.pos);
      const used = new Set();
      answer.forEach((l, i) => {
        if (used.has(l)) return;
        const stack = [l];
        for (let k = i + 1; k < answer.length; k++) {
          const n = answer[k]; const last = stack[stack.length - 1];
          const gap = n.pos - last.pos;
          const first = stack.length > 1 ? stack[1].pos - stack[0].pos : gap;
          if (Math.abs(n.s - l.s) < W * 0.03 && Math.abs(n.e - l.e) < W * 0.04 && gap > H * 0.015 && gap < H * 0.07 && Math.abs(gap - first) < first * 0.3) stack.push(n);
          else if (gap > H * 0.07) break;
        }
        stack.forEach((s) => used.add(s));
        const x1 = Math.min(...stack.map((s) => s.s)); const x2 = Math.max(...stack.map((s) => s.e));
        if (stack.length > 1) {
          const step = (stack[stack.length - 1].pos - stack[0].pos) / (stack.length - 1);
          add(x1, stack[0].pos - step * 0.9, x2, stack[stack.length - 1].pos - 1, { k: 'area' });
        } else {
          let h = 3;
          while (h < H * 0.035 && density(x1, l.pos - h - 2, x2, l.pos - h) < 0.01) h += 2;
          h = clamp(h, H * 0.016, H * 0.035);
          add(x1, l.pos - h, x2, l.pos - 1, { k: 'text' });
        }
      });

      const overlaps = (a, b) => a.p === b.p && a.x < b.x + b.w && a.x + a.w > b.x && a.y < b.y + b.h && a.y + a.h > b.y;
      return found
        .map((f) => ({ id: uid(), p: pi, s: '', pt: 1, ...f, w: Math.max(f.w, 1), h: Math.max(f.h, 0.8) }))
        .filter((f) => !fields.some((o) => overlaps(f, o)));
    }

    /** Turns a tilted photo straight and stores it in place of the page (only pages without fields). */
    async function straighten(page, img, deg) {
      const cv = document.createElement('canvas');
      cv.width = img.naturalWidth; cv.height = img.naturalHeight;
      const g = cv.getContext('2d');
      g.fillStyle = '#fff'; g.fillRect(0, 0, cv.width, cv.height);
      g.translate(cv.width / 2, cv.height / 2); g.rotate((-deg * Math.PI) / 180);
      g.drawImage(img, -cv.width / 2, -cv.height / 2);
      const blob = await new Promise((r) => cv.toBlob(r, 'image/jpeg', 0.9));
      if (!blob) return false;
      const fd = new FormData();
      fd.append('do', 'replace_page');
      fd.append('page', page.dataset.pageId);
      fd.append('file', blob, 'seite.jpg');
      const res = await fetch(editor.dataset.url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': csrf }, body: fd });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) return false;
      page.dataset.pageId = json.id;
      await new Promise((r) => { img.addEventListener('load', r, { once: true }); img.addEventListener('error', r, { once: true }); img.src = json.url; });
      return true;
    }

    async function detectAll(auto) {
      if (detectBtn) detectBtn.disabled = true;
      if (detectMsg) detectMsg.textContent = 'Erkenne Felder …';
      let added = [];
      let straightened = 0;
      for (const [pi, page] of pages.entries()) {
        const img = page.querySelector('img');
        if (!img.complete || !img.naturalWidth) await new Promise((r) => { img.addEventListener('load', r, { once: true }); img.addEventListener('error', r, { once: true }); });
        if (!img.naturalWidth) continue;
        try {
          // Tilted photo and nothing placed on this page yet: straighten it first, then every field fits exactly.
          if (!fields.some((f) => f.p === pi) && page.dataset.pageId) {
            const tilt = inkMap(img).tilt;
            if (Math.abs(tilt) >= 0.3) {
              if (detectMsg) detectMsg.textContent = `Seite ${pi + 1} wird gerade gerichtet (${String(Math.abs(tilt)).replace('.', ',')}° schief) …`;
              if (await straighten(page, img, tilt)) straightened++;
            }
          }
          added = added.concat(detectPage(img, pi));
        } catch { /* unreadable page */ }
        await new Promise((r) => setTimeout(r, 0));   // keep the page responsive between pages
      }
      added.forEach((f) => { if (f.k === 'table') fitTable(f); fields.push(f); });
      if (detectBtn) detectBtn.disabled = false;
      const tables = added.filter((f) => f.k === 'table').length;
      if (detectMsg) {
        detectMsg.textContent = added.length
          ? `✨ ${added.length} ${added.length === 1 ? 'Feld' : 'Felder'} automatisch erkannt${tables ? ` (davon ${tables} ${tables === 1 ? 'Tabelle' : 'Tabellen'})` : ''}${straightened ? ', schiefes Foto gerade gerichtet' : ''} – bitte kurz prüfen und bei Bedarf Lösungen eintragen.`
          : (auto ? 'Keine Felder automatisch erkannt – zieh sie einfach selbst auf.' : 'Keine weiteren Felder erkannt.');
      }
      if (added.length) { paintAll(); save(); }
    }
    detectBtn?.addEventListener('click', () => detectAll(false));
    if (location.hash === '#debug') window.__wsDetect = { inkMap, lines, blobs, detectPage };
    // A fresh sheet without fields: try right away.
    if (!fields.length && detectBtn) detectAll(true);

    paintAll();
  }

  /* ---------- zoom (phones): the sheet gets wider and scrolls sideways ---------- */
  const zoomBar = document.querySelector('[data-ws-zoom]');
  const scroller = document.querySelector('[data-ws-scroll]');
  if (zoomBar && scroller) {
    const setZoom = (z) => {
      scroller.style.setProperty('--zoom', z);
      zoomBar.querySelectorAll('[data-zoom]').forEach((b) => b.classList.toggle('active', b.dataset.zoom === String(z)));
      try { localStorage.setItem('connex-ws-zoom', z); } catch { /* ignore */ }
    };
    zoomBar.addEventListener('click', (e) => { const b = e.target.closest('[data-zoom]'); if (b) setZoom(b.dataset.zoom); });
    try { const z = localStorage.getItem('connex-ws-zoom'); if (z && matchMedia('(max-width: 899px)').matches) setZoom(z); } catch { /* ignore */ }
    // A field that gets focus scrolls into view sideways as well.
    scroller.addEventListener('focusin', (e) => e.target.scrollIntoView?.({ block: 'nearest', inline: 'center' }));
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
