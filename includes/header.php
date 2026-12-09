<?php
/** @var string $pageTitle  @var string $active */
$u = require_login();
$pageTitle = $pageTitle ?? APP_NAME;
$active = $active ?? '';
$nbAlertes = $_SESSION['nb_alertes'] ?? null;
if ($nbAlertes === null || ($_SESSION['nb_alertes_ts'] ?? 0) < time() - 300) {
    $nbAlertes = 0;
    foreach (compute_alertes() as $g) $nbAlertes += count($g['items']);
    $_SESSION['nb_alertes'] = $nbAlertes;
    $_SESSION['nb_alertes_ts'] = time();
}
function nav_item(string $href, string $icon, string $label, string $key, string $active, string $badge = ''): string
{
    return '<li class="nav-item"><a class="nav-link' . ($key === $active ? ' active' : '') . '" href="' . $href . '"><i class="bi ' . $icon . '"></i><span>' . $label . '</span>' . $badge . '</a></li>';
}
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
<link rel="icon" href="assets/img/favicon.png">
<link rel="stylesheet" href="assets/vendor/bootstrap/bootstrap.min.css">
<link rel="stylesheet" href="assets/vendor/icons/bootstrap-icons.min.css">
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a href="dashboard.php" class="brand">
      <img src="<?= APP_LOGO ?>" alt="">
      <div><strong><?= e(APP_NAME) ?></strong><small><?= e(APP_SUBTITLE) ?></small></div>
    </a>
    <ul class="nav flex-column">
      <?= nav_item('dashboard.php', 'bi-speedometer2', 'Tableau de bord', 'dashboard', $active) ?>
      <li class="nav-title">Personnel</li>
      <?= nav_item('personnel.php', 'bi-people', 'Liste du personnel', 'personnel', $active) ?>
      <?php if (can_write()): ?><?= nav_item('personnel_form.php', 'bi-person-plus', 'Nouveau personnel', 'personnel_new', $active) ?><?php endif; ?>
      <?= nav_item('absences.php', 'bi-calendar2-week', 'Permissions & Congés', 'absences', $active) ?>
      <?= nav_item('alertes.php', 'bi-bell', 'Alertes', 'alertes', $active, $nbAlertes ? '<span class="badge rounded-pill text-bg-danger ms-auto">' . $nbAlertes . '</span>' : '') ?>
      <?= nav_item('retraites.php', 'bi-sunset', 'Départs & Retraites', 'retraites', $active) ?>
      <li class="nav-title">Organisation</li>
      <?= nav_item('postes.php', 'bi-briefcase', 'Postes & fiches de poste', 'postes', $active) ?>
      <?= nav_item('organigramme.php', 'bi-diagram-3', 'Organigramme', 'organigramme', $active) ?>
      <?= nav_item('stats.php', 'bi-bar-chart-line', 'Statistiques', 'stats', $active) ?>
      <?php if (can_write()): ?>
      <li class="nav-title">Outils</li>
      <?= nav_item('import.php', 'bi-upload', 'Importer du personnel', 'import', $active) ?>
      <?= nav_item('parametres.php', 'bi-sliders', 'Paramètres', 'parametres', $active) ?>
      <?php endif; ?>
      <?php if (is_superadmin()): ?>
      <li class="nav-title">Administration</li>
      <?= nav_item('users.php', 'bi-person-gear', 'Utilisateurs', 'users', $active) ?>
      <?= nav_item('maintenance.php', 'bi-tools', 'Maintenance', 'maintenance', $active) ?>
      <?= nav_item('corbeille.php', 'bi-trash3', 'Corbeille', 'corbeille', $active) ?>
      <?= nav_item('journal.php', 'bi-journal-text', 'Journal d\'audit', 'journal', $active) ?>
      <?php endif; ?>
    </ul>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="burger d-lg-none" onclick="document.getElementById('sidebar').classList.toggle('open')"><i class="bi bi-list"></i></button>
      <form class="search" action="search.php" method="get">
        <i class="bi bi-search"></i>
        <input type="search" name="q" class="form-control" placeholder="Rechercher : nom, matricule, CNI, téléphone…" value="<?= e($_GET['q'] ?? '') ?>">
      </form>
      <div class="dropdown ms-auto">
        <button class="user-btn dropdown-toggle" data-bs-toggle="dropdown">
          <?= user_avatar_html($u, 36) ?>
          <span class="d-none d-md-inline text-start lh-sm"><b><?= e($u['nom']) ?></b><br><small><?= e(role_label($u['role'])) ?></small></span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end shadow border-0">
          <li><a class="dropdown-item" href="profil.php"><i class="bi bi-person-circle me-2"></i>Mon profil (photo, mot de passe)</a></li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Déconnexion</a></li>
        </ul>
      </div>
    </header>
    <main class="content">
      <?= flashes() ?>
