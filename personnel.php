<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

[$sql, $pr] = personnel_filtre($_GET);

// ---------- Export Excel ----------
if (($_GET['export'] ?? '') === 'xlsx') {
    require __DIR__ . '/lib/SimpleXLSXGen.php';
    $data = [['<b>Matricule</b>', '<b>Nom</b>', '<b>Prénoms</b>', '<b>Sexe</b>', '<b>Date de naissance</b>', '<b>Âge</b>', '<b>CNI</b>', '<b>Téléphone</b>', '<b>Statut</b>', '<b>Poste</b>', '<b>Agence</b>', '<b>Service</b>', '<b>Région</b>', '<b>Date d\'entrée</b>', '<b>Date de confirmation</b>', '<b>Ancienneté</b>', '<b>Contrat</b>', '<b>N° CNPS</b>', '<b>Diplôme</b>', '<b>État</b>']];
    foreach (rows($sql, $pr) as $p) {
        $data[] = [$p['matricule'], $p['nom'], $p['prenoms'], $p['sexe'], fdate($p['date_naissance']), age($p['date_naissance']), $p['cni'], $p['telephone'],
            $p['statut'], $p['poste'], $p['agence'], $p['service'], $p['region'], fdate($p['date_entree']), fdate($p['date_confirmation']),
            anciennete($p['date_entree'], $p['date_sortie']), $p['type_contrat'], $p['cnps'], $p['diplome'], $p['actif'] ? 'En activité' : 'Sorti (' . fdate($p['date_sortie']) . ')'];
    }
    log_action('EXPORT_EXCEL', 'Liste du personnel', count($data) - 1 . ' ligne(s)');
    Shuchkin\SimpleXLSXGen::fromArray($data, 'Personnel')->downloadAs('Personnel_' . APP_CLIENT . '_' . date('Ymd') . '.xlsx');
    exit;
}

$total = (int)val('SELECT COUNT(*) FROM (' . $sql . ') t', $pr);
$parPage = 25;
$page = max(1, (int)($_GET['page'] ?? 1));
$liste = rows($sql . ' LIMIT ' . $parPage . ' OFFSET ' . (($page - 1) * $parPage), $pr);
$qs = fn(array $over) => http_build_query(array_merge($_GET, $over));

$pageTitle = 'Personnel';
$active = 'personnel';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <h1>Personnel <span class="badge text-bg-light fs-6"><?= $total ?></span></h1>
  <div class="d-flex gap-2">
    <a href="?<?= $qs(['export' => 'xlsx', 'page' => null]) ?>" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
    <a href="print.php?type=liste&<?= $qs(['page' => null]) ?>" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Imprimer / PDF</a>
    <?php if (can_write()): ?><a href="personnel_form.php" class="btn btn-brand"><i class="bi bi-person-plus me-1"></i>Nouveau</a><?php endif; ?>
  </div>
</div>

