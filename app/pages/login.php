<?php
if (me()) redirect('/');
$error = '';
if (is_post()) {
    $name = post('username');
    $pass = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (too_many('login', $name, 8, 40)) $error = 'Trop d\'essais. Attends 15 minutes avant de recommencer.';
    else {
        $u = one('SELECT * FROM users WHERE username = ?', [$name]);
        // Vérification faite même si le pseudo n'existe pas, pour que le temps de réponse ne trahisse rien.
        $ok = password_ok($pass, $u['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');
        if (!$u || !$ok) { count_attempt('login', $name); $error = 'Pseudo ou mot de passe incorrect.'; }
        elseif (!$u['is_approved']) $error = 'Ton compte attend encore la validation d\'un admin.';
        else {
            if (strpos($u['password'], 'legacy:') === 0 || password_needs_rehash($u['password'], PASSWORD_DEFAULT)) $u['password'] = set_password((int) $u['id'], $pass);
            $next = $_SESSION['next'] ?? '/';
            unset($_SESSION['next']);
            sign_in($u);
            redirect(preg_match('~^/(?![/\\\\]|media/|api/)~', $next) ? $next : '/');
        }
    }
}
layout_start('Connexion', ['bare' => true, 'class' => 'gate']); ?>
<div class="gatebox">
  <img src="/assets/loup.png" alt="" width="96" height="96">
  <h1 class="name">Winterfell</h1>
  <?php if ($error): ?><p class="flash err" role="alert"><?= e($error) ?></p><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Pseudo<input name="username" autocomplete="username" required autofocus value="<?= e(post('username')) ?>"></label>
    <label>Mot de passe<input name="password" type="password" autocomplete="current-password" required></label>
    <button class="btn primary">Entrer</button>
  </form>
  <p>Pas encore de compte ? <a href="/inscription">Demander un accès</a></p>
</div>
<?php layout_end();
