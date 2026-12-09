<?php
/**
 * Point d'entrée commun : à inclure en tête de chaque page.
 */
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

// Installation non faite → redirection vers l'installeur
if (!file_exists(dirname(__DIR__) . '/config/database.php')) {
    header('Location: install/index.php');
    exit;
}
require_once dirname(__DIR__) . '/config/database.php';

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
session_name('MFHRSESS');
session_start();

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/rh.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/migrations.php';
run_migrations();

// Expiration de session après 60 min d'inactivité
if (!empty($_SESSION['user_id'])) {
    if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 3600) {
        session_unset();
        session_destroy();
        header('Location: login.php?expired=1');
        exit;
    }
    $_SESSION['last_activity'] = time();
}

// Sauvegarde automatique planifiée (rattrapage dès qu'une page est ouverte)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') backup_tick();
