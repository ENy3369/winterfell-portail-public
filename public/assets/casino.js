'use strict';
/* Casino : roulette, blackjack et poker. Le serveur tire les cartes et les numéros ; la page ne fait qu'afficher. */

const fmt = (n) => Number(n).toLocaleString('fr-FR');
const calm = matchMedia('(prefers-reduced-motion: reduce)');
/** Met le solde à jour ; il défile jusqu'à sa nouvelle valeur, en vert s'il monte, en rouge s'il baisse. */
const setPurse = (n) => $$('[data-purse]').forEach((p) => {
  const from = +(p.dataset.v ?? p.textContent.replace(/\D/g, ''));
  p.dataset.v = n;
  if (calm.matches || from === n || Number.isNaN(from)) { p.textContent = fmt(n); return; }
  p.classList.remove('up', 'down');
  void p.offsetWidth; // relance l'animation de couleur
  p.classList.add(n > from ? 'up' : 'down');
  const t0 = performance.now();
  const step = (t) => {
    const k = Math.min(1, (t - t0) / 700);
    p.textContent = fmt(Math.round(from + (n - from) * (1 - (1 - k) ** 3)));
    if (k < 1) requestAnimationFrame(step);
  };
  requestAnimationFrame(step);
});
const SUITS = { s: ['♠', 'pique'], h: ['♥', 'cœur'], d: ['♦', 'carreau'], c: ['♣', 'trèfle'] };
const RANKS = { T: ['10', '10'], J: ['V', 'valet'], Q: ['D', 'dame'], K: ['R', 'roi'], A: ['A', 'as'] };

/** Une carte ; null = carte retournée. */
function card(c, extra = '') {
  const n = el('span', { className: `card ${extra}` });
  n.setAttribute('role', 'img');
  if (!c) { n.classList.add('back'); n.setAttribute('aria-label', 'carte cachée'); return n; }
  const [r, s] = [RANKS[c[0]] || [c[0], c[0]], SUITS[c[1]]];
  if (c[1] === 'h' || c[1] === 'd') n.classList.add('red');
  n.dataset.card = c;
  n.setAttribute('aria-label', `${r[1]} de ${s[1]}`);
  n.append(el('b', { textContent: r[0] }), el('i', { textContent: s[0] }));
  return n;
}
/* ---- Sons : tout est synthétisé par le navigateur (Web Audio), aucun fichier à charger ---- */
const SFX = (() => {
  const KEY = 'casino-son', A = window.AudioContext || window.webkitAudioContext;
  let on = localStorage.getItem(KEY) !== 'off', ctx = null, out = null, noiseBuf = null;
  const init = () => {
    if (ctx || !A) return ctx;
    ctx = new A();
    out = ctx.createGain();
    out.gain.value = 0.55;
    out.connect(ctx.createDynamicsCompressor()).connect(ctx.destination);
    noiseBuf = ctx.createBuffer(1, ctx.sampleRate, ctx.sampleRate);
    const d = noiseBuf.getChannelData(0);
    for (let i = 0; i < d.length; i++) d[i] = Math.random() * 2 - 1;
    return ctx;
  };
  // Les navigateurs n'ouvrent le son qu'après un geste : on le prépare au premier clic ou à la première touche.
  const wake = () => { if (on && init() && ctx.state === 'suspended') ctx.resume(); };
  addEventListener('pointerdown', wake, true);
  addEventListener('keydown', wake, true);

  const env = (g, t, peak, attack, dur) => {
    g.gain.setValueAtTime(0.0001, t);
    g.gain.exponentialRampToValueAtTime(peak, t + attack);
    g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
  };
  const tone = (t, f, dur, { type = 'sine', gain = 0.2, attack = 0.004, to } = {}) => {
    const o = ctx.createOscillator(), g = ctx.createGain();
    o.type = type;
    o.frequency.setValueAtTime(f, t);
    if (to) o.frequency.exponentialRampToValueAtTime(to, t + dur);
    env(g, t, gain, attack, dur);
    o.connect(g).connect(out);
    o.start(t);
    o.stop(t + dur + 0.05);
  };
  const noise = (t, dur, { type = 'bandpass', f = 2000, q = 1, gain = 0.3, attack = 0.003, to } = {}) => {
    const src = ctx.createBufferSource(), fl = ctx.createBiquadFilter(), g = ctx.createGain();
    src.buffer = noiseBuf;
    fl.type = type;
    fl.frequency.setValueAtTime(f, t);
    if (to) fl.frequency.exponentialRampToValueAtTime(to, t + dur);
    fl.Q.value = q;
    env(g, t, gain, attack, dur);
    src.connect(fl).connect(g).connect(out);
    src.start(t, Math.random() * 0.5);
    src.stop(t + dur + 0.05);
  };
  const vary = (x, p = 0.08) => x * (1 + (Math.random() * 2 - 1) * p);
  /** Un jeton d'argile qui claque sur un autre. */
  const clack = (t, k = 1) => {
    noise(t, 0.035, { f: vary(3800), q: 2.5, gain: 0.5 * k });
    tone(t, vary(2600), 0.07, { type: 'triangle', gain: 0.12 * k, to: 2300 });
    tone(t, vary(5400), 0.03, { gain: 0.05 * k });
  };
  const S = {
    chip: (t) => clack(t),
    bet: (t) => { for (let i = 0; i < 4; i++) clack(t + i * vary(0.045, 0.3), 1 - i * 0.15); },
    allin: (t) => { for (let i = 0; i < 12; i++) clack(t + i * vary(0.035, 0.35), 1 - i * 0.05); },
    chips: (t) => { for (let i = 0; i < 6; i++) clack(t + i * vary(0.05, 0.4), 0.8 - i * 0.1); },
    card: (t) => { noise(t, 0.11, { f: 900, to: 5000, q: 0.9, gain: 0.32, attack: 0.015 }); noise(t + 0.09, 0.02, { type: 'highpass', f: 4000, gain: 0.18 }); },
    flip: (t) => { noise(t, 0.06, { f: 3000, to: 1500, q: 1.2, gain: 0.25 }); noise(t + 0.05, 0.015, { type: 'highpass', f: 5000, gain: 0.2 }); },
    fold: (t) => noise(t, 0.2, { type: 'lowpass', f: 2500, to: 600, gain: 0.25, attack: 0.02 }),
    // Toc-toc sur le tapis : deux coups sourds, comme un joueur qui checke.
    knock: (t) => [0, 0.13].forEach((d, i) => {
      tone(t + d, vary(150, 0.05), 0.13, { gain: 0.7 - i * 0.15, to: 70 });
      noise(t + d, 0.045, { type: 'lowpass', f: 900, gain: 0.45 - i * 0.1, attack: 0.002 });
      tone(t + d, 420, 0.03, { type: 'triangle', gain: 0.06 });
    }),
    tick: (t) => noise(t, 0.012, { type: 'highpass', f: 3500, gain: 0.18, attack: 0.001 }),
    // Un message au chat de la table : deux notes douces.
    msg: (t) => { tone(t, 880, 0.12, { gain: 0.07 }); tone(t + 0.09, 1318.5, 0.18, { gain: 0.06 }); },
    pop: (t) => { tone(t, 660, 0.09, { type: 'triangle', gain: 0.16, to: 1320 }); tone(t + 0.06, 1320, 0.12, { gain: 0.06 }); },
    ball: (t) => { tone(t, 1800, 0.05, { type: 'triangle', gain: 0.12, to: 1200 }); noise(t, 0.03, { f: 2500, gain: 0.25 }); },
    // Plinko : la bille touche un clou de glace, une petite note claire ; $k la fait monter d'une rangée à l'autre.
    peg: (t, k = 0) => { tone(t, vary(1400 + k * 60, 0.04), 0.09, { type: 'triangle', gain: 0.05, to: 1100 + k * 50 }); noise(t, 0.012, { type: 'highpass', f: 6000, gain: 0.06, attack: 0.001 }); },
    win: (t) => {
      [1046.5, 1318.5, 1568, 2093].forEach((f, i) => { tone(t + i * 0.075, f, 0.5, { type: 'triangle', gain: 0.13 }); tone(t + i * 0.075, f * 2, 0.25, { gain: 0.03 }); });
      S.chips(t + 0.35);
    },
    lose: (t) => { tone(t, 392, 0.22, { type: 'triangle', gain: 0.09 }); tone(t + 0.16, 311, 0.4, { type: 'triangle', gain: 0.09, to: 290 }); },
    // Le Mur qui tombe : la glace craque trois fois, puis tout s'effondre.
    crack: (t) => {
      [0, 0.07, 0.12].forEach((d, i) => noise(t + d, 0.05, { type: 'highpass', f: 2600 - i * 500, gain: 0.35 }));
      noise(t + 0.14, 0.9, { type: 'lowpass', f: 1800, to: 120, gain: 0.5, attack: 0.01 });
      tone(t + 0.14, 110, 0.8, { gain: 0.35, to: 38 });
    },
  };
  const ready = () => on && ctx && (ctx.state === 'running' || (ctx.resume(), true));

  // Le bouton pour couper ou remettre le son, en bas à droite des pages du casino.
  if ($('main.casino')) {
    const b = el('button', { type: 'button', className: 'soundbtn' });
    const paint = () => {
      b.setAttribute('aria-pressed', on);
      b.title = on ? 'Couper le son' : 'Remettre le son';
      b.setAttribute('aria-label', b.title);
      b.innerHTML = `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 9h4l5-4v14l-5-4H4z" fill="currentColor"/>${on ? '<path d="M16 8.5a5 5 0 0 1 0 7M18.5 6a8.5 8.5 0 0 1 0 12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>' : '<path d="M16 9l6 6M22 9l-6 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>'}</svg>`;
    };
    b.onclick = () => {
      on = !on;
      localStorage.setItem(KEY, on ? 'on' : 'off');
      paint();
      if (on) { wake(); setTimeout(() => SFX.play('chip'), 30); }
    };
    paint();
    document.body.append(b);
  }

  return {
    /** Joue un fichier son (un extrait enregistré), si le son est allumé. */
    clip(audio) {
      if (!on || !audio) return;
      audio.currentTime = 0;
      audio.volume = 0.9;
      const p = audio.play();
      if (p) p.catch(() => {}); // pas encore de geste sur la page : le navigateur refuse, tant pis
    },
    /** Joue un son, $delay millisecondes plus tard. */
    play(name, delay = 0, arg) { if (ready()) S[name](ctx.currentTime + 0.01 + delay / 1000, arg); },
    /** Le cliquetis du ruban de la roulette qui défile puis ralentit pendant $ms, avec $n cases qui passent. */
    spin(n, ms) {
      if (!ready()) return;
      const count = Math.min(n, 110), t0 = ctx.currentTime + 0.02;
      for (let k = 1; k <= count; k++) S.tick(t0 + (1 - Math.cbrt(1 - k / count)) * (ms / 1000) * 0.98);
    },
  };
})();

/* Jetons : valeurs dessinées dans /assets/jetons, de la plus forte à la plus faible. */
const CHIPS = [1000, 500, 100, 25, 5, 1];
const chipFor = (n) => CHIPS.find((d) => n >= d) || 1;
/** Petite pile de jetons pour un montant (5 jetons au plus, les plus gros d'abord). */
function pile(n) {
  const out = [];
  let rest = n;
  for (const d of CHIPS) while (rest >= d && out.length < 5) { out.push(d); rest -= d; }
  const box = el('span', { className: 'pile' }, ...out.reverse().map((d) => el('img', { src: `/assets/jetons/${d}.svg`, alt: '' })));
  box.setAttribute('aria-hidden', 'true');
  return box;
}

/** Photo de profil d'une place : on garde l'image déjà affichée si c'est la même (un GIF ne repart pas de zéro). */
function keepFace(box, s) {
  const frame = s.look && s.look.frame;
  const old = $('.pface', box), key = `${s.pic || s.name}|${frame || ''}`;
  if (old && old.dataset.key === key) return old;
  const n = face(s, `pface${frame ? ` fr-${frame}` : ''}`);
  n.dataset.key = key;
  return n;
}

/** Le nom d'un joueur, dans la couleur achetée à la boutique. */
const nameOf = (s) => el('span', { textContent: s.name, className: s.look && s.look.color ? `nc-${s.look.color}` : '' });
const shownCards = (box) => (box ? $$('.card', box).map((c) => c.dataset.card || null) : []);
/** Remplace les cartes d'une rangée ; celles qui changent depuis $before arrivent l'une après l'autre. */
function dealInto(box, cards, extra = () => '', before = shownCards(box)) {
  let k = 0;
  box.replaceChildren(...cards.map((c, i) => {
    const n = card(c, extra(c, i));
    if (before[i] === null && c) { n.classList.add('flip'); k = Math.max(k, 2); } // carte cachée qu'on retourne
    else if (before[i] === undefined || before[i] !== (c || null)) { n.classList.add('new'); n.style.animationDelay = `${k++ * 140}ms`; }
    return n;
  }));
}

/** Les cartes qui viennent d'arriver partent de $from (la main du croupier) et volent jusqu'à leur place. */
function flyIn(scope, from) {
  const used = {};
  $$('.card.new:not(.heard)', scope).forEach((c) => {
    c.classList.add('heard');
    const d = parseFloat(c.style.animationDelay) || 0;
    used[d] = (used[d] || 0) + 1;
    if (used[d] <= 6) SFX.play('card', d + (used[d] - 1) * 70);
  });
  $$('.card.flip:not(.heard)', scope).forEach((c, i) => { c.classList.add('heard'); if (i < 4) SFX.play('flip', 100 + i * 60); });
  if (calm.matches) return;
  const src = from && from.getBoundingClientRect();
  $$('.card.new:not(.fly)', scope).forEach((c) => {
    if (src && src.width) {
      const r = c.getBoundingClientRect();
      c.style.setProperty('--fx', `${Math.round(src.left + src.width / 2 - r.left - r.width / 2)}px`);
      c.style.setProperty('--fy', `${Math.round(src.top + src.height / 2 - r.top - r.height / 2)}px`);
    }
    c.classList.add('fly');
  });
}
/** Une pile de jetons glisse de $from à $to (un pot vers son gagnant, une mise perdue vers le croupier). */
function chipsFly(from, to, amount, delay = 0) {
  if (amount > 0) SFX.play('chips', delay + (calm.matches ? 0 : 850));
  if (calm.matches || !from || !to || amount <= 0) return;
  const a = from.getBoundingClientRect(), b = to.getBoundingClientRect();
  if (!a.width || !b.width) return;
  const p = pile(amount);
  p.classList.add('flying');
  Object.assign(p.style, { left: `${a.left + a.width / 2}px`, top: `${a.top + a.height / 2}px` });
  document.body.append(p);
  const dx = b.left + b.width / 2 - a.left - a.width / 2, dy = b.top + b.height / 2 - a.top - a.height / 2;
  p.animate([
    { transform: 'translate(-50%, -50%) scale(.6)', opacity: 0 },
    { transform: 'translate(-50%, -50%) scale(1.15)', opacity: 1, offset: .15 },
    { transform: `translate(calc(-50% + ${dx}px), calc(-50% + ${dy}px)) scale(1)`, opacity: 1, offset: .85 },
    { transform: `translate(calc(-50% + ${dx}px), calc(-50% + ${dy}px)) scale(.7)`, opacity: 0 },
  ], { duration: 1000, delay, easing: 'cubic-bezier(.3,.7,.2,1)', fill: 'backwards' }).onfinish = () => p.remove();
}

/* Les croupiers : ce qu'ils disent selon ce qui se passe à table. {name} = un joueur, {n} = un nombre. */
/* Ce que joue le croupier quand il saute ou fait blackjack, s'il a une tête pour ça : les groupes .c-bust de son dessin
   (pour les deux), ou .c-bj (seulement pour son blackjack, et alors prioritaire). */
const DEALER_FACE_SOUNDS = {
  // twentyone : 21 en trois cartes ou plus (le croupier ne le fait que s'il a un son pour ça)
  dreamybull: { bust: '/assets/sons/dreamybull-saute.mp3', blackjack: '/assets/sons/dreamybull-blackjack.mp3', twentyone: '/assets/sons/dreamybull-blackjack.mp3' },
  bibi: { bust: '/assets/sons/bibi-saute.mp3', blackjack: '/assets/sons/bibi-blackjack.mp3' }, // saute : énervé, « ATAKALAF »
  octavor: { blackjack: '/assets/sons/octavor-blackjack.m4a' }, // blackjack : il se retourne et remue les fesses (le son de la vidéo) ; saute : il hurle, sans son pour l'instant
};

