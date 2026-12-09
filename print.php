<?php
/**
 * Impressions (A4, avec en-tête et logo) : à imprimer ou enregistrer en PDF depuis le navigateur.
 */
require __DIR__ . '/includes/bootstrap.php';
require_login();

$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);
$landscape = false;
$title = '';
$ref = '';
$sigDoc = '';
ob_start();

/** Bloc des signatures paramétré pour le document. */
function sig_block(string $doc, string $default = 'La Direction'): string
{
    $s = signataires($doc);
    if (!$s) $s = [['libelle' => $default, 'nom' => '']];
    $h = '<div class="sigs n' . min(3, count($s)) . '">';
    foreach ($s as $x) $h .= '<div class="sig"><div class="sl">' . e($x['libelle']) . '</div><div class="sp"></div><div class="sn">' . e($x['nom'] ?? '') . '</div></div>';
    return $h . '</div>';
}

function info_row(string $l, $v): string
{
    return '<tr><th>' . e($l) . '</th><td>' . ($v === '' || $v === null ? '—' : $v) . '</td></tr>';
}

function agent_block(array $p, bool $photo = true): string
{
    return '<table class="agent"><tr>' . ($photo ? '<td style="width:80px">' . photo_html($p, 70) . '</td>' : '') . '<td>
      <b style="font-size:13pt">' . e(nom_complet($p)) . '</b><br>Matricule : <b>' . e($p['matricule']) . '</b> · ' . e($p['statut']) . '<br>
      Poste : <b>' . e($p['poste'] ?: '—') . '</b> · ' . e($p['agence']) . ($p['service'] ? ' · ' . e($p['service']) : '') . '</td></tr></table>';
}

