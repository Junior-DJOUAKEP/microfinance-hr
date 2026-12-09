<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$action = $_GET['action'] ?? '';

/** Vérifie que $sup n'est ni le poste lui-même ni un de ses subordonnés (évite les boucles). */
function sup_valide(int $posteId, ?int $sup): bool
{
    while ($sup) {
        if ($sup === $posteId) return false;
        $sup = (int)val('SELECT superieur_id FROM postes WHERE id=?', [$sup]) ?: null;
    }
    return true;
}

function poste_save(array $in, int $id = 0): array
{
    $lib = in_str($in['libelle'] ?? '', 120);
    $niv = ($in['niveau'] ?? 'AGENCE') === 'DG' ? 'DG' : 'AGENCE';
    $svc = $niv === 'DG' ? in_int($in['service_id'] ?? '') : null;
    $sup = in_int($in['superieur_id'] ?? '');
    if (!$lib) return [false, 'L\'intitulé du poste est obligatoire.'];
    if (val('SELECT COUNT(*) FROM postes WHERE libelle=? AND id<>? AND deleted_at IS NULL', [$lib, $id])) return [false, 'Un poste porte déjà cet intitulé.'];
    if ($id && !sup_valide($id, $sup)) return [false, 'Supérieur hiérarchique invalide (boucle dans la hiérarchie).'];
    if ($id) {
        q('UPDATE postes SET libelle=?, niveau=?, service_id=?, superieur_id=?, description=? WHERE id=?', [$lib, $niv, $svc, $sup, in_str($in['description'] ?? '', 2000), $id]);
        log_action('POSTE_MODIF', $lib);
    } else {
        q('INSERT INTO postes (libelle, niveau, service_id, superieur_id, description) VALUES (?,?,?,?,?)', [$lib, $niv, $svc, $sup, in_str($in['description'] ?? '', 2000)]);
        $id = (int)db()->lastInsertId();
        log_action('POSTE_CREATION', $lib);
    }
    return [true, $id, $lib, $niv];
}

