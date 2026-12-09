<?php /* Paramètres système (Super admin) — affichés dans Maintenance > Paramètres. Variables attendues : $sub, $f, $act */ ?>
<?php if ($sub === 'entreprise'): ?>
  <div class="card"><div class="card-body"><form method="post" action="<?= $act() ?>" class="row g-3"><?= $f($sub, 'entreprise') ?>
    <?php foreach (['entreprise_nom' => 'Nom (en-tête des documents)', 'entreprise_raison' => 'Raison sociale / activité', 'entreprise_adresse' => 'Adresse / B.P.', 'entreprise_telephone' => 'Téléphone', 'entreprise_email' => 'E-mail', 'entreprise_ville' => 'Ville (« Fait à … »)', 'matricule_prefixe' => 'Préfixe des matricules'] as $k => $l): ?>
      <div class="col-md-6"><label class="form-label small"><?= $l ?></label><input name="<?= $k ?>" class="form-control" value="<?= e(param($k)) ?>"></div><?php endforeach; ?>
    <div class="col-12 small-muted">Le logo se remplace dans <code><?= APP_LOGO ?></code> ; le nom de l'application dans <code>config/app.php</code>.</div>
    <div class="col-12"><button class="btn btn-brand">Enregistrer</button></div></form></div></div>

<?php elseif ($sub === 'conges'): ?>
  <div class="card mb-3"><div class="card-header">Règles d'acquisition et d'éligibilité (base : Code du travail camerounais)</div><div class="card-body">
    <form method="post" action="<?= $act() ?>" class="row g-3"><?= $f($sub, 'conges_regles') ?>
      <div class="col-md-4"><label class="form-label small">Jours acquis par mois de service</label><input name="conges_jours_par_mois" class="form-control" value="<?= e(param('conges_jours_par_mois')) ?>"></div>
      <div class="col-md-4"><label class="form-label small">Majoration d'ancienneté (jours)</label><input name="conges_majoration_jours" class="form-control" value="<?= e(param('conges_majoration_jours')) ?>"></div>
      <div class="col-md-4"><label class="form-label small">… par tranche de (années)</label><input name="conges_majoration_periode" class="form-control" value="<?= e(param('conges_majoration_periode')) ?>"></div>
      <div class="col-md-4"><label class="form-label small">Éligibilité : années après confirmation</label><input name="conges_eligibilite_ans" class="form-control" value="<?= e(param('conges_eligibilite_ans')) ?>"></div>
      <div class="col-md-4"><label class="form-label small">Heures de travail par jour</label><input name="heures_par_jour" class="form-control" value="<?= e(param('heures_par_jour')) ?>"></div>
      <div class="col-md-2"><label class="form-label small">Début</label><input type="time" name="heure_debut_travail" class="form-control" value="<?= e(param('heure_debut_travail')) ?>"></div>
      <div class="col-md-2"><label class="form-label small">Fin</label><input type="time" name="heure_fin_travail" class="form-control" value="<?= e(param('heure_fin_travail')) ?>"></div>
      <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="conges_exclure_samedi" value="1" id="xs" <?= param('conges_exclure_samedi') === '1' ? 'checked' : '' ?>><label class="form-check-label" for="xs">Le samedi n'est pas un jour ouvrable (sinon : seuls dimanches et jours fériés sont exclus)</label></div></div>
      <div class="col-12"><button class="btn btn-brand">Enregistrer</button></div></form>
    <div class="small-muted mt-2">Les jours non pris sont automatiquement reportés d'une année sur l'autre (solde cumulé).</div></div></div>
  <div class="card mb-3"><div class="card-header">Types de congés</div><div class="card-body">
    <table class="table table-sm align-middle"><thead><tr><th>Libellé</th><th>Déduit du solde</th><th>Soumis à l'ancienneté</th><th>Max (j)</th><th>Calcul</th><th></th></tr></thead><tbody>
    <?php foreach (array_merge(rows('SELECT * FROM types_conges ORDER BY id'), [['id' => 0, 'libelle' => '', 'deductible' => 0, 'soumis_eligibilite' => 0, 'duree_max_jours' => null, 'mode_calcul' => 'OUVRABLES', 'actif' => 1]]) as $t): $fid = 'tc' . $t['id']; ?>
      <tr class="<?= $t['actif'] ? '' : 'opacity-50' ?>"><td><form id="<?= $fid ?>" method="post" action="<?= $act() ?>"><?= $f($sub, 'type_conge') ?><input type="hidden" name="id" value="<?= $t['id'] ?>"></form><input form="<?= $fid ?>" name="libelle" class="form-control form-control-sm" value="<?= e($t['libelle']) ?>" placeholder="<?= $t['id'] ? '' : 'Nouveau type…' ?>"></td>
        <td class="text-center"><input form="<?= $fid ?>" type="checkbox" name="deductible" value="1" class="form-check-input" <?= $t['deductible'] ? 'checked' : '' ?>></td>
        <td class="text-center"><input form="<?= $fid ?>" type="checkbox" name="soumis" value="1" class="form-check-input" <?= $t['soumis_eligibilite'] ? 'checked' : '' ?>></td>
        <td><input form="<?= $fid ?>" name="duree_max" class="form-control form-control-sm" style="width:70px" value="<?= e($t['duree_max_jours']) ?>"></td>
        <td><select form="<?= $fid ?>" name="mode" class="form-select form-select-sm"><option value="OUVRABLES">Ouvrables</option><option value="CALENDAIRES" <?= $t['mode_calcul'] === 'CALENDAIRES' ? 'selected' : '' ?>>Calendaires</option></select></td>
        <td class="text-nowrap"><button form="<?= $fid ?>" class="btn btn-sm btn-brand"><?= $t['id'] ? '<i class="bi bi-check"></i>' : 'Ajouter' ?></button>
          <?php if ($t['id']): ?><form method="post" action="<?= $act() ?>" class="d-inline"><?= $f($sub, 'type_conge_toggle') ?><input type="hidden" name="id" value="<?= $t['id'] ?>"><button class="btn btn-sm btn-light"><?= $t['actif'] ? 'Désactiver' : 'Activer' ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div></div>
  <div class="card"><div class="card-header">Jours fériés</div><div class="card-body">
    <form method="post" action="<?= $act() ?>" class="row g-2 mb-3"><?= $f($sub, 'ferie_add') ?>
      <div class="col-md-5"><input name="libelle" class="form-control" placeholder="Libellé (ex. Fête du Ramadan)" required></div><div class="col-md-3"><input type="date" name="date" class="form-control" required></div>
      <div class="col-md-2 pt-2"><div class="form-check"><input class="form-check-input" type="checkbox" name="recurrent" value="1" id="rc"><label class="form-check-label small" for="rc">Chaque année</label></div></div><div class="col-md-2"><button class="btn btn-brand w-100">Ajouter</button></div></form>
    <div class="row"><div class="col-md-6"><h6 class="small text-muted">Jours fériés <?= date('Y') ?> (calculés)</h6><ul class="small"><?php foreach (jours_feries_annee((int)date('Y')) as $d => $l): ?><li><?= fdate($d) ?> — <?= e($l) ?></li><?php endforeach; ?></ul>
      <div class="small-muted">Vendredi Saint et Ascension sont calculés automatiquement. Les fêtes musulmanes (Ramadan, Tabaski) changent chaque année : ajoutez-les dès leur annonce officielle.</div></div>
    <div class="col-md-6"><h6 class="small text-muted">Saisis</h6><?php foreach (rows('SELECT * FROM jours_feries ORDER BY recurrent DESC, date_ferie') as $j): ?>
      <form method="post" action="<?= $act() ?>" class="d-flex justify-content-between border-bottom py-1 small"><?= $f($sub, 'ferie_del') ?><input type="hidden" name="id" value="<?= $j['id'] ?>"><span><?= $j['recurrent'] ? date('d/m', strtotime($j['date_ferie'])) . ' (chaque année)' : fdate($j['date_ferie']) ?> — <?= e($j['libelle']) ?></span><button class="btn btn-sm btn-link text-danger p-0">supprimer</button></form><?php endforeach; ?></div></div>
  </div></div>