const DEALER_LINES = {
  dreamybull: {
    hello: ['Salut {name}, installe-toi.', 'Ah, {name}. On est bien, là.'], free: ['Une place t\'attend, viens rêver un peu.', 'Assieds-toi, on joue tranquille.'],
    open: ['Faites vos jeux… tranquille.', 'Posez vos jetons, on a le temps.', 'Allez, on rêve un peu ?'],
    deal: ['Rien ne va plus.', 'Et hop, les cartes.', 'Je distribue, doucement…'],
    turn: ['À toi, {name}.', '{name}, prends ton temps.', 'On t\'écoute, {name}.'],
    bust: ['Aïe, {name} saute…', 'Trop gourmand, {name}.'], blackjack: ['Blackjack pour {name} ! Joli rêve.', '{name}, blackjack ! Tranquille.'],
    dealerBust: ['J\'ai sauté… tout le monde est payé.', 'Oups, je saute. Servez-vous.'], dealerBj: ['Blackjack pour moi… désolé, les amis.'], dealerScore: ['Je fais {n}.', '{n} pour moi.'],
    flop: ['Le flop.', 'Voilà le flop, rêvez bien.'], turnCard: ['La turn.'], river: ['La river. Dernière carte.'],
    allin: ['Tapis ! Ça se réveille.', '{name} fait tapis !'], win: ['{name} remporte {n} !', 'Bien joué {name}, {n} jetons.'],
    spin: ['Rien ne va plus… la bille tourne.', 'Et c\'est parti, doucement.'], number: ['{n} {color}.', 'Le {n}, {color}. Tranquille.'], zero: ['Zéro… ça arrive, même aux rêveurs.'],
    climb: ['Et ça grimpe… tranquille.', 'On monte, on monte…'], fall: ['Le Mur tombe à {x}.', 'Et voilà, il tombe à {x}.'],
    early: ['Il tombe d\'entrée… ça arrive, même aux rêveurs.'], high: ['{x} ! Quelle grimpette.', 'Il a tenu jusqu\'à {x}. Joli rêve.'],
  },
  bibi: {
    hello: ['Shalom, {name} !', 'Ah, {name}, mon ami. Installe-toi.'], free: ['Une place libre. Yalla, viens !', 'Assieds-toi, ça va être sababa.'],
    open: ['Yalla, faites vos jeux !', 'Les mises sont ouvertes, mes amis.', 'Faites vos jeux. Avec confiance.'],
    deal: ['Rien ne va plus.', 'Je distribue. Yalla.', 'Les cartes arrivent.'],
    turn: ['À toi, {name}.', '{name}, c\'est ton tour. Yalla.', 'On t\'écoute, {name}.'],
    bust: ['{name} saute… Ma\'alesh, la prochaine.', 'Oy, {name}. Trop.'], blackjack: ['Blackjack ! Mazal tov, {name} !', '{name}, blackjack. Sababa !'],
    dealerBust: ['Je saute. Tout le monde est payé, mazal tov !', 'Oy… je saute. Servez-vous.'], dealerBj: ['Blackjack pour la maison. Désolé, mes amis.'], dealerScore: ['Je fais {n}.', '{n} pour moi.'],
    flop: ['Le flop.', 'Voilà le flop.'], turnCard: ['La turn.'], river: ['La river. Dernière carte.'],
    allin: ['Tapis ! Quel courage, {name}.', '{name} fait tapis. Yalla !'], win: ['Mazal tov, {name} ! {n} jetons.', '{name} remporte {n}. Sababa.'],
    spin: ['Rien ne va plus. Yalla, la bille !', 'Rien ne va plus.'], number: ['{n} {color} !', 'Le {n}, {color}.'], zero: ['Zéro ! Ma\'alesh, mes amis.'],
    climb: ['Yalla, on grimpe !', 'Ça monte, mes amis !'], fall: ['Le Mur tombe à {x}. Ma\'alesh.', 'Oy, il tombe à {x}.'],
    early: ['Il tombe d\'entrée ! Ma\'alesh, mes amis.'], high: ['{x} ! Mazal tov à ceux qui sont descendus.', 'Sababa, il a tenu jusqu\'à {x} !'],
  },
  octavor: {
    hello: ['Soldat {name}, au rapport !', 'Garde à vous, {name}. Installe-toi.'], free: ['Une place libre. Engage-toi, soldat !', 'Rejoins le régiment, il reste une place.'],
    open: ['Faites vos jeux, soldats !', 'Chargez vos mises !', 'I need more boolets… et plus de jetons !'],
    deal: ['Rien ne va plus. Feu !', 'Distribution des munitions.', 'Les cartes, en position.'],
    turn: ['À toi, soldat {name}.', '{name}, j\'attends tes ordres.', 'En avant, {name}.'],
    bust: ['{name} saute… Soldat à terre !', 'Trop, {name}. Repli !'], blackjack: ['Blackjack ! Une médaille pour {name} !', '{name}, blackjack. That\'s a big weapon !'],
    dealerBust: ['Je saute ! I need more boolets !', 'Touché… je saute. Tout le monde est payé.'], dealerBj: ['Blackjack. Mission accomplie, soldats.'], dealerScore: ['Je fais {n}.', '{n} pour moi, soldats.'],
    flop: ['Le flop.', 'Voilà le flop. Restez à couvert.'], turnCard: ['La turn.'], river: ['La river. Dernière cartouche.'],
    allin: ['Tapis ! {name} vide le chargeur !', '{name} fait tapis. À l\'assaut !'], win: ['{name} remporte {n}. Garde à vous !', 'Victoire pour {name} : {n} jetons.'],
    spin: ['Rien ne va plus. Feu !', 'La bille est partie !'], number: ['{n} {color}. Cible touchée.', 'Le {n}, {color}.'], zero: ['Zéro ! Repli général.'],
    climb: ['En avant, soldats !', 'Ça monte ! Tenez la ligne !'], fall: ['Le Mur tombe à {x}. Repli !', 'Le Mur tombe à {x}.'],
    early: ['Il tombe d\'entrée ! Embuscade !'], high: ['{x} ! Médaille pour ceux qui ont tenu.', 'Il a tenu jusqu\'à {x}. Bravo, soldats.'],
  },
};
/**
 * Dreamybull fait blackjack : de la crème lui jaillit de la bouche et retombe partout sur la table, cartes comprises.
 * Les gouttes volent en cloche, s'écrasent en taches qui coulent un peu, puis tout s'efface au bout de quelques secondes.
 */
function creamBurst(box, root) {
  const svg = $('svg', box);
  if (!svg) return;
  const a = svg.getBoundingClientRect(), sx = scrollX, sy = scrollY, vw = document.documentElement.clientWidth;
  const ox = a.left + a.width * .5, oy = a.top + a.height * .59; // la bouche, sur le dessin de 240 × 240
  const rnd = (lo, hi) => lo + Math.random() * (hi - lo), f = (n) => n.toFixed(1);
  // Les cibles : les cartes à l'écran, puis des points au hasard sur la table visible
  const r = root.getBoundingClientRect();
  const zone = { l: Math.max(r.left, 0) + 10, r: Math.min(r.right, vw) - 10, t: Math.max(r.top, 0) + 10, b: Math.min(r.bottom, innerHeight) - 10 };
  const cards = $$('.card', root).map((c) => c.getBoundingClientRect())
    .filter((c) => c.width && c.bottom > 0 && c.top < innerHeight).slice(0, 14)
    .map((c) => [rnd(c.left + c.width * .2, c.right - c.width * .2), rnd(c.top + c.height * .15, c.bottom - c.height * .3)]);
  const self = Array.from({ length: 3 }, () => [rnd(a.left + a.width * .2, a.right - a.width * .2), rnd(a.top + a.height * .35, a.bottom - a.height * .1)]); // il s'en met dessus aussi
  const spots = [...cards, ...self, ...Array.from({ length: 26 }, () => [rnd(zone.l, zone.r), rnd(zone.t, zone.b)])];
  const splat = (x, y, size, at) => {
    const R = size * 2, n = 9 + Math.floor(Math.random() * 4), drip = size * 2.2;
    x = Math.min(Math.max(x, R), vw - R);
    const pts = Array.from({ length: n }, (_, i) => { const t = i / n * Math.PI * 2, k = size * rnd(.72, 1.12); return [Math.cos(t) * k, Math.sin(t) * k]; });
    const mid = (p, q) => [(p[0] + q[0]) / 2, (p[1] + q[1]) / 2];
    let d = `M${mid(pts[n - 1], pts[0]).map(f).join(' ')}`;
    pts.forEach((p, i) => { const m = mid(p, pts[(i + 1) % n]); d += ` Q${f(p[0])} ${f(p[1])} ${f(m[0])} ${f(m[1])}`; });
    const bits = Array.from({ length: 2 + Math.floor(Math.random() * 3) }, () => {
      const t = rnd(0, Math.PI * 2), k = size * rnd(1.25, 1.8);
      return `<circle cx="${f(Math.cos(t) * k)}" cy="${f(Math.sin(t) * k)}" r="${f(size * rnd(.12, .24))}"/>`;
    }).join('');
    const drips = Array.from({ length: Math.floor(rnd(0, 3)) }, (_, i) => {
      const w = size * rnd(.22, .34), h = drip * rnd(.35, 1);
      return `<rect class="drip" x="${f(rnd(-size * .55, size * .55 - w))}" y="${f(size * .3)}" width="${f(w)}" height="${f(h + size * .4)}" rx="${f(w / 2)}" style="animation-delay:${(i * .4 + .2).toFixed(2)}s"/>`;
    }).join('');
    const s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('class', 'cream-splat');
    s.setAttribute('viewBox', `${f(-R)} ${f(-R)} ${f(2 * R)} ${f(2 * R + drip)}`);
    s.setAttribute('aria-hidden', 'true');
    Object.assign(s.style, { left: `${f(x - R + sx)}px`, top: `${f(y - R + sy)}px`, width: `${f(2 * R)}px` });
    s.innerHTML = `<g fill="#fffcf3" stroke="#d6c9aa" stroke-width="1">${drips}<path d="${d}"/>${bits}</g>`
      + `<ellipse cx="${f(-size * .28)}" cy="${f(-size * .3)}" rx="${f(size * .38)}" ry="${f(size * .22)}" fill="#fff" opacity=".85" transform="rotate(-25)"/>`;
    document.body.append(s);
    if (!calm.matches) s.animate([{ transform: 'scale(.15)' }, { transform: 'scale(1.12)', offset: .6 }, { transform: 'scale(1)' }], { duration: 260, easing: 'ease-out' });
    s.animate([{ opacity: 1 }, { opacity: 0 }], { duration: 1200, delay: Math.max(0, 5200 + rnd(0, 900) - at), fill: 'forwards' }).onfinish = () => s.remove();
  };
  const t0 = performance.now();
  spots.forEach(([tx, ty], i) => {
    const size = i < cards.length ? rnd(14, 22) : rnd(9, 21);
    if (calm.matches) { splat(tx, ty, size, 0); return; }
    const delay = i * 28 + rnd(0, 90), dur = rnd(520, 900), h = rnd(70, 170), w = size * .9;
    const frames = Array.from({ length: 13 }, (_, k) => {
      const t = k / 12, x = ox + (tx - ox) * t, y = oy + (ty - oy) * t - 4 * h * t * (1 - t);
      const ang = Math.atan2((ty - oy) - 4 * h * (1 - 2 * t), tx - ox) * 180 / Math.PI;
      return { transform: `translate(${f(x + sx - w / 2)}px, ${f(y + sy - w / 2)}px) rotate(${f(ang)}deg) scale(${k ? 1.5 : .4}, ${k ? .75 : .4})` };
    });
    const drop = el('span', { className: 'cream-drop', ariaHidden: 'true' });
    Object.assign(drop.style, { width: `${f(w)}px`, height: `${f(w)}px` });
    document.body.append(drop);
    drop.animate(frames, { duration: dur, delay, easing: 'linear', fill: 'both' }).onfinish = () => {
      drop.remove();
      splat(tx, ty, size, performance.now() - t0);
    };
  });
}
/** Ce que fait en plus un croupier quand il a blackjack (au-delà de sa tête et de son son). */
const DEALER_BJ_FX = { dreamybull: creamBurst };

/** Un croupier (sa boîte data-croupier) : il parle et distribue. Sans boîte, il ne fait rien. */
function croupier(root, box = $('[data-croupier]', root)) {
  if (!box) return { say() {}, deal() {}, face() { return false; }, can() { return false; }, box: null, hand: null };
  const lines = DEALER_LINES[box.dataset.who] || DEALER_LINES.dreamybull;
  const bubble = $('[data-bubble]', box);
  let hide = 0, back = 0;
  const replay = (node, cls) => { node.classList.remove(cls); void node.offsetWidth; node.classList.add(cls); };
  const hasBust = !!$('.c-bust', box), hasBj = !!$('.c-bj', box), clips = {};
  const sounds = DEALER_FACE_SOUNDS[box.dataset.who] || {};
  const faceOf = (kind) => (kind === 'twentyone' && !sounds.twentyone ? '' : kind === 'blackjack' && hasBj ? 'bjface' : hasBust ? 'busted' : '');
  Object.entries(sounds).forEach(([k, src]) => { if (faceOf(k)) { clips[k] = new Audio(src); clips[k].preload = 'auto'; } });
  return {
    box,
    hand: $('.c-hand', box) || box,
    say(kind, vars = {}) {
      const list = lines[kind];
      if (!list || !bubble) return;
      bubble.textContent = list[Math.floor(Math.random() * list.length)].replace(/\{(\w+)\}/g, (_, k) => vars[k] ?? '');
      replay(bubble, 'on');
      replay(box, 'talk');
      clearTimeout(hide);
      hide = setTimeout(() => bubble.classList.remove('on'), 5000);
    },
    deal() { replay(box, 'dealing'); },
    /** Le croupier saute ($kind = 'bust') ou fait blackjack ('blackjack') : il change de tête et joue son son. */
    face(kind) {
      const cls = faceOf(kind);
      if (!cls) return false;
      const clip = clips[kind];
      box.classList.remove('busted', 'bjface');
      replay(box, cls);
      SFX.clip(clip);
      if (kind === 'blackjack' && DEALER_BJ_FX[box.dataset.who]) DEALER_BJ_FX[box.dataset.who](box, root);
      clearTimeout(back);
      const long = clip && clip.duration ? clip.duration * 1000 + 300 : 0;
      back = setTimeout(() => box.classList.remove(cls), Math.max(3200, Math.min(long, 6000)));
      return true;
    },
    /** Vrai si le croupier a une tête pour ça ($kind = 'bust' ou 'blackjack'). */
    can(kind) { return !!faceOf(kind); },
  };
}
/** Lignes du journal arrivées depuis la vue précédente. */
const newLines = (prev, log) => {
  if (!prev || !prev.log.length) return [];
  const at = log.lastIndexOf(prev.log[prev.log.length - 1]);
  return at < 0 ? log : log.slice(at + 1);
};

/* ---- Compte à rebours du refill du lundi (page Casino) ---- */
(() => {
  const box = $('[data-refill]');
  if (!box) return;
  const text = $('[data-refill-text]', box);
  const end = Date.now() + +box.dataset.refill * 1000; // le serveur donne les secondes restantes : l'horloge de l'appareil n'entre pas en compte
  const pad = (n) => String(n).padStart(2, '0');
  const tick = () => {
    const s = Math.max(0, Math.round((end - Date.now()) / 1000));
    if (!s) {
      text.textContent = 'C\'est l\'heure !';
      box.classList.add('now');
      setTimeout(() => location.reload(), 2500); // le refill se fait à la visite suivante
      return;
    }
    const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
    text.replaceChildren(...(d ? [el('b', { textContent: d }), ' j '] : []), el('b', { textContent: pad(h) }), ' h ', el('b', { textContent: pad(m) }), ' min ', el('b', { textContent: pad(s % 60) }), ' s');
    box.setAttribute('aria-label', `${d ? `${d} jour${d > 1 ? 's' : ''}, ` : ''}${h} heure${h > 1 ? 's' : ''} et ${m} minute${m > 1 ? 's' : ''}`);
    setTimeout(tick, 1000 - (Date.now() % 1000) + 20);
  };
  tick();
})();

/**
 * Le croupier au choix, gardé dans le navigateur et le même pour tous les jeux : la page porte un bouton data-pick
 * et une boîte data-croupier par croupier. .host est le croupier choisi, .me le nom du joueur.
 * $atTable : table à plusieurs ; le tapis garde la couleur de la room, et le croupier ne salue qu'au changement
 * (la table le fait elle-même à son premier état).
 */
function soloDealer(root, atTable = false) {
  const boxes = $$('[data-croupier]', root);
  const hosts = Object.fromEntries(boxes.map((b) => [b.dataset.who, croupier(root, b)]));
  const out = { host: croupier(root, null), me: root.dataset.me || root.dataset.player || '' };
  const pick = (who, greet) => {
    if (!hosts[who]) { if (!boxes.length) return; who = boxes[0].dataset.who; }
    boxes.forEach((b) => { b.hidden = b.dataset.who !== who; });
    $$('[data-pick]', root).forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.pick === who)));
    if (!atTable) Object.keys(hosts).forEach((k) => root.classList.toggle(`room-${k}`, k === who));
    const name = $('[data-dname]', root);
    if (name) name.textContent = boxes.find((b) => b.dataset.who === who).dataset.name;
    out.host = hosts[who];
    try { localStorage.setItem('bj:croupier', who); } catch (e) { /* navigation privée */ }
    if (greet) out.host.say('hello', { name: out.me });
  };
  let saved = null;
  try { saved = localStorage.getItem('bj:croupier'); } catch (e) { /* navigation privée */ }
  pick(saved, !atTable);
  $$('[data-pick]', root).forEach((b) => { b.onclick = () => { SFX.play('chip'); pick(b.dataset.pick, true); }; });
  return out;
}
/** Le croupier choisi à une table à plusieurs : il suit le choix du joueur (voir soloDealer). */
function tableDealer(root) {
  const solo = soloDealer(root, true);
  return {
    say: (...a) => solo.host.say(...a), deal: () => solo.host.deal(), face: (k) => solo.host.face(k), can: (k) => solo.host.can(k),
    get hand() { return solo.host.hand; }, get box() { return solo.host.box; },
  };
}

