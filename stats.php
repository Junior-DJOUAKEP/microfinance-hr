<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$an = (int)($_GET['annee'] ?? date('Y'));
$A = 'p.actif=1 AND p.deleted_at IS NULL';

$eff = (int)val("SELECT COUNT(*) FROM personnel p WHERE $A");
$fem = (int)val("SELECT COUNT(*) FROM personnel p WHERE $A AND sexe='F'");
$ageMoy = val("SELECT ROUND(AVG(TIMESTAMPDIFF(YEAR, date_naissance, CURDATE())),1) FROM personnel p WHERE $A AND date_naissance IS NOT NULL");
$ancMoy = val("SELECT ROUND(AVG(TIMESTAMPDIFF(MONTH, date_entree, CURDATE()))/12,1) FROM personnel p WHERE $A");

$kv = fn($sql, $p = []) => array_column(rows($sql, $p), 'n', 'l');
$parAgence = $kv("SELECT a.nom l, COUNT(p.id) n FROM agences a LEFT JOIN personnel p ON p.agence_id=a.id AND $A WHERE a.actif=1 GROUP BY a.id ORDER BY a.is_dg DESC, a.nom");
$parRegion = $kv("SELECT r.nom l, COUNT(p.id) n FROM personnel p JOIN agences a ON a.id=p.agence_id JOIN villes v ON v.id=a.ville_id JOIN regions r ON r.id=v.region_id WHERE $A GROUP BY r.id ORDER BY n DESC");
$parStatut = $kv("SELECT s.libelle l, COUNT(p.id) n FROM statuts s LEFT JOIN personnel p ON p.statut_id=s.id AND $A GROUP BY s.id ORDER BY s.ordre");
$parDiplome = $kv("SELECT COALESCE(NULLIF(diplome,''),'Non renseigné') l, COUNT(*) n FROM personnel p WHERE $A GROUP BY l ORDER BY n DESC");
$parPoste = $kv("SELECT COALESCE(po.libelle,'Non défini') l, COUNT(*) n FROM personnel p LEFT JOIN postes po ON po.id=p.poste_id WHERE $A GROUP BY l ORDER BY n DESC LIMIT 12");

// Pyramide des âges
$tranches = ['< 25' => [0, 24], '25-29' => [25, 29], '30-34' => [30, 34], '35-39' => [35, 39], '40-44' => [40, 44], '45-49' => [45, 49], '50-54' => [50, 54], '55+' => [55, 200]];
$pyr = ['M' => [], 'F' => []];
foreach ($tranches as $lab => [$a, $b]) foreach (['M', 'F'] as $sx)
    $pyr[$sx][] = (int)val("SELECT COUNT(*) FROM personnel p WHERE $A AND sexe=? AND TIMESTAMPDIFF(YEAR, date_naissance, CURDATE()) BETWEEN ? AND ?", [$sx, $a, $b]);
// Ancienneté
$anc = [];
foreach (['< 1 an' => [0, 11], '1-2 ans' => [12, 23], '2-5 ans' => [24, 59], '5-10 ans' => [60, 119], '10-20 ans' => [120, 239], '20 ans +' => [240, 9999]] as $lab => [$a, $b])
    $anc[$lab] = (int)val("SELECT COUNT(*) FROM personnel p WHERE $A AND TIMESTAMPDIFF(MONTH, date_entree, CURDATE()) BETWEEN ? AND ?", [$a, $b]);