<?php elseif ($sub === 'systeme'): ?>
  <div class="card"><div class="card-body"><form method="post" action="<?= $act() ?>" class="row g-3"><?= $f($sub, 'systeme') ?>
    <div class="col-md-4"><label class="form-label small">Âge de départ à la retraite</label><input type="number" name="retraite_age" class="form-control" value="<?= e(param('retraite_age')) ?>"></div>
    <div class="col-md-4"><label class="form-label small">Alerte fin d'essai (jours avant)</label><input type="number" name="alerte_essai_jours" class="form-control" value="<?= e(param('alerte_essai_jours')) ?>"></div>
    <div class="col-md-4"><label class="form-label small">Alerte fin de stage (jours avant)</label><input type="number" name="alerte_stage_jours" class="form-control" value="<?= e(param('alerte_stage_jours')) ?>"></div>
    <div class="col-md-4"><label class="form-label small">Alerte fin de CDD (jours avant)</label><input type="number" name="alerte_cdd_jours" class="form-control" value="<?= e(param('alerte_cdd_jours')) ?>"></div>
    <div class="col-md-4"><label class="form-label small">Alerte expiration CNI (jours avant)</label><input type="number" name="alerte_cni_jours" class="form-control" value="<?= e(param('alerte_cni_jours')) ?>"></div>
    <div class="col-md-4"><label class="form-label small">Taille max d'un fichier (Mo)</label><input type="number" name="upload_max_mo" class="form-control" value="<?= e(param('upload_max_mo')) ?>"><div class="form-text">Limite PHP actuelle : <?= ini_get('upload_max_filesize') ?> / post <?= ini_get('post_max_size') ?></div></div>
    <div class="col-12"><button class="btn btn-brand">Enregistrer</button></div></form></div></div>
<?php endif; ?>
