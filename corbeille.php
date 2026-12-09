<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_superadmin();

$types = [
    'personnel' => ['Fiches du personnel', 'personnel'],
    'documents' => ['Documents archivés', 'documents'],
    'lettres' => ['Lettres générées', 'lettres'],
    'fiches_poste' => ['Fiches de poste', 'fiches_poste'],
    'postes' => ['Postes', 'postes'],
];

if (is_post()) {
    check_csrf();
    $t = $_POST['t'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if (isset($types[$t])) {
        $tbl = $types[$t][1];
        if (($_POST['op'] ?? '') === 'restore') {
            q("UPDATE $tbl SET deleted_at=NULL" . ($tbl === 'postes' ? ', actif=1' : '') . ' WHERE id=?', [$id]);
            log_action('CORBEILLE_RESTAURE', "$tbl #$id");
            flash('success', 'Élément restauré.');
        } elseif (($_POST['op'] ?? '') === 'purge') {
            try {
                $files = [];
                if ($tbl === 'documents') $files[] = val('SELECT fichier FROM documents WHERE id=?', [$id]);
                if ($tbl === 'fiches_poste') $files[] = val('SELECT fichier FROM fiches_poste WHERE id=?', [$id]);
                if ($tbl === 'personnel') {
                    $files = array_merge($files, array_column(rows('SELECT fichier FROM documents WHERE personnel_id=?', [$id]), 'fichier'), [val('SELECT photo FROM personnel WHERE id=?', [$id])]);
                    $pdo = db();
                    $pdo->beginTransaction();
                    foreach (['documents', 'lettres', 'permissions'] as $x) q("DELETE FROM $x WHERE personnel_id=?", [$id]);
                    q('UPDATE conges SET interimaire_id=NULL WHERE interimaire_id=?', [$id]);
                    q('DELETE FROM conges WHERE personnel_id=?', [$id]);
                    q('DELETE FROM departs WHERE personnel_id=?', [$id]);
                    q('DELETE FROM personnel WHERE id=?', [$id]);
                    $pdo->commit();
                } elseif ($tbl === 'postes') {
                    q('UPDATE personnel SET poste_id=NULL WHERE poste_id=?', [$id]);
                    q('DELETE FROM fiches_poste WHERE poste_id=?', [$id]);
                    q('DELETE FROM postes WHERE id=?', [$id]);
                } else q("DELETE FROM $tbl WHERE id=?", [$id]);
                foreach (array_filter($files) as $f) @unlink(STORAGE_PATH . '/' . $f);
                log_action('CORBEILLE_DEFINITIF', "$tbl #$id");
                flash('success', 'Élément supprimé définitivement.');
            } catch (Throwable $ex) {
                if (db()->inTransaction()) db()->rollBack();
                flash('danger', 'Suppression impossible : ' . e($ex->getMessage()));
            }
        }
    }
    redirect('corbeille.php');
}

$items = [
    'personnel' => rows("SELECT id, CONCAT(matricule,' — ',nom,' ',COALESCE(prenoms,'')) label, deleted_at FROM personnel WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC"),
    'documents' => rows("SELECT d.id, CONCAT(d.libelle,' (',d.nom_original,') — ',p.nom,' ',COALESCE(p.prenoms,'')) label, d.deleted_at FROM documents d JOIN personnel p ON p.id=d.personnel_id WHERE d.deleted_at IS NOT NULL ORDER BY d.deleted_at DESC"),
    'lettres' => rows("SELECT l.id, CONCAT(l.reference,' — ',l.titre,' — ',p.nom) label, l.deleted_at FROM lettres l JOIN personnel p ON p.id=l.personnel_id WHERE l.deleted_at IS NOT NULL ORDER BY l.deleted_at DESC"),
    'fiches_poste' => rows("SELECT f.id, CONCAT(po.libelle,' — v',f.version) label, f.deleted_at FROM fiches_poste f JOIN postes po ON po.id=f.poste_id WHERE f.deleted_at IS NOT NULL ORDER BY f.deleted_at DESC"),
    'postes' => rows("SELECT id, libelle label, deleted_at FROM postes WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC"),
];
$pageTitle = 'Corbeille';
$active = 'corbeille';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Corbeille</h1><span class="small-muted">Seul le Super admin peut restaurer ou supprimer définitivement.</span></div>
<?php foreach ($types as $k => [$lab]): ?>
<div class="card mb-3"><div class="card-header"><?= $lab ?> <span class="badge text-bg-light"><?= count($items[$k]) ?></span></div>
  <ul class="list-group list-group-flush">
    <?php if (!$items[$k]): ?><li class="list-group-item text-muted small">Vide.</li><?php endif; ?>
    <?php foreach ($items[$k] as $it): ?><li class="list-group-item d-flex align-items-center gap-2">
      <span class="flex-grow-1"><?= e($it['label']) ?><div class="small-muted">Supprimé le <?= fdate($it['deleted_at'], true) ?></div></span>
      <?php if ($k === 'documents'): ?><a href="documents.php?action=view&id=<?= $it['id'] ?>" target="_blank" class="btn btn-sm btn-light"><i class="bi bi-eye"></i></a><?php endif; ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="t" value="<?= $k ?>"><input type="hidden" name="id" value="<?= $it['id'] ?>"><input type="hidden" name="op" value="restore"><button class="btn btn-sm btn-outline-success">Restaurer</button></form>
      <form method="post" data-confirm="Suppression DÉFINITIVE (fichiers compris). Continuer ?"><?= csrf_field() ?><input type="hidden" name="t" value="<?= $k ?>"><input type="hidden" name="id" value="<?= $it['id'] ?>"><input type="hidden" name="op" value="purge"><button class="btn btn-sm btn-outline-danger">Supprimer définitivement</button></form>
    </li><?php endforeach; ?>
  </ul></div>
<?php endforeach; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
