<?php
/**
 * Départ d'un agent (démission, retraite, fin de contrat…) + checklist de sortie du matériel.
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_write();

$pid = (int)($_GET['pid'] ?? 0);
$p = personnel_get($pid);
if (!$p) { flash('danger', 'Agent introuvable.'); redirect('personnel.php'); }
$dep = row('SELECT * FROM departs WHERE personnel_id=?', [$pid]);
$types = types_depart();
// Modèle de lettre suggéré selon le type de départ
$lettreParType = ['FIN_ESSAI' => 'FIN_ESSAI', 'FIN_STAGE' => 'FIN_STAGE', 'FIN_CDD' => 'FIN_CDD', 'RUPTURE' => 'RUPTURE', 'LICENCIEMENT' => 'RUPTURE'];

if (is_post()) {
    check_csrf();
    $pdo = db();
    if (($_GET['action'] ?? '') === 'annuler') {
        if ($dep) {
            $pdo->beginTransaction();
            q('DELETE FROM departs WHERE id=?', [$dep['id']]);
            q('UPDATE personnel SET actif=1, date_sortie=NULL, motif_sortie=NULL, updated_at=NOW() WHERE id=?', [$pid]);
            q('INSERT INTO carriere (personnel_id, type_evenement, date_effet, ancien_statut_id, nouveau_statut_id, ancien_poste_id, nouveau_poste_id, ancienne_agence_id, nouvelle_agence_id, observation, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
                [$pid, 'REINTEGRATION', date('Y-m-d'), $p['statut_id'], $p['statut_id'], $p['poste_id'], $p['poste_id'], $p['agence_id'], $p['agence_id'], 'Annulation du départ (' . ($types[$dep['type_depart']] ?? '') . ' du ' . fdate($dep['date_depart']) . ')', current_user()['id']]);
            $pdo->commit();
            log_action('DEPART_ANNULE', $p['matricule'] . ' ' . nom_complet($p));
            flash('success', 'Départ annulé : l\'agent est de nouveau en activité.');
        }
        redirect('personnel_view.php?id=' . $pid . '#depart');
    }
    $type = $_POST['type_depart'] ?? '';
    $date = in_date($_POST['date_depart'] ?? '');
    if (!isset($types[$type]) || !$date) {
        flash('danger', 'Type et date de départ obligatoires.');
        redirect('depart_form.php?pid=' . $pid);
    }
    $pdo->beginTransaction();
    try {
        if ($dep) {
            q('UPDATE departs SET type_depart=?, date_depart=?, reference=?, observation=? WHERE id=?', [$type, $date, in_str($_POST['reference'] ?? '', 100), in_str($_POST['observation'] ?? '', 5000), $dep['id']]);
            $did = (int)$dep['id'];
            q('DELETE FROM depart_checklist WHERE depart_id=?', [$did]);
            q('UPDATE carriere SET date_effet=?, observation=? WHERE personnel_id=? AND type_evenement="DEPART" ORDER BY id DESC LIMIT 1', [$date, $types[$type], $pid]);
        } else {
            q('INSERT INTO departs (personnel_id, type_depart, date_depart, reference, observation, created_by) VALUES (?,?,?,?,?,?)', [$pid, $type, $date, in_str($_POST['reference'] ?? '', 100), in_str($_POST['observation'] ?? '', 5000), current_user()['id']]);
            $did = (int)$pdo->lastInsertId();
            q('INSERT INTO carriere (personnel_id, type_evenement, date_effet, ancien_statut_id, nouveau_statut_id, ancien_poste_id, nouveau_poste_id, ancienne_agence_id, nouvelle_agence_id, reference, observation, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [$pid, 'DEPART', $date, $p['statut_id'], $p['statut_id'], $p['poste_id'], $p['poste_id'], $p['agence_id'], $p['agence_id'], in_str($_POST['reference'] ?? '', 100), $types[$type], current_user()['id']]);
        }
        foreach (($_POST['el'] ?? []) as $i => $el) {
            $el = in_str($el, 150);
            $etat = $_POST['etat'][$i] ?? 'NON_FOURNI';
            if ($el) q('INSERT INTO depart_checklist (depart_id, element, etat, observation) VALUES (?,?,?,?)', [$did, $el, in_array($etat, ['REMIS', 'PERDU', 'NON_FOURNI'], true) ? $etat : 'NON_FOURNI', in_str($_POST['obs'][$i] ?? '', 255)]);
        }
        q('UPDATE personnel SET actif=0, date_sortie=?, motif_sortie=?, updated_at=NOW() WHERE id=?', [$date, $type, $pid]);
        $pdo->commit();
        unset($_SESSION['nb_alertes']);
        log_action($dep ? 'DEPART_MODIF' : 'DEPART', $p['matricule'] . ' ' . nom_complet($p), $types[$type] . ' le ' . $date);
        $msg = 'Départ enregistré (' . e($types[$type]) . ').';
        $codeL = $lettreParType[$type] ?? null;
        $mL = $codeL ? val('SELECT id FROM lettre_modeles WHERE code=?', [$codeL]) : null;
        $mC = val("SELECT id FROM lettre_modeles WHERE code='CERTIFICAT_TRAVAIL'");
        if ($mL) $msg .= ' <a class="btn btn-sm btn-success ms-2" href="lettre_form.php?pid=' . $pid . '&modele=' . $mL . '">Générer la lettre' . ($type === 'FIN_STAGE' ? ' (stage concluant)' : '') . '</a>';
        if ($type === 'FIN_STAGE' && ($mNc = val("SELECT id FROM lettre_modeles WHERE code='FIN_STAGE_NC' AND actif=1")))
            $msg .= ' <a class="btn btn-sm btn-outline-success ms-1" href="lettre_form.php?pid=' . $pid . '&modele=' . $mNc . '">Attestation (non concluant)</a>';
        if ($mC && !in_array($type, ['FIN_STAGE', 'DECES'], true)) $msg .= ' <a class="btn btn-sm btn-outline-success ms-1" href="lettre_form.php?pid=' . $pid . '&modele=' . $mC . '">Certificat de travail</a>';
        flash('success', $msg);
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('danger', 'Erreur : ' . e($ex->getMessage()));
    }
    redirect('personnel_view.php?id=' . $pid . '#depart');
}

$lignes = $dep ? rows('SELECT element, etat, observation FROM depart_checklist WHERE depart_id=? ORDER BY id', [$dep['id']])
              : array_map(fn($e) => ['element' => $e, 'etat' => 'NON_FOURNI', 'observation' => ''], array_column(rows('SELECT libelle FROM elements_sortie WHERE actif=1 ORDER BY id'), 'libelle'));
$suggest = match ($p['statut_code']) { 'STAGE_ACAD', 'STAGE_PRO' => 'FIN_STAGE', 'ESSAI' => 'FIN_ESSAI', default => (date_retraite($p) && date_retraite($p) <= date('Y-m-d', strtotime('+3 months')) ? 'RETRAITE' : '') };
$dateSuggest = match ($suggest) { 'FIN_STAGE' => $p['date_fin_stage'], 'FIN_ESSAI' => $p['date_fin_essai'], 'RETRAITE' => date_retraite($p), default => date('Y-m-d') };

$pageTitle = 'Départ';
$active = 'retraites';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1><?= $dep ? 'Modifier le départ' : 'Enregistrer un départ' ?></h1><a href="personnel_view.php?id=<?= $pid ?>#depart" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Retour</a></div>
<form method="post" class="card"><?= csrf_field() ?><div class="card-body">
  <div class="d-flex align-items-center gap-2 mb-3"><?= photo_html($p, 44) ?><div><b><?= e(nom_complet($p)) ?></b><div class="small-muted"><?= e($p['matricule']) ?> · <?= e($p['statut']) ?> · <?= e($p['poste']) ?> · <?= e($p['agence']) ?> · entré(e) le <?= fdate($p['date_entree']) ?></div></div></div>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label">Type de départ *</label><select name="type_depart" class="form-select" required><option value="">— Choisir —</option>
      <?php foreach ($types as $k => $l): ?><option value="<?= $k ?>" <?= ($dep['type_depart'] ?? $suggest) === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label">Date de départ (dernier jour) *</label><input type="date" name="date_depart" class="form-control" value="<?= e($dep['date_depart'] ?? $dateSuggest) ?>" required></div>
    <div class="col-md-5"><label class="form-label">Référence (lettre, décision)</label><input name="reference" class="form-control" value="<?= e($dep['reference'] ?? '') ?>"></div>
    <div class="col-12"><label class="form-label">Observation</label><textarea name="observation" class="form-control" rows="2"><?= e($dep['observation'] ?? '') ?></textarea></div>
  </div>
  <h6 class="mt-4">Checklist de sortie — matériel / accessoires confiés</h6>
  <table class="table table-sm align-middle" id="tChk"><thead><tr><th>Élément</th><th style="width:330px">État</th><th>Observation</th><th></th></tr></thead><tbody>
    <?php foreach ($lignes as $i => $ln): ?>
    <tr><td><input name="el[<?= $i ?>]" class="form-control form-control-sm" value="<?= e($ln['element']) ?>"></td>
      <td><div class="btn-group btn-group-sm w-100">
        <?php foreach (['REMIS' => ['Remis', 'success'], 'PERDU' => ['Perdu', 'danger'], 'NON_FOURNI' => ['Non fourni', 'secondary']] as $k => [$lb, $c]): ?>
          <input type="radio" class="btn-check" name="etat[<?= $i ?>]" id="e<?= $i . $k ?>" value="<?= $k ?>" <?= $ln['etat'] === $k ? 'checked' : '' ?>><label class="btn btn-outline-<?= $c ?>" for="e<?= $i . $k ?>"><?= $lb ?></label>
        <?php endforeach; ?></div></td>
      <td><input name="obs[<?= $i ?>]" class="form-control form-control-sm" value="<?= e($ln['observation']) ?>"></td>
      <td><button type="button" class="btn btn-sm btn-link text-danger" onclick="this.closest('tr').remove()"><i class="bi bi-x-lg"></i></button></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <button type="button" class="btn btn-sm btn-outline-secondary" onclick="addLigne()"><i class="bi bi-plus"></i> Ajouter un élément</button>
  <div class="alert alert-warning small mt-4 mb-0"><i class="bi bi-exclamation-triangle me-1"></i>La fiche passera en <b>« Ancien personnel »</b> : elle reste archivée et consultable, jamais supprimée. Le départ peut être annulé.</div>
</div>
<div class="card-footer bg-white text-end"><button class="btn btn-danger"><i class="bi bi-box-arrow-right me-1"></i>Valider le départ</button></div>
</form>
<?php
$n = count($lignes);
$extraJs = "<script>let NL=$n; function addLigne(){ const i=NL++; const tr=document.createElement('tr');
tr.innerHTML='<td><input name=\"el['+i+']\" class=\"form-control form-control-sm\"></td><td><div class=\"btn-group btn-group-sm w-100\">'
+[['REMIS','Remis','success'],['PERDU','Perdu','danger'],['NON_FOURNI','Non fourni','secondary']].map(x=>'<input type=\"radio\" class=\"btn-check\" name=\"etat['+i+']\" id=\"e'+i+x[0]+'\" value=\"'+x[0]+'\" '+(x[0]==='NON_FOURNI'?'checked':'')+'><label class=\"btn btn-outline-'+x[2]+'\" for=\"e'+i+x[0]+'\">'+x[1]+'</label>').join('')
+'</div></td><td><input name=\"obs['+i+']\" class=\"form-control form-control-sm\"></td><td><button type=\"button\" class=\"btn btn-sm btn-link text-danger\" onclick=\"this.closest(\\'tr\\').remove()\"><i class=\"bi bi-x-lg\"></i></button></td>';
document.querySelector('#tChk tbody').appendChild(tr);}</script>";
require __DIR__ . '/includes/footer.php';
