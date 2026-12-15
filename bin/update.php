<?php
// Ajoute à la base ce dont les nouvelles fonctions ont besoin. Peut être relancé sans risque.
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
db()->exec('CREATE TABLE IF NOT EXISTS game_plays (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, game VARCHAR(20) NOT NULL, score INT NOT NULL DEFAULT 0, state MEDIUMTEXT NOT NULL, started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, finished_at DATETIME NULL, KEY (game, finished_at), KEY (user_id, game)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
// Casino
db()->exec('CREATE TABLE IF NOT EXISTS casino_wallets (user_id INT PRIMARY KEY, chips BIGINT NOT NULL, refilled_at DATETIME NOT NULL, table_id INT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
db()->exec('CREATE TABLE IF NOT EXISTS casino_log (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, game VARCHAR(12) NOT NULL, delta BIGINT NOT NULL, balance BIGINT NOT NULL, note VARCHAR(120) NOT NULL DEFAULT \'\', at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (user_id, id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
db()->exec('CREATE TABLE IF NOT EXISTS casino_tables (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL, state MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
// Tables de poker : nom, petite et grosse blinde. Pour en ajouter une, ajouter une ligne et relancer ce script.
foreach ([1 => ['La Taverne', 5, 10], 2 => ['Le Donjon', 25, 50], 3 => ['Tel Aviv', 10, 20], 4 => ['Eilat', 25, 50]] as $id => [$name, $sb, $bb])
    run('INSERT IGNORE INTO casino_tables (id, name, state) VALUES (?, ?, ?)', [$id, $name, json_encode(poker_new($sb, $bb, table_seats('poker', $id)))]);
db()->exec('CREATE TABLE IF NOT EXISTS casino_bj_tables (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL, state MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
// Tables de blackjack à plusieurs : nom, mise minimum et maximum.
foreach ([1 => ['La Grande Salle', 5, 250], 2 => ['Les Cryptes', 25, 1000], 3 => ['Jérusalem', 10, 500], 4 => ['Jaffa', 25, 1000]] as $id => [$name, $min, $max])
    run('INSERT IGNORE INTO casino_bj_tables (id, name, state) VALUES (?, ?, ?)', [$id, $name, json_encode(bjt_new($min, $max, table_seats('blackjack', $id)))]);
// Les tables déjà là reçoivent les places qui leur manquent (celles des rooms en ont une de plus), sans déranger ceux qui jouent.
foreach (['poker' => 'casino_tables', 'blackjack' => 'casino_bj_tables'] as $game => $sqlTable) {
    foreach (array_column(all("SELECT id FROM $sqlTable"), 'id') as $id) {
        db()->beginTransaction();
        $t = json_decode((string) val("SELECT state FROM $sqlTable WHERE id = ? FOR UPDATE", [$id]), true);
        $want = table_seats($game, (int) $id);
        if ($t && count($t['seats']) < $want) {
            $t['seats'] = array_pad($t['seats'], $want, null);
            $t['v']++;
            run("UPDATE $sqlTable SET state = ? WHERE id = ?", [json_encode($t), $id]);
            echo "Table $game $id : $want places.\n";
        }
        db()->commit();
    }
}
// Tables de roulette à plusieurs : nom, mise totale minimum et maximum par joueur et par tour.
db()->exec('CREATE TABLE IF NOT EXISTS casino_rl_tables (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL, state MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
foreach ([1 => ['Le Moulin', 1, 500], 2 => ['Haïfa', 5, 2000]] as $id => [$name, $min, $max])
    run('INSERT IGNORE INTO casino_rl_tables (id, name, state) VALUES (?, ?, ?)', [$id, $name, json_encode(rlt_new($min, $max))]);
// Tables du Mur : nom, mise minimum et maximum par joueur et par montée.
db()->exec('CREATE TABLE IF NOT EXISTS casino_mur_tables (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL, state MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
foreach ([1 => ['Châteaunoir', 1, 500], 2 => ['Massada', 5, 2000]] as $id => [$name, $min, $max])
    run('INSERT IGNORE INTO casino_mur_tables (id, name, state) VALUES (?, ?, ?)', [$id, $name, json_encode(mur_new($min, $max))]);
// Boutique du casino : les objets achetés, et ceux qu'on porte (un par rayon).
db()->exec('CREATE TABLE IF NOT EXISTS casino_items (user_id INT NOT NULL, item VARCHAR(30) NOT NULL, bought_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (user_id, item)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
db()->exec('CREATE TABLE IF NOT EXISTS casino_equip (user_id INT NOT NULL, slot VARCHAR(12) NOT NULL, item VARCHAR(30) NOT NULL, PRIMARY KEY (user_id, slot)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
// Chat des tables de poker et de blackjack
db()->exec('CREATE TABLE IF NOT EXISTS casino_chat (id INT AUTO_INCREMENT PRIMARY KEY, game VARCHAR(10) NOT NULL, table_id INT NOT NULL, user_id INT NOT NULL, body VARCHAR(300) NOT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, KEY (game, table_id, id), KEY (user_id, at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
// Succès du casino : ceux qu'on a, les compteurs (blackjacks, pots, pleins, ruines), et le drapeau « ruiné » du porte-monnaie.
db()->exec('CREATE TABLE IF NOT EXISTS casino_ach (user_id INT NOT NULL, ach VARCHAR(20) NOT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, seen TINYINT NOT NULL DEFAULT 0, PRIMARY KEY (user_id, ach), KEY (ach)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
db()->exec('CREATE TABLE IF NOT EXISTS casino_stats (user_id INT NOT NULL, stat VARCHAR(12) NOT NULL, n INT NOT NULL DEFAULT 0, PRIMARY KEY (user_id, stat)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
db()->exec('ALTER TABLE casino_wallets ADD COLUMN IF NOT EXISTS broke TINYINT NOT NULL DEFAULT 0');
// Roue du jour : le jour du dernier tour et la case tirée.
db()->exec('ALTER TABLE casino_wallets ADD COLUMN IF NOT EXISTS wheel_on DATE NULL, ADD COLUMN IF NOT EXISTS wheel_seg TINYINT NULL');
// Aides de la banque (15/12/2026) : le jour du dernier cashback réclamé et du dernier coup de pouce.
db()->exec('ALTER TABLE casino_wallets ADD COLUMN IF NOT EXISTS cashback_on DATE NULL, ADD COLUMN IF NOT EXISTS pouce_on DATE NULL');
// Ce que le journal permet de retrouver pour ceux qui jouaient déjà, sans notification. Relancer ne compte rien deux fois.
run("INSERT IGNORE INTO casino_stats (user_id, stat, n) SELECT user_id, 'blackjack', COUNT(*) FROM casino_log WHERE game = 'blackjack' AND note LIKE '%blackjack%' GROUP BY user_id");
foreach (ACH_STEPS['blackjack'] as $step => $key)
    run("INSERT IGNORE INTO casino_ach (user_id, ach, seen) SELECT user_id, ?, 1 FROM casino_stats WHERE stat = 'blackjack' AND n >= ?", [$key, $step]);
foreach (['don', 'boutique', 'screamer'] as $game)
    run("INSERT IGNORE INTO casino_ach (user_id, ach, seen) SELECT DISTINCT user_id, ?, 1 FROM casino_log WHERE game = ? AND delta < 0", [$game, $game]);
foreach (ACH_WEALTH as $step => $key)
    run("INSERT IGNORE INTO casino_ach (user_id, ach, seen) SELECT user_id, ?, 1 FROM casino_log GROUP BY user_id HAVING MAX(balance) >= ?", [$key, $step]);
// Récompenses des succès (15/12/2026) : paid = 0 tant que le joueur n'a pas réclamé ses jetons sur la page des succès.
// Les succès déjà débloqués arrivent à 0 : leurs jetons sont à réclamer eux aussi.
db()->exec('ALTER TABLE casino_ach ADD COLUMN IF NOT EXISTS paid TINYINT NOT NULL DEFAULT 0');
// Paris entre membres (15/12/2026) : le pari, retrouvé par son code (le lien à partager), et les mises.
// status : open, closed (fermé à la main), won (réglé), void (annulé, remboursé), dust (« Bite the dust », mises perdues).
db()->exec("CREATE TABLE IF NOT EXISTS casino_bets (id INT AUTO_INCREMENT PRIMARY KEY, code CHAR(8) NOT NULL UNIQUE, user_id INT NOT NULL, question VARCHAR(140) NOT NULL, details VARCHAR(500) NOT NULL DEFAULT '', options TEXT NOT NULL, listed TINYINT NOT NULL DEFAULT 1, closes_at DATETIME NULL, status VARCHAR(6) NOT NULL DEFAULT 'open', winner TINYINT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, settled_at DATETIME NULL, KEY (status, listed), KEY (user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
db()->exec('CREATE TABLE IF NOT EXISTS casino_bet_stakes (bet_id INT NOT NULL, user_id INT NOT NULL, opt TINYINT NOT NULL, amount BIGINT NOT NULL, payout BIGINT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (bet_id, user_id, opt), KEY (user_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
// Historique des jetons (15/12/2026) : résumés de casino_log pour les courbes et les bilans (voir app/casino_histo.php).
// histo = 1 : la ligne est déjà dans les résumés. Index : « at » pour trouver le début d'une période, « game » pour les « Bite the dust ».
db()->exec('ALTER TABLE casino_log ADD COLUMN IF NOT EXISTS histo TINYINT NOT NULL DEFAULT 0, ADD INDEX IF NOT EXISTS histo (histo), ADD INDEX IF NOT EXISTS at (at), ADD INDEX IF NOT EXISTS game (game, id)');
db()->exec('CREATE TABLE IF NOT EXISTS casino_curve (res INT NOT NULL, b INT NOT NULL, user_id INT NOT NULL, t INT NOT NULL, balance BIGINT NOT NULL, log_id INT NOT NULL, PRIMARY KEY (res, user_id, b), KEY (res, b)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
db()->exec('CREATE TABLE IF NOT EXISTS casino_days (user_id INT NOT NULL, d DATE NOT NULL, game VARCHAR(12) NOT NULL, n INT NOT NULL, sortie BIGINT NOT NULL, entree BIGINT NOT NULL, hi BIGINT NOT NULL, lo BIGINT NOT NULL, PRIMARY KEY (user_id, d, game), KEY (d)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
histo_sync(); // la première fois, résume tout casino_log
echo "Base à jour.\n";
