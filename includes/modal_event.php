<?php /** @var array $p */ $evTypes = types_evenements(); ?>
<div class="modal fade" id="mEvent" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content">
<form method="post" action="carriere.php?action=add&pid=<?= (int)$p['id'] ?>" enctype="multipart/form-data"><?= csrf_field() ?>
  <div class="modal-header"><h5 class="modal-title">Nouvel événement de carrière</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="row g-3">
      <div class="col-md-7"><label class="form-label">Type d'événement *</label><select name="type_evenement" id="evType" class="form-select" required>
        <?php foreach ($evTypes as $k => [$l]) if (!in_array($k, ['ENTREE', 'DEPART', 'REINTEGRATION'])): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endif; ?></select></div>
      <div class="col-md-5"><label class="form-label">Date d'effet *</label><input type="date" name="date_effet" class="form-control" value="<?= date('Y-m-d') ?>" required></div>

      <div class="col-md-6 ev ev-CHANGEMENT_STATUT ev-CONFIRMATION"><label class="form-label">Nouveau statut</label><select name="statut_id" id="evStatut" class="form-select">
        <?php foreach (statuts_list() as $s): ?><option value="<?= $s['id'] ?>" data-code="<?= $s['code'] ?>" <?= $s['id'] == $p['statut_id'] ? 'selected' : '' ?>><?= e($s['libelle']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6 ev ev-PROMOTION ev-CONFIRMATION ev-CHANGEMENT_STATUT ev-MUTATION"><label class="form-label">Nouveau poste</label><select name="poste_id" class="form-select"><option value="">— inchangé —</option>
        <?php foreach (postes_list() as $po): ?><option value="<?= $po['id'] ?>" <?= $po['id'] == $p['poste_id'] ? 'selected' : '' ?>><?= e($po['libelle']) ?> (<?= $po['niveau'] === 'DG' ? 'DG' : 'Agence' ?>)</option><?php endforeach; ?></select></div>
      <div class="col-md-6 ev ev-MUTATION"><label class="form-label">Nouvelle agence</label><select name="agence_id" class="form-select">
        <?php foreach (agences_list() as $a): ?><option value="<?= $a['id'] ?>" <?= $a['id'] == $p['agence_id'] ? 'selected' : '' ?>><?= e($a['nom']) ?> (<?= e($a['ville']) ?>)</option><?php endforeach; ?></select></div>
      <div class="col-md-6 ev ev-CHANGEMENT_SERVICE ev-MUTATION ev-PROMOTION"><label class="form-label">Service (DG)</label><select name="service_id" class="form-select"><option value="">— aucun / inchangé —</option>
        <?php foreach (services_list() as $s): ?><option value="<?= $s['id'] ?>" <?= $s['id'] == $p['service_id'] ? 'selected' : '' ?>><?= e($s['nom']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-3 ev ev-CONFIRMATION ev-CONTRAT"><label class="form-label">Type de contrat</label><select name="type_contrat" class="form-select"><option>CDI</option><option <?= $p['type_contrat'] === 'CDD' ? 'selected' : '' ?>>CDD</option></select></div>
      <div class="col-md-3 ev ev-CONFIRMATION ev-CONTRAT"><label class="form-label">Fin du CDD</label><input type="date" name="date_fin_contrat" class="form-control" value="<?= e($p['date_fin_contrat']) ?>"></div>
      <div class="col-md-4 ev ev-RENOUVELLEMENT_ESSAI ev-CHANGEMENT_STATUT"><label class="form-label">Fin de la période d'essai</label><input type="date" name="date_fin_essai" class="form-control" value="<?= e($p['date_fin_essai']) ?>"><div class="form-text">Si passage en période d'essai.</div></div>
      <div class="col-md-4 ev ev-CHANGEMENT_STATUT"><label class="form-label">Début de stage</label><input type="date" name="date_debut_stage" class="form-control"></div>
      <div class="col-md-4 ev ev-CHANGEMENT_STATUT"><label class="form-label">Fin de stage</label><input type="date" name="date_fin_stage" class="form-control"></div>

      <div class="col-md-5"><label class="form-label">Référence de la décision</label><input name="reference" class="form-control" placeholder="N° note de service / décision"></div>
      <div class="col-md-7"><label class="form-label">Justificatif (facultatif)</label><input type="file" name="fichier" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"></div>
      <div class="col-12"><label class="form-label">Observation</label><textarea name="observation" class="form-control" rows="2"></textarea></div>
    </div>
    <div class="alert alert-info small mt-3 mb-0 ev ev-CONFIRMATION"><i class="bi bi-info-circle me-1"></i>La date d'effet devient la <b>date de confirmation</b> : point de départ du calcul des congés (éligibilité après <?= (int)param('conges_eligibilite_ans', 2) ?> ans).</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button><button class="btn btn-brand">Enregistrer l'événement</button></div>
</form></div></div></div>
<script>
document.addEventListener('DOMContentLoaded', function () {
  const t = document.getElementById('evType'), st = document.getElementById('evStatut');
  function maj() {
    document.querySelectorAll('#mEvent .ev').forEach(el => el.style.display = el.classList.contains('ev-' + t.value) ? '' : 'none');
    if (t.value === 'CONFIRMATION') { const o = [...st.options].find(o => o.dataset.code === 'EMPLOYE'); if (o && !['EMPLOYE','COLLECTEUR'].includes(st.selectedOptions[0].dataset.code)) st.value = o.value; }
  }
  t.addEventListener('change', maj); maj();
});
</script>
