<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_write();

$id = (int)($_GET['id'] ?? 0);
$p = $id ? personnel_get($id) : null;
if ($id && !$p) { flash('danger', 'Agent introuvable.'); redirect('personnel.php'); }
$edit = (bool)$p;

$statuts = statuts_list();
$statutById = array_column($statuts, null, 'id');
$errors = [];

if (is_post()) {
    check_csrf();
    $f = $_POST;
    $d = [
        'nom' => mb_strtoupper(in_str($f['nom'] ?? '', 100) ?? ''),
        'prenoms' => in_str($f['prenoms'] ?? '', 150),
        'sexe' => ($f['sexe'] ?? '') === 'F' ? 'F' : 'M',
        'date_naissance' => in_date($f['date_naissance'] ?? ''),
        'lieu_naissance' => in_str($f['lieu_naissance'] ?? '', 120),
        'nationalite' => in_str($f['nationalite'] ?? '', 60),
        'cni' => in_str($f['cni'] ?? '', 40),
        'cni_delivrance' => in_date($f['cni_delivrance'] ?? ''),
        'cni_expiration' => in_date($f['cni_expiration'] ?? ''),
        'situation_matrimoniale' => in_str($f['situation_matrimoniale'] ?? '', 30),
        'nb_enfants' => max(0, (int)($f['nb_enfants'] ?? 0)),
        'adresse' => in_str($f['adresse'] ?? ''),
        'telephone' => in_str($f['telephone'] ?? '', 40),
        'telephone2' => in_str($f['telephone2'] ?? '', 40),
        'email' => in_str($f['email'] ?? '', 150),
        'urgence_nom' => in_str($f['urgence_nom'] ?? '', 150),
        'urgence_lien' => in_str($f['urgence_lien'] ?? '', 60),
        'urgence_tel' => in_str($f['urgence_tel'] ?? '', 40),
        'cnps' => in_str($f['cnps'] ?? '', 40),
        'diplome' => in_str($f['diplome'] ?? '', 150),
        'date_entree' => in_date($f['date_entree'] ?? ''),
        'date_confirmation' => in_date($f['date_confirmation'] ?? ''),
        'type_contrat' => in_array($f['type_contrat'] ?? '', ['CDI', 'CDD'], true) ? $f['type_contrat'] : null,
        'date_fin_contrat' => in_date($f['date_fin_contrat'] ?? ''),
        'ecole' => in_str($f['ecole'] ?? '', 150),
        'filiere' => in_str($f['filiere'] ?? '', 150),
        'encadreur' => in_str($f['encadreur'] ?? '', 150),
        'date_debut_stage' => in_date($f['date_debut_stage'] ?? ''),
        'date_fin_stage' => in_date($f['date_fin_stage'] ?? ''),
        'date_fin_essai' => in_date($f['date_fin_essai'] ?? ''),
        'essai_renouvele' => !empty($f['essai_renouvele']) ? 1 : 0,
        'zone_collecte' => in_str($f['zone_collecte'] ?? '', 150),
        'caution' => ($f['caution'] ?? '') === '' ? null : (float)str_replace([' ', ','], ['', '.'], $f['caution']),
        'objectif' => in_str($f['objectif'] ?? '', 150),
        'solde_conges_initial' => (float)str_replace(',', '.', $f['solde_conges_initial'] ?? 0),
    ];
    if (!$edit) {
        $d['statut_id'] = (int)($f['statut_id'] ?? 0);
        $d['agence_id'] = (int)($f['agence_id'] ?? 0);
        $d['poste_id'] = in_int($f['poste_id'] ?? '');
        $d['service_id'] = in_int($f['service_id'] ?? '');
        if (!isset($statutById[$d['statut_id']])) $errors[] = 'Choisissez le type de personnel (statut).';
        if (!val('SELECT id FROM agences WHERE id=?', [$d['agence_id']])) $errors[] = 'Choisissez l\'agence d\'affectation.';
    }
    if ($d['nom'] === '') $errors[] = 'Le nom est obligatoire.';
    if (!$d['date_entree']) $errors[] = 'La date d\'entrée est obligatoire.';
    if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Adresse e-mail invalide.';
    if ($d['cni'] && val('SELECT COUNT(*) FROM personnel WHERE cni=? AND deleted_at IS NULL AND id<>?', [$d['cni'], $id])) $errors[] = 'Ce numéro de CNI est déjà attribué à un autre agent.';
    $code = $statutById[$edit ? $p['statut_id'] : ($d['statut_id'] ?? 0)]['code'] ?? '';
    if (in_array($code, ['EMPLOYE', 'COLLECTEUR'], true) && !$d['date_confirmation']) $errors[] = 'Indiquez la date de confirmation (date de début en tant qu\'employé) : elle sert au calcul des congés.';
    if ($d['type_contrat'] === 'CDD' && !$d['date_fin_contrat']) $errors[] = 'Indiquez la date de fin du CDD.';

    // Photo
    $photo = null;
    if (!$errors && !empty($_FILES['photo']['name'])) {
        try { $photo = store_upload($_FILES['photo'], 'photos', EXT_IMAGE)['path']; }
        catch (Exception $ex) { $errors[] = 'Photo : ' . $ex->getMessage(); }
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            if ($photo) $d['photo'] = $photo;
            if ($edit) {
                $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($d)));
                q("UPDATE personnel SET $set, updated_at = NOW() WHERE id = ?", [...array_values($d), $id]);
                $pid = $id;
                log_action('PERSONNEL_MODIF', $p['matricule'] . ' ' . nom_complet($p));
            } else {
                $d['matricule'] = generate_matricule($d['agence_id'], $d['date_entree']);
                $d['created_by'] = current_user()['id'];
                if (in_array($code, ['STAGE_ACAD', 'STAGE_PRO'], true) && !$d['date_debut_stage']) $d['date_debut_stage'] = $d['date_entree'];
                $cols = implode(', ', array_keys($d));
                q("INSERT INTO personnel ($cols) VALUES (" . rtrim(str_repeat('?,', count($d)), ',') . ')', array_values($d));
                $pid = (int)$pdo->lastInsertId();
                q('INSERT INTO carriere (personnel_id, type_evenement, date_effet, nouveau_statut_id, nouveau_poste_id, nouvelle_agence_id, nouveau_service_id, observation, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
                    [$pid, 'ENTREE', $d['date_entree'], $d['statut_id'], $d['poste_id'], $d['agence_id'], $d['service_id'], 'Entrée dans l\'entreprise (' . $statutById[$d['statut_id']]['libelle'] . ')', current_user()['id']]);
                if ($d['date_confirmation'] && $d['date_confirmation'] !== $d['date_entree']) {
                    q('INSERT INTO carriere (personnel_id, type_evenement, date_effet, nouveau_statut_id, nouveau_poste_id, nouvelle_agence_id, observation, created_by) VALUES (?,?,?,?,?,?,?,?)',
                        [$pid, 'CONFIRMATION', $d['date_confirmation'], $d['statut_id'], $d['poste_id'], $d['agence_id'], 'Confirmation en tant qu\'employé(e)', current_user()['id']]);
                }
                log_action('PERSONNEL_CREATION', $d['matricule'] . ' ' . $d['nom'] . ' ' . $d['prenoms']);
            }
            // Checklist des pièces
            q('DELETE FROM personnel_checklist WHERE personnel_id = ?', [$pid]);
            $fourni = $f['check_fourni'] ?? [];
            foreach (($f['check_lib'] ?? []) as $i => $lib) {
                $lib = in_str($lib, 150);
                if ($lib) q('INSERT INTO personnel_checklist (personnel_id, libelle, fourni, updated_at) VALUES (?,?,?,NOW())', [$pid, $lib, isset($fourni[$i]) ? 1 : 0]);
            }
            $pdo->commit();
            unset($_SESSION['nb_alertes']);
            flash('success', $edit ? 'Fiche mise à jour.' : 'Agent enregistré avec le matricule <b>' . e($d['matricule']) . '</b>.');
            redirect('personnel_view.php?id=' . $pid);
        } catch (Throwable $ex) {
            $pdo->rollBack();
            $errors[] = 'Erreur lors de l\'enregistrement : ' . e($ex->getMessage());
        }
    }
    $p = array_merge($p ?? [], $d, $edit ? [] : ['statut_id' => $d['statut_id'] ?? null]);
}

