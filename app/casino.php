<?php
declare(strict_types=1);

/* Casino : chaque membre a des jetons (sans valeur réelle). Les règles des jeux sont dans casino_rules.php ;
   ici, le portefeuille et l'enregistrement des parties. Le serveur tire toutes les cartes : la page ne voit que ce qu'elle doit voir. */

const CASINO_START = 1000;  // capital de départ, et ce que rend « Bite the dust »
const CASINO_REFILL = 2500; // chaque lundi, qui est en dessous y remonte (2 500 depuis le 14/12/2026) ; plancher de la boutique
const BJ_MIN = 5;
const BJ_FUN_MAX = 100000; // blackjack pour le plaisir : mise fictive maximale (reste loin de 2^31 sur le PHP 32 bits du Pi)
const ROULETTE_MAX_BETS = 60;
const POKER_BUYIN = [10, 100]; // cave en grosses blindes : minimum, maximum

const CASINO_GAMES = ['roulette' => 'Roulette', 'blackjack' => 'Blackjack', 'poker' => 'Poker', 'mur' => 'Le Mur', 'plinko' => 'Plinko', 'don' => 'Don', 'refill' => 'Refill du lundi', 'banque' => 'Cadeau de la banque', 'depart' => 'Capital de départ', 'reset' => 'Bite the dust', 'boutique' => 'Boutique', 'screamer' => 'Screamer', 'roue' => 'Roue du jour', 'succes' => 'Succès', 'pari' => 'Pari', 'cashback' => 'Cashback', 'pouce' => 'Coup de pouce'];

/**
 * Le portefeuille du membre, créé à sa première visite. Le lundi, qui a moins que CASINO_REFILL y remonte,
 * sauf s'il est assis à une table de poker : ce sera fait quand il se lève.
 */
function wallet(int $user): array
{
    $w = one('SELECT * FROM casino_wallets WHERE user_id = ?', [$user]);
    if (!$w) {
        if (run('INSERT IGNORE INTO casino_wallets (user_id, chips, refilled_at) VALUES (?, ?, NOW())', [$user, CASINO_START])->rowCount())
            run('INSERT INTO casino_log (user_id, game, delta, balance) VALUES (?, ?, ?, ?)', [$user, 'depart', CASINO_START, CASINO_START]);
        return wallet($user);
    }
    if ($w['refilled_at'] < week_start() && $w['table_id'] === null) {
        $gain = max(0, CASINO_REFILL - (int) $w['chips']);
        // La condition sur l'ancien solde évite un double refill si deux pages arrivent ensemble.
        if (run('UPDATE casino_wallets SET chips = chips + ?, refilled_at = NOW(), broke = 0 WHERE user_id = ? AND refilled_at = ? AND chips = ? AND table_id IS NULL', [$gain, $user, $w['refilled_at'], $w['chips']])->rowCount() && $gain)
            run('INSERT INTO casino_log (user_id, game, delta, balance) VALUES (?, ?, ?, ?)', [$user, 'refill', $gain, CASINO_REFILL]);
        $w = one('SELECT * FROM casino_wallets WHERE user_id = ?', [$user]);
    }
    return $w;
}
function chips(int $user): int { return (int) wallet($user)['chips']; }

/** Ajoute (ou retire) des jetons. Refuse, sans rien changer, si le solde passerait sous $floor. */
function chips_move(int $user, int $delta, string $game, string $note = '', int $floor = 0): bool
{
    wallet($user);
    if ($delta === 0) return (int) val('SELECT chips FROM casino_wallets WHERE user_id = ?', [$user]) >= $floor; // MySQL ne compte pas une ligne inchangée
    if (!run('UPDATE casino_wallets SET chips = chips + ? WHERE user_id = ? AND chips + ? >= ?', [$delta, $user, $delta, $floor])->rowCount()) return false;
    run('INSERT INTO casino_log (user_id, game, delta, balance, note) VALUES (?, ?, ?, (SELECT chips FROM casino_wallets WHERE user_id = ?), ?)', [$user, $game, $delta, $user, mb_substr($note, 0, 120)]);
    ach_after_move($user, $game, $delta);
    return true;
}
function fmt_chips(int $n): string { return number_format($n, 0, ',', "\u{202F}"); }

/**
 * Roue du jour : un tour gratuit par jour (heure de Paris), de 50 à 500 jetons, ajoutés aux jetons du portefeuille comme
 * n'importe quel gain. Le refill ne bouge pas : il remonte toujours à CASINO_REFILL, et la boutique ne prend
 * toujours que ce qui dépasse CASINO_REFILL. Renvoie la case tirée, ou null si le membre a déjà tourné aujourd'hui.
 */
function wheel_spin(int $user): ?int
{
    wallet($user);
    $seg = wheel_pick();
    $today = date('Y-m-d');
    // La condition sur la date fait qu'un double clic ou deux onglets ne donnent qu'un tour.
    if (!run('UPDATE casino_wallets SET chips = chips + ?, wheel_on = ?, wheel_seg = ? WHERE user_id = ? AND (wheel_on IS NULL OR wheel_on < ?)', [WHEEL[$seg], $today, $seg, $user, $today])->rowCount()) return null;
    run('INSERT INTO casino_log (user_id, game, delta, balance) VALUES (?, ?, ?, (SELECT chips FROM casino_wallets WHERE user_id = ?))', [$user, 'roue', WHEEL[$seg], $user]);
    ach_after_move($user, 'roue', WHEEL[$seg]);
    return $seg;
}
/** La case tirée aujourd'hui, ou null si la roue n'a pas encore tourné. */
function wheel_today(int $user): ?int
{
    $w = wallet($user);
    return ($w['wheel_on'] ?? null) === date('Y-m-d') ? (int) $w['wheel_seg'] : null;
}