if ($action === 'ajax_create') {
    header('Content-Type: application/json');
    if (!can_write() || !is_post() || !hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { echo json_encode(['ok' => false, 'message' => 'Non autorisé.']); exit; }
    $r = poste_save($_POST);
    echo json_encode($r[0] ? ['ok' => true, 'id' => $r[1], 'libelle' => $r[2], 'niveau' => $r[3]] : ['ok' => false, 'message' => $r[1]]);
    exit;
}

if (is_post()) {
    require_write();
    check_csrf();
    if ($action === 'delete') {
        $id = (int)$_GET['id'];
        $n = (int)val('SELECT COUNT(*) FROM personnel WHERE poste_id=? AND actif=1 AND deleted_at IS NULL', [$id]);
        if ($n) flash('danger', "Impossible : $n agent(s) occupent ce poste.");
        else {
            q('UPDATE postes SET superieur_id=(SELECT s FROM (SELECT superieur_id s FROM postes WHERE id=?) x) WHERE superieur_id=?', [$id, $id]);
            q('UPDATE postes SET deleted_at=NOW(), actif=0 WHERE id=?', [$id]);
            log_action('POSTE_CORBEILLE', (string)val('SELECT libelle FROM postes WHERE id=?', [$id]));
            flash('success', 'Poste supprimé (ses subordonnés sont rattachés au niveau supérieur).');
        }
        redirect('postes.php');
    }
    $r = poste_save($_POST, (int)($_POST['id'] ?? 0));
    flash($r[0] ? 'success' : 'danger', $r[0] ? 'Poste « ' . e($r[2]) . ' » enregistré.' : e($r[1]));
    redirect('postes.php');
}

$postes = rows('SELECT p.*, s.nom service, sup.libelle superieur,
    (SELECT COUNT(*) FROM personnel x WHERE x.poste_id=p.id AND x.actif=1 AND x.deleted_at IS NULL) effectif,
    (SELECT MAX(version) FROM fiches_poste f WHERE f.poste_id=p.id AND f.deleted_at IS NULL) fiche_v
    FROM postes p LEFT JOIN services s ON s.id=p.service_id LEFT JOIN postes sup ON sup.id=p.superieur_id
    WHERE p.deleted_at IS NULL ORDER BY p.niveau, p.libelle');
$edit = isset($_GET['edit']) ? row('SELECT * FROM postes WHERE id=?', [(int)$_GET['edit']]) : null;

$pageTitle = 'Postes';
$active = 'postes';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Postes & fiches de poste</h1>
  <a href="organigramme.php" class="btn btn-outline-secondary"><i class="bi bi-diagram-3 me-1"></i>Voir l'organigramme</a></div>
<div class="row g-3">
  <div class="col-lg-8">
    <?php foreach (['DG' => 'Postes de la Direction Générale', 'AGENCE' => 'Postes des agences'] as $niv => $titre): ?>
    <div class="card mb-3"><div class="card-header"><?= $titre ?></div>
      <div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Poste</th><?= $niv === 'DG' ? '<th>Service</th>' : '' ?><th>Supérieur hiérarchique</th><th class="text-center">Effectif</th><th>Fiche de poste</th><th></th></tr></thead><tbody>
        <?php foreach ($postes as $po) if ($po['niveau'] === $niv): ?>
          <tr><td class="fw-semibold"><?= e($po['libelle']) ?></td><?= $niv === 'DG' ? '<td>' . e($po['service']) . '</td>' : '' ?>
            <td><?= e($po['superieur'] ?: '— (sommet)') ?></td>
            <td class="text-center"><a href="personnel.php?poste=<?= $po['id'] ?>" class="badge text-bg-<?= $po['effectif'] ? 'primary' : 'light' ?> text-decoration-none"><?= $po['effectif'] ?></a></td>
            <td><a href="fiche_poste.php?poste=<?= $po['id'] ?>" class="btn btn-sm <?= $po['fiche_v'] ? 'btn-outline-success' : 'btn-outline-secondary' ?>"><i class="bi bi-file-earmark-text me-1"></i><?= $po['fiche_v'] ? 'v' . $po['fiche_v'] : 'Ajouter' ?></a></td>
            <td class="text-end text-nowrap"><?php if (can_write()): ?>
              <a href="?edit=<?= $po['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a>
              <form method="post" action="?action=delete&id=<?= $po['id'] ?>" class="d-inline" data-confirm="Supprimer ce poste ?"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form>
            <?php endif; ?></td></tr>
        <?php endif; ?>
      </tbody></table></div></div>
    <?php endforeach; ?>
  </div>
  <?php if (can_write()): ?>
  <div class="col-lg-4">
    <div class="card position-sticky" style="top:80px"><div class="card-header"><?= $edit ? 'Modifier le poste' : 'Nouveau poste' ?></div><div class="card-body">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div class="mb-2"><label class="form-label">Intitulé *</label><input name="libelle" class="form-control" value="<?= e($edit['libelle'] ?? '') ?>" required></div>
        <div class="mb-2"><label class="form-label">Niveau</label><select name="niveau" class="form-select"><option value="AGENCE">Agence</option><option value="DG" <?= ($edit['niveau'] ?? '') === 'DG' ? 'selected' : '' ?>>Direction Générale</option></select></div>
        <div class="mb-2"><label class="form-label">Service (DG)</label><select name="service_id" class="form-select"><option value="">—</option><?php foreach (services_list() as $s): ?><option value="<?= $s['id'] ?>" <?= ($edit['service_id'] ?? '') == $s['id'] ? 'selected' : '' ?>><?= e($s['nom']) ?></option><?php endforeach; ?></select></div>
        <div class="mb-2"><label class="form-label">Supérieur hiérarchique</label><select name="superieur_id" class="form-select"><option value="">— Aucun (sommet) —</option>
          <?php foreach ($postes as $po) if (($edit['id'] ?? 0) != $po['id']): ?><option value="<?= $po['id'] ?>" <?= ($edit['superieur_id'] ?? '') == $po['id'] ? 'selected' : '' ?>><?= e($po['libelle']) ?></option><?php endif; ?></select>
          <div class="form-text">Sert à construire l'organigramme automatiquement.</div></div>
        <div class="mb-3"><label class="form-label">Description courte</label><textarea name="description" class="form-control" rows="2"><?= e($edit['description'] ?? '') ?></textarea></div>
        <button class="btn btn-brand w-100"><?= $edit ? 'Enregistrer' : 'Créer le poste' ?></button>
        <?php if ($edit): ?><a href="postes.php" class="btn btn-light w-100 mt-2">Annuler</a><?php endif; ?>
      </form>
    </div></div>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
