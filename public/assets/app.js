'use strict';
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const CSRF = $('meta[name=csrf]').content;

async function api(url, data) {
  const body = data && (data instanceof FormData ? data : new URLSearchParams(data));
  const r = await fetch(url, body ? { method: 'POST', body, headers: { 'X-CSRF': CSRF } } : {});
  if (r.status === 401) { location.href = '/connexion'; throw new Error('Connecte-toi.'); }
  const j = await r.json().catch(() => ({ error: r.status === 413 ? 'Fichier trop lourd.' : 'Le serveur ne répond pas.' }));
  if (!r.ok) throw new Error(j.error || 'Le serveur ne répond pas.');
  return j;
}
function el(tag, props = {}, ...kids) {
  const n = Object.assign(document.createElement(tag), props);
  n.append(...kids);
  return n;
}
/** Répète une tâche ; attend la fin de la précédente et ralentit quand l'onglet est caché. */
function repeat(fn, ms) {
  const loop = async () => {
    try { await fn(); } catch (e) { console.warn(e.message); }
    setTimeout(loop, document.hidden ? Math.max(ms, 30000) : ms);
  };
  loop();
}

/* Application installable (voir public/sw.js et public/manifest.json) */
if ('serviceWorker' in navigator && isSecureContext) navigator.serviceWorker.register('/sw.js').catch((e) => console.warn(e.message));
{
  const btn = $('[data-install]');
  const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let deferred = null;
  if (btn && !installed) {
    // Android, Chrome, Edge : le navigateur propose lui-même l'installation, on la garde pour le bouton.
    addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); deferred = e; btn.hidden = false; });
    addEventListener('appinstalled', () => { btn.hidden = true; deferred = null; });
    // iPhone et iPad : pas de proposition automatique, il faut passer par le bouton Partager.
    if (ios) btn.hidden = false;
    btn.addEventListener('click', async () => {
      if (deferred) { deferred.prompt(); await deferred.userChoice; deferred = null; btn.hidden = true; return; }
      alert("Touche le bouton Partager (le carré avec une flèche), puis « Sur l'écran d'accueil ».");
    });
  }
}

/* Menu, confirmations, taille des fichiers */
const burger = $('.burger');
if (burger) burger.addEventListener('click', () => burger.setAttribute('aria-expanded', $('#menu').classList.toggle('open')));
document.addEventListener('submit', (e) => {
  const msg = e.target.dataset.confirm;
  if (msg && !confirm(msg)) return e.preventDefault();
  // Action grave : il faut retaper un mot (le pseudo) pour valider.
  const word = e.target.dataset.retype;
  if (word === undefined) return;
  const typed = prompt(e.target.dataset.ask);
  if (typed === null || typed.trim() !== word) {
    e.preventDefault();
    if (typed !== null) alert('Ça ne correspond pas : rien n\'a été fait.');
  } else e.target.elements.retyped.value = typed.trim();
});
$$('input[data-max]').forEach((i) => i.addEventListener('change', () => {
  i.setCustomValidity(i.files[0] && i.files[0].size > +i.dataset.max ? 'Ce fichier est trop lourd.' : '');
  i.reportValidity();
}));

/* Recadrage de la photo de profil et de la bannière */
/**
 * Ouvre l'outil ; renvoie { blob, view }, ou null si la personne annule. view = centre et zoom, dans les pixels de l'image.
 * cut(x, y, w, h) remplace le découpage habituel : il sert aux GIF, pour garder l'animation.
 */
