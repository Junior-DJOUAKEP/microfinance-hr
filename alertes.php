<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
$alertes = compute_alertes();
$total = array_sum(array_map(fn($g) => count($g['items']), $alertes));
$_SESSION['nb_alertes'] = $total;
$_SESSION['nb_alertes_ts'] = time();

$pageTitle = 'Alertes';
$active = 'alertes';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Alertes <span class="badge text-bg-<?= $total ? 'danger' : 'success' ?> fs-6"><?= $total ?></span></h1>
  <span class="small-muted">Délais d'alerte réglables dans les paramètres (Super admin).</span></div>
<div class="row g-3">
<?php foreach ($alertes as $g): ?>
  <div class="col-lg-6"><div class="card h-100">
    <div class="card-header d-flex justify-content-between"><span><i class="bi <?= $g['icon'] ?> text-<?= $g['color'] ?> me-1"></i><?= e($g['titre']) ?></span><span class="badge text-bg-<?= count($g['items']) ? $g['color'] : 'light' ?>"><?= count($g['items']) ?></span></div>
    <?php if (!$g['items']): ?><div class="card-body text-muted small">Rien à signaler.</div><?php else: ?>
    <ul class="list-group list-group-flush" style="max-height:340px;overflow:auto">
      <?php foreach ($g['items'] as [$p, $detail, $date]): $late = $date && $date < date('Y-m-d'); ?>
        <li class="list-group-item d-flex align-items-center gap-2"><?= photo_html($p, 32) ?>
          <div class="flex-grow-1"><a href="personnel_view.php?id=<?= $p['id'] ?>" class="fw-semibold text-decoration-none"><?= e(nom_complet($p)) ?></a><div class="small-muted"><?= e($p['poste']) ?> · <?= e($p['agence']) ?></div></div>
          <span class="small text-end <?= $late ? 'text-danger fw-semibold' : '' ?>"><?= e($detail) ?></span></li>
      <?php endforeach; ?>
    </ul><?php endif; ?>
  </div></div>
<?php endforeach; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
