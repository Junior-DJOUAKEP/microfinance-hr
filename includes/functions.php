<?php
/**
 * Fonctions utilitaires générales (BD, sécurité, formats, fichiers).
 */

// ---------------------------------------------------------------- BD
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row(string $sql, array $params = []): ?array
{
    $r = q($sql, $params)->fetch();
    return $r === false ? null : $r;
}

function val(string $sql, array $params = [])
{
    $v = q($sql, $params)->fetchColumn();
    return $v === false ? null : $v;
}

function rows(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

// ---------------------------------------------------------------- Paramètres
function param(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        foreach (rows('SELECT cle, valeur FROM parametres') as $r) $cache[$r['cle']] = $r['valeur'];
    }
    return $cache[$key] ?? $default;
}

function set_param(string $key, $value): void
{
    q('INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)', [$key, (string)$value]);
}

// ---------------------------------------------------------------- Affichage
function e($s): string
{
    return htmlspecialchars((string)($s ?? ''), ENT_QUOTES, 'UTF-8');
}

function fdate(?string $d, bool $time = false): string
{
    if (!$d || str_starts_with($d, '0000')) return '';
    $ts = strtotime($d);
    return $ts ? date($time ? 'd/m/Y H:i' : 'd/m/Y', $ts) : '';
}

function fdate_long(?string $d): string
{
    if (!$d) return '';
    $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $ts = strtotime($d);
    return (int)date('j', $ts) . ($d && date('j', $ts) == 1 ? 'er' : '') . ' ' . $mois[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

function money($n): string
{
    return $n === null || $n === '' ? '' : number_format((float)$n, 0, ',', ' ') . ' FCFA';
}

function human_size(int $bytes): string
{
    if ($bytes >= 1099511627776) return round($bytes / 1099511627776, 2) . ' To';
    if ($bytes >= 1073741824) return round($bytes / 1073741824, 1) . ' Go';
    if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' Mo';
    if ($bytes >= 1024) return round($bytes / 1024) . ' Ko';
    return $bytes . ' o';
}

function initiales(string $nom, ?string $prenoms): string
{
    return mb_strtoupper(mb_substr($prenoms ?: $nom, 0, 1) . mb_substr($nom, 0, 1));
}

function nom_complet(array $p): string
{
    return trim(mb_strtoupper($p['nom']) . ' ' . ($p['prenoms'] ?? ''));
}

function photo_html(array $p, int $size = 40): string
{
    if (!empty($p['photo'])) {
        return '<img src="documents.php?action=photo&id=' . (int)$p['id'] . '" class="rounded-circle object-fit-cover" width="' . $size . '" height="' . $size . '" alt="">';
    }
    $bg = $p['sexe'] === 'F' ? '#c2185b' : '#1565c0';
    return '<span class="avatar" style="width:' . $size . 'px;height:' . $size . 'px;background:' . $bg . ';font-size:' . round($size / 2.6) . 'px">' . e(initiales($p['nom'], $p['prenoms'] ?? '')) . '</span>';
}

function user_avatar_html(array $u, int $size = 36): string
{
    if (!empty($u['photo'])) return '<img src="documents.php?action=userphoto&id=' . (int)$u['id'] . '" class="rounded-circle object-fit-cover" style="border:2px solid rgba(255,255,255,.6)" width="' . $size . '" height="' . $size . '" alt="">';
    return '<span class="avatar" style="width:' . $size . 'px;height:' . $size . 'px;background:#fff;color:var(--brand);font-size:' . round($size / 2.4) . 'px">' . e(mb_strtoupper(mb_substr($u['nom'], 0, 1))) . '</span>';
}

// ---------------------------------------------------------------- Navigation / messages
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function flashes(): string
{
    $out = '';
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) {
        $out .= '<div class="alert alert-' . e($t) . ' alert-dismissible fade show" role="alert">' . $m
             . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
    return $out;
}

function back(string $fallback = 'dashboard.php'): never
{
    $ref = $_SERVER['HTTP_REFERER'] ?? '';
    redirect($ref && parse_url($ref, PHP_URL_HOST) === ($_SERVER['HTTP_HOST'] ?? '') ? $ref : $fallback);
}

// ---------------------------------------------------------------- CSRF
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        die('Jeton de sécurité invalide. Rechargez la page et réessayez.');
    }
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

// ---------------------------------------------------------------- Authentification / rôles
function current_user(): ?array
{
    static $u = false;
    if ($u === false) {
        $u = !empty($_SESSION['user_id']) ? row('SELECT * FROM users WHERE id = ? AND actif = 1', [$_SESSION['user_id']]) : null;
    }
    return $u;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) redirect('login.php');
    return $u;
}

function role(): string { return current_user()['role'] ?? ''; }
function is_superadmin(): bool { return role() === 'superadmin'; }
function can_write(): bool { return in_array(role(), ['superadmin', 'rh'], true); }

function require_write(): void
{
    if (!can_write()) {
        flash('danger', 'Action non autorisée : votre profil est en consultation seule.');
        back();
    }
}

function require_superadmin(): void
{
    if (!is_superadmin()) {
        flash('danger', 'Accès réservé au Super administrateur.');
        redirect('dashboard.php');
    }
}

