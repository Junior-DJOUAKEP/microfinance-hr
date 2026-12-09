<?php
/**
 * Lettres / documents générés : création depuis un modèle, édition libre, impression.
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_write();

$id = (int)($_GET['id'] ?? 0);

if (($_GET['action'] ?? '') === 'delete' && is_post()) {
    check_csrf();
    $l = row('SELECT * FROM lettres WHERE id=?', [$id]);
    if ($l) {
        q('UPDATE lettres SET deleted_at=NOW() WHERE id=?', [$id]);
        log_action('LETTRE_CORBEILLE', $l['reference'], $l['titre']);
        flash('success', 'Document envoyé à la corbeille.');
    }
    redirect('personnel_view.php?id=' . (int)($l['personnel_id'] ?? 0) . '#lettres');
}

$l = $id ? row('SELECT * FROM lettres WHERE id=? AND deleted_at IS NULL', [$id]) : null;
if ($id && !$l) { flash('danger', 'Document introuvable.'); redirect('personnel.php'); }
$pid = $l ? (int)$l['personnel_id'] : (int)($_GET['pid'] ?? 0);
$p = personnel_get($pid);
if (!$p) { flash('danger', 'Agent introuvable.'); redirect('personnel.php'); }

$modeleId = $l ? $l['modele_id'] : (int)($_GET['modele'] ?? 0);
$modele = $modeleId ? row('SELECT * FROM lettre_modeles WHERE id=?', [$modeleId]) : null;

if (is_post()) {
    check_csrf();
    $titre = in_str($_POST['titre'] ?? '', 150) ?: 'Document';
    $contenu = sanitize_html($_POST['contenu'] ?? '');
    if (trim(strip_tags($contenu)) === '') {
        flash('danger', 'Le contenu du document est vide.');
    } else {
        if ($l) {
            q('UPDATE lettres SET titre=?, contenu=?, updated_at=NOW() WHERE id=?', [$titre, $contenu, $id]);
            log_action('LETTRE_MODIF', $l['reference'] . ' — ' . nom_complet($p), $titre);
        } else {
            $ref = next_reference('DOC', 'lettres');
            q('INSERT INTO lettres (personnel_id, modele_id, titre, contenu, reference, created_by) VALUES (?,?,?,?,?,?)', [$pid, $modele['id'] ?? null, $titre, $contenu, $ref, current_user()['id']]);
            $id = (int)db()->lastInsertId();
            log_action('LETTRE_CREATION', $ref . ' — ' . nom_complet($p), $titre);
        }
        flash('success', 'Document enregistré. <a href="print.php?type=lettre&id=' . $id . '" target="_blank" class="btn btn-sm btn-success ms-2"><i class="bi bi-printer me-1"></i>Imprimer</a>');
        redirect('lettre_form.php?id=' . $id);
    }
}

$titre = $l['titre'] ?? ($modele ? trim(preg_replace('/\s*\([^)]*\)\s*$/', '', $modele['titre'])) : 'Document');
$contenu = $l['contenu'] ?? ($modele ? render_lettre($modele['contenu'], lettre_variables($p)) : '<p></p>');

$pageTitle = $titre;
$active = 'personnel';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1><?= $l ? e($l['reference']) . ' — ' : '' ?><?= e($titre) ?></h1>
  <div class="d-flex gap-2"><?php if ($l): ?><a href="print.php?type=lettre&id=<?= $id ?>" target="_blank" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Imprimer / PDF</a><?php endif; ?>
  <a href="personnel_view.php?id=<?= $pid ?>#lettres" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Retour à la fiche</a></div></div>

<div class="alert alert-light border small"><i class="bi bi-info-circle me-1"></i>Le texte a été pré-rempli avec les informations de <b><?= e(nom_complet($p)) ?></b> (dates, poste, agence…). Vous pouvez <b>modifier librement</b> le contenu avant d'enregistrer. L'en-tête (logo <?= e(APP_CLIENT) ?>), la référence, la date et les signatures sont ajoutés automatiquement à l'impression.</div>

<form method="post" id="fL"><?= csrf_field() ?>
  <div class="mb-3"><label class="form-label">Titre du document</label><input name="titre" class="form-control form-control-lg" value="<?= e($titre) ?>"></div>
  <div class="editor-toolbar d-flex flex-wrap gap-1">
    <?php foreach ([['bold', 'type-bold'], ['italic', 'type-italic'], ['underline', 'type-underline'], ['insertUnorderedList', 'list-ul'], ['insertOrderedList', 'list-ol'], ['justifyLeft', 'text-left'], ['justifyCenter', 'text-center'], ['justifyRight', 'text-right'], ['justifyFull', 'justify'], ['removeFormat', 'eraser']] as [$cmd, $ic]): ?>
      <button type="button" class="btn btn-light" onmousedown="event.preventDefault();document.execCommand('<?= $cmd ?>')" title="<?= $cmd ?>"><i class="bi bi-<?= $ic ?>"></i></button>
    <?php endforeach; ?>
    <select class="form-select form-select-sm w-auto" onchange="document.execCommand('formatBlock',false,this.value);this.selectedIndex=0"><option>Paragraphe…</option><option value="p">Normal</option><option value="h3">Titre</option><option value="h4">Sous-titre</option></select>
  </div>
  <div id="editor" class="editor" contenteditable="true"><?= $contenu ?></div>
  <textarea name="contenu" id="contenu" hidden></textarea>
  <div class="d-flex gap-2 mt-3 mb-4"><button class="btn btn-brand btn-lg"><i class="bi bi-save me-1"></i>Enregistrer</button></div>
</form>
<?php
$extraJs = '<script>document.getElementById("fL").addEventListener("submit",function(){document.getElementById("contenu").value=document.getElementById("editor").innerHTML;});</script>';
require __DIR__ . '/includes/footer.php';