$v = fn($k) => e($p[$k] ?? '');
$checklist = [];
if (is_post()) {
    foreach (($_POST['check_lib'] ?? []) as $i => $l) $checklist[] = ['libelle' => $l, 'fourni' => isset($_POST['check_fourni'][$i])];
} elseif ($edit) {
    $checklist = rows('SELECT libelle, fourni FROM personnel_checklist WHERE personnel_id=? ORDER BY id', [$id]);
}
$itemsParStatut = [];
foreach (rows('SELECT statut_id, libelle FROM checklist_items ORDER BY ordre') as $r) $itemsParStatut[$r['statut_id']][] = $r['libelle'];
if ($edit && !$checklist) $checklist = array_map(fn($l) => ['libelle' => $l, 'fourni' => 0], $itemsParStatut[$p['statut_id']] ?? []);

$agences = agences_list();
$dgIds = array_column(array_filter($agences, fn($a) => $a['is_dg']), 'id');
$postes = postes_list();

$pageTitle = $edit ? 'Modifier ' . nom_complet($p) : 'Nouveau personnel';
$active = $edit ? 'personnel' : 'personnel_new';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <h1><?= $edit ? 'Modifier la fiche' : 'Nouveau personnel' ?></h1>
  <a href="<?= $edit ? 'personnel_view.php?id=' . $id : 'personnel.php' ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Retour</a>
