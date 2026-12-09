<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$mois = preg_match('/^\d{4}-\d{2}$/', $_GET['mois'] ?? '') ? $_GET['mois'] : date('Y-m');
$deb = $mois . '-01';
$fin = date('Y-m-t', strtotime($deb));
$agence = (int)($_GET['agence'] ?? 0);
$wA = $agence ? ' AND p.agence_id = ' . $agence : '';

$conges = rows("SELECT c.*, t.libelle type, p.id pid, p.nom, p.prenoms, p.sexe, p.photo, p.matricule, a.nom agence, i.nom int_nom, i.prenoms int_prenoms
    FROM conges c JOIN types_conges t ON t.id=c.type_conge_id JOIN personnel p ON p.id=c.personnel_id JOIN agences a ON a.id=p.agence_id LEFT JOIN personnel i ON i.id=c.interimaire_id
    WHERE c.date_debut <= ? AND c.date_fin >= ? AND p.deleted_at IS NULL $wA ORDER BY c.date_debut", [$fin, $deb]);
$perms = rows("SELECT pe.*, m.libelle motif, p.id pid, p.nom, p.prenoms, p.sexe, p.photo, p.matricule, a.nom agence
    FROM permissions pe LEFT JOIN motifs_permission m ON m.id=pe.motif_id JOIN personnel p ON p.id=pe.personnel_id JOIN agences a ON a.id=p.agence_id
    WHERE DATE(pe.date_depart) <= ? AND DATE(pe.date_retour_prevue) >= ? AND p.deleted_at IS NULL $wA ORDER BY pe.date_depart", [$fin, $deb]);
$absents = absents_aujourdhui();
$actifs = rows('SELECT p.id, p.nom, p.prenoms, p.matricule, a.nom agence, s.droit_conges FROM personnel p JOIN agences a ON a.id=p.agence_id JOIN statuts s ON s.id=p.statut_id WHERE p.actif=1 AND p.deleted_at IS NULL ORDER BY p.nom, p.prenoms');

$pageTitle = 'Permissions & Congés';
$active = 'absences';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Permissions & Congés</h1></div>

<?php if (can_write()): ?>
<div class="card card-body mb-3">
  <div class="row g-2 align-items-end">
    <div class="col-md-6"><label class="form-label small">Agent</label>
      <input class="form-control" list="dlAgents" id="agentSel" placeholder="Tapez un nom ou un matricule…">
      <datalist id="dlAgents"><?php foreach ($actifs as $a): ?><option data-id="<?= $a['id'] ?>" data-conges="<?= $a['droit_conges'] ?>" value="<?= e(mb_strtoupper($a['nom']) . ' ' . $a['prenoms'] . ' — ' . $a['matricule']) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-md-3"><button class="btn btn-warning w-100" onclick="go('permission_form.php')"><i class="bi bi-door-open me-1"></i>Nouvelle permission</button></div>
    <div class="col-md-3"><button class="btn btn-brand w-100" onclick="go('conge_form.php')"><i class="bi bi-calendar-plus me-1"></i>Nouveau congé</button></div>
  </div>
</div>
<?php endif; ?>

<div class="card mb-3"><div class="card-header"><i class="bi bi-person-dash me-1"></i>Absents aujourd'hui (<?= count($absents) ?>)</div>
  <div class="card-body d-flex flex-wrap gap-2">
    <?php if (!$absents): ?><span class="text-muted">Personne n'est absent aujourd'hui.</span><?php endif; ?>
    <?php foreach ($absents as $a): ?>
      <a href="personnel_view.php?id=<?= $a['id'] ?>#absences" class="border rounded-pill px-2 py-1 d-flex align-items-center gap-2 text-decoration-none text-reset"><?= photo_html($a, 28) ?><span class="small"><b><?= e(nom_complet($a)) ?></b> · <?= e($a['agence']) ?> · <span class="badge text-bg-<?= $a['type'] === 'conge' ? 'primary' : 'warning' ?>"><?= e($a['motif']) ?></span></span></a>
    <?php endforeach; ?>
  </div></div>

<form class="d-flex flex-wrap gap-2 align-items-end mb-3" method="get">
  <div><label class="form-label small mb-0">Mois</label><input type="month" name="mois" class="form-control" value="<?= e($mois) ?>"></div>
  <div><label class="form-label small mb-0">Agence</label><select name="agence" class="form-select"><option value="">Toutes</option><?php foreach (agences_list(true) as $a): ?><option value="<?= $a['id'] ?>" <?= $agence == $a['id'] ? 'selected' : '' ?>><?= e($a['nom']) ?></option><?php endforeach; ?></select></div>
  <button class="btn btn-brand">Afficher</button>
</form>

<ul class="nav nav-tabs"><li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tc">Congés (<?= count($conges) ?>)</button></li><li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tp">Permissions (<?= count($perms) ?>)</button></li></ul>
<div class="tab-content bg-white p-3 rounded-bottom shadow-sm">
  <div class="tab-pane fade show active" id="tc"><div class="table-responsive"><table class="table table-sm table-hover">
    <thead><tr><th>Réf.</th><th>Agent</th><th>Agence</th><th>Type</th><th>Du</th><th>Au</th><th>Reprise</th><th>Jours</th><th>Intérimaire</th><th></th></tr></thead><tbody>
    <?php if (!$conges): ?><tr><td colspan="10" class="text-center text-muted">Aucun congé sur la période.</td></tr><?php endif; ?>
    <?php foreach ($conges as $c): ?><tr class="<?= $c['statut'] === 'ANNULE' ? 'text-decoration-line-through text-muted' : '' ?>">
      <td><code><?= e($c['reference']) ?></code></td><td><a href="personnel_view.php?id=<?= $c['pid'] ?>#absences"><?= e(nom_complet($c)) ?></a></td><td><?= e($c['agence']) ?></td><td><?= e($c['type']) ?></td>
      <td><?= fdate($c['date_debut']) ?></td><td><?= fdate($c['date_fin']) ?></td><td><?= fdate($c['date_reprise']) ?></td><td><?= $c['nb_jours'] ?></td><td><?= $c['int_nom'] ? e($c['int_nom'] . ' ' . $c['int_prenoms']) : '—' ?></td>
      <td><a target="_blank" href="print.php?type=conge&id=<?= $c['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-printer"></i></a></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
  <div class="tab-pane fade" id="tp"><div class="table-responsive"><table class="table table-sm table-hover">
    <thead><tr><th>Réf.</th><th>Agent</th><th>Agence</th><th>Motif</th><th>Départ</th><th>Retour prévu</th><th>Retour effectif</th><th>Durée</th><th></th></tr></thead><tbody>
    <?php if (!$perms): ?><tr><td colspan="9" class="text-center text-muted">Aucune permission sur la période.</td></tr><?php endif; ?>
    <?php foreach ($perms as $pe): ?><tr class="<?= $pe['statut'] === 'ANNULE' ? 'text-decoration-line-through text-muted' : '' ?>">
      <td><code><?= e($pe['reference']) ?></code></td><td><a href="personnel_view.php?id=<?= $pe['pid'] ?>#absences"><?= e(nom_complet($pe)) ?></a></td><td><?= e($pe['agence']) ?></td><td><?= e($pe['motif']) ?></td>
      <td><?= fdate($pe['date_depart'], true) ?></td><td><?= fdate($pe['date_retour_prevue'], true) ?></td><td><?= fdate($pe['date_retour_effectif'], true) ?: '—' ?></td><td><?= fmt_heures((float)$pe['duree_heures']) ?></td>
      <td><a target="_blank" href="print.php?type=permission&id=<?= $pe['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-printer"></i></a></td></tr><?php endforeach; ?>
  </tbody></table></div></div>
</div>
<?php
$extraJs = '<script>function go(page){ const v=document.getElementById("agentSel").value; const o=[...document.querySelectorAll("#dlAgents option")].find(o=>o.value===v);
if(!o){alert("Choisissez un agent dans la liste.");return;} if(page==="conge_form.php"&&o.dataset.conges!=="1"){alert("Le statut de cet agent n\'ouvre pas droit aux congés (permissions uniquement).");return;}
location.href=page+"?pid="+o.dataset.id;}</script>';
require __DIR__ . '/includes/footer.php';
