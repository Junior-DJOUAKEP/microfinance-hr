<?php
/**
 * Sauvegarde / restauration complète : base de données + fichiers archivés (storage/).
 * Format : un fichier .zip contenant database.sql et le dossier storage/.
 * Planification : la sauvegarde automatique est déclenchée dès qu'une page est ouverte
 * et qu'une sauvegarde prévue n'a pas encore été faite (rattrapage des sauvegardes manquées).
 */

const SQL_SEPARATOR = "\n-- @@STMT@@\n";

// ======================================================================= Création
function backup_dump_sql(): string
{
    $pdo = db();
    $out = "-- " . APP_NAME . " - sauvegarde du " . date('d/m/Y H:i:s') . SQL_SEPARATOR;
    $out .= 'SET FOREIGN_KEY_CHECKS=0' . SQL_SEPARATOR;
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) {
        $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
        $out .= "DROP TABLE IF EXISTS `$t`" . SQL_SEPARATOR . $create . SQL_SEPARATOR;
        $st = $pdo->query("SELECT * FROM `$t`");
        $batch = [];
        while ($r = $st->fetch(PDO::FETCH_NUM)) {
            $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')';
            if (count($batch) >= 200) { $out .= "INSERT INTO `$t` VALUES " . implode(',', $batch) . SQL_SEPARATOR; $batch = []; }
        }
        if ($batch) $out .= "INSERT INTO `$t` VALUES " . implode(',', $batch) . SQL_SEPARATOR;
    }
    return $out . 'SET FOREIGN_KEY_CHECKS=1' . SQL_SEPARATOR;
}

function backup_create(string $type = 'manuel'): string
{
    if (!class_exists('ZipArchive')) throw new Exception('Extension PHP « zip » non activée.');
    if (!is_dir(BACKUP_PATH)) mkdir(BACKUP_PATH, 0775, true);
    @set_time_limit(900);
    $name = 'sauvegarde_' . $type . '_' . date('Ymd_His') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open(BACKUP_PATH . '/' . $name, ZipArchive::CREATE) !== true) throw new Exception('Impossible de créer l\'archive.');
    $zip->addFromString('database.sql', backup_dump_sql());
    $zip->addFromString('info.txt', APP_NAME . ' v' . APP_VERSION . "\nSauvegarde $type du " . date('d/m/Y H:i:s'));
    $base = realpath(STORAGE_PATH);
    if ($base) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
            if ($f->isFile() && $f->getFilename() !== '.htaccess' && !str_starts_with($rel, 'tmp/')) $zip->addFile($f->getPathname(), 'storage/' . $rel);
        }
    }
    $zip->close();
    backup_copy_to_folder($name);
    return $name;
}

/** Copie l'archive dans le dossier de copie (clé USB, disque externe…) s'il est configuré. */
function backup_copy_to_folder(string $name): void
{
    $dir = rtrim((string)param('backup_dossier_copie', ''), '/\\');
    if ($dir === '') return;
    if (!is_dir($dir) || !is_writable($dir)) {
        set_param('backup_copie_statut', 'ECHEC|' . date('Y-m-d H:i:s') . '|Dossier de copie inaccessible : ' . $dir);
        return;
    }
    if (@copy(BACKUP_PATH . '/' . $name, $dir . DIRECTORY_SEPARATOR . $name)) {
        set_param('backup_copie_statut', 'OK|' . date('Y-m-d H:i:s') . '|' . $name);
        // Même nombre de copies automatiques conservées dans le dossier de copie
        $autos = glob($dir . DIRECTORY_SEPARATOR . 'sauvegarde_auto_*.zip') ?: [];
        rsort($autos);
        foreach (array_slice($autos, max(1, (int)param('backup_auto_garder', 7))) as $old) @unlink($old);
    } else {
        set_param('backup_copie_statut', 'ECHEC|' . date('Y-m-d H:i:s') . '|Échec de la copie vers ' . $dir);
    }
}

function backup_list(): array
{
    $files = glob(BACKUP_PATH . '/sauvegarde_*.zip') ?: [];
    rsort($files);
    return array_map(fn($f) => ['name' => basename($f), 'size' => filesize($f), 'date' => filemtime($f),
        'type' => preg_match('/^sauvegarde_([a-z]+)_/', basename($f), $m) ? $m[1] : 'manuel'], $files);
}

