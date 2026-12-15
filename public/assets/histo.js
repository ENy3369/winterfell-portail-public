'use strict';
/* Historique des jetons (/casino/historique) : la courbe des fortunes, une ligne par membre.
   Le réticule lit le porte-monnaie de chacun à l'heure pointée (souris, doigt ou flèches du clavier) ;
   la légende met un membre en avant. Les couleurs viennent du CSS (.s1 à .s8, .s0 en gris). */
(() => {
  // Filtre du jeu dans la liste des mouvements : part dès qu'on le change.
  document.querySelectorAll('[data-autosubmit]').forEach((s) => {
    s.addEventListener('change', () => s.form.submit());
    const b = s.form.querySelector('[data-autosubmit-btn]');
    if (b) b.hidden = true;
  });

  const box = document.querySelector('[data-histo]');
  if (!box) return;
  const D = JSON.parse(box.dataset.histo);
  const legend = document.querySelector('[data-histo-legend]');
  const NS = 'http://www.w3.org/2000/svg';
  const nf = new Intl.NumberFormat('fr-FR');
  const fmt = (n) => nf.format(n);
  const span = Math.max(60, D.to - D.from);
  const short = span <= 4 * 86400; // jusqu'à quatre jours : des heures sur l'axe, la date à minuit
  const dayFmt = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' });
  const hourFmt = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' });
  const tipFmt = new Intl.DateTimeFormat('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
  // Les lignes grises d'abord, les couleurs ensuite, la mienne au-dessus de tout.
  const members = D.members.slice().sort((a, b) => (a.me - b.me) || ((a.slot > 0) - (b.slot > 0)));
  let focus = null; // id du membre suivi depuis la légende
  let cursor = null; // heure du réticule (secondes), null : caché

  /** Porte-monnaie du membre à l'heure t : le dernier point à t ou avant (null s'il n'avait pas encore de jetons). */
  const at = (m, t) => {
    let lo = 0, hi = m.pts.length - 1, v = null;
    while (lo <= hi) { const mid = (lo + hi) >> 1; if (m.pts[mid][0] <= t) { v = m.pts[mid][1]; lo = mid + 1; } else hi = mid - 1; }
    return v;
  };
  /** Un pas « rond » (1, 2, 2,5 ou 5 × 10^k) pour environ n graduations jusqu'à max. */
  const niceStep = (max, n) => {
    const raw = max / n, p = 10 ** Math.floor(Math.log10(raw));
    return [1, 2, 2.5, 5, 10].map((k) => k * p).find((s) => s >= raw);
  };
  const el = (tag, attrs, parent) => {
    const n = document.createElementNS(NS, tag);
    for (const k in attrs) n.setAttribute(k, attrs[k]);
    if (parent) parent.appendChild(n);
    return n;
  };

  box.textContent = '';
  const svg = el('svg', { class: 'hsvg', role: 'img', tabindex: '0' }, box);
  const tip = document.createElement('div');
  tip.className = 'htip';
  tip.hidden = true;
  box.appendChild(tip);
  let geo = null;

  function draw() {
    const w = box.clientWidth, h = w < 600 ? 260 : 340;
    const L = 56, R = 14, T = 14, B = 30, W = w - L - R, H = h - T - B;
    const top = Math.max(100, ...D.members.flatMap((m) => m.pts.map((p) => p[1])));
    const step = niceStep(top * 1.05, w < 600 ? 4 : 5), max = Math.ceil(top * 1.05 / step) * step;
    const x = (t) => L + (t - D.from) / span * W, y = (v) => T + H - v / max * H;
    geo = { x, y, L, W, T, H };
    svg.setAttribute('viewBox', `0 0 ${w} ${h}`);
    svg.setAttribute('width', w);
    svg.setAttribute('height', h);
    svg.textContent = '';
    svg.setAttribute('aria-label', `Courbe des fortunes, ${D.members.length} membres. Flèches gauche et droite pour lire les valeurs.`);

    // Grille et graduations.
    const grid = el('g', { class: 'hgrid' }, svg);
    for (let v = 0; v <= max; v += step) {
      el('line', { x1: L, x2: L + W, y1: y(v), y2: y(v) }, grid);
      el('text', { x: L - 8, y: y(v), class: 'hy' }, grid).textContent = fmt(v).replace(/ /g, ' '); // l'espace fine disparaît en petit
    }
    const d = new Date(D.from * 1000);
    let every;
    if (short) {
      every = [1, 2, 3, 6, 12, 24].find((k) => span / 3600 / k <= (w < 600 ? 4 : 7));
      d.setMinutes(0, 0, 0);
      while (d.getHours() % every || d.getTime() / 1000 < D.from) d.setHours(d.getHours() + 1);
    } else {
      every = [1, 2, 7, 14, 30].find((k) => span / 86400 / k <= (w < 600 ? 4 : 7));
      d.setHours(24, 0, 0, 0);
    }
    for (; d.getTime() / 1000 <= D.to; short ? d.setHours(d.getHours() + every) : d.setDate(d.getDate() + every)) {
      const t = d.getTime() / 1000, midnight = !d.getHours() && !d.getMinutes();
      el('line', { x1: x(t), x2: x(t), y1: T + H, y2: T + H + 5 }, grid);
      el('text', { x: x(t), y: T + H + 20, class: 'hx' }, grid).textContent = short && !midnight ? hourFmt.format(d) : dayFmt.format(d);
    }

    // Les « Bite the dust ».
    // Les « Bite the dust » : un trait chacun, et une étiquette seulement s'il y a la place depuis la précédente.
    let lastLabel = -Infinity;
    for (const t of D.resets) {
      el('line', { x1: x(t), x2: x(t), y1: T, y2: T + H, class: 'hreset' }, svg);
      if (x(t) - lastLabel < 100) continue;
      lastLabel = x(t);
      el('text', { x: x(t) + 5, y: T + 12, class: 'hresetl' }, svg).textContent = 'Bite the dust';
    }

    // Une ligne par membre, en escalier : le solde reste le même jusqu'au mouvement suivant.
    for (const m of members) {
      let p = `M${x(m.pts[0][0]).toFixed(1)} ${y(m.pts[0][1]).toFixed(1)}`;
      for (const [t, v] of m.pts.slice(1)) p += `H${x(t).toFixed(1)}V${y(v).toFixed(1)}`;
      p += `H${x(D.to).toFixed(1)}`;
      const cls = `hl s${m.slot}${m.me ? ' me' : ''}${focus === null ? '' : focus === m.id ? ' focus' : ' dim'}`;
      el('path', { d: p, class: cls }, svg);
    }
    el('line', { class: 'hcross', y1: T, y2: T + H, x1: -10, x2: -10 }, svg);
    el('g', { class: 'hdots' }, svg);
    if (cursor !== null) show(cursor);
  }

  function show(t) {
    cursor = Math.min(D.to, Math.max(D.from, t));
    const { x, y } = geo, cx = x(cursor);
    const cross = svg.querySelector('.hcross');
    cross.setAttribute('x1', cx);
    cross.setAttribute('x2', cx);
    const dots = svg.querySelector('.hdots');
    dots.textContent = '';
    const rows = [];
    for (const m of members) {
      const v = at(m, cursor);
      if (v === null) continue;
      rows.push([m, v]);
      if (m.slot && (focus === null || focus === m.id)) el('circle', { cx, cy: y(v), r: 4.5, class: `hdot s${m.slot}` }, dots);
    }
    rows.sort((a, b) => b[1] - a[1]);
    tip.textContent = '';
    const head = document.createElement('p');
    head.className = 'htiph';
    head.textContent = tipFmt.format(new Date(cursor * 1000));
    tip.appendChild(head);
    const ul = document.createElement('ul');
    for (const [m, v] of rows) {
      const li = document.createElement('li');
      if (m.me) li.className = 'me';
      if (focus !== null && focus !== m.id) li.classList.add('dim');
      const key = document.createElement('span');
      key.className = `hkey s${m.slot}`;
      const val = document.createElement('strong');
      val.textContent = fmt(v);
      const name = document.createElement('span');
      name.textContent = m.name;
      li.append(key, val, name);
      ul.appendChild(li);
    }
    tip.appendChild(ul);
    tip.hidden = false;
    // L'infobulle passe de l'autre côté du réticule quand elle déborderait.
    const right = cx + 14 + tip.offsetWidth <= box.clientWidth;
    tip.style.left = `${right ? cx + 14 : Math.max(0, cx - 14 - tip.offsetWidth)}px`;
  }
  function hide() {
    cursor = null;
    tip.hidden = true;
    svg.querySelector('.hcross').setAttribute('x1', -10);
    svg.querySelector('.hcross').setAttribute('x2', -10);
    svg.querySelector('.hdots').textContent = '';
  }
  const fromPointer = (e) => {
    const r = svg.getBoundingClientRect();
    return D.from + (e.clientX - r.left - geo.L) / geo.W * span;
  };
  svg.addEventListener('pointermove', (e) => show(fromPointer(e)));
  svg.addEventListener('pointerdown', (e) => show(fromPointer(e)));
  svg.addEventListener('pointerleave', (e) => { if (e.pointerType === 'mouse') hide(); });
  svg.addEventListener('blur', hide);
  svg.addEventListener('keydown', (e) => {
    const move = { ArrowLeft: -span / 60, ArrowRight: span / 60, Home: -Infinity, End: Infinity }[e.key];
    if (e.key === 'Escape') { hide(); return; }
    if (move === undefined) return;
    e.preventDefault();
    show(Number.isFinite(move) ? (cursor ?? D.to) + move : move < 0 ? D.from : D.to);
  });

  // Légende : un bouton par membre, du plus riche au plus pauvre ; le toucher met sa courbe en avant.
  for (const m of D.members) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'hleg' + (m.me ? ' me' : '');
    b.setAttribute('aria-pressed', 'false');
    const key = document.createElement('span');
    key.className = `hkey s${m.slot}`;
    const name = document.createElement('span');
    name.textContent = m.me ? `${m.name} (toi)` : m.name;
    b.append(key, name);
    b.addEventListener('click', () => {
      focus = focus === m.id ? null : m.id;
      legend.querySelectorAll('.hleg').forEach((x) => x.setAttribute('aria-pressed', String(x === b && focus !== null)));
      draw();
    });
    legend.appendChild(b);
  }

  draw();
  let last = box.clientWidth;
  new ResizeObserver(() => { if (box.clientWidth !== last) { last = box.clientWidth; draw(); } }).observe(box);
})();
