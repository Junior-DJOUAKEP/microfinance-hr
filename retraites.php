<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$age = (int)param('retraite_age', 60);
$horizon = (int)($_GET['ans'] ?? 5);
$prevus = rows(PERSONNEL_SQL . ' WHERE p.actif=1 AND p.deleted_at IS NULL AND p.date_naissance IS NOT NULL AND DATE_ADD(p.date_naissance, INTERVAL ? YEAR) <= DATE_ADD(CURDATE(), INTERVAL ? YEAR) ORDER BY p.date_naissance', [$age, $horizon]);
$parAnnee = [];
foreach ($prevus as $p) { $dr = date_retraite($p); $parAnnee[max((int)date('Y'), (int)substr($dr, 0, 4))][] = $p + ['dr' => $dr]; }
ksort($parAnnee);
$sansNaissance = (int)val('SELECT COUNT(*) FROM personnel WHERE actif=1 AND deleted_at IS NULL AND date_naissance IS NULL');
$sortis = rows(PERSONNEL_SQL . ' WHERE p.actif=0 AND p.deleted_at IS NULL ORDER BY p.date_sortie DESC LIMIT 50');

$pageTitle = 'Départs & Retraites';
$active = 'retraites';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Départs & Retraites</h1>
  <form class="d-flex gap-2 align-items-center"><label class="small">Horizon</label><select name="ans" class="form-select w-auto" onchange="this.form.submit()"><?php foreach ([1, 2, 3, 5, 10] as $a): ?><option value="<?= $a ?>" <?= $horizon === $a ? 'selected' : '' ?>><?= $a ?> an<?= $a > 1 ? 's' : '' ?></option><?php endforeach; ?></select></form></div>
<?php if ($sansNaissance): ?><div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i><?= $sansNaissance ?> agent(s) actif(s) sans date de naissance : impossible de calculer leur départ à la retraite. <a href="personnel.php">Compléter les fiches</a></div><?php endif; ?>

<div class="card mb-4"><div class="card-header"><i class="bi bi-sunset me-1"></i>Départs à la retraite prévus (âge légal paramétré : <?= $age ?> ans) — <?= count($prevus) ?> agent(s)</div>
  <div class="card-body">
    <?php if (!$parAnnee): ?><p class="text-muted mb-0">Aucun départ à la retraite prévu sur cette période.</p><?php endif; ?>
    <?php foreach ($parAnnee as $an => $liste): ?>
      <h6 class="mt-2"><?= $an ?> <span class="badge text-bg-secondary"><?= count($liste) ?></span></h6>
      <div class="table-responsive"><table class="table table-sm table-hover">
        <thead><tr><th>Agent</th><th>Poste</th><th>Agence</th><th>Né(e) le</th><th>Retraite le</th><th>Dans</th><th>Ancienneté</th><th></th></tr></thead><tbody>
        <?php foreach ($liste as $p): $m = (int)floor((strtotime($p['dr']) - time()) / (30.44 * 86400)); ?>
          <tr><td><div class="d-flex align-items-center gap-2"><?= photo_html($p, 28) ?><a href="personnel_view.php?id=<?= $p['id'] ?>"><?= e(nom_complet($p)) ?></a></div></td><td><?= e($p['poste']) ?></td><td><?= e($p['agence']) ?></td>
            <td><?= fdate($p['date_naissance']) ?></td><td class="fw-semibold"><?= fdate($p['dr']) ?></td>
            <td><span class="badge text-bg-<?= $m <= 3 ? 'danger' : ($m <= 6 ? 'warning' : ($m <= 12 ? 'info' : 'light')) ?>"><?= $m > 0 ? $m . ' mois' : 'Atteinte' ?></span></td>
            <td><?= anciennete($p['date_entree']) ?></td>
            <td><?php if (can_write()): ?><a href="depart_form.php?pid=<?= $p['id'] ?>" class="btn btn-sm btn-outline-danger">Départ</a><?php endif; ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
    <?php endforeach; ?>
  </div></div>

<div class="card"><div class="card-header"><i class="bi bi-box-arrow-right me-1"></i>Derniers départs (ancien personnel)</div>
  <div class="table-responsive"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>Agent</th><th>Dernier poste</th><th>Agence</th><th>Entrée</th><th>Sortie</th><th>Motif</th></tr></thead><tbody>
    <?php if (!$sortis): ?><tr><td colspan="6" class="text-center text-muted">Aucun départ enregistré.</td></tr><?php endif; ?>
    <?php foreach ($sortis as $p): ?><tr><td><a href="personnel_view.php?id=<?= $p['id'] ?>#depart"><?= e(nom_complet($p)) ?></a></td><td><?= e($p['poste']) ?></td><td><?= e($p['agence']) ?></td><td><?= fdate($p['date_entree']) ?></td><td><?= fdate($p['date_sortie']) ?></td><td><?= e(types_depart()[$p['motif_sortie']] ?? $p['motif_sortie']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
