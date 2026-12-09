<?php
/**
 * Connexion. Le dernier utilisateur connecté sur ce poste est mémorisé (cookie) :
 * sa photo et son prénom s'affichent ; « Ce n'est pas vous ? » permet de changer de compte.
 */
require __DIR__ . '/includes/bootstrap.php';
const LAST_COOKIE = 'mfh_last_user';

$token = preg_match('/^[a-f0-9]{32}$/', $_COOKIE[LAST_COOKIE] ?? '') ? $_COOKIE[LAST_COOKIE] : null;
$last = $token ? row('SELECT id, nom, login, photo FROM users WHERE login_token = ? AND actif = 1', [$token]) : null;

// Photo du dernier utilisateur (servie uniquement grâce au cookie de ce poste)
if (isset($_GET['avatar'])) {
    if (!$last || !$last['photo']) { http_response_code(404); exit; }
    header('Cache-Control: private, max-age=300');
    send_stored_file($last['photo'], 'avatar.jpg', true);
}
if (isset($_GET['switch'])) {
    setcookie(LAST_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    redirect('login.php');
}
if (current_user()) redirect('dashboard.php');

$error = '';
if (is_post()) {
    check_csrf();
    $login = trim($_POST['login'] ?? '');
    $_SESSION['login_attempts'] = $_SESSION['login_attempts'] ?? 0;
    if ($_SESSION['login_attempts'] >= 5 && ($_SESSION['login_lock'] ?? 0) > time()) {
        $error = 'Trop de tentatives. Réessayez dans quelques minutes.';
    } else {
        $u = row('SELECT * FROM users WHERE login = ? AND actif = 1', [$login]);
        if ($u && password_verify($_POST['password'] ?? '', $u['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $u['id'];
            $_SESSION['last_activity'] = time();
            $_SESSION['login_attempts'] = 0;
            $tk = bin2hex(random_bytes(16));
            q('UPDATE users SET last_login = NOW(), login_token = ? WHERE id = ?', [$tk, $u['id']]);
            setcookie(LAST_COOKIE, $tk, ['expires' => time() + 365 * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
            log_action('CONNEXION', $u['login']);
            if ($u['role'] !== 'direction') backup_auto();
            redirect('dashboard.php');
        }
        $_SESSION['login_attempts']++;
        if ($_SESSION['login_attempts'] >= 5) $_SESSION['login_lock'] = time() + 300;
        log_action('CONNEXION_ECHEC', $login);
        $error = 'Identifiant ou mot de passe incorrect.';
    }
}
$prenom = $last ? explode(' ', trim($last['nom']))[0] : '';
?><!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Connexion — <?= e(APP_NAME) ?></title>
<link rel="icon" href="assets/img/favicon.png">
<link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="assets/vendor/icons/bootstrap-icons.min.css">
<link rel="stylesheet" href="assets/css/app.css"></head>
<body>
<div class="login-page">
  <img src="<?= APP_LOGO ?>" class="login-logo" alt="<?= e(APP_CLIENT) ?>">
  <div class="login-box">
    <div class="login-avatar">
      <?php if ($last && $last['photo']): ?><img src="login.php?avatar=1" alt="">
      <?php elseif ($last): ?><span class="ini"><?= e(mb_strtoupper(mb_substr($last['nom'], 0, 1))) ?></span>
      <?php else: ?><i class="bi bi-person-fill"></i><?php endif; ?>
    </div>
    <?php if ($last): ?>
      <h1>Bonjour <?= e($prenom) ?> 👋</h1>
      <div class="sub">Saisissez votre mot de passe pour continuer</div>
    <?php else: ?>
      <h1><?= e(APP_NAME) ?></h1>
      <div class="sub"><?= e(APP_SUBTITLE) ?></div>
    <?php endif; ?>
    <?php if (isset($_GET['expired'])): ?><div class="alert alert-warning py-2 small">Session expirée, veuillez vous reconnecter.</div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <?php if ($last): ?>
        <input type="hidden" name="login" value="<?= e($last['login']) ?>">
      <?php else: ?>
        <div class="mb-3"><input name="login" class="form-control" placeholder="Identifiant" required autofocus value="<?= e($_POST['login'] ?? '') ?>"></div>
      <?php endif; ?>
      <div class="mb-4"><input name="password" type="password" class="form-control" placeholder="Mot de passe" required <?= $last ? 'autofocus' : '' ?>></div>
      <button class="btn btn-login">SE CONNECTER</button>
    </form>
    <div class="links d-flex justify-content-center gap-3">
      <a href="#" onclick="document.getElementById('oubli').classList.toggle('d-none');return false;">Mot de passe oublié ?</a>
      <?php if ($last): ?><a href="login.php?switch=1">Ce n'est pas vous ?</a><?php endif; ?>
    </div>
    <div id="oubli" class="alert alert-light border small mt-3 mb-0 d-none"><i class="bi bi-info-circle me-1"></i>Contactez le Super admin pour réinitialiser votre mot de passe.</div>
  </div>
  <div class="login-foot"><b><?= e(APP_NAME) ?></b> · <?= e(APP_SUBTITLE) ?><br><?= e(APP_COPYRIGHT) ?></div>
</div>
</body></html>
