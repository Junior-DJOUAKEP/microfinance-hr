<?php
/**
 * Maintenance de l'application (Super admin) :
 * Paramètres système · Sauvegardes (manuelles, planifiées, copie externe, restauration) · Intégrité & nettoyage · Système.
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_superadmin();

$tab = $_GET['tab'] ?? 'sauvegardes';
$action = $_GET['action'] ?? '';
$isWin = DIRECTORY_SEPARATOR === '\\';
$valid = fn($n) => is_string($n) && preg_match('/^sauvegarde_[a-z]+_\d{8}_\d{6}\.zip$/', $n) && is_file(BACKUP_PATH . '/' . $n);

// ======================================================================= Explorateur de dossiers (AJAX)
if ($action === 'browse') {
    header('Content-Type: application/json');
    $path = trim((string)($_GET['path'] ?? ''));
    $out = ['path' => '', 'parent' => null, 'writable' => false, 'dirs' => []];
    if ($path === '') {
        if ($isWin) {
            foreach (range('A', 'Z') as $l) if (@is_dir("$l:\\")) $out['dirs'][] = ['name' => "$l:", 'path' => "$l:\\", 'drive' => true];
        } else {
            foreach (array_unique(array_filter(['/', getenv('HOME') ?: '', '/media', '/mnt'])) as $d) if (@is_dir($d)) $out['dirs'][] = ['name' => $d, 'path' => $d, 'drive' => true];
        }
        echo json_encode($out); exit;
    }
    $real = @realpath($path);
    if (!$real || !@is_dir($real)) { echo json_encode(['error' => 'Dossier introuvable : ' . $path]); exit; }
    $out['path'] = $real;
    $out['writable'] = @is_writable($real);
    $parent = dirname($real);
    $out['parent'] = ($parent === $real) ? '' : $parent;
    $skip = ['$recycle.bin', 'system volume information', 'recovery', 'config.msi', '$windows.~bt', '$winreagent'];
    $items = @scandir($real) ?: [];
    natcasesort($items);
    foreach ($items as $n) {
        if ($n === '.' || $n === '..' || in_array(strtolower($n), $skip, true) || (!$isWin && $n[0] === '.')) continue;
        $full = rtrim($real, '/\\') . DIRECTORY_SEPARATOR . $n;
        if (@is_dir($full)) $out['dirs'][] = ['name' => $n, 'path' => $full];
        if (count($out['dirs']) >= 500) break;
    }
    echo json_encode($out); exit;
}
if ($action === 'mkdir' && is_post()) {
    header('Content-Type: application/json');
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) { echo json_encode(['error' => 'Jeton invalide.']); exit; }
    $base = @realpath((string)($_POST['path'] ?? ''));
    $name = trim(preg_replace('/[\\\\\/:*?"<>|]/', '', (string)($_POST['name'] ?? '')));
    if (!$base || !is_dir($base) || $name === '') { echo json_encode(['error' => 'Nom ou emplacement invalide.']); exit; }
    $new = rtrim($base, '/\\') . DIRECTORY_SEPARATOR . $name;
    echo json_encode(@mkdir($new, 0775) || is_dir($new) ? ['ok' => true, 'path' => $new] : ['error' => 'Impossible de créer le dossier (droits insuffisants ?).']);
    exit;
}

// ======================================================================= Téléchargement d'une sauvegarde
if (isset($_GET['download']) && $valid($_GET['download'])) {
    log_action('SAUVEGARDE_TELECHARGEE', $_GET['download']);
    header('Content-Type: application/zip');
    header('Content-Length: ' . filesize(BACKUP_PATH . '/' . $_GET['download']));
    header('Content-Disposition: attachment; filename="' . $_GET['download'] . '"');
    readfile(BACKUP_PATH . '/' . $_GET['download']);
    exit;
}

/** Fichiers référencés en base (pour l'intégrité). */
function fichiers_references(): array
{
    $refs = [];
    foreach (['SELECT fichier f FROM documents', 'SELECT fichier f FROM fiches_poste WHERE fichier IS NOT NULL', 'SELECT fichier f FROM carriere WHERE fichier IS NOT NULL',
              'SELECT photo f FROM personnel WHERE photo IS NOT NULL', 'SELECT photo f FROM users WHERE photo IS NOT NULL'] as $sql)
        foreach (rows($sql) as $r) if ($r['f']) $refs[str_replace('\\', '/', $r['f'])] = true;
    return $refs;
}
function fichiers_storage(): array
{
    $base = realpath(STORAGE_PATH);
    $out = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS)) as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($base) + 1));
        if ($f->isFile() && !in_array($f->getFilename(), ['.htaccess', '.gitkeep'], true) && !str_starts_with($rel, 'tmp/')) $out[$rel] = $f->getSize();
    }
    return $out;
}
function dir_size(string $d): int
{
    $s = 0;
    if (is_dir($d)) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) $s += $f->getSize();
    return $s;
}

