<?php
/**
 * Import du personnel : Excel (xlsx, xlsm, xls), LibreOffice (ods), CSV, TXT (tabulé), JSON.
 * Étapes : 1) téléversement  2) aperçu + contrôle  3) import + rapport.
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();
require_write();

const IMPORT_COLS = [
    'matricule' => ['matricule', 'mat'],
    'nom' => ['nom', 'nom_famille', 'noms'],
    'prenoms' => ['prenoms', 'prenom', 'prenom_s'],
    'sexe' => ['sexe', 'genre', 'sex'],
    'date_naissance' => ['date_naissance', 'date_de_naissance', 'naissance', 'ne_le', 'nee_le', 'ne_e_le'],
    'lieu_naissance' => ['lieu_naissance', 'lieu_de_naissance', 'ne_a'],
    'nationalite' => ['nationalite'],
    'cni' => ['cni', 'numero_cni', 'n_cni', 'no_cni', 'num_cni', 'piece_identite'],
    'cni_expiration' => ['cni_expiration', 'expiration_cni', 'date_expiration_cni', 'expiration'],
    'situation_matrimoniale' => ['situation_matrimoniale', 'situation', 'etat_civil'],
    'nb_enfants' => ['nb_enfants', 'nombre_enfants', 'enfants'],
    'telephone' => ['telephone', 'tel', 'contact', 'telephone_1', 'portable'],
    'telephone2' => ['telephone2', 'telephone_2', 'tel2'],
    'email' => ['email', 'e_mail', 'mail', 'courriel'],
    'adresse' => ['adresse', 'quartier', 'domicile'],
    'statut' => ['statut', 'type', 'type_personnel', 'categorie'],
    'poste' => ['poste', 'fonction', 'emploi'],
    'agence' => ['agence', 'affectation', 'structure', 'site'],
    'service' => ['service', 'departement', 'direction'],
    'date_entree' => ['date_entree', 'date_d_entree', 'date_embauche', 'date_d_embauche', 'date_de_recrutement', 'date_debut', 'date_prise_de_service', 'embauche', 'date_recrutement', 'entree'],
    'date_confirmation' => ['date_confirmation', 'confirmation', 'date_de_confirmation'],
    'type_contrat' => ['type_contrat', 'contrat'],
    'date_fin_contrat' => ['date_fin_contrat', 'fin_contrat', 'fin_cdd'],
    'cnps' => ['cnps', 'numero_cnps', 'n_cnps'],
    'diplome' => ['diplome', 'niveau', 'niveau_etude'],
];

function norm(string $s): string
{
    $s = mb_strtolower(trim($s));
    $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', '°' => '', '’' => '_', "'" => '_']);
    return trim(preg_replace('/[^a-z0-9]+/', '_', $s), '_');
}

function parse_date_import($v): ?string
{
    if ($v === null || $v === '') return null;
    if (is_numeric($v) && $v > 1000 && $v < 80000) return date('Y-m-d', (int)round(((float)$v - 25569) * 86400)); // n° de série Excel
    $v = trim((string)$v);
    if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]) : null;
    if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $v, $m)) {
        $y = (int)$m[3]; if ($y < 100) $y += $y > 40 ? 1900 : 2000;
        return checkdate((int)$m[2], (int)$m[1], $y) ? sprintf('%04d-%02d-%02d', $y, $m[2], $m[1]) : null;
    }
    return null;
}

/** Lit un fichier et renvoie un tableau de lignes (la 1re = en-têtes). */
function read_table(string $path, string $ext): array
{
    switch ($ext) {
        case 'xlsx': case 'xlsm':
            require_once __DIR__ . '/lib/SimpleXLSX.php';
            $x = Shuchkin\SimpleXLSX::parse($path);
            if (!$x) throw new Exception('Fichier Excel illisible : ' . Shuchkin\SimpleXLSX::parseError());
            return $x->rows();
        case 'xls':
            require_once __DIR__ . '/lib/SimpleXLS.php';
            $x = Shuchkin\SimpleXLS::parse($path);
            if (!$x) throw new Exception('Fichier Excel 97-2003 illisible : ' . Shuchkin\SimpleXLS::parseError());
            return $x->rows();
        case 'ods':
            return read_ods($path);
        case 'json':
            $j = json_decode(file_get_contents($path), true);
            if (!is_array($j) || !$j) throw new Exception('JSON invalide : un tableau d\'objets est attendu.');
            $j = array_values($j);
            $head = array_keys($j[0]);
            return array_merge([$head], array_map(fn($r) => array_map(fn($h) => $r[$h] ?? '', $head), $j));
        default: // csv, txt
            $raw = file_get_contents($path);
            if (!mb_check_encoding($raw, 'UTF-8')) $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
            $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
            $first = strtok($raw, "\n");
            $counts = ["\t" => substr_count($first, "\t"), ';' => substr_count($first, ';'), ',' => substr_count($first, ',')];
            arsort($counts);
            $sep = array_key_first($counts);
            $fh = fopen('php://memory', 'r+'); fwrite($fh, $raw); rewind($fh);
            $out = [];
            while (($r = fgetcsv($fh, 0, $sep, '"', '\\')) !== false) $out[] = $r;
            return $out;
    }
}