function backup_type_label(string $t): array
{
    return match ($t) {
        'auto' => ['Complète automatique', 'success'],
        'avantrestauration' => ['Sécurité (avant restauration)', 'warning'],
        default => ['Complète manuelle', 'primary'],
    };
}

// ======================================================================= Restauration
/** Découpe un script SQL (phpMyAdmin, mysqldump…) en requêtes, en respectant les chaînes et commentaires. */
function sql_split(string $sql): array
{
    if (str_contains($sql, trim(SQL_SEPARATOR))) return array_map('trim', explode(SQL_SEPARATOR, $sql));
    $out = []; $buf = ''; $len = strlen($sql); $q = null;
    for ($i = 0; $i < $len; $i++) {
        $c = $sql[$i];
        if ($q) {
            $buf .= $c;
            if ($c === '\\') { $buf .= $sql[++$i] ?? ''; continue; }
            if ($c === $q) $q = null;
            continue;
        }
        if ($c === "'" || $c === '"' || $c === '`') { $q = $c; $buf .= $c; continue; }
        if ($c === '-' && ($sql[$i + 1] ?? '') === '-' ) { $e = strpos($sql, "\n", $i); $i = $e === false ? $len : $e; continue; }
        if ($c === '#') { $e = strpos($sql, "\n", $i); $i = $e === false ? $len : $e; continue; }
        if ($c === '/' && ($sql[$i + 1] ?? '') === '*') {
            $e = strpos($sql, '*/', $i + 2);
            $chunk = substr($sql, $i, ($e === false ? $len : $e + 2) - $i);
            if (str_starts_with($chunk, '/*!')) $buf .= $chunk; // directives MySQL conservées
            $i = $e === false ? $len : $e + 1;
            continue;
        }
        if ($c === ';') { if (trim($buf) !== '') $out[] = trim($buf); $buf = ''; continue; }
        $buf .= $c;
    }
    if (trim($buf) !== '') $out[] = trim($buf);
    return $out;
}

function backup_restore_sql(string $sql): void
{
    $pdo = db();
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    foreach (sql_split($sql) as $stmt) {
        if ($stmt === '' || str_starts_with($stmt, '--')) continue;
        $pdo->exec($stmt);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

/** Restaure une archive .zip complète ou un fichier .sql (base seule). */
function backup_restore(string $path, string $originalName = ''): void
{
    @set_time_limit(900);
    $ext = strtolower(pathinfo($originalName ?: $path, PATHINFO_EXTENSION));
    if ($ext === 'sql') { backup_restore_sql(file_get_contents($path)); return; }
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) throw new Exception('Archive illisible.');
    $sql = $zip->getFromName('database.sql');
    if ($sql === false) throw new Exception('Archive invalide : database.sql manquant.');
    backup_restore_sql($sql);
    $base = rtrim(STORAGE_PATH, '/\\');
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $n = $zip->getNameIndex($i);
        if (!str_starts_with($n, 'storage/') || str_ends_with($n, '/') || str_contains($n, '..')) continue;
        $dest = $base . '/' . substr($n, 8);
        if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0775, true);
        file_put_contents($dest, $zip->getFromIndex($i));
    }
    $zip->close();
}

// ======================================================================= Planification
function backup_frequences(): array
{
    return [
        'DAILY' => ['Chaque jour', 'bi-calendar-day'],
        'WEEKDAYS' => ['Certains jours de la semaine', 'bi-calendar-week'],
        'MONTHLY' => ['Chaque mois', 'bi-calendar-month'],
        'HOURS' => ['Toutes les X heures', 'bi-clock-history'],
        'ONCE' => ['Une seule fois (date précise)', 'bi-calendar-event'],
        'DATES' => ['Dates choisies sur le calendrier', 'bi-calendar-check'],
    ];
}

/** Indique si une sauvegarde est prévue ce jour-là (hors fréquence horaire). */
function backup_jour_prevu(string $d): bool
{
    $debut = param('backup_debut') ?: '2000-01-01';
    if ($d < $debut) return false;
    switch (param('backup_freq', 'DAILY')) {
        case 'DAILY': return true;
        case 'WEEKDAYS': return in_array(date('N', strtotime($d)), explode(',', (string)param('backup_jours_semaine', '1,2,3,4,5')), true);
        case 'MONTHLY': $j = (int)param('backup_jour_mois', 1); return (int)date('j', strtotime($d)) === min($j, (int)date('t', strtotime($d)));
        case 'ONCE': return $d === param('backup_date_unique');
        case 'DATES': return in_array($d, array_filter(explode(',', (string)param('backup_dates_cal', ''))), true);
        case 'HOURS': return true;
    }
    return false;
}