<form class="card card-body mb-3" method="get">
  <div class="row g-2 align-items-end">
    <div class="col-md-3"><label class="form-label small">Recherche</label><input name="q" class="form-control" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Nom, matricule, CNI, tél."></div>
    <div class="col-md-2"><label class="form-label small">Statut</label><select name="statut" class="form-select"><option value="">Tous</option>
      <?php foreach (statuts_list() as $s): ?><option value="<?= $s['id'] ?>" <?= ($_GET['statut'] ?? '') == $s['id'] ? 'selected' : '' ?>><?= e($s['libelle']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small">Agence</label><select name="agence" class="form-select"><option value="">Toutes</option>
      <?php foreach (agences_list(true) as $a): ?><option value="<?= $a['id'] ?>" <?= ($_GET['agence'] ?? '') == $a['id'] ? 'selected' : '' ?>><?= e($a['nom']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2"><label class="form-label small">Poste</label><select name="poste" class="form-select"><option value="">Tous</option>
      <?php foreach (postes_list() as $po): ?><option value="<?= $po['id'] ?>" <?= ($_GET['poste'] ?? '') == $po['id'] ? 'selected' : '' ?>><?= e($po['libelle']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-1"><label class="form-label small">État</label><select name="etat" class="form-select">
      <?php foreach (['actif' => 'Actifs', 'sortis' => 'Sortis', 'tous' => 'Tous'] as $k => $l): ?><option value="<?= $k ?>" <?= ($_GET['etat'] ?? 'actif') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-2 d-flex gap-1"><button class="btn btn-brand flex-fill"><i class="bi bi-funnel"></i> Filtrer</button><a href="personnel.php" class="btn btn-light" title="Réinitialiser"><i class="bi bi-x-lg"></i></a></div>
  </div>
  <div class="collapse <?= !empty($_GET['region']) || !empty($_GET['sexe']) || !empty($_GET['dossier']) || !empty($_GET['service']) ? 'show' : '' ?>" id="plus">
    <div class="row g-2 mt-1">
      <div class="col-md-3"><label class="form-label small">Région</label><select name="region" class="form-select"><option value="">Toutes</option>
        <?php foreach (rows('SELECT * FROM regions ORDER BY nom') as $r): ?><option value="<?= $r['id'] ?>" <?= ($_GET['region'] ?? '') == $r['id'] ? 'selected' : '' ?>><?= e($r['nom']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label small">Service (DG)</label><select name="service" class="form-select"><option value="">Tous</option>
        <?php foreach (services_list() as $s): ?><option value="<?= $s['id'] ?>" <?= ($_GET['service'] ?? '') == $s['id'] ? 'selected' : '' ?>><?= e($s['nom']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-2"><label class="form-label small">Sexe</label><select name="sexe" class="form-select"><option value="">Tous</option><option value="M" <?= ($_GET['sexe'] ?? '') === 'M' ? 'selected' : '' ?>>Hommes</option><option value="F" <?= ($_GET['sexe'] ?? '') === 'F' ? 'selected' : '' ?>>Femmes</option></select></div>
      <div class="col-md-2"><label class="form-label small">Dossier</label><select name="dossier" class="form-select"><option value="">Tous</option><option value="complet" <?= ($_GET['dossier'] ?? '') === 'complet' ? 'selected' : '' ?>>Complets</option><option value="incomplet" <?= ($_GET['dossier'] ?? '') === 'incomplet' ? 'selected' : '' ?>>Incomplets</option></select></div>
      <div class="col-md-2"><label class="form-label small">Trier par</label><select name="tri" class="form-select">
        <?php foreach (['nom' => 'Nom', 'entree' => 'Date d\'entrée', 'agence' => 'Agence', 'matricule' => 'Matricule'] as $k => $l): ?><option value="<?= $k ?>" <?= ($_GET['tri'] ?? '') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    </div>
  </div>
  <a class="small mt-2" data-bs-toggle="collapse" href="#plus"><i class="bi bi-sliders me-1"></i>Plus de filtres</a>
</form>

<div class="card">
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead><tr><th>Agent</th><th>Matricule</th><th>Statut</th><th>Poste</th><th>Agence</th><th>Entrée</th><th>Dossier</th><th></th></tr></thead>
      <tbody>
      <?php if (!$liste): ?><tr><td colspan="8" class="text-center text-muted py-4">Aucun résultat.</td></tr><?php endif; ?>
      <?php foreach ($liste as $p): $ds = dossier_stats((int)$p['id']); ?>
        <tr class="<?= $p['actif'] ? '' : 'table-secondary' ?>">
          <td><div class="d-flex align-items-center gap-2"><?= photo_html($p, 36) ?><div><a href="personnel_view.php?id=<?= $p['id'] ?>" class="fw-semibold text-decoration-none"><?= e(nom_complet($p)) ?></a><div class="small-muted"><?= e($p['telephone']) ?></div></div></div></td>
          <td><code><?= e($p['matricule']) ?></code></td>
          <td><?= statut_badge($p['statut_code'], $p['statut']) ?><?= $p['actif'] ? '' : ' <span class="badge text-bg-dark">Sorti</span>' ?></td>
          <td><?= e($p['poste']) ?></td>
          <td><?= e($p['agence']) ?><div class="small-muted"><?= e($p['ville']) ?></div></td>
          <td><?= fdate($p['date_entree']) ?><div class="small-muted"><?= anciennete($p['date_entree'], $p['date_sortie']) ?></div></td>
          <td><?php if ($ds['total'] == 0): ?><span class="badge text-bg-light">—</span><?php elseif ($ds['complet']): ?><span class="badge text-bg-success"><i class="bi bi-check2"></i> Complet</span><?php else: ?><span class="badge text-bg-danger"><?= $ds['fournis'] ?>/<?= $ds['total'] ?></span><?php endif; ?></td>
          <td class="text-end text-nowrap">
            <a href="personnel_view.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-light" title="Ouvrir"><i class="bi bi-eye"></i></a>
            <?php if (can_write()): ?><a href="personnel_form.php?id=<?= $p['id'] ?>" class="btn btn-sm btn-light" title="Modifier"><i class="bi bi-pencil"></i></a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($total > $parPage): $nb = (int)ceil($total / $parPage); ?>
  <div class="card-footer bg-white"><nav><ul class="pagination pagination-sm mb-0 justify-content-center flex-wrap">
    <?php for ($i = 1; $i <= $nb; $i++): ?><li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="?<?= $qs(['page' => $i]) ?>"><?= $i ?></a></li><?php endfor; ?>
  </ul></nav></div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
