<?php
if (me()) redirect('/');
$error = '';
$captcha = config('captcha');
if (is_post()) {
    $name = post('username');
    $pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (too_many('register', '', 6, 6)) $error = 'Trop de demandes. Réessaie dans 15 minutes.';
    elseif (!preg_match('/^[\p{L}\p{N}_. \-]{3,30}$/u', $name)) $error = 'Pseudo : 3 à 30 lettres, chiffres, espaces, points ou tirets.';
    elseif (mb_strlen($pass) < 8) $error = 'Mot de passe : 8 caractères minimum.';
    elseif (post('captcha') !== $captcha['answer']) { count_attempt('register', ''); $error = 'Mauvaise réponse. Tu es sûr de connaître le groupe ?'; }
    elseif (val('SELECT 1 FROM users WHERE username = ?', [$name])) $error = 'Ce pseudo est déjà pris.';
    else {
        count_attempt('register', '');
        run('INSERT INTO users (username, password, is_approved) VALUES (?, ?, 0)', [$name, password_hash($pass, PASSWORD_DEFAULT)]);
        flash('Demande envoyée. Un admin doit valider ton compte avant ta première connexion.');
        redirect('/connexion');
    }
}
layout_start('Demander un accès', ['bare' => true, 'class' => 'gate']); ?>
<div class="gatebox">
  <img src="/assets/loup.png" alt="" width="96" height="96">
  <h1>Demander un accès</h1>
  <?php if ($error): ?><p class="flash err" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Pseudo<input name="username" autocomplete="username" required minlength="3" maxlength="30" value="<?= e(post('username')) ?>"></label>
    <label>Mot de passe<small>8 caractères minimum</small><input name="password" type="password" autocomplete="new-password" required minlength="8"></label>
    <label><?= e($captcha['question']) ?><input name="captcha" required autocomplete="off"></label>
    <button class="btn primary">Envoyer la demande</button>
  </form>
  <p>Déjà membre ? <a href="/connexion">Se connecter</a></p>
</div>
<?php layout_end();