/* ---- Roulette ---- */
(() => {
  const root = $('#roulette');
  if (!root) return;
  const WHEEL = JSON.parse(root.dataset.wheel), RED = JSON.parse(root.dataset.red), LAPS = 8;
  const color = (n) => (n === 0 ? 'green' : RED.includes(n) ? 'red' : 'black');
  const names = { red: 'rouge', black: 'noir', green: 'vert' };
  const strip = $('[data-strip]', root), out = $('[data-outcome]', root), spin = $('[data-spin]', root), board = $('[data-board]', root);
  const solo = soloDealer(root);
  let bets = {};
  try { bets = JSON.parse(sessionStorage.getItem('roulette') || '{}'); } catch (e) { bets = {}; }
  let at = WHEEL.length + 0; // case du ruban sous le repère

  // Même règle que le serveur, seulement pour éclairer les cases gagnantes.
  const wins = (bet, n) => {
    if (bet[0] === 'n') return +bet.slice(1) === n;
    if (n === 0) return false;
    const k = +bet[1];
    if (bet[0] === 'd') return Math.ceil(n / 12) === k;
    if (bet[0] === 'c' && k) return ((n - 1) % 3) + 1 === k;
    return { red: color(n) === 'red', black: color(n) === 'black', even: n % 2 === 0, odd: n % 2 === 1, low: n <= 18, high: n >= 19 }[bet];
  };
  const draw = () => {
    let total = 0;
    $$('.cell', board).forEach((c) => {
      const v = bets[c.dataset.bet] || 0;
      const s = $('.stake', c);
      s.hidden = !v;
      s.className = `stake v${chipFor(v)}`;
      s.replaceChildren(el('i', { textContent: v >= 10000 ? `${Math.round(v / 1000)}k` : v }));
      total += v;
    });
    $('[data-total]', root).textContent = fmt(total);
    sessionStorage.setItem('roulette', JSON.stringify(bets));
  };
  const chip = () => +$('input[name=chip]:checked', root).value;
  board.addEventListener('click', (e) => {
    const c = e.target.closest('.cell');
    if (!c || spin.disabled) return;
    if (Object.keys(bets).length >= 60 && !bets[c.dataset.bet]) { out.textContent = 'Pas plus de 60 cases à la fois.'; return; }
    bets[c.dataset.bet] = (bets[c.dataset.bet] || 0) + chip();
    SFX.play('chip');
    draw();
  });
  const remove = (c) => { if (c && !spin.disabled) { delete bets[c.dataset.bet]; draw(); } };
  board.addEventListener('contextmenu', (e) => { const c = e.target.closest('.cell'); if (c) { e.preventDefault(); remove(c); } });
  // Appui long sur écran tactile : retire la mise.
  let press;
  board.addEventListener('touchstart', (e) => { const c = e.target.closest('.cell'); press = setTimeout(() => { remove(c); press = 'done'; }, 550); }, { passive: true });
  board.addEventListener('touchend', (e) => { if (press === 'done') e.preventDefault(); clearTimeout(press); press = null; });
  board.addEventListener('touchmove', () => { clearTimeout(press); press = null; }, { passive: true });
  $('[data-clear]', root).onclick = () => { if (!spin.disabled) { if (Object.keys(bets).length) SFX.play('fold'); bets = {}; draw(); } };
  $('[data-double]', root).onclick = () => { if (!spin.disabled) { if (Object.keys(bets).length) SFX.play('bet'); Object.keys(bets).forEach((k) => { bets[k] *= 2; }); draw(); } };
  $$('input[name=chip]', root).forEach((i) => i.addEventListener('change', () => SFX.play('chip')));

  // Le ruban : la roue déroulée plusieurs fois, qui défile jusqu'au numéro sorti.
  strip.replaceChildren(...Array.from({ length: WHEEL.length * LAPS }, (_, i) => el('span', { className: color(WHEEL[i % WHEEL.length]), textContent: WHEEL[i % WHEEL.length] })));
  const place = (i, smooth) => {
    const tile = strip.children[0].offsetWidth;
    strip.style.transition = smooth ? 'transform 3.6s cubic-bezier(.12,.62,.2,1)' : 'none';
    strip.style.transform = `translateX(${strip.parentNode.clientWidth / 2 - (i + 0.5) * tile}px)`;
    at = i;
  };
  place(at + WHEEL.indexOf(+($('[data-history] li') || {}).textContent || 0), false);
  addEventListener('resize', () => place(at, false));

  spin.onclick = async () => {
    if (!Object.keys(bets).length) { out.textContent = 'Pose d\'abord un jeton sur le tapis.'; return; }
    spin.disabled = true;
    $$('.cell.hit', board).forEach((c) => c.classList.remove('hit'));
    out.textContent = 'La bille tourne…';
    solo.host.deal();
    solo.host.say('spin');
    let r;
    try { r = await api('/api/casino/roulette', { bets: JSON.stringify(bets) }); } catch (e) { out.textContent = e.message; spin.disabled = false; return; }
    const from = at % WHEEL.length;
    const target = WHEEL.length * (LAPS - 2) + WHEEL.indexOf(r.n);
    SFX.play('bet');
    if (!calm.matches) {
      SFX.spin(target - from, 3600);
      SFX.play('ball', 3550);
      place(from, false);
      strip.getBoundingClientRect(); // applique la position de départ avant l'animation
      place(target, true);
      await new Promise((ok) => { strip.addEventListener('transitionend', ok, { once: true }); setTimeout(ok, 4200); });
    }
    place(WHEEL.length + WHEEL.indexOf(r.n), false); // revient au début du ruban pour le prochain tour
    const net = r.win - r.bet;
    out.replaceChildren(el('strong', { className: `num ${r.color}`, textContent: r.n }), ` ${names[r.color]}. `,
      r.win ? `Tu récupères ${fmt(r.win)} jetons (${net >= 0 ? '+' : '−'}${fmt(Math.abs(net))}).` : `Perdu : −${fmt(r.bet)}.`);
    $$('.cell', board).forEach((c) => c.classList.toggle('hit', wins(c.dataset.bet, r.n)));
    solo.host.say(r.n === 0 ? 'zero' : 'number', { n: r.n, color: names[r.color] });
    if (net > 0) { const host = solo.host; setTimeout(() => host.say('win', { name: solo.me, n: fmt(net) }), 2200); }
    if (calm.matches) SFX.play('ball');
    SFX.play(net > 0 ? 'win' : net < 0 ? 'lose' : 'chips', 150);
    const hist = $('[data-history]', root);
    hist.prepend(el('li', { className: r.color, textContent: r.n }));
    while (hist.children.length > 14) hist.lastChild.remove();
    setPurse(r.chips);
    spin.disabled = false;
  };
  draw();
})();

/* ---- Blackjack ---- */
(() => {
  const root = $('#blackjack');
  if (!root) return;
  const URL_ = '/api/casino/blackjack', MIN = +root.dataset.min, FUNMAX = +root.dataset.funmax;
  const form = $('[data-betting]', root), input = form.elements.bet, acts = $('[data-actions]', root), hint = $('[data-hint]', root), out = $('[data-outcome]', root);
  const dealer = $('[data-dealer]', root), hands = $('[data-hands]', root);
  const words = { win: 'Gagné', blackjack: 'Blackjack !', push: 'Égalité', lose: 'Perdu', bust: 'Sauté' };
  const total = ([t, soft]) => (soft && t < 21 ? `${t - 10} ou ${t}` : `${t}`);
  let busy = false, last = null;

  /* Pour le plaisir : mêmes règles, mise fictive, les jetons ne bougent pas. Le choix est gardé dans le navigateur. */
  const funBox = $('[data-fun]', form), funScore = $('[data-funscore]', root), funTag = $('[data-funtag]', root);
  let fun = localStorage.getItem('bj:plaisir') === '1';
  const showScore = (sc) => {
    funScore.hidden = !fun || !sc || !(sc.win + sc.push + sc.lose);
    if (!funScore.hidden) funScore.textContent = `Pour le plaisir : ${sc.win} gagnée${sc.win > 1 ? 's' : ''} · ${sc.lose} perdue${sc.lose > 1 ? 's' : ''} · ${sc.push} égalité${sc.push > 1 ? 's' : ''}`;
  };
  const setFun = (on) => {
    fun = on;
    funBox.checked = on;
    root.classList.toggle('fun', on);
    funTag.hidden = !on;
    if (on) input.max = FUNMAX; else input.removeAttribute('max');
    if (on && +input.value > FUNMAX) input.value = FUNMAX;
  };
  const load = () => api(URL_ + (fun ? '?fun=1' : '')).then((r) => { setPurse(r.chips); last = null; render(r.hand); showScore(r.score); }).catch((e) => { hint.textContent = e.message; });

  /* Le croupier, au choix : il parle, distribue et réagit à la main. */
  const solo = soloDealer(root), me = solo.me;
  /** Ce que le croupier dit et fait après une action ; vrai s'il a fait sa tête (avec son propre son). */
  const react = (prev, h, what) => {
    if (!h) return false;
    const host = solo.host;
    host.deal();
    if (!h.over) {
      const bust = h.hands.some((x, i) => x.result === 'bust' && !(prev && prev.hands[i] && prev.hands[i].result));
      if (bust) host.say('bust', { name: me });
      else if (what === 'deal') host.say('deal');
      else if (h.at !== (prev ? prev.at : 0)) host.say('turn', { name: me });
      return false;
    }
    if (h.hands.some((x) => x.result === 'blackjack')) { host.say('blackjack', { name: me }); return false; }
    if (h.hands.every((x) => x.result === 'bust')) { host.say('bust', { name: me }); return false; }
    const d = h.dealerTotal, dealerBj = d === 21 && h.dealer.length === 2;
    host.say(dealerBj ? 'dealerBj' : d > 21 ? 'dealerBust' : 'dealerScore', { n: d });
    const kind = dealerBj ? 'blackjack' : d > 21 ? 'bust' : d === 21 ? 'twentyone' : null;
    if (kind && host.can(kind)) { setTimeout(() => host.face(kind), 550); return true; }
    return false;
  };

  const render = (h) => {
    last = h;
    dealInto(dealer, h ? h.dealer : []);
    $('[data-dtotal]', root).textContent = h ? h.dealerTotal : '';
    const before = $$('.hand', hands);
    hands.replaceChildren(...(h ? h.hands : []).map((x, i) => {
      const box = el('div', { className: 'cards' });
      dealInto(box, x.cards, undefined, shownCards(before[i]));
      const res = x.result ? el('span', { className: `tag ${x.paid > x.bet ? 'red' : ''}`, textContent: words[x.result] }) : '';
      const head = el('p', { className: 'bjname' }, `${h.hands.length > 1 ? `Main ${i + 1}` : 'Toi'} `, el('span', { className: 'total', textContent: total(x.total) }), ' · ', pile(x.bet), `mise ${fmt(x.bet)} `, res);
      return el('div', { className: `hand${!h.over && i === h.at ? ' on' : ''}` }, head, box);
    }));
    const playing = h && !h.over;
    acts.hidden = !playing;
    form.hidden = playing;
    $$('[data-do]', acts).forEach((b) => {
      const cost = playing ? h.can[b.dataset.do] : undefined;
      b.disabled = cost === undefined || busy;
      b.title = cost ? `${fmt(cost)} jetons${fun ? ' fictifs' : ''} de plus` : '';
    });
    out.className = 'outcome';
    if (!h) out.textContent = fun ? 'Choisis une mise pour de faux et demande les cartes.' : 'Choisis ta mise et demande les cartes.';
    else if (!h.over) out.textContent = h.hands.length > 1 ? `Main ${h.at + 1} : à toi de jouer.` : 'À toi de jouer.';
    else {
      const net = h.paid - h.bet;
      const bj = h.hands.some((x) => x.result === 'blackjack') ? 'Blackjack ! ' : '';
      out.textContent = fun
        ? (net > 0 ? `${bj}Gagné : tu aurais pris ${fmt(net)} jetons.` : net < 0 ? `Perdu : ça t'aurait coûté ${fmt(-net)} jetons.` : 'Égalité.')
        : (net > 0 ? `${bj}Tu gagnes ${fmt(net)} jetons.` : net < 0 ? `Tu perds ${fmt(-net)} jetons.` : 'Égalité : ta mise t\'est rendue.');
      out.classList.add(net > 0 ? 'good' : net < 0 ? 'bad' : 'even');
    }
    flyIn(root, dealer);
  };
  const send = async (data) => {
    if (busy) return;
    busy = true;
    hint.textContent = '';
    $$('button:not([data-pick])', root).forEach((b) => { b.disabled = true; }); // le choix du croupier reste libre
    if (data.do === 'deal' || data.do === 'double' || data.do === 'split') SFX.play('bet');
    try {
      const r = await api(URL_, fun ? { ...data, fun: '1' } : data);
      setPurse(r.chips);
      busy = false;
      const prev = last;
      render(r.hand);
      showScore(r.score);
      const faced = react(prev, r.hand, data.do);
      if (r.hand.over && !faced) { const net = r.hand.paid - r.hand.bet; SFX.play(net > 0 ? 'win' : net < 0 ? 'lose' : 'chips', 450); }
      if (r.hand.over) form.elements[form.elements.length - 1].focus({ preventScroll: true });
    } catch (e) { hint.textContent = e.message; busy = false; render(last); }
    $$('button', form).forEach((b) => { b.disabled = false; });
  };
  form.onsubmit = (e) => { e.preventDefault(); send({ do: 'deal', bet: input.value }); };
  $$('[data-add]', form).forEach((b) => {
    b.onclick = () => {
      const v = +input.value || 0, a = b.dataset.add;
      input.value = Math.min(fun ? FUNMAX : Infinity, Math.max(MIN, a === 'x2' ? v * 2 : a === 'half' ? Math.floor(v / 2) : v + +a));
      SFX.play('chip');
    };
  });
  $$('[data-do]', acts).forEach((b) => { b.onclick = () => send({ do: b.dataset.do }); });
  addEventListener('keydown', (e) => {
    if (acts.hidden || e.ctrlKey || e.altKey || e.metaKey || e.target.matches('input, textarea')) return;
    const b = $(`[data-do="${{ c: 'hit', r: 'stand', d: 'double', s: 'split' }[e.key.toLowerCase()]}"]`, acts);
    if (b && !b.disabled) { e.preventDefault(); b.click(); }
  });
  // Espace distribue, même quand un bouton de mise (+25, ×2…) a gardé le focus.
  addEventListener('keydown', (e) => {
    if (form.hidden || busy || e.repeat || e.ctrlKey || e.altKey || e.metaKey || e.key !== ' ') return;
    const t = e.target;
    if (t.closest && t.closest('dialog, textarea, select, a, details, .chat')) return;
    if ((t.tagName === 'INPUT' && t.name !== 'bet') || (t.tagName === 'BUTTON' && !form.contains(t))) return;
    e.preventDefault();
    form.requestSubmit();
  });
  funBox.onchange = () => {
    if (busy || (last && !last.over)) { funBox.checked = fun; return; }
    setFun(funBox.checked);
    localStorage.setItem('bj:plaisir', fun ? '1' : '0');
    hint.textContent = '';
    load();
  };
  // Une vraie main en cours passe avant le mode plaisir : on la retrouve d'abord.
  api(URL_).then((r) => {
    if (fun && !(r.hand && !r.hand.over)) { setFun(true); return load(); }
    setFun(false);
    setPurse(r.chips);
    render(r.hand);
  }).catch((e) => { hint.textContent = e.message; });
})();