function read_ods(string $path): array
{
    $z = new ZipArchive();
    if ($z->open($path) !== true) throw new Exception('Fichier ODS illisible.');
    $xml = $z->getFromName('content.xml');
    $z->close();
    $doc = new DOMDocument();
    $doc->loadXML($xml, LIBXML_NONET);
    $xp = new DOMXPath($doc);
    $xp->registerNamespace('table', 'urn:oasis:names:tc:opendocument:xmlns:table:1.0');
    $xp->registerNamespace('office', 'urn:oasis:names:tc:opendocument:xmlns:office:1.0');
    $sheet = $xp->query('//table:table')->item(0);
    if (!$sheet) return [];
    $rows = [];
    foreach ($xp->query('.//table:table-row', $sheet) as $tr) {
        $row = [];
        foreach ($xp->query('./table:table-cell|./table:covered-table-cell', $tr) as $td) {
            $rep = min(50, (int)($td->getAttribute('table:number-columns-repeated') ?: 1));
            $v = $td->getAttribute('office:date-value') ?: ($td->getAttribute('office:value') ?: trim($td->textContent));
            for ($i = 0; $i < $rep; $i++) $row[] = $v;
        }
        if (array_filter($row, fn($c) => $c !== '')) $rows[] = $row;
        if (count($rows) > 5000) break;
    }
    return $rows;
}

// ---------------------------------------------------------------- Modèle à télécharger
if (isset($_GET['modele'])) {
    $head = ['Matricule (facultatif)', 'Nom', 'Prénoms', 'Sexe', 'Date de naissance', 'Lieu de naissance', 'Nationalité', 'CNI', 'CNI expiration', 'Situation matrimoniale', 'Nb enfants', 'Téléphone', 'Téléphone 2', 'Email', 'Adresse', 'Statut', 'Poste', 'Agence', 'Service', 'Date entrée', 'Date confirmation', 'Type contrat', 'Date fin contrat', 'CNPS', 'Diplôme'];
    $ex = ['', 'NGONO', 'Marie Claire', 'F', '15/03/1990', 'Douala', 'Camerounaise', '112233445', '31/12/2030', 'Marié(e)', '2', '690000000', '', 'marie@exemple.cm', 'Akwa', 'Employé(e)', 'Caissier(e)', 'Agence Akwa', '', '01/02/2018', '01/08/2018', 'CDI', '', '123456789', 'Licence'];
    if ($_GET['modele'] === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="modele_import_personnel.csv"');
        echo "\xEF\xBB\xBF";
        $o = fopen('php://output', 'w'); fputcsv($o, $head, ';', '"', '\\'); fputcsv($o, $ex, ';', '"', '\\'); exit;
    }
    require __DIR__ . '/lib/SimpleXLSXGen.php';
    $ref = [['<b>Statuts acceptés</b>', '<b>Agences (nom ou code)</b>', '<b>Postes existants</b>', '<b>Services (DG)</b>']];
    $st = array_column(statuts_list(), 'libelle'); $ag = array_map(fn($a) => $a['nom'] . ' (' . $a['code'] . ')', agences_list()); $po = array_column(postes_list(), 'libelle'); $sv = array_column(services_list(), 'nom');
    for ($i = 0; $i < max(count($st), count($ag), count($po), count($sv)); $i++) $ref[] = [$st[$i] ?? '', $ag[$i] ?? '', $po[$i] ?? '', $sv[$i] ?? ''];
    $gen = Shuchkin\SimpleXLSXGen::fromArray([array_map(fn($h) => '<b>' . $h . '</b>', $head), $ex], 'Personnel');
    $gen->addSheet($ref, 'Valeurs acceptées');
    $gen->downloadAs('modele_import_personnel.xlsx');
    exit;
}