/** Occurrences prévues entre deux instants (timestamps), triées. */
function backup_occurrences(int $from, int $to, int $max = 500): array
{
    $out = [];
    [$h, $m] = array_map('intval', explode(':', param('backup_heure', '10:00') ?: '10:00'));
    if (param('backup_freq', 'DAILY') === 'HOURS') {
        $step = max(1, (int)param('backup_heures_intervalle', 6)) * 3600;
        $start = strtotime((param('backup_debut') ?: date('Y-m-d')) . sprintf(' %02d:%02d:00', $h, $m));
        $t = $start >= $from ? $start : $start + (int)ceil(($from - $start) / $step) * $step;
        for (; $t <= $to && count($out) < $max; $t += $step) $out[] = $t;
        return $out;
    }
    for ($d = strtotime(date('Y-m-d', $from)); $d <= $to && count($out) < $max; $d = strtotime('+1 day', $d)) {
        $t = $d + $h * 3600 + $m * 60;
        if ($t >= $from && $t <= $to && backup_jour_prevu(date('Y-m-d', $d))) $out[] = $t;
    }
    return $out;
}

function backup_prochaines(int $n = 5): array
{
    if (param('backup_auto', '1') !== '1') return [];
    return array_slice(backup_occurrences(time() + 1, strtotime('+400 days'), $n), 0, $n);
}

/** Lance la sauvegarde automatique si une occurrence prévue n'a pas encore été faite. */
function backup_tick(): void
{
    if (param('backup_auto', '1') !== '1') return;
    $last = strtotime((string)param('backup_dernier_auto', '')) ?: 0;
    $from = max($last + 1, strtotime('-40 days'));
    if (!backup_occurrences($from, time(), 1)) return;
    // Verrou pour éviter deux sauvegardes simultanées
    if (!is_dir(BACKUP_PATH)) @mkdir(BACKUP_PATH, 0775, true);
    $lock = @fopen(BACKUP_PATH . '/.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) return;
    set_param('backup_dernier_auto', date('Y-m-d H:i:s'));
    register_shutdown_function(function () use ($lock) {
        ignore_user_abort(true);
        try {
            $n = backup_create('auto');
            $autos = glob(BACKUP_PATH . '/sauvegarde_auto_*.zip') ?: [];
            rsort($autos);
            foreach (array_slice($autos, max(1, (int)param('backup_auto_garder', 7))) as $old) @unlink($old);
            set_param('backup_dernier_statut', 'OK|' . date('Y-m-d H:i:s') . '|' . $n);
            log_action('SAUVEGARDE_AUTO', $n);
        } catch (Throwable $e) {
            set_param('backup_dernier_statut', 'ECHEC|' . date('Y-m-d H:i:s') . '|' . $e->getMessage());
            log_action('SAUVEGARDE_ECHEC', 'auto', $e->getMessage());
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    });
}

/** Problèmes de sauvegarde à signaler au Super admin (tableau de bord). */
function backup_problemes(): array
{
    $p = [];
    $st = explode('|', (string)param('backup_dernier_statut', ''), 3);
    if (($st[0] ?? '') === 'ECHEC') $p[] = 'La dernière sauvegarde automatique a échoué le ' . fdate($st[1] ?? '', true) . ' : ' . ($st[2] ?? '');
    $dir = (string)param('backup_dossier_copie', '');
    if ($dir !== '' && (!is_dir($dir) || !is_writable($dir))) $p[] = 'Le dossier de copie des sauvegardes est inaccessible (' . $dir . '). Vérifiez que la clé USB ou le disque externe est branché.';
    if (param('backup_auto', '1') !== '1') $p[] = 'La sauvegarde automatique est désactivée.';
    $last = backup_list()[0] ?? null;
    if (!$last || $last['date'] < strtotime('-7 days')) $p[] = 'Aucune sauvegarde depuis plus de 7 jours.';
    return $p;
}

/** Compatibilité : ancien appel à la connexion → simple vérification de la planification. */
function backup_auto(): void { backup_tick(); }
