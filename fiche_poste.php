<?php
/**
 * Fiches de poste : création dans l'application ou import d'un fichier, avec historique des versions.
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();

$posteId = (int)($_GET['poste'] ?? 0);
$poste = row('SELECT p.*, s.nom service, sup.libelle superieur FROM postes p LEFT JOIN services s ON s.id=p.service_id LEFT JOIN postes sup ON sup.id=p.superieur_id WHERE p.id=?', [$posteId]);
if (!$poste) { flash('danger', 'Poste introuvable.'); redirect('postes.php'); }

if (is_post()) {
    require_write();
    check_csrf();
    if (($_GET['action'] ?? '') === 'delete') {
        q('UPDATE fiches_poste SET deleted_at=NOW() WHERE id=? AND poste_id=?', [(int)$_GET['id'], $posteId]);
        log_action('FICHE_POSTE_CORBEILLE', $poste['libelle']);
        flash('success', 'Version envoyée à la corbeille.');
        redirect('fiche_poste.php?poste=' . $posteId);
    }
    $v = (int)val('SELECT COALESCE(MAX(version),0) FROM fiches_poste WHERE poste_id=?', [$posteId]) + 1;
    if (($_POST['mode'] ?? '') === 'IMPORTEE') {
        try {
            $f = store_upload($_FILES['fichier'] ?? [], 'fiches_poste', EXT_FICHE);
            q('INSERT INTO fiches_poste (poste_id, version, mode, intitule, fichier, nom_fichier, created_by) VALUES (?,?,?,?,?,?,?)', [$posteId, $v, 'IMPORTEE', $poste['libelle'], $f['path'], $f['original'], current_user()['id']]);
            log_action('FICHE_POSTE_IMPORT', $poste['libelle'], 'v' . $v);
            flash('success', 'Fiche de poste importée (version ' . $v . ').');
        } catch (Exception $ex) { flash('danger', $ex->getMessage()); }
    } else {
        $g = fn($k, $m = 5000) => in_str($_POST[$k] ?? '', $m);
        if (!$g('mission') && !$g('taches')) flash('danger', 'Renseignez au moins la mission ou les tâches.');
        else {
            q('INSERT INTO fiches_poste (poste_id, version, mode, intitule, rattachement, mission, taches, competences, diplome_requis, experience_requise, conditions, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$posteId, $v, 'CREEE', $g('intitule', 150) ?: $poste['libelle'], $g('rattachement', 150), $g('mission'), $g('taches'), $g('competences'), $g('diplome_requis', 255), $g('experience_requise', 255), $g('conditions'), current_user()['id']]);
            log_action('FICHE_POSTE_CREATION', $poste['libelle'], 'v' . $v);
            flash('success', 'Fiche de poste enregistrée (version ' . $v . ').');
        }
    }
    redirect('fiche_poste.php?poste=' . $posteId);
}

$fiches = rows('SELECT f.*, u.nom auteur FROM fiches_poste f LEFT JOIN users u ON u.id=f.created_by WHERE f.poste_id=? AND f.deleted_at IS NULL ORDER BY f.version DESC', [$posteId]);
$last = null;
foreach ($fiches as $f) if ($f['mode'] === 'CREEE') { $last = $f; break; }

$pageTitle = 'Fiche de poste';
$active = 'postes';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Fiche de poste : <?= e($poste['libelle']) ?></h1><a href="postes.php" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Postes</a></div>
<div class="row g-3">
  <div class="col-lg-5">
    <div class="card mb-3"><div class="card-body small">
      <div><b>Niveau :</b> <?= $poste['niveau'] === 'DG' ? 'Direction Générale' . ($poste['service'] ? ' — ' . e($poste['service']) : '') : 'Agence' ?></div>
      <div><b>Supérieur hiérarchique :</b> <?= e($poste['superieur'] ?: '— (sommet)') ?></div>
    </div></div>
    <div class="card"><div class="card-header">Historique des versions</div>
      <ul class="list-group list-group-flush">
        <?php if (!$fiches): ?><li class="list-group-item text-muted">Aucune fiche de poste pour l'instant.</li><?php endif; ?>
        <?php foreach ($fiches as $f): ?>
          <li class="list-group-item d-flex align-items-center gap-2">
            <span class="badge text-bg-<?= $f === $fiches[0] ? 'success' : 'secondary' ?>">v<?= $f['version'] ?></span>
            <div class="flex-grow-1 small"><b><?= $f['mode'] === 'CREEE' ? 'Créée dans l\'application' : 'Importée : ' . e($f['nom_fichier']) ?></b><br><span class="text-muted"><?= fdate($f['created_at'], true) ?> · <?= e($f['auteur']) ?></span></div>
            <a href="<?= $f['mode'] === 'CREEE' ? 'print.php?type=fiche_poste&id=' . $f['id'] : 'documents.php?action=fiche&id=' . $f['id'] ?>" target="_blank" class="btn btn-sm btn-light" title="Voir / imprimer"><i class="bi bi-<?= $f['mode'] === 'CREEE' ? 'printer' : 'eye' ?>"></i></a>
            <?php if (can_write()): ?><form method="post" action="?poste=<?= $posteId ?>&action=delete&id=<?= $f['id'] ?>" data-confirm="Supprimer cette version ?"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul></div>
  </div>
  <?php if (can_write()): ?>
  <div class="col-lg-7"><div class="card">
    <div class="card-header"><ul class="nav nav-tabs card-header-tabs"><li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#fc">Créer dans l'application</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#fi">Importer un fichier</button></li></ul></div>
    <div class="card-body tab-content">
      <div class="tab-pane fade show active" id="fc"><form method="post"><?= csrf_field() ?><input type="hidden" name="mode" value="CREEE">
        <div class="small-muted mb-2"><?= $last ? 'Pré-rempli avec la dernière version (v' . $last['version'] . ') : modifiez puis enregistrez pour créer une nouvelle version.' : '' ?></div>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label">Intitulé</label><input name="intitule" class="form-control" value="<?= e($last['intitule'] ?? $poste['libelle']) ?>"></div>
          <div class="col-md-6"><label class="form-label">Rattachement hiérarchique</label><input name="rattachement" class="form-control" value="<?= e($last['rattachement'] ?? $poste['superieur']) ?>"></div>
          <div class="col-12"><label class="form-label">Mission principale</label><textarea name="mission" class="form-control" rows="2"><?= e($last['mission'] ?? '') ?></textarea></div>
          <div class="col-12"><label class="form-label">Tâches et responsabilités <small class="text-muted">(une par ligne)</small></label><textarea name="taches" class="form-control" rows="5"><?= e($last['taches'] ?? '') ?></textarea></div>
          <div class="col-12"><label class="form-label">Compétences requises</label><textarea name="competences" class="form-control" rows="3"><?= e($last['competences'] ?? '') ?></textarea></div>
          <div class="col-md-6"><label class="form-label">Diplôme requis</label><input name="diplome_requis" class="form-control" value="<?= e($last['diplome_requis'] ?? '') ?>"></div>
          <div class="col-md-6"><label class="form-label">Expérience requise</label><input name="experience_requise" class="form-control" value="<?= e($last['experience_requise'] ?? '') ?>"></div>
          <div class="col-12"><label class="form-label">Conditions particulières</label><textarea name="conditions" class="form-control" rows="2"><?= e($last['conditions'] ?? '') ?></textarea></div>
        </div>
        <button class="btn btn-brand mt-3"><i class="bi bi-save me-1"></i>Enregistrer comme nouvelle version</button>
      </form></div>
      <div class="tab-pane fade" id="fi"><form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="mode" value="IMPORTEE">
        <label class="form-label">Fichier de la fiche de poste</label><input type="file" name="fichier" class="form-control" required accept=".pdf,.doc,.docx,.odt,.jpg,.jpeg,.png">
        <div class="form-text">PDF, Word, ODT ou image · max <?= e(param('upload_max_mo', 20)) ?> Mo</div>
        <button class="btn btn-brand mt-3"><i class="bi bi-upload me-1"></i>Importer comme nouvelle version</button>
      </form></div>
    </div></div></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