function cropImage(src, ratio, width, view, cut) {
  return new Promise((resolve, reject) => {
    const img = el('img', { alt: '', draggable: false });
    img.onerror = () => reject(new Error('Cette image ne peut pas être lue par ton navigateur.'));
    img.onload = () => {
      const W = img.naturalWidth, H = img.naturalHeight, MAX = 5, v = view ? { ...view } : { x: W / 2, y: H / 2, zoom: 1 };
      const frame = el('div', { className: 'frame' + (ratio === 1 ? ' round' : ''), tabIndex: 0 }, img);
      frame.style.aspectRatio = ratio;
      frame.setAttribute('role', 'group');
      frame.setAttribute('aria-label', 'Image à placer : flèches pour déplacer, + et - pour zoomer');
      const zoom = el('input', { type: 'range', min: 1, max: MAX, step: 0.01 });
      const ok = el('button', { type: 'button', className: 'btn primary', textContent: 'Valider' }), no = el('button', { type: 'button', className: 'btn', textContent: 'Annuler' });
      const box = el('dialog', { className: 'crop' }, el('h2', { textContent: 'Recadrer' }), el('p', { className: 'muted', textContent: 'Fais glisser l\'image pour la placer.' }), frame, el('label', { textContent: 'Zoom' }, zoom), el('div', { className: 'actions' }, ok, no));
      box.setAttribute('aria-label', 'Recadrer l\'image');
      const clamp = (n, a, b) => Math.min(Math.max(n, a), b);
      const size = () => { const w = Math.min(W, H * ratio) / v.zoom; return [w, w / ratio]; };
      const draw = () => {
        v.zoom = clamp(v.zoom, 1, MAX);
        const [w, h] = size();
        v.x = clamp(v.x, w / 2, W - w / 2);
        v.y = clamp(v.y, h / 2, H - h / 2);
        Object.assign(img.style, { width: `${W / w * 100}%`, height: `${H / h * 100}%`, left: `${(0.5 - v.x / w) * 100}%`, top: `${(0.5 - v.y / h) * 100}%` });
        zoom.value = v.zoom;
      };
      const move = (dx, dy) => { const k = size()[0] / frame.clientWidth; v.x -= dx * k; v.y -= dy * k; draw(); };
      zoom.oninput = () => { v.zoom = +zoom.value; draw(); };
      frame.addEventListener('wheel', (e) => { e.preventDefault(); v.zoom *= Math.exp(-e.deltaY / 500); draw(); }, { passive: false });
      frame.addEventListener('keydown', (e) => {
        const step = { ArrowLeft: [10, 0], ArrowRight: [-10, 0], ArrowUp: [0, 10], ArrowDown: [0, -10] }[e.key];
        if (step) move(...step);
        else if (e.key === '+' || e.key === '-') { v.zoom *= e.key === '+' ? 1.1 : 1 / 1.1; draw(); } else return;
        e.preventDefault();
      });
      // Un doigt ou la souris déplace, deux doigts zooment.
      const touches = new Map(), gap = () => { const [a, b] = [...touches.values()]; return Math.hypot(a.x - b.x, a.y - b.y); };
      frame.addEventListener('pointerdown', (e) => { if (touches.size < 2) { touches.set(e.pointerId, { x: e.clientX, y: e.clientY }); frame.setPointerCapture(e.pointerId); } });
      frame.addEventListener('pointermove', (e) => {
        const from = touches.get(e.pointerId);
        if (!from) return;
        const before = touches.size === 2 && gap(), to = { x: e.clientX, y: e.clientY };
        touches.set(e.pointerId, to);
        if (before) v.zoom *= gap() / before;
        move((to.x - from.x) / touches.size, (to.y - from.y) / touches.size);
      });
      ['pointerup', 'pointercancel'].forEach((n) => frame.addEventListener(n, (e) => touches.delete(e.pointerId)));
      // Fin immédiate, sans attendre l'événement « close », qui peut arriver bien plus tard.
      const finish = (result) => { if (box.open) box.close(); box.remove(); resolve(result); };
      ok.onclick = async () => {
        ok.disabled = zoom.disabled = true;
        ok.textContent = 'Patiente…';
        const [w, h] = size();
        if (cut) {
          const cw = Math.max(1, Math.round(w)), ch = Math.max(1, Math.round(h));
          try { finish({ blob: await cut(clamp(Math.round(v.x - w / 2), 0, W - cw), clamp(Math.round(v.y - h / 2), 0, H - ch), cw, ch), view: { ...v } }); } catch (e) { reject(e); finish(null); }
          return;
        }
        const c = el('canvas', { width: Math.max(1, Math.round(Math.min(width, w))) });
        c.height = Math.max(1, Math.round(c.width / ratio));
        const g = c.getContext('2d');
        g.imageSmoothingQuality = 'high';
        g.drawImage(img, v.x - w / 2, v.y - h / 2, w, h, 0, 0, c.width, c.height);
        // Les navigateurs qui ne savent pas écrire le WebP rendent un PNG.
        const blob = await new Promise((r) => c.toBlob(r, 'image/webp', 0.9));
        finish(blob && { blob, view: { ...v } });
      };
      no.onclick = () => finish(null);
      box.oncancel = (e) => { e.preventDefault(); finish(null); }; // touche Échap
      box.onclose = () => finish(null);
      document.body.append(box);
      box.showModal();
      draw();
      frame.focus();
    };
    img.src = src;
  });
}
$$('.pic').forEach((pic) => {
  const input = $('input', pic), shown = $('img', pic), again = $('[data-recrop]', pic), note = $('p', pic);
  const say = (t) => { note.textContent = t; note.hidden = !t; };
  const put = (file) => { const d = new DataTransfer(); if (file) d.items.add(file); input.files = d.files; };
  const show = (file) => { shown.src = URL.createObjectURL(file); shown.hidden = false; again.hidden = false; };
  const SAVE = 'Clique sur Enregistrer pour garder ce changement.';
  const saved = shown.getAttribute('src');
  let source = saved, view = null, kept = null; // source : image entière, pour pouvoir recommencer
  let gif = /\.gif$/.test(saved || '') && (async () => { const r = await fetch(saved); if (!r.ok) throw new Error('L\'image n\'a pas pu être chargée.'); return r.arrayBuffer(); });
  again.hidden = !source;
  const cutter = (bytes) => bytes && (async (...area) => {
    const { cropGif } = await import(pic.dataset.gif).catch(() => { throw new Error('L\'outil pour les GIF n\'a pas pu être chargé. Recharge la page et réessaie.'); });
    const blob = await cropGif(new Uint8Array(await bytes()), ...area, () => new Promise((r) => setTimeout(r)));
    if (blob.size > 15 * 1024 * 1024) throw new Error('Ce GIF reste trop lourd : 15 Mo maximum. Zoome davantage ou choisis-en un plus léger.');
    return blob;
  });
  const crop = async (from, at, bytes) => {
    const r = await cropImage(from, +pic.dataset.ratio, +pic.dataset.width, at, cutter(bytes));
    if (!r) return false;
    kept = new File([r.blob], 'image.' + r.blob.type.split('/')[1], { type: r.blob.type });
    [source, view, gif] = [from, r.view, bytes];
    put(kept); show(kept); say(SAVE);
    return true;
  };
  again.onclick = () => crop(source, view, gif).catch((e) => say(e.message));
  input.addEventListener('change', async () => {
    const file = input.files[0];
    put(kept); // l'image d'origine ne doit jamais partir à la place du recadrage
    if (!file) return;
    try { await crop(URL.createObjectURL(file), null, await file.slice(0, 4).text() === 'GIF8' && (() => file.arrayBuffer())); } catch (e) { say(e.message); }
  });
});

