<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$p = personnel_get($id);
if (!$p) { flash('danger', 'Agent introuvable.'); redirect('personnel.php'); }

$ds = dossier_stats($id);
$checklist = rows('SELECT * FROM personnel_checklist WHERE personnel_id=? ORDER BY id', [$id]);
$docs = rows('SELECT d.*, u.nom AS auteur FROM documents d LEFT JOIN users u ON u.id=d.uploaded_by WHERE d.personnel_id=? AND d.deleted_at IS NULL ORDER BY d.created_at DESC', [$id]);
$docsByCat = [];
foreach ($docs as $d) $docsByCat[$d['categorie']][] = $d;

$events = rows('SELECT c.*, s1.libelle anc_statut, s2.libelle nouv_statut, p1.libelle anc_poste, p2.libelle nouv_poste, a1.nom anc_agence, a2.nom nouv_agence, v1.nom anc_service, v2.nom nouv_service, u.nom auteur
    FROM carriere c LEFT JOIN statuts s1 ON s1.id=c.ancien_statut_id LEFT JOIN statuts s2 ON s2.id=c.nouveau_statut_id
    LEFT JOIN postes p1 ON p1.id=c.ancien_poste_id LEFT JOIN postes p2 ON p2.id=c.nouveau_poste_id
    LEFT JOIN agences a1 ON a1.id=c.ancienne_agence_id LEFT JOIN agences a2 ON a2.id=c.nouvelle_agence_id
    LEFT JOIN services v1 ON v1.id=c.ancien_service_id LEFT JOIN services v2 ON v2.id=c.nouveau_service_id
    LEFT JOIN users u ON u.id=c.created_by WHERE c.personnel_id=? ORDER BY c.date_effet, c.id', [$id]);
// Date de prise du poste actuel = dernier événement ayant fixé le poste
$depuisPoste = $p['date_entree'];
$prevPoste = null;
foreach ($events as $ev) {
    if ($ev['nouveau_poste_id'] && $ev['nouveau_poste_id'] != $prevPoste) {
        if ($ev['nouveau_poste_id'] == $p['poste_id']) $depuisPoste = $ev['date_effet'];
        $prevPoste = $ev['nouveau_poste_id'];
    }
}

$ci = conges_info($p);
$conges = rows('SELECT c.*, t.libelle type, t.deductible, i.nom int_nom, i.prenoms int_prenoms FROM conges c JOIN types_conges t ON t.id=c.type_conge_id LEFT JOIN personnel i ON i.id=c.interimaire_id WHERE c.personnel_id=? ORDER BY c.date_debut DESC', [$id]);
$perms = rows('SELECT pe.*, m.libelle motif FROM permissions pe LEFT JOIN motifs_permission m ON m.id=pe.motif_id WHERE pe.personnel_id=? ORDER BY pe.date_depart DESC', [$id]);
$permUsed = permissions_utilisees($id, (int)date('Y'));
$plafond = permission_plafond_heures();
$lettres = rows('SELECT l.*, u.nom auteur FROM lettres l LEFT JOIN users u ON u.id=l.created_by WHERE l.personnel_id=? AND l.deleted_at IS NULL ORDER BY l.created_at DESC', [$id]);
$modeles = rows('SELECT * FROM lettre_modeles WHERE actif=1 ORDER BY titre');
$depart = row('SELECT d.*, u.nom auteur FROM departs d LEFT JOIN users u ON u.id=d.created_by WHERE d.personnel_id=?', [$id]);
$depChecklist = $depart ? rows('SELECT * FROM depart_checklist WHERE depart_id=? ORDER BY id', [$depart['id']]) : [];
$dr = date_retraite($p);
$tev = types_evenements();
$cats = categories_documents();

$pageTitle = nom_complet($p);
$active = 'personnel';
require __DIR__ . '/includes/header.php';
?>
<div class="profile-head mb-3 d-flex flex-wrap gap-3 align-items-center">
  <?= photo_html($p, 88) ?>
  <div class="flex-grow-1">
    <h2 class="h4 mb-1 fw-bold"><?= e(nom_complet($p)) ?> <?php if (!$p['actif']): ?><span class="badge text-bg-dark fs-6">Sorti le <?= fdate($p['date_sortie']) ?></span><?php endif; ?></h2>
    <div class="meta"><span><i class="bi bi-hash"></i> <?= e($p['matricule']) ?></span><span><i class="bi bi-person-badge"></i> <?= e($p['statut']) ?></span><span><i class="bi bi-briefcase"></i> <?= e($p['poste'] ?: 'Poste non défini') ?></span><span><i class="bi bi-building"></i> <?= e($p['agence']) ?><?= $p['service'] ? ' · ' . e($p['service']) : '' ?></span><span><i class="bi bi-geo-alt"></i> <?= e($p['ville']) ?> (<?= e($p['region']) ?>)</span></div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if (can_write()): ?><a href="personnel_form.php?id=<?= $id ?>" class="btn btn-light"><i class="bi bi-pencil me-1"></i>Modifier</a><?php endif; ?>
    <div class="dropdown"><button class="btn btn-light dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-printer me-1"></i>Imprimer</button>
      <ul class="dropdown-menu dropdown-menu-end">
        <li><a class="dropdown-item" target="_blank" href="print.php?type=fiche&id=<?= $id ?>">Fiche individuelle</a></li>
        <li><a class="dropdown-item" target="_blank" href="print.php?type=parcours&id=<?= $id ?>">Parcours / carrière</a></li>
        <li><a class="dropdown-item" target="_blank" href="print.php?type=checklist&id=<?= $id ?>">Checklist du dossier</a></li>
      </ul></div>
  </div>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3"><div class="card p-3 h-100"><div class="small-muted">En service depuis</div><div class="fw-bold"><?= fdate($p['date_entree']) ?></div><div class="small"><?= anciennete($p['date_entree'], $p['date_sortie']) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card p-3 h-100"><div class="small-muted">Confirmé(e) employé(e) le</div><div class="fw-bold"><?= fdate($p['date_confirmation']) ?: '—' ?></div><div class="small"><?= $p['date_confirmation'] ? 'Ancienneté : ' . anciennete($p['date_confirmation'], $p['date_sortie']) : 'Non confirmé(e)' ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card p-3 h-100"><div class="small-muted">Poste actuel depuis</div><div class="fw-bold"><?= fdate($depuisPoste) ?></div><div class="small"><?= anciennete($depuisPoste, $p['date_sortie']) ?></div></div></div>
  <div class="col-6 col-lg-3"><div class="card p-3 h-100"><div class="small-muted">Dossier</div><div class="fw-bold <?= $ds['complet'] ? 'text-success' : 'text-danger' ?>"><?= $ds['total'] ? ($ds['complet'] ? 'Complet' : 'Incomplet') : '—' ?></div><div class="small"><?= $ds['fournis'] ?>/<?= $ds['total'] ?> pièces fournies</div></div></div>
</div>

<ul class="nav nav-tabs" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#infos"><i class="bi bi-person me-1"></i>Informations</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#documents"><i class="bi bi-folder2-open me-1"></i>Documents <span class="badge text-bg-light"><?= count($docs) ?></span></button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#parcours"><i class="bi bi-signpost-split me-1"></i>Parcours</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#absences"><i class="bi bi-calendar2-week me-1"></i>Permissions & Congés</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#lettres"><i class="bi bi-envelope-paper me-1"></i>Lettres <span class="badge text-bg-light"><?= count($lettres) ?></span></button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#depart"><i class="bi bi-box-arrow-right me-1"></i>Départ</button></li>
</ul>
<div class="tab-content bg-white p-3 rounded-bottom shadow-sm mb-4">

<!-- ================= INFORMATIONS ================= -->
<div class="tab-pane fade show active" id="infos">
  <div class="row g-4">
    <div class="col-lg-8">
      <h6 class="text-uppercase small text-muted">Identité</h6>
      <dl class="row info-grid">
        <dt class="col-sm-3">Sexe</dt><dd class="col-sm-3"><?= $p['sexe'] === 'F' ? 'Féminin' : 'Masculin' ?></dd>
        <dt class="col-sm-3">Né(e) le</dt><dd class="col-sm-3"><?= fdate($p['date_naissance']) ?: '—' ?> <?= $p['date_naissance'] ? '(' . age($p['date_naissance']) . ' ans)' : '' ?></dd>
        <dt class="col-sm-3">Lieu de naissance</dt><dd class="col-sm-3"><?= e($p['lieu_naissance']) ?: '—' ?></dd>
        <dt class="col-sm-3">Nationalité</dt><dd class="col-sm-3"><?= e($p['nationalite']) ?: '—' ?></dd>
        <dt class="col-sm-3">N° CNI</dt><dd class="col-sm-3"><?= e($p['cni']) ?: '—' ?></dd>
        <dt class="col-sm-3">Validité CNI</dt><dd class="col-sm-3"><?= fdate($p['cni_delivrance']) ?: '—' ?> → <span class="<?= $p['cni_expiration'] && $p['cni_expiration'] < date('Y-m-d') ? 'text-danger fw-bold' : '' ?>"><?= fdate($p['cni_expiration']) ?: '—' ?></span></dd>
        <dt class="col-sm-3">Situation matrimoniale</dt><dd class="col-sm-3"><?= e($p['situation_matrimoniale']) ?: '—' ?></dd>
        <dt class="col-sm-3">Enfants</dt><dd class="col-sm-3"><?= (int)$p['nb_enfants'] ?></dd>
      </dl>
      <h6 class="text-uppercase small text-muted">Contacts</h6>
      <dl class="row info-grid">
        <dt class="col-sm-3">Adresse</dt><dd class="col-sm-9"><?= e($p['adresse']) ?: '—' ?></dd>
        <dt class="col-sm-3">Téléphones</dt><dd class="col-sm-9"><?= e($p['telephone']) ?: '—' ?><?= $p['telephone2'] ? ' / ' . e($p['telephone2']) : '' ?></dd>
        <dt class="col-sm-3">E-mail</dt><dd class="col-sm-9"><?php if ($p['email']): ?><a href="mailto:<?= e($p['email']) ?>"><?= e($p['email']) ?></a><?php else: ?>—<?php endif; ?></dd>
        <dt class="col-sm-3">Urgence</dt><dd class="col-sm-9"><?= e($p['urgence_nom']) ?: '—' ?> <?= $p['urgence_lien'] ? '(' . e($p['urgence_lien']) . ')' : '' ?> <?= e($p['urgence_tel']) ?></dd>
      </dl>
      <h6 class="text-uppercase small text-muted">Emploi</h6>
      <dl class="row info-grid">
        <dt class="col-sm-3">Statut</dt><dd class="col-sm-3"><?= statut_badge($p['statut_code'], $p['statut']) ?></dd>
        <dt class="col-sm-3">N° CNPS</dt><dd class="col-sm-3"><?= e($p['cnps']) ?: '—' ?></dd>
        <dt class="col-sm-3">Diplôme</dt><dd class="col-sm-3"><?= e($p['diplome']) ?: '—' ?></dd>
        <dt class="col-sm-3">Retraite prévue</dt><dd class="col-sm-3"><?= $dr ? fdate($dr) : '—' ?></dd>
        <?php if (in_array($p['statut_code'], ['EMPLOYE', 'COLLECTEUR'])): ?>
          <dt class="col-sm-3">Contrat</dt><dd class="col-sm-3"><?= e($p['type_contrat']) ?: '—' ?><?= $p['type_contrat'] === 'CDD' ? ' jusqu\'au ' . fdate($p['date_fin_contrat']) : '' ?></dd>
        <?php endif; ?>
        <?php if ($p['statut_code'] === 'COLLECTEUR'): ?>
          <dt class="col-sm-3">Zone de collecte</dt><dd class="col-sm-3"><?= e($p['zone_collecte']) ?: '—' ?></dd>
          <dt class="col-sm-3">Caution</dt><dd class="col-sm-3"><?= money($p['caution']) ?: '—' ?></dd>
          <dt class="col-sm-3">Objectif</dt><dd class="col-sm-3"><?= e($p['objectif']) ?: '—' ?></dd>
        <?php endif; ?>
        <?php if (in_array($p['statut_code'], ['STAGE_ACAD', 'STAGE_PRO'])): ?>
          <dt class="col-sm-3">École / filière</dt><dd class="col-sm-3"><?= e($p['ecole']) ?: '—' ?> <?= $p['filiere'] ? '/ ' . e($p['filiere']) : '' ?></dd>
          <dt class="col-sm-3">Période de stage</dt><dd class="col-sm-3"><?= fdate($p['date_debut_stage']) ?> → <?= fdate($p['date_fin_stage']) ?></dd>
          <dt class="col-sm-3">Encadreur</dt><dd class="col-sm-3"><?= e($p['encadreur']) ?: '—' ?></dd>
        <?php endif; ?>
        <?php if ($p['statut_code'] === 'ESSAI'): ?>
          <dt class="col-sm-3">Fin d'essai</dt><dd class="col-sm-3"><?= fdate($p['date_fin_essai']) ?: '—' ?> <?= $p['essai_renouvele'] ? '<span class="badge text-bg-warning">renouvelée</span>' : '' ?></dd>
        <?php endif; ?>
      </dl>
    </div>
    <div class="col-lg-4">
      <div class="border rounded-3 p-3">
        <h6 class="d-flex justify-content-between">Checklist du dossier <span class="badge text-bg-<?= $ds['complet'] ? 'success' : 'danger' ?>"><?= $ds['fournis'] ?>/<?= $ds['total'] ?></span></h6>
        <form method="post" action="personnel_actions.php?action=checklist&id=<?= $id ?>"><?= csrf_field() ?>
          <?php foreach ($checklist as $c): ?>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="fourni[]" value="<?= $c['id'] ?>" id="c<?= $c['id'] ?>" <?= $c['fourni'] ? 'checked' : '' ?> <?= can_write() ? '' : 'disabled' ?>>
              <label class="form-check-label <?= $c['fourni'] ? '' : 'text-danger' ?>" for="c<?= $c['id'] ?>"><?= e($c['libelle']) ?></label></div>
          <?php endforeach; ?>
          <?php if (!$checklist): ?><p class="small text-muted">Aucune pièce définie.</p><?php endif; ?>
          <?php if (can_write() && $checklist): ?><button class="btn btn-sm btn-brand mt-2">Mettre à jour</button><?php endif; ?>
        </form>
      </div>
      <?php if (can_write()): ?>
      <form method="post" action="personnel_actions.php?action=delete&id=<?= $id ?>" class="mt-3" data-confirm="Envoyer cette fiche à la corbeille ? Seul le Super admin pourra la restaurer."><?= csrf_field() ?>
        <button class="btn btn-sm btn-outline-danger w-100"><i class="bi bi-trash me-1"></i>Supprimer la fiche (corbeille)</button></form>
      <?php endif; ?>
      <div class="small-muted mt-3">Créée le <?= fdate($p['created_at'], true) ?><?= $p['updated_at'] ? ' · modifiée le ' . fdate($p['updated_at'], true) : '' ?></div>
    </div>
  </div>
</div>

<!-- ================= DOCUMENTS ================= -->
<div class="tab-pane fade" id="documents">
  <div class="row g-3">
  <?php foreach ($cats as $code => [$lib, $icon, $desc, $exts]): ?>
    <div class="col-lg-6"><div class="doc-cat">
      <h6 class="mb-1"><i class="bi <?= $icon ?> me-1 text-primary"></i><?= $lib ?> <span class="badge text-bg-light"><?= count($docsByCat[$code] ?? []) ?></span></h6>
      <div class="small-muted mb-2"><?= e($desc) ?></div>
      <?php foreach ($docsByCat[$code] ?? [] as $d): ?>
        <div class="d-flex align-items-center gap-2 border rounded p-2 mb-2 bg-white">
          <i class="bi <?= str_ends_with(strtolower($d['nom_original']), '.pdf') ? 'bi-file-earmark-pdf text-danger' : 'bi-file-earmark' ?> fs-4"></i>
          <div class="flex-grow-1 small"><div class="fw-semibold"><?= e($d['libelle']) ?></div><span class="text-muted"><?= e($d['nom_original']) ?> · <?= human_size((int)$d['taille']) ?> · <?= fdate($d['created_at'], true) ?> · <?= e($d['auteur']) ?></span></div>
          <a href="documents.php?action=view&id=<?= $d['id'] ?>" target="_blank" class="btn btn-sm btn-light" title="Voir"><i class="bi bi-eye"></i></a>
          <a href="documents.php?action=download&id=<?= $d['id'] ?>" class="btn btn-sm btn-light" title="Télécharger"><i class="bi bi-download"></i></a>
          <?php if (can_write()): ?><form method="post" action="documents.php?action=delete&id=<?= $d['id'] ?>" data-confirm="Envoyer ce document à la corbeille ?"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger" title="Supprimer"><i class="bi bi-trash"></i></button></form><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if (can_write()): ?>
      <form method="post" enctype="multipart/form-data" action="documents.php?action=upload&pid=<?= $id ?>" class="mt-2"><?= csrf_field() ?>
        <input type="hidden" name="categorie" value="<?= $code ?>">
        <div class="input-group input-group-sm">
          <input name="libelle" class="form-control" placeholder="Libellé (ex. <?= $code === 'CREDIT' ? 'Prêt scolaire 2026' : ($code === 'AUTRE' ? 'Avertissement du 12/03' : 'Dossier complet') ?>)">
          <input type="file" name="fichier" class="form-control" required accept="<?= '.' . implode(',.', $exts) ?>">
          <button class="btn btn-brand"><i class="bi bi-upload"></i></button>
        </div>
        <div class="form-text"><?= strtoupper(implode(', ', $exts)) ?> · max <?= e(param('upload_max_mo', 20)) ?> Mo</div>
      </form>
      <?php endif; ?>
    </div></div>
  <?php endforeach; ?>
  </div>
</div>

<!-- ================= PARCOURS ================= -->
<div class="tab-pane fade" id="parcours">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <div><b>Parcours dans l'entreprise</b><div class="small-muted">Les événements mettent automatiquement à jour le statut, le poste, l'agence et le service.</div></div>
    <div class="d-flex gap-2"><a target="_blank" href="print.php?type=parcours&id=<?= $id ?>" class="btn btn-light btn-sm"><i class="bi bi-printer me-1"></i>Imprimer</a>
    <?php if (can_write() && $p['actif']): ?><button class="btn btn-brand btn-sm" data-bs-toggle="modal" data-bs-target="#mEvent"><i class="bi bi-plus-lg me-1"></i>Nouvel événement</button><?php endif; ?></div>
  </div>
  <div class="timeline">
  <?php foreach ($events as $ev): [$el, $eic, $ecol] = $tev[$ev['type_evenement']] ?? [$ev['type_evenement'], 'bi-dot', 'secondary']; ?>
    <div class="tl-item"><span class="dot bg-<?= $ecol ?>"><i class="bi <?= $eic ?>"></i></span>
      <div class="box">
        <div class="d-flex justify-content-between flex-wrap"><b><?= fdate($ev['date_effet']) ?> — <?= e($el) ?></b><span class="small-muted"><?= $ev['reference'] ? 'Réf. ' . e($ev['reference']) . ' · ' : '' ?>saisi par <?= e($ev['auteur'] ?: '—') ?></span></div>
        <div class="small mt-1">
          <?php if ($ev['type_evenement'] === 'ENTREE'): ?>
            <?= e($ev['nouv_statut']) ?> · <?= e($ev['nouv_poste'] ?: 'poste non défini') ?> · <?= e($ev['nouv_agence']) ?><?= $ev['nouv_service'] ? ' · ' . e($ev['nouv_service']) : '' ?>
          <?php else: ?>
            <?php if ($ev['ancien_statut_id'] != $ev['nouveau_statut_id'] && $ev['nouveau_statut_id']): ?><div>Statut : <?= e($ev['anc_statut'] ?: '—') ?> <i class="bi bi-arrow-right"></i> <b><?= e($ev['nouv_statut']) ?></b></div><?php endif; ?>
            <?php if ($ev['ancien_poste_id'] != $ev['nouveau_poste_id'] && $ev['nouveau_poste_id']): ?><div>Poste : <?= e($ev['anc_poste'] ?: '—') ?> <i class="bi bi-arrow-right"></i> <b><?= e($ev['nouv_poste']) ?></b></div><?php endif; ?>
            <?php if ($ev['ancienne_agence_id'] != $ev['nouvelle_agence_id'] && $ev['nouvelle_agence_id']): ?><div>Agence : <?= e($ev['anc_agence'] ?: '—') ?> <i class="bi bi-arrow-right"></i> <b><?= e($ev['nouv_agence']) ?></b></div><?php endif; ?>
            <?php if ($ev['ancien_service_id'] != $ev['nouveau_service_id'] && $ev['nouveau_service_id']): ?><div>Service : <?= e($ev['anc_service'] ?: '—') ?> <i class="bi bi-arrow-right"></i> <b><?= e($ev['nouv_service']) ?></b></div><?php endif; ?>
          <?php endif; ?>
          <?php if ($ev['observation']): ?><div class="text-muted fst-italic"><?= nl2br(e($ev['observation'])) ?></div><?php endif; ?>
          <?php if ($ev['fichier']): ?><a href="documents.php?action=carriere&id=<?= $ev['id'] ?>" target="_blank"><i class="bi bi-paperclip"></i> <?= e($ev['nom_fichier']) ?></a><?php endif; ?>
          <?php if (is_superadmin() && !in_array($ev['type_evenement'], ['ENTREE', 'DEPART'])): ?>
            <form method="post" action="carriere.php?action=delete&id=<?= $ev['id'] ?>" class="d-inline" data-confirm="Supprimer cet événement de l'historique ? (La fiche actuelle ne sera pas modifiée.)"><?= csrf_field() ?><button class="btn btn-link btn-sm text-danger p-0 ms-2">supprimer</button></form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</div>

<!-- ================= PERMISSIONS & CONGÉS ================= -->
<div class="tab-pane fade" id="absences">
  <div class="row g-3 mb-3">
    <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
      <h6><i class="bi bi-calendar-heart me-1"></i>Congés annuels</h6>
      <?php if (!$ci['droit'] || !$p['date_confirmation']): ?>
        <div class="alert alert-light border small mb-0"><?= e($ci['raison']) ?> Seuls les permissions et les congés spéciaux sont possibles.</div>
      <?php else: ?>
        <div class="row text-center g-2 mb-2">
          <div class="col"><div class="fs-5 fw-bold"><?= $ci['acquis'] + (float)$p['solde_conges_initial'] ?></div><div class="small-muted">jours acquis</div></div>
          <div class="col"><div class="fs-5 fw-bold"><?= $ci['pris'] ?></div><div class="small-muted">jours pris</div></div>
          <div class="col"><div class="fs-5 fw-bold text-<?= $ci['solde'] > 0 ? 'success' : 'danger' ?>"><?= $ci['solde'] ?></div><div class="small-muted">solde</div></div>
        </div>
        <?php if ($ci['eligible']): ?><div class="small text-success"><i class="bi bi-check-circle me-1"></i>Éligible depuis le <?= fdate($ci['date_eligibilite']) ?></div>
        <?php else: ?><div class="small text-warning"><i class="bi bi-hourglass me-1"></i><?= e($ci['raison']) ?></div><?php endif; ?>
      <?php endif; ?>
    </div></div>
    <div class="col-md-6"><div class="border rounded-3 p-3 h-100">
      <h6><i class="bi bi-door-open me-1"></i>Permissions <?= date('Y') ?></h6>
      <div class="d-flex justify-content-between small mb-1"><span>Utilisé : <b><?= fmt_heures($permUsed) ?></b></span><span>Plafond annuel : <b><?= fmt_heures($plafond) ?></b></span></div>
      <div class="progress" style="height:10px"><div class="progress-bar bg-<?= $permUsed > $plafond ? 'danger' : 'warning' ?>" style="width:<?= $plafond > 0 ? min(100, round($permUsed / $plafond * 100)) : 0 ?>%"></div></div>
      <div class="small-muted mt-1">Reste : <?= fmt_heures(max(0, $plafond - $permUsed)) ?></div>
    </div></div>
  </div>
  <?php if (can_write() && $p['actif']): ?>
  <div class="d-flex gap-2 mb-3">
    <a href="permission_form.php?pid=<?= $id ?>" class="btn btn-warning"><i class="bi bi-door-open me-1"></i>Nouvelle permission</a>
    <a href="conge_form.php?pid=<?= $id ?>" class="btn btn-brand"><i class="bi bi-calendar-plus me-1"></i>Nouveau congé</a>
  </div>
  <?php endif; ?>
  <h6 class="mt-2">Historique des permissions</h6>
  <div class="table-responsive"><table class="table table-sm table-hover">
    <thead><tr><th>Réf.</th><th>Motif</th><th>Départ</th><th>Retour prévu</th><th>Retour effectif</th><th>Durée</th><th></th></tr></thead><tbody>
    <?php if (!$perms): ?><tr><td colspan="7" class="text-muted text-center">Aucune permission.</td></tr><?php endif; ?>
    <?php foreach ($perms as $pe): ?>
      <tr class="<?= $pe['statut'] === 'ANNULE' ? 'text-decoration-line-through text-muted' : '' ?>"><td><code><?= e($pe['reference']) ?></code></td><td><?= e($pe['motif']) ?><div class="small-muted"><?= e(mb_strimwidth((string)$pe['motif_detail'], 0, 60, '…')) ?></div></td>
        <td><?= fdate($pe['date_depart'], true) ?></td><td><?= fdate($pe['date_retour_prevue'], true) ?></td><td><?= fdate($pe['date_retour_effectif'], true) ?: '—' ?></td><td><?= fmt_heures((float)$pe['duree_heures']) ?></td>
        <td class="text-end text-nowrap"><a target="_blank" href="print.php?type=permission&id=<?= $pe['id'] ?>" class="btn btn-sm btn-light" title="Imprimer le billet"><i class="bi bi-printer"></i></a>
          <?php if (can_write() && $pe['statut'] === 'VALIDE'): ?><a href="permission_form.php?id=<?= $pe['id'] ?>" class="btn btn-sm btn-light" title="Modifier / retour"><i class="bi bi-pencil"></i></a><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <h6 class="mt-3">Historique des congés</h6>
  <div class="table-responsive"><table class="table table-sm table-hover">
    <thead><tr><th>Réf.</th><th>Type</th><th>Du</th><th>Au</th><th>Reprise</th><th>Jours</th><th>Intérimaire</th><th></th></tr></thead><tbody>
    <?php if (!$conges): ?><tr><td colspan="8" class="text-muted text-center">Aucun congé.</td></tr><?php endif; ?>
    <?php foreach ($conges as $c): ?>
      <tr class="<?= $c['statut'] === 'ANNULE' ? 'text-decoration-line-through text-muted' : '' ?>"><td><code><?= e($c['reference']) ?></code></td><td><?= e($c['type']) ?></td><td><?= fdate($c['date_debut']) ?></td><td><?= fdate($c['date_fin']) ?></td><td><?= fdate($c['date_reprise']) ?></td><td><?= $c['nb_jours'] ?></td>
        <td><?= $c['int_nom'] ? e($c['int_nom'] . ' ' . $c['int_prenoms']) : '—' ?></td>
        <td class="text-end text-nowrap"><a target="_blank" href="print.php?type=conge&id=<?= $c['id'] ?>" class="btn btn-sm btn-light" title="Imprimer"><i class="bi bi-printer"></i></a>
          <?php if (can_write() && $c['statut'] === 'VALIDE'): ?><a href="conge_form.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-light" title="Modifier / retour"><i class="bi bi-pencil"></i></a><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div>

<!-- ================= LETTRES ================= -->
<div class="tab-pane fade" id="lettres">
  <?php if (can_write()): ?>
  <form class="row g-2 align-items-end mb-3" method="get" action="lettre_form.php">
    <input type="hidden" name="pid" value="<?= $id ?>">
    <div class="col-md-6"><label class="form-label small">Générer un document à partir d'un modèle</label><select name="modele" class="form-select" required><option value="">— Choisir —</option>
      <?php foreach ($modeles as $m): ?><option value="<?= $m['id'] ?>"><?= e($m['titre']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><button class="btn btn-brand w-100"><i class="bi bi-magic me-1"></i>Générer</button></div>
    <div class="col-md-3"><a href="lettre_form.php?pid=<?= $id ?>&modele=0" class="btn btn-outline-secondary w-100"><i class="bi bi-file-earmark me-1"></i>Document vierge</a></div>
  </form>
  <?php endif; ?>
  <table class="table table-hover">
    <thead><tr><th>Réf.</th><th>Document</th><th>Créé le</th><th>Par</th><th></th></tr></thead><tbody>
    <?php if (!$lettres): ?><tr><td colspan="5" class="text-muted text-center">Aucun document généré.</td></tr><?php endif; ?>
    <?php foreach ($lettres as $l): ?>
      <tr><td><code><?= e($l['reference']) ?></code></td><td><?= e($l['titre']) ?></td><td><?= fdate($l['created_at'], true) ?><?= $l['updated_at'] ? '<div class="small-muted">modifié le ' . fdate($l['updated_at'], true) . '</div>' : '' ?></td><td><?= e($l['auteur']) ?></td>
        <td class="text-end text-nowrap"><a target="_blank" href="print.php?type=lettre&id=<?= $l['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-printer"></i></a>
          <?php if (can_write()): ?><a href="lettre_form.php?id=<?= $l['id'] ?>" class="btn btn-sm btn-light"><i class="bi bi-pencil"></i></a>
          <form method="post" action="lettre_form.php?action=delete&id=<?= $l['id'] ?>" class="d-inline" data-confirm="Envoyer ce document à la corbeille ?"><?= csrf_field() ?><button class="btn btn-sm btn-light text-danger"><i class="bi bi-trash"></i></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table>
</div>

<!-- ================= DÉPART ================= -->
<div class="tab-pane fade" id="depart">
  <?php if ($depart): ?>
    <div class="alert alert-dark"><b><?= e(types_depart()[$depart['type_depart']] ?? $depart['type_depart']) ?></b> le <b><?= fdate($depart['date_depart']) ?></b><?= $depart['reference'] ? ' · Réf. ' . e($depart['reference']) : '' ?> · saisi par <?= e($depart['auteur']) ?></div>
    <?php if ($depart['observation']): ?><p><?= nl2br(e($depart['observation'])) ?></p><?php endif; ?>
    <h6>Checklist de sortie (matériel)</h6>
    <table class="table table-sm" style="max-width:700px"><thead><tr><th>Élément</th><th>État</th><th>Observation</th></tr></thead><tbody>
      <?php foreach ($depChecklist as $dc): ?><tr><td><?= e($dc['element']) ?></td><td><?= ['REMIS' => '<span class="badge text-bg-success">Remis</span>', 'PERDU' => '<span class="badge text-bg-danger">Perdu</span>', 'NON_FOURNI' => '<span class="badge text-bg-secondary">Non fourni</span>'][$dc['etat']] ?></td><td><?= e($dc['observation']) ?></td></tr><?php endforeach; ?>
    </tbody></table>
    <div class="d-flex gap-2 flex-wrap">
      <a target="_blank" href="print.php?type=depart&id=<?= $id ?>" class="btn btn-light"><i class="bi bi-printer me-1"></i>Imprimer la fiche de sortie</a>
      <?php if (can_write()): $cert = val("SELECT id FROM lettre_modeles WHERE code='CERTIFICAT_TRAVAIL'"); ?>
        <?php if ($cert): ?><a href="lettre_form.php?pid=<?= $id ?>&modele=<?= $cert ?>" class="btn btn-brand"><i class="bi bi-award me-1"></i>Générer le certificat de travail</a><?php endif; ?>
        <a href="depart_form.php?pid=<?= $id ?>" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Modifier</a>
        <form method="post" action="depart_form.php?action=annuler&pid=<?= $id ?>" data-confirm="Annuler ce départ et réintégrer l'agent ?"><?= csrf_field() ?><button class="btn btn-outline-danger"><i class="bi bi-arrow-counterclockwise me-1"></i>Annuler le départ (réintégrer)</button></form>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <p>L'agent est en activité.<?= $dr ? ' Départ à la retraite prévu le <b>' . fdate($dr) . '</b> (âge légal : ' . (int)param('retraite_age', 60) . ' ans).' : '' ?></p>
    <?php if (can_write()): ?><a href="depart_form.php?pid=<?= $id ?>" class="btn btn-outline-danger"><i class="bi bi-box-arrow-right me-1"></i>Enregistrer un départ</a><?php endif; ?>
  <?php endif; ?>
</div>
</div>

<?php if (can_write() && $p['actif']): include __DIR__ . '/includes/modal_event.php'; endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