// ======================================================================= Actions POST
if (is_post()) {
    check_csrf();
    @set_time_limit(900);
    $op = $_POST['op'] ?? '';
    try {
        switch ($op) {
            case 'backup':
                $n = backup_create('manuel');
                log_action('SAUVEGARDE', $n);
                flash('success', 'Sauvegarde créée : <b>' . e($n) . '</b>' . (param('backup_dossier_copie') ? ' (copiée dans le dossier de copie)' : '') . '.');
                break;
            case 'delete':
                if ($valid($_POST['name'] ?? '')) { unlink(BACKUP_PATH . '/' . $_POST['name']); log_action('SAUVEGARDE_SUPPRIMEE', $_POST['name']); flash('success', 'Sauvegarde supprimée.'); }
                break;
            case 'restore':
                if (trim($_POST['confirm'] ?? '') !== 'RESTAURER') throw new Exception('Tapez RESTAURER pour confirmer.');
                if (!empty($_FILES['fichier']['name'])) {
                    if ($_FILES['fichier']['error'] !== UPLOAD_ERR_OK) throw new Exception('Échec du téléversement (fichier trop volumineux pour php.ini ?).');
                    $ext = strtolower(pathinfo($_FILES['fichier']['name'], PATHINFO_EXTENSION));
                    if (!in_array($ext, ['zip', 'sql'], true)) throw new Exception('Format accepté : .zip (sauvegarde complète) ou .sql.');
                    $path = $_FILES['fichier']['tmp_name']; $label = $_FILES['fichier']['name'];
                } elseif ($valid($_POST['name'] ?? '')) {
                    $path = BACKUP_PATH . '/' . $_POST['name']; $label = $_POST['name'];
                } else throw new Exception('Choisissez une sauvegarde.');
                $securite = backup_create('avantrestauration');
                backup_restore($path, $label);
                log_action('RESTAURATION', $label, 'Sauvegarde de sécurité préalable : ' . $securite);
                flash('success', 'Restauration terminée depuis <b>' . e($label) . '</b>. L\'état précédent a été sauvegardé (' . e($securite) . ').');
                break;
            case 'planif':
                $freq = array_key_exists($_POST['freq'] ?? '', backup_frequences()) ? $_POST['freq'] : 'DAILY';
                $dates = array_filter(array_map('trim', explode(',', $_POST['dates_cal'] ?? '')), fn($d) => (bool)in_date($d));
                sort($dates);
                $jours = array_values(array_intersect(array_map('strval', (array)($_POST['jours'] ?? [])), ['1', '2', '3', '4', '5', '6', '7']));
                $dir = trim((string)($_POST['dossier'] ?? ''));
                if ($freq === 'WEEKDAYS' && !$jours) throw new Exception('Cochez au moins un jour de la semaine.');
                if ($freq === 'ONCE' && !in_date($_POST['date_unique'] ?? '')) throw new Exception('Choisissez la date de la sauvegarde unique.');
                if ($freq === 'DATES' && !$dates) throw new Exception('Cliquez sur au moins une date dans le calendrier.');
                if ($dir !== '' && (!is_dir($dir) || !is_writable($dir))) throw new Exception('Le dossier de copie est introuvable ou protégé en écriture : ' . e($dir));
                set_param('backup_auto', !empty($_POST['actif']) ? '1' : '0');
                set_param('backup_freq', $freq);
                set_param('backup_heure', preg_match('/^\d{2}:\d{2}$/', $_POST['heure'] ?? '') ? $_POST['heure'] : '10:00');
                set_param('backup_debut', in_date($_POST['debut'] ?? '') ?: date('Y-m-d'));
                set_param('backup_jours_semaine', implode(',', $jours ?: ['1', '2', '3', '4', '5']));
                set_param('backup_jour_mois', max(1, min(31, (int)($_POST['jour_mois'] ?? 1))));
                set_param('backup_heures_intervalle', max(1, min(24, (int)($_POST['intervalle'] ?? 6))));
                set_param('backup_date_unique', in_date($_POST['date_unique'] ?? '') ?: '');
                set_param('backup_dates_cal', implode(',', $dates));
                set_param('backup_auto_garder', max(1, (int)($_POST['garder'] ?? 7)));
                set_param('backup_dossier_copie', $dir);
                // Repartir de maintenant : seules les occurrences futures déclenchent une sauvegarde
                set_param('backup_dernier_auto', date('Y-m-d H:i:s'));
                log_action('PLANIFICATION_SAUVEGARDE', backup_frequences()[$freq][0]);
                flash('success', 'Planification enregistrée.');
                break;
            case 'purge_orphelins':
                $refs = fichiers_references(); $n = 0;
                foreach (fichiers_storage() as $rel => $s) if (!isset($refs[$rel]) && @unlink(STORAGE_PATH . '/' . $rel)) $n++;
                log_action('NETTOYAGE_ORPHELINS', "$n fichier(s)");
                flash('success', "$n fichier(s) orphelin(s) supprimé(s).");
                break;
            case 'purge_tmp':
                $n = 0;
                foreach (glob(STORAGE_PATH . '/tmp/*') ?: [] as $f) if (is_file($f) && basename($f) !== '.gitkeep' && @unlink($f)) $n++;
                flash('success', "$n fichier(s) temporaire(s) supprimé(s).");
                break;
            case 'optimiser':
                foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) db()->query("OPTIMIZE TABLE `$t`")->fetchAll();
                log_action('OPTIMISATION_BASE', 'Toutes les tables');
                flash('success', 'Base de données optimisée.');
                break;
            case 'purge_journal':
                $m = max(1, (int)($_POST['mois'] ?? 12));
                $n = q('DELETE FROM journal WHERE created_at < DATE_SUB(NOW(), INTERVAL ? MONTH)', [$m])->rowCount();
                log_action('PURGE_JOURNAL', "> $m mois", "$n ligne(s)");
                flash('success', "$n entrée(s) du journal supprimée(s).");
                break;
        }
    } catch (Throwable $ex) {
        flash('danger', 'Erreur : ' . $ex->getMessage());
    }
    redirect('maintenance.php?tab=' . urlencode($tab) . (isset($_GET['sub']) ? '&sub=' . urlencode($_GET['sub']) : ''));
}

$pageTitle = 'Maintenance';
$active = 'maintenance';
require __DIR__ . '/includes/header.php';
$tabs = ['parametres' => ['Paramètres', 'bi-sliders'], 'sauvegardes' => ['Sauvegardes', 'bi-database-down'], 'integrite' => ['Intégrité & nettoyage', 'bi-shield-check'], 'systeme' => ['Système', 'bi-cpu']];
?>
<div class="page-head"><h1><i class="bi bi-tools me-2" style="color:var(--brand)"></i>Maintenance de l'application</h1></div>
<ul class="nav nav-tabs mb-3">
  <?php foreach ($tabs as $k => [$l, $ic]): ?><li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="?tab=<?= $k ?>"><i class="bi <?= $ic ?> me-1"></i><?= $l ?></a></li><?php endforeach; ?>
