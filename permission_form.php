<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

// ---- Calcul en direct (AJAX) ----
if (($_GET['action'] ?? '') === 'calc') {
    header('Content-Type: application/json');
    $dep = str_replace('T', ' ', $_GET['depart'] ?? '');
    $ret = str_replace('T', ' ', $_GET['retour'] ?? '');
    if (!strtotime($dep) || !strtotime($ret) || strtotime($ret) <= strtotime($dep)) { echo json_encode(['ok' => false]); exit; }
    $h = permission_heures($dep, $ret);
    $used = permissions_utilisees((int)$_GET['pid'], (int)date('Y', strtotime($dep)), (int)($_GET['id'] ?? 0));
    $pl = permission_plafond_heures();
    echo json_encode(['ok' => true, 'texte' => fmt_heures($h), 'utilise' => fmt_heures($used), 'reste' => fmt_heures(max(0, $pl - $used)), 'depasse' => $used + $h > $pl]);
    exit;
}

require_write();
$id = (int)($_GET['id'] ?? 0);
$perm = $id ? row('SELECT * FROM permissions WHERE id=?', [$id]) : null;
$pid = $perm ? (int)$perm['personnel_id'] : (int)($_GET['pid'] ?? 0);
$p = personnel_get($pid);
if (!$p) { flash('danger', 'Agent introuvable.'); redirect('absences.php'); }
if (!$perm && !$p['actif']) { flash('danger', 'Cet agent n\'est plus en activité.'); redirect('personnel_view.php?id=' . $pid); }
$errors = [];
$needForce = false;

if (is_post()) {
    check_csrf();
    if (($_POST['op'] ?? '') === 'annuler' && $perm) {
        q('UPDATE permissions SET statut="ANNULE" WHERE id=?', [$id]);
        log_action('PERMISSION_ANNULEE', $perm['reference'] . ' — ' . nom_complet($p));
        flash('success', 'Permission ' . e($perm['reference']) . ' annulée.');
        redirect('personnel_view.php?id=' . $pid . '#absences');
    }
    $dep = ($_POST['d_date'] ?? '') . ' ' . ($_POST['d_heure'] ?? '');
    $ret = ($_POST['r_date'] ?? '') . ' ' . ($_POST['r_heure'] ?? '');
    $motif = in_int($_POST['motif_id'] ?? '');
    $detail = in_str($_POST['motif_detail'] ?? '', 2000);
    $retEff = trim(($_POST['e_date'] ?? '') . ' ' . ($_POST['e_heure'] ?? ''));
    if (!in_date($_POST['d_date'] ?? '') || !preg_match('/^\d{2}:\d{2}$/', $_POST['d_heure'] ?? '')) $errors[] = 'Date et heure de départ obligatoires.';
    if (!in_date($_POST['r_date'] ?? '') || !preg_match('/^\d{2}:\d{2}$/', $_POST['r_heure'] ?? '')) $errors[] = 'Date et heure de retour prévues obligatoires.';
    if (!$errors && strtotime($ret) <= strtotime($dep)) $errors[] = 'Le retour doit être postérieur au départ.';
    if (!$motif && !$detail) $errors[] = 'Indiquez la raison de la permission.';
    if (!$errors) {
        $h = permission_heures($dep, $ret);
        $used = permissions_utilisees($pid, (int)date('Y', strtotime($dep)), $id);
        if ($used + $h > permission_plafond_heures() && empty($_POST['forcer'])) {
            $needForce = true;
            $errors[] = 'Plafond annuel de permissions dépassé : déjà utilisé ' . fmt_heures($used) . ', demandé ' . fmt_heures($h) . ', plafond ' . fmt_heures(permission_plafond_heures()) . '. Cochez « Autoriser exceptionnellement le dépassement » pour valider quand même.';
        }
    }
    if (!$errors) {
        $force = ($used + $h > permission_plafond_heures()) ? 1 : 0;
        $retEffVal = preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $retEff) ? $retEff : null;
        if ($perm) {
            q('UPDATE permissions SET motif_id=?, motif_detail=?, date_depart=?, date_retour_prevue=?, duree_heures=?, date_retour_effectif=?, depassement_force=? WHERE id=?',
                [$motif, $detail, $dep, $ret, $h, $retEffVal, $force, $id]);
            log_action('PERMISSION_MODIF', $perm['reference'] . ' — ' . nom_complet($p));
        } else {
            $ref = next_reference('PERM', 'permissions');
            q('INSERT INTO permissions (personnel_id, motif_id, motif_detail, date_depart, date_retour_prevue, duree_heures, depassement_force, reference, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
                [$pid, $motif, $detail, $dep, $ret, $h, $force, $ref, current_user()['id']]);
            $id = (int)db()->lastInsertId();
            log_action('PERMISSION_CREATION', $ref . ' — ' . nom_complet($p), fmt_heures($h) . ($force ? ' (dépassement autorisé)' : ''));
        }
        unset($_SESSION['nb_alertes']);
        flash('success', 'Permission enregistrée. <a href="print.php?type=permission&id=' . $id . '" target="_blank" class="btn btn-sm btn-success ms-2"><i class="bi bi-printer me-1"></i>Imprimer le billet de sortie</a>');
        redirect('personnel_view.php?id=' . $pid . '#absences');
    }
}

