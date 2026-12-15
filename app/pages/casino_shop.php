<?php
$my = (int) me()['id'];
if (is_post()) {
    $do = post('do');
    $id = (string) post('item');
    if ($do === 'buy') {
        $err = shop_buy($my, $id);
        $item = shop_item($id);
        flash($err ?? ($item ? '« ' . $item[1] . ' » est à toi' . (in_array($item[0], SHOP_SLOTS, true) ? ', et tu le portes déjà.' : ' !') : ''), $err ? 'err' : 'ok');
    } elseif ($do === 'wear' || $do === 'off') {
        $err = shop_wear($my, $do === 'wear' ? $id : '', (string) post('slot'));
        if ($err) flash($err, 'err');
    }
    redirect('/casino/boutique' . (($item = shop_item($id)) ? '#' . $item[0] : ''));
}
$mine = chips($my);
$spare = max(0, $mine - CASINO_REFILL);
$owned = shop_owned($my);
$worn = shop_worn($my);
$me = me();
$look = shop_looks([$my])[$my] ?? [];

/** Ce qu'on voit de l'objet : le vrai rendu (avatar encadré, pseudo coloré, titre, emotes). */
$preview = function (string $slot, $value) use ($me): string {
    if ($slot === 'cadre') return avatar($me, 'shopface fr-' . e($value));
    if ($slot === 'couleur') return '<span class="shopname nc-' . e($value) . '">' . e($me['username']) . '</span>';
    if ($slot === 'titre') return '<span class="shopname">' . e($me['username']) . '</span><span class="mtitle">' . e($value) . '</span>';
    return '<span class="shopemotes" aria-hidden="true">' . implode('', array_map(function ($x) { return '<span>' . $x[0] . '</span>'; }, POKER_EMOTES_PACK)) . '</span>';
};
layout_start('Boutique du casino', ['class' => 'casino']); ?>
<p class="crumb"><a href="/casino">Casino</a></p>
<div class="head"><h1>Boutique</h1><p class="purse"><strong><?= fmt_chips($mine) ?></strong> jetons</p></div>

<section class="shophead">
  <div class="me">
    <?= avatar($me, 'shopface' . (isset($look['frame']) ? ' fr-' . e($look['frame']) : '')) ?>
    <div><p class="shopwho"><?= shop_name($me['username'], $look) ?></p><p class="muted">Ton allure aux tables, telle que les autres la voient.</p></div>
  </div>
  <p class="spend">Tu peux dépenser <strong><?= fmt_chips($spare) ?></strong> jetons<span class="muted"> : ce qui dépasse les <?= fmt_chips(CASINO_REFILL) ?> du refill du lundi. Les achats restent à toi, même après un refill ou un « Bite the dust ».</span></p>
</section>

<?php foreach (SHOP as $slot => [$label, $items]): ?>
<section class="shelf" id="<?= $slot ?>">
  <h2><?= e($label) ?></h2>
  <div class="items">
    <?php foreach ($items as $id => [$name, $price, $desc, $value]):
        $have = isset($owned[$id]);
        $wearing = ($worn[$slot] ?? null) === $id;
        $can = $spare >= $price; ?>
    <article class="item<?= $have ? ' owned' : '' ?><?= $wearing ? ' worn' : '' ?>">
      <div class="preview"><?= $preview($slot, $value) ?></div>
      <h3><?= e($name) ?></h3>
      <p class="muted"><?= e($desc) ?></p>
      <div class="buy">
        <?php if (!$have): ?>
          <span class="price"><?= fmt_chips($price) ?></span>
          <?= $can ? action_button('/casino/boutique', 'Acheter', ['do' => 'buy', 'item' => $id], 'Acheter « ' . $name . ' » pour ' . fmt_chips($price) . ' jetons ?', 'btn primary small')
                   : '<span class="muted small">Encore ' . fmt_chips($price - $spare) . ' à gagner</span>' ?>
        <?php elseif (!in_array($slot, SHOP_SLOTS, true)): ?>
          <span class="tag ok">À toi</span>
        <?php elseif ($wearing): ?>
          <span class="tag ok">Porté</span><?= action_button('/casino/boutique', 'Retirer', ['do' => 'off', 'slot' => $slot, 'item' => $id], null, 'btn small') ?>
        <?php else: ?>
          <span class="tag">À toi</span><?= action_button('/casino/boutique', 'Porter', ['do' => 'wear', 'item' => $id], null, 'btn small') ?>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>

<section class="shelf" id="screamers">
  <h2>Screamers</h2>
  <p class="muted screamrule">Une image en plein écran et un son pour toute la table. Ils s'envoient depuis une table de poker ou de blackjack où tu es assis, et se paient avec tes jetons hors table. Une table n'en prend qu'un toutes les <?= scream_wait_text(SCREAM_TABLE_WAIT) ?>, et chaque joueur n'en envoie qu'un toutes les <?= scream_wait_text(SCREAM_USER_WAIT) ?>.</p>
  <div class="items">
    <?php foreach (SCREAMERS as $k => [$name, $price, $img]): ?>
    <article class="item">
      <div class="preview"><img src="<?= e($img) ?>" alt="" class="screamthumb"></div>
      <h3><?= e($name) ?></h3>
      <div class="buy"><span class="price"><?= fmt_chips($price) ?></span><span class="muted small">par envoi, à une table</span></div>
    </article>
    <?php endforeach; ?>
  </div>
</section>
<?php layout_end();
