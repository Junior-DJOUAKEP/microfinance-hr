<?php
/**
 * =========================================================
 *  CONFIGURATION DE L'APPLICATION (personnalisation client)
 * =========================================================
 *  Pour un nouveau client : changer APP_CLIENT, APP_NAME
 *  et remplacer le logo dans assets/img/logo.png
 */
define('APP_CLIENT', 'MicroFinance');                // Nom court du client
define('APP_NAME', 'MicroFinance HR');             // Nom de l'application
define('APP_SUBTITLE', 'Gestion & Archivage du Personnel');
define('APP_LOGO', 'assets/img/logo.png');    // Logo (écran + impressions)
define('APP_VERSION', '1.2.1');
define('APP_COPYRIGHT', APP_NAME . ' © 2027 — Developed by Ing. DJOUAKEP DIEKEP Junior');

// Fuseau horaire
date_default_timezone_set('Africa/Douala');

// Dossiers de stockage (protégés par .htaccess, servis uniquement via PHP)
define('STORAGE_PATH', dirname(__DIR__) . '/storage');
define('BACKUP_PATH', dirname(__DIR__) . '/backups');