/* ---- Poker ---- */
(() => {
  const root = $('#poker');
  if (!root) return;
  const URL_ = `/api/casino/poker/${root.dataset.id}`, MIN = +root.dataset.min, MAX = +root.dataset.max, TURN = +root.dataset.turn;
  const seats = $$('[data-seat]', root), controls = $('[data-controls]', root), hint = $('[data-hint]', root), mePanel = $('[data-me]', root);
  const dialog = $('[data-buyin]', root), dform = $('form', dialog), title = document.title;
  let T = null, shown = -1, ctrlKey = '', end = 0, purse = 0, busy = false;

  const send = async (data) => {
    if (busy) return;
    busy = true;
    hint.textContent = '';
    try { const r = await api(URL_, data); shown = -1; apply(r); } catch (e) { hint.textContent = e.message; } // la réponse porte la version d'avant l'action : on redessine quand même
    busy = false;
  };
  const host = tableDealer(root);
  const scream = screamers(root, URL_, (r) => { shown = -1; apply(r); }, hint);
  const talk = tableChat(URL_, (r) => { shown = -1; apply(r); });
  const apply = (r) => {
    talk.update(r.chat);
    purse = r.purse;
    setPurse(purse);
    const prev = T;
    T = r.table;
    end = Date.now() + T.left * 1000;
    if (T.v !== shown) { shown = T.v; render(); flyIn(root, host.hand || $('[data-pot]', root)); react(prev); }
    scream.check(T);
    // Tout le monde à tapis : le tableau sort carte par carte, on revient chercher chaque carte à l'heure dite.
    clearTimeout(runoutTimer);
    if (T.runout) runoutTimer = setTimeout(async () => { if (!busy && !dialog.open) try { apply(await api(URL_)); } catch (e) { /* le rafraîchissement normal prendra le relais */ } }, T.left * 1000 + 150);
  };
  let runoutTimer = 0;
  /** Allume dans l'aide la combinaison du joueur : celle du serveur après le flop ; avant, une paire servie ou une carte haute. */
  const ladder = $$('[data-aide] [data-hand]'), mineNote = $('[data-aide-mine]');
  // Sur grand écran, les règles sont à côté de la table : le premier volet est ouvert d'office.
  if (matchMedia('(min-width: 90rem)').matches) { const first = $('[data-rules] details', root); if (first) first.open = true; }
  /** Couché pendant la main : j'ai toujours mes cartes, mais je ne suis plus dans le coup. */
  const folded = () => T.me !== null && !!T.seats[T.me] && T.seats[T.me].cards.length > 0 && !T.seats[T.me].in;
  const showMyHand = () => {
    const cards = T.me !== null && T.seats[T.me] ? T.seats[T.me].cards.filter(Boolean) : [];
    const hand = T.mine || (cards.length === 2 && !T.over && T.board.length < 3 ? (cards[0][0] === cards[1][0] ? 'Paire' : 'Carte haute') : null);
    let at = -1;
    ladder.forEach((li, i) => { li.classList.toggle('on', li.dataset.hand === hand); if (li.dataset.hand === hand) at = i; });
    if (!mineNote) return;
    mineNote.classList.toggle('on', at >= 0);
    if (at < 0) mineNote.textContent = 'Pendant une main, ta combinaison s\'allume dans la liste.';
    else {
      const above = at === 0 ? 'rien ne la bat' : `${at} combinaison${at > 1 ? 's sont plus fortes' : ' est plus forte'}`;
      mineNote.replaceChildren(folded() ? 'Ton jeu (couché) : ' : 'Ton jeu : ', el('strong', { textContent: hand.toLowerCase() }), ` (${at + 1}ᵉ sur ${ladder.length} : ${above}).`);
    }
  };
  /** Ce que le croupier dit et fait, d'après ce qui vient de changer à la table. */
  const react = (prev) => {
    const name = (i) => (T.seats[i] ? T.seats[i].name : '');
    if (!prev) { host.say(T.me !== null ? 'hello' : 'free', { name: T.me !== null ? name(T.me) : '' }); return; }
    newLines(prev, T.log).forEach((l, i) => {
      const at = i * 220;
      if (/ parle\.$/.test(l)) SFX.play('knock', at);
      else if (/tapis/.test(l)) SFX.play('allin', at);
      else if (/ (suit|relance à|mise) ?/.test(l)) SFX.play('bet', at);
      else if (/ se couche\.$/.test(l)) SFX.play('fold', at);
      else if (/ montre ses cartes/.test(l)) SFX.play('flip', at);
    });
    if (T.over && T.n && T.me !== null && T.seats[T.me] && T.seats[T.me].won > 0 && (prev.n !== T.n || !prev.over)) SFX.play('win', 250);
    if (T.over && T.n && T.result && (prev.n !== T.n || !prev.over)) {
      T.seats.forEach((x, i) => { if (x && x.won > 0) chipsFly($('[data-pot]', root), seats[i], x.won, i * 120); });
      const best = T.seats.reduce((a, x) => (x && x.won > (a ? a.won : 0) ? x : a), null);
      if (best) host.say('win', { name: best.name, n: fmt(best.won) });
      return;
    }
    const allin = newLines(prev, T.log).find((l) => /tapis/.test(l));
    if (allin) { host.say('allin', { name: allin.replace(/ (suit|relance|mise).*$/, '') }); return; }
    if (T.n !== prev.n && !T.over) { host.deal(); host.say('deal'); return; }
    if (T.board.length > prev.board.length) { host.deal(); host.say({ 3: 'flop', 4: 'turnCard', 5: 'river' }[T.board.length]); return; }
    if (T.turn !== null && T.turn !== prev.turn && !T.over) host.say('turn', { name: name(T.turn) });
  };
  /** Demande un nombre de jetons dans le dialogue ; null si annulé. */
  const ask = (text, low, high, start) => new Promise((done) => {
    $('[data-buyin-text]', dialog).textContent = text;
    $('h2', dialog).textContent = text.startsWith('Recave') ? 'Recaver' : 'S\'asseoir';
    const { chips, slide } = dform.elements;
    for (const i of [chips, slide]) Object.assign(i, { min: low, max: high, value: start });
    slide.oninput = () => { chips.value = slide.value; };
    chips.oninput = () => { slide.value = chips.value; };
    dialog.onclose = () => done(dialog.returnValue === 'ok' ? +chips.value : null);
    dialog.returnValue = '';
    dialog.showModal();
  });
  const sit = async (i) => {
    const low = Math.min(MIN, purse), high = Math.min(MAX, purse);
    if (high < T.bb || purse < Math.min(MIN, T.bb * 2)) { hint.textContent = `Il te faut au moins ${fmt(Math.min(MIN, T.bb * 2))} jetons pour t'asseoir.`; return; }
    const n = await ask(`Tu as ${fmt(purse)} jetons. Cave de ${fmt(low)} à ${fmt(high)}.`, low, high, Math.min(high, Math.max(low, Math.round(MAX / 2))));
    if (n) send({ do: 'sit', seat: i, chips: n });
  };

  // Les emotes : une barre sous les commandes pour les joueurs assis, une bulle au-dessus de la place de celui qui l'envoie.
  const EMOTES = JSON.parse(root.dataset.emotes || '{}'), LOCKED = new Set((root.dataset.locked || '').split(' ').filter(Boolean));
  const emoteBar = el('div', { className: 'emotes', hidden: true });
  emoteBar.setAttribute('role', 'group');
  emoteBar.setAttribute('aria-label', 'Emotes');
  let emoteBusy = false;
  Object.entries(EMOTES).forEach(([k, [icon, text]]) => emoteBar.append(LOCKED.has(k) ? el('a', {
    className: 'emote locked', href: '/casino/boutique#emotes', title: `${text} : dans le Pack Chambreur de la boutique`, ariaLabel: `${text}, à débloquer à la boutique`, textContent: icon,
  }) : el('button', {
    type: 'button', className: 'emote', title: text, ariaLabel: text, textContent: icon,
    onclick: async () => {
      if (emoteBusy) return;
      emoteBusy = true;
      try { const r = await api(URL_, { do: 'emote', e: k }); shown = -1; apply(r); } catch (e) { hint.textContent = e.message; }
      setTimeout(() => { emoteBusy = false; }, 600);
    },
  })));
  controls.after(emoteBar);
  emoteBar.after(scream.bar);
  const bubbles = {}; // siège => { k, node, until }
  const emoteOn = (box, i, s) => {
    const em = s && s.emote;
    if (em && (!bubbles[i] || bubbles[i].k !== em.k) && EMOTES[em.e]) {
      const [icon, text] = EMOTES[em.e];
      const node = el('div', { className: 'emobubble pop', title: text }, el('span', { className: 'emo', textContent: icon }));
      node.setAttribute('role', 'img');
      node.setAttribute('aria-label', text); // le texte reste pour les lecteurs d'écran, pas à l'écran
      setTimeout(() => node.classList.remove('pop'), 500);
      bubbles[i] = { k: em.k, node, until: Date.now() + 3800 };
      SFX.play('pop');
    }
    const b = bubbles[i];
    if (b && Date.now() < b.until && s) box.append(b.node);
    else if (b && Date.now() >= b.until) b.node.remove();
  };

  const render = () => {
    const newHand = root.dataset.n !== String(T.n); // une nouvelle main : les cartes de chacun sont redistribuées
    root.dataset.n = T.n;
    const me = T.me, mine = me === null ? null : T.seats[me];
    const top = new Set(T.top);
    seats.forEach((box, i) => {
      const s = T.seats[i];
      box.className = `pseat slot${(i - (me ?? 0) + seats.length) % seats.length}`; // ma place toujours en bas
      if (!s) {
        box.classList.add('empty');
        box.replaceChildren(me === null && !root.dataset.elsewhere ? el('button', { type: 'button', className: 'btn small', textContent: 'S\'asseoir', onclick: () => sit(i) }) : el('span', { className: 'muted', textContent: 'Place libre' }));
        return;
      }
      box.classList.toggle('me', i === me);
      box.classList.toggle('turn', T.turn === i);
      box.classList.toggle('out', !s.in && !T.over && T.n > 0);
      box.classList.toggle('winner', s.won > 0);
      const hole = el('div', { className: 'cards hole' });
      dealInto(hole, s.cards, (c) => (c && top.has(c) ? 'top' : ''), newHand ? [] : shownCards($('.hole', box)));
      const tags = [];
      if (T.dealer === i) tags.push(el('span', { className: 'dealer', title: 'Donneur', textContent: 'D' }));
      if (s.allin) tags.push(el('span', { className: 'tag red', textContent: 'Tapis' }));
      if (s.away) tags.push(el('span', { className: 'tag', textContent: 'Absent' }));
      box.classList.toggle('showing', !!s.shown);
      box.replaceChildren(
        hole,
        keepFace(box, s),
        el('p', { className: 'pname' }, nameOf(s), ...tags),
        s.look && s.look.title ? el('p', { className: 'mtitle', textContent: s.look.title }) : '',
        el('p', { className: 'pstack', textContent: `${fmt(s.stack)} jetons` }),
        s.won ? el('p', { className: 'pbet on', textContent: `+${fmt(s.won)}${s.hand ? ` · ${s.hand}` : ''}` }) : s.hand ? el('p', { className: 'pbet', textContent: s.hand }) : s.bet ? el('p', { className: 'pbet' }, pile(s.bet), `Mise ${fmt(s.bet)}`) : '',
        T.turn === i ? el('span', { className: 'ptimer' }, el('span')) : '',
      );
      emoteOn(box, i, s);
    });
    emoteBar.hidden = me === null;
    scream.bar.hidden = me === null;
    dealInto($('[data-board]', root), T.board, (c) => (top.has(c) ? 'top' : ''));
    if (T.over) $('[data-pot]', root).textContent =(T.result || []).map((p) => `${p.names.join(' et ')} ${p.names.length > 1 ? 'partagent' : 'remporte'} ${fmt(p.amount)}${p.hand ? ` (${p.hand.toLowerCase()})` : ''}`).join(' · ') || (T.seats.filter(Boolean).length < 2 ? 'En attente de joueurs' : 'Prochaine main…')
    else $('[data-pot]', root).replaceChildren(T.pot ? pile(T.pot) : '', `Pot ${fmt(T.pot)}`);
    $('[data-mine]', root).textContent = T.mine ? `Ton jeu${folded() ? ' (couché)' : ''} : ${T.mine.toLowerCase()}` : '';
    showMyHand();
    $('[data-log]', root).replaceChildren(...T.log.slice().reverse().map((l) => el('li', { textContent: l })));
    document.title = T.can ? `À toi de jouer · ${title}` : title;

    // Les commandes ne sont refaites que si elles changent, pour ne pas effacer une relance en cours de saisie.
    const key = JSON.stringify([T.n, T.turn, T.can, T.show === 'now']);
    if (key !== ctrlKey) {
      ctrlKey = key;
      if (T.show === 'now') controls.replaceChildren(el('div', { className: 'actions showme' }, el('button', { type: 'button', className: 'btn primary', onclick: () => send({ do: 'show' }) }, 'Montrer mes cartes'), el('span', { className: 'muted', textContent: 'avant la main suivante' })));
      else if (!T.can) controls.replaceChildren(me !== null && mine && mine.in && !T.over ? el('p', { className: 'muted', textContent: T.turn !== null && T.seats[T.turn] ? `${T.seats[T.turn].name} réfléchit…` : '' }) : '');
      else {
        const c = T.can;
        const amount = el('input', { type: 'number', min: c.min, max: c.max, step: 1, value: c.min, inputMode: 'numeric' });
        amount.setAttribute('aria-label', 'Montant de la relance');
        const slide = el('input', { type: 'range', min: c.min, max: c.max, step: T.bb > 1 ? T.bb / 2 : 1, value: c.min });
        slide.setAttribute('aria-label', 'Montant de la relance');
        const raise = el('button', { type: 'button', className: 'btn', textContent: `${c.opened ? 'Relancer' : 'Miser'} ${fmt(c.min)}` });
        const sync = (v) => { amount.value = slide.value = v; raise.textContent = `${+v >= c.max ? 'Tapis' : c.opened ? 'Relancer à' : 'Miser'} ${fmt(v)}`; };
        slide.oninput = () => sync(slide.value);
        amount.oninput = () => { slide.value = amount.value; raise.textContent = `${+amount.value >= c.max ? 'Tapis' : c.opened ? 'Relancer à' : 'Miser'} ${fmt(+amount.value || 0)}`; };
        raise.onclick = () => send({ do: 'raise', to: amount.value });
        const pot = T.pot + T.seats.reduce((a, s) => a + (s ? s.bet : 0), 0);
        const quick = [['½ pot', Math.round(pot / 2)], ['Pot', pot]].map(([label, v]) => el('button', { type: 'button', className: 'btn small', textContent: label, onclick: () => sync(Math.max(c.min, Math.min(c.max, v + (c.opened ? T.seats[me].bet + c.call : 0)))) }));
        controls.replaceChildren(
          el('div', { className: 'actions' },
            el('button', { type: 'button', className: 'btn', textContent: 'Se coucher', onclick: () => send({ do: 'fold' }) }),
            el('button', { type: 'button', className: 'btn primary', textContent: c.call ? `Suivre ${fmt(c.call)}` : 'Parler', onclick: () => send({ do: c.call ? 'call' : 'check' }) })),
          c.raise ? el('div', { className: 'actions raise' }, slide, amount, ...quick, raise, el('button', { type: 'button', className: 'btn', textContent: 'Tapis', onclick: () => send({ do: 'allin' }) })) : '',
        );
        if (c.min >= c.max) slide.hidden = amount.hidden = true;
      }
    }

    // Ma place
    if (mine) {
      const inHand = mine.in && !T.over;
      const room = MAX - mine.stack;
      mePanel.replaceChildren(
        el('p', {}, 'Tapis : ', el('strong', { textContent: fmt(mine.stack) }), ' jetons. Hors table : ', el('strong', { textContent: fmt(purse) }), '.'),
        el('div', { className: 'actions' },
          mine.away ? el('button', { type: 'button', className: 'btn primary', textContent: 'Je suis de retour', onclick: () => send({ do: 'back' }) }) : '',
          T.show === 'on' || T.show === 'off' ? el('button', { type: 'button', className: `btn${T.show === 'on' ? ' on' : ''}`, ariaPressed: String(T.show === 'on'), title: 'Tes cartes seront montrées à toute la table quand la main sera finie.', textContent: T.show === 'on' ? '✓ Je montre mes cartes à la fin' : 'Montrer mes cartes à la fin', onclick: () => send({ do: 'show' }) }) : '',
          !inHand && room > 0 && purse > 0 ? el('button', { type: 'button', className: 'btn', textContent: 'Recaver', onclick: async () => { const n = await ask(`Recave : jusqu'à ${fmt(Math.min(room, purse))} jetons.`, 1, Math.min(room, purse), Math.min(room, purse)); if (n) send({ do: 'rebuy', chips: n }); } }) : '',
          el('button', { type: 'button', className: 'btn', textContent: 'Quitter la table', onclick: () => { if (!inHand || confirm('Tu es dans la main : tes cartes seront couchées. Quitter quand même ?')) send({ do: 'leave' }); } })),
        mine.away ? el('p', { className: 'hint', textContent: 'Tu étais trop lent : tes mains sont passées jusqu\'à ton retour.' }) : '',
      );
    } else if (root.dataset.elsewhere) {
      mePanel.replaceChildren(el('p', {}, 'Tu es assis à une autre table. ', el('a', { href: `/casino/poker/${root.dataset.elsewhere}`, textContent: 'Y retourner' })));
    } else mePanel.replaceChildren(el('p', { className: 'muted', textContent: T.seats.some((s) => !s) ? 'Choisis une place libre autour de la table.' : 'La table est pleine.' }));
  };

  // Barre de temps du joueur qui doit parler.
  setInterval(() => {
    const bar = $('.ptimer span', root);
    if (bar && end) bar.style.width = `${Math.max(0, Math.min(100, (end - Date.now()) / TURN / 10))}%`;
  }, 200);
  repeat(async () => { if (!busy && !dialog.open) apply(await api(URL_)); }, 1500);
})();

