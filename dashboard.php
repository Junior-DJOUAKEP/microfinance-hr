<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$actifs = (int)val('SELECT COUNT(*) FROM personnel WHERE actif=1 AND deleted_at IS NULL');
$parStatut = rows('SELECT s.code, s.libelle, COUNT(p.id) n FROM statuts s LEFT JOIN personnel p ON p.statut_id=s.id AND p.actif=1 AND p.deleted_at IS NULL GROUP BY s.id ORDER BY s.ordre');
$nbAgences = (int)val('SELECT COUNT(*) FROM agences WHERE actif=1 AND is_dg=0');
$incomplets = (int)val('SELECT COUNT(DISTINCT c.personnel_id) FROM personnel_checklist c JOIN personnel p ON p.id=c.personnel_id WHERE c.fourni=0 AND p.actif=1 AND p.deleted_at IS NULL');
$tauxDossiers = $actifs ? (int)round(($actifs - $incomplets) / $actifs * 100) : 0;
$absents = absents_aujourdhui();
$alertes = compute_alertes();
$nbAlertes = array_sum(array_map(fn($g) => count($g['items']), $alertes));
$parAgence = rows('SELECT a.nom, COUNT(p.id) n FROM agences a LEFT JOIN personnel p ON p.agence_id=a.id AND p.actif=1 AND p.deleted_at IS NULL WHERE a.actif=1 GROUP BY a.id ORDER BY a.is_dg DESC, a.nom');
$recents = rows(PERSONNEL_SQL . ' WHERE p.deleted_at IS NULL ORDER BY p.created_at DESC LIMIT 6');

