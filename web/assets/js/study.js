/* CONNEX study tools: flash card learning, grade calculator (stays on this device), study timer. */
(() => {
  'use strict';

  const csrf = document.body.dataset.csrf || '';
  const fmt = (s) => `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
  const el = (tag, cls, text) => { const n = document.createElement(tag); if (cls) n.className = cls; if (text != null) n.textContent = text; return n; };

  /* =========================================================
     Flash cards: flip, rate, next — wrong cards come back in this session
     ========================================================= */
  const learn = document.getElementById('learn');
  if (learn) {
    let queue = [];
    try { queue = JSON.parse(learn.dataset.cards || '[]'); } catch { /* none */ }
    const total = queue.length;
    let done = 0;
    let right = 0;
    const card = learn.querySelector('[data-flashcard]');
    const front = learn.querySelector('[data-front]');
    const back = learn.querySelector('[data-back]');
    const grades = learn.querySelector('[data-learn-grades]');
    const tip = learn.querySelector('[data-learn-tip]');
    const bar = learn.querySelector('[data-learn-bar]');
    const count = learn.querySelector('[data-learn-count]');
    const doneBox = learn.querySelector('[data-learn-done]');

    const show = () => {
      bar.style.width = `${total ? (done / total) * 100 : 100}%`;
      if (!queue.length) {
        card.hidden = true; grades.hidden = true; tip.hidden = true; count.hidden = true;
        doneBox.hidden = false;
        if (total) doneBox.querySelector('[data-learn-summary]').textContent = `${total} ${total === 1 ? 'Karte' : 'Karten'} gelernt, ${right} beim ersten Mal gewusst.`;
        return;
      }
      const c = queue[0];
      card.classList.remove('flipped');
      front.textContent = c.front;
      back.textContent = c.back;
      grades.hidden = true;
      tip.hidden = false;
      count.textContent = `Noch ${queue.length} · ${done} von ${total} geschafft`;
    };
    const flip = () => {
      if (!queue.length) return;
      card.classList.toggle('flipped');
      const open = card.classList.contains('flipped');
      grades.hidden = !open;
      tip.hidden = open;
    };
    card.addEventListener('click', flip);
    document.addEventListener('keydown', (e) => {
      if (!queue.length) return;
      if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); flip(); }
      if (card.classList.contains('flipped')) {
        if (e.key === '1') grade('again');
        if (e.key === '2') grade('hard');
        if (e.key === '3') grade('good');
      }
    });
    async function grade(g) {
      const c = queue.shift();
      if (!c) return;
      if (g === 'again') {
        // comes back a few cards later
        queue.splice(Math.min(queue.length, 3), 0, { ...c, retried: true });
      } else {
        done++;
        if (g === 'good' && !c.retried) right++;
      }
      show();
      const body = new URLSearchParams({ do: 'review', card: c.id, grade: g });
      fetch(learn.dataset.url, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': csrf }, body }).catch(() => {});
    }
    grades.addEventListener('click', (e) => { const b = e.target.closest('[data-grade]'); if (b) grade(b.dataset.grade); });
    show();
  }

  /* =========================================================
     Grade calculator — saved in this browser only (localStorage)
     ========================================================= */
  const gradesApp = document.getElementById('grades');
  if (gradesApp) {
    const KEY = 'connex-grades';
    const WEIGHTS = { sa: ['Schularbeit', 2], test: ['Test', 1], ma: ['Mitarbeit', 1], hue: ['Hausübung', 0.5] };
    let data;
    try { data = JSON.parse(localStorage.getItem(KEY) || '') || { subjects: [] }; } catch { data = { subjects: [] }; }
    const save = () => { try { localStorage.setItem(KEY, JSON.stringify(data)); } catch { /* full or blocked */ } };
    const avg = (grades) => {
      let sum = 0; let w = 0;
      grades.forEach((g) => { const weight = WEIGHTS[g.t]?.[1] ?? 1; sum += g.v * weight; w += weight; });
      return w ? sum / w : null;
    };
    const tone = (a) => (a == null ? '' : a < 2.5 ? 'good' : a < 3.5 ? 'mid' : a < 4.5 ? 'warn' : 'bad');
    const list = gradesApp.querySelector('[data-subjects]');
    const overall = gradesApp.querySelector('[data-overall]');

    function render() {
      list.replaceChildren();
      const avgs = [];
      data.subjects.forEach((s, si) => {
        const a = avg(s.grades);
        if (a != null) avgs.push(a);
        const box = el('details', 'panel grade-subject');
        if (s.open) box.open = true;
        box.addEventListener('toggle', () => { s.open = box.open; save(); });
        const sum = el('summary');
        const name = el('strong', 'grow', s.name);
        const badge = el('span', `grade-avg ${tone(a)}`, a == null ? '–' : a.toFixed(2).replace('.', ','));
        sum.append(name, el('span', 'muted small', `${s.grades.length} ${s.grades.length === 1 ? 'Note' : 'Noten'}`), badge);
        box.appendChild(sum);

        const chips = el('div', 'grade-chips');
        s.grades.forEach((g, gi) => {
          const c = el('button', `grade-chip g${g.v}`);
          c.type = 'button';
          c.title = `${WEIGHTS[g.t]?.[0] || ''}${g.l ? ` – ${g.l}` : ''} (tippen zum Löschen)`;
          c.append(el('b', '', String(g.v)), el('span', '', WEIGHTS[g.t]?.[0] || ''));
          c.addEventListener('click', () => { if (confirm(`Note ${g.v} (${WEIGHTS[g.t]?.[0]}) löschen?`)) { s.grades.splice(gi, 1); save(); render(); } });
          chips.appendChild(c);
        });
        if (!s.grades.length) chips.appendChild(el('span', 'muted small', 'Noch keine Noten.'));
        box.appendChild(chips);

        const add = el('form', 'grade-add');
        add.innerHTML = '<select name="v" aria-label="Note"><option>1</option><option>2</option><option selected>3</option><option>4</option><option>5</option></select>'
          + `<select name="t" aria-label="Art">${Object.entries(WEIGHTS).map(([k, [l, w]]) => `<option value="${k}">${l}${w !== 1 ? ` (×${String(w).replace('.', ',')})` : ''}</option>`).join('')}</select>`
          + '<input type="text" name="l" maxlength="40" placeholder="Notiz (optional)" aria-label="Notiz"><button class="btn btn-sm">+ Note</button>';
        add.addEventListener('submit', (e) => {
          e.preventDefault();
          const f = new FormData(add);
          s.grades.push({ v: Number(f.get('v')), t: String(f.get('t')), l: String(f.get('l') || '').slice(0, 40), d: Date.now() });
          s.open = true;
          save(); render();
        });
        box.appendChild(add);

        const del = el('button', 'btn btn-sm btn-ghost grade-del', 'Fach löschen');
        del.type = 'button';
        del.addEventListener('click', () => { if (confirm(`Fach „${s.name}“ mit allen Noten löschen?`)) { data.subjects.splice(si, 1); save(); render(); } });
        box.appendChild(del);
        list.appendChild(box);
      });
      const all = avgs.length ? avgs.reduce((x, y) => x + y, 0) / avgs.length : null;
      overall.querySelector('strong').textContent = all == null ? '–' : all.toFixed(2).replace('.', ',');
      overall.className = `panel grade-overall ${tone(all)}`;
      gradesApp.querySelector('[data-empty]').hidden = data.subjects.length > 0;
    }

    gradesApp.querySelector('[data-add-subject]').addEventListener('submit', (e) => {
      e.preventDefault();
      const input = e.target.querySelector('input');
      const name = input.value.trim().slice(0, 50);
      if (!name) return;
      data.subjects.push({ name, grades: [], open: true });
      input.value = '';
      save(); render();
    });
    render();
  }

  /* =========================================================
     Study timer (Pomodoro) — keeps running while you look at other pages
     ========================================================= */
  const timerApp = document.getElementById('timer');
  if (timerApp) {
    const KEY = 'connex-timer';
    const PHASES = { focus: 'Fokus', short: 'Kurze Pause', long: 'Lange Pause' };
    let st;
    try { st = JSON.parse(localStorage.getItem(KEY) || ''); } catch { st = null; }
    st = Object.assign({ phase: 'focus', running: false, endsAt: 0, left: 25 * 60, len: { focus: 25, short: 5, long: 15 }, rounds: 0, day: '' }, st || {});
    const today = new Date().toDateString();
    if (st.day !== today) { st.day = today; st.rounds = 0; }
    const save = () => { try { localStorage.setItem(KEY, JSON.stringify(st)); } catch { /* ignore */ } };
    const $ = (s) => timerApp.querySelector(s);
    const ring = $('[data-ring]');
    const CIRC = 2 * Math.PI * 54;
    ring.style.strokeDasharray = String(CIRC);

    const left = () => (st.running ? Math.max(0, (st.endsAt - Date.now()) / 1000) : st.left);
    const full = () => st.len[st.phase] * 60;

    function beep() {
      try {
        const ac = new (window.AudioContext || window.webkitAudioContext)();
        [0, 0.25, 0.5].forEach((t) => {
          const o = ac.createOscillator(); const g = ac.createGain();
          o.frequency.value = 880; o.connect(g); g.connect(ac.destination);
          g.gain.setValueAtTime(0.25, ac.currentTime + t); g.gain.exponentialRampToValueAtTime(0.001, ac.currentTime + t + 0.2);
          o.start(ac.currentTime + t); o.stop(ac.currentTime + t + 0.22);
        });
      } catch { /* no audio */ }
      navigator.vibrate?.([200, 100, 200]);
    }
    async function notify(text) {
      if (document.visibilityState === 'visible' || !('Notification' in window) || Notification.permission !== 'granted') return;
      try { (await navigator.serviceWorker?.ready)?.showNotification('Lern-Timer', { body: text, tag: 'connex-timer', icon: '/assets/icons/icon-192.png' }); } catch { /* ignore */ }
    }
    function setPhase(p) {
      st.phase = p; st.running = false; st.left = full(); save(); paint();
    }
    function finish() {
      st.running = false;
      if (st.phase === 'focus') {
        st.rounds++;
        const next = st.rounds % 4 === 0 ? 'long' : 'short';
        notify(`Fokuszeit vorbei – Zeit für eine ${next === 'long' ? 'lange ' : ''}Pause! ☕`);
        st.phase = next;
      } else {
        notify('Pause vorbei – weiter geht\'s! 💪');
        st.phase = 'focus';
      }
      st.left = full();
      beep();
      save();
    }
    function paint() {
      const l = left();
      $('[data-time]').textContent = fmt(Math.ceil(l));
      $('[data-phase]').textContent = PHASES[st.phase];
      ring.style.strokeDashoffset = String(CIRC * (1 - l / full()));
      timerApp.dataset.phase = st.phase;
      timerApp.classList.toggle('running', st.running);
      $('[data-start]').textContent = st.running ? 'Pause' : (l < full() ? 'Weiter' : 'Start');
      $('[data-rounds]').textContent = `${st.rounds} ${st.rounds === 1 ? 'Runde' : 'Runden'} heute`;
      timerApp.querySelectorAll('[data-set-phase]').forEach((b) => b.classList.toggle('active', b.dataset.setPhase === st.phase));
      document.title = st.running ? `${fmt(Math.ceil(l))} · ${PHASES[st.phase]}` : 'Lern-Timer · CONNEX';
    }
    $('[data-start]').addEventListener('click', () => {
      if (st.running) { st.left = left(); st.running = false; } else {
        st.endsAt = Date.now() + left() * 1000; st.running = true;
        if ('Notification' in window && Notification.permission === 'default') Notification.requestPermission().catch(() => {});
      }
      save(); paint();
    });
    $('[data-reset]').addEventListener('click', () => { st.running = false; st.left = full(); save(); paint(); });
    $('[data-skip]').addEventListener('click', () => { finish(); paint(); });
    timerApp.querySelectorAll('[data-set-phase]').forEach((b) => b.addEventListener('click', () => setPhase(b.dataset.setPhase)));
    timerApp.querySelectorAll('[data-len]').forEach((inp) => {
      inp.value = st.len[inp.dataset.len];
      inp.addEventListener('change', () => {
        const v = Math.max(1, Math.min(120, Number(inp.value) || 1));
        inp.value = v;
        st.len[inp.dataset.len] = v;
        if (!st.running && inp.dataset.len === st.phase) st.left = full();
        save(); paint();
      });
    });
    setInterval(() => { if (st.running && left() <= 0) finish(); paint(); }, 250);
    paint();
  }
})();