$step = 'upload';
$report = null;
$tmpFile = STORAGE_PATH . '/tmp/import_' . session_id() . '.json';

// ---------------------------------------------------------------- Étape 2 : analyse
if (is_post() && ($_POST['op'] ?? '') === 'analyser') {
    check_csrf();
    $f = $_FILES['fichier'] ?? null;
    $ext = strtolower(pathinfo($f['name'] ?? '', PATHINFO_EXTENSION));
    try {
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new Exception('Sélectionnez un fichier.');
        if (!in_array($ext, ['xlsx', 'xlsm', 'xls', 'ods', 'csv', 'txt', 'json'], true)) throw new Exception('Format non pris en charge (.' . e($ext) . ').');
        $tab = read_table($f['tmp_name'], $ext);
        $tab = array_values(array_filter($tab, fn($r) => array_filter(array_map(fn($c) => trim((string)$c), (array)$r))));
        if (count($tab) < 2) throw new Exception('Le fichier ne contient aucune ligne de données.');
        // Correspondance des colonnes
        $map = [];
        foreach ($tab[0] as $i => $h) {
            $n = norm((string)$h);
            foreach (IMPORT_COLS as $col => $aliases) {
                if (isset($map[$col])) continue;
                foreach ($aliases as $al) if ($n === $al || str_starts_with($n, $al . '_')) { $map[$col] = $i; break 2; }
            }
        }
        if (!isset($map['nom'])) throw new Exception('Colonne « Nom » introuvable dans la première ligne. Utilisez le modèle fourni.');
        $statuts = statuts_list();
        $agences = agences_list(true);
        $postes = postes_list();
        $services = services_list();
        $defStatut = (int)($_POST['def_statut'] ?? 0);
        $defAgence = (int)($_POST['def_agence'] ?? 0);
        $creerPostes = !empty($_POST['creer_postes']);
        $lignes = [];
        $vus = [];
        foreach (array_slice($tab, 1) as $k => $r) {
            $g = fn($c) => isset($map[$c]) ? trim((string)($r[$map[$c]] ?? '')) : '';
            $err = []; $warn = [];
            $d = ['nom' => mb_strtoupper($g('nom')), 'prenoms' => $g('prenoms') ?: null];
            if ($d['nom'] === '') $err[] = 'Nom manquant';
            $sx = norm($g('sexe'));
            $d['sexe'] = in_array($sx, ['f', 'feminin', 'femme', 'female'], true) ? 'F' : 'M';
            if ($sx === '') $warn[] = 'Sexe non renseigné (M par défaut)';
            foreach (['date_naissance', 'cni_expiration', 'date_entree', 'date_confirmation', 'date_fin_contrat'] as $dc) {
                $raw = $g($dc); $d[$dc] = parse_date_import($raw);
                if ($raw !== '' && !$d[$dc]) $warn[] = "Date illisible ($dc : $raw)";
            }
            foreach (['lieu_naissance', 'nationalite', 'cni', 'situation_matrimoniale', 'telephone', 'telephone2', 'email', 'adresse', 'cnps', 'diplome', 'matricule'] as $c) $d[$c] = $g($c) ?: null;
            $d['nb_enfants'] = (int)$g('nb_enfants');
            // Statut
            $s = norm($g('statut')); $sid = 0;
            foreach ($statuts as $st) if ($s !== '' && ($s === norm($st['libelle']) || $s === norm($st['code']))) $sid = (int)$st['id'];
            if (!$sid && $s !== '') {
                $code = str_contains($s, 'acad') ? 'STAGE_ACAD' : (str_contains($s, 'stag') ? 'STAGE_PRO' : (str_contains($s, 'essai') ? 'ESSAI' : (str_contains($s, 'collect') ? 'COLLECTEUR' : (str_contains($s, 'employ') || str_contains($s, 'agent') ? 'EMPLOYE' : ''))));
                foreach ($statuts as $st) if ($st['code'] === $code) $sid = (int)$st['id'];
            }
            if (!$sid) { $sid = $defStatut; if ($sid) $warn[] = 'Statut par défaut appliqué'; else $err[] = 'Statut inconnu « ' . $g('statut') . ' »'; }
            $d['statut_id'] = $sid;
            // Agence
            $a = norm($g('agence')); $aid = 0;
            foreach ($agences as $ag) if ($a !== '' && in_array($a, [norm($ag['nom']), norm($ag['code']), norm(preg_replace('/^agence\s+/i', '', $ag['nom']))], true)) $aid = (int)$ag['id'];
            if (!$aid) { $aid = $defAgence; if ($aid) $warn[] = 'Agence par défaut appliquée'; else $err[] = 'Agence inconnue « ' . $g('agence') . ' »'; }
            $d['agence_id'] = $aid;
            // Poste
            $po = $g('poste'); $d['poste_id'] = null; $d['_new_poste'] = null;
            if ($po !== '') {
                foreach ($postes as $x) if (norm($x['libelle']) === norm($po)) $d['poste_id'] = (int)$x['id'];
                if (!$d['poste_id']) { if ($creerPostes) { $d['_new_poste'] = $po; $warn[] = 'Poste « ' . $po . ' » sera créé'; } else $warn[] = 'Poste « ' . $po . ' » inconnu (laissé vide)'; }
            }
            $sv = norm($g('service')); $d['service_id'] = null;
            foreach ($services as $x) if ($sv !== '' && norm($x['nom']) === $sv) $d['service_id'] = (int)$x['id'];
            $tc = strtoupper($g('type_contrat')); $d['type_contrat'] = in_array($tc, ['CDI', 'CDD'], true) ? $tc : null;
            if (!$d['date_entree']) { $d['date_entree'] = date('Y-m-d'); $warn[] = 'Date d\'entrée absente : date du jour utilisée'; }
            $codeSt = array_column($statuts, 'code', 'id')[$sid] ?? '';
            if (in_array($codeSt, ['EMPLOYE', 'COLLECTEUR'], true) && !$d['date_confirmation']) { $d['date_confirmation'] = $d['date_entree']; $warn[] = 'Date de confirmation = date d\'entrée'; }
            // Doublons
            $cle = $d['cni'] ?: ($d['nom'] . '|' . $d['prenoms'] . '|' . $d['date_naissance']);
            if (isset($vus[$cle])) $err[] = 'Doublon dans le fichier (ligne ' . $vus[$cle] . ')';
            $vus[$cle] = $k + 2;
            if ($d['cni'] && val('SELECT COUNT(*) FROM personnel WHERE cni=? AND deleted_at IS NULL', [$d['cni']])) $err[] = 'CNI déjà présente dans la base';
            elseif ($d['date_naissance'] && val('SELECT COUNT(*) FROM personnel WHERE nom=? AND COALESCE(prenoms,"")=? AND date_naissance=? AND deleted_at IS NULL', [$d['nom'], (string)$d['prenoms'], $d['date_naissance']])) $err[] = 'Agent déjà présent (même nom et date de naissance)';
            if ($d['matricule'] && val('SELECT COUNT(*) FROM personnel WHERE matricule=?', [$d['matricule']])) { $warn[] = 'Matricule déjà utilisé : un nouveau sera généré'; $d['matricule'] = null; }
            $lignes[] = ['n' => $k + 2, 'd' => $d, 'err' => $err, 'warn' => $warn];
        }
        if (!is_dir(dirname($tmpFile))) mkdir(dirname($tmpFile), 0775, true);
        file_put_contents($tmpFile, json_encode(['fichier' => $f['name'], 'lignes' => $lignes, 'map' => array_keys($map)]));
        $step = 'preview';
    } catch (Throwable $ex) {
        flash('danger', e($ex->getMessage()));
        redirect('import.php');
    }
}

