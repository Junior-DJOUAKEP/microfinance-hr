<?php
/**
 * Organigramme automatique (général, Direction Générale, ou par agence),
 * construit à partir des postes (supérieur hiérarchique) et du personnel en activité.
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();

$vue = $_GET['vue'] ?? 'general';
$agenceId = (int)($_GET['agence'] ?? 0);
$showVacant = !isset($_GET['novacant']);

$postes = [];
foreach (rows('SELECT * FROM postes WHERE deleted_at IS NULL AND actif=1 ORDER BY libelle') as $po) $postes[$po['id']] = $po;
$enfants = [];
foreach ($postes as $po) $enfants[(int)$po['superieur_id']][] = $po['id'];
$pers = [];
foreach (rows('SELECT p.id, p.nom, p.prenoms, p.sexe, p.photo, p.poste_id, p.agence_id, a.is_dg FROM personnel p JOIN agences a ON a.id=p.agence_id WHERE p.actif=1 AND p.deleted_at IS NULL AND p.poste_id IS NOT NULL ORDER BY p.nom') as $x)
    $pers[$x['poste_id']][] = $x;
$agences = agences_list();
$agencesSansDg = array_values(array_filter($agences, fn($a) => !$a['is_dg']));

/** Personnes occupant un poste dans un contexte (agence donnée ou DG). */
function occupants(int $posteId, ?int $agence): array
{
    global $pers, $postes;
    $l = $pers[$posteId] ?? [];
    if ($postes[$posteId]['niveau'] === 'AGENCE' && $agence !== null) return array_values(array_filter($l, fn($x) => (int)$x['agence_id'] === $agence));
    return $l;
}

function node_html(int $posteId, ?int $agence): string
{
    global $postes, $showVacant;
    $po = $postes[$posteId];
    $occ = occupants($posteId, $agence);
    $cls = $po['niveau'] === 'DG' ? 'dg' : '';
    if (!$occ) $cls .= ' vacant';
    $h = '<div class="node ' . $cls . '"><div class="t">' . e($po['libelle']) . '</div>';
    foreach (array_slice($occ, 0, 6) as $x) $h .= '<div class="pers">' . photo_html($x, 22) . '<a href="personnel_view.php?id=' . $x['id'] . '">' . e(nom_complet($x)) . '</a></div>';
    if (count($occ) > 6) $h .= '<div class="small text-muted">+ ' . (count($occ) - 6) . ' autre(s)</div>';
    if (!$occ) $h .= '<div class="small text-danger">Poste vacant</div>';
    return $h . '</div>';
}

/**
 * Rendu récursif. $agence = null : contexte DG ; entier : contexte d'une agence.
 * $mode : 'general' (DG + déploiement des agences), 'dg' (DG seulement), 'agence'.
 */
function render(int $posteId, ?int $agence, string $mode): string
{
    global $postes, $enfants, $agencesSansDg, $showVacant;
    $po = $postes[$posteId];
    $kids = $enfants[$posteId] ?? [];
    $inner = '';
    $kidsDg = array_filter($kids, fn($k) => $postes[$k]['niveau'] === 'DG');
    $kidsAg = array_filter($kids, fn($k) => $postes[$k]['niveau'] === 'AGENCE');
    if ($agence === null && $po['niveau'] === 'DG') {
        foreach ($kidsDg as $k) $inner .= render($k, null, $mode);
        if ($kidsAg && $mode === 'general') {
            foreach ($agencesSansDg as $a) {
                $sub = '';
                foreach ($kidsAg as $k) $sub .= render($k, (int)$a['id'], $mode);
                $inner .= '<li><div class="node agence"><div class="t"><i class="bi bi-building"></i> ' . e($a['nom']) . '</div><div class="small">' . e($a['ville']) . ' · ' . e($a['region']) . '</div></div>' . ($sub ? '<ul>' . $sub . '</ul>' : '') . '</li>';
            }
        } elseif ($kidsAg && $mode === 'dg') {
            $inner .= '<li><div class="node agence"><div class="t"><i class="bi bi-buildings"></i> Réseau d\'agences</div><div class="small">' . count($agencesSansDg) . ' agence(s)</div></div></li>';
        }
    } else {
        foreach ($kids as $k) $inner .= render($k, $agence ?? null, $mode);
    }
    if (!$showVacant && !occupants($posteId, $agence) && $inner === '') return '';
    return '<li>' . node_html($posteId, $agence) . ($inner ? '<ul>' . $inner . '</ul>' : '') . '</li>';
}