/**
 * Cashback (règles dans casino_rules.php) : ['loss' => perte nette d'hier aux jeux de CASHBACK_GAMES, 'gain' => ce qui
 * est à réclamer], ou null s'il a déjà été réclamé aujourd'hui. Lu dans casino_log, mais seulement les lignes d'hier
 * (repérées par leur id, grâce à l'index sur « at »), pas tout le journal.
 */
function cashback_due(int $user): ?array
{
    $w = wallet($user);
    $today = date('Y-m-d');
    if (($w['cashback_on'] ?? null) === $today) return null;
    $from = val('SELECT MIN(id) FROM casino_log WHERE at >= ?', [date('Y-m-d', strtotime('yesterday')) . ' 00:00:00']);
    $sum = $from === null || $from === false ? 0 : (int) val('SELECT COALESCE(SUM(delta), 0) FROM casino_log WHERE user_id = ? AND id >= ? AND at < ? AND game IN (' . implode(',', array_fill(0, count(CASHBACK_GAMES), '?')) . ')',
        array_merge([$user, $from, $today . ' 00:00:00'], CASHBACK_GAMES));
    $loss = max(0, -$sum);
    return ['loss' => $loss, 'gain' => cashback_amount($loss)];
}
/** Verse le cashback du jour ; renvoie les jetons versés, ou null s'il n'y a rien (ou s'il a déjà été réclamé). */
function cashback_claim(int $user): ?int
{
    $due = cashback_due($user);
    if (!$due || !$due['gain']) return null;
    $today = date('Y-m-d');
    // La condition sur la date fait qu'un double clic ou deux onglets ne versent qu'une fois.
    if (!run('UPDATE casino_wallets SET chips = chips + ?, cashback_on = ? WHERE user_id = ? AND (cashback_on IS NULL OR cashback_on < ?)', [$due['gain'], $today, $user, $today])->rowCount()) return null;
    run('INSERT INTO casino_log (user_id, game, delta, balance, note) VALUES (?, ?, ?, (SELECT chips FROM casino_wallets WHERE user_id = ?), ?)', [$user, 'cashback', $due['gain'], $user, CASHBACK_RATE . ' % de ' . fmt_chips($due['loss']) . ' perdus hier']);
    ach_after_move($user, 'cashback', $due['gain']);
    return $due['gain'];
}

/** Coup de pouce : 'used' (déjà pris aujourd'hui), 'seated' (assis au poker), 'no' (assez de jetons) ou 'ok'. */
function pouce_state(int $user): string
{
    $w = wallet($user);
    if (($w['pouce_on'] ?? null) === date('Y-m-d')) return 'used';
    if (pouce_gain((int) $w['chips'], bets_pending()[$user] ?? 0) === null) return 'no';
    return $w['table_id'] !== null ? 'seated' : 'ok';
}
/** Remonte le membre à POUCE_TO ; renvoie les jetons ajoutés, ou null s'il n'y a pas droit. */
function pouce_claim(int $user): ?int
{
    if (pouce_state($user) !== 'ok') return null;
    $w = wallet($user);
    $gain = pouce_gain((int) $w['chips'], bets_pending()[$user] ?? 0);
    if ($gain === null) return null;
    $today = date('Y-m-d');
    // La condition sur l'ancien solde et la date évite de verser deux fois si deux pages arrivent ensemble.
    if (!run('UPDATE casino_wallets SET chips = ?, pouce_on = ? WHERE user_id = ? AND chips = ? AND table_id IS NULL AND (pouce_on IS NULL OR pouce_on < ?)', [POUCE_TO, $today, $user, $w['chips'], $today])->rowCount()) return null;
    run('INSERT INTO casino_log (user_id, game, delta, balance) VALUES (?, ?, ?, ?)', [$user, 'pouce', $gain, POUCE_TO]);
    ach_after_move($user, 'pouce', $gain);
    return $gain;
}

/**
 * Don entre membres : la même somme à chacun des membres de $to, prise sur tous les jetons qu'on a (plus de plancher à
 * CASINO_START depuis le 14/12/2026, à la demande du propriétaire du site). Un admin peut aussi donner au nom de la
 * banque, sans limite. Tout passe ou rien : s'il manque des jetons pour le dernier, personne ne
 * reçoit rien. $names reçoit les pseudos des membres servis.
 */