/* ---- Screamers : une image en plein écran et un son, payés par un joueur, pour toute la table ---- */
function screamers(root, url, done, hint) {
  const LIST = JSON.parse(root.dataset.screamers || '{}'), SHOW = +root.dataset.screamShow || 6;
  const clips = {}, seenKey = `scream:${url}`;
  Object.entries(LIST).forEach(([k, [, , img, snd]]) => { new Image().src = img; clips[k] = new Audio(snd); clips[k].preload = 'auto'; });
  let seen = sessionStorage.getItem(seenKey), armed = null, armTimer = 0;
  const bar = el('div', { className: 'screambar', hidden: true });
  bar.setAttribute('role', 'group');
  bar.setAttribute('aria-label', 'Screamers');
  const label = el('p', { className: 'screamlabel' });
  const price = (k) => `${fmt(LIST[k][1])} jetons`;
  const disarm = () => {
    clearTimeout(armTimer);
    armed = null;
    buttons.forEach((b) => { b.classList.remove('armed'); $('.sprice', b).textContent = price(b.dataset.k); });
  };
  // Premier clic : le bouton demande confirmation ; second clic dans les 4 secondes : c'est parti.
  const buttons = Object.entries(LIST).map(([k, [name, , img]]) => {
    const b = el('button', { type: 'button', className: 'screambtn', title: `Envoyer « ${name} » à toute la table` },
      el('img', { src: img, alt: '' }), el('span', { className: 'sname', textContent: name }), el('span', { className: 'sprice', textContent: price(k) }));
    b.dataset.k = k;
    b.onclick = async () => {
      if (armed !== k) {
        disarm();
        armed = k;
        b.classList.add('armed');
        $('.sprice', b).textContent = `Lancer pour ${price(k)} ?`;
        armTimer = setTimeout(disarm, 4000);
        return;
      }
      disarm();
      hint.textContent = '';
      try { done(await api(url, { do: 'scream', k })); } catch (e) { hint.textContent = e.message; }
    };
    return b;
  });
  bar.append(label, ...buttons);
  const show = (s) => {
    const item = LIST[s.k];
    if (!item) return;
    const box = el('div', { className: 'screamer' }, el('img', { src: item[2], alt: item[0] }), el('p', { textContent: `Screamer offert par ${s.by}` }));
    box.setAttribute('role', 'alert');
    let gone = false;
    const close = () => { if (gone) return; gone = true; box.classList.add('out'); setTimeout(() => box.remove(), 350); };
    box.onclick = close;
    document.body.append(box);
    SFX.clip(clips[s.k]);
    setTimeout(close, 2600);
  };
  return {
    bar,
    /** À chaque réponse de la table : joue une fois le dernier screamer s'il est tout frais, et affiche le délai de la table. */
    check(T) {
      const s = T.scream;
      if (s && s.id !== seen) {
        seen = s.id;
        sessionStorage.setItem(seenKey, seen);
        if (s.age < SHOW) show(s);
      }
      const wait = s ? s.wait : 0;
      bar.classList.toggle('cooling', wait > 0);
      label.textContent = wait > 0 ? `😱 Screamers · la table souffle encore ${wait} s` : '😱 Screamers';
    },
  };
}

/**
 * Le chat d'une table, en bas à gauche : il se replie en une pastille qui compte les messages pas encore lus.
 * update(list) à chaque réponse de la table ; done(r) reçoit la réponse après un envoi.
 */
function tableChat(url, done) {
  const KEY_OPEN = 'tchat:open', KEY_SEEN = `tchat:seen:${url}`, me = +document.body.dataset.me;
  const store = (k, v) => { try { if (v === undefined) return localStorage.getItem(k); localStorage.setItem(k, v); } catch (e) { /* navigation privée */ } return null; };
  const badge = el('span', { className: 'tbadge', hidden: true });
  const toggle = el('button', { type: 'button', className: 'ttoggle', title: 'Chat de la table' }, el('span', { className: 'ticon', textContent: '💬' }), el('span', { className: 'tlabel', textContent: 'Chat' }), badge);
  const list = el('ol', { className: 'tlist' });
  list.setAttribute('role', 'log');
  list.setAttribute('aria-label', 'Messages de la table');
  const input = el('input', { type: 'text', name: 'text', maxLength: 300, placeholder: 'Écrire à la table…', autocomplete: 'off' });
  input.setAttribute('aria-label', 'Message');
  const hint = el('p', { className: 'thint' });
  hint.setAttribute('role', 'status');
  const form = el('form', { className: 'tform' }, input, el('button', { className: 'btn small primary', textContent: 'Envoyer' }));
  const close = el('button', { type: 'button', className: 'tclose', title: 'Replier le chat', textContent: '×' });
  close.setAttribute('aria-label', 'Replier le chat');
  const body = el('div', { className: 'tbody', id: 'tchat-body' }, el('div', { className: 'thead' }, el('strong', { textContent: 'Chat de la table' }), close), list, form, hint);
  toggle.setAttribute('aria-controls', 'tchat-body');
  $('.ticon', toggle).setAttribute('aria-hidden', 'true');
  const box = el('aside', { className: 'tchat' }, toggle, body);
  box.setAttribute('aria-label', 'Chat de la table');
  document.body.append(box);

  const saved = store(KEY_SEEN);
  let open = store(KEY_OPEN) === '1', seen = saved === null ? null : +saved, last = 0, first = true, busy = false;
  const stuck = () => list.scrollHeight - list.scrollTop - list.clientHeight < 40;
  const paint = () => {
    box.classList.toggle('open', open);
    body.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
  };
  const read = () => { if (last > seen) { seen = last; store(KEY_SEEN, seen); } badge.hidden = true; box.classList.remove('ping'); };
  const set = (v) => {
    open = v;
    store(KEY_OPEN, v ? '1' : '0');
    paint();
    if (open) { read(); list.scrollTop = list.scrollHeight; input.focus({ preventScroll: true }); } else toggle.focus({ preventScroll: true });
  };
  toggle.onclick = () => set(!open);
  document.addEventListener('visibilitychange', () => { if (open && !document.hidden) read(); }); // retour sur l'onglet, chat ouvert : c'est lu
  close.onclick = () => set(false);
  box.addEventListener('keydown', (e) => { if (e.key === 'Escape' && open) { e.stopPropagation(); set(false); } });
  form.onsubmit = async (e) => {
    e.preventDefault();
    const text = input.value.trim();
    if (!text || busy) return;
    busy = true;
    hint.textContent = '';
    try { const r = await api(url, { do: 'chat', text }); input.value = ''; done(r); } catch (err) { hint.textContent = err.message; }
    busy = false;
    input.focus({ preventScroll: true });
  };
  paint();

  return {
    update(msgs) {
      if (!msgs) return;
      const top = msgs.length ? msgs[msgs.length - 1].id : 0;
      if (top === last && !first) return;
      const keep = !open || stuck();
      if (!msgs.length) list.replaceChildren(el('li', { className: 'tempty', textContent: 'Personne n\'a encore rien dit. Lance la conversation !' }));
      else list.replaceChildren(...msgs.map((m) => {
        const who = el('strong', { className: m.color ? `nc-${m.color}` : '', textContent: m.name });
        return el('li', { className: m.u === me ? 'mine' : '' }, who, el('span', { className: 'ttext', textContent: m.text }), el('time', { textContent: m.at }));
      }));
      if (keep) list.scrollTop = list.scrollHeight;
      if (seen === null) { seen = top; store(KEY_SEEN, seen); } // première visite : l'historique n'est pas « nouveau »
      const fresh = msgs.filter((m) => m.id > Math.max(seen, last) && m.u !== me);
      const unread = msgs.filter((m) => m.id > seen && m.u !== me).length;
      last = top;
      if (open && !document.hidden) read();
      else if (unread) {
        badge.textContent = unread > 9 ? '9+' : String(unread);
        badge.hidden = false;
        if (fresh.length && !first) { SFX.play('msg'); box.classList.remove('ping'); void box.offsetWidth; box.classList.add('ping'); }
      }
      first = false;
    },
  };
}

/* ---- Blackjack à plusieurs ---- */
(() => {
  const root = $('#bjtable');
  if (!root) return;
  const URL_ = `/api/casino/blackjack/${root.dataset.id}`, MIN = +root.dataset.min, MAX = +root.dataset.max, TURN = +root.dataset.turn;
  const seats = $$('[data-seat]', root), controls = $('[data-controls]', root), hint = $('[data-hint]', root), mePanel = $('[data-me]', root);
  const status = $('[data-status]', root), dealer = $('[data-dealer]', root), dtotal = $('[data-dtotal]', root), title = document.title;
  const words = { win: 'Gagné', blackjack: 'Blackjack !', push: 'Égalité', lose: 'Perdu', bust: 'Sauté' };
  const total = ([t, soft]) => (soft && t < 21 ? `${t - 10} ou ${t}` : `${t}`);
  let T = null, shown = -1, ctrlKey = '', end = 0, purse = 0, busy = false;

  const send = async (data) => {
    if (busy) return;
    busy = true;
    hint.textContent = '';
    try { const r = await api(URL_, data); shown = -1; apply(r); } catch (e) { hint.textContent = e.message; } // la réponse porte la version d'avant l'action : on redessine quand même
    busy = false;
  };
  const host = tableDealer(root);
  const scream = screamers(root, URL_, (r) => { shown = -1; apply(r); }, hint);
  hint.after(scream.bar);
  const talk = tableChat(URL_, (r) => { shown = -1; apply(r); });
  const apply = (r) => {
    talk.update(r.chat);
    purse = r.purse;
    setPurse(purse);
    const prev = T;
    T = r.table;
    end = Date.now() + T.left * 1000;
    if (T.v !== shown) { shown = T.v; render(); flyIn(root, host.hand || $('[data-dealer]', root)); react(prev); }
    scream.bar.hidden = T.me === null;
    scream.check(T);
    tickClock();
  };
  const dealt = (t) => t.dealer.length + t.seats.reduce((a, x) => a + (x ? x.hands.reduce((b, h) => b + h.cards.length, 0) : 0), 0);
  /** Ce que le croupier dit et fait, d'après ce qui vient de changer à la table. */
  const react = (prev) => {
    const name = (i) => (T.seats[i] ? T.seats[i].name : '');
    if (!prev) { host.say(T.me !== null ? 'hello' : 'free', { name: T.me !== null ? name(T.me) : '' }); return; }
    if (dealt(T) > dealt(prev) || T.n !== prev.n) host.deal();
    const fresh = newLines(prev, T.log);
    fresh.forEach((l, i) => { if (/ (mise \d|retire sa mise|double :)/.test(l)) SFX.play('bet', i * 200); });
    let busted = false;
    const dealerBj = T.dealerTotal === 21 && T.dealer.length === 2;
    // Une main vient de se terminer. Si tout le monde a remisé pendant la pause, la main suivante est donnée aussitôt, et un
    // blackjack servi la termine dans la même seconde : la table passe de « terminée » à « terminée », seul le numéro change.
    const ended = T.phase === 'done' && (prev.phase !== 'done' || T.n !== prev.n);
    const kind = dealerBj ? 'blackjack' : T.dealerTotal > 21 ? 'bust' : T.dealerTotal === 21 ? 'twentyone' : null;
    if (ended && kind) {
      // On laisse la dernière carte arriver (ou la carte cachée se retourner), puis le croupier fait sa tête.
      busted = host.can(kind);
      if (busted) setTimeout(() => host.face(kind), 550);
    }
    if (ended && T.me !== null && T.seats[T.me] && T.seats[T.me].net !== null) {
      const net = T.seats[T.me].net;
      if (!busted) SFX.play(net > 0 ? 'win' : net < 0 ? 'lose' : 'chips', 300);
    }
    if (ended) {
      // Les gains partent du croupier vers les gagnants ; les mises perdues vont au croupier.
      const house = $('[data-dealer]', root);
      T.seats.forEach((x, i) => {
        if (!x || x.net === null) return;
        if (x.net > 0) chipsFly(house, seats[i], x.net, 400 + i * 120);
        else if (x.net < 0) chipsFly(seats[i], house, -x.net, 400 + i * 120);
      });
      const d = T.dealerTotal;
      host.say(d === 21 && T.dealer.length === 2 ? 'dealerBj' : d > 21 ? 'dealerBust' : 'dealerScore', { n: d });
      return;
    }
    const bj = fresh.find((l) => l.startsWith('Blackjack pour '));
    if (bj) { host.say('blackjack', { name: bj.slice(15, -2) }); return; }
    const bust = fresh.find((l) => / saute avec /.test(l) && !l.startsWith('Le croupier'));
    if (bust) { host.say('bust', { name: bust.replace(/( \(main \d\))? saute avec.*$/, '') }); return; }
    if (T.n !== prev.n) { host.say('deal'); return; }
    if (T.phase === 'bet' && prev.phase !== 'bet') { host.say('open'); return; }
    if (T.phase === 'play' && T.turn !== null && T.turn !== prev.turn) host.say('turn', { name: name(T.turn) });
  };

  // Le formulaire de mise est fait une fois : le montant tapé reste d'une main à l'autre.
  const stake = el('input', { type: 'number', min: MIN, max: MAX, step: 1, value: Math.min(MAX, Math.max(MIN, 25)), inputMode: 'numeric', required: true });
  stake.setAttribute('aria-label', 'Mise');
  const betBtn = el('button', { className: 'btn primary', textContent: 'Miser' });
  const takeBack = el('button', { type: 'button', className: 'btn', textContent: 'Retirer ma mise', onclick: () => send({ do: 'bet', bet: 0 }) });
  const betNote = el('p', { className: 'muted' });
  const chipBtn = (v) => {
    const b = el('button', { type: 'button', className: 'chipbtn', title: `Ajouter ${v} à la mise`, onclick: () => { stake.value = Math.min(MAX, (+stake.value || 0) + v); SFX.play('chip'); } }, el('img', { src: `/assets/jetons/${v}.svg`, alt: '' }), el('b', { textContent: `+${v}` }));
    return b;
  };
  const betForm = el('form', { className: 'betbar', onsubmit: (e) => { e.preventDefault(); send({ do: 'bet', bet: stake.value }); } },
    el('label', { className: 'stakebox' }, 'Mise', stake),
    el('div', { className: 'actions' }, ...[5, 25, 100].map(chipBtn),
      el('button', { type: 'button', className: 'btn small', textContent: '×2', onclick: () => { stake.value = Math.min(MAX, (+stake.value || MIN) * 2); SFX.play('chip'); } }),
      el('button', { type: 'button', className: 'btn small', textContent: '÷2', onclick: () => { stake.value = Math.max(MIN, Math.floor((+stake.value || MIN) / 2)); SFX.play('chip'); } })),
    betBtn, takeBack);

  const statusText = () => {
    const me = T.me;
    if (T.phase === 'bet') return `Mises ouvertes : encore ${Math.max(0, Math.ceil((end - Date.now()) / 1000))} s.`;
    if (T.phase === 'play') return T.turn === me ? 'À toi de jouer.' : T.seats[T.turn] ? `${T.seats[T.turn].name} joue…` : 'Le croupier joue…';
    if (T.dealer.length) {
      const d = T.dealerTotal;
      const head = d === 21 && T.dealer.length === 2 ? 'Blackjack du croupier.' : d > 21 ? `Le croupier saute avec ${d}.` : `Le croupier fait ${d}.`;
      const mine = me !== null ? T.seats[me] : null;
      if (!mine || mine.net === null) return head;
      return `${head} ${mine.net > 0 ? `Tu gagnes ${fmt(mine.net)} jetons.` : mine.net < 0 ? `Tu perds ${fmt(-mine.net)} jetons.` : 'Ta mise t\'est rendue.'}`;
    }
    return T.seats.some(Boolean) ? 'Posez vos mises.' : 'En attente de joueurs.';
  };
  const tickClock = () => {
    if (!T) return;
    if (T.phase === 'bet') status.textContent = statusText();
    const bar = $('.ptimer span', root);
    if (bar && end) bar.style.width = `${Math.max(0, Math.min(100, (end - Date.now()) / TURN / 10))}%`;
  };

  const render = () => {
    const me = T.me, mine = me === null ? null : T.seats[me];
    const play = T.phase === 'play';
    seats.forEach((box, i) => {
      const s = T.seats[i];
      if (!s) {
        box.className = `bseat empty${me === null ? '' : ' free'}`;
        box.replaceChildren(me === null ? el('button', { type: 'button', className: 'btn small', textContent: 'S\'asseoir', onclick: () => send({ do: 'sit', seat: i }) }) : el('span', { className: 'muted', textContent: 'Place libre' }));
        return;
      }
      box.className = 'bseat';
      box.classList.toggle('me', i === me);
      box.classList.toggle('turn', play && T.turn === i);
      box.classList.toggle('winner', s.net > 0);
      const before = $$('.bhand .cards', box).map(shownCards);
      const hands = el('div', { className: 'bhands' }, ...s.hands.map((h, k) => {
        const cards = el('div', { className: 'cards' });
        dealInto(cards, h.cards, undefined, before[k]);
        const res = h.result ? el('span', { className: `tag ${h.paid > h.bet ? 'red' : ''}`, textContent: words[h.result] }) : '';
        return el('div', { className: `bhand${s.at === k ? ' on' : ''}` }, cards, el('p', { className: 'btotal' }, el('span', { className: 'total', textContent: h.result ? h.total[0] : total(h.total) }), h.doubled ? el('span', { className: 'muted', textContent: '×2' }) : '', res));
      }));
      const staked = s.hands.length ? s.hands.reduce((a, h) => a + h.bet, 0) : s.bet;
      box.replaceChildren(
        hands,
        keepFace(box, s),
        el('p', { className: 'pname' }, nameOf(s)),
        s.look && s.look.title ? el('p', { className: 'mtitle', textContent: s.look.title }) : '',
        s.net !== null && s.net !== undefined && !play && !s.bet ? el('p', { className: `pbet${s.net > 0 ? ' on' : ''}`, textContent: s.net > 0 ? `+${fmt(s.net)}` : s.net < 0 ? `−${fmt(-s.net)}` : 'Égalité' })
          : staked ? el('p', { className: 'pbet' }, pile(staked), `Mise ${fmt(staked)}`) : el('p', { className: 'pstack', textContent: T.phase === 'bet' || T.phase === 'idle' ? 'Pas de mise' : '' }),
        play && T.turn === i ? el('span', { className: 'ptimer' }, el('span')) : '',
      );
    });
    dealInto(dealer, T.dealer);
    dtotal.hidden = T.dealerTotal === null;
    dtotal.textContent = T.dealerTotal ?? '';
    status.textContent = statusText();
    $('[data-log]', root).replaceChildren(...T.log.slice().reverse().map((l) => el('li', { textContent: l })));
    document.title = T.can ? `À toi de jouer · ${title}` : title;

    // Commandes : refaites seulement quand elles changent, pour ne pas effacer une mise en cours de saisie.
    const key = JSON.stringify([T.phase, T.n, T.turn, T.can, me, mine && mine.bet]);
    if (key !== ctrlKey) {
      if (ctrlKey) hint.textContent = ''; // le message d'erreur ne vaut plus pour la suite
      ctrlKey = key;
      if (me === null) controls.replaceChildren();
      else if (T.can) {
        const label = { hit: ['Carte', 'C'], stand: ['Rester', 'R'], double: ['Doubler', 'D'], split: ['Séparer', 'S'] };
        controls.replaceChildren(el('div', { className: 'actions play' }, ...Object.entries(label).map(([d, [txt, k]]) => {
          const b = el('button', { type: 'button', className: `btn${d === 'hit' ? ' primary' : ''}`, onclick: () => send({ do: d }) }, `${txt} `, el('kbd', { textContent: k }));
          b.dataset.do = d;
          b.disabled = !(d in T.can);
          if (T.can[d]) b.title = `${fmt(T.can[d])} jetons de plus`;
          return b;
        })));
      } else if (play) {
        controls.replaceChildren(el('p', { className: 'muted', textContent: mine.hands.length ? '' : 'Main en cours : tu pourras miser pour la suivante.' }));
      } else {
        betBtn.textContent = mine.bet ? 'Changer ma mise' : 'Miser';
        takeBack.hidden = !mine.bet;
        betNote.textContent = mine.bet ? `Ta mise : ${fmt(mine.bet)} jetons.${T.phase === 'done' ? ' Elle sera jouée à la prochaine main.' : ''}` : T.phase === 'bet' ? 'Mise avant la fin du temps pour jouer cette main.' : '';
        controls.replaceChildren(betNote, betForm);
      }
    }

    if (mine) {
      const inHand = play && mine.hands.length > 0;
      mePanel.replaceChildren(el('div', { className: 'actions' },
        el('button', { type: 'button', className: 'btn', textContent: 'Quitter la table', onclick: () => { if (!inHand || confirm('Ta main sera jouée sans toi : tu resteras sur tes cartes. Quitter quand même ?')) send({ do: 'leave' }); } })),
        mine.bet && !play ? el('p', { className: 'muted', textContent: 'En partant avant la donne, ta mise t\'est rendue.' }) : '');
    } else mePanel.replaceChildren(el('p', { className: 'muted', textContent: T.seats.some((s) => !s) ? 'Choisis une place libre autour de la table.' : 'La table est pleine.' }));
  };

  addEventListener('keydown', (e) => {
    if (!T || !T.can || e.ctrlKey || e.altKey || e.metaKey || e.target.matches('input, textarea')) return;
    const b = $(`[data-do="${{ c: 'hit', r: 'stand', d: 'double', s: 'split' }[e.key.toLowerCase()]}"]`, controls);
    if (b && !b.disabled) { e.preventDefault(); b.click(); }
  });
  setInterval(tickClock, 250);
  repeat(async () => { if (!busy) apply(await api(URL_)); }, 1500);
})();