switch ($type) {
// ------------------------------------------------------------------ Liste
case 'liste':
    $landscape = true;
    [$sql, $pr] = personnel_filtre($_GET);
    $liste = rows($sql, $pr);
    $title = 'Liste du personnel';
    echo '<p class="small">' . count($liste) . ' agent(s) · état : ' . e(['actif' => 'en activité', 'sortis' => 'sortis', 'tous' => 'tous'][$_GET['etat'] ?? 'actif'] ?? '') . '</p>';
    echo '<table class="grid"><thead><tr><th>#</th><th>Matricule</th><th>Nom et prénoms</th><th>Sexe</th><th>Âge</th><th>Statut</th><th>Poste</th><th>Agence</th><th>Entrée</th><th>Ancienneté</th><th>Téléphone</th></tr></thead><tbody>';
    foreach ($liste as $i => $p) echo '<tr><td>' . ($i + 1) . '</td><td>' . e($p['matricule']) . '</td><td>' . e(nom_complet($p)) . '</td><td>' . $p['sexe'] . '</td><td>' . age($p['date_naissance']) . '</td><td>' . e($p['statut']) . '</td><td>' . e($p['poste']) . '</td><td>' . e($p['agence']) . '</td><td>' . fdate($p['date_entree']) . '</td><td>' . anciennete($p['date_entree'], $p['date_sortie']) . '</td><td>' . e($p['telephone']) . '</td></tr>';
    echo '</tbody></table>';
    break;

// ------------------------------------------------------------------ Fiche individuelle
case 'fiche':
case 'checklist':
case 'parcours':
    $p = personnel_get($id, true);
    if (!$p) die('Agent introuvable.');
    if ($type === 'fiche') {
        $title = 'Fiche individuelle du personnel';
        $ds = dossier_stats($id);
        echo agent_block($p);
        echo '<div class="two"><table class="info"><caption>Identité</caption>'
            . info_row('Sexe', $p['sexe'] === 'F' ? 'Féminin' : 'Masculin') . info_row('Date et lieu de naissance', fdate($p['date_naissance']) . ' à ' . e($p['lieu_naissance']))
            . info_row('Nationalité', e($p['nationalite'])) . info_row('N° CNI', e($p['cni']) . ($p['cni_expiration'] ? ' (exp. ' . fdate($p['cni_expiration']) . ')' : ''))
            . info_row('Situation matrimoniale', e($p['situation_matrimoniale'])) . info_row('Nombre d\'enfants', (int)$p['nb_enfants'])
            . info_row('Adresse', e($p['adresse'])) . info_row('Téléphone', e(trim($p['telephone'] . ' ' . $p['telephone2']))) . info_row('E-mail', e($p['email']))
            . info_row('Contact d\'urgence', e(trim($p['urgence_nom'] . ' ' . ($p['urgence_lien'] ? '(' . $p['urgence_lien'] . ')' : '') . ' ' . $p['urgence_tel'])))
            . '</table><table class="info"><caption>Emploi</caption>'
            . info_row('Statut', e($p['statut'])) . info_row('Poste', e($p['poste'])) . info_row('Affectation', e($p['agence'] . ($p['service'] ? ' / ' . $p['service'] : '')))
            . info_row('Ville / Région', e($p['ville'] . ' / ' . $p['region'])) . info_row('Date d\'entrée', fdate($p['date_entree']) . ' (' . anciennete($p['date_entree'], $p['date_sortie']) . ')')
            . info_row('Date de confirmation', fdate($p['date_confirmation'])) . info_row('Contrat', e($p['type_contrat']) . ($p['type_contrat'] === 'CDD' ? ' jusqu\'au ' . fdate($p['date_fin_contrat']) : ''))
            . info_row('N° CNPS', e($p['cnps'])) . info_row('Diplôme', e($p['diplome'])) . info_row('Retraite prévue', fdate(date_retraite($p)))
            . ($p['statut_code'] === 'COLLECTEUR' ? info_row('Zone de collecte', e($p['zone_collecte'])) . info_row('Caution', money($p['caution'])) : '')
            . (in_array($p['statut_code'], ['STAGE_ACAD', 'STAGE_PRO']) ? info_row('École / filière', e($p['ecole'] . ' / ' . $p['filiere'])) . info_row('Stage', fdate($p['date_debut_stage']) . ' → ' . fdate($p['date_fin_stage'])) : '')
            . ($p['actif'] ? '' : info_row('Sortie', fdate($p['date_sortie']) . ' — ' . e(types_depart()[$p['motif_sortie']] ?? $p['motif_sortie'])))
            . '</table></div>';
        echo '<p><b>Dossier :</b> ' . $ds['fournis'] . '/' . $ds['total'] . ' pièces fournies' . ($ds['complet'] ? ' (complet)' : ' (incomplet)') . '</p>';
        $sigDoc = 'fiche_personnel';
    } elseif ($type === 'checklist') {
        $title = 'Checklist des pièces du dossier';
        echo agent_block($p);
        echo '<table class="grid"><thead><tr><th style="width:40px"></th><th>Pièce</th><th style="width:120px">État</th></tr></thead><tbody>';
        foreach (rows('SELECT * FROM personnel_checklist WHERE personnel_id=? ORDER BY id', [$id]) as $c)
            echo '<tr><td class="c" style="font-size:14pt">' . ($c['fourni'] ? '☑' : '☐') . '</td><td>' . e($c['libelle']) . '</td><td>' . ($c['fourni'] ? 'Fourni' : '<b>Manquant</b>') . '</td></tr>';
        echo '</tbody></table>';
        $sigDoc = 'fiche_personnel';
    } else {
        $title = 'Parcours professionnel';
        echo agent_block($p);
        echo '<p>En service depuis le <b>' . fdate($p['date_entree']) . '</b> (' . anciennete($p['date_entree'], $p['date_sortie']) . ')'
            . ($p['date_confirmation'] ? ' · confirmé(e) le <b>' . fdate($p['date_confirmation']) . '</b>' : '') . '</p>';
        $tev = types_evenements();
        echo '<table class="grid"><thead><tr><th style="width:85px">Date</th><th style="width:170px">Événement</th><th>Détail</th><th style="width:110px">Réf.</th></tr></thead><tbody>';
        foreach (rows('SELECT c.*, s1.libelle as1, s2.libelle ns, p1.libelle ap, p2.libelle np, a1.nom aa, a2.nom na, v1.nom av, v2.nom nv FROM carriere c
            LEFT JOIN statuts s1 ON s1.id=c.ancien_statut_id LEFT JOIN statuts s2 ON s2.id=c.nouveau_statut_id LEFT JOIN postes p1 ON p1.id=c.ancien_poste_id LEFT JOIN postes p2 ON p2.id=c.nouveau_poste_id
            LEFT JOIN agences a1 ON a1.id=c.ancienne_agence_id LEFT JOIN agences a2 ON a2.id=c.nouvelle_agence_id LEFT JOIN services v1 ON v1.id=c.ancien_service_id LEFT JOIN services v2 ON v2.id=c.nouveau_service_id
            WHERE c.personnel_id=? ORDER BY c.date_effet, c.id', [$id]) as $ev) {
            $d = [];
            if ($ev['type_evenement'] === 'ENTREE') $d[] = e($ev['ns'] . ' · ' . ($ev['np'] ?: '—') . ' · ' . $ev['na']);
            else {
                if ($ev['nouveau_statut_id'] && $ev['ancien_statut_id'] != $ev['nouveau_statut_id']) $d[] = 'Statut : ' . e($ev['as1']) . ' → <b>' . e($ev['ns']) . '</b>';
                if ($ev['nouveau_poste_id'] && $ev['ancien_poste_id'] != $ev['nouveau_poste_id']) $d[] = 'Poste : ' . e($ev['ap']) . ' → <b>' . e($ev['np']) . '</b>';
                if ($ev['nouvelle_agence_id'] && $ev['ancienne_agence_id'] != $ev['nouvelle_agence_id']) $d[] = 'Agence : ' . e($ev['aa']) . ' → <b>' . e($ev['na']) . '</b>';
                if ($ev['nouveau_service_id'] && $ev['ancien_service_id'] != $ev['nouveau_service_id']) $d[] = 'Service : ' . e($ev['av']) . ' → <b>' . e($ev['nv']) . '</b>';
            }
            if ($ev['observation']) $d[] = '<i>' . e($ev['observation']) . '</i>';
            echo '<tr><td>' . fdate($ev['date_effet']) . '</td><td>' . e($tev[$ev['type_evenement']][0] ?? $ev['type_evenement']) . '</td><td>' . implode('<br>', $d) . '</td><td>' . e($ev['reference']) . '</td></tr>';
        }
        echo '</tbody></table>';
        $sigDoc = 'parcours';
    }
    break;

// ------------------------------------------------------------------ Billet de sortie (permission)
case 'permission':
    $pe = row('SELECT pe.*, m.libelle motif FROM permissions pe LEFT JOIN motifs_permission m ON m.id=pe.motif_id WHERE pe.id=?', [$id]);
    if (!$pe) die('Permission introuvable.');
    $p = personnel_get((int)$pe['personnel_id'], true);
    $title = 'Billet de sortie — Autorisation d\'absence';
    $ref = $pe['reference'];
    $copy = function (string $ex) use ($pe, $p) {
        return '<div class="copy"><div class="ex">Exemplaire ' . $ex . '</div>' . agent_block($p, false)
            . '<table class="info full">' . info_row('Motif', e($pe['motif']) . ($pe['motif_detail'] ? ' — ' . e($pe['motif_detail']) : ''))
            . info_row('Date et heure de sortie', '<b>' . fdate($pe['date_depart'], true) . '</b>')
            . info_row('Date et heure de retour prévues', '<b>' . fdate($pe['date_retour_prevue'], true) . '</b>')
            . info_row('Durée', fmt_heures((float)$pe['duree_heures']))
            . info_row('Retour effectif', $pe['date_retour_effectif'] ? fdate($pe['date_retour_effectif'], true) : '………… / ………… / ………… à ……… h ………')
            . '</table>' . ($pe['statut'] === 'ANNULE' ? '<p class="annule">ANNULÉE</p>' : '') . sig_block('permission') . '</div>';
    };
    echo $copy('Employé(e)') . '<div class="cut">✂ - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - - -</div>' . $copy('Ressources Humaines');
    $sigDoc = '';
    $compact = true;
    break;

// ------------------------------------------------------------------ Titre de congé
case 'conge':
    $c = row('SELECT c.*, t.libelle type, t.deductible, t.mode_calcul, i.nom int_nom, i.prenoms int_prenoms FROM conges c JOIN types_conges t ON t.id=c.type_conge_id LEFT JOIN personnel i ON i.id=c.interimaire_id WHERE c.id=?', [$id]);
    if (!$c) die('Congé introuvable.');
    $p = personnel_get((int)$c['personnel_id'], true);
    $ci = conges_info($p);
    $title = 'Titre de congé';
    $ref = $c['reference'];
    echo agent_block($p);
    echo '<table class="info full">' . info_row('Type de congé', '<b>' . e($c['type']) . '</b>')
        . info_row('Période', 'du <b>' . fdate($c['date_debut']) . '</b> au <b>' . fdate($c['date_fin']) . '</b> inclus')
        . info_row('Durée', '<b>' . $c['nb_jours'] . '</b> ' . ($c['mode_calcul'] === 'OUVRABLES' ? 'jour(s) ouvrable(s)' : 'jour(s) calendaire(s)'))
        . info_row('Date de reprise du service', '<b>' . fdate($c['date_reprise']) . '</b>')
        . info_row('Intérimaire', $c['int_nom'] ? e($c['int_nom'] . ' ' . $c['int_prenoms']) : '—')
        . ($c['deductible'] ? info_row('Solde de congés après ce congé', $ci['solde'] . ' jour(s)') : '')
        . info_row('Observation', nl2br(e($c['observation'])))
        . '</table>' . ($c['statut'] === 'ANNULE' ? '<p class="annule">ANNULÉ</p>' : '');
    $sigDoc = 'conge';
    break;

// ------------------------------------------------------------------ Lettre
case 'lettre':
    $l = row('SELECT l.*, m.code FROM lettres l LEFT JOIN lettre_modeles m ON m.id=l.modele_id WHERE l.id=?', [$id]);
    if (!$l) die('Document introuvable.');
    $p = personnel_get((int)$l['personnel_id'], true);
    $title = $l['titre'];
    $ref = $l['reference'];
    echo '<p class="right">' . e(param('entreprise_ville', 'Douala')) . ', le ' . fdate_long(substr($l['updated_at'] ?: $l['created_at'], 0, 10)) . '</p>';
    echo '<div class="lettre">' . $l['contenu'] . '</div>';
    $sigDoc = $l['code'] ? 'lettre_' . $l['code'] : 'lettre';
    break;

// ------------------------------------------------------------------ Fiche de sortie
case 'depart':
    $p = personnel_get($id, true);
    $d = row('SELECT * FROM departs WHERE personnel_id=?', [$id]);
    if (!$p || !$d) die('Départ introuvable.');
    $title = 'Fiche de sortie du personnel';
    $ref = $d['reference'] ?? '';
    echo agent_block($p);
    echo '<table class="info full">' . info_row('Type de départ', '<b>' . e(types_depart()[$d['type_depart']] ?? $d['type_depart']) . '</b>')
        . info_row('Date de départ', '<b>' . fdate($d['date_depart']) . '</b>') . info_row('Date d\'entrée', fdate($p['date_entree']))
        . info_row('Ancienneté', anciennete($p['date_entree'], $d['date_depart'])) . info_row('Observation', nl2br(e($d['observation']))) . '</table>';
    echo '<h4>Restitution du matériel</h4><table class="grid"><thead><tr><th>Élément</th><th style="width:120px">État</th><th>Observation</th></tr></thead><tbody>';
    foreach (rows('SELECT * FROM depart_checklist WHERE depart_id=? ORDER BY id', [$d['id']]) as $x)
        echo '<tr><td>' . e($x['element']) . '</td><td>' . ['REMIS' => 'Remis', 'PERDU' => '<b>Perdu</b>', 'NON_FOURNI' => 'Non fourni'][$x['etat']] . '</td><td>' . e($x['observation']) . '</td></tr>';
    echo '</tbody></table>';
    $sigDoc = 'depart';
    break;

// ------------------------------------------------------------------ Fiche de poste
case 'fiche_poste':
    $f = row('SELECT f.*, p.libelle poste, p.niveau, s.nom service, sup.libelle superieur FROM fiches_poste f JOIN postes p ON p.id=f.poste_id LEFT JOIN services s ON s.id=p.service_id LEFT JOIN postes sup ON sup.id=p.superieur_id WHERE f.id=?', [$id]);
    if (!$f) die('Fiche introuvable.');
    if ($f['mode'] === 'IMPORTEE') redirect('documents.php?action=fiche&id=' . $id);
    $title = 'Fiche de poste — ' . ($f['intitule'] ?: $f['poste']);
    $ref = 'v' . $f['version'];
    echo '<table class="info full">' . info_row('Intitulé du poste', '<b>' . e($f['intitule'] ?: $f['poste']) . '</b>')
        . info_row('Niveau', $f['niveau'] === 'DG' ? 'Direction Générale' . ($f['service'] ? ' — ' . e($f['service']) : '') : 'Agence')
        . info_row('Rattachement hiérarchique', e($f['rattachement'] ?: $f['superieur'])) . '</table>';
    foreach (['mission' => 'Mission principale', 'taches' => 'Tâches et responsabilités', 'competences' => 'Compétences requises', 'conditions' => 'Conditions particulières'] as $k => $lab)
        if ($f[$k]) echo '<h4>' . $lab . '</h4><div class="txt">' . nl2br(e($f[$k])) . '</div>';
    echo '<table class="info full" style="margin-top:10px">' . info_row('Diplôme requis', e($f['diplome_requis'])) . info_row('Expérience requise', e($f['experience_requise'])) . '</table>';
    $sigDoc = 'fiche_poste';
    break;

default:
    die('Type d\'impression inconnu.');
}
$body = ob_get_clean();
log_action('IMPRESSION', $type . ($id ? ' #' . $id : ''), $title);
?><!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><title><?= e($title) ?> — <?= e(APP_NAME) ?></title>
<style>
@page{size:A4 <?= $landscape ? 'landscape' : 'portrait' ?>;margin:12mm 12mm 14mm}
*{box-sizing:border-box}body{font-family:"Segoe UI",Arial,sans-serif;font-size:10.5pt;color:#111;margin:0;background:#e9edf1}
.page{background:#fff;width:<?= $landscape ? '297mm' : '210mm' ?>;min-height:<?= $landscape ? '210mm' : '297mm' ?>;margin:10px auto;padding:12mm;box-shadow:0 0 8px rgba(0,0,0,.15);position:relative}
.head{display:flex;align-items:center;gap:14px;padding-bottom:10px;border-bottom:1.5px solid #4d5191;margin-bottom:18px}
.head img{height:78px}.head .ent{flex:1}.head .ent b{font-size:16pt;color:#4d5191;letter-spacing:.03em}.head .ent .rs{color:#e63d36;font-weight:600;font-size:9.5pt}.head .ent div{font-size:8.8pt;color:#444}
.head .ref{text-align:right;font-size:10pt;color:#333;align-self:flex-start;padding-top:6px}.head .app{display:inline-block;background:#4d5191;color:#fff;font-weight:700;font-size:9pt;padding:3px 10px;border-radius:4px;margin-bottom:5px;letter-spacing:.04em}
h1{text-align:center;font-size:15pt;text-transform:uppercase;letter-spacing:.04em;margin:14px 0 16px;color:#4d5191}
h4{margin:14px 0 6px;color:#4d5191;border-bottom:1px solid #ccd;padding-bottom:2px}
table.grid{width:100%;border-collapse:collapse;font-size:9pt}table.grid th,table.grid td{border:1px solid #9aa;padding:4px 5px;text-align:left;vertical-align:top;overflow-wrap:anywhere}table.grid th{background:#e9eaf4;color:#2f3068}
table.info{border-collapse:collapse;width:100%;font-size:9.5pt}table.info caption{text-align:left;font-weight:700;color:#4d5191;padding:4px 0}
table.info th{text-align:left;width:38%;background:#f1f1f8;font-weight:600;color:#2f3068}table.info th,table.info td{border:1px solid #c5ced6;padding:4px 6px;vertical-align:top;overflow-wrap:anywhere}
.two{display:flex;gap:12px}.two table{flex:1}
table.agent{width:100%;margin-bottom:10px;border:1px solid #c5ced6;background:#f8fafb}table.agent td{padding:6px}
.avatar{display:inline-flex;align-items:center;justify-content:center;border-radius:50%;color:#fff;font-weight:700}img.rounded-circle{border-radius:50%;object-fit:cover}
.sigs{display:flex;justify-content:space-between;margin-top:26px;page-break-inside:avoid}.sig{width:30%;text-align:center}.sigs.n1{justify-content:flex-end}.sigs.n1 .sig,.sigs.n2 .sig{width:40%}
.lettre span[style*="fff3cd"]{background:none!important}.sig .sl{font-weight:700;text-decoration:underline}.sig .sp{height:<?= !empty($compact) ? '45px' : '75px' ?>}.sig .sn{font-size:9pt}
.lettre{font-family:"Times New Roman",serif;font-size:12pt;line-height:1.6;text-align:justify}.right{text-align:right}
.copy{border:1px solid #9aa;padding:8px 10px;position:relative}.copy .ex{position:absolute;top:-9px;right:10px;background:#fff;padding:0 6px;font-size:8.5pt;font-weight:700;color:#4d5191}
.copy table.info{font-size:9pt}.cut{text-align:center;color:#999;margin:14px 0;font-size:8pt;white-space:nowrap;overflow:hidden}
.annule{color:#c00;font-weight:800;font-size:18pt;text-align:center;border:3px solid #c00;transform:rotate(-6deg);width:200px;margin:10px auto}
.foot{position:absolute;bottom:6mm;left:12mm;right:12mm;font-size:7.5pt;color:#777;text-align:center;border-top:1px solid #ccc;padding-top:3px}
.txt{text-align:justify}.c{text-align:center}.small{font-size:9pt}
.toolbar{position:sticky;top:0;background:#4d5191;padding:8px;text-align:center;z-index:9}.toolbar button{background:#fff;border:0;padding:7px 16px;border-radius:6px;margin:0 4px;cursor:pointer;font-weight:600}
@media print{body{background:#fff}.page{margin:0;box-shadow:none;width:auto;min-height:0;padding:0}.toolbar{display:none}.foot{position:fixed;bottom:0;left:0;right:0}}
</style></head>
<body>
<div class="toolbar"><button onclick="window.print()">🖨 Imprimer / Enregistrer en PDF</button><button onclick="window.close()">Fermer</button></div>
<div class="page">
  <div class="head">
    <img src="<?= APP_LOGO ?>" alt="">
    <div class="ent"><b><?= e(param('entreprise_nom', APP_CLIENT)) ?></b><div class="rs"><?= e(param('entreprise_raison')) ?></div><div><?= e(param('entreprise_adresse')) ?></div><div>Tél. <?= e(param('entreprise_telephone')) ?> · <?= e(param('entreprise_email')) ?></div></div>
    <?php if ($ref): ?><div class="ref">Réf. : <b><?= e($ref) ?></b></div><?php endif; ?>
  </div>
  <h1><?= e($title) ?></h1>
  <?= $body ?>
  <?= $sigDoc ? sig_block($sigDoc) : '' ?>
  <div class="foot"><?= e(param('entreprise_nom', APP_CLIENT)) ?> — <?= e(APP_NAME) ?> · Document généré le <?= date('d/m/Y H:i') ?> par <?= e(current_user()['nom']) ?></div>
</div>
</body></html>
