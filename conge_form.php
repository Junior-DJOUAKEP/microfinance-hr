<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

// ---- Calcul en direct (AJAX) ----
if (($_GET['action'] ?? '') === 'calc') {
    header('Content-Type: application/json');
    $t = row('SELECT * FROM types_conges WHERE id=?', [(int)($_GET['type'] ?? 0)]);
    $d = in_date($_GET['debut'] ?? ''); $f = in_date($_GET['fin'] ?? '');
    if (!$t || !$d || !$f || $f < $d) { echo json_encode(['ok' => false]); exit; }
    $n = count_jours($d, $f, $t['mode_calcul']);
    echo json_encode(['ok' => true, 'jours' => $n, 'mode' => $t['mode_calcul'] === 'OUVRABLES' ? 'jours ouvrables' : 'jours calendaires', 'reprise' => fdate(date_reprise($f)), 'max' => $t['duree_max_jours'], 'deductible' => (bool)$t['deductible']]);
    exit;
}

require_write();
$id = (int)($_GET['id'] ?? 0);
$cg = $id ? row('SELECT * FROM conges WHERE id=?', [$id]) : null;
$pid = $cg ? (int)$cg['personnel_id'] : (int)($_GET['pid'] ?? 0);
$p = personnel_get($pid);
if (!$p) { flash('danger', 'Agent introuvable.'); redirect('absences.php'); }
$ci = conges_info($p);
if (!$ci['droit']) { flash('warning', e($ci['raison']) . ' Il/elle peut uniquement bénéficier de permissions.'); redirect('personnel_view.php?id=' . $pid . '#absences'); }
if (!$cg && !$p['actif']) { flash('danger', 'Cet agent n\'est plus en activité.'); redirect('personnel_view.php?id=' . $pid); }
$types = rows('SELECT * FROM types_conges WHERE actif=1 ORDER BY id');
$typesById = array_column($types, null, 'id');
$errors = [];
$needForce = false;