/* ---- Roulette à plusieurs ---- */
(() => {
  const root = $('#rltable');
  if (!root) return;
  const URL_ = `/api/casino/roulette/${root.dataset.id}`, MIN = +root.dataset.min, MAX = +root.dataset.max, SPIN = +root.dataset.spin, BET = +root.dataset.bet;
  const WHEEL = JSON.parse(root.dataset.wheel), RED = JSON.parse(root.dataset.red), LAPS = 8, me = root.dataset.me;
  const color = (n) => (n === 0 ? 'green' : RED.includes(n) ? 'red' : 'black');
  const names = { red: 'rouge', black: 'noir', green: 'vert' };
  const strip = $('[data-strip]', root), out = $('[data-outcome]', root), board = $('[data-board]', root), hint = $('[data-hint]', root), status = $('[data-status]', root);
  let T = null, shown = -1, end = 0, busy = false, bets = {}, sent = '[]', timer = 0, spun = -1, told = -1, at = WHEEL.length, rolling = Promise.resolve();

  const host = tableDealer(root);
  const scream = screamers(root, URL_, (r) => { shown = -1; apply(r); }, hint);
  hint.after(scream.bar);
  scream.bar.hidden = false; // tout le monde peut en lancer un, même sans miser
  const talk = tableChat(URL_, (r) => { shown = -1; apply(r); });

  const open = () => !!T && (T.phase === 'idle' || T.phase === 'bet');
  const key = (b) => JSON.stringify(Object.keys(b).sort().map((k) => [k, b[k]]));
  const sum = (b) => Object.values(b).reduce((a, v) => a + v, 0);
  // Même règle que le serveur, seulement pour éclairer les cases gagnantes.
  const wins = (bet, n) => {
    if (bet[0] === 'n') return +bet.slice(1) === n;
    if (n === 0) return false;
    const k = +bet[1];
    if (bet[0] === 'd') return Math.ceil(n / 12) === k;
    if (bet[0] === 'c' && k) return ((n - 1) % 3) + 1 === k;
    return { red: color(n) === 'red', black: color(n) === 'black', even: n % 2 === 0, odd: n % 2 === 1, low: n <= 18, high: n >= 19 }[bet];
  };

  /* Mes jetons sur le tapis, et où en est leur envoi. */
  const draw = () => {
    $$('.cell', board).forEach((c) => {
      const v = bets[c.dataset.bet] || 0;
      const s = $('.stake', c);
      s.hidden = !v;
      s.className = `stake v${chipFor(v)}`;
      s.replaceChildren(el('i', { textContent: v >= 10000 ? `${Math.round(v / 1000)}k` : v }));
    });
    const total = sum(bets);
    $('[data-total]', root).textContent = fmt(total);
    $('[data-sent]', root).textContent = !T ? '' : key(bets) === sent ? (total ? '· posée' : '') : total && total < MIN ? `· au moins ${fmt(MIN)} pour jouer` : '· envoi…';
    board.classList.toggle('locked', !open());
    $$('[data-clear], [data-double], [data-again]', root).forEach((b) => { b.disabled = !open(); });
    $('[data-again]', root).disabled = !open() || !T || !Object.keys(T.last).length;
  };
  /* Les mises partent toutes seules, regroupées, peu après le dernier clic. */
  const sendBets = async () => {
    timer = 0;
    if (busy) { timer = setTimeout(sendBets, 300); return; }
    const k = key(bets), total = sum(bets);
    if (k === sent || (total && total < MIN)) { draw(); return; }
    busy = true;
    try {
      const r = await api(URL_, { do: 'bet', bets: JSON.stringify(bets) });
      sent = k;
      hint.textContent = '';
      busy = false;
      shown = -1;
      apply(r);
    } catch (e) {
      busy = false;
      hint.textContent = e.message;
      if (T) { bets = { ...T.mine }; sent = key(bets); }
      draw();
    }
  };
  const push = () => { clearTimeout(timer); timer = setTimeout(sendBets, 450); draw(); };
  const change = (fn) => {
    if (!open()) { hint.textContent = 'Rien ne va plus : attends le prochain tour.'; return; }
    const next = fn({ ...bets });
    if (sum(next) > MAX) { hint.textContent = `Mise totale de ${fmt(MAX)} jetons au plus à cette table.`; return; }
    if (Object.keys(next).length > 60) { hint.textContent = 'Pas plus de 60 cases à la fois.'; return; }
    hint.textContent = '';
    bets = next;
    push();
  };
  const chip = () => +$('input[name=chip]:checked', root).value;
  board.addEventListener('click', (e) => {
    const c = e.target.closest('.cell');
    if (!c) return;
    change((b) => { b[c.dataset.bet] = (b[c.dataset.bet] || 0) + chip(); return b; });
    if (open()) SFX.play('chip');
  });
  const remove = (c) => { if (c) change((b) => { delete b[c.dataset.bet]; return b; }); };
  board.addEventListener('contextmenu', (e) => { const c = e.target.closest('.cell'); if (c) { e.preventDefault(); remove(c); } });
  let press;
  board.addEventListener('touchstart', (e) => { const c = e.target.closest('.cell'); press = setTimeout(() => { remove(c); press = 'done'; }, 550); }, { passive: true });
  board.addEventListener('touchend', (e) => { if (press === 'done') e.preventDefault(); clearTimeout(press); press = null; });
  board.addEventListener('touchmove', () => { clearTimeout(press); press = null; }, { passive: true });
  $('[data-clear]', root).onclick = () => { if (Object.keys(bets).length) SFX.play('fold'); change(() => ({})); };
  $('[data-double]', root).onclick = () => { change((b) => { Object.keys(b).forEach((k) => { b[k] *= 2; }); return b; }); };
  $('[data-again]', root).onclick = () => { change(() => ({ ...T.last })); SFX.play('bet'); };
  $$('input[name=chip]', root).forEach((i) => i.addEventListener('change', () => SFX.play('chip')));

  /* Le ruban : la roue déroulée plusieurs fois, qui défile jusqu'au numéro sorti. */
  strip.replaceChildren(...Array.from({ length: WHEEL.length * LAPS }, (_, i) => el('span', { className: color(WHEEL[i % WHEEL.length]), textContent: WHEEL[i % WHEEL.length] })));
  const place = (i, ms) => {
    const tile = strip.children[0].offsetWidth;
    strip.style.transition = ms ? `transform ${ms}ms cubic-bezier(.12,.62,.2,1)` : 'none';
    strip.style.transform = `translateX(${strip.parentNode.clientWidth / 2 - (i + 0.5) * tile}px)`;
    at = i;
  };
  addEventListener('resize', () => place(at, 0));
  /** La bille part : le ruban tourne pendant le temps qui reste avant les résultats. */
  const roll = (n) => {
    const ms = Math.min(SPIN, T.left) * 1000 - 250;
    const rest = WHEEL.length + WHEEL.indexOf(n);
    if (calm.matches || ms < 1200) { place(rest, 0); return Promise.resolve(); }
    const from = at % WHEEL.length, target = WHEEL.length * (LAPS - 2) + WHEEL.indexOf(n);
    SFX.spin(target - from, ms);
    SFX.play('ball', ms - 50);
    place(from, 0);
    strip.getBoundingClientRect(); // applique la position de départ avant l'animation
    place(target, ms);
    return new Promise((ok) => setTimeout(() => { place(rest, 0); ok(); }, ms + 80));
  };
  /** Les résultats du tour, une fois la bille arrêtée. */
  const reveal = async (round) => {
    await rolling;
    if (told === round || !T || T.round !== round || T.n === null) return;
    told = round;
    const n = T.n, c = color(n);
    $$('.cell', board).forEach((x) => x.classList.toggle('hit', wins(x.dataset.bet, n)));
    const mine = T.res;
    const line = [el('strong', { className: `num ${c}`, textContent: n }), ` ${names[c]}. `];
    if (mine) {
      const net = mine.win - mine.bet;
      line.push(mine.win ? `Tu récupères ${fmt(mine.win)} jetons (${net >= 0 ? '+' : '−'}${fmt(Math.abs(net))}).` : `Perdu : −${fmt(mine.bet)}.`);
      SFX.play(net > 0 ? 'win' : net < 0 ? 'lose' : 'chips', 150);
      if (net > 0) setTimeout(() => host.say('win', { name: me, n: fmt(net) }), 2200);
    }
    out.replaceChildren(...line);
    host.say(n === 0 ? 'zero' : 'number', { n, color: names[c] });
  };

  const tick = () => {
    if (!T) return;
    const left = Math.max(0, (end - Date.now()) / 1000);
    status.textContent = {
      idle: 'Faites vos jeux : la bille part ' + BET + ' secondes après la première mise.',
      bet: `Faites vos jeux… ${Math.ceil(left)} s`,
      spin: 'Rien ne va plus.',
      done: `Prochain tour dans ${Math.ceil(left)} s.`,
    }[T.phase];
    const bar = $('.rltimer span', root);
    bar.style.width = T.phase === 'bet' ? `${Math.max(0, Math.min(100, (left / BET) * 100))}%` : '0%';
  };
  const render = () => {
    $('[data-players]', root).replaceChildren(...(T.players.length ? T.players.map((p) => {
      const res = p.win === null ? '' : p.win - p.bet > 0 ? el('span', { className: 'tag', textContent: `+${fmt(p.win - p.bet)}` }) : el('span', { className: 'tag red', textContent: `−${fmt(p.bet - p.win)}` });
      return el('li', { className: p.name === me ? 'me' : '' }, el('strong', { textContent: p.name }), ` mise ${fmt(p.bet)} `, res);
    }) : [el('li', { className: 'muted', textContent: T.here.length ? `Ici : ${T.here.join(', ')}. Personne n'a encore misé.` : 'Personne n\'a encore misé.' })]));
    $('[data-history]', root).replaceChildren(...T.hist.map((n) => el('li', { className: color(n), textContent: n })));
    $('[data-log]', root).replaceChildren(...T.log.slice().reverse().map((l) => el('li', { textContent: l })));
    if (T.phase === 'bet' || T.phase === 'idle') {
      if (T.phase === 'bet' || !out.textContent) out.textContent = T.mineTotal ? `Ta mise : ${fmt(T.mineTotal)} jetons.` : 'Pose tes jetons sur le tapis.';
      if (T.phase === 'bet') $$('.cell.hit', board).forEach((x) => x.classList.remove('hit'));
    }
    draw();
  };
  /** Ce que le croupier dit et fait, d'après ce qui vient de changer à la table. */
  const react = (prev) => {
    if (T.phase === 'spin' && spun !== T.round) {
      spun = T.round;
      if (prev) { host.deal(); host.say('spin'); }
      out.textContent = 'La bille tourne…';
      rolling = roll(T.n);
    }
    if (T.phase === 'done' && told !== T.round) {
      if (spun !== T.round) { spun = T.round; place(WHEEL.length + WHEEL.indexOf(T.n), 0); }
      reveal(T.round);
    }
    if (!prev) { host.say('hello', { name: me }); if (T.hist.length && T.phase !== 'spin') place(WHEEL.length + WHEEL.indexOf(T.hist[0]), 0); return; }
    if (T.phase === 'bet' && prev.phase !== 'bet') host.say('open');
    newLines(prev, T.log).forEach((l, i) => { if (/ mise \d/.test(l) && !l.startsWith(`${me} `)) SFX.play('bet', i * 200); });
  };
  const apply = (r) => {
    talk.update(r.chat);
    setPurse(r.purse);
    const prev = T;
    T = r.table;
    end = Date.now() + T.left * 1000;
    // Rien en attente d'envoi : le tapis montre ce que la table a vraiment (il se vide à la fin du tour).
    if (!timer && !busy) { bets = { ...T.mine }; sent = key(bets); }
    if (T.v !== shown) { shown = T.v; render(); react(prev); }
    scream.check(T);
    tick();
  };
  place(at, 0);
  setInterval(tick, 250);
  repeat(async () => { if (!busy) apply(await api(URL_)); }, 1500);
})();

