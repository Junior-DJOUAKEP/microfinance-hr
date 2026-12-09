<?php
/**
 * Documents : téléversement, consultation sécurisée, téléchargement, suppression (corbeille).
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();
$action = $_GET['action'] ?? '';
$id = (int)($_GET['id'] ?? 0);

switch ($action) {
    case 'upload':
        require_write();
        if (!is_post()) redirect('personnel.php');
        check_csrf();
        $pid = (int)($_GET['pid'] ?? 0);
        $p = personnel_get($pid);
        $cats = categories_documents();
        $cat = $_POST['categorie'] ?? '';
        if (!$p || !isset($cats[$cat])) { flash('danger', 'Requête invalide.'); redirect('personnel.php'); }
        try {
            $f = store_upload($_FILES['fichier'] ?? [], 'documents', $cats[$cat][3]);
            $lib = in_str($_POST['libelle'] ?? '', 200) ?: $cats[$cat][0] . ' - ' . pathinfo($f['original'], PATHINFO_FILENAME);
            q('INSERT INTO documents (personnel_id, categorie, libelle, fichier, nom_original, taille, mime, uploaded_by) VALUES (?,?,?,?,?,?,?,?)',
                [$pid, $cat, $lib, $f['path'], $f['original'], $f['size'], $f['mime'], current_user()['id']]);
            log_action('DOCUMENT_AJOUT', $p['matricule'] . ' ' . nom_complet($p), $cats[$cat][0] . ' : ' . $f['original']);
            flash('success', 'Document « ' . e($lib) . ' » archivé.');
        } catch (Exception $ex) {
            flash('danger', $ex->getMessage());
        }
        redirect('personnel_view.php?id=' . $pid . '#documents');

    case 'view':
    case 'download':
        $d = row('SELECT * FROM documents WHERE id=? AND deleted_at IS NULL', [$id]);
        if (!$d && is_superadmin()) $d = row('SELECT * FROM documents WHERE id=?', [$id]);
        if (!$d) { http_response_code(404); die('Document introuvable.'); }
        log_action($action === 'view' ? 'DOCUMENT_CONSULTATION' : 'DOCUMENT_TELECHARGEMENT', 'Agent #' . $d['personnel_id'], $d['nom_original']);
        send_stored_file($d['fichier'], $d['nom_original'], $action === 'view');

    case 'photo':
        $ph = val('SELECT photo FROM personnel WHERE id=?', [$id]);
        if (!$ph) { http_response_code(404); exit; }
        header('Cache-Control: private, max-age=3600');
        send_stored_file($ph, 'photo.jpg', true);

    case 'userphoto':
        $ph = val('SELECT photo FROM users WHERE id=?', [$id]);
        if (!$ph) { http_response_code(404); exit; }
        header('Cache-Control: private, max-age=600');
        send_stored_file($ph, 'photo.jpg', true);

    case 'carriere':
        $ev = row('SELECT * FROM carriere WHERE id=?', [$id]);
        if (!$ev || !$ev['fichier']) { http_response_code(404); die('Fichier introuvable.'); }
        send_stored_file($ev['fichier'], $ev['nom_fichier'], true);

    case 'fiche':
        $fp = row('SELECT * FROM fiches_poste WHERE id=?', [$id]);
        if (!$fp || !$fp['fichier']) { http_response_code(404); die('Fichier introuvable.'); }
        send_stored_file($fp['fichier'], $fp['nom_fichier'], true);

    case 'delete':
        require_write();
        if (!is_post()) redirect('personnel.php');
        check_csrf();
        $d = row('SELECT * FROM documents WHERE id=?', [$id]);
        if ($d) {
            q('UPDATE documents SET deleted_at = NOW() WHERE id=?', [$id]);
            log_action('DOCUMENT_CORBEILLE', 'Agent #' . $d['personnel_id'], $d['nom_original']);
            flash('success', 'Document envoyé à la corbeille.');
        }
        redirect('personnel_view.php?id=' . (int)($d['personnel_id'] ?? 0) . '#documents');
}
redirect('personnel.php');