if (is_post()) {
    check_csrf();
    if (($_POST['op'] ?? '') === 'annuler' && $cg) {
        q('UPDATE conges SET statut="ANNULE" WHERE id=?', [$id]);
        log_action('CONGE_ANNULE', $cg['reference'] . ' — ' . nom_complet($p));
        flash('success', 'Congé ' . e($cg['reference']) . ' annulé ; les jours sont recrédités.');
        redirect('personnel_view.php?id=' . $pid . '#absences');
    }
    $tid = (int)($_POST['type_conge_id'] ?? 0);
    $deb = in_date($_POST['date_debut'] ?? '');
    $fin = in_date($_POST['date_fin'] ?? '');
    $int = in_int($_POST['interimaire_id'] ?? '');
    $t = $typesById[$tid] ?? null;
    if (!$t) $errors[] = 'Choisissez le type de congé.';
    if (!$deb || !$fin) $errors[] = 'Dates de début et de fin obligatoires.';
    elseif ($fin < $deb) $errors[] = 'La date de fin doit être postérieure au début.';
    if ($int === $pid) $errors[] = 'L\'intérimaire ne peut pas être l\'agent lui-même.';
    if (!$errors) {
        $n = count_jours($deb, $fin, $t['mode_calcul']);
        if ($n <= 0) $errors[] = 'Aucun jour ouvrable sur la période choisie.';
        if ($t['soumis_eligibilite'] && !$ci['eligible']) $errors[] = $ci['raison'];
        if ($t['duree_max_jours'] && $n > $t['duree_max_jours']) $errors[] = 'Durée maximale pour ce type de congé : ' . $t['duree_max_jours'] . ' jours (demandé : ' . $n . ').';
        $chev = val('SELECT reference FROM conges WHERE personnel_id=? AND statut="VALIDE" AND id<>? AND date_debut<=? AND date_fin>=?', [$pid, $id, $fin, $deb]);
        if ($chev) $errors[] = 'Chevauchement avec le congé ' . $chev . '.';
        if (!$errors && $t['deductible']) {
            $soldeDispo = $ci['solde'] + ($cg && $cg['type_conge_id'] == $tid ? (float)$cg['nb_jours'] : 0);
            if ($n > $soldeDispo && empty($_POST['forcer'])) {
                $needForce = true;
                $errors[] = 'Solde insuffisant : ' . $soldeDispo . ' jour(s) disponible(s), ' . $n . ' demandé(s). Cochez « Autoriser l\'anticipation » pour valider quand même.';
            }
        }
    }
    if (!$errors) {
        $rep = date_reprise($fin);
        $obs = in_str($_POST['observation'] ?? '', 2000);
        $retEff = in_date($_POST['date_retour_effectif'] ?? '');
        if ($cg) {
            q('UPDATE conges SET type_conge_id=?, date_debut=?, date_fin=?, date_reprise=?, nb_jours=?, interimaire_id=?, observation=?, date_retour_effectif=? WHERE id=?',
                [$tid, $deb, $fin, $rep, $n, $int, $obs, $retEff, $id]);
            log_action('CONGE_MODIF', $cg['reference'] . ' — ' . nom_complet($p));
        } else {
            $ref = next_reference('CONGE', 'conges');
            q('INSERT INTO conges (personnel_id, type_conge_id, date_debut, date_fin, date_reprise, nb_jours, interimaire_id, observation, reference, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$pid, $tid, $deb, $fin, $rep, $n, $int, $obs, $ref, current_user()['id']]);
            $id = (int)db()->lastInsertId();
            log_action('CONGE_CREATION', $ref . ' — ' . nom_complet($p), $t['libelle'] . ' : ' . $n . ' j');
        }
        unset($_SESSION['nb_alertes']);
        flash('success', 'Congé enregistré (' . $n . ' jour(s), reprise le ' . fdate($rep) . '). <a href="print.php?type=conge&id=' . $id . '" target="_blank" class="btn btn-sm btn-success ms-2"><i class="bi bi-printer me-1"></i>Imprimer le titre de congé</a>');
        redirect('personnel_view.php?id=' . $pid . '#absences');
    }
}

$cv = fn($k) => e($_POST[$k] ?? ($cg[$k] ?? ''));
$collegues = rows('SELECT p.id, p.nom, p.prenoms, a.nom agence, (p.agence_id = ?) meme FROM personnel p JOIN agences a ON a.id=p.agence_id WHERE p.actif=1 AND p.deleted_at IS NULL AND p.id<>? ORDER BY meme DESC, p.nom', [$p['agence_id'], $pid]);
$pageTitle = 'Congé';
$active = 'absences';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1><?= $cg ? 'Congé ' . e($cg['reference']) : 'Nouveau congé' ?></h1>
  <a href="personnel_view.php?id=<?= $pid ?>#absences" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Retour à la fiche</a></div>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="card-body">
  <div class="d-flex align-items-center gap-2 mb-3"><?= photo_html($p, 44) ?><div><b><?= e(nom_complet($p)) ?></b><div class="small-muted"><?= e($p['matricule']) ?> · <?= e($p['poste']) ?> · <?= e($p['agence']) ?></div></div></div>
  <form method="post" id="fCg"><?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-md-12"><label class="form-label">Type de congé *</label><select name="type_conge_id" class="form-select calc" required><option value="">— Choisir —</option>
        <?php foreach ($types as $t): $dis = $t['soumis_eligibilite'] && !$ci['eligible']; ?>
          <option value="<?= $t['id'] ?>" <?= $cv('type_conge_id') == $t['id'] ? 'selected' : '' ?> <?= $dis ? 'disabled' : '' ?>><?= e($t['libelle']) ?><?= $t['duree_max_jours'] ? ' (max ' . $t['duree_max_jours'] . ' j)' : '' ?><?= $dis ? ' — non éligible' : '' ?></option>
        <?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label">Du *</label><input type="date" name="date_debut" class="form-control calc" value="<?= $cv('date_debut') ?>" required></div>
      <div class="col-md-4"><label class="form-label">Au (inclus) *</label><input type="date" name="date_fin" class="form-control calc" value="<?= $cv('date_fin') ?>" required></div>
      <div class="col-md-4"><label class="form-label">Calcul</label><div id="calcBox" class="form-control-plaintext small">—</div></div>
      <div class="col-md-6"><label class="form-label">Intérimaire (remplaçant)</label><select name="interimaire_id" class="form-select"><option value="">— Aucun —</option>
        <?php foreach ($collegues as $c): ?><option value="<?= $c['id'] ?>" <?= $cv('interimaire_id') == $c['id'] ? 'selected' : '' ?>><?= e(mb_strtoupper($c['nom']) . ' ' . $c['prenoms']) ?> — <?= e($c['agence']) ?></option><?php endforeach; ?></select></div>
      <?php if ($cg): ?><div class="col-md-6"><label class="form-label">Date de retour effectif</label><input type="date" name="date_retour_effectif" class="form-control" value="<?= $cv('date_retour_effectif') ?>"></div><?php endif; ?>
      <div class="col-12"><label class="form-label">Observation</label><textarea name="observation" class="form-control" rows="2"><?= $cv('observation') ?></textarea></div>
      <?php if ($needForce): ?><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="forcer" value="1" id="forcer"><label class="form-check-label text-danger fw-semibold" for="forcer">Autoriser l'anticipation (solde négatif)</label></div></div><?php endif; ?>
    </div>
    <div class="d-flex gap-2 mt-4"><button class="btn btn-brand"><i class="bi bi-check2-circle me-1"></i>Valider le congé</button>
      <?php if ($cg): ?><a href="print.php?type=conge&id=<?= $id ?>" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Imprimer</a><?php endif; ?></div>
  </form>
  <?php if ($cg && $cg['statut'] === 'VALIDE'): ?><form method="post" class="mt-3" data-confirm="Annuler ce congé ? Les jours seront recrédités."><?= csrf_field() ?><input type="hidden" name="op" value="annuler"><button class="btn btn-sm btn-outline-danger">Annuler le congé</button></form><?php endif; ?>
</div></div></div>
<div class="col-lg-4"><div class="card"><div class="card-body">
  <h6>Situation de congés annuels</h6>
  <?php if (!$p['date_confirmation']): ?><p class="small text-muted"><?= e($ci['raison']) ?></p><?php else: ?>
  <table class="table table-sm small mb-2">
    <tr><td>Confirmé(e) le</td><td class="text-end"><?= fdate($p['date_confirmation']) ?></td></tr>
    <tr><td>Éligible à partir du</td><td class="text-end"><?= fdate($ci['date_eligibilite']) ?></td></tr>
    <tr><td>Jours acquis</td><td class="text-end"><?= $ci['acquis'] ?></td></tr>
    <?php if ((float)$p['solde_conges_initial']): ?><tr><td>Ajustement (reprise)</td><td class="text-end"><?= $p['solde_conges_initial'] ?></td></tr><?php endif; ?>
    <tr><td>Jours pris</td><td class="text-end"><?= $ci['pris'] ?></td></tr>
    <tr class="fw-bold"><td>Solde disponible</td><td class="text-end"><?= $ci['solde'] ?></td></tr>
  </table>
  <div class="small <?= $ci['eligible'] ? 'text-success' : 'text-warning' ?>"><?= $ci['eligible'] ? '<i class="bi bi-check-circle"></i> Éligible aux congés annuels' : e($ci['raison']) ?></div>
  <?php endif; ?>
  <hr><div class="small-muted">Les congés spéciaux (maternité, maladie, exceptionnels) ne sont pas soumis à la règle d'ancienneté ni déduits du solde.</div>
</div></div></div>
</div>
<?php
$extraJs = '<script>
function calc(){ const f=document.getElementById("fCg"), b=document.getElementById("calcBox");
  if(!f.type_conge_id.value||!f.date_debut.value||!f.date_fin.value){b.textContent="—";return;}
  fetch("conge_form.php?action=calc&type="+f.type_conge_id.value+"&debut="+f.date_debut.value+"&fin="+f.date_fin.value).then(r=>r.json()).then(j=>{
    if(!j.ok){b.innerHTML="<span class=\"text-danger\">Période invalide</span>";return;}
    b.innerHTML="<b>"+j.jours+"</b> "+j.mode+"<br>Reprise le <b>"+j.reprise+"</b>"+(j.max&&j.jours>j.max?" <span class=\"badge text-bg-danger\">max "+j.max+" j</span>":"");
  });}
document.querySelectorAll(".calc").forEach(i=>i.addEventListener("change",calc)); calc();
</script>';
require __DIR__ . '/includes/footer.php';
