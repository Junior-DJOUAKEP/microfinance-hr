<?php
/**
 * Installeur de MicroFinance HR : crée la base, les tables, les données initiales et le Super admin.
 */
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/app.php';
$cfgFile = dirname(__DIR__) . '/config/database.php';
$done = file_exists($cfgFile);
$errors = [];
$ok = false;

if (!$done && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $host = trim($_POST['host'] ?? 'localhost');
    $port = (int)($_POST['port'] ?? 3306);
    $name = preg_replace('/[^a-zA-Z0-9_]/', '', $_POST['dbname'] ?? 'microfinance_hr');
    $user = trim($_POST['user'] ?? 'root');
    $pass = (string)($_POST['pass'] ?? '');
    $anom = trim($_POST['admin_nom'] ?? '');
    $alog = trim($_POST['admin_login'] ?? '');
    $apwd = (string)($_POST['admin_pwd'] ?? '');
    if ($anom === '' || $alog === '') $errors[] = 'Nom et identifiant du Super admin obligatoires.';
    if (strlen($apwd) < 8) $errors[] = 'Le mot de passe du Super admin doit contenir au moins 8 caractères.';
    if (!$errors) {
        try {
            $pdo = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            $pdo->exec("USE `$name`");
            if ($pdo->query("SHOW TABLES LIKE 'users'")->fetch()) throw new Exception("La base « $name » contient déjà des tables. Choisissez une autre base ou videz-la.");
            foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/schema.sql')))) as $sql) {
                if (preg_match('/^(--[^\n]*\n?\s*)*$/', $sql)) continue;
                $pdo->exec($sql);
            }
            require_once __DIR__ . '/seed.php';
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->beginTransaction();
            seed_database($pdo, !empty($_POST['demo']));
            $pdo->prepare('INSERT INTO users (nom, login, password, role) VALUES (?, ?, ?, "superadmin")')
                ->execute([$anom, $alog, password_hash($apwd, PASSWORD_DEFAULT)]);
            if (!empty($_POST['rh_login']) && strlen((string)$_POST['rh_pwd']) >= 8) {
                $pdo->prepare('INSERT INTO users (nom, login, password, role) VALUES (?, ?, ?, "rh")')
                    ->execute([trim($_POST['rh_nom'] ?: 'Responsable RH'), trim($_POST['rh_login']), password_hash($_POST['rh_pwd'], PASSWORD_DEFAULT)]);
            }
            $pdo->commit();
            $cfg = "<?php\n// Généré par l'installeur le " . date('d/m/Y H:i') . "\n"
                . "define('DB_HOST', " . var_export($host, true) . ");\n"
                . "define('DB_PORT', " . var_export($port, true) . ");\n"
                . "define('DB_NAME', " . var_export($name, true) . ");\n"
                . "define('DB_USER', " . var_export($user, true) . ");\n"
                . "define('DB_PASS', " . var_export($pass, true) . ");\n";
            if (file_put_contents($cfgFile, $cfg) === false) throw new Exception('Impossible d\'écrire config/database.php (droits d\'écriture).');
            $ok = true;
        } catch (Throwable $e) {
            if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
            $errors[] = $e->getMessage();
        }
    }
}
$v = fn($k, $d = '') => htmlspecialchars((string)($_POST[$k] ?? $d), ENT_QUOTES);
?><!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Installation — <?= APP_NAME ?></title>
<link rel="stylesheet" href="../assets/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="../assets/css/app.css"></head>
<body class="login-bg py-4">
<div class="card" style="max-width:720px;width:100%">
  <div class="card-body p-4">
    <div class="text-center mb-3"><img src="../<?= APP_LOGO ?>" height="70" alt=""><h4 class="mt-2 mb-0"><?= APP_NAME ?></h4><small class="text-muted">Assistant d'installation</small></div>
    <?php if ($done && !$ok): ?>
      <div class="alert alert-info">L'application est déjà installée. Pour réinstaller, supprimez <code>config/database.php</code>.</div>
      <a href="../login.php" class="btn btn-brand w-100">Aller à la connexion</a>
    <?php elseif ($ok): ?>
      <div class="alert alert-success"><b>Installation terminée !</b> Vous pouvez vous connecter avec le compte Super admin créé.</div>
      <div class="alert alert-warning small mb-3">Par sécurité, supprimez ou renommez le dossier <code>install/</code> une fois l'installation validée.</div>
      <a href="../login.php" class="btn btn-brand w-100">Se connecter</a>
    <?php else: ?>
      <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= htmlspecialchars($er) ?></div><?php endforeach; ?>
      <form method="post">
        <h6 class="text-uppercase small text-muted">1. Base de données MySQL / MariaDB</h6>
        <div class="row g-2 mb-3">
          <div class="col-8"><label class="form-label">Serveur</label><input name="host" class="form-control" value="<?= $v('host', 'localhost') ?>"></div>
          <div class="col-4"><label class="form-label">Port</label><input name="port" class="form-control" value="<?= $v('port', '3306') ?>"></div>
          <div class="col-md-4"><label class="form-label">Nom de la base</label><input name="dbname" class="form-control" value="<?= $v('dbname', 'microfinance_hr') ?>"></div>
          <div class="col-md-4"><label class="form-label">Utilisateur</label><input name="user" class="form-control" value="<?= $v('user', 'root') ?>"></div>
          <div class="col-md-4"><label class="form-label">Mot de passe</label><input name="pass" type="password" class="form-control"></div>
        </div>
        <h6 class="text-uppercase small text-muted">2. Compte Super administrateur</h6>
        <div class="row g-2 mb-3">
          <div class="col-md-4"><label class="form-label">Nom complet</label><input name="admin_nom" class="form-control" required value="<?= $v('admin_nom') ?>"></div>
          <div class="col-md-4"><label class="form-label">Identifiant</label><input name="admin_login" class="form-control" required value="<?= $v('admin_login', 'superadmin') ?>"></div>
          <div class="col-md-4"><label class="form-label">Mot de passe (8+)</label><input name="admin_pwd" type="password" class="form-control" required minlength="8"></div>
        </div>
        <h6 class="text-uppercase small text-muted">3. Compte RH (facultatif)</h6>
        <div class="row g-2 mb-3">
          <div class="col-md-4"><input name="rh_nom" class="form-control" placeholder="Nom complet" value="<?= $v('rh_nom') ?>"></div>
          <div class="col-md-4"><input name="rh_login" class="form-control" placeholder="Identifiant" value="<?= $v('rh_login') ?>"></div>
          <div class="col-md-4"><input name="rh_pwd" type="password" class="form-control" placeholder="Mot de passe (8+)"></div>
        </div>
        <div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="demo" id="demo" value="1"><label class="form-check-label" for="demo">Insérer des données de démonstration (3 agences, 10 agents)</label></div>
        <button class="btn btn-brand w-100 btn-lg">Installer</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="card-footer text-center small text-muted"><?= htmlspecialchars(APP_COPYRIGHT) ?></div>
</div>
</body></html>