function chips_give(int $from, array $to, int $amount, bool $bank, ?array &$names = null): ?string
{
    $names = [];
    if ($amount < 1) return 'Indique un nombre de jetons.';
    $to = array_values(array_unique(array_filter(array_map('intval', $to), function ($id) { return $id > 0; })));
    if (!$to) return 'Choisis au moins un membre.';
    if (!$bank && in_array($from, $to, true)) return 'Pour te donner des jetons, coche « Offert par la banque ».';
    if (count($to) > 200) return 'Trop de membres d\'un coup.';
    if ($amount > intdiv(2000000000, count($to))) return 'Ça fait trop de jetons d\'un coup.'; // le PHP du Pi est en 32 bits
    $dest = all('SELECT id, username FROM users WHERE is_approved = 1 AND id IN (' . implode(',', array_fill(0, count($to), '?')) . ') ORDER BY username', $to);
    if (count($dest) !== count($to)) return count($to) > 1 ? 'Un de ces membres n\'existe plus.' : 'Ce membre n\'existe pas.';
    $list = array_column($dest, 'username');
    $total = $amount * count($dest);
    $sender = me()['username'];
    db()->beginTransaction();
    try {
        $note = 'à ' . names_list($list) . (count($list) > 1 ? ' (' . fmt_chips($amount) . ' chacun)' : '');
        if (!$bank && !chips_move($from, -$total, 'don', $note)) {
            db()->rollBack();
            $spare = gift_spare($from);
            return (count($dest) > 1 ? 'Il faut ' . fmt_chips($total) . ' jetons pour en donner ' . fmt_chips($amount) . ' à chacun des ' . count($dest) . ' membres. ' : '')
                . 'Tu n\'as que ' . fmt_chips($spare) . ' jetons en ce moment'
                . (count($dest) > 1 && $spare >= count($dest) ? ' (' . fmt_chips(intdiv($spare, count($dest))) . ' chacun au plus).' : '.');
        }
        foreach ($dest as $d) chips_move((int) $d['id'], $amount, $bank ? 'banque' : 'don', $bank ? '' : 'de ' . $sender);
        db()->commit();
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
    $names = $list;
    return null;
}
/** « A », « A et B », « A, B et C ». */
function names_list(array $names): string
{
    $last = array_pop($names);
    return $names ? implode(', ', $names) . ' et ' . $last : (string) $last;
}
/** Le message après un don réussi. */
function gift_done(int $amount, array $names): string
{
    if (count($names) < 2) return fmt_chips($amount) . ' jetons envoyés à ' . ($names[0] ?? '') . '.';
    return fmt_chips($amount) . ' jetons envoyés à chacun : ' . names_list($names) . ' (' . fmt_chips($amount * count($names)) . ' en tout).';
}

/**
 * Les champs du formulaire de don, partagés par /casino et le dialogue des pages de jeu : une liste de membres à cocher
 * (on peut en cocher plusieurs, la même somme part à chacun), la somme, des raccourcis, et le total. casino.js s'occupe du
 * filtre, de « Tous », des raccourcis et du total ; sans JS, la liste à cocher et la somme suffisent.
 */
function gift_fields(): string
{
    $my = (int) me()['id'];
    $members = all('SELECT id, username FROM users WHERE is_approved = 1 AND id <> ? ORDER BY username', [$my]);
    if (!$members) return '';
    $spare = gift_spare($my);
    $boxes = '';
    // Un admin peut se donner des jetons à lui-même, offerts par la banque : il apparaît en tête de la liste.
    if (is_admin()) $boxes .= '<label class="pick self"><input type="checkbox" name="to[]" value="' . $my . '" data-self> ' . e(me()['username']) . ' <small>(moi, banque)</small></label>';
    foreach ($members as $m) $boxes .= '<label class="pick"><input type="checkbox" name="to[]" value="' . (int) $m['id'] . '"> ' . e($m['username']) . '</label>';
    return '<fieldset class="giftto"><legend>À qui <small data-gift-count></small></legend>'
        . (count($members) > 6 ? '<div class="gifttools"><input type="search" placeholder="Chercher un membre" aria-label="Chercher un membre" data-gift-filter hidden>'
            . '<button type="button" class="btn small" data-gift-all hidden>Tous</button><button type="button" class="btn small" data-gift-none hidden>Aucun</button></div>' : '')
        . '<div class="giftlist">' . $boxes . '</div></fieldset>'
        . '<label>Jetons pour chacun<input type="number" name="amount" min="1" step="1" required inputmode="numeric" data-gift-amount></label>'
        . '<div class="giftquick" data-gift-quick hidden>'
        . implode('', array_map(function ($n) { return '<button type="button" class="btn small" data-add="' . $n . '">' . fmt_chips($n) . '</button>'; }, [10, 50, 100, 500, 1000]))
        . '<button type="button" class="btn small" data-split title="Partager tout ce que tu peux donner entre les membres cochés">Tout partager</button></div>'
        . (is_admin() ? '<label class="checks"><input type="checkbox" name="bank" value="1"> Offert par la banque (admin) : ne coûte rien</label>' : '')
        . '<p class="hint" data-gift-hint role="status" data-spare="' . $spare . '">' . gift_hint($spare) . '</p>';
}

/**
 * Le bouton « Don » des pages de jeu et son dialogue (casino.js l'envoie à /api/casino/don). $game et $table disent
 * d'où part le don : depuis une table, une ligne le dit dans son chat.
 */
function gift_box(string $game = '', int $table = 0): string
{
    $fields = gift_fields();
    if ($fields === '') return '';
    return '<button type="button" class="btn small giftbtn" data-gift-open title="Donner des jetons à un ou plusieurs membres">🎁 Don</button>'
        . '<dialog class="crop giftbox" data-gift aria-label="Faire un don" data-game="' . e($game) . '" data-table="' . $table . '"><form method="dialog" class="gift" data-gift-form>'
        . '<h2>Faire un don</h2>' . $fields
        . '<div class="actions"><button class="btn primary" value="ok" data-gift-send>Donner</button><button class="btn" value="" formnovalidate>Fermer</button></div>'
        . '</form></dialog>';
}
/** Ce qu'un membre peut donner : tous les jetons de son porte-monnaie (pas ceux posés sur une table de poker). */
function gift_spare(int $user): int { return max(0, chips($user)); }
function gift_hint(int $spare): string
{
    return $spare ? 'Tu peux donner jusqu\'à ' . fmt_chips($spare) . ' jetons.' : 'Tu n\'as rien à donner pour l\'instant.';
}

/**
 * « Bite the dust » (admin) : tout le monde repart avec le capital de départ. Les tables de poker et de blackjack sont
 * vidées (les jetons posés dessus disparaissent avec le reste) et les mains de blackjack solo en cours sont abandonnées.
 * Chacun garde une ligne dans son historique. Renvoie le nombre de portefeuilles remis à zéro.
 */
function casino_reset(): int
{
    db()->beginTransaction();
    try {
        foreach (all('SELECT id, state FROM casino_tables FOR UPDATE') as $r) {
            $t = json_decode($r['state'], true);
            $new = poker_new((int) $t['sb'], (int) $t['bb'], count($t['seats'])); // les tables des rooms gardent leur place de plus
            $new['v'] = $t['v'] + 1; // les pages ouvertes se redessinent
            poker_say($new, 'Bite the dust : la table est remise à zéro.');
            run('UPDATE casino_tables SET state = ? WHERE id = ?', [json_encode($new), $r['id']]);
        }
        foreach (all('SELECT id, state FROM casino_bj_tables FOR UPDATE') as $r) {
            $t = json_decode($r['state'], true);
            $new = bjt_new((int) $t['min'], (int) $t['max'], count($t['seats']));
            $new['v'] = $t['v'] + 1;
            bjt_say($new, 'Bite the dust : la table est remise à zéro.');
            run('UPDATE casino_bj_tables SET state = ? WHERE id = ?', [json_encode($new), $r['id']]);
        }
        foreach (all('SELECT id, state FROM casino_rl_tables FOR UPDATE') as $r) {
            $t = json_decode($r['state'], true);
            $new = rlt_new((int) $t['min'], (int) $t['max']);
            $new['v'] = $t['v'] + 1;
            rlt_say($new, 'Bite the dust : la table est remise à zéro.');
            run('UPDATE casino_rl_tables SET state = ? WHERE id = ?', [json_encode($new), $r['id']]);
        }
        foreach (all('SELECT id, state FROM casino_mur_tables FOR UPDATE') as $r) {
            $t = json_decode($r['state'], true);
            $new = mur_new((int) $t['min'], (int) $t['max']);
            $new['v'] = $t['v'] + 1;
            mur_say($new, 'Bite the dust : la table est remise à zéro.');
            run('UPDATE casino_mur_tables SET state = ? WHERE id = ?', [json_encode($new), $r['id']]);
        }
        run("UPDATE game_plays SET finished_at = NOW() WHERE game = 'blackjack' AND finished_at IS NULL");
        // Les paris en cours s'arrêtent là : les jetons misés disparaissent, comme ceux posés sur les tables.
        run("UPDATE casino_bets SET status = 'dust', settled_at = NOW(), closes_at = LEAST(COALESCE(closes_at, NOW()), NOW()) WHERE status IN ('open', 'closed')");
        $wallets = all('SELECT user_id, chips FROM casino_wallets FOR UPDATE');
        foreach ($wallets as $w) {
            run('INSERT INTO casino_log (user_id, game, delta, balance, note) VALUES (?, ?, ?, ?, ?)', [$w['user_id'], 'reset', CASINO_START - (int) $w['chips'], CASINO_START, 'tout le monde repart à ' . fmt_chips(CASINO_START)]);
        }
        run('UPDATE casino_wallets SET chips = ?, table_id = NULL, broke = 0', [CASINO_START]);
        db()->commit();
        return count($wallets);
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}

/** Fortune de chaque membre : portefeuille plus jetons posés sur une table de poker ou misés sur un pari en cours. */
function fortunes(): array
{
    $at = [];
    foreach (all('SELECT state FROM casino_tables') as $r) foreach (json_decode($r['state'], true)['seats'] as $s) if ($s) $at[$s['u']] = ($at[$s['u']] ?? 0) + $s['stack'];
    foreach (bets_pending() as $u => $n) $at[$u] = ($at[$u] ?? 0) + $n; // jetons misés sur des paris pas encore réglés
    $rows = all('SELECT u.id, u.username, u.profile_picture, w.chips FROM casino_wallets w JOIN users u ON u.id = w.user_id WHERE u.is_approved = 1');
    foreach ($rows as &$r) $r['total'] = (int) $r['chips'] + ($at[(int) $r['id']] ?? 0);
    unset($r);
    usort($rows, function ($a, $b) { return $b['total'] <=> $a['total'] ?: strcasecmp($a['username'], $b['username']); });
    foreach ($rows as $i => &$r) $r['place'] = $i && $rows[$i - 1]['total'] === $r['total'] ? $rows[$i - 1]['place'] : $i + 1;
    return $rows;
}

/* ---- Blackjack : la main en cours est une ligne de game_plays sans finished_at ---- */

/** Verrouille la main en cours du joueur (null s'il n'en a pas), laisse $fn la jouer et enregistre le résultat. */
function bj_update(int $user, callable $fn)
{
    db()->beginTransaction();
    try {
        $row = one("SELECT * FROM game_plays WHERE user_id = ? AND game = 'blackjack' AND finished_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE", [$user]);
        $s = $row ? json_decode($row['state'], true) : null;
        $out = $fn($s);
        if ($s && (!$row || $s !== json_decode($row['state'], true))) {
            if ($s['over']) unset($s['shoe']); // le sabot ne sert plus
            $net = $s['paid'] - array_sum(array_column($s['hands'], 'bet'));
            if ($row) run('UPDATE game_plays SET state = ?, score = ?, finished_at = ? WHERE id = ?', [json_encode($s), $net, $s['over'] ? date('Y-m-d H:i:s') : null, $row['id']]);
            else run("INSERT INTO game_plays (user_id, game, state, score, finished_at) VALUES (?, 'blackjack', ?, ?, ?)", [$user, json_encode($s), $net, $s['over'] ? date('Y-m-d H:i:s') : null]);
            if ($s['over'] && $s['paid']) chips_move($user, $s['paid'], 'blackjack', bj_summary($s));
            if ($s['over']) { ach_apply($user, ach_bj($s['hands'])); ach_ruin_check($user); }
        }
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
function bj_summary(array $s): string
{
    $words = ['win' => 'gagné', 'blackjack' => 'blackjack', 'push' => 'égalité', 'lose' => 'perdu', 'bust' => 'sauté'];
    return implode(', ', array_map(function ($h) use ($words) { return $words[$h['result']] ?? ''; }, $s['hands']));
}

/* ---- Poker : une ligne par table, état complet en JSON ---- */

/** Verrouille la table, fait avancer le temps, laisse $fn agir, puis enregistre. Rend les jetons des joueurs levés pour absence. */
function poker_update(int $id, callable $fn)
{
    db()->beginTransaction();
    try {
        $row = one('SELECT * FROM casino_tables WHERE id = ? FOR UPDATE', [$id]);
        if (!$row) { db()->rollBack(); abort(404, 'Cette table n\'existe pas.'); }
        $t = json_decode($row['state'], true);
        $before = $t;
        $now = microtime(true);
        foreach (poker_tick($t, $now) as [$u, $stack]) poker_cash_out($u, $stack, $row['name']);
        $out = $fn($t, $now, $row);
        ach_poker_done($t, $before);
        if ($t !== $before) {
            $t['v']++;
            run('UPDATE casino_tables SET state = ? WHERE id = ?', [json_encode($t), $id]);
        }
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
function poker_cash_out(int $user, int $stack, string $table): void
{
    chips_move($user, $stack, 'poker', 'sortie de ' . $table);
    run('UPDATE casino_wallets SET table_id = NULL WHERE user_id = ?', [$user]);
    ach_ruin_check($user);
}
/** Ajoute à chaque place occupée la photo de profil du joueur, lue à chaque fois : un changement se voit tout de suite. */
function seat_pics(array $seats): array
{
    $ids = array_values(array_filter(array_map(function ($s) { return $s ? (int) $s['u'] : 0; }, $seats)));
    if (!$ids) return $seats;
    $pics = array_column(all('SELECT id, profile_picture FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), 'profile_picture', 'id');
    $looks = shop_looks($ids); // cadre, titre et couleur achetés à la boutique
    foreach ($seats as &$s) if ($s) { $s['pic'] = $pics[$s['u']] ?? null; $s['look'] = $looks[$s['u']] ?? null; }
    unset($s);
    return $seats;
}
function poker_tables(): array
{
    $out = [];
    foreach (all('SELECT * FROM casino_tables ORDER BY id') as $r) {
        $t = json_decode($r['state'], true);
        $out[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'sb' => $t['sb'], 'bb' => $t['bb'], 'seats' => count($t['seats']), 'players' => array_values(array_filter(array_column(array_filter($t['seats']), 'name')))];
    }
    return $out;
}

/* ---- Blackjack à plusieurs : une ligne par table dans casino_bj_tables ---- */

/** Verrouille la table, fait avancer le temps, laisse $fn agir, verse ce que la table doit, puis enregistre. */
function bjt_update(int $id, callable $fn)
{
    db()->beginTransaction();
    try {
        $row = one('SELECT * FROM casino_bj_tables WHERE id = ? FOR UPDATE', [$id]);
        if (!$row) { db()->rollBack(); abort(404, 'Cette table n\'existe pas.'); }
        $t = json_decode($row['state'], true);
        $before = $t;
        $now = microtime(true);
        bjt_tick($t, $now);
        $out = $fn($t, $now, $row);
        foreach ($t['pay'] as $p) chips_move($p['u'], $p['n'], 'blackjack', $row['name'] . ' : ' . $p['note']);
        $t['pay'] = [];
        if ($t['phase'] === 'done' && ($before['phase'] !== 'done' || $before['n'] !== $t['n'])) foreach ($t['p'] as $x) {
            foreach (ach_apply((int) $x['u'], ach_bj($x['hands'])) as $k) bjt_say($t, ach_line($x['name'], $k));
            ach_ruin_check((int) $x['u']);
        }
        if ($t !== $before) {
            $t['v']++;
            run('UPDATE casino_bj_tables SET state = ? WHERE id = ?', [json_encode($t), $id]);
        }
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
function bjt_tables(): array
{
    $out = [];
    foreach (all('SELECT * FROM casino_bj_tables ORDER BY id') as $r) {
        $t = json_decode($r['state'], true);
        $out[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'min' => $t['min'], 'max' => $t['max'], 'seats' => count($t['seats']), 'players' => array_values(array_column(array_filter($t['seats']), 'name'))];
    }
    return $out;
}

/* ---- Roulette à plusieurs : une ligne par table dans casino_rl_tables ---- */

/** Verrouille la table, fait avancer le temps, laisse $fn agir, verse ce que la table doit, puis enregistre. */
function rlt_update(int $id, callable $fn)
{
    db()->beginTransaction();
    try {
        $row = one('SELECT * FROM casino_rl_tables WHERE id = ? FOR UPDATE', [$id]);
        if (!$row) { db()->rollBack(); abort(404, 'Cette table n\'existe pas.'); }
        $t = json_decode($row['state'], true);
        $before = $t;
        $now = microtime(true);
        rlt_tick($t, $now);
        $out = $fn($t, $now, $row);
        foreach ($t['pay'] as $p) chips_move($p['u'], $p['n'], 'roulette', $row['name'] . ' : ' . $p['note']);
        $t['pay'] = [];
        if ($t['phase'] === 'done' && ($before['phase'] !== 'done' || $before['round'] !== $t['round'])) foreach ($t['res'] as $u => $r) {
            foreach (ach_apply((int) $u, ach_roulette($t['last'][$u] ?? [], (int) $t['n'], (int) $r['win'])) as $k) rlt_say($t, ach_line($r['name'], $k));
            ach_ruin_check((int) $u);
        }
        if ($t !== $before) {
            $t['v']++;
            run('UPDATE casino_rl_tables SET state = ? WHERE id = ?', [json_encode($t), $id]);
        }
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
function rlt_tables(): array
{
    $out = [];
    $now = microtime(true);
    foreach (all('SELECT * FROM casino_rl_tables ORDER BY id') as $r) {
        $t = json_decode($r['state'], true);
        $out[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'min' => $t['min'], 'max' => $t['max'], 'players' => rlt_players($t, $now)];
    }
    return $out;
}

/* ---- Le Mur à plusieurs : une ligne par table dans casino_mur_tables ---- */

/** Verrouille la table, fait avancer le temps, laisse $fn agir, verse ce que la table doit, puis enregistre. */
function mur_update(int $id, callable $fn)
{
    db()->beginTransaction();
    try {
        $row = one('SELECT * FROM casino_mur_tables WHERE id = ? FOR UPDATE', [$id]);
        if (!$row) { db()->rollBack(); abort(404, 'Cette table n\'existe pas.'); }
        $t = json_decode($row['state'], true);
        $before = $t;
        $now = microtime(true);
        mur_tick($t, $now);
        $out = $fn($t, $now, $row);
        foreach ($t['pay'] as $p) chips_move($p['u'], $p['n'], 'mur', $row['name'] . ' : ' . $p['note']);
        $t['pay'] = [];
        if ($t['phase'] === 'fall' && ($before['phase'] !== 'fall' || $before['round'] !== $t['round'])) foreach ($t['res'] as $u => $r) {
            foreach (ach_apply((int) $u, ach_mur($r['out'], (int) $t['x'], (int) $r['bet'], (int) $r['win'])) as $k) mur_say($t, ach_line($r['name'], $k));
            ach_ruin_check((int) $u);
        }
        if ($t !== $before) {
            $t['v']++;
            run('UPDATE casino_mur_tables SET state = ? WHERE id = ?', [json_encode($t), $id]);
        }
        db()->commit();
        return $out;
    } catch (Throwable $e) {
        if (db()->inTransaction()) db()->rollBack();
        throw $e;
    }
}
function mur_tables(): array
{
    $out = [];
    $now = microtime(true);
    foreach (all('SELECT * FROM casino_mur_tables ORDER BY id') as $r) {
        $t = json_decode($r['state'], true);
        $out[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'min' => $t['min'], 'max' => $t['max'], 'players' => rlt_players($t, $now)];
    }
    return $out;
}

/** Secondes avant que ce joueur puisse relancer un screamer (d'après le journal, horloge de la base). */
function scream_user_wait(int $user): int
{
    $ago = val("SELECT TIMESTAMPDIFF(SECOND, MAX(at), NOW()) FROM casino_log WHERE user_id = ? AND game = 'screamer'", [$user]);
    return $ago === null || $ago === false ? 0 : max(0, SCREAM_USER_WAIT - (int) $ago);
}

/* ---- Chat des tables ($game : poker ou blackjack) ---- */
/** Enregistre un message ; renvoie l'erreur à montrer, ou null. */
function table_chat_post(string $game, int $table, array $user, string $text): ?string
{
    $text = table_chat_clean($text);
    if ($text === '') return 'Écris un message.';
    if (!empty($user['is_muted'])) return 'Un admin t\'a rendu muet.';
    if ((int) val('SELECT COUNT(*) FROM casino_chat WHERE user_id = ? AND at > NOW() - INTERVAL 10 SECOND', [$user['id']]) >= TABLE_CHAT_BURST) return 'Doucement, attends quelques secondes.';
    run('INSERT INTO casino_chat (game, table_id, user_id, body) VALUES (?, ?, ?, ?)', [$game, $table, $user['id'], $text]);
    return null;
}
/** Les derniers messages d'une table, du plus ancien au plus récent, avec la couleur de nom achetée à la boutique. */
function table_chat(string $game, int $table): array
{
    $rows = array_reverse(all('SELECT c.id, c.user_id, c.body, c.at, u.username FROM casino_chat c JOIN users u ON u.id = c.user_id WHERE c.game = ? AND c.table_id = ? ORDER BY c.id DESC LIMIT ' . TABLE_CHAT_SHOW, [$game, $table]));
    $looks = shop_looks(array_column($rows, 'user_id'));
    return array_map(function ($r) use ($looks) {
        return ['id' => (int) $r['id'], 'u' => (int) $r['user_id'], 'name' => $r['username'], 'text' => $r['body'], 'at' => date('H:i', strtotime($r['at'])), 'color' => $looks[(int) $r['user_id']]['color'] ?? null];
    }, $rows);
}

/* ---- Boutique (catalogue dans casino_shop.php) ---- */
/** Les objets d'un membre : [objet => true]. */
function shop_owned(int $user): array
{
    return array_fill_keys(array_column(all('SELECT item FROM casino_items WHERE user_id = ?', [$user]), 'item'), true);
}
/** Ce qu'un membre porte : [rayon => objet]. */
function shop_worn(int $user): array
{
    return array_column(all('SELECT slot, item FROM casino_equip WHERE user_id = ?', [$user]), 'item', 'slot');
}

/** Achète un objet (et le porte tout de suite). Renvoie un message d'erreur, ou null. */
function shop_buy(int $user, string $id): ?string
{
    $item = shop_item($id);
    if (!$item) return 'Cet objet n\'existe pas.';
    [$slot, $name, $price] = $item;
    $db = db();
    $db->beginTransaction();
    try {
        if (!run('INSERT IGNORE INTO casino_items (user_id, item) VALUES (?, ?)', [$user, $id])->rowCount()) { $db->rollBack(); return 'Tu l\'as déjà.'; }
        // Le solde ne descend pas sous le seuil du refill : on paie avec ses gains.
        if (!chips_move($user, -$price, 'boutique', $name, CASINO_REFILL)) {
            $db->rollBack();
            $spare = max(0, chips($user) - CASINO_REFILL);
            return 'Il te faut ' . fmt_chips($price) . ' jetons au-delà des ' . fmt_chips(CASINO_REFILL) . ' du refill (tu en as ' . fmt_chips($spare) . ').';
        }
        if (in_array($slot, SHOP_SLOTS, true)) run('REPLACE INTO casino_equip (user_id, slot, item) VALUES (?, ?, ?)', [$user, $slot, $id]);
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
    return null;
}

/** Porte un objet qu'on a, ou retire celui du rayon ($id = '' avec $slot). */
function shop_wear(int $user, string $id, string $slot = ''): ?string
{
    if ($id === '') {
        if (!in_array($slot, SHOP_SLOTS, true)) return 'Rayon inconnu.';
        run('DELETE FROM casino_equip WHERE user_id = ? AND slot = ?', [$user, $slot]);
        return null;
    }
    $item = shop_item($id);
    if (!$item || !in_array($item[0], SHOP_SLOTS, true)) return 'Cet objet ne se porte pas.';
    if (!val('SELECT 1 FROM casino_items WHERE user_id = ? AND item = ?', [$user, $id])) return 'Achète-le d\'abord.';
    run('REPLACE INTO casino_equip (user_id, slot, item) VALUES (?, ?, ?)', [$user, $item[0], $id]);
    return null;
}

/** L'allure de plusieurs membres : [membre => ['frame' => 'or', 'title' => 'Requin', 'color' => 'glace']]. */
function shop_looks(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (!$ids) return [];
    $out = [];
    $keys = ['cadre' => 'frame', 'titre' => 'title', 'couleur' => 'color'];
    foreach (all('SELECT user_id, slot, item FROM casino_equip WHERE user_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $r) {
        $item = shop_item($r['item']);
        if ($item && isset($keys[$r['slot']])) $out[(int) $r['user_id']][$keys[$r['slot']]] = $item[4];
    }
    return $out;
}
/** Le pack d'emotes est-il à lui ? */
function shop_has(int $user, string $id): bool { return (bool) val('SELECT 1 FROM casino_items WHERE user_id = ? AND item = ?', [$user, $id]); }

/* ---- Succès (catalogue et règles dans casino_ach.php) ---- */
/** Débloque des succès ; renvoie ceux qui sont nouveaux. Leur récompense (ACH_CHIPS) attend d'être réclamée (ach_claim). */
function ach_grant(int $user, array $keys): array
{
    $new = [];
    foreach (array_unique($keys) as $k) if (isset(ACHIEVEMENTS[$k]) && run('INSERT IGNORE INTO casino_ach (user_id, ach) VALUES (?, ?)', [$user, $k])->rowCount()) $new[] = $k;
    return $new;
}
/** Les récompenses pas encore réclamées : [succès => jetons], dans l'ordre du déblocage. */
function ach_unclaimed(int $user): array
{
    $out = [];
    foreach (array_column(all('SELECT ach FROM casino_ach WHERE user_id = ? AND paid = 0 ORDER BY at, ach', [$user]), 'ach') as $k) if (ACH_CHIPS[$k] ?? 0) $out[$k] = ACH_CHIPS[$k];
    return $out;
}
/** Verse la récompense de ces succès, s'ils sont débloqués et pas encore réclamés ; renvoie le total versé. */
function ach_claim(int $user, array $keys): int
{
    $total = 0;
    foreach (array_unique($keys) as $k) {
        $prize = ACH_CHIPS[$k] ?? 0;
        // La condition paid = 0 fait qu'un double clic ou deux onglets ne paient qu'une fois.
        if (!$prize || !run('UPDATE casino_ach SET paid = 1 WHERE user_id = ? AND ach = ? AND paid = 0', [$user, $k])->rowCount()) continue;
        chips_move($user, $prize, 'succes', ACHIEVEMENTS[$k][2]);
        $total += $prize;
    }
    return $total;
}
/** Ajoute aux compteurs ([compteur => n]) et débloque les paliers passés ; renvoie les nouveaux succès. */
function ach_count(int $user, array $count): array
{
    $keys = [];
    foreach ($count as $stat => $n) {
        run('INSERT INTO casino_stats (user_id, stat, n) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE n = n + VALUES(n)', [$user, $stat, $n]);
        $to = (int) val('SELECT n FROM casino_stats WHERE user_id = ? AND stat = ?', [$user, $stat]);
        $keys = array_merge($keys, ach_steps($stat, $to - $n, $to));
    }
    return ach_grant($user, $keys);
}
/** Enregistre ce qu'une partie a débloqué (['keys' => [...], 'count' => [...]]) ; renvoie les nouveaux succès. */
function ach_apply(int $user, array $r): array { return array_merge(ach_grant($user, $r['keys']), ach_count($user, $r['count'])); }
/** La ligne du journal d'une table quand un joueur débloque un succès. */
function ach_line(string $name, string $key): string { return '🏆 ' . $name . ' débloque « ' . ACHIEVEMENTS[$key][2] . ' »' . (ACH_CHIPS[$key] ?? 0 ? ' (+' . ACH_CHIPS[$key] . ' jetons à réclamer)' : '') . '.'; }

/** Succès liés au porte-monnaie : fortune, don, boutique, screamer. Appelé à chaque mouvement de jetons. */
function ach_after_move(int $user, string $game, int $delta): void
{
    if ($delta > 0) {
        run('UPDATE casino_wallets SET broke = 0 WHERE user_id = ? AND broke = 1 AND chips >= ?', [$user, ACH_BROKE]);
        if ($rich = ach_wealth((int) val('SELECT chips FROM casino_wallets WHERE user_id = ?', [$user]))) ach_grant($user, $rich);
    } elseif (in_array($game, ['don', 'boutique', 'screamer'], true)) {
        ach_grant($user, [$game]);
    }
}
/**
 * Après une partie réglée : qui n'a plus de quoi miser (et pas de tapis sur une table de poker) est ruiné.
 * Une seule fois par chute : il faut repasser au-dessus (gain, don, refill) pour que la suivante compte.
 */
function ach_ruin_check(int $user): void
{
    if (run('UPDATE casino_wallets SET broke = 1 WHERE user_id = ? AND broke = 0 AND chips < ? AND table_id IS NULL', [$user, ACH_BROKE])->rowCount()) ach_count($user, ['ruine' => 1]);
}
/** Fin d'une main de poker (pas encore vue finie avant cette mise à jour) : succès de chaque joueur, annoncés à la table. */
function ach_poker_done(array &$t, array $before): void
{
    $h = $t['hand'] ?? null;
    if (!$h || !$h['over'] || (($before['hand']['over'] ?? false) && ($before['hand']['n'] ?? 0) === $h['n'])) return;
    foreach (ach_poker($h) as $u => $r) {
        $seat = poker_seat_of($t, (int) $u);
        foreach (ach_apply((int) $u, $r) as $k) if ($seat !== null) poker_say($t, ach_line($t['seats'][$seat]['name'], $k));
    }
}

/** Les succès d'un membre : [succès => date]. */
function ach_of(int $user): array
{
    return array_column(all('SELECT ach, at FROM casino_ach WHERE user_id = ? ORDER BY at, ach', [$user]), 'at', 'ach');
}
/** Où en sont ses compteurs : [compteur => n], plus son solde. */
function ach_progress(int $user): array
{
    return array_map('intval', array_column(all('SELECT stat, n FROM casino_stats WHERE user_id = ?', [$user]), 'n', 'stat')) + ['solde' => (int) (val('SELECT chips FROM casino_wallets WHERE user_id = ?', [$user]) ?: 0)];
}
/** Combien de membres ont chaque succès : [succès => n]. */
function ach_holders(): array
{
    return array_map('intval', array_column(all('SELECT a.ach, COUNT(*) AS n FROM casino_ach a JOIN users u ON u.id = a.user_id WHERE u.is_approved = 1 GROUP BY a.ach'), 'n', 'ach'));
}
/** Les succès pas encore annoncés au membre (une notification chacun), marqués comme vus. */
function ach_unseen(int $user): array
{
    $keys = array_column(all('SELECT ach FROM casino_ach WHERE user_id = ? AND seen = 0 ORDER BY at, ach LIMIT 5', [$user]), 'ach');
    if (!$keys) return [];
    run('UPDATE casino_ach SET seen = 1 WHERE user_id = ? AND ach IN (' . implode(',', array_fill(0, count($keys), '?')) . ')', array_merge([$user], $keys));
    return array_values(array_map(function ($k) { return ['key' => $k, 'icon' => ACHIEVEMENTS[$k][1], 'name' => ACHIEVEMENTS[$k][2], 'text' => ACHIEVEMENTS[$k][3], 'chips' => ACH_CHIPS[$k] ?? 0]; }, array_filter($keys, function ($k) { return isset(ACHIEVEMENTS[$k]); })));
}

/* ---- Tables actives : le widget à droite de la page Casino (rafraîchi par /api/casino/tables) ---- */

/** Les tables où il y a du monde, la partie en cours d'abord, avec leurs joueurs ; et combien de tables sont vides. */
function active_tables(): array
{
    $now = microtime(true);
    $out = []; $ids = []; $total = 0;
    foreach (['poker' => 'casino_tables', 'blackjack' => 'casino_bj_tables', 'roulette' => 'casino_rl_tables', 'mur' => 'casino_mur_tables'] as $game => $db) {
        foreach (all("SELECT id, name, state FROM $db ORDER BY id") as $r) {
            $total++;
            $t = json_decode($r['state'], true);
            $live = table_live($game, $t, $now);
            if (!$live['people']) continue;
            $room = room_of($game, (int) $r['id']);
            $out[] = ['game' => $game, 'id' => (int) $r['id'], 'name' => $r['name'], 'room' => $room['name'] ?? null, 'roomkey' => $room['key'] ?? null, 'seats' => isset($t['seats']) ? count($t['seats']) : null] + $live;
            $ids = array_merge($ids, array_keys($live['people']));
        }
    }
    usort($out, function ($a, $b) { return [$b['live'], count($b['people'])] <=> [$a['live'], count($a['people'])]; });
    $users = [];
    if ($ids) {
        $ids = array_values(array_unique($ids));
        $users = array_column(all('SELECT id, username, profile_picture FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids), null, 'id');
        $looks = shop_looks($ids);
        foreach ($users as $id => &$u) $u['look'] = $looks[$id] ?? [];
        unset($u);
    }
    return ['tables' => $out, 'users' => $users, 'empty' => $total - count($out)];
}
/** Le contenu du widget : une carte par table active, qui mène à la table. */
function active_tables_html(): string
{
    $a = active_tables();
    $games = ['poker' => ['Poker', '♥', 'red'], 'blackjack' => ['Blackjack', '♠', ''], 'roulette' => ['Roulette', '◉', 'red'], 'mur' => ['Le Mur', '❄', 'ice']];
    $me = (int) me()['id'];
    $h = '';
    foreach ($a['tables'] as $t) {
        [$label, $glyph, $tone] = $games[$t['game']];
        $n = count($t['people']);
        $where = $label . ($t['room'] ? ' · ' . $t['room'] : '') . ' · ' . ($t['seats'] ? $n . '/' . $t['seats'] : plural($n, 'joueur'));
        $people = '';
        foreach ($t['people'] as $id => $name) {
            $u = $a['users'][$id] ?? ['username' => $name, 'profile_picture' => null, 'look' => []];
            $people .= '<li' . ($id === $me ? ' class="me"' : '') . '>' . avatar($u, 'xs' . (isset($u['look']['frame']) ? ' fr-' . $u['look']['frame'] : '')) . shop_name($u['username'], $u['look'], false) . '</li>';
        }
        $h .= '<li><a class="ltable' . ($t['roomkey'] ? ' room-' . $t['roomkey'] : '') . ($t['live'] ? ' live' : '') . (isset($t['people'][$me]) ? ' mine' : '') . '" href="/casino/' . $t['game'] . '/' . $t['id'] . '">'
            . '<span class="ltop"><span class="glyph ' . $tone . '" aria-hidden="true">' . $glyph . '</span><strong>' . e($t['name']) . '</strong><span class="lstat">' . e($t['status']) . '</span></span>'
            . '<small class="lwhere">' . e($where) . '</small><ul class="lpeople">' . $people . '</ul></a></li>';
    }
    $empty = $a['empty'] ? plural($a['empty'], 'table libre', 'tables libres') : 'Toutes les tables sont prises';
    if (!$h) return '<p class="lnone">Personne ne joue en ce moment. ' . e($empty) . ' : lance la partie !</p>';
    return '<ul class="ltables">' . $h . '</ul><p class="lfree">' . e($empty) . '</p>';
}
