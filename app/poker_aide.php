<?php
declare(strict_types=1);

/*
 * L'aide du poker : le classement des combinaisons (de la plus forte à la plus faible) et les règles du Texas Hold'em.
 * Affichée sur la liste des tables et sous chaque table. Pendant une main, casino.js surligne la combinaison du joueur
 * (data-hand doit porter le nom exact que renvoie poker_best : POKER_HANDS, ou « Quinte flush royale »).
 */

/** Une carte d'exemple : « AS » = as de pique ; une couleur en minuscule (« As ») la grise : elle ne compte pas dans la combinaison. */
function aide_card(string $c): string
{
    $off = ctype_lower($c[1]);
    $r = strtoupper($c[0]);
    $s = strtoupper($c[1]);
    $label = ['T' => '10', 'J' => 'V', 'Q' => 'D', 'K' => 'R'][$r] ?? $r;
    $suit = ['S' => '♠', 'H' => '♥', 'D' => '♦', 'C' => '♣'][$s];
    $red = $s === 'H' || $s === 'D';
    return '<span class="card' . ($red ? ' red' : '') . ($off ? ' off' : '') . '" aria-hidden="true"><b>' . $label . '</b><i>' . $suit . '</i></span>';
}

const POKER_AIDE = [
    ['Quinte flush royale', 'AS KS QS JS TS', 'La quinte flush jusqu\'à l\'as. Imbattable.'],
    ['Quinte flush', '9H 8H 7H 6H 5H', 'Cinq cartes qui se suivent, toutes de la même couleur.'],
    ['Carré', 'KS KH KD KC 3h', 'Quatre cartes de même valeur.'],
    ['Full', 'TS TH TC 4D 4S', 'Un brelan et une paire. Entre deux fulls, le plus haut brelan gagne.'],
    ['Couleur', 'AD JD 8D 6D 2D', 'Cinq cartes de la même couleur (♠ ♥ ♦ ♣), dans n\'importe quel ordre.'],
    ['Suite', '8C 7D 6S 5H 4C', 'Cinq cartes qui se suivent, couleurs mélangées. L\'as compte en haut (10-V-D-R-A) ou en bas (A-2-3-4-5).'],
    ['Brelan', '7S 7H 7D Kc 2h', 'Trois cartes de même valeur.'],
    ['Double paire', 'JS JD 4C 4H Ad', 'Deux paires différentes. La plus haute paire départage d\'abord.'],
    ['Paire', 'QH QC 9s 5d 3c', 'Deux cartes de même valeur.'],
    ['Carte haute', 'AH Jc 8d 6s 3h', 'Aucune combinaison : c\'est la carte la plus haute qui compte.'],
];

/** L'aide complète, sur la page qui liste les tables. */
function poker_aide(): void
{
    echo '<section class="paide" id="aide">';
    poker_aide_ladder(false);
    poker_aide_rules();
    echo '</section>';
}

/** Le classement des combinaisons ; $live : à une table, où la combinaison du joueur sera surlignée. */
function poker_aide_ladder(bool $live): void
{ ?>
<div class="pladder" data-aide>
  <h2>Les combinaisons<small>de la plus forte à la plus faible</small></h2>
  <?php if ($live): ?><p class="muted" data-aide-mine>Pendant une main, ta combinaison s'allume dans la liste.</p><?php endif; ?>
  <ol class="ladder">
  <?php foreach (POKER_AIDE as $i => [$name, $cards, $text]): ?>
    <li data-hand="<?= e($name) ?>">
      <span class="rank"><?= $i + 1 ?></span>
      <span class="cards"><?= implode('', array_map('aide_card', explode(' ', $cards))) ?></span>
      <span class="what"><strong><?= e($name) ?></strong><small><?= e($text) ?></small></span>
    </li>
  <?php endforeach; ?>
  </ol>
  <p class="muted">Les cartes grisées ne font pas partie de la combinaison, mais elles départagent deux joueurs qui ont la même (on parle de « kicker »). Les couleurs n'ont pas d'ordre : ♠ ne bat pas ♥.</p>
</div>
<?php }

/** Les règles d'une main, les actions et quelques conseils, en volets dépliables. */
function poker_aide_rules(): void
{ ?>
<div class="prules" data-rules>
  <h2>Les règles</h2>
  <details class="rules">
    <summary>Comment se joue une main</summary>
    <ol class="steps">
      <li><strong>Les blindes.</strong> Avant de distribuer, les deux joueurs à gauche du donneur (le bouton <span class="dealer">D</span>) posent une mise obligée : la petite blinde, puis la grosse blinde, le double. À deux joueurs, c'est le donneur qui pose la petite blinde.</li>
      <li><strong>Deux cartes chacun.</strong> Chaque joueur reçoit deux cartes cachées, rien qu'à lui. Premier tour de mise, en commençant après la grosse blinde.</li>
      <li><strong>Le flop.</strong> Trois cartes communes sont retournées au milieu. Deuxième tour de mise.</li>
      <li><strong>La turn.</strong> Une quatrième carte commune. Troisième tour de mise.</li>
      <li><strong>La river.</strong> La cinquième et dernière carte commune. Dernier tour de mise.</li>
      <li><strong>L'abattage.</strong> Ceux qui restent montrent leurs cartes. Chacun fait la meilleure combinaison de <em>cinq</em> cartes avec ses deux cartes et les cinq du milieu (il peut n'en utiliser qu'une, ou aucune). La plus forte remporte le pot ; à égalité, le pot est partagé.</li>
    </ol>
    <p>Si tout le monde se couche sauf un joueur, il gagne le pot sans montrer ses cartes.</p>
  </details>

  <details class="rules">
    <summary>Ce que tu peux faire quand c'est ton tour</summary>
    <dl class="moves">
      <dt>Se coucher</dt><dd>Tu abandonnes la main et ce que tu as déjà misé.</dd>
      <dt>Parler</dt><dd>Personne n'a misé dans ce tour : tu passes sans rien mettre, tu restes dans la main.</dd>
      <dt>Suivre</dt><dd>Tu mets autant que la plus grosse mise du tour.</dd>
      <dt>Miser, relancer</dt><dd>Tu mets plus que les autres, qui devront suivre, relancer ou se coucher. Une relance ajoute au moins autant que la relance précédente, et jamais moins d'une grosse blinde.</dd>
      <dt>Tapis</dt><dd>Tu mets tous tes jetons de la table. Tu ne peux plus rien gagner au-delà de ce que chaque adversaire a mis face à toi : le reste forme un pot à part entre eux.</dd>
    </dl>
    <p>Tu as <?= POKER_TURN ?> secondes pour jouer. Passé ce délai, tu parles si c'est possible, sinon ta main est couchée.</p>
  </details>

  <details class="rules">
    <summary>Quelques repères pour débuter</summary>
    <ul class="tips">
      <li>Une paire servie d'entrée (deux cartes de même valeur en main) ou deux grosses cartes (as, roi, dame) sont de bonnes mains de départ.</li>
      <li>Regarde ce que le milieu permet : trois cartes de la même couleur au milieu, et quelqu'un a peut-être une couleur.</li>
      <li>Une paire au milieu sert à tout le monde : ce sont les autres cartes qui départagent.</li>
      <li>Plus tu parles tard dans un tour, plus tu en sais sur les autres : c'est un avantage.</li>
    </ul>
  </details>
</div>
<?php }