// ---- Mini calendrier
$cal = preg_match('/^\d{4}-\d{2}$/', $_GET['cal'] ?? '') ? $_GET['cal'] : date('Y-m');
$c0 = new DateTime($cal . '-01');
$cFin = $c0->format('Y-m-t');
$feries = array_filter(jours_feries_annee((int)$c0->format('Y')), fn($d) => substr($d, 0, 7) === $cal, ARRAY_FILTER_USE_KEY);
$absJours = [];
foreach (rows("SELECT c.date_debut d1, c.date_fin d2, p.nom, p.prenoms, 'Congé' t FROM conges c JOIN personnel p ON p.id=c.personnel_id WHERE c.statut='VALIDE' AND c.date_debut<=? AND c.date_fin>=? AND p.deleted_at IS NULL
    UNION ALL SELECT DATE(pe.date_depart), DATE(pe.date_retour_prevue), p.nom, p.prenoms, 'Permission' FROM permissions pe JOIN personnel p ON p.id=pe.personnel_id WHERE pe.statut='VALIDE' AND DATE(pe.date_depart)<=? AND DATE(pe.date_retour_prevue)>=? AND p.deleted_at IS NULL",
    [$cFin, $cal . '-01', $cFin, $cal . '-01']) as $a) {
    for ($d = new DateTime(max($a['d1'], $cal . '-01')); $d->format('Y-m-d') <= min($a['d2'], $cFin); $d->modify('+1 day'))
        $absJours[$d->format('Y-m-d')][] = $a['t'] . ' : ' . mb_strtoupper($a['nom']) . ' ' . $a['prenoms'];
}
$moisFr = ['', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

$pageTitle = 'Tableau de bord';
$active = 'dashboard';
require __DIR__ . '/includes/header.php';
$colors = ['STAGE_ACAD' => '#1c8fd6', 'STAGE_PRO' => '#4d5191', 'ESSAI' => '#f08c00', 'EMPLOYE' => '#1f9d55', 'COLLECTEUR' => '#8a63d2'];
?>
<div class="page-head">
  <div><h1>Tableau de bord</h1><div class="small-muted">Bonjour <?= e(explode(' ', trim($u['nom']))[0]) ?>, voici la situation du personnel au <?= fdate_long(date('Y-m-d')) ?>.</div></div>
  <?php if (can_write()): ?><a href="personnel_form.php" class="btn btn-brand"><i class="bi bi-person-plus me-1"></i>Nouveau personnel</a><?php endif; ?>
</div>

<?php if (is_superadmin() && ($bp = backup_problemes())): ?>
<div class="alert alert-warning d-flex gap-3 align-items-start"><i class="bi bi-database-exclamation fs-4"></i><div class="flex-grow-1"><b>Sauvegardes</b><ul class="mb-0 ps-3 small"><?php foreach ($bp as $x): ?><li><?= e($x) ?></li><?php endforeach; ?></ul></div><a href="maintenance.php?tab=sauvegardes" class="btn btn-sm btn-warning text-nowrap">Voir la maintenance</a></div>
<?php endif; ?>
<div class="row g-3 mb-3">
  <div class="col-sm-6 col-xl-3"><a href="personnel.php" class="text-decoration-none"><div class="card kpi h-100"><div class="ic ic-blue"><i class="bi bi-people-fill"></i></div><div><div class="v"><?= $actifs ?></div><div class="l">Personnel en activité</div></div></div></a></div>
  <div class="col-sm-6 col-xl-3"><a href="organigramme.php" class="text-decoration-none"><div class="card kpi h-100"><div class="ic ic-green"><i class="bi bi-building"></i></div><div><div class="v"><?= $nbAgences ?></div><div class="l">Agences (hors DG)</div></div></div></a></div>
  <div class="col-sm-6 col-xl-3"><a href="absences.php" class="text-decoration-none"><div class="card kpi h-100"><div class="ic ic-orange"><i class="bi bi-person-dash-fill"></i></div><div><div class="v"><?= count($absents) ?></div><div class="l">Absents aujourd'hui</div></div></div></a></div>
  <div class="col-sm-6 col-xl-3"><a href="alertes.php" class="text-decoration-none"><div class="card kpi h-100"><div class="ic ic-red"><i class="bi bi-bell-fill"></i></div><div><div class="v"><?= $nbAlertes ?></div><div class="l">Alertes à traiter</div></div></div></a></div>
</div>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3"><div class="card-body"><div class="row align-items-center g-3">
      <div class="col-md-9">
        <div class="fw-semibold mb-3" style="color:var(--brand-dark)">Répartition du personnel par statut</div>
        <div class="row row-cols-3 row-cols-sm-5 g-2">
          <?php foreach ($parStatut as $s): ?>
          <div class="col"><a href="personnel.php?statut=<?= urlencode((string)val('SELECT id FROM statuts WHERE code=?', [$s['code']])) ?>" class="text-decoration-none"><div class="statut-box"><div class="n" style="background:<?= $colors[$s['code']] ?? '#4d5191' ?>"><?= $s['n'] ?></div><div class="lb"><?= e($s['libelle']) ?></div></div></a></div>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="col-md-3 text-center">
        <div class="ring"><canvas id="ring" width="150" height="150"></canvas><div class="val"><b><?= $tauxDossiers ?>%</b><span>dossiers complets</span></div></div>
        <a href="personnel.php?dossier=incomplet" class="small"><?= $incomplets ?> dossier(s) incomplet(s)</a>
      </div>
    </div></div></div>

    <div class="row g-3 mb-3">
      <div class="col-lg-6"><div class="card h-100">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-person-dash me-1"></i>Absents aujourd'hui</span><a href="absences.php" class="small fw-normal">Tout voir</a></div>
        <div class="card-body p-0">
          <?php if (!$absents): ?><div class="text-center text-muted py-5"><i class="bi bi-emoji-smile fs-2 d-block mb-1"></i>Personne n'est absent aujourd'hui.</div><?php else: ?>
          <ul class="list-group list-group-flush">
            <?php foreach ($absents as $a): ?>
            <li class="list-group-item d-flex align-items-center gap-2">
              <?= photo_html($a, 36) ?>
              <div class="flex-grow-1 lh-sm"><a href="personnel_view.php?id=<?= $a['id'] ?>" class="fw-semibold text-decoration-none"><?= e(nom_complet($a)) ?></a><div class="small-muted"><?= e($a['agence']) ?> · <?= e($a['motif']) ?></div></div>
              <div class="text-end small"><span class="badge rounded-pill <?= $a['type'] === 'conge' ? 'ic-blue' : 'ic-orange' ?>"><?= $a['type'] === 'conge' ? 'Congé' : 'Permission' ?></span><div class="small-muted">retour <?= $a['type'] === 'conge' ? fdate(date_reprise($a['fin'])) : fdate($a['fin'], true) ?></div></div>
            </li>
            <?php endforeach; ?>
          </ul><?php endif; ?>
        </div></div></div>
      <div class="col-lg-6"><div class="card h-100">
        <div class="card-header d-flex justify-content-between"><span><i class="bi bi-bell me-1"></i>Alertes</span><a href="alertes.php" class="small fw-normal">Tout voir</a></div>
        <ul class="list-group list-group-flush">
          <?php foreach ($alertes as $g): if (!count($g['items'])) continue; ?>
          <li class="list-group-item d-flex align-items-center"><i class="bi <?= $g['icon'] ?> text-<?= $g['color'] ?> me-2"></i><span class="flex-grow-1 small"><?= e($g['titre']) ?></span><span class="badge rounded-pill text-bg-<?= $g['color'] ?>"><?= count($g['items']) ?></span></li>
          <?php endforeach; ?>
          <?php if (!$nbAlertes): ?><li class="list-group-item text-center text-muted py-5"><i class="bi bi-check2-circle fs-2 d-block mb-1 text-success"></i>Aucune alerte.</li><?php endif; ?>
        </ul></div></div>
    </div>

    <div class="card"><div class="card-header"><i class="bi bi-bar-chart me-1"></i>Effectif par agence</div>
      <div class="card-body"><div style="height:240px"><canvas id="chAgence"></canvas></div></div></div>
  </div>

  <div class="col-xl-4">
    <div class="card mb-3">
      <div class="cal-head"><a href="?cal=<?= (clone $c0)->modify('-1 month')->format('Y-m') ?>"><i class="bi bi-chevron-left"></i></a><b><?= $moisFr[(int)$c0->format('n')] . ' ' . $c0->format('Y') ?></b><a href="?cal=<?= (clone $c0)->modify('+1 month')->format('Y-m') ?>"><i class="bi bi-chevron-right"></i></a></div>
      <div class="card-body pt-2">
        <table class="cal"><thead><tr><?php foreach (['L', 'M', 'M', 'J', 'V', 'S', 'D'] as $j): ?><th><?= $j ?></th><?php endforeach; ?></tr></thead><tbody><tr>
        <?php
        $start = (clone $c0)->modify('-' . ((int)$c0->format('N') - 1) . ' days');
        for ($i = 0, $d = $start; $i < 42; $i++, $d->modify('+1 day')) {
            $ds = $d->format('Y-m-d');
            if ($i && $i % 7 === 0) { if ($d->format('Y-m') > $cal) break; echo '</tr><tr>'; }
            $cls = []; $tip = [];
            if ($d->format('Y-m') !== $cal) $cls[] = 'out';
            if ($ds === date('Y-m-d')) $cls[] = 'today';
            if (isset($feries[$ds])) { $cls[] = 'ferie'; $tip[] = $feries[$ds]; }
            if (!empty($absJours[$ds]) && $d->format('Y-m') === $cal) { $cls[] = 'abs'; $tip = array_merge($tip, $absJours[$ds]); }
            echo '<td class="' . implode(' ', $cls) . '"' . ($tip ? ' data-bs-toggle="tooltip" data-bs-html="true" title="' . e(implode('<br>', array_map('e', $tip))) . '"' : '') . '><span>' . $d->format('j') . '</span></td>';
        }
        ?></tr></tbody></table>
        <div class="d-flex gap-3 justify-content-center small-muted mt-2"><span><span class="d-inline-block rounded-circle" style="width:9px;height:9px;background:var(--brand)"></span> Aujourd'hui</span><span><span class="d-inline-block rounded-circle" style="width:9px;height:9px;background:#f08c00"></span> Absences</span><span><span class="d-inline-block rounded-circle" style="width:9px;height:9px;background:var(--red)"></span> Jour férié</span></div>
      </div>
    </div>
    <div class="card"><div class="card-header d-flex justify-content-between"><span><i class="bi bi-clock-history me-1"></i>Derniers enregistrements</span><a href="personnel.php" class="small fw-normal">Liste</a></div>
      <ul class="list-group list-group-flush">
        <?php foreach ($recents as $p): ?>
        <li class="list-group-item d-flex align-items-center gap-2"><?= photo_html($p, 36) ?>
          <div class="flex-grow-1 lh-sm"><a href="personnel_view.php?id=<?= $p['id'] ?>" class="text-decoration-none fw-semibold"><?= e(nom_complet($p)) ?></a><div class="small-muted"><?= e($p['poste']) ?> · <?= e($p['agence']) ?></div></div>
          <?= statut_badge($p['statut_code'], $p['statut']) ?></li>
        <?php endforeach; ?>
        <?php if (!$recents): ?><li class="list-group-item text-muted text-center py-4">Aucun agent enregistré.</li><?php endif; ?>
      </ul></div>
  </div>
</div>
<?php
$extraJs = '<script src="assets/vendor/chartjs/chart.umd.min.js"></script><script>
new Chart(document.getElementById("ring"),{type:"doughnut",data:{datasets:[{data:[' . $tauxDossiers . ',' . (100 - $tauxDossiers) . '],backgroundColor:["#4d5191","#eceefa"],borderWidth:0}]},options:{cutout:"78%",responsive:false,plugins:{legend:{display:false},tooltip:{enabled:false}}}});
new Chart(document.getElementById("chAgence"),{type:"bar",data:{labels:' . json_encode(array_column($parAgence, 'nom')) . ',datasets:[{label:"Effectif",data:' . json_encode(array_map('intval', array_column($parAgence, 'n'))) . ',backgroundColor:"#4d5191",borderRadius:8,maxBarThickness:46}]},options:{maintainAspectRatio:false,plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0},grid:{color:"#f0f2f7"}},x:{grid:{display:false}}}}});
</script>';
require __DIR__ . '/includes/footer.php';
