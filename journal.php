<?php
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_superadmin();
$w = ['1=1']; $pr = [];
if (!empty($_GET['user'])) { $w[] = 'j.user_id=?'; $pr[] = (int)$_GET['user']; }
if (!empty($_GET['action'])) { $w[] = 'j.action LIKE ?'; $pr[] = '%' . $_GET['action'] . '%'; }
if (!empty($_GET['q'])) { $w[] = '(j.cible LIKE ? OR j.details LIKE ?)'; $pr[] = '%' . $_GET['q'] . '%'; $pr[] = '%' . $_GET['q'] . '%'; }
if ($d = in_date($_GET['du'] ?? '')) { $w[] = 'j.created_at >= ?'; $pr[] = $d; }
if ($d = in_date($_GET['au'] ?? '')) { $w[] = 'j.created_at < DATE_ADD(?, INTERVAL 1 DAY)'; $pr[] = $d; }
$page = max(1, (int)($_GET['page'] ?? 1));
$where = implode(' AND ', $w);
$total = (int)val("SELECT COUNT(*) FROM journal j WHERE $where", $pr);
$logs = rows("SELECT j.*, u.nom, u.login FROM journal j LEFT JOIN users u ON u.id=j.user_id WHERE $where ORDER BY j.id DESC LIMIT 50 OFFSET " . (($page - 1) * 50), $pr);
$pageTitle = 'Journal d\'audit';
$active = 'journal';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Journal d'audit <span class="badge text-bg-light fs-6"><?= $total ?></span></h1></div>
<form class="card card-body mb-3 row g-2 flex-row">
  <div class="col-md-2"><select name="user" class="form-select"><option value="">Tous les utilisateurs</option><?php foreach (rows('SELECT id, nom FROM users ORDER BY nom') as $u): ?><option value="<?= $u['id'] ?>" <?= ($_GET['user'] ?? '') == $u['id'] ? 'selected' : '' ?>><?= e($u['nom']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><input name="action" class="form-control" placeholder="Action" value="<?= e($_GET['action'] ?? '') ?>"></div>
  <div class="col-md-3"><input name="q" class="form-control" placeholder="Cible / détails" value="<?= e($_GET['q'] ?? '') ?>"></div>
  <div class="col-md-2"><input type="date" name="du" class="form-control" value="<?= e($_GET['du'] ?? '') ?>"></div>
  <div class="col-md-2"><input type="date" name="au" class="form-control" value="<?= e($_GET['au'] ?? '') ?>"></div>
  <div class="col-md-1"><button class="btn btn-brand w-100"><i class="bi bi-funnel"></i></button></div>
</form>
<div class="card"><div class="table-responsive"><table class="table table-sm table-hover mb-0"><thead><tr><th>Date</th><th>Utilisateur</th><th>Action</th><th>Cible</th><th>Détails</th><th>IP</th></tr></thead><tbody>
<?php foreach ($logs as $l): ?><tr><td class="text-nowrap small"><?= fdate($l['created_at'], true) ?></td><td><?= e($l['nom'] ?: '—') ?></td><td><span class="badge text-bg-light border"><?= e($l['action']) ?></span></td><td class="small"><?= e($l['cible']) ?></td><td class="small"><?= e($l['details']) ?></td><td class="small text-muted"><?= e($l['ip']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if ($total > 50): ?><div class="card-footer bg-white d-flex justify-content-between"><?php if ($page > 1): ?><a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>">← Plus récents</a><?php else: ?><span></span><?php endif; ?><span class="small">Page <?= $page ?> / <?= ceil($total / 50) ?></span><?php if ($page * 50 < $total): ?><a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>">Plus anciens →</a><?php else: ?><span></span><?php endif; ?></div><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
