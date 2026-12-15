'use strict';
/* Devine l'épisode */
(() => {
  const root = $('#episode'), start = $('[data-start]', root);
  if (!start) return;
  const URL_ = '/api/jeux/episode', SECONDS = +root.dataset.seconds;
  const intro = $('[data-intro]', root), game = $('[data-game]', root), done = $('[data-end]', root), still = $('[data-still]', root), box = $('[data-options]', root), hint = $('[data-hint]', root), bar = $('[data-bar]', root);
  const wait = (ms) => new Promise((r) => setTimeout(r, ms));
  let play, total, score, round, log, end = 0;

  const image = (n) => `${URL_}/${play}?n=${n}`;
  const show = async (r) => {
    round = r;
    end = 0;
    bar.value = SECONDS;
    hint.textContent = '';
    $('[data-progress]', root).textContent = `Image ${r.n + 1} sur ${total}`;
    $('[data-score]', root).textContent = `${score} points`;
    still.classList.remove('seen');
    box.replaceChildren(...r.options.map((o) => { const b = el('button', { type: 'button', textContent: o.label, disabled: true, onclick: () => answer(o.id) }); b.dataset.id = o.id; return b; }));
    still.src = image(r.n);
    try { await still.decode(); } catch (e) {
      if (round !== r) return;
      hint.replaceChildren('L\'image ne s\'est pas chargée. ', el('button', { type: 'button', className: 'link', textContent: 'Réessayer', onclick: () => { still.removeAttribute('src'); show(r); } }));
      return;
    }
    still.classList.add('seen');
    $$('button', box).forEach((b) => { b.disabled = false; });
    end = Date.now() + SECONDS * 1000;
  };
  const answer = async (id) => {
    const r = round;
    end = 0;
    $$('button', box).forEach((b) => { b.disabled = true; b.classList.toggle('mine', +b.dataset.id === id); });
    let a;
    try { a = await api(`${URL_}/${play}`, { n: r.n, choice: id }); } catch (e) {
      hint.replaceChildren(`${e.message} `, el('button', { type: 'button', className: 'link', textContent: 'Nouvelle partie', onclick: begin }));
      return;
    }
    score = a.score;
    const name = r.options.find((o) => o.id === a.correct).label;
    log.push({ n: r.n, id: a.correct, name, points: a.points });
    $$('button', box).forEach((b) => { b.className = +b.dataset.id === a.correct ? 'good' : +b.dataset.id === id ? 'bad' : ''; });
    $('[data-score]', root).textContent = `${score} points`;
    hint.textContent = a.points ? `Bien vu ! +${a.points}` : a.late || !id ? `Trop tard. C'était ${name}.` : `Raté. C'était ${name}.`;
    await wait(a.points ? 1400 : 2400);
    if (a.round) show(a.round); else finish(a);
  };
  const finish = async (a) => {
    const right = log.filter((l) => l.points).length;
    game.hidden = true;
    done.hidden = false;
    const again = el('button', { type: 'button', className: 'btn primary', textContent: 'Rejouer', onclick: begin });
    done.replaceChildren(
      el('div', { className: 'sign' }, el('p', { textContent: a.record ? 'Nouveau record personnel' : `Ton record : ${a.best} points` }), el('div', { className: 'clock', textContent: `${a.score} points` }), el('p', { textContent: `${right} ${right > 1 ? 'bonnes réponses' : 'bonne réponse'} sur ${total}` }), again),
      el('ul', { className: 'list recap' }, ...log.map((l) => {
        const li = el('li', {}, el('img', { src: image(l.n), alt: '', loading: 'lazy' }), el('a', { className: 'grow', href: `/video/${l.id}`, textContent: l.name }), el('strong', { className: l.points ? 'on' : 'muted', textContent: l.points ? `+${l.points}` : '0' }));
        if ('admin' in root.dataset) {
          const drop = el('button', { type: 'button', className: 'link danger', textContent: 'Retirer l\'image' });
          drop.onclick = async () => {
            if (!confirm('Retirer cette image du jeu ?')) return;
            drop.disabled = true;
            try { await api(`${URL_}/${play}`, { do: 'drop', n: l.n }); drop.replaceWith(el('small', { textContent: 'Image retirée' })); } catch (e) { drop.replaceWith(el('small', { textContent: e.message })); }
          };
          li.append(drop);
        }
        return li;
      })));
    again.focus({ preventScroll: true });
    done.scrollIntoView({ block: 'nearest' });
    try { // classement à jour sans recharger la page
      const page = new DOMParser().parseFromString(await (await fetch(location.href)).text(), 'text/html');
      $('#classement').replaceWith(document.adoptNode($('#classement', page)));
    } catch (e) { console.warn(e.message); }
  };
  const begin = async () => {
    start.disabled = true;
    try {
      const g = await api(URL_, { do: 'start' });
      [play, total, score, log] = [g.play, g.total, 0, []];
      intro.hidden = done.hidden = true;
      game.hidden = false;
      if (matchMedia('(max-width: 48rem)').matches) game.scrollIntoView(); // image et réponses ensemble à l'écran
      still.removeAttribute('src');
      show(g.round);
    } catch (e) { intro.hidden = false; $('.hint', intro).textContent = e.message; }
    start.disabled = false;
  };
  start.onclick = begin;
  setInterval(() => {
    if (!end) return;
    const left = (end - Date.now()) / 1000;
    bar.value = Math.max(0, left);
    if (left <= 0) answer(0);
  }, 100);
  addEventListener('keydown', (e) => { // touches 1 à 4
    if (end && !e.ctrlKey && !e.altKey && !e.metaKey && /^[1-4]$/.test(e.key)) box.children[e.key - 1]?.click();
  });
})();