</div>
<?php foreach ($errors as $er): ?><div class="alert alert-danger py-2"><?= $er ?></div><?php endforeach; ?>

<form method="post" enctype="multipart/form-data" id="fPers">
<?= csrf_field() ?>
<!-- 1. Type de personnel -->
<div class="card mb-3"><div class="card-header"><i class="bi bi-person-badge me-1"></i>Type de personnel & affectation</div><div class="card-body">
  <?php if ($edit): ?>
    <div class="alert alert-light border small mb-3"><i class="bi bi-info-circle me-1"></i>Le <b>statut</b>, le <b>poste</b>, l'<b>agence</b> et le <b>service</b> se modifient par un <a href="personnel_view.php?id=<?= $id ?>#parcours">événement de carrière</a> (promotion, mutation, confirmation…) pour garder l'historique exact.</div>
    <div class="row g-3">
      <div class="col-md-3"><label class="form-label small">Statut</label><div><?= statut_badge($p['statut_code'], $p['statut']) ?></div></div>
      <div class="col-md-3"><label class="form-label small">Poste</label><div class="fw-semibold"><?= e($p['poste'] ?: '—') ?></div></div>
      <div class="col-md-3"><label class="form-label small">Agence</label><div class="fw-semibold"><?= e($p['agence']) ?></div></div>
      <div class="col-md-3"><label class="form-label small">Matricule</label><div><code><?= e($p['matricule']) ?></code></div></div>
    </div>
    <input type="hidden" id="statut_id" value="<?= (int)$p['statut_id'] ?>">
  <?php else: ?>
    <label class="form-label">Statut <span class="text-danger">*</span></label>
    <div class="d-flex flex-wrap gap-2 mb-3">
      <?php foreach ($statuts as $s): ?>
        <input type="radio" class="btn-check statut-radio" name="statut_id" id="st<?= $s['id'] ?>" value="<?= $s['id'] ?>" <?= ($p['statut_id'] ?? '') == $s['id'] ? 'checked' : '' ?> required>
        <label class="btn btn-outline-primary" for="st<?= $s['id'] ?>"><?= e($s['libelle']) ?></label>
      <?php endforeach; ?>
    </div>
    <div class="row g-3">
      <div class="col-md-4"><label class="form-label">Agence / Direction <span class="text-danger">*</span></label>
        <select name="agence_id" id="agence_id" class="form-select" required><option value="">— Choisir —</option>
          <?php foreach ($agences as $a): ?><option value="<?= $a['id'] ?>" <?= ($p['agence_id'] ?? '') == $a['id'] ? 'selected' : '' ?>><?= e($a['nom']) ?> (<?= e($a['ville']) ?>)</option><?php endforeach; ?></select></div>
      <div class="col-md-4" id="boxService"><label class="form-label">Service (Direction Générale)</label>
        <select name="service_id" class="form-select"><option value="">—</option>
          <?php foreach (services_list() as $s): ?><option value="<?= $s['id'] ?>" <?= ($p['service_id'] ?? '') == $s['id'] ? 'selected' : '' ?>><?= e($s['nom']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-4"><label class="form-label">Poste</label>
        <select name="poste_id" id="poste_id" class="form-select"><option value="">— Choisir —</option>
          <?php foreach (['DG' => 'Direction Générale', 'AGENCE' => 'Agences'] as $niv => $lab): ?><optgroup label="<?= $lab ?>">
            <?php foreach ($postes as $po) if ($po['niveau'] === $niv): ?><option value="<?= $po['id'] ?>" <?= ($p['poste_id'] ?? '') == $po['id'] ? 'selected' : '' ?>><?= e($po['libelle']) ?></option><?php endif; ?>
          </optgroup><?php endforeach; ?>
          <option value="__new" class="fw-bold text-primary">➕ Nouveau poste…</option>
        </select></div>
    </div>
  <?php endif; ?>
  <div class="row g-3 mt-1">
    <div class="col-md-3"><label class="form-label">Date d'entrée dans l'entreprise <span class="text-danger">*</span></label><input type="date" name="date_entree" class="form-control" value="<?= $v('date_entree') ?>" required></div>
    <div class="col-md-3 sec sec-EMPLOYE sec-COLLECTEUR"><label class="form-label">Date de confirmation (employé) <span class="text-danger">*</span></label><input type="date" name="date_confirmation" class="form-control" value="<?= $v('date_confirmation') ?>"><div class="form-text">Point de départ des congés.</div></div>
    <div class="col-md-3"><label class="form-label">N° CNPS</label><input name="cnps" class="form-control" value="<?= $v('cnps') ?>"></div>
    <div class="col-md-3"><label class="form-label">Diplôme le plus élevé</label><input name="diplome" class="form-control" value="<?= $v('diplome') ?>" list="dl-diplomes">
      <datalist id="dl-diplomes"><?php foreach (['CEP', 'BEPC', 'CAP', 'Probatoire', 'Baccalauréat', 'BTS', 'HND', 'DUT', 'Licence', 'Master', 'Ingénieur', 'Doctorat'] as $dpl): ?><option value="<?= $dpl ?>"><?php endforeach; ?></datalist></div>
  </div>
</div></div>

<!-- 2. Champs spécifiques -->
<div class="card mb-3 sec sec-STAGE_ACAD sec-STAGE_PRO"><div class="card-header"><i class="bi bi-mortarboard me-1"></i>Informations de stage</div><div class="card-body row g-3">
  <div class="col-md-4"><label class="form-label">École / Établissement</label><input name="ecole" class="form-control" value="<?= $v('ecole') ?>"></div>
  <div class="col-md-4"><label class="form-label">Filière</label><input name="filiere" class="form-control" value="<?= $v('filiere') ?>"></div>
  <div class="col-md-4"><label class="form-label">Encadreur</label><input name="encadreur" class="form-control" value="<?= $v('encadreur') ?>"></div>
  <div class="col-md-3"><label class="form-label">Début du stage</label><input type="date" name="date_debut_stage" class="form-control" value="<?= $v('date_debut_stage') ?>"></div>
  <div class="col-md-3"><label class="form-label">Fin du stage</label><input type="date" name="date_fin_stage" class="form-control" value="<?= $v('date_fin_stage') ?>"></div>
</div></div>
<div class="card mb-3 sec sec-ESSAI"><div class="card-header"><i class="bi bi-hourglass-split me-1"></i>Période d'essai</div><div class="card-body row g-3">
  <div class="col-md-3"><label class="form-label">Fin de la période d'essai</label><input type="date" name="date_fin_essai" class="form-control" value="<?= $v('date_fin_essai') ?>"></div>
  <div class="col-md-3 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" name="essai_renouvele" id="er" value="1" <?= !empty($p['essai_renouvele']) ? 'checked' : '' ?>><label class="form-check-label" for="er">Période renouvelée</label></div></div>
</div></div>
<div class="card mb-3 sec sec-EMPLOYE sec-COLLECTEUR"><div class="card-header"><i class="bi bi-file-earmark-text me-1"></i>Contrat</div><div class="card-body row g-3">
  <div class="col-md-3"><label class="form-label">Type de contrat</label><select name="type_contrat" id="type_contrat" class="form-select"><option value="">—</option><option <?= ($p['type_contrat'] ?? '') === 'CDI' ? 'selected' : '' ?>>CDI</option><option <?= ($p['type_contrat'] ?? '') === 'CDD' ? 'selected' : '' ?>>CDD</option></select></div>
  <div class="col-md-3" id="boxFinCdd"><label class="form-label">Fin du CDD</label><input type="date" name="date_fin_contrat" class="form-control" value="<?= $v('date_fin_contrat') ?>"></div>
  <div class="col-md-3"><label class="form-label">Ajustement solde congés <i class="bi bi-question-circle" data-bs-toggle="tooltip" title="Pour la reprise d'anciennes données : jours à ajouter (+) ou retirer (-) du solde calculé automatiquement."></i></label><input name="solde_conges_initial" class="form-control" value="<?= e($p['solde_conges_initial'] ?? '0') ?>"></div>
</div></div>
<div class="card mb-3 sec sec-COLLECTEUR"><div class="card-header"><i class="bi bi-wallet2 me-1"></i>Collecte</div><div class="card-body row g-3">
  <div class="col-md-4"><label class="form-label">Zone / secteur de collecte</label><input name="zone_collecte" class="form-control" value="<?= $v('zone_collecte') ?>"></div>
  <div class="col-md-4"><label class="form-label">Montant de la caution (FCFA)</label><input name="caution" class="form-control" value="<?= $v('caution') ?>"></div>
  <div class="col-md-4"><label class="form-label">Objectif</label><input name="objectif" class="form-control" value="<?= $v('objectif') ?>"></div>
</div></div>

<!-- 3. Identité -->
<div class="card mb-3"><div class="card-header"><i class="bi bi-person-vcard me-1"></i>Identité</div><div class="card-body">
  <div class="row g-3">
    <div class="col-md-2 text-center">
      <div id="photoPrev" class="mb-2"><?= $edit ? photo_html($p, 96) : '<span class="avatar" style="width:96px;height:96px;background:#cfd8dc;font-size:2rem"><i class="bi bi-person"></i></span>' ?></div>
      <label class="btn btn-sm btn-outline-secondary"><i class="bi bi-camera me-1"></i>Photo<input type="file" name="photo" accept="image/*" hidden onchange="prevPhoto(this)"></label>
    </div>
    <div class="col-md-10 row g-3">
      <div class="col-md-4"><label class="form-label">Nom <span class="text-danger">*</span></label><input name="nom" class="form-control text-uppercase" value="<?= $v('nom') ?>" required></div>
      <div class="col-md-5"><label class="form-label">Prénoms</label><input name="prenoms" class="form-control" value="<?= $v('prenoms') ?>"></div>
      <div class="col-md-3"><label class="form-label">Sexe <span class="text-danger">*</span></label><select name="sexe" class="form-select"><option value="M">Masculin</option><option value="F" <?= ($p['sexe'] ?? '') === 'F' ? 'selected' : '' ?>>Féminin</option></select></div>
      <div class="col-md-3"><label class="form-label">Date de naissance</label><input type="date" name="date_naissance" class="form-control" value="<?= $v('date_naissance') ?>"></div>
      <div class="col-md-3"><label class="form-label">Lieu de naissance</label><input name="lieu_naissance" class="form-control" value="<?= $v('lieu_naissance') ?>"></div>
      <div class="col-md-3"><label class="form-label">Nationalité</label><input name="nationalite" class="form-control" value="<?= $edit || is_post() ? $v('nationalite') : 'Camerounaise' ?>"></div>
      <div class="col-md-3"><label class="form-label">Situation matrimoniale</label><select name="situation_matrimoniale" class="form-select"><option value="">—</option>
        <?php foreach (['Célibataire', 'Marié(e)', 'Divorcé(e)', 'Veuf(ve)', 'Union libre'] as $sm): ?><option <?= ($p['situation_matrimoniale'] ?? '') === $sm ? 'selected' : '' ?>><?= $sm ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3"><label class="form-label">N° CNI</label><input name="cni" class="form-control" value="<?= $v('cni') ?>"></div>
      <div class="col-md-3"><label class="form-label">Délivrée le</label><input type="date" name="cni_delivrance" class="form-control" value="<?= $v('cni_delivrance') ?>"></div>
      <div class="col-md-3"><label class="form-label">Expire le</label><input type="date" name="cni_expiration" class="form-control" value="<?= $v('cni_expiration') ?>"></div>
      <div class="col-md-3"><label class="form-label">Nombre d'enfants</label><input type="number" min="0" name="nb_enfants" class="form-control" value="<?= e($p['nb_enfants'] ?? 0) ?>"></div>
    </div>
  </div>
</div></div>

<!-- 4. Contacts -->
<div class="card mb-3"><div class="card-header"><i class="bi bi-telephone me-1"></i>Contacts</div><div class="card-body row g-3">
  <div class="col-md-6"><label class="form-label">Adresse / Quartier</label><input name="adresse" class="form-control" value="<?= $v('adresse') ?>"></div>
  <div class="col-md-2"><label class="form-label">Téléphone</label><input name="telephone" class="form-control" value="<?= $v('telephone') ?>"></div>
  <div class="col-md-2"><label class="form-label">Téléphone 2</label><input name="telephone2" class="form-control" value="<?= $v('telephone2') ?>"></div>
  <div class="col-md-2"><label class="form-label">E-mail</label><input type="email" name="email" class="form-control" value="<?= $v('email') ?>"></div>
  <div class="col-12 small text-muted mt-3 mb-0 fw-semibold">Personne à contacter en cas d'urgence</div>
  <div class="col-md-5"><input name="urgence_nom" class="form-control" placeholder="Nom complet" value="<?= $v('urgence_nom') ?>"></div>
  <div class="col-md-3"><input name="urgence_lien" class="form-control" placeholder="Lien (conjoint, parent…)" value="<?= $v('urgence_lien') ?>"></div>
  <div class="col-md-4"><input name="urgence_tel" class="form-control" placeholder="Téléphone" value="<?= $v('urgence_tel') ?>"></div>
</div></div>

<!-- 5. Checklist -->
<div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-list-check me-1"></i>Pièces à fournir (checklist du dossier)</span>
  <span class="small text-muted">Cochez les pièces <b>fournies</b>. Les pièces non cochées seront signalées comme manquantes.</span></div>
  <div class="card-body">
    <div id="checklist" class="check-list row row-cols-md-2 g-0 gx-3"></div>
    <div class="input-group mt-2" style="max-width:480px"><input id="newItem" class="form-control" placeholder="Ajouter une pièce spécifique à cet agent…"><button type="button" class="btn btn-outline-secondary" onclick="addItem(document.getElementById('newItem').value,false);document.getElementById('newItem').value=''"><i class="bi bi-plus"></i></button></div>
    <div class="mt-2"><button type="button" class="btn btn-sm btn-link px-0" onclick="toutCocher(true)">Tout cocher</button> · <button type="button" class="btn btn-sm btn-link px-0" onclick="toutCocher(false)">Tout décocher</button></div>
  </div>
</div>

<div class="d-flex justify-content-end gap-2 mb-4">
  <a href="<?= $edit ? 'personnel_view.php?id=' . $id : 'personnel.php' ?>" class="btn btn-light">Annuler</a>
  <button class="btn btn-brand btn-lg"><i class="bi bi-check2-circle me-1"></i><?= $edit ? 'Enregistrer les modifications' : 'Confirmer l\'enregistrement' ?></button>
</div>
</form>

<!-- Modal nouveau poste -->
<div class="modal fade" id="mPoste" tabindex="-1"><div class="modal-dialog"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Nouveau poste</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div id="mpErr" class="alert alert-danger py-2 d-none"></div>
    <div class="mb-2"><label class="form-label">Intitulé du poste *</label><input id="mpLib" class="form-control"></div>
    <div class="mb-2"><label class="form-label">Niveau</label><select id="mpNiv" class="form-select"><option value="AGENCE">Agence</option><option value="DG">Direction Générale</option></select></div>
    <div class="mb-2"><label class="form-label">Service (si DG)</label><select id="mpSvc" class="form-select"><option value="">—</option><?php foreach (services_list() as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['nom']) ?></option><?php endforeach; ?></select></div>
    <div class="mb-2"><label class="form-label">Supérieur hiérarchique</label><select id="mpSup" class="form-select"><option value="">— Aucun (sommet) —</option><?php foreach ($postes as $po): ?><option value="<?= $po['id'] ?>"><?= e($po['libelle']) ?></option><?php endforeach; ?></select></div>
    <div class="form-text">Vous pourrez ajouter la fiche de poste depuis le menu « Postes & fiches de poste ».</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button><button type="button" class="btn btn-brand" onclick="creerPoste()">Créer et attribuer</button></div>
</div></div></div>

<?php
$jsData = json_encode(['codes' => array_column($statuts, 'code', 'id'), 'items' => $itemsParStatut, 'checklist' => $checklist, 'dg' => array_map('intval', $dgIds), 'csrf' => csrf_token(), 'edit' => $edit]);
$extraJs = <<<JS
<script>
const D = $jsData;
let prevPoste = '';
function curStatut(){ const r=document.querySelector('.statut-radio:checked'); return r ? r.value : (document.getElementById('statut_id')||{}).value; }
function majSections(){
  const code = D.codes[curStatut()] || '';
  document.querySelectorAll('.sec').forEach(el => el.style.display = el.classList.contains('sec-'+code) ? '' : 'none');
  const tc=document.getElementById('type_contrat'); document.getElementById('boxFinCdd').style.display = tc.value==='CDD' ? '' : 'none';
  const ag=document.getElementById('agence_id'); if(ag){ document.getElementById('boxService').style.display = D.dg.includes(parseInt(ag.value)) ? '' : 'none'; }
}
function addItem(lib, checked){
  lib=(lib||'').trim(); if(!lib) return;
  const box=document.getElementById('checklist'); const i=box.children.length;
  const div=document.createElement('div'); div.className='col';
  div.innerHTML='<div class="form-check"><input class="form-check-input" type="checkbox" name="check_fourni['+i+']" id="ck'+i+'" '+(checked?'checked':'')+'><input type="hidden" name="check_lib['+i+']"><label class="form-check-label" for="ck'+i+'"></label><button type="button" class="btn btn-sm btn-link text-danger float-end p-0" title="Retirer" onclick="this.closest(\'.col\').remove()"><i class="bi bi-x"></i></button></div>';
  div.querySelector('input[type=hidden]').value=lib; div.querySelector('label').textContent=lib;
  box.appendChild(div);
}
function chargerChecklist(fromStatut){
  document.getElementById('checklist').innerHTML='';
  if(!fromStatut && D.checklist.length){ D.checklist.forEach(c=>addItem(c.libelle, c.fourni==1||c.fourni===true)); return; }
  (D.items[curStatut()]||[]).forEach(l=>addItem(l,false));
}
function toutCocher(v){ document.querySelectorAll('#checklist input[type=checkbox]').forEach(c=>c.checked=v); }
function prevPhoto(inp){ if(inp.files[0]){ const u=URL.createObjectURL(inp.files[0]); document.getElementById('photoPrev').innerHTML='<img src="'+u+'" class="rounded-circle object-fit-cover" width="96" height="96">'; } }
document.querySelectorAll('.statut-radio').forEach(r=>r.addEventListener('change',()=>{majSections();chargerChecklist(true);}));
document.getElementById('type_contrat').addEventListener('change',majSections);
const ag=document.getElementById('agence_id'); if(ag) ag.addEventListener('change',majSections);
const ps=document.getElementById('poste_id');
if(ps){ ps.addEventListener('focus',()=>prevPoste=ps.value); ps.addEventListener('change',()=>{ if(ps.value==='__new'){ ps.value=prevPoste; new bootstrap.Modal('#mPoste').show(); setTimeout(()=>document.getElementById('mpLib').focus(),300);} else prevPoste=ps.value; }); }
function creerPoste(){
  const fd=new FormData(); fd.append('csrf',D.csrf); fd.append('libelle',document.getElementById('mpLib').value);
  fd.append('niveau',document.getElementById('mpNiv').value); fd.append('service_id',document.getElementById('mpSvc').value); fd.append('superieur_id',document.getElementById('mpSup').value);
  fetch('postes.php?action=ajax_create',{method:'POST',body:fd}).then(r=>r.json()).then(j=>{
    if(!j.ok){ const e=document.getElementById('mpErr'); e.textContent=j.message; e.classList.remove('d-none'); return; }
    const opt=new Option(j.libelle,j.id,true,true); const grp=ps.querySelector('optgroup[label="'+(j.niveau==='DG'?'Direction Générale':'Agences')+'"]'); (grp||ps).appendChild(opt);
    ps.value=j.id; prevPoste=j.id; bootstrap.Modal.getInstance('#mPoste').hide(); document.getElementById('mpLib').value='';
  }).catch(()=>alert('Erreur réseau lors de la création du poste.'));
}
majSections(); chargerChecklist(false);
</script>
JS;
require __DIR__ . '/includes/footer.php';