</ul>

<?php if ($tab === 'parametres'):
    $subs = ['entreprise' => ['Entreprise', 'bi-bank2'], 'conges' => ['Congés & jours fériés', 'bi-calendar-heart'], 'systeme' => ['Retraite, alertes & fichiers', 'bi-gear']];
    $sub = isset($subs[$_GET['sub'] ?? '']) ? $_GET['sub'] : 'entreprise';
    $f = fn($s, $op) => '<input type="hidden" name="csrf" value="' . csrf_token() . '"><input type="hidden" name="op" value="' . $op . '">';
    $act = fn($extra = '') => 'parametres.php?tab=' . $sub . '&retour=maintenance' . $extra; ?>
  <div class="d-flex gap-2 mb-3 flex-wrap"><?php foreach ($subs as $k => [$l, $ic]): ?><a href="?tab=parametres&sub=<?= $k ?>" class="btn btn-sm <?= $sub === $k ? 'btn-brand' : 'btn-light' ?>"><i class="bi <?= $ic ?> me-1"></i><?= $l ?></a><?php endforeach; ?></div>
  <?php include __DIR__ . '/includes/params_sa.php'; ?>

<?php elseif ($tab === 'sauvegardes'):
    $list = backup_list();
    $prochaines = backup_prochaines(5);
    $st = explode('|', (string)param('backup_dernier_statut', ''), 3);
    $cp = explode('|', (string)param('backup_copie_statut', ''), 3);
    $dir = (string)param('backup_dossier_copie', '');
    $dirOk = $dir !== '' && is_dir($dir) && is_writable($dir);
    $freq = param('backup_freq', 'DAILY');
    $joursNoms = ['1' => 'Lun', '2' => 'Mar', '3' => 'Mer', '4' => 'Jeu', '5' => 'Ven', '6' => 'Sam', '7' => 'Dim'];
    $planTxt = param('backup_auto', '1') !== '1' ? 'Désactivée' : match ($freq) {
        'DAILY' => 'Chaque jour à ' . param('backup_heure'),
        'WEEKDAYS' => 'Chaque ' . implode(', ', array_map(fn($j) => $joursNoms[$j] ?? $j, explode(',', (string)param('backup_jours_semaine')))) . ' à ' . param('backup_heure'),
        'MONTHLY' => 'Le ' . param('backup_jour_mois') . ' de chaque mois à ' . param('backup_heure'),
        'HOURS' => 'Toutes les ' . param('backup_heures_intervalle') . ' heures (à partir de ' . param('backup_heure') . ')',
        'ONCE' => 'Une fois, le ' . fdate(param('backup_date_unique')) . ' à ' . param('backup_heure'),
        'DATES' => count(array_filter(explode(',', (string)param('backup_dates_cal')))) . ' date(s) choisie(s) à ' . param('backup_heure'),
        default => '—' }; ?>
  <div class="row g-3 mb-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-database-down me-1"></i>Sauvegarde manuelle complète</div>
      <div class="card-body d-flex flex-column justify-content-center">
        <div class="d-flex gap-4 mb-3 small-muted"><span><b class="text-dark"><?= (int)val('SELECT COUNT(*) FROM personnel') ?></b> fiches</span><span><b class="text-dark"><?= (int)val('SELECT COUNT(*) FROM documents') ?></b> documents</span><span><b class="text-dark"><?= human_size(dir_size(STORAGE_PATH)) ?></b> de fichiers</span></div>
        <form method="post" action="?tab=sauvegardes"><?= csrf_field() ?><input type="hidden" name="op" value="backup"><button class="btn btn-brand"><i class="bi bi-database-down me-1"></i>Sauvegarder maintenant</button></form>
      </div></div></div>
    <div class="col-lg-6"><div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-activity me-1"></i>État de la sauvegarde automatique</span><a href="?tab=sauvegardes" class="btn btn-sm btn-light"><i class="bi bi-arrow-clockwise"></i> Actualiser</a></div>
      <div class="card-body small">
        <div class="row g-2">
          <div class="col-12"><div class="small-muted">Planification</div><b><?= e($planTxt) ?></b></div>
          <div class="col-6"><div class="small-muted">Dernière sauvegarde auto</div><b><?= ($st[1] ?? '') ? fdate($st[1], true) : '—' ?></b>
            <?php if (($st[0] ?? '') === 'OK'): ?><span class="badge ic-green">Réussie</span><?php elseif (($st[0] ?? '') === 'ECHEC'): ?><span class="badge ic-red" title="<?= e($st[2] ?? '') ?>">Échec</span><?php endif; ?></div>
          <div class="col-6"><div class="small-muted">Prochaine sauvegarde</div><b><?= $prochaines ? date('d/m/Y H:i', $prochaines[0]) : '—' ?></b></div>
          <div class="col-12"><div class="small-muted">Dossier de copie</div>
            <?php if ($dir === ''): ?><span class="text-muted">Non configuré</span><?php else: ?><code class="text-dark"><?= e($dir) ?></code> <span class="badge <?= $dirOk ? 'ic-green' : 'ic-red' ?>"><?= $dirOk ? 'Accessible' : 'Inaccessible' ?></span><?php endif; ?>
            <?php if (($cp[1] ?? '') && $dir !== ''): ?><div class="small-muted mt-1">Dernière copie : <?= fdate($cp[1], true) ?> — <?= ($cp[0] ?? '') === 'OK' ? 'réussie' : '<span class="text-danger">' . e($cp[2] ?? 'échec') . '</span>' ?></div><?php endif; ?></div>
        </div>
      </div></div></div>
  </div>

  <!-- Planification -->
  <form method="post" action="?tab=sauvegardes" id="fPlan" class="card mb-3"><?= csrf_field() ?><input type="hidden" name="op" value="planif">
    <div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-calendar2-check me-1"></i>Planifier la sauvegarde automatique</span>
      <div class="form-check form-switch mb-0"><input class="form-check-input" type="checkbox" name="actif" value="1" id="pActif" <?= param('backup_auto', '1') === '1' ? 'checked' : '' ?>><label class="form-check-label small fw-normal" for="pActif">Activer</label></div></div>
    <div class="card-body"><div class="row g-4">
      <div class="col-lg-7">
        <label class="form-label small fw-semibold">Fréquence</label>
        <div class="row g-2 mb-3">
          <?php foreach (backup_frequences() as $k => [$l, $ic]): ?>
          <div class="col-sm-6"><input type="radio" class="btn-check" name="freq" id="fq<?= $k ?>" value="<?= $k ?>" <?= $freq === $k ? 'checked' : '' ?>><label class="btn btn-outline-primary w-100 text-start" for="fq<?= $k ?>"><i class="bi <?= $ic ?> me-2"></i><?= $l ?></label></div>
          <?php endforeach; ?>
        </div>
        <div class="row g-3">
          <div class="col-sm-6"><label class="form-label small">Heure</label><input type="time" name="heure" class="form-control pl" value="<?= e(param('backup_heure', '10:00')) ?>"></div>
          <div class="col-sm-6"><label class="form-label small">À partir du</label><input type="date" name="debut" class="form-control pl" value="<?= e(param('backup_debut', date('Y-m-d'))) ?>"></div>
          <div class="col-12 opt opt-WEEKDAYS"><label class="form-label small">Jours de la semaine</label><div class="d-flex flex-wrap gap-2">
            <?php $js = explode(',', (string)param('backup_jours_semaine', '1,2,3,4,5')); foreach ($joursNoms as $n => $l): ?><input type="checkbox" class="btn-check pl" name="jours[]" id="j<?= $n ?>" value="<?= $n ?>" <?= in_array((string)$n, $js, true) ? 'checked' : '' ?>><label class="btn btn-sm btn-outline-primary" for="j<?= $n ?>"><?= $l ?></label><?php endforeach; ?></div></div>
          <div class="col-sm-6 opt opt-MONTHLY"><label class="form-label small">Jour du mois</label><input type="number" min="1" max="31" name="jour_mois" class="form-control pl" value="<?= e(param('backup_jour_mois', 1)) ?>"><div class="form-text">31 = dernier jour du mois.</div></div>
          <div class="col-sm-6 opt opt-HOURS"><label class="form-label small">Toutes les (heures)</label><input type="number" min="1" max="24" name="intervalle" class="form-control pl" value="<?= e(param('backup_heures_intervalle', 6)) ?>"></div>
          <div class="col-sm-6 opt opt-ONCE"><label class="form-label small">Date</label><input type="date" name="date_unique" class="form-control pl" value="<?= e(param('backup_date_unique')) ?>"></div>
          <div class="col-12 opt opt-DATES"><div class="alert alert-light border small mb-0 py-2"><i class="bi bi-hand-index me-1"></i>Cliquez sur les jours du calendrier pour les ajouter ou les retirer · <span id="nbDates">0</span> date(s)</div><input type="hidden" name="dates_cal" id="datesCal" value="<?= e(param('backup_dates_cal')) ?>"></div>
          <div class="col-sm-6"><label class="form-label small">Sauvegardes auto conservées</label><input type="number" min="1" name="garder" class="form-control" value="<?= e(param('backup_auto_garder', 7)) ?>"></div>
          <div class="col-12"><label class="form-label small">Dossier de copie (clé USB, disque externe…)</label>
            <div class="input-group"><input name="dossier" id="dossier" class="form-control" value="<?= e($dir) ?>" placeholder="<?= $isWin ? 'E:\Sauvegardes MFH' : '/media/usb/sauvegardes' ?>">
              <button type="button" class="btn btn-outline-secondary" onclick="ouvrirExplorateur()"><i class="bi bi-folder2-open me-1"></i>Parcourir…</button>
              <button type="button" class="btn btn-outline-secondary" title="Vider" onclick="document.getElementById('dossier').value=''"><i class="bi bi-x-lg"></i></button></div></div>
        </div>
      </div>
      <div class="col-lg-5">
        <div class="border rounded-3 overflow-hidden">
          <div class="cal-head" style="border-radius:0"><a href="#" onclick="calNav(-1);return false"><i class="bi bi-chevron-left"></i></a><b id="calTitre"></b><a href="#" onclick="calNav(1);return false"><i class="bi bi-chevron-right"></i></a></div>
          <div class="p-2"><table class="cal" id="calPlan"></table>
            <div class="d-flex gap-3 justify-content-center small-muted mt-1"><span><i class="bi bi-database-fill-down" style="color:var(--brand)"></i> Sauvegarde prévue</span><span><span class="d-inline-block rounded-circle" style="width:9px;height:9px;border:2px solid var(--red)"></span> Aujourd'hui</span></div></div>
        </div>
        <div class="rounded-3 p-3 mt-3 small" style="background:var(--brand-light)"><b>Prochaines sauvegardes</b><ol class="mb-0 mt-1 ps-3" id="prochaines"></ol></div>
      </div>
    </div></div>
    <div class="card-footer bg-white text-end"><button class="btn btn-brand"><i class="bi bi-check2 me-1"></i>Enregistrer la planification</button></div>
  </form>

  <!-- Restauration depuis l'ordinateur -->
  <form method="post" action="?tab=sauvegardes" enctype="multipart/form-data" class="card mb-3" data-confirm="Confirmer la restauration ? Toutes les données actuelles seront remplacées."><?= csrf_field() ?><input type="hidden" name="op" value="restore">
    <div class="card-header"><i class="bi bi-upload me-1"></i>Restaurer depuis un fichier de votre ordinateur</div>
    <div class="card-body">
      <label class="d-block border border-2 rounded-3 text-center p-4 cursor-pointer" style="border-style:dashed!important;border-color:#c9cde3!important;background:#fafbff" id="drop">
        <i class="bi bi-file-earmark-zip fs-2" style="color:var(--brand)"></i><div class="fw-semibold" id="dropTxt">Sauvegarde complète .zip (ou fichier .sql)</div><div class="small-muted">Cliquez ou glissez le fichier ici</div>
        <input type="file" name="fichier" id="fRest" accept=".zip,.sql" hidden required>
      </label>
      <div class="row g-2 mt-2 align-items-center"><div class="col-md-5"><input name="confirm" class="form-control" placeholder="Tapez RESTAURER pour confirmer" autocomplete="off" required></div>
        <div class="col-md-7 text-end"><button class="btn btn-danger"><i class="bi bi-arrow-counterclockwise me-1"></i>Restaurer</button></div></div>
    </div>
  </form>

  <!-- Sauvegardes disponibles -->
  <div class="card"><div class="card-header d-flex justify-content-between"><span><i class="bi bi-archive me-1"></i>Sauvegardes disponibles</span><span class="small-muted fw-normal"><?= count($list) ?> fichier(s) · <?= human_size(array_sum(array_column($list, 'size'))) ?></span></div>
    <div class="table-responsive"><table class="table table-hover mb-0"><thead><tr><th>Fichier</th><th>Date</th><th>Taille</th><th class="text-end">Actions</th></tr></thead><tbody>
      <?php if (!$list): ?><tr><td colspan="4" class="text-center text-muted py-4">Aucune sauvegarde.</td></tr><?php endif; ?>
      <?php foreach ($list as $b): [$tl, $tc] = backup_type_label($b['type']); ?><tr>
        <td><i class="bi bi-file-earmark-zip me-1 text-muted"></i><span class="small"><?= e($b['name']) ?></span> <span class="badge ic-<?= $tc === 'success' ? 'green' : ($tc === 'warning' ? 'orange' : 'blue') ?>"><?= $tl ?></span></td>
        <td class="text-nowrap"><?= date('d/m/Y H:i', $b['date']) ?></td><td class="text-nowrap"><?= human_size($b['size']) ?></td>
        <td class="text-end text-nowrap">
          <a href="?download=<?= urlencode($b['name']) ?>" class="btn btn-sm btn-light"><i class="bi bi-download me-1"></i>Télécharger</a>
          <button type="button" class="btn btn-sm btn-light" onclick="restaurer('<?= e($b['name']) ?>')"><i class="bi bi-arrow-counterclockwise me-1"></i>Restaurer</button>
          <form method="post" action="?tab=sauvegardes" class="d-inline" data-confirm="Supprimer cette sauvegarde ?"><?= csrf_field() ?><input type="hidden" name="op" value="delete"><input type="hidden" name="name" value="<?= e($b['name']) ?>"><button class="btn btn-sm btn-danger"><i class="bi bi-trash"></i></button></form>
        </td></tr><?php endforeach; ?>
    </tbody></table></div></div>

  <!-- Modal restauration d'une sauvegarde du serveur -->
  <div class="modal fade" id="mRest" tabindex="-1"><div class="modal-dialog"><form method="post" action="?tab=sauvegardes" class="modal-content"><?= csrf_field() ?><input type="hidden" name="op" value="restore"><input type="hidden" name="name" id="rName">
    <div class="modal-header"><h5 class="modal-title text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Restaurer une sauvegarde</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body"><p class="mb-2">Fichier : <b id="rLabel"></b></p><p class="small text-danger">Toutes les données actuelles seront remplacées. L'état actuel sera sauvegardé automatiquement avant.</p>
      <input name="confirm" class="form-control" placeholder="Tapez RESTAURER pour confirmer" autocomplete="off" required></div>
    <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button><button class="btn btn-danger">Restaurer</button></div>
  </form></div></div>

  <!-- Modal explorateur de dossiers -->
  <div class="modal fade" id="mDir" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title"><i class="bi bi-folder2-open me-1"></i>Choisir le dossier de copie</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
    <div class="modal-body p-0">
      <div class="d-flex gap-2 align-items-center p-2 border-bottom bg-light"><button type="button" class="btn btn-sm btn-light" id="dirUp" title="Dossier parent"><i class="bi bi-arrow-up"></i></button><button type="button" class="btn btn-sm btn-light" onclick="browse('')" title="Disques"><i class="bi bi-hdd-stack"></i></button><code class="flex-grow-1 text-truncate" id="dirPath">Disques</code><span id="dirW" class="badge"></span></div>
      <div id="dirErr" class="alert alert-danger m-2 py-2 d-none"></div>
      <div class="list-group list-group-flush" id="dirList" style="min-height:300px"></div>
    </div>
    <div class="modal-footer justify-content-between">
      <div class="input-group input-group-sm" style="max-width:300px"><input id="newDir" class="form-control" placeholder="Nouveau dossier"><button type="button" class="btn btn-outline-secondary" onclick="creerDossier()"><i class="bi bi-folder-plus"></i></button></div>
      <div><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button> <button type="button" class="btn btn-brand" id="dirChoose" disabled onclick="choisirDossier()">Choisir ce dossier</button></div>
    </div>
  </div></div></div>