function role_label(string $r): string
{
    return ['superadmin' => 'Super admin', 'rh' => 'Ressources Humaines', 'direction' => 'Direction (consultation)'][$r] ?? $r;
}

// ---------------------------------------------------------------- Journal d'audit
function log_action(string $action, string $cible = '', string $details = ''): void
{
    try {
        q('INSERT INTO journal (user_id, action, cible, details, ip) VALUES (?, ?, ?, ?, ?)',
            [current_user()['id'] ?? null, $action, mb_substr($cible, 0, 150), $details, $_SERVER['REMOTE_ADDR'] ?? 'cli']);
    } catch (Throwable $e) { /* le journal ne doit jamais bloquer l'application */ }
}

// ---------------------------------------------------------------- Fichiers
const EXT_PDF = ['pdf'];
// « Autres documents » : bureautique, tableurs, texte, images, audio/vidéo, archives (exécutables et scripts exclus)
const EXT_AUTRE = ['pdf', 'doc', 'docx', 'odt', 'rtf', 'txt', 'xls', 'xlsx', 'xlsm', 'ods', 'csv', 'ppt', 'pptx', 'odp',
    'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'heic', 'mp3', 'wav', 'm4a', 'mp4', 'zip', 'rar', '7z', 'xml', 'json'];
const EXT_IMAGE = ['jpg', 'jpeg', 'png', 'webp'];
const EXT_FICHE = ['pdf', 'doc', 'docx', 'odt', 'jpg', 'jpeg', 'png'];

/**
 * Enregistre un fichier téléversé dans storage/<subdir>/ et renvoie le chemin relatif.
 * Lève une Exception avec un message clair en cas de problème.
 */
function store_upload(array $file, string $subdir, array $allowedExt): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new Exception('Aucun fichier sélectionné.');
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE)
        throw new Exception('Fichier trop volumineux pour le serveur (vérifier upload_max_filesize dans php.ini).');
    if ($file['error'] !== UPLOAD_ERR_OK) throw new Exception('Erreur de téléversement (code ' . $file['error'] . ').');
    $max = (int)param('upload_max_mo', 20) * 1048576;
    if ($file['size'] > $max) throw new Exception('Fichier trop volumineux (max ' . param('upload_max_mo', 20) . ' Mo).');
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExt, true)) throw new Exception('Format non autorisé (.' . e($ext) . '). Formats acceptés : ' . implode(', ', $allowedExt));
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream';
    if ($ext === 'pdf' && $mime !== 'application/pdf') throw new Exception('Le fichier n\'est pas un PDF valide.');
    $dir = STORAGE_PATH . '/' . $subdir . '/' . date('Y/m');
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) throw new Exception('Impossible de créer le dossier de stockage.');
    $name = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) throw new Exception('Impossible d\'enregistrer le fichier.');
    return [
        'path' => $subdir . '/' . date('Y/m') . '/' . $name,
        'original' => mb_substr(basename($file['name']), 0, 250),
        'size' => (int)$file['size'],
        'mime' => $mime,
    ];
}

function send_stored_file(string $relPath, string $downloadName, bool $inline = true): never
{
    $full = realpath(STORAGE_PATH . '/' . $relPath);
    if (!$full || !str_starts_with($full, realpath(STORAGE_PATH)) || !is_file($full)) {
        http_response_code(404);
        die('Fichier introuvable.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($full) ?: 'application/octet-stream';
    $inlineTypes = ['application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $disp = ($inline && in_array($mime, $inlineTypes, true)) ? 'inline' : 'attachment';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($full));
    header('Content-Disposition: ' . $disp . '; filename="' . str_replace('"', '', $downloadName) . '"');
    header('X-Content-Type-Options: nosniff');
    readfile($full);
    exit;
}

/** Nettoyage HTML minimal pour le contenu des lettres (éditeur riche). */
function sanitize_html(string $html): string
{
    $html = preg_replace('#<(script|style|iframe|object|embed|form|input|button)[^>]*>.*?</\1>#is', '', $html);
    $html = preg_replace('#<(script|iframe|object|embed|form|input|button|link|meta)[^>]*/?>#is', '', $html);
    $html = preg_replace('#\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html);
    $html = preg_replace('#(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2#i', '$1="#"', $html);
    return strip_tags($html, '<p><br><b><strong><i><em><u><ul><ol><li><div><span><h1><h2><h3><h4><table><thead><tbody><tr><td><th><hr><blockquote><font><sup><sub>');
}

/** Lecture d'une date saisie (Y-m-d) ou NULL. */
function in_date(?string $v): ?string
{
    $v = trim((string)$v);
    if ($v === '') return null;
    $d = DateTime::createFromFormat('Y-m-d', $v);
    return ($d && $d->format('Y-m-d') === $v) ? $v : null;
}

function in_str(?string $v, int $max = 255): ?string
{
    $v = trim((string)$v);
    return $v === '' ? null : mb_substr($v, 0, $max);
}

function in_int($v): ?int
{
    return ($v === '' || $v === null) ? null : (int)$v;
}