// Entrées / sorties sur 12 mois
$mois = []; $entrees = []; $sorties = [];
for ($i = 11; $i >= 0; $i--) {
    $m = date('Y-m', strtotime("first day of -$i month"));
    $mois[] = $m;
    $entrees[] = (int)val("SELECT COUNT(*) FROM personnel WHERE deleted_at IS NULL AND DATE_FORMAT(date_entree,'%Y-%m')=?", [$m]);
    $sorties[] = (int)val("SELECT COUNT(*) FROM personnel WHERE deleted_at IS NULL AND DATE_FORMAT(date_sortie,'%Y-%m')=?", [$m]);
}
// Retraites prévues (5 ans)
$ageR = (int)param('retraite_age', 60);
$ret = [];
for ($y = (int)date('Y'); $y < (int)date('Y') + 5; $y++) $ret[(string)$y] = (int)val("SELECT COUNT(*) FROM personnel p WHERE $A AND YEAR(DATE_ADD(date_naissance, INTERVAL ? YEAR)) " . ($y === (int)date('Y') ? '<=' : '=') . ' ?', [$ageR, $y]);
// Dossiers complets par agence (%)
$dossiers = [];
foreach (rows("SELECT a.nom, COUNT(DISTINCT p.id) tot, COUNT(DISTINCT CASE WHEN NOT EXISTS (SELECT 1 FROM personnel_checklist c WHERE c.personnel_id=p.id AND c.fourni=0) THEN p.id END) ok
    FROM agences a JOIN personnel p ON p.agence_id=a.id AND $A GROUP BY a.id ORDER BY a.nom") as $r) $dossiers[$r['nom']] = $r['tot'] ? round($r['ok'] / $r['tot'] * 100) : 0;
// Congés (année) par agence
$congesAg = $kv("SELECT a.nom l, COALESCE(SUM(c.nb_jours),0) n FROM conges c JOIN personnel p ON p.id=c.personnel_id JOIN agences a ON a.id=p.agence_id WHERE c.statut='VALIDE' AND YEAR(c.date_debut)=? GROUP BY a.id ORDER BY a.nom", [$an]);
$congesType = $kv("SELECT t.libelle l, COALESCE(SUM(c.nb_jours),0) n FROM conges c JOIN types_conges t ON t.id=c.type_conge_id WHERE c.statut='VALIDE' AND YEAR(c.date_debut)=? GROUP BY t.id", [$an]);
$enCongeMois = (int)val("SELECT COUNT(DISTINCT personnel_id) FROM conges WHERE statut='VALIDE' AND date_debut <= LAST_DAY(CURDATE()) AND date_fin >= DATE_FORMAT(CURDATE(),'%Y-%m-01')");
// Permissions (heures) par agence et motif
$permAg = $kv("SELECT a.nom l, ROUND(SUM(pe.duree_heures),1) n FROM permissions pe JOIN personnel p ON p.id=pe.personnel_id JOIN agences a ON a.id=p.agence_id WHERE pe.statut='VALIDE' AND YEAR(pe.date_depart)=? GROUP BY a.id ORDER BY a.nom", [$an]);
$permMotif = $kv("SELECT COALESCE(m.libelle,'Autre') l, ROUND(SUM(pe.duree_heures),1) n FROM permissions pe LEFT JOIN motifs_permission m ON m.id=pe.motif_id WHERE pe.statut='VALIDE' AND YEAR(pe.date_depart)=? GROUP BY l", [$an]);
// Mouvements (5 ans)
$mvAns = range((int)date('Y') - 4, (int)date('Y'));
$mvMut = []; $mvPro = []; $mvConf = [];
foreach ($mvAns as $y) {
    $mvMut[] = (int)val("SELECT COUNT(*) FROM carriere WHERE type_evenement='MUTATION' AND YEAR(date_effet)=?", [$y]);
    $mvPro[] = (int)val("SELECT COUNT(*) FROM carriere WHERE type_evenement='PROMOTION' AND YEAR(date_effet)=?", [$y]);
    $mvConf[] = (int)val("SELECT COUNT(*) FROM carriere WHERE type_evenement='CONFIRMATION' AND YEAR(date_effet)=?", [$y]);
}

$pageTitle = 'Statistiques';
$active = 'stats';
require __DIR__ . '/includes/header.php';
function chart_card(string $id, string $title, string $col = 'col-lg-6', int $h = 220): string
{
    return '<div class="' . $col . '"><div class="card h-100"><div class="card-header">' . $title . '</div><div class="card-body"><div style="position:relative;height:' . $h . 'px"><canvas id="' . $id . '"></canvas></div></div></div></div>';
}
?>
<style>@media print{.sidebar,.topbar,.app-footer,.no-print{display:none!important}.main{margin:0!important}}</style>
<div class="page-head"><h1>Statistiques</h1>
  <form class="d-flex gap-2 no-print"><select name="annee" class="form-select w-auto" onchange="this.form.submit()"><?php for ($y = (int)date('Y'); $y >= (int)date('Y') - 5; $y--): ?><option <?= $an === $y ? 'selected' : '' ?>><?= $y ?></option><?php endfor; ?></select>
  <button type="button" onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Imprimer</button></form></div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card kpi"><div class="ic bg-primary-subtle text-primary"><i class="bi bi-people"></i></div><div><div class="v"><?= $eff ?></div><div class="l">Effectif actif</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card kpi"><div class="ic bg-danger-subtle text-danger"><i class="bi bi-gender-female"></i></div><div><div class="v"><?= $eff ? round($fem / $eff * 100) : 0 ?>%</div><div class="l">Femmes (<?= $fem ?>)</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card kpi"><div class="ic bg-warning-subtle text-warning"><i class="bi bi-cake2"></i></div><div><div class="v"><?= $ageMoy ?: '—' ?></div><div class="l">Âge moyen (ans)</div></div></div></div>
  <div class="col-6 col-lg-3"><div class="card kpi"><div class="ic bg-success-subtle text-success"><i class="bi bi-award"></i></div><div><div class="v"><?= $ancMoy ?: '—' ?></div><div class="l">Ancienneté moyenne (ans)</div></div></div></div>
</div>

<div class="row g-3">
  <?= chart_card('cAgence', 'Effectif par agence', 'col-lg-8') ?>
  <?= chart_card('cStatut', 'Répartition par statut', 'col-lg-4') ?>
  <?= chart_card('cPyr', 'Pyramide des âges (hommes / femmes)', 'col-lg-6', 260) ?>
  <?= chart_card('cAnc', 'Ancienneté', 'col-lg-6', 260) ?>
  <?= chart_card('cES', 'Entrées et sorties (12 derniers mois)', 'col-lg-8') ?>
  <?= chart_card('cRet', 'Départs à la retraite prévus', 'col-lg-4') ?>
  <?= chart_card('cDos', 'Taux de dossiers complets par agence (%)', 'col-lg-6') ?>
  <?= chart_card('cRegion', 'Effectif par région', 'col-lg-6') ?>
  <?= chart_card('cCongAg', "Jours de congé par agence ($an) · en congé ce mois : $enCongeMois agent(s)", 'col-lg-6') ?>
  <?= chart_card('cCongType', "Congés par type ($an, jours)", 'col-lg-6') ?>
  <?= chart_card('cPermAg', "Heures de permission par agence ($an)", 'col-lg-6') ?>
  <?= chart_card('cPermMotif', "Permissions par motif ($an, heures)", 'col-lg-6') ?>
  <?= chart_card('cMv', 'Mouvements : mutations, promotions, confirmations', 'col-lg-6') ?>
  <?= chart_card('cDip', 'Niveau de diplôme', 'col-lg-6') ?>
  <?= chart_card('cPoste', 'Effectif par poste (top 12)', 'col-12', 260) ?>
</div>
<?php
$J = fn($v) => json_encode($v, JSON_UNESCAPED_UNICODE);
$extraJs = '<script src="assets/vendor/chartjs/chart.umd.min.js"></script><script>
const P=["#4d5191","#e63d36","#20bf55","#fbb13c","#e15554","#7768ae","#3bb273","#4d9de0","#e1bc29","#8d6a9f","#ff8c42","#5c80bc"];
Chart.defaults.maintainAspectRatio=false; Chart.defaults.plugins.legend.position="bottom";
const ent=o=>({labels:Object.keys(o),data:Object.values(o).map(Number)});
function bar(id,o,opt={}){const d=ent(o);new Chart(document.getElementById(id),{type:"bar",data:{labels:d.labels,datasets:[{label:opt.label||"",data:d.data,backgroundColor:opt.color||"#4d5191",borderRadius:5}]},options:{indexAxis:opt.h?"y":"x",plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{precision:0}},x:{beginAtZero:true,max:opt.max}}}});}
function donut(id,o){const d=ent(o);new Chart(document.getElementById(id),{type:"doughnut",data:{labels:d.labels,datasets:[{data:d.data,backgroundColor:P}]}});}
bar("cAgence",' . $J($parAgence) . ');
donut("cStatut",' . $J($parStatut) . ');
new Chart(document.getElementById("cPyr"),{type:"bar",data:{labels:' . $J(array_keys($tranches)) . ',datasets:[{label:"Hommes",data:' . $J(array_map(fn($x) => -$x, $pyr['M'])) . ',backgroundColor:"#1565c0"},{label:"Femmes",data:' . $J($pyr['F']) . ',backgroundColor:"#c2185b"}]},
 options:{indexAxis:"y",scales:{x:{stacked:true,ticks:{callback:v=>Math.abs(v),precision:0}},y:{stacked:true,reverse:true}},plugins:{tooltip:{callbacks:{label:c=>c.dataset.label+" : "+Math.abs(c.raw)}}}}});
