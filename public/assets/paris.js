'use strict';
/* Paris entre membres : le formulaire de création (réponses, raccourcis), et la page d'un pari (ce que rapporterait la
   mise, cotes tenues à jour, lien à copier ou partager). Sans JS, les deux pages marchent quand même. */
{
  const fmt = (n) => Number(n).toLocaleString('fr-FR');

  /* ---- Création ---- */
  const make = $('[data-betnew]');
  if (make) {
    const list = $('[data-opts]', make), add = $('[data-opt-add]', make), presets = $('[data-presets]', make);
    const MAX = 8;
    const inputs = () => $$('input', list);
    const renumber = () => inputs().forEach((inp, i) => { inp.placeholder = `Réponse ${i + 1}`; inp.setAttribute('aria-label', `Réponse ${i + 1}`); inp.required = i < 2; });
    const addOne = (value = '') => {
      const li = el('li', {}, el('input', { name: 'opt[]', maxLength: 60, value }));
      list.append(li);
      renumber();
      add.hidden = inputs().length >= MAX;
      return li.firstChild;
    };
    // Sans JS il y a 4 cases ; avec, on retire les vides au-delà de la 2e et on en ajoute à la demande.
    inputs().forEach((inp, i) => { if (i >= 2 && !inp.value) inp.closest('li').remove(); });
    renumber();
    add.hidden = inputs().length >= MAX;
    presets.hidden = false;
    add.onclick = () => addOne().focus();
    $$('[data-preset]', presets).forEach((b) => b.addEventListener('click', () => {
      const words = b.dataset.preset ? b.dataset.preset.split('|') : ['', ''];
      list.replaceChildren();
      words.forEach((w) => addOne(w));
      (inputs().find((i) => !i.value) || inputs()[0]).focus();
    }));
  }

  /* ---- Page d'un pari ---- */
  const form = $('[data-betform]');
  if (form) {
    let pools = JSON.parse(form.dataset.pools);
    const chips = +form.dataset.chips;
    const amount = $('[data-bet-amount]', form), preview = $('[data-bet-preview]', form), quick = $('[data-bet-quick]', form);
    const picked = () => { const r = $('input[name=opt]:checked', form); return r ? +r.value : null; };
    const odds = (p, total) => (p > 0 ? `×${(Math.floor(total / p * 100 + 1e-9) / 100).toLocaleString('fr-FR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}` : '—');

    const show = () => {
      if (!preview) return;
      const opt = picked(), stake = Math.floor(+amount.value || 0);
      if (opt === null || stake < 1) { preview.textContent = 'Choisis une réponse et ta mise : la page te dira ce que tu toucherais.'; return; }
      if (stake > chips) { preview.textContent = `Tu n'as que ${fmt(chips)} jetons.`; return; }
      const total = pools.reduce((a, b) => a + b, 0) + stake, mine = pools[opt] + stake;
      const gain = Math.floor(stake / mine * total + 1e-6);
      const label = $(`input[name=opt][value="${opt}"]`, form).closest('label').querySelector('.olabel').textContent;
      preview.textContent = `Si « ${label} » gagne, tu toucherais ${fmt(gain)} jetons (cote ${odds(mine, total)} après ta mise${gain > stake ? `, soit +${fmt(gain - stake)}` : ''}). La cote bougera si d'autres misent.`;
    };
    form.addEventListener('change', show);
    if (amount) amount.addEventListener('input', show);
    if (quick) {
      quick.hidden = false;
      $$('[data-add]', quick).forEach((b) => b.addEventListener('click', () => { amount.value = Math.min(chips, (Math.floor(+amount.value) || 0) + +b.dataset.add); show(); }));
      $('[data-all]', quick).onclick = () => { amount.value = chips; show(); };
    }
    show();

    // Les cotes suivent les mises des autres ; si l'état du pari change (fermé, réglé), on propose d'actualiser.
    const fresh = $('[data-bet-fresh]');
    let v = form.dataset.v;
    if ('live' in form.dataset) repeat(async () => {
      const r = await api(`/api/casino/paris/${form.dataset.code}`);
      if (r.v === v) return;
      v = r.v;
      pools = r.pools;
      const total = pools.reduce((a, b) => a + b, 0);
      pools.forEach((p, i) => {
        const o = $(`[data-odds="${i}"]`, form), n = $(`[data-pool="${i}"]`, form), bar = $(`[data-bar="${i}"]`, form);
        if (o) o.textContent = r.odds[i];
        if (n) n.textContent = fmt(p);
        if (bar) bar.style.width = `${total ? p / total * 100 : 0}%`;
      });
      $('[data-bet-pot]').textContent = r.pot;
      $('[data-bet-people]').textContent = r.people;
      show();
      fresh.hidden = false;
      if (r.state !== 'open') fresh.firstChild.textContent = 'Le pari a changé (mises fermées ou résultat donné). ';
    }, 8000);
  }

  /* ---- Lien à partager ---- */
  const link = $('[data-bet-link]');
  if (link) {
    const copy = $('[data-copy]'), share = $('[data-share]');
    // Le serveur ne sait pas toujours s'il est derrière HTTPS (tunnel Tailscale) : l'adresse du navigateur fait foi.
    link.value = location.origin + new URL(link.value, location.href).pathname;
    link.addEventListener('focus', () => link.select());
    if (navigator.clipboard && isSecureContext) {
      copy.hidden = false;
      copy.onclick = async () => {
        try { await navigator.clipboard.writeText(link.value); copy.textContent = 'Lien copié ✓'; } catch { link.select(); copy.textContent = 'Copie avec Ctrl+C'; }
        setTimeout(() => { copy.textContent = 'Copier le lien'; }, 2500);
      };
    }
    if (navigator.share) {
      share.hidden = false;
      share.onclick = () => navigator.share({ title: share.dataset.title, text: `Viens parier : ${share.dataset.title}`, url: link.value }).catch(() => {});
    }
  }
}