$val = function ($k, $default = '') use ($perm) {
    if (isset($_POST[$k])) return e($_POST[$k]);
    if (!$perm) return e($default);
    return e(match ($k) {
        'd_date' => substr($perm['date_depart'], 0, 10), 'd_heure' => substr($perm['date_depart'], 11, 5),
        'r_date' => substr($perm['date_retour_prevue'], 0, 10), 'r_heure' => substr($perm['date_retour_prevue'], 11, 5),
        'e_date' => $perm['date_retour_effectif'] ? substr($perm['date_retour_effectif'], 0, 10) : '',
        'e_heure' => $perm['date_retour_effectif'] ? substr($perm['date_retour_effectif'], 11, 5) : '',
        default => $perm[$k] ?? '',
    });
};
$pageTitle = 'Permission';
$active = 'absences';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1><?= $perm ? 'Permission ' . e($perm['reference']) : 'Nouvelle permission' ?></h1>
  <a href="personnel_view.php?id=<?= $pid ?>#absences" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Retour à la fiche</a></div>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= e($er) ?></div><?php endforeach; ?>
<div class="row g-3">
<div class="col-lg-8"><div class="card"><div class="card-body">
  <div class="d-flex align-items-center gap-2 mb-3"><?= photo_html($p, 44) ?><div><b><?= e(nom_complet($p)) ?></b><div class="small-muted"><?= e($p['matricule']) ?> · <?= e($p['poste']) ?> · <?= e($p['agence']) ?></div></div></div>
  <form method="post" id="fPerm"><?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-md-5"><label class="form-label">Motif</label><select name="motif_id" class="form-select"><option value="">—</option>
        <?php foreach (rows('SELECT * FROM motifs_permission WHERE actif=1 ORDER BY id') as $m): ?><option value="<?= $m['id'] ?>" <?= $val('motif_id') == $m['id'] ? 'selected' : '' ?>><?= e($m['libelle']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-7"><label class="form-label">Raison de la permission</label><input name="motif_detail" class="form-control" value="<?= $val('motif_detail') ?>" placeholder="Précisez la raison…"></div>
      <div class="col-12"><div class="p-3 rounded-3 bg-light border">
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label fw-semibold"><i class="bi bi-box-arrow-right text-danger me-1"></i>Départ *</label><div class="input-group"><input type="date" name="d_date" class="form-control calc" value="<?= $val('d_date', date('Y-m-d')) ?>" required><input type="time" name="d_heure" class="form-control calc" value="<?= $val('d_heure', date('H:00')) ?>" required></div></div>
          <div class="col-md-6"><label class="form-label fw-semibold"><i class="bi bi-box-arrow-in-left text-success me-1"></i>Retour prévu *</label><div class="input-group"><input type="date" name="r_date" class="form-control calc" value="<?= $val('r_date', date('Y-m-d')) ?>" required><input type="time" name="r_heure" class="form-control calc" value="<?= $val('r_heure') ?>" required></div></div>
        </div>
        <div id="calcBox" class="mt-2 small"></div>
      </div></div>
      <?php if ($perm): ?>
      <div class="col-md-6"><label class="form-label">Retour effectif (constaté)</label><div class="input-group"><input type="date" name="e_date" class="form-control" value="<?= $val('e_date') ?>"><input type="time" name="e_heure" class="form-control" value="<?= $val('e_heure') ?>"></div></div>
      <?php endif; ?>
      <?php if ($needForce): ?><div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="forcer" value="1" id="forcer"><label class="form-check-label text-danger fw-semibold" for="forcer">Autoriser exceptionnellement le dépassement du plafond</label></div></div><?php endif; ?>
    </div>
    <div class="d-flex gap-2 mt-4">
      <button class="btn btn-brand"><i class="bi bi-check2-circle me-1"></i>Valider la permission</button>
      <?php if ($perm): ?><a href="print.php?type=permission&id=<?= $id ?>" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Imprimer</a><?php endif; ?>
    </div>
  </form>
  <?php if ($perm && $perm['statut'] === 'VALIDE'): ?>
    <form method="post" class="mt-3" data-confirm="Annuler cette permission ?"><?= csrf_field() ?><input type="hidden" name="op" value="annuler"><button class="btn btn-sm btn-outline-danger">Annuler la permission</button></form>
  <?php endif; ?>
</div></div></div>
<div class="col-lg-4"><div class="card"><div class="card-body small">
  <h6>Règles</h6>
  <ul class="mb-0">
    <li>Plafond annuel : <b><?= e(param('permission_plafond_jours', 10)) ?> jour(s)</b> (<?= e(param('heures_par_jour', 8)) ?> h/jour).</li>
    <li>La durée est calculée sur les heures de travail (<?= e(param('heure_debut_travail')) ?>–<?= e(param('heure_fin_travail')) ?>), hors dimanches et jours fériés.</li>
    <li>Après validation, imprimez le <b>billet de sortie</b> à faire signer.</li>
  </ul>
</div></div></div>
</div>
<?php
$extraJs = '<script>
const PID=' . $pid . ', ID=' . $id . ';
function calc(){ const f=document.getElementById("fPerm");
  const d=f.d_date.value+" "+f.d_heure.value, r=f.r_date.value+" "+f.r_heure.value; const box=document.getElementById("calcBox");
  if(!f.d_heure.value||!f.r_heure.value){box.innerHTML="";return;}
  fetch("permission_form.php?action=calc&pid="+PID+"&id="+ID+"&depart="+encodeURIComponent(d)+"&retour="+encodeURIComponent(r)).then(x=>x.json()).then(j=>{
    if(!j.ok){box.innerHTML="<span class=\"text-danger\">Le retour doit être après le départ.</span>";return;}
    box.innerHTML="Durée : <b>"+j.texte+"</b> · déjà utilisé cette année : "+j.utilise+" · reste : "+j.reste+(j.depasse?" <span class=\"badge text-bg-danger\">Plafond dépassé</span>":"");
  });}
document.querySelectorAll(".calc").forEach(i=>i.addEventListener("change",calc)); calc();
</script>';
require __DIR__ . '/includes/footer.php';