bar("cAnc",' . $J($anc) . ',{color:"#20bf55"});
new Chart(document.getElementById("cES"),{type:"line",data:{labels:' . $J($mois) . ',datasets:[{label:"Entrées",data:' . $J($entrees) . ',borderColor:"#20bf55",backgroundColor:"#20bf5533",fill:true,tension:.3},{label:"Sorties",data:' . $J($sorties) . ',borderColor:"#e15554",backgroundColor:"#e1555433",fill:true,tension:.3}]},options:{scales:{y:{beginAtZero:true,ticks:{precision:0}}}}});
bar("cRet",' . $J($ret) . ',{color:"#7768ae"});
bar("cDos",' . $J($dossiers) . ',{color:"#3bb273",h:true,max:100});
bar("cRegion",' . $J($parRegion) . ',{color:"#4d9de0",h:true});
bar("cCongAg",' . $J($congesAg) . ',{color:"#e63d36"});
donut("cCongType",' . $J($congesType) . ');
bar("cPermAg",' . $J($permAg) . ',{color:"#fbb13c"});
donut("cPermMotif",' . $J($permMotif) . ');
new Chart(document.getElementById("cMv"),{type:"bar",data:{labels:' . $J(array_map('strval', $mvAns)) . ',datasets:[{label:"Mutations",data:' . $J($mvMut) . ',backgroundColor:"#4d5191"},{label:"Promotions",data:' . $J($mvPro) . ',backgroundColor:"#20bf55"},{label:"Confirmations",data:' . $J($mvConf) . ',backgroundColor:"#fbb13c"}]},options:{scales:{y:{beginAtZero:true,ticks:{precision:0}}}}});
donut("cDip",' . $J($parDiplome) . ');
bar("cPoste",' . $J($parPoste) . ',{color:"#5c80bc"});
</script>';
require __DIR__ . '/includes/footer.php';
