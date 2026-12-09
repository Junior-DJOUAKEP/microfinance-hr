<?php
/**
 * Mises à jour automatiques de la base pour les installations existantes.
 * Chaque version n'est appliquée qu'une seule fois (paramètre db_version).
 */
function run_migrations(): void
{
    $pdo = db();
    $v = (int)($pdo->query("SELECT valeur FROM parametres WHERE cle='db_version'")->fetchColumn() ?: 1);
    if ($v >= 3) return;
    if ($v < 2) migration_v2($pdo);
    // ---- Version 3 : planification avancée des sauvegardes
    $ins = $pdo->prepare('INSERT IGNORE INTO parametres (cle, valeur) VALUES (?, ?)');
    foreach (backup_params_defaut() as $k => $val) $ins->execute([$k, $val]);
    $pdo->exec("INSERT INTO parametres (cle, valeur) VALUES ('db_version','3') ON DUPLICATE KEY UPDATE valeur='3'");
}

function backup_params_defaut(): array
{
    return ['backup_freq' => 'DAILY', 'backup_heure' => '10:00', 'backup_debut' => date('Y-m-d'), 'backup_jours_semaine' => '1,2,3,4,5',
        'backup_jour_mois' => '1', 'backup_heures_intervalle' => '6', 'backup_date_unique' => '', 'backup_dates_cal' => '', 'backup_dossier_copie' => ''];
}

function migration_v2(PDO $pdo): void
{

    // ---- Version 2 : photo des utilisateurs, mémorisation du dernier utilisateur, modèle « fin de stage non concluant »
    $cols = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('photo', $cols, true)) $pdo->exec('ALTER TABLE users ADD photo VARCHAR(255) NULL AFTER role');
    if (!in_array('login_token', $cols, true)) $pdo->exec('ALTER TABLE users ADD login_token VARCHAR(64) NULL AFTER photo');
    if (!$pdo->query("SELECT COUNT(*) FROM lettre_modeles WHERE code='FIN_STAGE_NC'")->fetchColumn()) {
        require_once dirname(__DIR__) . '/install/seed.php';
        $tpl = lettres_modeles_defaut()['FIN_STAGE_NC'];
        $pdo->prepare('INSERT INTO lettre_modeles (code, titre, contenu) VALUES (?,?,?)')->execute(['FIN_STAGE_NC', $tpl[0], $tpl[1]]);
        $pdo->prepare('INSERT INTO signataires (doc_type, ordre, libelle) VALUES (?,?,?)')->execute(['lettre_FIN_STAGE_NC', 1, 'La Direction']);
    }
}