<?php
  $jsCfg = json_encode(['csrf' => csrf_token(), 'today' => date('Y-m-d'), 'now' => date('Y-m-d\TH:i:s')]);
  $extraJs = <<<JS
<script>
const CFG = $jsCfg;
const F = document.getElementById('fPlan');
const MOIS = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
let calY = parseInt(CFG.today.slice(0,4)), calM = parseInt(CFG.today.slice(5,7)) - 1;
const pad = n => String(n).padStart(2,'0');
const ds = d => d.getFullYear() + '-' + pad(d.getMonth()+1) + '-' + pad(d.getDate());
function freq(){ return F.querySelector('input[name=freq]:checked').value; }
function datesSel(){ return document.getElementById('datesCal').value.split(',').filter(Boolean); }
function jourPrevu(s){
  const debut = F.debut.value || '2000-01-01'; if (s < debut) return false;
  const d = new Date(s + 'T00:00:00'), f = freq();
  if (f === 'DAILY' || f === 'HOURS') return true;
  if (f === 'WEEKDAYS') { const n = d.getDay() || 7; return [...F.querySelectorAll('input[name="jours[]"]:checked')].map(x => x.value).includes(String(n)); }
  if (f === 'MONTHLY') { const j = parseInt(F.jour_mois.value || 1), t = new Date(d.getFullYear(), d.getMonth()+1, 0).getDate(); return d.getDate() === Math.min(j, t); }
  if (f === 'ONCE') return s === F.date_unique.value;
  if (f === 'DATES') return datesSel().includes(s);
  return false;
}
function prochaines(){
  const out = [], now = new Date(CFG.now), [h, m] = (F.heure.value || '10:00').split(':').map(Number);
  if (!document.getElementById('pActif').checked) return out;
  if (freq() === 'HOURS') {
    const step = Math.max(1, parseInt(F.intervalle.value || 6)) * 3600000;
    let t = new Date((F.debut.value || CFG.today) + 'T' + pad(h) + ':' + pad(m) + ':00').getTime();
    if (t <= now.getTime()) t += Math.ceil((now.getTime() - t + 1) / step) * step;
    for (let i = 0; i < 5; i++) out.push(new Date(t + i * step));
    return out;
  }
  const d = new Date(now); d.setHours(0,0,0,0);
  for (let i = 0; i < 800 && out.length < 5; i++, d.setDate(d.getDate()+1)) {
    const t = new Date(d); t.setHours(h, m, 0, 0);
    if (t > now && jourPrevu(ds(d))) out.push(t);
  }
  return out;
}
function rendu(){
  document.querySelectorAll('#fPlan .opt').forEach(el => el.style.display = el.classList.contains('opt-' + freq()) ? '' : 'none');
  document.getElementById('nbDates').textContent = datesSel().length;
  document.getElementById('calTitre').textContent = MOIS[calM] + ' ' + calY;
  const first = new Date(calY, calM, 1), start = new Date(first); start.setDate(1 - ((first.getDay() || 7) - 1));
  let h = '<thead><tr>' + ['L','M','M','J','V','S','D'].map(j => '<th>' + j + '</th>').join('') + '</tr></thead><tbody>';
  const actif = document.getElementById('pActif').checked;
  const nbSem = Math.ceil(((first.getDay() || 7) - 1 + new Date(calY, calM + 1, 0).getDate()) / 7);
  for (let w = 0; w < nbSem; w++) {
    h += '<tr>';
    for (let i = 0; i < 7; i++) {
      const d = new Date(start); d.setDate(start.getDate() + w*7 + i); const s = ds(d), out = d.getMonth() !== calM;
      const prevu = actif && !out && jourPrevu(s);
      h += '<td class="' + (out ? 'out' : '') + '" data-d="' + s + '"><span class="pc ' + (prevu ? 'prevu ' : '') + (s === CFG.today ? 'auj' : '') + '">' + d.getDate() + (prevu ? '<i class="bi bi-database-fill-down"></i>' : '') + '</span></td>';
    }
    h += '</tr>';
  }
  document.getElementById('calPlan').innerHTML = h + '</tbody>';
  const jours = ['dim.','lun.','mar.','mer.','jeu.','ven.','sam.'];
  const p = prochaines();
  document.getElementById('prochaines').innerHTML = p.length ? p.map(t => '<li>' + jours[t.getDay()] + ' ' + pad(t.getDate()) + '/' + pad(t.getMonth()+1) + '/' + t.getFullYear() + ' à ' + pad(t.getHours()) + ':' + pad(t.getMinutes()) + '</li>').join('') : '<li class="text-muted">Aucune sauvegarde prévue</li>';
}
function calNav(n){ calM += n; if (calM < 0) { calM = 11; calY--; } if (calM > 11) { calM = 0; calY++; } rendu(); }
document.getElementById('calPlan').addEventListener('click', e => {
  const td = e.target.closest('td[data-d]'); if (!td || freq() !== 'DATES' || td.classList.contains('out')) return;
  let s = datesSel(); const d = td.dataset.d; s = s.includes(d) ? s.filter(x => x !== d) : s.concat(d).sort();
  document.getElementById('datesCal').value = s.join(','); rendu();
});
F.addEventListener('change', rendu); F.addEventListener('input', rendu); rendu();