/* ---- Le Mur : toute la table grimpe, il faut descendre avant qu'il tombe ---- */
(() => {
  const root = $('#murtable');
  if (!root) return;
  const URL_ = `/api/casino/mur/${root.dataset.id}`, MIN = +root.dataset.min, MAX = +root.dataset.max, RATE = +root.dataset.rate, BET = +root.dataset.bet, me = root.dataset.me;
  const wall = $('[data-wall]', root), canvas = $('[data-canvas]', root), big = $('[data-x]', root), msg = $('[data-msg]', root);
  const form = $('[data-form]', root), hint = $('[data-hint]', root), status = $('[data-status]', root);
  const cashBtn = $('[data-cash]', root), placeBtn = $('[data-place]', root), takeBtn = $('[data-take]', root), againBtn = $('[data-again]', root);
  const g = canvas.getContext('2d');
  // base : l'instant (horloge de la page) où la montée en cours a commencé, d'après le temps écoulé que donne le serveur.
  let T = null, shown = -1, end = 0, busy = false, base = 0, climbed = -1, fell = -1, whole = 1, anim = 0, filled = false;

  const host = tableDealer(root);
  const scream = screamers(root, URL_, (r) => { shown = -1; apply(r); }, hint);
  hint.after(scream.bar);
  scream.bar.hidden = false; // tout le monde peut en lancer un, même sans miser
  const talk = tableChat(URL_, (r) => { shown = -1; apply(r); });

  const fx = (m) => `×${(m / 100).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  const at = (s) => Math.floor(100 * Math.exp(RATE * Math.max(0, s)) + 1e-9); // même calcul que le serveur
  const timeOf = (m) => Math.log(m / 100) / RATE;
  const level = (m) => (m >= 1000 ? 'gold' : m >= 200 ? 'good' : 'low');
  const elapsed = () => Math.max(0, (performance.now() - base) / 1000);
  const open = () => !!T && (T.phase === 'idle' || T.phase === 'bet');
  /** La hauteur que montre la page en ce moment. */
  const height = () => (!T ? 100 : T.phase === 'climb' ? at(elapsed()) : T.phase === 'fall' ? T.x : 100);

  /* Le Mur : des blocs de glace qui défilent vers le bas pendant qu'on monte, la courbe de la montée, et le loup au bout. */
  const paint = () => {
    const w = canvas.clientWidth, h = canvas.clientHeight, dpr = devicePixelRatio || 1;
    if (!w || !h) return;
    if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) { canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr); }
    g.setTransform(dpr, 0, 0, dpr, 0, 0);
    g.clearRect(0, 0, w, h);
    const m = height(), fallen = !!T && T.phase === 'fall', t = !T || T.phase === 'idle' || T.phase === 'bet' ? 0 : timeOf(m);
    // Les blocs de glace
    const bh = 28, bw = 70, shift = (Math.log(m / 100) * 160) % (2 * bh);
    g.strokeStyle = 'rgba(200,230,255,.09)';
    g.lineWidth = 1;
    for (let y = shift - 2 * bh, k = 0; y < h; y += bh, k++) {
      g.beginPath(); g.moveTo(0, y + 0.5); g.lineTo(w, y + 0.5);
      for (let x = (k % 2) * (bw / 2); x < w; x += bw) { g.moveTo(x + 0.5, y); g.lineTo(x + 0.5, y + bh); }
      g.stroke();
    }
    if (!T || t <= 0 && !fallen) return;
    // Repères : l'échelle s'élargit avec la montée.
    const pad = 28, xmax = Math.max(10, t * 1.15), ymax = Math.max(2, (m / 100) * 1.2);
    const X = (s) => pad + (s / xmax) * (w - 2 * pad), Y = (v) => h - pad - ((v - 1) / (ymax - 1)) * (h - 2 * pad);
    const step = [0.5, 1, 2, 5, 10, 20, 50, 100, 200, 500].find((s) => (ymax - 1) / s <= 4) || 1000;
    g.font = '600 11px system-ui, sans-serif';
    g.fillStyle = 'rgba(220,238,255,.55)';
    g.strokeStyle = 'rgba(220,238,255,.14)';
    g.setLineDash([4, 6]);
    for (let v = 1 + step; v < ymax; v += step) {
      g.beginPath(); g.moveTo(pad, Y(v)); g.lineTo(w - 8, Y(v)); g.stroke();
      g.fillText(`×${v.toLocaleString('fr-FR')}`, 4, Y(v) - 4);
    }
    g.setLineDash([]);
    // La courbe, et ce qu'il y a dessous
    const color = fallen ? '#ff6b62' : '#e3b960', n = 90;
    g.beginPath();
    for (let i = 0; i <= n; i++) { const s = (t * i) / n; g[i ? 'lineTo' : 'moveTo'](X(s), Y(Math.exp(RATE * s))); }
    const tipX = X(t), tipY = Y(m / 100);
    g.lineWidth = 4;
    g.strokeStyle = color;
    g.shadowColor = color;
    g.shadowBlur = 12;
    g.stroke();
    g.shadowBlur = 0;
    g.lineTo(tipX, h - pad); g.lineTo(X(0), h - pad); g.closePath();
    const fill = g.createLinearGradient(0, tipY, 0, h - pad);
    fill.addColorStop(0, fallen ? 'rgba(255,107,98,.28)' : 'rgba(227,185,96,.28)');
    fill.addColorStop(1, 'rgba(0,0,0,0)');
    g.fillStyle = fill;
    g.fill();
    // Ceux qui sont descendus : un point là où ils ont lâché
    g.font = '600 12px system-ui, sans-serif';
    T.players.forEach((p) => {
      if (p.out === null || timeOf(p.out) > t + 0.01) return;
      const px = X(timeOf(p.out)), py = Y(p.out / 100);
      g.fillStyle = p.name === me ? '#9fe0b8' : '#eaf6ff';
      g.beginPath(); g.arc(px, py, 4.5, 0, Math.PI * 2); g.fill();
      g.fillText(p.name, Math.min(px + 7, w - g.measureText(p.name).width - 4), py + 16);
    });
    // Le loup au bout de la courbe ; quand le Mur tombe, la glace se fend autour de lui.
    if (fallen) {
      g.strokeStyle = 'rgba(255,220,215,.85)';
      g.lineWidth = 2;
      [[-1, -0.6], [1, -0.9], [0.8, 0.7], [-0.7, 0.9], [0.1, -1]].forEach(([dx, dy], i) => {
        g.beginPath(); g.moveTo(tipX, tipY);
        let x = tipX, y = tipY;
        for (let k = 1; k <= 3; k++) { x += dx * 14 + (k % 2 ? 6 : -6) * (i % 2 ? 1 : -1); y += dy * 14; g.lineTo(x, y); }
        g.stroke();
      });
    }
    g.font = '26px system-ui, "Segoe UI Emoji", "Apple Color Emoji", sans-serif';
    g.textAlign = 'center';
    g.textBaseline = 'middle';
    g.fillText(fallen ? '💥' : '🐺', tipX, tipY - (fallen ? 0 : 6));
    g.textAlign = 'start';
    g.textBaseline = 'alphabetic';
  };

  /* Le chiffre en grand, le bouton pour descendre, le texte sous le chiffre. Refait à chaque image pendant la montée. */
  const frame = () => {
    if (!T) return;
    const m = height();
    big.textContent = fx(m);
    big.className = `murx ${T.phase === 'fall' ? 'fell' : T.phase === 'climb' ? level(m) : 'wait'}`;
    if (T.phase === 'climb') {
      if (Math.floor(m / 100) > whole) { whole = Math.floor(m / 100); SFX.play('pop'); }
      const mine = T.mine;
      if (mine && mine.out === null && !cashBtn.disabled) cashBtn.textContent = `Descendre · ${fmt(Math.floor((mine.bet * m) / 100))} jetons`;
    }
    paint();
  };
  const loopFrames = () => {
    cancelAnimationFrame(anim);
    if (!T || T.phase !== 'climb') { frame(); return; }
    const step = () => { frame(); if (T.phase === 'climb') anim = requestAnimationFrame(step); };
    anim = requestAnimationFrame(step);
  };
  addEventListener('resize', () => paint());

  /* Les mises */
  const autoOf = () => {
    const raw = form.auto.value.trim().replace(/^[×x]\s*/i, '').replace(',', '.');
    if (!raw) return 0;
    const v = Number(raw);
    return Number.isFinite(v) ? Math.round(v * 100) : NaN;
  };
  const send = async (data) => {
    if (busy) return;
    busy = true;
    try {
      const r = await api(URL_, data);
      hint.textContent = '';
      shown = -1;
      busy = false;
      apply(r);
    } catch (e) {
      busy = false;
      hint.textContent = e.message;
      cashBtn.disabled = false;
      draw();
    }
  };
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const bet = +form.bet.value, auto = autoOf();
    if (!(bet >= MIN && bet <= MAX)) { hint.textContent = `Ta mise doit être entre ${fmt(MIN)} et ${fmt(MAX)} jetons.`; return; }
    if (Number.isNaN(auto) || (auto && auto < 101)) { hint.textContent = 'Descendre tout seul : à partir de ×1,01 (par exemple 1,2 ou 2). À ×1 pile, tu récupérerais juste ta mise. Laisse vide pour descendre à la main.'; return; }
    SFX.play('bet');
    send({ do: 'bet', bet, auto });
  });
  takeBtn.onclick = () => { SFX.play('fold'); send({ do: 'bet', bet: 0 }); };
  againBtn.onclick = () => {
    if (!T || !T.last) return;
    form.bet.value = T.last.bet;
    form.auto.value = T.last.auto ? (T.last.auto / 100).toLocaleString('fr-FR') : '';
    form.requestSubmit();
  };
  const cash = () => {
    if (cashBtn.hidden || cashBtn.disabled) return;
    cashBtn.disabled = true;
    cashBtn.textContent = 'Je descends…';
    send({ do: 'cash' });
  };
  cashBtn.onclick = cash;
  // Espace : descendre, sauf quand on tape quelque chose.
  document.addEventListener('keydown', (e) => {
    if (e.code !== 'Space' || e.repeat || e.target.closest('input, textarea, select, [contenteditable]') || cashBtn.hidden) return;
    e.preventDefault();
    cash();
  });

  /** Ce qu'on peut faire maintenant : miser, changer, retirer, descendre. */
  const draw = () => {
    const can = open(), mine = T && T.mine;
    [form.bet, form.auto, placeBtn].forEach((x) => { x.disabled = !can || busy; });
    placeBtn.textContent = mine && can ? 'Changer ma mise' : 'Miser';
    takeBtn.hidden = !(can && mine);
    againBtn.hidden = !(can && !mine && T && T.last);
    const climbing = !!T && T.phase === 'climb' && !!mine && mine.out === null;
    cashBtn.hidden = !climbing;
    if (!climbing) cashBtn.disabled = false;
  };

  const tick = () => {
    if (!T) return;
    const left = Math.max(0, (end - Date.now()) / 1000), mine = T.mine;
    status.textContent = {
      idle: `Mise pour lancer la montée : on part ${BET} secondes après la première mise.`,
      bet: left > 0 ? `Mises ouvertes… départ dans ${Math.ceil(left)} s` : 'C\'est parti…',
      climb: mine ? (mine.out === null ? 'Tu grimpes. Descends avant qu\'il tombe !' : `Tu es descendu à ${fx(mine.out)}.`) : 'Ça grimpe…',
      fall: `Prochaine montée dans ${Math.ceil(left)} s.`,
    }[T.phase];
    msg.textContent = {
      idle: 'Personne n\'est encore accroché.',
      bet: left > 0 ? `Départ dans ${Math.ceil(left)} s` : 'C\'est parti…',
      climb: '',
      fall: T.x === 100 ? 'Le Mur tombe d\'entrée !' : 'Le Mur est tombé !',
    }[T.phase];
    $('.rltimer span', root).style.width = T.phase === 'bet' ? `${Math.max(0, Math.min(100, (left / BET) * 100))}%` : '0%';
  };

  const render = () => {
    $('[data-players]', root).replaceChildren(...(T.players.length ? T.players.map((p) => {
      const tag = p.out !== null ? el('span', { className: 'tag', textContent: `${fx(p.out)} · +${fmt(p.win - p.bet)}` })
        : T.phase === 'fall' ? el('span', { className: 'tag red', textContent: `tombé · −${fmt(p.bet)}` })
          : el('span', { className: 'muted', textContent: T.phase === 'climb' ? 'accroché…' : '' });
      return el('li', { className: p.name === me ? 'me' : '' }, el('strong', { textContent: p.name }), ` mise ${fmt(p.bet)} `, tag);
    }) : [el('li', { className: 'muted', textContent: T.here.length ? `Ici : ${T.here.join(', ')}. Personne n'a encore misé.` : 'Personne n\'a encore misé.' })]));
    $('[data-history]', root).replaceChildren(...T.hist.map((x) => el('li', { className: level(x), textContent: fx(x) })));
    $('[data-log]', root).replaceChildren(...T.log.slice().reverse().map((l) => el('li', { textContent: l })));
    draw();
  };

  /** Ce que la page dit et joue, d'après ce qui vient de changer à la table. */
  const react = (prev) => {
    if (T.phase === 'climb' && climbed !== T.round) {
      climbed = T.round;
      whole = Math.max(1, Math.floor(height() / 100));
      if (prev) { host.say('climb'); SFX.play('pop'); }
    }
    if (T.phase === 'fall' && fell !== T.round) {
      fell = T.round;
      if (prev) {
        SFX.play('crack');
        if (!calm.matches) { wall.classList.remove('shake'); void wall.offsetWidth; wall.classList.add('shake'); }
        host.say(T.x === 100 ? 'early' : T.x >= 1000 ? 'high' : 'fall', { x: fx(T.x) });
        if (T.mine && T.mine.out === null) { SFX.play('lose', 500); hint.textContent = `Le Mur t'emporte : −${fmt(T.mine.bet)}.`; }
      }
    }
    if (!prev) { host.say('hello', { name: me }); return; }
    // Je viens de descendre (à la main, ou tout seul à ma hauteur).
    if (prev.mine && prev.mine.out === null && T.mine && T.mine.out !== null) {
      const net = T.mine.win - T.mine.bet;
      SFX.play('win');
      hint.textContent = `Tu descends à ${fx(T.mine.out)} : ${fmt(T.mine.win)} jetons (+${fmt(net)}).`;
      setTimeout(() => host.say('win', { name: me, n: fmt(net) }), 600);
    }
    if (T.phase === 'bet' && prev.phase !== 'bet') host.say('open');
    newLines(prev, T.log).forEach((l, i) => {
      if (l.startsWith(`${me} `)) return;
      if (/ mise \d/.test(l)) SFX.play('bet', i * 200);
      else if (/ descend à /.test(l)) SFX.play('chips', i * 150);
    });
  };

  const apply = (r) => {
    talk.update(r.chat);
    setPurse(r.purse);
    const prev = T;
    T = r.table;
    end = Date.now() + T.left * 1000;
    if (T.phase === 'climb') {
      // Le serveur dit depuis combien de temps on grimpe. La page reste plutôt en retard (le temps que la réponse arrive) :
      // on ne la recale qu'en avant, pour que le chiffre ne redescende jamais.
      const b = performance.now() - T.el * 1000;
      if (climbed !== T.round || b < base - 60) base = b;
    }
    if (!filled) {
      filled = true;
      const pick = T.mine || T.last;
      if (pick) { form.bet.value = pick.bet; form.auto.value = pick.auto ? (pick.auto / 100).toLocaleString('fr-FR') : ''; }
    }
    if (T.v !== shown) { shown = T.v; render(); react(prev); loopFrames(); }
    else if (!prev || prev.phase !== T.phase) loopFrames();
    scream.check(T);
    tick();
  };

  /* On regarde la table souvent pendant la montée (pour voir la chute vite) et juste avant le départ ; moins le reste du temps. */
  const poll = async () => {
    try { if (!busy) apply(await api(URL_)); } catch (e) { console.warn(e.message); }
    const soon = T && T.phase === 'bet' && end - Date.now() < 1500;
    setTimeout(poll, document.hidden ? 15000 : T && (T.phase === 'climb' || soon) ? 350 : 1200);
  };
  setInterval(tick, 250);
  poll();
})();

/* ---- Roue du jour (page Casino) : le serveur tire la case, la roue tourne jusqu'à elle ---- */
(() => {
  const box = $('section.wheel[data-wheel]'); // pas les roulettes, qui portent aussi data-wheel
  if (!box) return;
  const disc = $('[data-wheel-disc]', box), text = $('[data-wheel-text]', box), next = $('[data-wheel-next]', box);
  const wait = $('[data-wheel-wait]', box), btn = $('[data-wheel-spin]', box);
  const n = $$('.wseg', disc).length, step = 360 / n, MS = 5200;
  const end = Date.now() + +box.dataset.next * 1000; // minuit, compté par le serveur
  const countdown = () => {
    const s = Math.max(0, Math.round((end - Date.now()) / 1000));
    if (!s) { location.reload(); return; } // nouveau jour, nouvelle roue
    wait.textContent = `${Math.floor(s / 3600)} h ${String(Math.floor(s % 3600 / 60)).padStart(2, '0')} min`;
    setTimeout(countdown, 1000 - (Date.now() % 1000) + 20);
  };
  if (!btn) { countdown(); return; }
  btn.onclick = async () => {
    btn.disabled = true;
    text.classList.remove('err');
    let r;
    try { r = await api('/api/casino/roue', {}); } catch (err) {
      text.classList.add('err');
      text.textContent = err.message;
      setTimeout(() => location.reload(), 2500);
      return;
    }
    // Six tours, puis la case gagnante sous l'aiguille, pas toujours pile au milieu.
    const turn = 360 * 6 - r.seg * step + (Math.random() - 0.5) * step * 0.7;
    const fast = calm.matches;
    disc.style.transition = fast ? 'none' : `transform ${MS}ms cubic-bezier(.15, .65, .1, 1)`;
    disc.style.transform = `rotate(${turn}deg)`;
    if (!fast) SFX.spin(Math.round(turn / step), MS);
    setTimeout(() => {
      $(`.wseg[data-i="${r.seg}"]`, disc).classList.add('won');
      text.replaceChildren('La roue t\'a donné ', el('strong', { textContent: `+${fmt(r.gain)}` }), ' jetons !');
      text.classList.add('won');
      setPurse(r.chips);
      SFX.play('win');
      btn.hidden = true;
      next.hidden = false;
      countdown();
    }, fast ? 0 : MS + 100);
  };
})();