/* Présence, messages non lus et notifications, sur toutes les pages sauf le chat */
const SEEN = 'dernier-message';
const face = (m, size = '') => (m.pic ? el('img', { className: `avatar ${size}`, src: `/media/img/${m.pic}`, alt: '' }) : el('span', { className: `avatar ${size}`, textContent: m.name[0].toUpperCase() }));
function ding(id) {
  // Un seul son même avec plusieurs onglets ouverts, et aucun pendant une vidéo.
  if (+localStorage.getItem('dernier-son') >= id || $$('video').some((v) => !v.paused)) return;
  localStorage.setItem('dernier-son', id);
  new Audio('/assets/notify.mp3').play().catch(() => {});
}

/* Membres en ligne, dans l'en-tête de toutes les pages (rafraîchi par le ping, ou par le chat sur sa page) */
const online = $('[data-online]');
function drawOnline(list) {
  if (!online || !list) return;
  const me = +document.body.dataset.me, others = list.filter((u) => u.id !== me);
  $('[data-online-count]', online).textContent = list.length;
  $('[data-online-faces]', online).replaceChildren(...(others.length ? others : list).slice(0, 3).map((u) => face(u, 'xs')));
  $('[data-online-list]', online).replaceChildren(...list.map((u) => el('li', {}, el('a', { href: `/membres/${u.id}` }, face(u, 'sm'),
    el('span', {}, u.name, ...(u.id === me ? [' ', el('small', { textContent: '(toi)' })] : []))))));
}
if (online) {
  const btn = $('.online-btn', online), pop = $('.online-pop', online);
  const show = (open) => {
    pop.hidden = !open;
    btn.setAttribute('aria-expanded', open);
    if (open && burger) { $('#menu').classList.remove('open'); burger.setAttribute('aria-expanded', false); }
  };
  btn.addEventListener('click', () => show(pop.hidden));
  if (burger) burger.addEventListener('click', () => show(false));
  document.addEventListener('click', (e) => { if (!online.contains(e.target)) show(false); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !pop.hidden) { show(false); btn.focus(); } });
}
if (document.body.dataset.me && !$('#chat')) {
  const title = document.title, box = el('div', { className: 'toasts' });
  box.setAttribute('role', 'status');
  document.body.append(box);
  /** Une notification : un lien (vers le chat, ou vers les succès du casino) et un bouton pour la fermer. */
  const toast = (m, href = '/chat', pic = face(m, 'sm'), kind = '') => {
    const close = el('button', { type: 'button', className: 'close', textContent: '×' });
    close.setAttribute('aria-label', 'Fermer la notification');
    const t = el('div', { className: `toast ${kind}` }, el('a', { href }, pic, el('span', {}, el('strong', { textContent: m.name }), el('span', { className: 'line', textContent: m.text }))), close);
    let timer;
    const hold = () => clearTimeout(timer);
    const start = () => { hold(); timer = setTimeout(() => t.remove(), 8000); };
    close.onclick = () => t.remove();
    t.onmouseenter = hold;
    t.onmouseleave = start;
    t.addEventListener('focusin', hold);
    t.addEventListener('focusout', start);
    box.append(t);
    while (box.children.length > 3) box.firstChild.remove();
    // Onglet caché : la notification attend que la personne revienne.
    if (document.hidden) document.addEventListener('visibilitychange', start, { once: true });
    else start();
  };
  repeat(async () => {
    const seen = sessionStorage.getItem(SEEN);
    const { unread, last, messages, ach = [], online } = await api('/api/ping' + (seen === null ? '' : `?after=${seen}`));
    sessionStorage.setItem(SEEN, last);
    drawOnline(online);
    $$('[data-unread]').forEach((n) => { n.hidden = !unread; n.textContent = unread > 99 ? '99+' : unread; });
    document.title = (unread ? `(${unread}) ` : '') + title;
    messages.forEach((m) => toast(m));
    if (messages.length) ding(last);
    // Succès du casino tout juste débloqués
    ach.forEach((a) => toast({ name: `Succès débloqué : ${a.name}`, text: a.chips ? `${a.text} +${a.chips.toLocaleString('fr-FR')} jetons à réclamer sur la page des succès.` : a.text }, '/casino/succes', el('span', { className: 'achicon', textContent: a.icon, ariaHidden: 'true' }), 'achtoast'));
  }, 5000);
}

