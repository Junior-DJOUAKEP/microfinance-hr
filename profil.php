<?php
/**
 * Mon profil : photo (affichée aussi sur la page de connexion), nom et mot de passe.
 */
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

if (is_post()) {
    check_csrf();
    switch ($_POST['op'] ?? '') {
        case 'photo':
            try {
                $f = store_upload($_FILES['photo'] ?? [], 'photos', EXT_IMAGE);
                if ($u['photo']) @unlink(STORAGE_PATH . '/' . $u['photo']);
                q('UPDATE users SET photo=? WHERE id=?', [$f['path'], $u['id']]);
                log_action('PROFIL_PHOTO', $u['login']);
                flash('success', 'Photo de profil mise à jour. Elle s\'affichera aussi sur la page de connexion de ce poste.');
            } catch (Exception $ex) { flash('danger', e($ex->getMessage())); }
            break;
        case 'photo_del':
            if ($u['photo']) @unlink(STORAGE_PATH . '/' . $u['photo']);
            q('UPDATE users SET photo=NULL WHERE id=?', [$u['id']]);
            flash('success', 'Photo supprimée.');
            break;
        case 'nom':
            if ($n = in_str($_POST['nom'] ?? '', 150)) { q('UPDATE users SET nom=? WHERE id=?', [$n, $u['id']]); flash('success', 'Nom mis à jour.'); }
            break;
        case 'password':
            if (!password_verify($_POST['old'] ?? '', $u['password'])) flash('danger', 'Mot de passe actuel incorrect.');
            elseif (strlen($_POST['new'] ?? '') < 8) flash('danger', 'Le nouveau mot de passe doit contenir au moins 8 caractères.');
            elseif ($_POST['new'] !== ($_POST['new2'] ?? '')) flash('danger', 'Les deux mots de passe ne correspondent pas.');
            else {
                q('UPDATE users SET password = ? WHERE id = ?', [password_hash($_POST['new'], PASSWORD_DEFAULT), $u['id']]);
                log_action('MOT_DE_PASSE', $u['login']);
                flash('success', 'Mot de passe modifié.');
            }
            break;
    }
    redirect('profil.php');
}
$pageTitle = 'Mon profil';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Mon profil</h1></div>
<div class="row g-3">
  <div class="col-lg-4"><div class="card h-100"><div class="card-body text-center py-4">
    <div class="mb-3">
      <?php if ($u['photo']): ?><img src="documents.php?action=userphoto&id=<?= $u['id'] ?>&t=<?= time() ?>" class="rounded-circle object-fit-cover shadow" width="130" height="130" alt="">
      <?php else: ?><span class="avatar shadow" style="width:130px;height:130px;background:var(--brand-light);color:var(--brand);font-size:3rem"><?= e(mb_strtoupper(mb_substr($u['nom'], 0, 1))) ?></span><?php endif; ?>
    </div>
    <h5 class="mb-0"><?= e($u['nom']) ?></h5>
    <div class="small-muted mb-3"><?= e($u['login']) ?> · <?= e(role_label($u['role'])) ?></div>
    <form method="post" enctype="multipart/form-data" class="d-flex flex-column gap-2 align-items-center"><?= csrf_field() ?><input type="hidden" name="op" value="photo">
      <label class="btn btn-brand"><i class="bi bi-camera me-1"></i><?= $u['photo'] ? 'Changer la photo' : 'Ajouter une photo' ?><input type="file" name="photo" accept="image/*" hidden onchange="this.form.submit()"></label>
    </form>
    <?php if ($u['photo']): ?><form method="post" class="mt-2"><?= csrf_field() ?><input type="hidden" name="op" value="photo_del"><button class="btn btn-sm btn-link text-danger">Supprimer la photo</button></form><?php endif; ?>
    <div class="small-muted mt-3">JPG, PNG ou WEBP. La photo s'affiche sur la page de connexion de l'ordinateur où vous vous êtes connecté en dernier.</div>
  </div></div></div>
  <div class="col-lg-8">
    <div class="card mb-3"><div class="card-header"><i class="bi bi-person me-1"></i>Nom affiché</div><div class="card-body">
      <form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="op" value="nom"><input name="nom" class="form-control" value="<?= e($u['nom']) ?>" required><button class="btn btn-brand">Enregistrer</button></form>
    </div></div>
    <div class="card"><div class="card-header"><i class="bi bi-key me-1"></i>Changer mon mot de passe</div><div class="card-body">
      <form method="post" style="max-width:420px"><?= csrf_field() ?><input type="hidden" name="op" value="password">
        <div class="mb-3"><label class="form-label">Mot de passe actuel</label><input type="password" name="old" class="form-control" required></div>
        <div class="mb-3"><label class="form-label">Nouveau mot de passe</label><input type="password" name="new" class="form-control" minlength="8" required></div>
        <div class="mb-3"><label class="form-label">Confirmer</label><input type="password" name="new2" class="form-control" minlength="8" required></div>
        <button class="btn btn-brand">Enregistrer</button>
      </form></div></div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