// Restauration
function restaurer(n){ document.getElementById('rName').value = n; document.getElementById('rLabel').textContent = n; new bootstrap.Modal('#mRest').show(); }
const drop = document.getElementById('drop'), fr = document.getElementById('fRest');
fr.addEventListener('change', () => document.getElementById('dropTxt').textContent = fr.files[0] ? fr.files[0].name : 'Sauvegarde complète .zip (ou fichier .sql)');
['dragover','dragenter'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.style.background = '#eceefa'; }));
['dragleave','drop'].forEach(ev => drop.addEventListener(ev, e => { e.preventDefault(); drop.style.background = '#fafbff'; }));
drop.addEventListener('drop', e => { if (e.dataTransfer.files.length) { fr.files = e.dataTransfer.files; fr.dispatchEvent(new Event('change')); } });

// Explorateur de dossiers du serveur
let curDir = '';
function ouvrirExplorateur(){ new bootstrap.Modal('#mDir').show(); browse(document.getElementById('dossier').value || ''); }
function browse(p){
  fetch('maintenance.php?action=browse&path=' + encodeURIComponent(p)).then(r => r.json()).then(j => {
    const err = document.getElementById('dirErr');
    if (j.error) { err.textContent = j.error; err.classList.remove('d-none'); if (p) browse(''); return; }
    err.classList.add('d-none'); curDir = j.path;
    document.getElementById('dirPath').textContent = j.path || 'Disques et emplacements';
    const w = document.getElementById('dirW'); w.className = 'badge ' + (j.path ? (j.writable ? 'ic-green' : 'ic-red') : ''); w.textContent = j.path ? (j.writable ? 'Accessible en écriture' : 'Lecture seule') : '';
    document.getElementById('dirChoose').disabled = !(j.path && j.writable);
    const up = document.getElementById('dirUp'); up.disabled = j.parent === null; up.onclick = () => browse(j.parent || '');
    const L = document.getElementById('dirList'); L.innerHTML = '';
    if (!j.dirs.length) L.innerHTML = '<div class="text-center text-muted py-5">Aucun sous-dossier</div>';
    j.dirs.forEach(d => { const a = document.createElement('a'); a.href = '#'; a.className = 'list-group-item list-group-item-action';
      a.innerHTML = '<i class="bi ' + (d.drive ? 'bi-hdd' : 'bi-folder-fill text-warning') + ' me-2"></i>'; a.appendChild(document.createTextNode(d.name));
      a.onclick = ev => { ev.preventDefault(); browse(d.path); }; L.appendChild(a); });
  });
}
function choisirDossier(){ document.getElementById('dossier').value = curDir; bootstrap.Modal.getInstance('#mDir').hide(); }
function creerDossier(){
  const n = document.getElementById('newDir').value.trim(); if (!n || !curDir) return;
  const fd = new FormData(); fd.append('csrf', CFG.csrf); fd.append('path', curDir); fd.append('name', n);
  fetch('maintenance.php?action=mkdir', {method:'POST', body: fd}).then(r => r.json()).then(j => { if (j.error) alert(j.error); else { document.getElementById('newDir').value = ''; browse(j.path); } });
}
</script>
JS;
?>

