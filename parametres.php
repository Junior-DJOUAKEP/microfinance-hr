<?php
/**
 * Paramètres : RH (checklists, agences, services, permissions, signataires, modèles, sortie)
 * et Super admin (entreprise, règles de congés, jours fériés, retraite, alertes, fichiers).
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_write();
$tab = $_GET['tab'] ?? 'checklists';
$SA = is_superadmin();

if (is_post()) {
    check_csrf();
    $op = $_POST['op'] ?? '';
    $saOnly = ['entreprise', 'conges_regles', 'type_conge', 'type_conge_toggle', 'ferie_add', 'ferie_del', 'systeme', 'statut_droit'];
    if (in_array($op, $saOnly, true)) require_superadmin();
    try {
        switch ($op) {
            // ---- Checklists
            case 'item_add':
                if ($l = in_str($_POST['libelle'] ?? '', 150)) q('INSERT INTO checklist_items (statut_id, libelle, ordre) VALUES (?,?,(SELECT COALESCE(MAX(o),0)+1 FROM (SELECT ordre o FROM checklist_items WHERE statut_id=?) x))', [(int)$_POST['statut_id'], $l, (int)$_POST['statut_id']]);
                break;
            case 'item_edit':
                if ($l = in_str($_POST['libelle'] ?? '', 150)) q('UPDATE checklist_items SET libelle=? WHERE id=?', [$l, (int)$_POST['id']]);
                break;
            case 'item_del':
                q('DELETE FROM checklist_items WHERE id=?', [(int)$_POST['id']]);
                break;
            case 'statut_droit':
                q('UPDATE statuts SET droit_conges=? WHERE id=?', [!empty($_POST['droit']) ? 1 : 0, (int)$_POST['id']]);
                break;
            // ---- Agences / villes / services
            case 'ville_add':
                if ($l = in_str($_POST['nom'] ?? '', 100)) q('INSERT IGNORE INTO villes (region_id, nom) VALUES (?,?)', [(int)$_POST['region_id'], $l]);
                break;
            case 'agence_save':
                $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $_POST['code'] ?? ''));
                $nom = in_str($_POST['nom'] ?? '', 120);
                if (!$nom || !$code) throw new Exception('Nom et code de l\'agence obligatoires.');
                if (val('SELECT COUNT(*) FROM agences WHERE code=? AND id<>?', [$code, (int)$_POST['id']])) throw new Exception('Ce code d\'agence existe déjà.');
                $vals = [(int)$_POST['ville_id'], $nom, substr($code, 0, 10), in_str($_POST['adresse'] ?? ''), in_str($_POST['telephone'] ?? '', 50)];
                if ((int)$_POST['id']) q('UPDATE agences SET ville_id=?, nom=?, code=?, adresse=?, telephone=? WHERE id=?', [...$vals, (int)$_POST['id']]);
                else q('INSERT INTO agences (ville_id, nom, code, adresse, telephone) VALUES (?,?,?,?,?)', $vals);
                log_action('AGENCE_ENREGISTREE', $nom);
                break;
            case 'agence_toggle':
                $id = (int)$_POST['id'];
                if (val('SELECT is_dg FROM agences WHERE id=?', [$id])) throw new Exception('La Direction Générale ne peut pas être désactivée.');
                if (val('SELECT actif FROM agences WHERE id=?', [$id]) && val('SELECT COUNT(*) FROM personnel WHERE agence_id=? AND actif=1 AND deleted_at IS NULL', [$id])) throw new Exception('Impossible : du personnel actif est affecté à cette agence (faites d\'abord les mutations).');
                q('UPDATE agences SET actif = 1 - actif WHERE id=?', [$id]);
                break;
            case 'service_save':
                if (!$l = in_str($_POST['nom'] ?? '', 120)) throw new Exception('Nom du service obligatoire.');
                if ((int)$_POST['id']) q('UPDATE services SET nom=?, description=? WHERE id=?', [$l, in_str($_POST['description'] ?? ''), (int)$_POST['id']]);
                else q('INSERT INTO services (nom, description) VALUES (?,?)', [$l, in_str($_POST['description'] ?? '')]);
                break;
            case 'service_toggle':
                q('UPDATE services SET actif = 1 - actif WHERE id=?', [(int)$_POST['id']]);
                break;
            // ---- Permissions
            case 'permission_regles':
                set_param('permission_plafond_jours', max(0, (float)str_replace(',', '.', $_POST['plafond'] ?? 10)));
                break;
            case 'motif_add':
                if ($l = in_str($_POST['libelle'] ?? '', 120)) q('INSERT INTO motifs_permission (libelle) VALUES (?)', [$l]);
                break;
            case 'motif_toggle':
                q('UPDATE motifs_permission SET actif = 1 - actif WHERE id=?', [(int)$_POST['id']]);
                break;
            // ---- Signataires
            case 'signataires':
                $doc = preg_replace('/[^A-Za-z0-9_]/', '', $_POST['doc'] ?? '');
                q('DELETE FROM signataires WHERE doc_type=?', [$doc]);
                foreach (($_POST['libelle'] ?? []) as $i => $l) if ($l = in_str($l, 120)) q('INSERT INTO signataires (doc_type, ordre, libelle, nom) VALUES (?,?,?,?)', [$doc, $i + 1, $l, in_str($_POST['nom'][$i] ?? '', 150)]);
                break;
            // ---- Modèles de lettres
            case 'modele_save':
                $titre = in_str($_POST['titre'] ?? '', 150);
                $contenu = sanitize_html($_POST['contenu'] ?? '');
                if (!$titre || trim(strip_tags($contenu)) === '') throw new Exception('Titre et contenu obligatoires.');
                if ((int)$_POST['id']) q('UPDATE lettre_modeles SET titre=?, contenu=? WHERE id=?', [$titre, $contenu, (int)$_POST['id']]);
                else q('INSERT INTO lettre_modeles (code, titre, contenu) VALUES (?,?,?)', ['PERSO_' . strtoupper(bin2hex(random_bytes(3))), $titre, $contenu]);
                log_action('MODELE_LETTRE', $titre);
                break;
            case 'modele_toggle':
                q('UPDATE lettre_modeles SET actif = 1 - actif WHERE id=?', [(int)$_POST['id']]);
                break;
            // ---- Éléments de sortie
            case 'element_add':
                if ($l = in_str($_POST['libelle'] ?? '', 120)) q('INSERT INTO elements_sortie (libelle) VALUES (?)', [$l]);
                break;
            case 'element_toggle':
                q('UPDATE elements_sortie SET actif = 1 - actif WHERE id=?', [(int)$_POST['id']]);
                break;
            // ---- Super admin
            case 'entreprise':
                foreach (['entreprise_nom', 'entreprise_raison', 'entreprise_adresse', 'entreprise_telephone', 'entreprise_email', 'entreprise_ville', 'matricule_prefixe'] as $k) set_param($k, trim($_POST[$k] ?? ''));
                break;
            case 'conges_regles':
                foreach (['conges_jours_par_mois', 'conges_majoration_jours', 'conges_majoration_periode', 'conges_eligibilite_ans', 'heures_par_jour'] as $k) set_param($k, max(0, (float)str_replace(',', '.', $_POST[$k] ?? 0)));
                set_param('conges_exclure_samedi', !empty($_POST['conges_exclure_samedi']) ? '1' : '0');
                foreach (['heure_debut_travail', 'heure_fin_travail'] as $k) if (preg_match('/^\d{2}:\d{2}$/', $_POST[$k] ?? '')) set_param($k, $_POST[$k]);
                break;
            case 'type_conge':
                $v = [in_str($_POST['libelle'] ?? '', 120), !empty($_POST['deductible']) ? 1 : 0, !empty($_POST['soumis']) ? 1 : 0, in_int($_POST['duree_max'] ?? ''), ($_POST['mode'] ?? '') === 'CALENDAIRES' ? 'CALENDAIRES' : 'OUVRABLES'];
                if (!$v[0]) throw new Exception('Libellé obligatoire.');
                if ((int)$_POST['id']) q('UPDATE types_conges SET libelle=?, deductible=?, soumis_eligibilite=?, duree_max_jours=?, mode_calcul=? WHERE id=?', [...$v, (int)$_POST['id']]);
                else q('INSERT INTO types_conges (libelle, deductible, soumis_eligibilite, duree_max_jours, mode_calcul) VALUES (?,?,?,?,?)', $v);
                break;
            case 'type_conge_toggle':
                q('UPDATE types_conges SET actif = 1 - actif WHERE id=?', [(int)$_POST['id']]);
                break;
            case 'ferie_add':
                if (($l = in_str($_POST['libelle'] ?? '', 120)) && ($d = in_date($_POST['date'] ?? ''))) q('INSERT INTO jours_feries (libelle, date_ferie, recurrent) VALUES (?,?,?)', [$l, $d, !empty($_POST['recurrent']) ? 1 : 0]);
                break;
            case 'ferie_del':
                q('DELETE FROM jours_feries WHERE id=?', [(int)$_POST['id']]);
                break;
            case 'systeme':
                foreach (['retraite_age', 'alerte_essai_jours', 'alerte_stage_jours', 'alerte_cdd_jours', 'alerte_cni_jours', 'upload_max_mo'] as $k) set_param($k, max(1, (int)($_POST[$k] ?? 1)));
                break;
            default:
                throw new Exception('Opération inconnue.');
        }
        if (!in_array($op, ['agence_save'], true)) log_action('PARAMETRES', $op);
        unset($_SESSION['nb_alertes']);
        flash('success', 'Paramètres enregistrés.');
    } catch (Throwable $ex) {
        flash('danger', e($ex->getMessage()));
    }
    if (($_GET['retour'] ?? '') === 'maintenance') redirect('maintenance.php?tab=parametres&sub=' . urlencode($tab));
    redirect('parametres.php?tab=' . urlencode($tab) . (isset($_GET['doc']) ? '&doc=' . urlencode($_GET['doc']) : '') . (isset($_GET['modele']) ? '&modele=' . (int)$_GET['modele'] : ''));
}

$tabs = ['checklists' => ['Checklists par statut', 'bi-list-check'], 'agences' => ['Agences & villes', 'bi-building'], 'services' => ['Services (DG)', 'bi-diagram-2'],
    'permissions' => ['Permissions', 'bi-door-open'], 'signataires' => ['Signataires des documents', 'bi-pen'], 'modeles' => ['Modèles de lettres', 'bi-envelope-paper'], 'sortie' => ['Checklist de sortie', 'bi-box-arrow-right']];
if (!isset($tabs[$tab])) $tab = 'checklists';
$f = fn($tabName, $op) => '<input type="hidden" name="csrf" value="' . csrf_token() . '"><input type="hidden" name="op" value="' . $op . '">';
$act = fn($extra = '') => 'parametres.php?tab=' . $tab . $extra;

$pageTitle = 'Paramètres';
$active = 'parametres';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Paramètres</h1></div>
<div class="row g-3">
<div class="col-lg-3"><div class="list-group">
  <?php foreach ($tabs as $k => [$l, $ic]): ?><a href="?tab=<?= $k ?>" class="list-group-item list-group-item-action <?= $tab === $k ? 'active' : '' ?>"><i class="bi <?= $ic ?> me-2"></i><?= $l ?></a><?php endforeach; ?>
</div></div>
<div class="col-lg-9">

<?php if ($tab === 'checklists'): ?>
  <p class="small-muted">Pièces à demander à chaque profil. Elles apparaissent automatiquement à la création d'un agent selon le statut choisi.</p>
  <?php foreach (statuts_list() as $s): ?>
  <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><span><?= e($s['libelle']) ?></span>
    <?php if ($SA): ?><form method="post" action="<?= $act() ?>" class="d-flex align-items-center gap-2"><?= $f($tab, 'statut_droit') ?><input type="hidden" name="id" value="<?= $s['id'] ?>">
      <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="droit" value="1" onchange="this.form.submit()" <?= $s['droit_conges'] ? 'checked' : '' ?>><label class="form-check-label small">Droit aux congés</label></div></form>
    <?php else: ?><span class="small"><?= $s['droit_conges'] ? 'Droit aux congés' : 'Permissions uniquement' ?></span><?php endif; ?></div>
    <ul class="list-group list-group-flush">
      <?php foreach (rows('SELECT * FROM checklist_items WHERE statut_id=? ORDER BY ordre, id', [$s['id']]) as $it): ?>
      <li class="list-group-item d-flex gap-2"><form method="post" action="<?= $act() ?>" class="d-flex gap-2 flex-grow-1"><?= $f($tab, 'item_edit') ?><input type="hidden" name="id" value="<?= $it['id'] ?>"><input name="libelle" class="form-control form-control-sm" value="<?= e($it['libelle']) ?>"><button class="btn btn-sm btn-light"><i class="bi bi-check"></i></button></form>
        <form method="post" action="<?= $act() ?>" data-confirm="Retirer cette pièce ?"><?= $f($tab, 'item_del') ?><input type="hidden" name="id" value="<?= $it['id'] ?>"><button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form></li>
      <?php endforeach; ?>
      <li class="list-group-item"><form method="post" action="<?= $act() ?>" class="d-flex gap-2"><?= $f($tab, 'item_add') ?><input type="hidden" name="statut_id" value="<?= $s['id'] ?>"><input name="libelle" class="form-control form-control-sm" placeholder="Nouvelle pièce à fournir…" required><button class="btn btn-sm btn-brand"><i class="bi bi-plus"></i> Ajouter</button></form></li>
    </ul></div>
  <?php endforeach; ?>

<?php elseif ($tab === 'agences'): $edit = isset($_GET['edit']) ? row('SELECT * FROM agences WHERE id=?', [(int)$_GET['edit']]) : null; $villes = rows('SELECT v.*, r.nom region FROM villes v JOIN regions r ON r.id=v.region_id ORDER BY r.nom, v.nom'); ?>
  <div class="card mb-3"><div class="card-header"><?= $edit ? 'Modifier l\'agence' : 'Nouvelle agence' ?></div><div class="card-body">
    <form method="post" action="<?= $act() ?>" class="row g-2"><?= $f($tab, 'agence_save') ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
      <div class="col-md-4"><label class="form-label small">Région → Ville *</label><select name="ville_id" class="form-select" required><?php $rg = ''; foreach ($villes as $v): if ($rg !== $v['region']) { echo ($rg ? '</optgroup>' : '') . '<optgroup label="' . e($v['region']) . '">'; $rg = $v['region']; } ?><option value="<?= $v['id'] ?>" <?= ($edit['ville_id'] ?? '') == $v['id'] ? 'selected' : '' ?>><?= e($v['nom']) ?></option><?php endforeach; ?></optgroup></select></div>
      <div class="col-md-4"><label class="form-label small">Nom *</label><input name="nom" class="form-control" value="<?= e($edit['nom'] ?? '') ?>" placeholder="Agence Akwa" required></div>
      <div class="col-md-4"><label class="form-label small">Code (matricules) *</label><input name="code" class="form-control text-uppercase" maxlength="10" value="<?= e($edit['code'] ?? '') ?>" placeholder="AKW" required></div>
      <div class="col-md-6"><label class="form-label small">Adresse</label><input name="adresse" class="form-control" value="<?= e($edit['adresse'] ?? '') ?>"></div>
      <div class="col-md-4"><label class="form-label small">Téléphone</label><input name="telephone" class="form-control" value="<?= e($edit['telephone'] ?? '') ?>"></div>
      <div class="col-md-2 d-flex align-items-end"><button class="btn btn-brand w-100"><?= $edit ? 'Enregistrer' : 'Créer' ?></button></div>
    </form>
    <hr><form method="post" action="<?= $act() ?>" class="row g-2 align-items-end"><?= $f($tab, 'ville_add') ?>
      <div class="col-md-5"><label class="form-label small">Ville manquante ? Région</label><select name="region_id" class="form-select"><?php foreach (rows('SELECT * FROM regions ORDER BY nom') as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['nom']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-5"><input name="nom" class="form-control" placeholder="Nom de la ville" required></div><div class="col-md-2"><button class="btn btn-outline-secondary w-100">Ajouter</button></div></form>
  </div></div>
  <div class="card"><table class="table table-hover mb-0"><thead><tr><th>Agence</th><th>Code</th><th>Ville</th><th>Région</th><th>Effectif</th><th>État</th><th></th></tr></thead><tbody>
    <?php foreach (agences_list(true) as $a): ?><tr class="<?= $a['actif'] ? '' : 'text-muted' ?>"><td class="fw-semibold"><?= e($a['nom']) ?><?= $a['is_dg'] ? ' <span class="badge text-bg-warning">DG</span>' : '' ?></td><td><code><?= e($a['code']) ?></code></td><td><?= e($a['ville']) ?></td><td><?= e($a['region']) ?></td>
      <td><?= (int)val('SELECT COUNT(*) FROM personnel WHERE agence_id=? AND actif=1 AND deleted_at IS NULL', [$a['id']]) ?></td><td><?= $a['actif'] ? 'Active' : 'Inactive' ?></td>
      <td class="text-end text-nowrap"><a href="?tab=agences&edit=<?= $a['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a>
        <?php if (!$a['is_dg']): ?><form method="post" action="<?= $act() ?>" class="d-inline"><?= $f($tab, 'agence_toggle') ?><input type="hidden" name="id" value="<?= $a['id'] ?>"><button class="btn btn-sm btn-light"><?= $a['actif'] ? 'Désactiver' : 'Activer' ?></button></form><?php endif; ?></td></tr><?php endforeach; ?>
  </tbody></table></div>

<?php elseif ($tab === 'services'): ?>
  <div class="card"><div class="card-body">
    <form method="post" action="<?= $act() ?>" class="row g-2 mb-3"><?= $f($tab, 'service_save') ?><input type="hidden" name="id" value="0">
      <div class="col-md-5"><input name="nom" class="form-control" placeholder="Nom du service" required></div><div class="col-md-5"><input name="description" class="form-control" placeholder="Description"></div><div class="col-md-2"><button class="btn btn-brand w-100">Ajouter</button></div></form>
    <table class="table"><tbody>
    <?php foreach (rows('SELECT * FROM services ORDER BY nom') as $s): ?><tr class="<?= $s['actif'] ? '' : 'text-muted' ?>"><td colspan="2"><form method="post" action="<?= $act() ?>" class="d-flex gap-2"><?= $f($tab, 'service_save') ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><input name="nom" class="form-control form-control-sm" value="<?= e($s['nom']) ?>"><input name="description" class="form-control form-control-sm" value="<?= e($s['description']) ?>"><button class="btn btn-sm btn-light"><i class="bi bi-check"></i></button></form></td>
      <td class="text-end"><form method="post" action="<?= $act() ?>"><?= $f($tab, 'service_toggle') ?><input type="hidden" name="id" value="<?= $s['id'] ?>"><button class="btn btn-sm btn-light"><?= $s['actif'] ? 'Désactiver' : 'Activer' ?></button></form></td></tr><?php endforeach; ?>
    </tbody></table></div></div>

<?php elseif ($tab === 'permissions'): ?>
  <div class="card mb-3"><div class="card-header">Plafond annuel</div><div class="card-body">
    <form method="post" action="<?= $act() ?>" class="row g-2 align-items-end"><?= $f($tab, 'permission_regles') ?>
      <div class="col-md-4"><label class="form-label small">Plafond de permissions par agent et par an (jours)</label><input name="plafond" class="form-control" value="<?= e(param('permission_plafond_jours', 10)) ?>"></div>
      <div class="col-md-5 small-muted">1 jour = <?= e(param('heures_par_jour', 8)) ?> h de travail. Au-delà, la RH doit cocher un dépassement exceptionnel (tracé dans le journal).</div>
      <div class="col-md-3"><button class="btn btn-brand w-100">Enregistrer</button></div></form></div></div>
  <div class="card"><div class="card-header">Motifs de permission</div><div class="card-body">
    <form method="post" action="<?= $act() ?>" class="d-flex gap-2 mb-3"><?= $f($tab, 'motif_add') ?><input name="libelle" class="form-control" placeholder="Nouveau motif" required><button class="btn btn-brand">Ajouter</button></form>
    <?php foreach (rows('SELECT * FROM motifs_permission ORDER BY id') as $m): ?><form method="post" action="<?= $act() ?>" class="d-flex justify-content-between border-bottom py-1"><?= $f($tab, 'motif_toggle') ?><input type="hidden" name="id" value="<?= $m['id'] ?>"><span class="<?= $m['actif'] ? '' : 'text-muted text-decoration-line-through' ?>"><?= e($m['libelle']) ?></span><button class="btn btn-sm btn-light"><?= $m['actif'] ? 'Désactiver' : 'Activer' ?></button></form><?php endforeach; ?>
  </div></div>

<?php elseif ($tab === 'signataires'):
    $docs = ['permission' => 'Billet de sortie (permission)', 'conge' => 'Titre de congé', 'depart' => 'Fiche de sortie', 'fiche_personnel' => 'Fiche individuelle / checklist', 'parcours' => 'Parcours professionnel', 'fiche_poste' => 'Fiche de poste'];
    foreach (rows('SELECT code, titre FROM lettre_modeles ORDER BY titre') as $m) $docs['lettre_' . $m['code']] = 'Lettre : ' . $m['titre'];
    $doc = isset($docs[$_GET['doc'] ?? '']) ? $_GET['doc'] : 'permission'; $sig = signataires($doc); ?>
  <div class="card"><div class="card-body">
    <p class="small-muted">Choisissez le document, puis indiquez 1 à 3 signataires (fonction et, si besoin, nom). Ils apparaissent en bas du document imprimé.</p>
    <form class="mb-3"><input type="hidden" name="tab" value="signataires"><select name="doc" class="form-select" onchange="this.form.submit()"><?php foreach ($docs as $k => $l): ?><option value="<?= $k ?>" <?= $doc === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></form>
    <form method="post" action="<?= $act('&doc=' . urlencode($doc)) ?>"><?= $f($tab, 'signataires') ?><input type="hidden" name="doc" value="<?= e($doc) ?>">
      <?php for ($i = 0; $i < 3; $i++): ?><div class="row g-2 mb-2"><div class="col-1 pt-2 text-end fw-bold"><?= $i + 1 ?>.</div>
        <div class="col-md-5"><input name="libelle[]" class="form-control" placeholder="Fonction (ex. Le Responsable RH)" value="<?= e($sig[$i]['libelle'] ?? '') ?>"></div>
        <div class="col-md-5"><input name="nom[]" class="form-control" placeholder="Nom (facultatif)" value="<?= e($sig[$i]['nom'] ?? '') ?>"></div></div><?php endfor; ?>
      <button class="btn btn-brand">Enregistrer</button></form></div></div>

<?php elseif ($tab === 'modeles'): $mid = (int)($_GET['modele'] ?? 0); $m = $mid ? row('SELECT * FROM lettre_modeles WHERE id=?', [$mid]) : null; $nouveau = isset($_GET['nouveau']); ?>
  <?php if ($m || $nouveau): ?>
  <div class="card"><div class="card-header"><?= $m ? 'Modifier le modèle' : 'Nouveau modèle' ?></div><div class="card-body">
    <form method="post" action="<?= $act($m ? '&modele=' . $mid : '') ?>" id="fM"><?= $f($tab, 'modele_save') ?><input type="hidden" name="id" value="<?= $mid ?>">
      <div class="mb-2"><input name="titre" class="form-control" placeholder="Titre du document" value="<?= e($m['titre'] ?? '') ?>" required></div>
      <div class="editor-toolbar d-flex flex-wrap gap-1">
        <?php foreach ([['bold', 'type-bold'], ['italic', 'type-italic'], ['underline', 'type-underline'], ['insertUnorderedList', 'list-ul'], ['justifyLeft', 'text-left'], ['justifyCenter', 'text-center'], ['justifyFull', 'justify']] as [$cmd, $ic]): ?><button type="button" class="btn btn-light" onmousedown="event.preventDefault();document.execCommand('<?= $cmd ?>')"><i class="bi bi-<?= $ic ?>"></i></button><?php endforeach; ?>
        <select class="form-select form-select-sm w-auto" onchange="if(this.value){document.getElementById('ed').focus();document.execCommand('insertText',false,'{{'+this.value+'}}');}this.selectedIndex=0"><option value="">Insérer une variable…</option>
          <?php foreach (['civilite', 'nom_complet', 'nom', 'prenoms', 'matricule', 'date_naissance', 'lieu_naissance', 'cni', 'adresse', 'telephone', 'poste', 'agence', 'service', 'statut', 'date_entree', 'date_confirmation', 'date_fin_essai', 'date_debut_stage', 'date_fin_stage', 'ecole', 'filiere', 'type_contrat', 'date_fin_contrat', 'date_sortie', 'motif_sortie', 'anciennete', 'date_jour', 'ville', 'entreprise', 'entreprise_adresse'] as $vv): ?><option value="<?= $vv ?>">{{<?= $vv ?>}}</option><?php endforeach; ?></select>
      </div>
      <div id="ed" class="editor" contenteditable="true" style="min-height:300px"><?= $m['contenu'] ?? '<p></p>' ?></div><textarea name="contenu" id="ct" hidden></textarea>
      <div class="mt-2 d-flex gap-2"><button class="btn btn-brand">Enregistrer le modèle</button><a href="?tab=modeles" class="btn btn-light">Retour</a></div>
    </form>
    <script>document.getElementById('fM').addEventListener('submit',()=>document.getElementById('ct').value=document.getElementById('ed').innerHTML);</script>
  </div></div>
  <?php else: ?>
  <div class="card"><div class="card-header d-flex justify-content-between"><span>Modèles de lettres et documents</span><a href="?tab=modeles&nouveau=1" class="btn btn-sm btn-brand"><i class="bi bi-plus"></i> Nouveau modèle</a></div>
    <ul class="list-group list-group-flush"><?php foreach (rows('SELECT * FROM lettre_modeles ORDER BY titre') as $mm): ?>
      <li class="list-group-item d-flex justify-content-between align-items-center"><span class="<?= $mm['actif'] ? '' : 'text-muted text-decoration-line-through' ?>"><?= e($mm['titre']) ?></span>
        <span class="d-flex gap-1"><a href="?tab=modeles&modele=<?= $mm['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i> Modifier</a>
        <form method="post" action="<?= $act() ?>"><?= $f($tab, 'modele_toggle') ?><input type="hidden" name="id" value="<?= $mm['id'] ?>"><button class="btn btn-sm btn-light"><?= $mm['actif'] ? 'Désactiver' : 'Activer' ?></button></form></span></li>
    <?php endforeach; ?></ul></div>
  <p class="small-muted mt-2">Les variables entre doubles accolades (ex. <code>{{nom_complet}}</code>, <code>{{date_entree}}</code>) sont remplacées automatiquement par les informations de l'agent. Le texte reste modifiable avant impression.</p>
  <?php endif; ?>

<?php elseif ($tab === 'sortie'): ?>
  <div class="card"><div class="card-body">
    <p class="small-muted">Éléments proposés par défaut dans la checklist de sortie (restitution du matériel). La RH peut en ajouter au cas par cas.</p>
    <form method="post" action="<?= $act() ?>" class="d-flex gap-2 mb-3"><?= $f($tab, 'element_add') ?><input name="libelle" class="form-control" placeholder="Nouvel élément (ex. Moto de service)" required><button class="btn btn-brand">Ajouter</button></form>
    <?php foreach (rows('SELECT * FROM elements_sortie ORDER BY id') as $el): ?><form method="post" action="<?= $act() ?>" class="d-flex justify-content-between border-bottom py-1"><?= $f($tab, 'element_toggle') ?><input type="hidden" name="id" value="<?= $el['id'] ?>"><span class="<?= $el['actif'] ? '' : 'text-muted text-decoration-line-through' ?>"><?= e($el['libelle']) ?></span><button class="btn btn-sm btn-light"><?= $el['actif'] ? 'Désactiver' : 'Activer' ?></button></form><?php endforeach; ?>
  </div></div>

<?php endif; ?>
</div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