/* Chat */
const chat = $('#chat');
if (chat) {
  const form = $('#chatform'), area = form.message, file = form.image, hint = $('.hint', form), me = +document.body.dataset.me, admin = chat.dataset.admin === '1';
  let last = 0, first = 0, busy = null;
  const row = (m) => {
    const body = el('div', { className: 'body' }, el('a', { className: 'name', href: `/membres/${m.user}`, textContent: m.name }));
    if (m.admin) body.append(el('span', { className: 'tag red', textContent: 'Admin' }), ' ');
    body.append(el('small', { textContent: m.at }));
    if (admin) {
      const del = el('button', { type: 'button', className: 'link', textContent: 'Supprimer' });
      del.onclick = async () => { if (confirm('Supprimer ce message ?')) try { await api('/api/chat', { delete: m.id }); node.remove(); } catch (e) { hint.textContent = e.message; } };
      body.append(del);
    }
    if (m.text) body.append(el('p', { className: 'text', textContent: m.text }));
    if (/\.(mp4|webm|mov)$/.test(m.image || '')) body.append(el('video', { className: 'pic', src: `/media/img/${m.image}`, controls: true, preload: 'metadata' }));
    else if (m.image) body.append(el('a', { href: `/media/img/${m.image}`, target: '_blank' }, el('img', { className: 'pic', src: `/media/img/${m.image}`, alt: `Image envoyée par ${m.name}` })));
    const node = el('div', { className: 'msg' }, face(m), body);
    node.dataset.id = m.id;
    return node;
  };
  let stick = true;
  // On reste calé en bas, sauf si la personne remonte dans l'historique.
  let top = 0;
  const toEnd = () => { if (stick) chat.scrollTop = chat.scrollHeight; };
  chat.addEventListener('scroll', () => {
    if (chat.scrollHeight - chat.scrollTop - chat.clientHeight < 80) stick = true; else if (chat.scrollTop < top - 2) stick = false;
    top = chat.scrollTop;
  });
  chat.addEventListener('load', toEnd, true);
  chat.addEventListener('loadedmetadata', toEnd, true);
  const older = el('button', { type: 'button', className: 'btn small', textContent: 'Messages plus anciens', hidden: true });
  older.onclick = async () => {
    const h = chat.scrollHeight, { messages } = await api(`/api/chat?before=${first}`);
    older.after(...messages.map(row));
    if (messages.length) first = messages[0].id;
    older.hidden = messages.length < 50;
    chat.scrollTop += chat.scrollHeight - h;
  };
  const load = () => busy = busy || (async () => {
    try {
      const { messages, recent, online } = await api('/api/chat' + (last ? `?after=${last}` : ''));
      drawOnline(online);
      const loading = $('[data-loading]', chat);
      if (loading) { loading.remove(); chat.append(older); older.hidden = messages.length < 50; first = messages.length ? messages[0].id : 0; }
      if (messages.length) {
        if (last && messages.some((m) => m.user !== me)) ding(messages[messages.length - 1].id);
        chat.append(...messages.map(row));
        last = messages[messages.length - 1].id;
        sessionStorage.setItem(SEEN, last); // déjà lu : pas de notification en quittant le chat
        toEnd();
      }
      const alive = new Set(recent), oldest = Math.min(...recent);
      $$('.msg', chat).forEach((n) => { if (+n.dataset.id >= oldest && !alive.has(+n.dataset.id)) n.remove(); });
    } finally { busy = null; }
  })();
  const fit = () => { area.style.height = 'auto'; area.style.height = area.scrollHeight + 2 + 'px'; };
  area.addEventListener('input', fit);
  area.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && matchMedia('(pointer: fine)').matches) { e.preventDefault(); form.requestSubmit(); } });
  file.addEventListener('change', () => { hint.textContent = file.files[0] ? `Fichier joint : ${file.files[0].name}` : ''; });
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = $('button', form);
    if (btn.disabled || (!area.value.trim() && !file.files[0])) return;
    btn.disabled = true;
    try {
      await api('/api/chat', new FormData(form));
      form.reset(); fit(); hint.textContent = ''; stick = true;
      if (busy) await busy;
      await load();
    } catch (err) { hint.textContent = err.message; } finally { btn.disabled = false; area.focus(); }
  });
  repeat(load, 4000);
}