// ---------------------------------------------------------------- Étape 3 : import
if (is_post() && ($_POST['op'] ?? '') === 'importer') {
    check_csrf();
    $data = is_file($tmpFile) ? json_decode(file_get_contents($tmpFile), true) : null;
    if (!$data) { flash('danger', 'Session d\'import expirée, recommencez.'); redirect('import.php'); }
    $ok = 0; $ko = 0; $postesCrees = [];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        foreach ($data['lignes'] as $l) {
            if ($l['err']) { $ko++; continue; }
            $d = $l['d'];
            if ($d['_new_poste']) {
                $k = norm($d['_new_poste']);
                if (!isset($postesCrees[$k])) {
                    $niv = (int)val('SELECT is_dg FROM agences WHERE id=?', [$d['agence_id']]) ? 'DG' : 'AGENCE';
                    q('INSERT INTO postes (libelle, niveau) VALUES (?,?)', [$d['_new_poste'], $niv]);
                    $postesCrees[$k] = (int)$pdo->lastInsertId();
                }
                $d['poste_id'] = $postesCrees[$k];
            }
            unset($d['_new_poste']);
            $d['matricule'] = $d['matricule'] ?: generate_matricule($d['agence_id'], $d['date_entree']);
            $d['created_by'] = current_user()['id'];
            $cols = implode(',', array_keys($d));
            q("INSERT INTO personnel ($cols) VALUES (" . rtrim(str_repeat('?,', count($d)), ',') . ')', array_values($d));
            $pid = (int)$pdo->lastInsertId();
            q('INSERT INTO carriere (personnel_id, type_evenement, date_effet, nouveau_statut_id, nouveau_poste_id, nouvelle_agence_id, nouveau_service_id, observation, created_by) VALUES (?,?,?,?,?,?,?,?,?)',
                [$pid, 'ENTREE', $d['date_entree'], $d['statut_id'], $d['poste_id'], $d['agence_id'], $d['service_id'], 'Entrée (import « ' . $data['fichier'] . ' »)', current_user()['id']]);
            if ($d['date_confirmation'] && $d['date_confirmation'] !== $d['date_entree'])
                q('INSERT INTO carriere (personnel_id, type_evenement, date_effet, nouveau_statut_id, nouveau_poste_id, nouvelle_agence_id, observation, created_by) VALUES (?,?,?,?,?,?,?,?)',
                    [$pid, 'CONFIRMATION', $d['date_confirmation'], $d['statut_id'], $d['poste_id'], $d['agence_id'], 'Confirmation (import)', current_user()['id']]);
            foreach (rows('SELECT libelle FROM checklist_items WHERE statut_id=? ORDER BY ordre', [$d['statut_id']]) as $it)
                q('INSERT INTO personnel_checklist (personnel_id, libelle, fourni) VALUES (?,?,0)', [$pid, $it['libelle']]);
            $ok++;
        }
        $pdo->commit();
        @unlink($tmpFile);
        unset($_SESSION['nb_alertes']);
        log_action('IMPORT', $data['fichier'], "$ok importé(s), $ko rejeté(s), " . count($postesCrees) . ' poste(s) créé(s)');
        $report = ['ok' => $ok, 'ko' => $ko, 'postes' => count($postesCrees), 'fichier' => $data['fichier'], 'rejets' => array_filter($data['lignes'], fn($l) => $l['err'])];
        $step = 'report';
    } catch (Throwable $ex) {
        $pdo->rollBack();
        flash('danger', 'Import annulé (aucune donnée enregistrée) : ' . e($ex->getMessage()));
        redirect('import.php');
    }
}