<?php elseif ($tab === 'integrite'):
    $check = isset($_GET['verifier']);
    if ($check) {
        $refs = fichiers_references();
        $files = fichiers_storage();
        $manquants = [];
        foreach (rows('SELECT d.id, d.libelle, d.nom_original, d.fichier, p.id pid, p.nom, p.prenoms FROM documents d JOIN personnel p ON p.id=d.personnel_id') as $d)
            if (!isset($files[str_replace('\\', '/', $d['fichier'])])) $manquants[] = $d;
        $orphelins = array_diff_key($files, $refs);
        $sansDoc = (int)val('SELECT COUNT(*) FROM personnel p WHERE p.actif=1 AND p.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM documents d WHERE d.personnel_id=p.id AND d.deleted_at IS NULL)');
        $sansNaiss = (int)val('SELECT COUNT(*) FROM personnel WHERE actif=1 AND deleted_at IS NULL AND date_naissance IS NULL');
        $sansPoste = (int)val('SELECT COUNT(*) FROM personnel WHERE actif=1 AND deleted_at IS NULL AND poste_id IS NULL');
    }
    $tmpN = count(array_filter(glob(STORAGE_PATH . '/tmp/*') ?: [], fn($f) => is_file($f) && basename($f) !== '.gitkeep'));
    $jN = (int)val('SELECT COUNT(*) FROM journal'); ?>
  <div class="row g-3">
    <div class="col-lg-7"><div class="card h-100"><div class="card-header d-flex justify-content-between align-items-center"><span><i class="bi bi-shield-check me-1"></i>Vérification de l'intégrité</span><a href="?tab=integrite&verifier=1" class="btn btn-sm btn-brand"><i class="bi bi-play-fill me-1"></i>Lancer la vérification</a></div>
      <div class="card-body">
      <?php if (!$check): ?><p class="text-muted mb-0">Cliquez sur « Lancer la vérification ».</p><?php else: ?>
        <ul class="list-group mb-3">
          <li class="list-group-item d-flex justify-content-between"><span><i class="bi bi-file-earmark-x me-1"></i>Documents dont le fichier est introuvable</span><span class="badge <?= $manquants ? 'ic-red' : 'ic-green' ?>"><?= count($manquants) ?></span></li>
          <li class="list-group-item d-flex justify-content-between"><span><i class="bi bi-file-earmark-minus me-1"></i>Fichiers orphelins (non rattachés) · <?= human_size(array_sum($orphelins)) ?></span><span class="badge <?= $orphelins ? 'ic-orange' : 'ic-green' ?>"><?= count($orphelins) ?></span></li>
          <li class="list-group-item d-flex justify-content-between"><span><i class="bi bi-folder me-1"></i>Agents actifs sans aucun document archivé</span><span class="badge <?= $sansDoc ? 'ic-orange' : 'ic-green' ?>"><?= $sansDoc ?></span></li>
          <li class="list-group-item d-flex justify-content-between"><span><i class="bi bi-calendar-x me-1"></i>Agents actifs sans date de naissance</span><span class="badge <?= $sansNaiss ? 'ic-orange' : 'ic-green' ?>"><?= $sansNaiss ?></span></li>
          <li class="list-group-item d-flex justify-content-between"><span><i class="bi bi-briefcase me-1"></i>Agents actifs sans poste</span><span class="badge <?= $sansPoste ? 'ic-orange' : 'ic-green' ?>"><?= $sansPoste ?></span></li>
        </ul>
        <?php if ($manquants): ?><h6 class="small fw-semibold">Fichiers introuvables</h6><ul class="small"><?php foreach ($manquants as $d): ?><li><a href="personnel_view.php?id=<?= $d['pid'] ?>#documents"><?= e(nom_complet($d)) ?></a> — <?= e($d['libelle']) ?> (<?= e($d['nom_original']) ?>)</li><?php endforeach; ?></ul><?php endif; ?>
        <?php if ($orphelins): ?><form method="post" action="?tab=integrite" data-confirm="Supprimer définitivement les <?= count($orphelins) ?> fichier(s) orphelin(s) ?"><?= csrf_field() ?><input type="hidden" name="op" value="purge_orphelins"><button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1"></i>Supprimer les fichiers orphelins</button></form><?php endif; ?>
      <?php endif; ?>
      </div></div></div>
    <div class="col-lg-5">
      <div class="card mb-3"><div class="card-header"><i class="bi bi-brush me-1"></i>Nettoyage</div><ul class="list-group list-group-flush">
        <li class="list-group-item d-flex justify-content-between align-items-center"><span>Fichiers temporaires <span class="badge text-bg-light"><?= $tmpN ?></span></span><form method="post" action="?tab=integrite"><?= csrf_field() ?><input type="hidden" name="op" value="purge_tmp"><button class="btn btn-sm btn-light">Vider</button></form></li>
        <li class="list-group-item d-flex justify-content-between align-items-center"><span>Optimiser la base de données</span><form method="post" action="?tab=integrite"><?= csrf_field() ?><input type="hidden" name="op" value="optimiser"><button class="btn btn-sm btn-light">Optimiser</button></form></li>
        <li class="list-group-item"><div class="d-flex justify-content-between align-items-center"><span>Journal d'audit <span class="badge text-bg-light"><?= $jN ?> entrées</span></span></div>
          <form method="post" action="?tab=integrite" class="d-flex gap-2 mt-2" data-confirm="Supprimer les anciennes entrées du journal ?"><?= csrf_field() ?><input type="hidden" name="op" value="purge_journal">
            <select name="mois" class="form-select form-select-sm"><?php foreach ([3, 6, 12, 24, 36] as $m): ?><option value="<?= $m ?>" <?= $m === 12 ? 'selected' : '' ?>>Plus de <?= $m ?> mois</option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-danger text-nowrap">Purger</button></form></li>
      </ul></div>
    </div>
  </div>