/* Chrono Martin */
const since = $('[data-since]');
if (since) {
  const start = Date.now() - since.dataset.since * 1000;
  const tick = () => {
    const s = Math.floor((Date.now() - start) / 1000), d = Math.floor(s / 86400), p = (n) => String(n).padStart(2, '0');
    since.textContent = (d ? `${d} j ` : '') + `${p(Math.floor(s / 3600) % 24)} h ${p(Math.floor(s / 60) % 60)} min ${p(s % 60)} s`;
  };
  tick(); setInterval(tick, 1000);
}

/* Quiz */
const quiz = $('#quiz');
if (quiz) {
  const url = `/api/quiz/${quiz.dataset.id}`, total = +quiz.dataset.seconds;
  let shown = -1, end = 0, reveal = false;
  const draw = (s) => {
    if (s.status !== quiz.dataset.status) { location.reload(); return; }
    if (s.status === 'waiting') { $('[data-players]').replaceChildren(...s.players.map((p) => el('li', { textContent: p.username }))); return; }
    const box = $('[data-options]');
    end = Date.now() + s.left * 1000; reveal = !!s.correct;
    if (shown !== s.index) {
      shown = s.index;
      $('[data-progress]').textContent = `Question ${s.index + 1} sur ${s.total}`;
      $('[data-question]').textContent = s.question;
      box.replaceChildren(...Object.entries(s.options).map(([k, v]) => {
        const b = el('button', { type: 'button', textContent: v });
        b.dataset.k = k;
        b.onclick = async () => {
          $$('button', box).forEach((x) => { x.disabled = true; });
          b.classList.add('mine');
          try { draw(await api(url, { answer: k, index: s.index })); } catch (e) { $('[data-hint]').textContent = e.message; }
        };
        return b;
      }));
    }
    $$('button', box).forEach((b) => {
      const k = b.dataset.k;
      b.disabled = !s.playing || !!s.mine || reveal;
      b.className = reveal ? (k === s.correct ? 'good' : k === s.mine ? 'bad' : '') : k === s.mine ? 'mine' : '';
    });
    $('[data-hint]').textContent = !s.playing ? 'Tu regardes la partie sans jouer.' : reveal ? (s.mine === s.correct ? 'Bonne réponse !' : `La bonne réponse : ${s.options[s.correct]}`) : s.mine ? 'Réponse envoyée, on attend les autres.' : '';
  };
  setInterval(() => {
    if (!end) return;
    const left = Math.max(0, (end - Date.now()) / 1000);
    $('[data-timer]').textContent = reveal ? 'Question suivante…' : `${Math.ceil(left)} s`;
    $('[data-bar]').value = reveal ? 0 : Math.min(left, total);
  }, 250);
  repeat(async () => draw(await api(url)), 1500);
}

