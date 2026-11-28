/* CONNEX video calls (Lernhilfe) — WebRTC mesh: every participant connects directly to every other.
 * Signaling (who is here, offers/answers/ICE candidates) goes over the CONNEX WebSocket
 * (bin/connex-ws.php, exposed by app.js as window.connexWS). Audio/video never touch our server,
 * except through the TURN relay when a network blocks direct connections. */
(() => {
  'use strict';

  const root = document.getElementById('call');
  if (!root || !root.dataset.sig) return;

  const room = Number(root.dataset.room);
  const myName = root.dataset.name;
  const sig = root.dataset.sig;
  const back = root.dataset.return || '/';   // not data-back: app.js treats that as a back button
  let iceServers = [];
  try { iceServers = JSON.parse(root.dataset.ice || '[]'); } catch { /* none */ }
  const myId = (crypto.randomUUID ? crypto.randomUUID() : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`).replace(/[^A-Za-z0-9-]/g, '');

  const $ = (sel) => root.querySelector(sel);
  const lobby = $('[data-call-lobby]');
  const stage = $('[data-call-stage]');
  const grid = $('[data-call-grid]');
  const statusEl = $('[data-call-status]');
  const countEl = $('[data-call-count]');
  const hint = $('[data-call-hint]');
  const joinBtn = $('[data-call-join]');
  const micBtn = $('[data-call-mic]');
  const camBtn = $('[data-call-cam]');
  const screenBtn = $('[data-call-screen]');
  const leaveBtn = $('[data-call-leave]');

  /** @type {Map<string, {pc: RTCPeerConnection, tile: HTMLElement, video: HTMLVideoElement, name: string, polite: boolean, makingOffer: boolean, ignoreOffer: boolean}>} */
  const peers = new Map();
  let local = new MediaStream();
  let camTrack = null;
  let screenTrack = null;
  let joined = false;
  let leaving = false;
  let micOn = true;
  let camOn = true;

  const send = (obj) => window.connexWS?.send(obj);
  let camError = '';      // why there is no camera (shown in the call)
  // Without a message of its own, the status line keeps saying why the camera is off.
  const status = (text) => {
    if (!statusEl) return;
    const shown = text || camError || '';
    statusEl.textContent = shown;
    statusEl.classList.toggle('keep', !!shown && shown === camError);
  };
  const updateCount = () => {
    const n = peers.size + (joined ? 1 : 0);
    if (countEl) countEl.textContent = n === 0 ? 'noch niemand im Call' : n === 1 ? '1 Person im Call' : `${n} Personen im Call`;
    grid.dataset.count = String(peers.size + 1);
    if (joined && peers.size === 0) status('Du bist im Call. Sobald jemand beitritt, siehst du ihn hier.');
    else if (joined) status('');
  };

  function makeTile(name, self) {
    const tile = document.createElement('div');
    tile.className = `call-tile${self ? ' self' : ''}`;
    const video = document.createElement('video');
    video.autoplay = true;
    video.playsInline = true;
    if (self) video.muted = true;
    const label = document.createElement('span');
    label.className = 'call-name';
    label.textContent = self ? `${name} (du)` : name;
    const muted = document.createElement('span');
    muted.className = 'call-muted';
    muted.textContent = '🔇';
    muted.hidden = true;
    const avatar = document.createElement('span');
    avatar.className = 'call-avatar';
    avatar.textContent = (name || '?').trim().split(/\s+/).slice(0, 2).map((p) => p[0]).join('').toUpperCase();
    tile.append(avatar, video, label, muted);
    return { tile, video, muted };
  }

  /* ---------- camera + microphone ---------- */
  const AUDIO = { echoCancellation: true, noiseSuppression: true, autoGainControl: true };
  const VIDEO = { width: { ideal: 640 }, height: { ideal: 360 }, frameRate: { ideal: 24, max: 30 }, facingMode: 'user' };
  const denied = (err) => err && (err.name === 'NotAllowedError' || err.name === 'SecurityError');
  let preview = null;     // small camera preview in the lobby

  function cameraMessage(err) {
    if (denied(err)) return 'Kamera nicht erlaubt. Erlauben: Schloss-Symbol neben der Adresse → Berechtigungen → Kamera.';
    if (err?.name === 'NotReadableError' || err?.name === 'AbortError') return 'Die Kamera wird gerade von einer anderen App benutzt. Schließ sie und tippe auf das Kamera-Symbol.';
    if (err?.name === 'NotFoundError' || err?.name === 'OverconstrainedError') return 'Keine Kamera gefunden.';
    return 'Die Kamera konnte nicht gestartet werden. Tippe auf das Kamera-Symbol, um es nochmal zu versuchen.';
  }

  function stopPreview() {
    preview?.getTracks().forEach((t) => t.stop());
    preview = null;
    const v = $('[data-preview]');
    if (v) v.srcObject = null;
  }

  // Phones are picky: try the nice settings first, then simpler ones.
  async function openCamera(skipFirst = false) {
    let last;
    for (const video of (skipFirst ? [] : [VIDEO]).concat([{ facingMode: 'user' }, true])) {
      try {
        const track = (await navigator.mediaDevices.getUserMedia({ video })).getVideoTracks()[0];
        if (track) return track;
      } catch (err) {
        last = err;
        if (denied(err)) break;
      }
    }
    throw last || new Error('no camera');
  }

  async function getMedia() {
    if (!navigator.mediaDevices?.getUserMedia) {
      hint.textContent = 'Dieser Browser kann keine Videocalls. Nimm einen aktuellen Chrome, Edge, Firefox oder Safari.';
      return;
    }
    // The lobby preview still holds the camera — on Android it can't be opened a second time.
    stopPreview();
    try {
      local = await navigator.mediaDevices.getUserMedia({ audio: AUDIO, video: VIDEO });
    } catch (err) {
      let micDenied = false;
      try {
        local = await navigator.mediaDevices.getUserMedia({ audio: AUDIO });
      } catch (micErr) {
        local = new MediaStream();
        micOn = false;
        micDenied = denied(micErr);
      }
      // Microphone works but the pair was refused → the camera itself is blocked; no need to ask again.
      if (denied(err) && !micDenied && local.getAudioTracks().length) {
        camError = cameraMessage(err);
      } else {
        try {
          local.addTrack(await openCamera(true));
        } catch (camErr) {
          camError = cameraMessage(camErr);
        }
      }
      if (!local.getTracks().length) hint.textContent = 'Kamera und Mikrofon sind nicht erlaubt – du kannst zuhören und zuschauen. (Erlauben: Schloss-Symbol neben der Adresse.)';
    }
    camTrack = local.getVideoTracks()[0] || null;
    if (!camTrack) camOn = false;
  }

  /* ---------- one connection per other participant ---------- */
  // initiator: who sends the first offer. Those already in the call offer to a newcomer; the
  // newcomer only answers — two crossing offers can leave a connection stuck at "Verbinde …".
  function addPeer(id, name, initiator = true) {
    if (peers.has(id)) return peers.get(id);
    const pc = new RTCPeerConnection({ iceServers });
    const { tile, video, muted } = makeTile(name, false);
    // pending: ICE candidates that arrived before the matching offer/answer (applied afterwards)
    const p = { pc, tile, video, muted, name, polite: myId > id, makingOffer: false, ignoreOffer: false, pending: [], watchdog: null, initiator };
    peers.set(id, p);
    grid.appendChild(tile);

    // Always offer audio + video, so the other side can receive even if we have no camera.
    const audio = local.getAudioTracks()[0];
    const vid = screenTrack || camTrack;
    if (audio) pc.addTrack(audio, local); else pc.addTransceiver('audio', { direction: 'recvonly' });
    if (vid) pc.addTrack(vid, local); else pc.addTransceiver('video', { direction: 'recvonly' });

    pc.ontrack = ({ track }) => {
      // One stream per person; a camera switched on later is simply added to it.
      let ms = video.srcObject;
      if (!(ms instanceof MediaStream)) { ms = new MediaStream(); video.srcObject = ms; }
      ms.getTracks().filter((t) => t.kind === track.kind && t !== track).forEach((t) => ms.removeTrack(t));
      if (!ms.getTracks().includes(track)) ms.addTrack(track);
      video.play?.().catch(() => {});
      tile.classList.toggle('has-video', !!video.srcObject.getVideoTracks().length);
      track.onunmute = () => tile.classList.toggle('has-video', !!video.srcObject?.getVideoTracks().some((t) => !t.muted));
      track.onmute = () => tile.classList.toggle('has-video', !!video.srcObject?.getVideoTracks().some((t) => !t.muted));
    };
    pc.onicecandidate = ({ candidate }) => send({ t: 'call_signal', to: id, data: { candidate } });
    pc.onnegotiationneeded = async () => {
      if (!p.initiator && !pc.remoteDescription) return;   // wait for the other side's offer
      try {
        p.makingOffer = true;
        await pc.setLocalDescription();
        send({ t: 'call_signal', to: id, data: { description: pc.localDescription } });
      } catch { /* retried by the next negotiation */ } finally {
        p.makingOffer = false;
      }
    };
    // Not connected after 8 s, or failed: search for a path again (ICE restart).
    const watch = () => {
      clearTimeout(p.watchdog);
      p.watchdog = setTimeout(() => {
        if (peers.get(id) === p && pc.connectionState !== 'connected' && pc.signalingState !== 'closed') { pc.restartIce?.(); watch(); }
      }, 8000);
    };
    pc.onconnectionstatechange = () => {
      tile.classList.toggle('connecting', pc.connectionState === 'connecting' || pc.connectionState === 'new');
      if (pc.connectionState === 'connected') clearTimeout(p.watchdog);
      else if (pc.connectionState === 'failed') { pc.restartIce?.(); watch(); }
      else if (pc.connectionState === 'disconnected') watch();
    };
    watch();
    tile.classList.add('connecting');
    updateCount();
    return p;
  }

  function removePeer(id) {
    const p = peers.get(id);
    if (!p) return;
    clearTimeout(p.watchdog);
    p.pc.close();
    p.tile.remove();
    peers.delete(id);
    updateCount();
  }

  // "Perfect negotiation" (W3C pattern): whoever is polite gives way when both offer at once.
  async function onSignal(from, data) {
    const p = peers.get(from) || addPeer(from, '…', false);
    const { pc } = p;
    try {
      if (data?.description) {
        const d = data.description;
        const collision = d.type === 'offer' && (p.makingOffer || pc.signalingState !== 'stable');
        p.ignoreOffer = !p.polite && collision;
        if (p.ignoreOffer) return;
        await pc.setRemoteDescription(d);
        // Candidates that came too early belong to this description — add them now.
        for (const c of p.pending.splice(0)) await pc.addIceCandidate(c).catch(() => {});
        if (d.type === 'offer') {
          await pc.setLocalDescription();
          send({ t: 'call_signal', to: from, data: { description: pc.localDescription } });
        }
      } else if (data && 'candidate' in data) {
        if (!pc.remoteDescription) { p.pending.push(data.candidate || null); return; }
        try { await pc.addIceCandidate(data.candidate || null); } catch (err) { if (!p.ignoreOffer) throw err; }
      }
    } catch { /* a broken negotiation recovers through restartIce / the next offer */ }
  }

  /* ---------- messages from the WebSocket service ---------- */
  document.addEventListener('connex:ws-msg', (e) => {
    const m = e.detail;
    if (!joined && m.t !== 'call_error') return;
    switch (m.t) {
      case 'call_peers':
        m.peers.forEach((q) => {
          const p = peers.get(q.id);
          if (p) { p.name = q.name; p.tile.querySelector('.call-name').textContent = q.name; } else addPeer(q.id, q.name, false);
        });
        updateCount();
        sendMeta();
        break;
      case 'call_peer_join': {
        const p = peers.get(m.id);
        // Reconnected participant whose media is still flowing: keep the connection.
        if (p && ['connected', 'connecting'].includes(p.pc.connectionState)) break;
        if (p) removePeer(m.id);
        addPeer(m.id, m.name, true);
        sendMeta();
        break;
      }
      case 'call_peer_leave':
        removePeer(m.id);
        break;
      case 'call_signal':
        onSignal(m.from, m.data);
        break;
      case 'call_meta': {
        const p = peers.get(m.from);
        if (p && m.data) {
          p.muted.hidden = m.data.mic !== false;
          p.tile.classList.toggle('cam-off', m.data.cam === false);
        }
        if (m.data?.timer) timerFromPeer(m.data.timer);
        break;
      }
      case 'call_error':
        status(m.error);
        hint.textContent = m.error;
        joinBtn.disabled = false;
        if (joined) { joined = false; stopAll(); lobby.hidden = false; stage.hidden = true; document.body.classList.remove('in-call'); }
        break;
      default:
    }
  });

  // After a lost connection (e.g. phone switched networks) join again — media keeps flowing meanwhile.
  document.addEventListener('connex:ws-open', () => { if (joined && !leaving) sendJoin(); });

  function sendJoin() {
    if (!send({ t: 'call_join', room, peer: myId, name: myName, sig })) {
      status('Verbinde …');
      return false;
    }
    return true;
  }

  function sendMeta() {
    send({ t: 'call_meta', data: { mic: micOn, cam: camOn && !!(camTrack || screenTrack), timer: timerOut() } });
  }

  /* ---------- shared study timer: whoever changes it, everybody sees the same ---------- */
  const timerBtn = $('[data-call-timer-btn]');
  const timerBox = $('[data-call-timer]');
  const TIMER_LEN = { focus: 25 * 60000, break: 5 * 60000 };
  // v: when it was last changed (the newest change wins); rem: ms left when not running
  let timer = { phase: 'focus', running: false, endsAt: 0, rem: TIMER_LEN.focus, v: 0 };
  let timerOpen = false;
  const timerLeft = () => (timer.running ? Math.max(0, timer.endsAt - Date.now()) : timer.rem);
  // Sent as "time left" (not a clock time), so devices with a wrong clock still agree.
  function timerOut() { return timer.v ? { phase: timer.phase, running: timer.running, rem: Math.round(timerLeft()), v: timer.v } : null; }
  function timerChange(next) {
    timer = { ...timer, ...next, v: Date.now() };
    if (timer.running) timer.endsAt = Date.now() + timer.rem;
    timerOpen = true;
    sendMeta();
    paintTimer();
  }
  function paintTimer() {
    if (!timerBox) return;
    const l = timerLeft();
    timerBox.hidden = !timerOpen;
    timerBox.classList.toggle('running', timer.running);
    timerBox.dataset.phase = timer.phase;
    timerBox.querySelector('[data-ct-phase]').textContent = timer.phase === 'focus' ? '🍅 Fokus' : '☕ Pause';
    const secs = Math.ceil(l / 1000);
    timerBox.querySelector('[data-ct-time]').textContent = `${Math.floor(secs / 60)}:${String(secs % 60).padStart(2, '0')}`;
    timerBox.querySelector('[data-ct-start]').textContent = timer.running ? 'Pause' : (l < TIMER_LEN[timer.phase] ? 'Weiter' : 'Start');
    timerBtn?.setAttribute('aria-pressed', String(timerOpen));
  }
  function timerDing() {
    try {
      const ac = new AudioContext();
      [0, 0.3].forEach((t) => {
        const o = ac.createOscillator(); const g = ac.createGain();
        o.frequency.value = 784; o.connect(g); g.connect(ac.destination);
        g.gain.setValueAtTime(0.2, ac.currentTime + t); g.gain.exponentialRampToValueAtTime(0.001, ac.currentTime + t + 0.25);
        o.start(ac.currentTime + t); o.stop(ac.currentTime + t + 0.3);
      });
    } catch { /* no audio */ }
    navigator.vibrate?.([200, 100, 200]);
  }
  timerBtn?.addEventListener('click', () => { timerOpen = !timerOpen; paintTimer(); });
  timerBox?.querySelector('[data-ct-close]').addEventListener('click', () => { timerOpen = false; paintTimer(); });
  timerBox?.querySelector('[data-ct-start]').addEventListener('click', () => {
    timerChange(timer.running ? { running: false, rem: timerLeft() } : { running: true, rem: timerLeft() || TIMER_LEN[timer.phase] });
  });
  timerBox?.querySelector('[data-ct-break]').addEventListener('click', () => timerChange({ phase: 'break', running: true, rem: TIMER_LEN.break }));
  setInterval(() => {
    if (timer.running && timerLeft() <= 0) {
      // Everybody's timer ends at about the same moment — each switches locally, no message needed.
      const next = timer.phase === 'focus' ? 'break' : 'focus';
      timer = { ...timer, phase: next, running: false, rem: TIMER_LEN[next] };
      status(next === 'break' ? 'Fokuszeit vorbei – Zeit für eine Pause! ☕' : 'Pause vorbei – weiter geht\'s! 💪');
      setTimeout(() => status(''), 6000);
      timerDing();
    }
    if (timerOpen) paintTimer();
  }, 500);
  function timerFromPeer(t) {
    if (!t || typeof t.v !== 'number' || t.v <= timer.v) return;
    timer = { phase: t.phase === 'break' ? 'break' : 'focus', running: !!t.running, rem: Math.max(0, Math.min(3600000, Number(t.rem) || 0)), endsAt: Date.now() + (Number(t.rem) || 0), v: t.v };
    timerOpen = true;
    paintTimer();
  }

  /* ---------- controls ---------- */
  function setBtn(btn, on) {
    btn.setAttribute('aria-pressed', String(on));
    btn.classList.toggle('off', !on);
  }

  micBtn.addEventListener('click', () => {
    micOn = !micOn;
    local.getAudioTracks().forEach((t) => { t.enabled = micOn; });
    setBtn(micBtn, micOn);
    sendMeta();
  });

  let camStarting = false;
  camBtn.addEventListener('click', async () => {
    if (!camTrack) {
      if (camStarting) return;
      camStarting = true;
      status('Kamera wird gestartet …');
      try {
        camTrack = await openCamera();
        local.addTrack(camTrack);
        camOn = true;
        camError = '';
        selfTile.video.srcObject = null;
        selfTile.video.srcObject = local;
        selfTile.tile.classList.add('has-video');
        selfTile.tile.classList.remove('cam-off');
        setBtn(camBtn, true);
        if (!screenTrack) await replaceVideo(camTrack);
        status('');
        sendMeta();
      } catch (err) {
        status(cameraMessage(err));
      } finally {
        camStarting = false;
      }
      return;
    }
    camOn = !camOn;
    camTrack.enabled = camOn;
    setBtn(camBtn, camOn);
    selfTile.tile.classList.toggle('cam-off', !camOn);
    sendMeta();
  });

  async function replaceVideo(track) {
    for (const { pc } of peers.values()) {
      const tr = pc.getTransceivers().find((t) => t.sender.track?.kind === 'video') || pc.getTransceivers().find((t) => t.receiver.track.kind === 'video');
      if (!tr) continue;
      await tr.sender.replaceTrack(track).catch(() => {});
      if (track) {
        tr.sender.setStreams?.(local);
        if (tr.direction === 'recvonly' || tr.direction === 'inactive') tr.direction = 'sendrecv';   // → renegotiates
      }
    }
  }

  if (!navigator.mediaDevices?.getDisplayMedia) screenBtn.hidden = true;
  screenBtn.addEventListener('click', async () => {
    if (screenTrack) { stopScreen(); return; }
    try {
      const s = await navigator.mediaDevices.getDisplayMedia({ video: { frameRate: 15 }, audio: false });
      screenTrack = s.getVideoTracks()[0];
      screenTrack.onended = stopScreen;
      await replaceVideo(screenTrack);
      selfTile.video.srcObject = new MediaStream([screenTrack]);
      setBtn(screenBtn, true);
      sendMeta();
    } catch { /* cancelled */ }
  });
  function stopScreen() {
    if (!screenTrack) return;
    screenTrack.stop();
    screenTrack = null;
    replaceVideo(camTrack);
    selfTile.video.srcObject = local;
    setBtn(screenBtn, false);
    sendMeta();
  }

  function stopAll() {
    peers.forEach((_, id) => removePeer(id));
    local.getTracks().forEach((t) => t.stop());
    screenTrack?.stop();
  }

  function leave() {
    if (leaving) return;
    leaving = true;
    if (joined) send({ t: 'call_leave' });
    joined = false;
    document.body.classList.remove('in-call');
    stopAll();
  }

  leaveBtn.addEventListener('click', () => { leave(); location.href = back; });
  addEventListener('pagehide', leave);

  /* ---------- lobby → call ---------- */
  const selfTile = makeTile(myName, true);

  joinBtn.addEventListener('click', async () => {
    joinBtn.disabled = true;
    hint.textContent = 'Kamera und Mikrofon werden vorbereitet …';
    await getMedia();
    if (!window.connexWS?.enabled()) {
      hint.textContent = 'Keine Verbindung zum Live-Dienst. Lade die Seite neu.';
      joinBtn.disabled = false;
      return;
    }
    selfTile.video.srcObject = local;
    selfTile.tile.classList.toggle('has-video', !!camTrack);
    selfTile.tile.classList.toggle('cam-off', !camOn);
    grid.appendChild(selfTile.tile);
    setBtn(micBtn, micOn);
    setBtn(camBtn, camOn && !!camTrack);
    lobby.hidden = true;
    stage.hidden = false;
    joined = true;
    leaving = false;
    document.body.classList.add('in-call');   // phone: full-screen call view (see home.css)
    updateCount();
    if (camError) status(camError);
    sendJoin();   // if the WebSocket is still connecting, 'connex:ws-open' joins
  });

  // Small preview in the lobby only if the camera was already allowed (no prompt before the click).
  navigator.permissions?.query({ name: 'camera' }).then((p) => {
    if (p.state !== 'granted') return;
    navigator.mediaDevices.getUserMedia({ video: true }).then((s) => {
      if (joined || joinBtn.disabled) { s.getTracks().forEach((t) => t.stop()); return; }
      preview = s;
      const v = $('[data-preview]');
      if (v) v.srcObject = s;
    }).catch(() => {});
  }).catch(() => {});
})();