<?php else: /* Système */
    $ext = ['pdo_mysql' => 'Base de données', 'zip' => 'Sauvegardes', 'fileinfo' => 'Contrôle des fichiers', 'mbstring' => 'Textes accentués', 'gd' => 'Images', 'dom' => 'Import ODS', 'json' => 'Échanges'];
    $dbSize = (int)val('SELECT COALESCE(SUM(data_length+index_length),0) FROM information_schema.tables WHERE table_schema = DATABASE()');
    $free = @disk_free_space(STORAGE_PATH); $total = @disk_total_space(STORAGE_PATH);
    $rowsInfo = [
        'Application' => APP_NAME . ' v' . APP_VERSION . ' (base v' . param('db_version', '1') . ')',
        'PHP' => PHP_VERSION . ' (' . PHP_OS_FAMILY . ')',
        'Serveur web' => $_SERVER['SERVER_SOFTWARE'] ?? '—',
        'MySQL / MariaDB' => (string)val('SELECT VERSION()'),
        'Base de données' => DB_NAME . ' · ' . human_size($dbSize),
        'Dossier d\'installation' => __DIR__,
        'Fuseau horaire' => date_default_timezone_get() . ' · ' . date('d/m/Y H:i'),
    ];
    $limits = ['upload_max_filesize' => 'Taille max d\'un fichier envoyé', 'post_max_size' => 'Taille max d\'un envoi', 'memory_limit' => 'Mémoire', 'max_execution_time' => 'Durée max d\'exécution (s)']; ?>
  <div class="row g-3">
    <div class="col-lg-6"><div class="card h-100"><div class="card-header"><i class="bi bi-info-circle me-1"></i>Informations</div><table class="table mb-0">
      <?php foreach ($rowsInfo as $k => $v): ?><tr><td class="small-muted" style="width:40%"><?= e($k) ?></td><td class="fw-semibold small"><?= e($v) ?></td></tr><?php endforeach; ?></table></div></div>
    <div class="col-lg-6">
      <div class="card mb-3"><div class="card-header"><i class="bi bi-hdd me-1"></i>Stockage</div><div class="card-body small">
        <?php if ($free && $total): $pct = round(($total - $free) / $total * 100); ?>
        <div class="d-flex justify-content-between"><span>Disque du serveur</span><span><?= human_size((int)$free) ?> libres sur <?= human_size((int)$total) ?></span></div>
        <div class="progress my-2" style="height:8px"><div class="progress-bar <?= $pct > 90 ? 'bg-danger' : '' ?>" style="width:<?= $pct ?>%;background:var(--brand)"></div></div><?php endif; ?>
        <div class="d-flex justify-content-between"><span>Documents archivés</span><b><?= human_size(dir_size(STORAGE_PATH)) ?></b></div>
        <div class="d-flex justify-content-between"><span>Sauvegardes</span><b><?= human_size(dir_size(BACKUP_PATH)) ?></b></div>
        <div class="d-flex justify-content-between"><span>Base de données</span><b><?= human_size($dbSize) ?></b></div>
      </div></div>
      <div class="card mb-3"><div class="card-header"><i class="bi bi-puzzle me-1"></i>Extensions PHP</div><ul class="list-group list-group-flush">
        <?php foreach ($ext as $x => $l): $ok = extension_loaded($x); ?><li class="list-group-item d-flex justify-content-between small"><span><code><?= $x ?></code> · <?= $l ?></span><span class="badge <?= $ok ? 'ic-green' : 'ic-red' ?>"><?= $ok ? 'Activée' : 'Manquante' ?></span></li><?php endforeach; ?></ul></div>
      <div class="card"><div class="card-header"><i class="bi bi-speedometer me-1"></i>Limites PHP</div><ul class="list-group list-group-flush">
        <?php foreach ($limits as $k => $l): ?><li class="list-group-item d-flex justify-content-between small"><span><?= $l ?> <code class="small-muted"><?= $k ?></code></span><b><?= e(ini_get($k)) ?></b></li><?php endforeach; ?></ul></div>
    </div>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