/* ---- Tables actives (page Casino) : le serveur rend la liste, la page la remplace quand elle change ---- */
(() => {
  const box = $('[data-live-tables]');
  if (!box) return;
  let shown = box.innerHTML;
  setTimeout(() => repeat(async () => {
    const { html } = await api('/api/casino/tables');
    if (html !== shown) { shown = html; box.innerHTML = html; }
  }, 5000), 5000);
})();

/* ---- Plinko : le serveur tire le chemin de chaque bille, la page la fait rebondir de clou en clou jusqu'à sa case ---- */
(() => {
  const root = $('#plinko');
  if (!root) return;
  const RISKS = JSON.parse(root.dataset.risks), ROWS = +root.dataset.rows, MIN = +root.dataset.min, MAX = +root.dataset.max;
  const canvas = $('[data-board]', root), g = canvas.getContext('2d'), slots = $('[data-slots]', root), board = $('.plboard', root);
  const out = $('[data-outcome]', root), drop = $('[data-drop]', root), hist = $('[data-history]', root), bet = $('input[name=bet]', root);
  const tier = (x) => (x >= 2000 ? 'top' : x >= 300 ? 'high' : x >= 100 ? 'mid' : 'low');
  const xfmt = (x) => `×${(x / 100).toLocaleString('fr-FR', { maximumFractionDigits: 2 })}`;
  const risk = () => $('input[name=risk]:checked', root).value;
  const count = () => +$('input[name=balls]:checked', root).value;

  // Le plateau, en « pas » (l'écart entre deux clous) : la rangée r a r + 3 clous, la dernière en a ROWS + 2, et les
  // ROWS + 1 cases tombent entre eux. La liste des cases, sous le canvas, est calée sur les mêmes pas (voir app.css).
  const W = ROWS + 2, TOP = 1.1, GAP = 0.8, H = TOP + (ROWS - 1) * GAP + 1, PEG = 0.1, BALL = 0.27, MID = W / 2;
  const pegs = [];
  for (let r = 0; r < ROWS; r++) for (let j = 0; j < r + 3; j++) pegs.push({ r, j, x: MID + j - 1 - r / 2, y: TOP + r * GAP, lit: 0 });
  const pegAt = (r, j) => pegs[(r * (r + 5)) / 2 + j]; // rangées précédentes : 3 + 4 + … + (r + 2) clous
  root.style.setProperty('--n', ROWS + 1);
  canvas.style.aspectRatio = `${W} / ${H}`;
  let unit = 1, dpr = 1;
  const size = () => {
    dpr = Math.min(2, devicePixelRatio || 1);
    unit = canvas.clientWidth / W;
    canvas.width = Math.round(canvas.clientWidth * dpr);
    canvas.height = Math.round((canvas.clientWidth * H / W) * dpr);
  };
  size();
  addEventListener('resize', () => { size(); if (!running) paint(performance.now()); });

  const coin = new Image();
  coin.src = '/assets/jetons/or.svg';
  // Quelques flocons qui tombent doucement derrière les clous.
  const flakes = calm.matches ? [] : Array.from({ length: 46 }, () => ({ x: Math.random() * W, y: Math.random() * H, r: 0.03 + Math.random() * 0.06, v: 0.25 + Math.random() * 0.45, p: Math.random() * 6.3 }));

  const falling = [];
  let running = false, last = 0, lastPeg = 0;
  /**
   * Les étapes d'une bille : elle tombe sur le clou du milieu de la première rangée, puis à chaque rangée rebondit d'un
   * demi-pas à gauche (0) ou à droite (1), comme le chemin donné par le serveur, et finit dans sa case sous le plateau.
   */
  const route = (path) => {
    const pts = [{ x: MID + (Math.random() - 0.5) * 0.08, y: -BALL, hop: 0, peg: null }];
    let k = 0;
    path.forEach((right, r) => {
      const peg = pegAt(r, k + 1);
      pts.push({ x: peg.x + (Math.random() - 0.5) * 0.12, y: peg.y - PEG - BALL, hop: r ? 0.8 : 0, peg });
      k += right;
    });
    pts.push({ x: k + 1, y: H + BALL * 1.5, hop: 0.8, peg: null });
    return pts;
  };
  const STEP = 170; // millisecondes d'un clou au suivant
  const launch = (b, delay, done) => {
    if (calm.matches) { done(); return; }
    falling.push({ pts: route(b.path), t0: performance.now() + delay, at: 0, trail: [], done });
    if (!running) { running = true; last = performance.now(); requestAnimationFrame(frame); }
  };
  const where = (f, now) => {
    const e = (now - f.t0) / STEP;
    const i = Math.min(f.pts.length - 2, Math.max(0, Math.floor(e))), t = Math.max(0, Math.min(1, e - i));
    const a = f.pts[i], z = f.pts[i + 1], dy = z.y - a.y;
    // Petit saut après le clou puis chute : y = y0 − b·t + (dy + b)·t².
    return { i, e, x: a.x + (z.x - a.x) * t, y: a.y - z.hop * t + (dy + z.hop) * t * t };
  };

  const paint = (now) => {
    g.setTransform(unit * dpr, 0, 0, unit * dpr, 0, 0);
    g.clearRect(0, 0, W, H);
    g.fillStyle = '#ffffff';
    flakes.forEach((f) => {
      g.globalAlpha = 0.18 + f.r * 4;
      g.beginPath();
      g.arc(f.x + Math.sin(now / 1400 + f.p) * 0.25, f.y, f.r, 0, 7);
      g.fill();
    });
    g.globalAlpha = 1;
    pegs.forEach((p) => {
      const glow = Math.max(0, 1 - (now - p.lit) / 380);
      g.shadowColor = glow ? '#e3b960' : '#8fc4e6';
      g.shadowBlur = (6 + glow * 16) * unit * dpr / 20;
      g.fillStyle = glow ? `rgb(${233 + 10 * glow}, ${237 - 20 * glow}, ${240 - 90 * glow})` : '#d9ecf8';
      g.beginPath();
      g.arc(p.x, p.y, PEG * (1 + glow * 0.5), 0, 7);
      g.fill();
    });
    g.shadowBlur = 0;
    falling.forEach((f) => {
      if (now < f.t0) return;
      f.trail.forEach((q, n) => {
        g.globalAlpha = (n / f.trail.length) * 0.22;
        g.fillStyle = '#bfe3ff';
        g.beginPath();
        g.arc(q.x, q.y, BALL * (0.4 + (0.5 * n) / f.trail.length), 0, 7);
        g.fill();
      });
      g.globalAlpha = 1;
      const { x, y } = f.now;
      g.shadowColor = '#000c';
      g.shadowBlur = 6 * unit * dpr / 20;
      if (coin.complete && coin.naturalWidth) g.drawImage(coin, x - BALL, y - BALL, BALL * 2, BALL * 2);
      else { g.fillStyle = '#e3b960'; g.beginPath(); g.arc(x, y, BALL, 0, 7); g.fill(); }
      g.shadowBlur = 0;
    });
  };
  const frame = (now) => {
    const dt = Math.min(0.05, (now - last) / 1000);
    last = now;
    flakes.forEach((f) => { f.y += f.v * dt; if (f.y > H + 0.2) { f.y = -0.2; f.x = Math.random() * W; } });
    for (const f of [...falling]) {
      if (now < f.t0) continue;
      const p = where(f, now);
      // Chaque clou passé s'allume et sonne (pas plus d'un son tous les 25 ms, sinon dix billes font un vacarme).
      while (f.at < Math.min(p.i + 1, f.pts.length - 1)) {
        const peg = f.pts[f.at].peg;
        if (peg) {
          peg.lit = now;
          if (now - lastPeg > 25) { SFX.play('peg', 0, peg.r % 6); lastPeg = now; }
        }
        f.at++;
      }
      f.now = p;
      f.trail.push({ x: p.x, y: p.y });
      if (f.trail.length > 7) f.trail.shift();
      if (p.e >= f.pts.length - 1) { falling.splice(falling.indexOf(f), 1); f.done(); }
    }
    paint(now);
    if (falling.length || flakes.length) requestAnimationFrame(frame);
    else running = false;
  };
  if (flakes.length) { running = true; last = performance.now(); requestAnimationFrame(frame); } else paint(0);

  // Les cases du risque choisi.
  const showSlots = () => {
    RISKS[risk()].x.forEach((x, i) => { const li = slots.children[i]; li.className = tier(x); li.textContent = xfmt(x); });
  };

  // Le solde affiché suit les billes : la mise part tout de suite, le gain arrive quand la bille tombe dans sa case.
  let server = null, pending = 0, inAir = 0, busy = false;
  const lockRisk = () => $$('input[name=risk]', root).forEach((i) => { i.disabled = inAir > 0; });
  const replay = (n, cls) => { n.classList.remove(cls); void n.offsetWidth; n.classList.add(cls); };
  const landed = (b, shot) => {
    const li = slots.children[b.slot];
    replay(li, 'hit');
    SFX.play(b.x >= 300 ? 'win' : b.x >= 100 ? 'pop' : 'chip');
    if (b.win > shot.each && !calm.matches) {
      const pop = el('span', { className: 'plpop', textContent: `+${fmt(b.win)}` });
      pop.style.left = `${li.offsetLeft + li.offsetWidth / 2}px`;
      board.append(pop);
      setTimeout(() => pop.remove(), 1500);
    }
    hist.prepend(el('li', { className: tier(b.x), textContent: xfmt(b.x) }));
    while (hist.children.length > 16) hist.lastChild.remove();
    pending -= b.win;
    setPurse(server - pending);
    if (--shot.left) return;
    inAir -= shot.n;
    lockRisk();
    const net = shot.win - shot.bet;
    out.className = `outcome ${net > 0 ? 'good' : net < 0 ? 'bad' : ''}`;
    const what = shot.n > 1 ? `${shot.n} billes : ` : `${xfmt(shot.balls[0].x)} : `;
    out.textContent = shot.win ? `${what}tu récupères ${fmt(shot.win)} jetons (${net >= 0 ? '+' : '−'}${fmt(Math.abs(net))}).` : `${what}perdu, −${fmt(shot.bet)}.`;
  };

  const shoot = async () => {
    if (busy) return;
    const b = Number(bet.value), n = count(), k = risk();
    if (!Number.isInteger(b) || b < MIN || b > MAX) { out.className = 'outcome bad'; out.textContent = `Mise de ${fmt(MIN)} à ${fmt(MAX)} jetons par bille.`; bet.focus(); return; }
    busy = true;
    drop.disabled = true;
    let r;
    try { r = await api('/api/casino/plinko', { risk: k, bet: b, balls: n }); } catch (e) { out.className = 'outcome bad'; out.textContent = e.message; busy = false; drop.disabled = false; return; }
    busy = false;
    drop.disabled = false;
    SFX.play(n > 1 ? 'bet' : 'chip');
    server = r.chips;
    pending += r.win;
    inAir += n;
    lockRisk();
    setPurse(server - pending);
    out.className = 'outcome';
    out.textContent = n > 1 ? `${n} billes dévalent le Mur…` : 'La bille dévale le Mur…';
    const shot = { n, left: n, bet: r.bet, win: r.win, each: b, balls: r.balls };
    r.balls.forEach((ball, i) => launch(ball, i * 150, () => landed(ball, shot)));
  };
  drop.onclick = shoot;
  addEventListener('keydown', (e) => {
    if (e.repeat || e.ctrlKey || e.metaKey || e.altKey || (e.key !== ' ' && e.key !== 'Enter')) return;
    const t = e.target;
    if (t.closest && t.closest('dialog, textarea, select, button, a, .chat')) return;
    if (t.tagName === 'INPUT' && t.name !== 'bet' && e.key === ' ') return;
    e.preventDefault();
    shoot();
  });

  // Les réglages restent d'une visite à l'autre.
  const save = () => { try { localStorage.setItem('plinko', JSON.stringify({ risk: risk(), bet: bet.value, balls: count() })); } catch (e) { /* navigation privée */ } };
  try {
    const s = JSON.parse(localStorage.getItem('plinko') || 'null');
    if (s) {
      const pick = (name, v) => { const i = $(`input[name=${name}][value="${v}"]`, root); if (i) i.checked = true; };
      pick('risk', s.risk);
      pick('balls', s.balls);
      if (s.bet) bet.value = s.bet;
    }
  } catch (e) { /* réglages illisibles : ceux par défaut */ }
  showSlots();
  $$('input[name=risk]', root).forEach((i) => i.addEventListener('change', () => { SFX.play('chip'); showSlots(); save(); }));
  $$('input[name=balls]', root).forEach((i) => i.addEventListener('change', () => { SFX.play('chip'); drop.textContent = count() > 1 ? `Lâcher ${count()} billes` : 'Lâcher la bille'; save(); }));
  drop.textContent = count() > 1 ? `Lâcher ${count()} billes` : 'Lâcher la bille';
  bet.addEventListener('change', save);
  const scale = (f) => { const v = Math.round((Number(bet.value) || MIN) * f); bet.value = Math.max(MIN, Math.min(MAX, v)); SFX.play('chip'); save(); };
  $('[data-half]', root).onclick = () => scale(0.5);
  $('[data-twice]', root).onclick = () => scale(2);
})();

/* ---- Dons : la même somme à un ou plusieurs membres, sans quitter la page (dialogue des jeux et formulaire de /casino).
   La somme reste dans le champ après un don et d'une page à l'autre ('don:montant'), seules les cases se décochent. ---- */
(() => {
  const box = $('[data-gift]'), open = $('[data-gift-open]');
  if (box && open) open.onclick = () => {
    $('[data-gift-hint]', box).classList.remove('ok', 'err');
    box.showModal();
    ($('[data-gift-filter]:not([hidden])', box) || $('input[name="to[]"]', box)).focus();
  };
  $$('form[data-gift-form]').forEach((form) => {
    const hint = $('[data-gift-hint]', form), send = $('[data-gift-send]', form), amount = $('[data-gift-amount]', form);
    const count = $('[data-gift-count]', form), filter = $('[data-gift-filter]', form), bank = form.querySelector('input[name=bank]');
    const boxes = () => $$('input[name="to[]"]', form);
    const picked = () => boxes().filter((b) => b.checked);
    const sendLabel = send.textContent;
    $$('[hidden]', form).forEach((n) => { n.hidden = false; });
    if (localStorage.getItem('don:montant') && !amount.value) amount.value = localStorage.getItem('don:montant');

    /** Le total sur le bouton : « Donner 100 à 3 membres (300) ». */
    const sum = () => {
      const n = picked().length, a = Math.max(0, Math.floor(Number(amount.value) || 0));
      count.textContent = n ? `(${n} coché${n > 1 ? 's' : ''})` : '';
      send.textContent = !a || !n ? sendLabel : n === 1 ? `Donner ${fmt(a)} jetons` : `Donner ${fmt(a)} à ${n} membres (${fmt(a * n)})`;
    };
    const say = (cls, text) => { hint.className = `hint ${cls}`; hint.textContent = text; };
    form.addEventListener('change', sum);
    amount.addEventListener('input', sum);
    if (filter) {
      filter.addEventListener('input', () => {
        const q = filter.value.trim().toLocaleLowerCase('fr');
        boxes().forEach((b) => { const l = b.closest('label'); l.hidden = !!q && !l.textContent.toLocaleLowerCase('fr').includes(q); });
      });
      filter.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    }
    const all = $('[data-gift-all]', form), none = $('[data-gift-none]', form);
    if (all) all.onclick = () => { boxes().forEach((b) => { if (!b.closest('label').hidden && !b.hasAttribute('data-self')) b.checked = true; }); sum(); };
    if (none) none.onclick = () => { boxes().forEach((b) => { b.checked = false; }); sum(); };
    $$('[data-add]', form).forEach((b) => b.addEventListener('click', () => { amount.value = b.dataset.add; SFX.play('chip'); sum(); }));
    const split = $('[data-split]', form);
    if (split) split.onclick = () => {
      const n = picked().length, spare = Number(hint.dataset.spare) || 0;
      if (!n) return say('err', 'Coche d\'abord les membres.');
      if (spare < n) return say('err', `Tu n'as que ${fmt(spare)} jetons à donner.`);
      amount.value = Math.floor(spare / n);
      SFX.play('chip');
      sum();
    };

    form.addEventListener('submit', async (e) => {
      if (e.submitter && !e.submitter.hasAttribute('data-gift-send')) return; // « Fermer »
      e.preventDefault();
      if (!picked().length) return say('err', 'Coche au moins un membre.');
      if (!form.reportValidity()) return;
      send.disabled = true;
      const data = new FormData(form);
      if (box && box.contains(form)) { data.set('game', box.dataset.game); data.set('table', box.dataset.table); }
      try {
        const r = await api('/api/casino/don', data);
        setPurse(r.chips);
        SFX.play('chips');
        say('ok', `${r.msg} ${r.hint}`);
        hint.dataset.spare = r.spare;
        localStorage.setItem('don:montant', amount.value);
        picked().forEach((b) => { b.checked = false; }); // la somme reste, prête pour les suivants
        sum();
      } catch (err) {
        say('err', err.message);
      }
      send.disabled = false;
    });
    sum();
  });
})();
