<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_superadmin();
$me = current_user();

if (is_post()) {
    check_csrf();
    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($op === 'save') {
            $nom = in_str($_POST['nom'] ?? '', 150);
            $login = in_str($_POST['login'] ?? '', 60);
            $role = in_array($_POST['role'] ?? '', ['superadmin', 'rh', 'direction'], true) ? $_POST['role'] : 'rh';
            $pwd = (string)($_POST['password'] ?? '');
            if (!$nom || !$login) throw new Exception('Nom et identifiant obligatoires.');
            if (val('SELECT COUNT(*) FROM users WHERE login=? AND id<>?', [$login, $id])) throw new Exception('Cet identifiant existe déjà.');
            if ($id === (int)$me['id'] && $role !== 'superadmin') throw new Exception('Vous ne pouvez pas retirer votre propre rôle de Super admin.');
            if ($id) {
                q('UPDATE users SET nom=?, login=?, role=? WHERE id=?', [$nom, $login, $role, $id]);
                if ($pwd !== '') { if (strlen($pwd) < 8) throw new Exception('Mot de passe : 8 caractères minimum.'); q('UPDATE users SET password=? WHERE id=?', [password_hash($pwd, PASSWORD_DEFAULT), $id]); }
                log_action('UTILISATEUR_MODIF', $login, role_label($role));
            } else {
                if (strlen($pwd) < 8) throw new Exception('Mot de passe : 8 caractères minimum.');
                q('INSERT INTO users (nom, login, password, role) VALUES (?,?,?,?)', [$nom, $login, password_hash($pwd, PASSWORD_DEFAULT), $role]);
                log_action('UTILISATEUR_CREATION', $login, role_label($role));
            }
            flash('success', 'Utilisateur enregistré.');
        } elseif ($op === 'toggle') {
            if ($id === (int)$me['id']) throw new Exception('Vous ne pouvez pas désactiver votre propre compte.');
            q('UPDATE users SET actif = 1 - actif WHERE id=?', [$id]);
            log_action('UTILISATEUR_ACTIVATION', (string)val('SELECT login FROM users WHERE id=?', [$id]));
            flash('success', 'Statut du compte modifié.');
        }
    } catch (Throwable $ex) { flash('danger', e($ex->getMessage())); }
    redirect('users.php');
}
$edit = isset($_GET['edit']) ? row('SELECT * FROM users WHERE id=?', [(int)$_GET['edit']]) : null;
$pageTitle = 'Utilisateurs';
$active = 'users';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Utilisateurs</h1></div>
<div class="row g-3">
<div class="col-lg-8"><div class="card"><table class="table table-hover mb-0"><thead><tr><th>Nom</th><th>Identifiant</th><th>Rôle</th><th>Dernière connexion</th><th>État</th><th></th></tr></thead><tbody>
  <?php foreach (rows('SELECT * FROM users ORDER BY role, nom') as $u): ?><tr class="<?= $u['actif'] ? '' : 'text-muted' ?>"><td class="fw-semibold"><?= e($u['nom']) ?></td><td><code><?= e($u['login']) ?></code></td>
    <td><span class="badge text-bg-<?= ['superadmin' => 'danger', 'rh' => 'primary', 'direction' => 'secondary'][$u['role']] ?>"><?= e(role_label($u['role'])) ?></span></td><td><?= fdate($u['last_login'], true) ?: '—' ?></td><td><?= $u['actif'] ? 'Actif' : 'Désactivé' ?></td>
    <td class="text-end text-nowrap"><a href="?edit=<?= $u['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a>
      <?php if ($u['id'] != $me['id']): ?><form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="op" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn btn-sm btn-light"><?= $u['actif'] ? 'Désactiver' : 'Activer' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<div class="small-muted mt-2"><b>Super admin</b> : tout + maintenance, sauvegardes, paramètres système, corbeille, journal. <b>RH</b> : toutes les fonctions de gestion du personnel. <b>Direction</b> : consultation et impression uniquement.</div></div>
<div class="col-lg-4"><div class="card"><div class="card-header"><?= $edit ? 'Modifier' : 'Nouvel utilisateur' ?></div><div class="card-body">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="op" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="mb-2"><label class="form-label">Nom complet</label><input name="nom" class="form-control" value="<?= e($edit['nom'] ?? '') ?>" required></div>
    <div class="mb-2"><label class="form-label">Identifiant</label><input name="login" class="form-control" value="<?= e($edit['login'] ?? '') ?>" required></div>
    <div class="mb-2"><label class="form-label">Rôle</label><select name="role" class="form-select"><?php foreach (['rh', 'direction', 'superadmin'] as $r): ?><option value="<?= $r ?>" <?= ($edit['role'] ?? 'rh') === $r ? 'selected' : '' ?>><?= role_label($r) ?></option><?php endforeach; ?></select></div>
    <div class="mb-3"><label class="form-label">Mot de passe <?= $edit ? '<small class="text-muted">(vide = inchangé)</small>' : '' ?></label><input type="password" name="password" class="form-control" minlength="8" <?= $edit ? '' : 'required' ?>></div>
    <button class="btn btn-brand w-100">Enregistrer</button><?php if ($edit): ?><a href="users.php" class="btn btn-light w-100 mt-2">Annuler</a><?php endif; ?>
  </form></div></div></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