/* Éditeur de texte */
const editor = $('#editor');
if (editor) {
  const zone = $('.edit', editor);
  let dirty = false;
  document.execCommand('defaultParagraphSeparator', false, 'p');
  const exec = (c, a) => { zone.focus(); document.execCommand(c, false, a); dirty = true; };
  zone.addEventListener('input', () => { dirty = true; });
  $$('.toolbar button', editor).forEach((b) => {
    b.addEventListener('mousedown', (e) => e.preventDefault()); // garde la sélection
    b.addEventListener('click', () => {
      if ('link' in b.dataset) { const u = prompt('Adresse du lien', 'https://'); if (u && /^https?:\/\//.test(u)) exec('createLink', u); } else exec(b.dataset.cmd, b.dataset.arg);
    });
  });
  $('[data-image]', editor).addEventListener('change', (e) => {
    const f = e.target.files[0];
    if (!f) return;
    if (f.size > 10 * 1024 * 1024) { alert('Image trop lourde : 10 Mo maximum.'); return; }
    const r = new FileReader();
    r.onload = () => exec('insertImage', r.result); // le serveur en fait un fichier à l'enregistrement
    r.readAsDataURL(f);
    e.target.value = '';
  });
  editor.addEventListener('submit', () => { editor.content.value = zone.innerHTML; dirty = false; });
  addEventListener('beforeunload', (e) => { if (dirty) e.preventDefault(); });
}

/* Miniatures : une image est prise dans chaque vidéo par le navigateur de l'admin */
const thumbs = $('#thumbs');
if (thumbs) {
  const btn = $('button', thumbs), out = $('.hint', thumbs);
  const grab = (id) => new Promise((ok, ko) => {
    const v = el('video', { crossOrigin: 'anonymous', muted: true, preload: 'auto', src: `/media/video/${id}` });
    const stop = setTimeout(() => ko(new Error('vidéo illisible')), 60000);
    v.onerror = () => { clearTimeout(stop); ko(new Error('format non lu par ce navigateur')); };
    v.onloadedmetadata = () => { v.currentTime = Math.min(v.duration * 0.2, 90); };
    v.onseeked = () => {
      clearTimeout(stop);
      const c = el('canvas', { width: 640, height: 360 }), k = Math.max(640 / v.videoWidth, 360 / v.videoHeight);
      c.getContext('2d').drawImage(v, (640 - v.videoWidth * k) / 2, (360 - v.videoHeight * k) / 2, v.videoWidth * k, v.videoHeight * k);
      v.removeAttribute('src'); v.load();
      c.toBlob((b) => (b ? ok(b) : ko(new Error('image vide'))), 'image/jpeg', 0.82);
    };
  });
  btn.onclick = async () => {
    const ids = JSON.parse(thumbs.dataset.ids), failed = [];
    btn.disabled = true;
    for (const [i, id] of ids.entries()) {
      out.textContent = `Miniature ${i + 1} sur ${ids.length}…`;
      try { const f = new FormData(); f.append('thumb', await grab(id), 'm.jpg'); await api(`/api/miniature/${id}`, f); } catch (e) { failed.push(`${id} (${e.message})`); }
    }
    out.textContent = failed.length ? `Terminé. Échec pour : ${failed.join(', ')}.` : 'Terminé, toutes les miniatures sont prêtes.';
  };
}

/* Envoi d'une vidéo sur R2 : le fichier va directement du navigateur au bucket, puis le formulaire l'enregistre sur le site */
const r2Forms = $$('form[data-r2]');
if (r2Forms.length) {
  let sending = false;
  addEventListener('beforeunload', (e) => { if (sending) e.preventDefault(); });
  const put = (url, file, progress) => new Promise((ok, ko) => {
    const x = new XMLHttpRequest();
    x.open('PUT', url);
    x.setRequestHeader('Content-Type', file.type || 'video/mp4');
    x.upload.onprogress = (e) => { if (e.lengthComputable) progress(e.loaded / e.total); };
    x.onload = () => (x.status < 300 ? ok() : ko(new Error(`R2 a refusé l'envoi (erreur ${x.status}).`)));
    x.onerror = () => ko(new Error('Envoi impossible : vérifie la connexion et la règle CORS du bucket.'));
    x.send(file);
  });
  r2Forms.forEach((form) => {
    const input = $('input[type=file]', form), out = $('.hint', form), bar = $('progress', form), btn = $('button', form);
    const send = async () => {
      const f = input.files[0];
      if (!f || sending) return;
      sending = true;
      if (btn) btn.disabled = true;
      try {
        const { file, url } = await api('/api/envoi-r2', { name: f.name, size: f.size });
        if (bar) bar.hidden = false;
        await put(url, f, (p) => { if (bar) bar.value = p; out.textContent = `Envoi : ${Math.round(p * 100)} %`; });
        out.textContent = 'Enregistrement…';
        form.elements.file.value = file;
        input.disabled = true; // le fichier ne repasse pas par le Pi
        sending = false;
        form.submit();
      } catch (e) {
        sending = false;
        if (btn) btn.disabled = false;
        if (bar) bar.hidden = true;
        out.textContent = e.message;
      }
    };
    if (form.dataset.r2 === 'replace') input.addEventListener('change', () => { if (input.files[0] && confirm(form.dataset.confirmUpload)) send(); else input.value = ''; });
    else form.addEventListener('submit', (e) => { e.preventDefault(); send(); });
  });
}

/* Images de « Devine l'épisode » : plusieurs moments de chaque vidéo, sans les écrans noirs ou unis */
const stills = $('#stills');
if (stills) {
  const btn = $('button', stills), out = $('.hint', stills);
  const open = (id) => new Promise((ok, ko) => {
    const v = el('video', { crossOrigin: 'anonymous', muted: true, preload: 'auto', src: `/media/video/${id}` }), stop = setTimeout(() => ko(new Error('vidéo illisible')), 60000);
    v.onerror = () => { clearTimeout(stop); ko(new Error('format non lu par ce navigateur')); };
    v.onloadeddata = () => { clearTimeout(stop); ok(v); };
  });
  const seek = (v, t) => new Promise((ok, ko) => { const stop = setTimeout(() => ko(new Error('vidéo trop lente')), 60000); v.onseeked = () => { clearTimeout(stop); ok(); }; v.currentTime = t; });
  // Une page cachée ne reçoit plus les nouvelles images de la vidéo : on attend qu'elle revienne.
  const visible = () => (document.hidden ? new Promise((ok) => { out.textContent = 'En pause : reviens sur cette page pour continuer.'; document.addEventListener('visibilitychange', ok, { once: true }); }) : null);
  const light = (c) => { // miniature en gris, pour comparer les images
    const s = el('canvas', { width: 32, height: 18 }), g = s.getContext('2d');
    g.drawImage(c, 0, 0, 32, 18);
    const d = g.getImageData(0, 0, 32, 18).data, l = [];
    for (let i = 0; i < d.length; i += 4) l.push(0.3 * d[i] + 0.6 * d[i + 1] + 0.1 * d[i + 2]);
    return l;
  };
  const mean = (l) => l.reduce((a, b) => a + b) / l.length;
  const plain = (l) => { const m = mean(l); return m < 14 || Math.sqrt(mean(l.map((x) => (x - m) ** 2))) < 12; };
  const same = (a, b) => mean(a.map((x, i) => Math.abs(x - b[i]))) < 7;
  btn.onclick = async () => {
    const todo = Object.entries(JSON.parse(stills.dataset.todo)), failed = [];
    btn.disabled = true;
    for (const [i, [id, count]] of todo.entries()) {
      let v;
      const taken = [];
      try {
        v = await open(id);
        for (let k = 0; k < count; k++) {
          out.textContent = `Vidéo ${i + 1} sur ${todo.length}, image ${k + 1} sur ${count}…`;
          const c = el('canvas', { width: 800, height: Math.round(800 * v.videoHeight / v.videoWidth) });
          for (let tries = 0; tries < 5; tries++) {
            await visible();
            await seek(v, v.duration * (0.04 + 0.92 * (tries < 3 ? (k + Math.random()) / count : Math.random())));
            await new Promise((ok) => setTimeout(ok, 150));
            c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
            const l = light(c);
            if (plain(l) || taken.some((x) => same(x, l))) continue;
            const f = new FormData();
            f.append('frame', await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.8)), 'i.jpg');
            await api(`/api/image-jeu/${id}`, f);
            taken.push(l);
            break;
          }
        }
        if (!taken.length) throw new Error('que des écrans unis');
      } catch (e) { failed.push(`${id} (${e.message})`); }
      if (v) { v.onerror = null; v.removeAttribute('src'); v.load(); }
    }
    out.textContent = failed.length ? `Terminé. Échec pour : ${failed.join(', ')}.` : 'Terminé, le jeu est prêt.';
  };
}