$html = '';
if ($vue === 'agence') {
    $ag = $agenceId ? row('SELECT a.*, v.nom ville FROM agences a JOIN villes v ON v.id=a.ville_id WHERE a.id=?', [$agenceId]) : null;
    if ($ag && $ag['is_dg']) { $vue = 'dg'; }
    elseif ($ag) {
        $roots = array_filter($postes, fn($po) => $po['niveau'] === 'AGENCE' && (!$po['superieur_id'] || ($postes[$po['superieur_id']]['niveau'] ?? '') === 'DG'));
        $sub = '';
        foreach ($roots as $r) $sub .= render((int)$r['id'], $agenceId, 'agence');
        $html = '<ul><li><div class="node agence"><div class="t"><i class="bi bi-building"></i> ' . e($ag['nom']) . '</div><div class="small">' . e($ag['ville']) . '</div></div>' . ($sub ? '<ul>' . $sub . '</ul>' : '') . '</li></ul>';
    }
}
if ($vue !== 'agence') {
    $roots = array_filter($postes, fn($po) => !$po['superieur_id'] && $po['niveau'] === 'DG');
    foreach ($roots as $r) $html .= render((int)$r['id'], null, $vue === 'dg' ? 'dg' : 'general');
    $html = '<ul>' . $html . '</ul>';
}
$titre = ['general' => 'Organigramme général', 'dg' => 'Organigramme de la Direction Générale', 'agence' => 'Organigramme de l\'agence'][$vue] ?? '';

$pageTitle = 'Organigramme';
$active = 'organigramme';
require __DIR__ . '/includes/header.php';
?>
<style>@media print{.sidebar,.topbar,.app-footer,.no-print{display:none!important}.main{margin:0!important}.content{padding:0!important}.org-wrap{overflow:visible}@page{size:A3 landscape;margin:8mm}}</style>
<div class="page-head no-print"><h1>Organigramme</h1>
  <form class="d-flex flex-wrap gap-2 align-items-center" method="get">
    <select name="vue" class="form-select w-auto" onchange="document.getElementById('agSel').style.display=this.value==='agence'?'':'none'">
      <option value="general" <?= $vue === 'general' ? 'selected' : '' ?>>Général (DG + agences)</option>
      <option value="dg" <?= $vue === 'dg' ? 'selected' : '' ?>>Direction Générale</option>
      <option value="agence" <?= $vue === 'agence' ? 'selected' : '' ?>>Par agence</option></select>
    <select name="agence" id="agSel" class="form-select w-auto" style="<?= $vue === 'agence' ? '' : 'display:none' ?>">
      <?php foreach ($agencesSansDg as $a): ?><option value="<?= $a['id'] ?>" <?= $agenceId == $a['id'] ? 'selected' : '' ?>><?= e($a['nom']) ?></option><?php endforeach; ?></select>
    <div class="form-check ms-1"><input class="form-check-input" type="checkbox" name="novacant" id="nv" value="1" <?= $showVacant ? '' : 'checked' ?>><label class="form-check-label small" for="nv">Masquer les postes vacants</label></div>
    <button class="btn btn-brand">Afficher</button>
    <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Imprimer / PDF</button>
  </form>
</div>
<div class="d-flex justify-content-between align-items-center mb-2">
  <h5 class="mb-0"><?= e($titre) ?> — <?= e(param('entreprise_nom', APP_CLIENT)) ?></h5>
  <div class="small no-print"><span class="badge border border-warning text-dark bg-warning-subtle">Poste DG</span> <span class="badge text-bg-primary" style="background:var(--brand)!important">Agence</span> <span class="badge border border-danger text-danger" style="border-style:dashed!important">Vacant</span></div>
</div>
<div class="d-flex justify-content-end gap-1 mb-1 no-print"><button type="button" class="btn btn-sm btn-light" onclick="zoom(-0.1)" title="Dézoomer"><i class="bi bi-zoom-out"></i></button><button type="button" class="btn btn-sm btn-light" onclick="zoom(0)" title="100 %">100 %</button><button type="button" class="btn btn-sm btn-light" onclick="zoom(0.1)" title="Zoomer"><i class="bi bi-zoom-in"></i></button><button type="button" class="btn btn-sm btn-light" onclick="ajuster()" title="Ajuster à l'écran"><i class="bi bi-arrows-angle-contract"></i> Ajuster</button></div>
<div class="org-wrap" id="orgWrap"><div class="org" id="org"><?= $html ?: '<p class="text-muted">Aucun poste à afficher. Définissez des postes et leurs supérieurs hiérarchiques.</p>' ?></div></div>
<p class="small-muted mt-2 no-print">Astuce : la hiérarchie se règle dans <a href="postes.php">Postes</a> (champ « Supérieur hiérarchique »). Faites défiler horizontalement si l'organigramme est large.</p>
<?php
$extraJs = '<script>
let Z=1; const W=document.getElementById("orgWrap"), O=document.getElementById("org");
function apply(){ O.style.zoom=Z; W.scrollLeft=(W.scrollWidth-W.clientWidth)/2; }
function zoom(d){ Z = d===0 ? 1 : Math.min(2, Math.max(0.3, Z+d)); apply(); }
function ajuster(){ O.style.zoom=1; const r=W.clientWidth/O.scrollWidth; Z=Math.max(0.3, Math.min(1, r)); apply(); }
window.addEventListener("load", ()=>{ if(O.scrollWidth>W.clientWidth){ Z=Math.max(0.5, Math.min(1, W.clientWidth/O.scrollWidth)); } apply(); });
</script>';
require __DIR__ . '/includes/footer.php';