$pageTitle = 'Import du personnel';
$active = 'import';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head"><h1>Importer du personnel</h1></div>

<?php if ($step === 'upload'): ?>
<div class="row g-3">
  <div class="col-lg-7"><div class="card"><div class="card-body">
    <form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="op" value="analyser">
      <label class="form-label fw-semibold">1. Fichier à importer</label>
      <input type="file" name="fichier" class="form-control" required accept=".xlsx,.xlsm,.xls,.ods,.csv,.txt,.json">
      <div class="form-text">Formats acceptés : Excel (.xlsx, .xlsm, .xls), LibreOffice (.ods), CSV (; , ou tabulation), TXT tabulé, JSON. La 1re ligne doit contenir les noms des colonnes.</div>
      <label class="form-label fw-semibold mt-3">2. Valeurs par défaut (si la colonne est vide ou inconnue)</label>
      <div class="row g-2">
        <div class="col-md-6"><select name="def_statut" class="form-select"><option value="">Statut : aucun (ligne rejetée)</option><?php foreach (statuts_list() as $s): ?><option value="<?= $s['id'] ?>">Statut : <?= e($s['libelle']) ?></option><?php endforeach; ?></select></div>
        <div class="col-md-6"><select name="def_agence" class="form-select"><option value="">Agence : aucune (ligne rejetée)</option><?php foreach (agences_list() as $a): ?><option value="<?= $a['id'] ?>">Agence : <?= e($a['nom']) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="creer_postes" id="cp" value="1" checked><label class="form-check-label" for="cp">Créer automatiquement les postes inexistants</label></div>
      <button class="btn btn-brand mt-3"><i class="bi bi-search me-1"></i>Analyser le fichier</button>
    </form>
  </div></div></div>
  <div class="col-lg-5"><div class="card"><div class="card-body">
    <h6>Modèle d'import</h6>
    <p class="small">Téléchargez le modèle : il contient toutes les colonnes reconnues et un onglet avec les valeurs acceptées (statuts, agences, postes).</p>
    <a href="?modele=xlsx" class="btn btn-outline-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i>Modèle Excel</a>
    <a href="?modele=csv" class="btn btn-outline-secondary btn-sm"><i class="bi bi-filetype-csv me-1"></i>Modèle CSV</a>
    <hr><ul class="small mb-0">
      <li>Colonnes reconnues même avec des noms proches (« Prénom », « Date d'embauche », « Fonction »…).</li>
      <li>Dates : 15/03/1990, 1990-03-15, 15-03-1990 ou dates Excel.</li>
      <li>Doublons détectés : même CNI, ou même nom + date de naissance.</li>
      <li>Rien n'est enregistré avant votre confirmation.</li>
    </ul>
  </div></div></div>
</div>

<?php elseif ($step === 'preview'): $data = json_decode(file_get_contents($tmpFile), true); $nOk = count(array_filter($data['lignes'], fn($l) => !$l['err'])); $nKo = count($data['lignes']) - $nOk; ?>
<div class="alert alert-info"><b><?= e($data['fichier']) ?></b> : <?= count($data['lignes']) ?> ligne(s) lue(s) — <b class="text-success"><?= $nOk ?> prête(s) à importer</b>, <b class="text-danger"><?= $nKo ?> rejetée(s)</b>.<br><span class="small">Colonnes reconnues : <?= e(implode(', ', $data['map'])) ?></span></div>
<div class="card mb-3"><div class="table-responsive" style="max-height:520px"><table class="table table-sm mb-0">
  <thead class="sticky-top"><tr><th>Ligne</th><th>État</th><th>Nom et prénoms</th><th>Sexe</th><th>Naissance</th><th>CNI</th><th>Entrée</th><th>Remarques</th></tr></thead><tbody>
  <?php foreach ($data['lignes'] as $l): $d = $l['d']; ?>
    <tr class="<?= $l['err'] ? 'table-danger' : ($l['warn'] ? 'table-warning' : '') ?>"><td><?= $l['n'] ?></td><td><?= $l['err'] ? '<span class="badge text-bg-danger">Rejetée</span>' : '<span class="badge text-bg-success">OK</span>' ?></td>
      <td><?= e($d['nom'] . ' ' . $d['prenoms']) ?></td><td><?= $d['sexe'] ?></td><td><?= fdate($d['date_naissance']) ?></td><td><?= e($d['cni']) ?></td><td><?= fdate($d['date_entree']) ?></td>
      <td class="small"><?= e(implode(' · ', array_merge($l['err'], $l['warn']))) ?></td></tr>
  <?php endforeach; ?>
</tbody></table></div></div>
<form method="post" class="d-flex gap-2"><?= csrf_field() ?><input type="hidden" name="op" value="importer">
  <a href="import.php" class="btn btn-light">Annuler</a>
  <button class="btn btn-brand" <?= $nOk ? '' : 'disabled' ?>><i class="bi bi-check2-circle me-1"></i>Importer les <?= $nOk ?> ligne(s) valide(s)</button></form>

<?php else: ?>
<div class="card"><div class="card-body">
  <h5 class="text-success"><i class="bi bi-check-circle me-1"></i>Import terminé</h5>
  <p>Fichier <b><?= e($report['fichier']) ?></b> : <b><?= $report['ok'] ?></b> agent(s) importé(s), <b><?= $report['ko'] ?></b> ligne(s) rejetée(s), <b><?= $report['postes'] ?></b> poste(s) créé(s).</p>
  <p class="small text-muted">Les checklists des pièces ont été créées (non cochées) : pensez à les mettre à jour et à archiver les documents.</p>
  <?php if ($report['rejets']): ?><h6>Lignes rejetées</h6><ul class="small"><?php foreach ($report['rejets'] as $l): ?><li>Ligne <?= $l['n'] ?> (<?= e($l['d']['nom']) ?>) : <?= e(implode(', ', $l['err'])) ?></li><?php endforeach; ?></ul><?php endif; ?>
  <a href="personnel.php" class="btn btn-brand">Voir la liste du personnel</a> <a href="import.php" class="btn btn-light">Nouvel import</a>
</div></div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
