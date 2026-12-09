<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_write();
if (!is_post()) redirect('personnel.php');
check_csrf();
$id = (int)($_GET['id'] ?? 0);
$p = personnel_get($id);
if (!$p) { flash('danger', 'Agent introuvable.'); redirect('personnel.php'); }

switch ($_GET['action'] ?? '') {
    case 'checklist':
        $ok = array_map('intval', $_POST['fourni'] ?? []);
        foreach (rows('SELECT id FROM personnel_checklist WHERE personnel_id=?', [$id]) as $c) {
            q('UPDATE personnel_checklist SET fourni=?, updated_at=NOW() WHERE id=?', [in_array((int)$c['id'], $ok, true) ? 1 : 0, $c['id']]);
        }
        unset($_SESSION['nb_alertes']);
        log_action('CHECKLIST_MAJ', $p['matricule'] . ' ' . nom_complet($p));
        flash('success', 'Checklist mise à jour.');
        redirect('personnel_view.php?id=' . $id);

    case 'delete':
        q('UPDATE personnel SET deleted_at = NOW() WHERE id=?', [$id]);
        unset($_SESSION['nb_alertes']);
        log_action('PERSONNEL_CORBEILLE', $p['matricule'] . ' ' . nom_complet($p));
        flash('success', 'Fiche de ' . e(nom_complet($p)) . ' envoyée à la corbeille.');
        redirect('personnel.php');
}
redirect('personnel_view.php?id=' . $id);
