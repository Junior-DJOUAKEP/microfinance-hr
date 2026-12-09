<?php
/**
 * Événements de carrière : ajout (met à jour la fiche) et suppression (Super admin).
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_write();
if (!is_post()) redirect('personnel.php');
check_csrf();

$action = $_GET['action'] ?? '';

if ($action === 'delete') {
    require_superadmin();
    $ev = row('SELECT * FROM carriere WHERE id=?', [(int)$_GET['id']]);
    if ($ev && !in_array($ev['type_evenement'], ['ENTREE', 'DEPART'], true)) {
        q('DELETE FROM carriere WHERE id=?', [$ev['id']]);
        log_action('CARRIERE_SUPPR', 'Agent #' . $ev['personnel_id'], $ev['type_evenement'] . ' du ' . $ev['date_effet']);
        flash('success', 'Événement supprimé de l\'historique.');
    }
    redirect('personnel_view.php?id=' . (int)($ev['personnel_id'] ?? 0) . '#parcours');
}

$pid = (int)($_GET['pid'] ?? 0);
$p = personnel_get($pid);
if (!$p || !$p['actif']) { flash('danger', 'Agent introuvable ou sorti.'); redirect('personnel.php'); }

$type = $_POST['type_evenement'] ?? '';
$date = in_date($_POST['date_effet'] ?? '');
if (!isset(types_evenements()[$type]) || !$date) { flash('danger', 'Type ou date d\'effet invalide.'); redirect('personnel_view.php?id=' . $pid . '#parcours'); }

$codes = array_column(statuts_list(), 'code', 'id');
$new = ['statut_id' => (int)$p['statut_id'], 'poste_id' => $p['poste_id'] ? (int)$p['poste_id'] : null, 'agence_id' => (int)$p['agence_id'], 'service_id' => $p['service_id'] ? (int)$p['service_id'] : null];
$upd = [];
$posteIn = in_int($_POST['poste_id'] ?? '');
$serviceIn = in_int($_POST['service_id'] ?? '');

switch ($type) {
    case 'CHANGEMENT_STATUT':
        $new['statut_id'] = (int)$_POST['statut_id'];
        if ($posteIn) $new['poste_id'] = $posteIn;
        $c = $codes[$new['statut_id']] ?? '';
        if ($c === 'ESSAI') { $upd['date_fin_essai'] = in_date($_POST['date_fin_essai'] ?? ''); $upd['essai_renouvele'] = 0; }
        if (in_array($c, ['STAGE_ACAD', 'STAGE_PRO'], true)) { $upd['date_debut_stage'] = in_date($_POST['date_debut_stage'] ?? '') ?: $date; $upd['date_fin_stage'] = in_date($_POST['date_fin_stage'] ?? ''); }
        if (in_array($c, ['EMPLOYE', 'COLLECTEUR'], true) && !$p['date_confirmation']) $upd['date_confirmation'] = $date;
        break;
    case 'RENOUVELLEMENT_ESSAI':
        $upd['date_fin_essai'] = in_date($_POST['date_fin_essai'] ?? '');
        $upd['essai_renouvele'] = 1;
        if (!$upd['date_fin_essai']) { flash('danger', 'Indiquez la nouvelle date de fin de période d\'essai.'); redirect('personnel_view.php?id=' . $pid . '#parcours'); }
        break;
    case 'CONFIRMATION':
        $new['statut_id'] = (int)$_POST['statut_id'];
        if (!in_array($codes[$new['statut_id']] ?? '', ['EMPLOYE', 'COLLECTEUR'], true)) { flash('danger', 'La confirmation doit mener au statut Employé(e) ou Collecteur(trice).'); redirect('personnel_view.php?id=' . $pid . '#parcours'); }
        if ($posteIn) $new['poste_id'] = $posteIn;
        $upd['date_confirmation'] = $date;
        $upd['type_contrat'] = ($_POST['type_contrat'] ?? 'CDI') === 'CDD' ? 'CDD' : 'CDI';
        $upd['date_fin_contrat'] = $upd['type_contrat'] === 'CDD' ? in_date($_POST['date_fin_contrat'] ?? '') : null;
        break;
    case 'PROMOTION':
        if (!$posteIn) { flash('danger', 'Choisissez le nouveau poste.'); redirect('personnel_view.php?id=' . $pid . '#parcours'); }
        $new['poste_id'] = $posteIn;
        if ($serviceIn) $new['service_id'] = $serviceIn;
        break;
    case 'MUTATION':
        $new['agence_id'] = (int)$_POST['agence_id'];
        if ($posteIn) $new['poste_id'] = $posteIn;
        $isDg = (int)val('SELECT is_dg FROM agences WHERE id=?', [$new['agence_id']]);
        $new['service_id'] = $isDg ? $serviceIn : null;
        if ($new['agence_id'] === (int)$p['agence_id']) { flash('warning', 'La nouvelle agence est identique à l\'actuelle.'); redirect('personnel_view.php?id=' . $pid . '#parcours'); }
        break;
    case 'CHANGEMENT_SERVICE':
        $new['service_id'] = $serviceIn;
        break;
    case 'CONTRAT':
        $upd['type_contrat'] = ($_POST['type_contrat'] ?? 'CDI') === 'CDD' ? 'CDD' : 'CDI';
        $upd['date_fin_contrat'] = $upd['type_contrat'] === 'CDD' ? in_date($_POST['date_fin_contrat'] ?? '') : null;
        break;
}

$fichier = null;
if (!empty($_FILES['fichier']['name'])) {
    try { $fichier = store_upload($_FILES['fichier'], 'carriere', ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx']); }
    catch (Exception $ex) { flash('danger', 'Justificatif : ' . $ex->getMessage()); redirect('personnel_view.php?id=' . $pid . '#parcours'); }
}

$pdo = db();
$pdo->beginTransaction();
try {
    q('INSERT INTO carriere (personnel_id, type_evenement, date_effet, ancien_statut_id, nouveau_statut_id, ancien_poste_id, nouveau_poste_id, ancienne_agence_id, nouvelle_agence_id, ancien_service_id, nouveau_service_id, reference, observation, fichier, nom_fichier, created_by)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [$pid, $type, $date, $p['statut_id'], $new['statut_id'], $p['poste_id'], $new['poste_id'], $p['agence_id'], $new['agence_id'], $p['service_id'], $new['service_id'],
         in_str($_POST['reference'] ?? '', 100), in_str($_POST['observation'] ?? '', 5000), $fichier['path'] ?? null, $fichier['original'] ?? null, current_user()['id']]);
    $all = array_merge($new, $upd);
    $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($all)));
    q("UPDATE personnel SET $set, updated_at = NOW() WHERE id = ?", [...array_values($all), $pid]);
    // Nouveau statut : ajouter à la checklist les pièces requises manquantes
    if ($new['statut_id'] !== (int)$p['statut_id']) {
        $exist = array_map('mb_strtolower', array_column(rows('SELECT libelle FROM personnel_checklist WHERE personnel_id=?', [$pid]), 'libelle'));
        foreach (rows('SELECT libelle FROM checklist_items WHERE statut_id=? ORDER BY ordre', [$new['statut_id']]) as $it) {
            if (!in_array(mb_strtolower($it['libelle']), $exist, true)) q('INSERT INTO personnel_checklist (personnel_id, libelle, fourni, updated_at) VALUES (?,?,0,NOW())', [$pid, $it['libelle']]);
        }
    }
    $pdo->commit();
    unset($_SESSION['nb_alertes']);
    log_action('CARRIERE_' . $type, $p['matricule'] . ' ' . nom_complet($p), 'Date d\'effet ' . $date);
    flash('success', 'Événement « ' . e(types_evenements()[$type][0]) . ' » enregistré, fiche mise à jour.');
} catch (Throwable $ex) {
    $pdo->rollBack();
    flash('danger', 'Erreur : ' . e($ex->getMessage()));
}
redirect('personnel_view.php?id=' . $pid . '#parcours');
