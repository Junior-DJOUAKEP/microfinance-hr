<?php
/**
 * Fonctions métier RH : personnel, congés, permissions, alertes, lettres.
 */

const PERSONNEL_SQL = "SELECT p.*, s.libelle AS statut, s.code AS statut_code, s.droit_conges,
        po.libelle AS poste, po.niveau AS poste_niveau, a.nom AS agence, a.code AS agence_code, a.is_dg,
        sv.nom AS service, v.nom AS ville, r.nom AS region
    FROM personnel p
    JOIN statuts s ON s.id = p.statut_id
    JOIN agences a ON a.id = p.agence_id
    JOIN villes v ON v.id = a.ville_id
    JOIN regions r ON r.id = v.region_id
    LEFT JOIN postes po ON po.id = p.poste_id
    LEFT JOIN services sv ON sv.id = p.service_id";

function personnel_get(int $id, bool $withDeleted = false): ?array
{
    return row(PERSONNEL_SQL . ' WHERE p.id = ?' . ($withDeleted ? '' : ' AND p.deleted_at IS NULL'), [$id]);
}

function statuts_list(): array { return rows('SELECT * FROM statuts ORDER BY ordre'); }
function services_list(): array { return rows('SELECT * FROM services WHERE actif = 1 ORDER BY nom'); }
function agences_list(bool $all = false): array
{
    return rows('SELECT a.*, v.nom AS ville, r.nom AS region FROM agences a JOIN villes v ON v.id=a.ville_id JOIN regions r ON r.id=v.region_id'
        . ($all ? '' : ' WHERE a.actif = 1') . ' ORDER BY a.is_dg DESC, r.nom, v.nom, a.nom');
}
function postes_list(): array
{
    return rows('SELECT p.*, s.nom AS service, sup.libelle AS superieur FROM postes p LEFT JOIN services s ON s.id=p.service_id LEFT JOIN postes sup ON sup.id=p.superieur_id WHERE p.deleted_at IS NULL AND p.actif=1 ORDER BY p.niveau, p.libelle');
}

function statut_badge(string $code, string $label): string
{
    $c = ['STAGE_ACAD' => 'info', 'STAGE_PRO' => 'primary', 'ESSAI' => 'warning', 'EMPLOYE' => 'success', 'COLLECTEUR' => 'secondary'][$code] ?? 'dark';
    return '<span class="badge text-bg-' . $c . '">' . e($label) . '</span>';
}

function civilite(array $p): string
{
    return $p['sexe'] === 'F' ? 'Madame' : 'Monsieur';
}

// ---------------------------------------------------------------- Durées
function anciennete(?string $from, ?string $to = null): string
{
    if (!$from) return '—';
    $a = new DateTime($from);
    $b = new DateTime($to ?: 'today');
    if ($b < $a) return '0 mois';
    $d = $a->diff($b);
    $parts = [];
    if ($d->y) $parts[] = $d->y . ' an' . ($d->y > 1 ? 's' : '');
    if ($d->m) $parts[] = $d->m . ' mois';
    if (!$parts) $parts[] = $d->days . ' jour' . ($d->days > 1 ? 's' : '');
    return implode(' ', $parts);
}

function age(?string $dn): ?int
{
    return $dn ? (new DateTime($dn))->diff(new DateTime('today'))->y : null;
}

function date_retraite(array $p): ?string
{
    if (empty($p['date_naissance'])) return null;
    return (new DateTime($p['date_naissance']))->modify('+' . (int)param('retraite_age', 60) . ' years')->format('Y-m-d');
}

function next_reference(string $prefix, string $table): string
{
    $y = date('Y');
    $max = (int)val("SELECT MAX(CAST(SUBSTRING_INDEX(reference, '-', -1) AS UNSIGNED)) FROM $table WHERE reference LIKE ?", [$prefix . '-' . $y . '-%']);
    return sprintf('%s-%s-%04d', $prefix, $y, $max + 1);
}

function generate_matricule(int $agenceId, string $dateEntree): string
{
    $code = val('SELECT code FROM agences WHERE id = ?', [$agenceId]) ?: 'XX';
    $prefix = param('matricule_prefixe', APP_CLIENT);
    $seq = (int)val("SELECT MAX(CAST(SUBSTRING_INDEX(matricule, '-', -1) AS UNSIGNED)) FROM personnel") + 1;
    do {
        $m = sprintf('%s-%s-%s-%04d', $prefix, $code, substr($dateEntree, 0, 4), $seq++);
    } while (val('SELECT COUNT(*) FROM personnel WHERE matricule = ?', [$m]));
    return $m;
}

// ---------------------------------------------------------------- Jours fériés / jours ouvrables
function easter_ts(int $y): int
{
    $a = $y % 19; $b = intdiv($y, 100); $c = $y % 100; $d = intdiv($b, 4); $e = $b % 4;
    $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3); $h = (19 * $a + $b - $d - $g + 15) % 30;
    $i = intdiv($c, 4); $k = $c % 4; $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
    $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    return mktime(0, 0, 0, $month, $day, $y);
}

/** Liste des jours fériés d'une année : ['Y-m-d' => libellé]. */
function jours_feries_annee(int $y): array
{
    static $cache = [];
    if (isset($cache[$y])) return $cache[$y];
    $out = [];
    foreach (rows('SELECT * FROM jours_feries') as $j) {
        if ($j['recurrent']) $out[$y . substr($j['date_ferie'], 4)] = $j['libelle'];
        elseif ((int)substr($j['date_ferie'], 0, 4) === $y) $out[$j['date_ferie']] = $j['libelle'];
    }
    $e = easter_ts($y);
    $out[date('Y-m-d', $e - 2 * 86400)] = 'Vendredi Saint';
    $out[date('Y-m-d', strtotime('+39 days', $e))] = 'Ascension';
    ksort($out);
    return $cache[$y] = $out;
}

function is_jour_ouvrable(string $date): bool
{
    $w = (int)date('w', strtotime($date));
    if ($w === 0) return false;
    if ($w === 6 && param('conges_exclure_samedi', '0') === '1') return false;
    return !isset(jours_feries_annee((int)substr($date, 0, 4))[$date]);
}

function count_jours(string $debut, string $fin, string $mode = 'OUVRABLES'): int
{
    $a = new DateTime($debut);
    $b = new DateTime($fin);
    if ($b < $a) return 0;
    if ($mode === 'CALENDAIRES') return $a->diff($b)->days + 1;
    $n = 0;
    for ($d = clone $a; $d <= $b; $d->modify('+1 day')) if (is_jour_ouvrable($d->format('Y-m-d'))) $n++;
    return $n;
}

function date_reprise(string $fin): string
{
    $d = new DateTime($fin);
    do { $d->modify('+1 day'); } while (!is_jour_ouvrable($d->format('Y-m-d')));
    return $d->format('Y-m-d');
}

// ---------------------------------------------------------------- Congés
/**
 * Situation de congés d'un agent.
 * Éligibilité : statut avec droit aux congés + N ans (paramètre) depuis la date de confirmation.
 * Acquisition : jours/mois (Code du travail : 1,5 j ouvrable/mois) + majoration d'ancienneté ;
 * les jours non pris sont reportés.
 */
function conges_info(array $p): array
{
    $r = ['droit' => (bool)$p['droit_conges'], 'eligible' => false, 'date_eligibilite' => null,
          'acquis' => 0.0, 'pris' => 0.0, 'solde' => 0.0, 'raison' => ''];
    if (!$r['droit']) { $r['raison'] = 'Le statut « ' . $p['statut'] . ' » n\'ouvre pas droit aux congés annuels.'; return $r; }
    if (empty($p['date_confirmation'])) { $r['raison'] = 'Date de confirmation en tant qu\'employé(e) non renseignée.'; return $r; }

    $conf = new DateTime($p['date_confirmation']);
    $end = new DateTime(!empty($p['date_sortie']) ? $p['date_sortie'] : 'today');
    $ans = (int)param('conges_eligibilite_ans', 2);
    $r['date_eligibilite'] = (clone $conf)->modify("+$ans years")->format('Y-m-d');

    if ($end >= $conf) {
        $diff = $conf->diff($end);
        $months = $diff->y * 12 + $diff->m;
        $acq = $months * (float)param('conges_jours_par_mois', 1.5);
        $maj = (float)param('conges_majoration_jours', 2);
        $per = max(1, (int)param('conges_majoration_periode', 5));
        for ($k = 1; $k <= $diff->y; $k++) $acq += $maj * intdiv($k, $per);
        $r['acquis'] = round($acq, 1);
    }
    $r['pris'] = (float)val('SELECT COALESCE(SUM(c.nb_jours),0) FROM conges c JOIN types_conges t ON t.id=c.type_conge_id WHERE c.personnel_id=? AND c.statut="VALIDE" AND t.deductible=1', [$p['id']]);
    $r['solde'] = round($r['acquis'] + (float)$p['solde_conges_initial'] - $r['pris'], 1);
    $r['eligible'] = (new DateTime('today')) >= new DateTime($r['date_eligibilite']);
    if (!$r['eligible']) $r['raison'] = 'Éligible aux congés annuels à partir du ' . fdate($r['date_eligibilite']) . ' (' . $ans . ' ans après la confirmation).';
    return $r;
}

// ---------------------------------------------------------------- Permissions
/** Heures de travail couvertes par une permission (fenêtre de travail des jours ouvrables). */
function permission_heures(string $depart, string $retour): float
{
    $a = new DateTime($depart);
    $b = new DateTime($retour);
    if ($b <= $a) return 0;
    $hpj = (float)param('heures_par_jour', 8);
    [$hd, $md] = array_map('intval', explode(':', param('heure_debut_travail', '08:00')));
    [$hf, $mf] = array_map('intval', explode(':', param('heure_fin_travail', '17:00')));
    $total = 0.0;
    for ($d = (clone $a)->setTime(0, 0); $d <= $b; $d->modify('+1 day')) {
        if (!is_jour_ouvrable($d->format('Y-m-d'))) continue;
        $ws = (clone $d)->setTime($hd, $md);
        $we = (clone $d)->setTime($hf, $mf);
        $s = max($ws->getTimestamp(), $a->getTimestamp());
        $e = min($we->getTimestamp(), $b->getTimestamp());
        if ($e > $s) $total += min($hpj, ($e - $s) / 3600);
    }
    if ($total == 0) $total = ($b->getTimestamp() - $a->getTimestamp()) / 3600; // hors horaires
    return round($total, 2);
}

function fmt_heures(float $h): string
{
    $hpj = (float)param('heures_par_jour', 8);
    $j = (int)floor($h / $hpj + 1e-9);
    $rest = $h - $j * $hpj;
    $hh = (int)floor($rest + 1e-9);
    $mm = (int)round(($rest - $hh) * 60);
    $out = [];
    if ($j) $out[] = $j . ' j';
    if ($hh) $out[] = $hh . ' h';
    if ($mm) $out[] = $mm . ' min';
    return $out ? implode(' ', $out) : '0 h';
}

function permissions_utilisees(int $pid, int $year, int $excludeId = 0): float
{
    return (float)val('SELECT COALESCE(SUM(duree_heures),0) FROM permissions WHERE personnel_id=? AND statut="VALIDE" AND YEAR(date_depart)=? AND id<>?', [$pid, $year, $excludeId]);
}

function permission_plafond_heures(): float
{
    return (float)param('permission_plafond_jours', 10) * (float)param('heures_par_jour', 8);
}

// ---------------------------------------------------------------- Dossier / checklist
function dossier_stats(int $pid): array
{
    $r = row('SELECT COUNT(*) total, COALESCE(SUM(fourni),0) fournis FROM personnel_checklist WHERE personnel_id=?', [$pid]);
    $r['complet'] = $r['total'] > 0 && $r['total'] == $r['fournis'];
    return $r;
}

function signataires(string $docType): array
{
    return rows('SELECT * FROM signataires WHERE doc_type = ? ORDER BY ordre', [$docType]);
}

// ---------------------------------------------------------------- Carrière
function types_evenements(): array
{
    return [
        'ENTREE' => ['Entrée dans l\'entreprise', 'bi-box-arrow-in-right', 'primary'],
        'CHANGEMENT_STATUT' => ['Changement de statut', 'bi-arrow-repeat', 'info'],
        'RENOUVELLEMENT_ESSAI' => ['Renouvellement de la période d\'essai', 'bi-hourglass-split', 'warning'],
        'CONFIRMATION' => ['Confirmation en tant qu\'employé(e)', 'bi-patch-check', 'success'],
        'PROMOTION' => ['Promotion / changement de poste', 'bi-graph-up-arrow', 'success'],
        'MUTATION' => ['Mutation (changement d\'agence)', 'bi-geo-alt', 'primary'],
        'CHANGEMENT_SERVICE' => ['Changement de service', 'bi-diagram-2', 'info'],
        'CONTRAT' => ['Changement de contrat (CDD/CDI)', 'bi-file-earmark-text', 'secondary'],
        'AUTRE' => ['Autre événement', 'bi-bookmark', 'secondary'],
        'DEPART' => ['Départ de l\'entreprise', 'bi-box-arrow-right', 'danger'],
        'REINTEGRATION' => ['Réintégration', 'bi-arrow-counterclockwise', 'success'],
    ];
}

function types_depart(): array
{
    return ['DEMISSION' => 'Démission', 'LICENCIEMENT' => 'Licenciement', 'FIN_CDD' => 'Fin de contrat (CDD)',
        'FIN_STAGE' => 'Fin de stage', 'FIN_ESSAI' => 'Fin de période d\'essai (non concluante)',
        'RUPTURE' => 'Rupture du contrat', 'RETRAITE' => 'Départ à la retraite', 'DECES' => 'Décès',
        'ABANDON' => 'Abandon de poste', 'AUTRE' => 'Autre'];
}

function categories_documents(): array
{
    return [
        'PERSONNEL' => ['Dossier personnel', 'bi-person-vcard', 'PDF regroupant toutes les pièces du dossier personnel', EXT_PDF],
        'OUVERTURE_COMPTE' => ['Ouverture de compte', 'bi-bank', 'PDF du dossier d\'ouverture de compte de l\'employé', EXT_PDF],
        'CREDIT' => ['Crédit bancaire', 'bi-cash-coin', 'PDF du dossier de crédit / prêt de l\'employé', EXT_PDF],
        'AUTRE' => ['Autres documents', 'bi-folder-plus', 'Tout autre document (sanction, note, pièce oubliée…) : PDF, Word, Excel, CSV, TXT, PowerPoint, photos, audio, archives ZIP…', EXT_AUTRE],
    ];
}

// ---------------------------------------------------------------- Lettres
function lettre_variables(array $p): array
{
    $dep = row('SELECT * FROM departs WHERE personnel_id = ?', [$p['id']]);
    return [
        'civilite' => civilite($p), 'nom_complet' => nom_complet($p), 'nom' => mb_strtoupper($p['nom']),
        'prenoms' => $p['prenoms'] ?? '', 'matricule' => $p['matricule'], 'date_naissance' => fdate($p['date_naissance']),
        'lieu_naissance' => $p['lieu_naissance'] ?? '', 'cni' => $p['cni'] ?? '', 'adresse' => $p['adresse'] ?? '',
        'telephone' => $p['telephone'] ?? '', 'poste' => $p['poste'] ?? '', 'agence' => $p['agence'],
        'service' => $p['service'] ?? '', 'statut' => $p['statut'], 'date_entree' => fdate($p['date_entree']),
        'date_confirmation' => fdate($p['date_confirmation']), 'date_fin_essai' => fdate($p['date_fin_essai']),
        'date_debut_stage' => fdate($p['date_debut_stage']), 'date_fin_stage' => fdate($p['date_fin_stage']),
        'ecole' => $p['ecole'] ?? '', 'filiere' => $p['filiere'] ?? '', 'type_contrat' => $p['type_contrat'] === 'CDD' ? 'déterminée (CDD) jusqu\'au ' . fdate($p['date_fin_contrat']) : 'indéterminée (CDI)',
        'date_fin_contrat' => fdate($p['date_fin_contrat']),
        'date_sortie' => fdate($p['date_sortie'] ?: ($dep['date_depart'] ?? null)) ?: '……………',
        'motif_sortie' => $dep ? (types_depart()[$dep['type_depart']] ?? $dep['type_depart']) : '……………',
        'anciennete' => anciennete($p['date_entree'], $p['date_sortie']),
        'date_jour' => fdate_long(date('Y-m-d')), 'ville' => param('entreprise_ville', 'Douala'),
        'entreprise' => param('entreprise_nom', APP_CLIENT), 'entreprise_adresse' => param('entreprise_adresse', ''),
    ];
}

function render_lettre(string $tpl, array $vars): string
{
    // Une information absente de la fiche est remplacée par des pointillés à compléter
    return preg_replace_callback('/\{\{\s*(\w+)\s*\}\}/', function ($m) use ($vars) {
        if (!array_key_exists($m[1], $vars)) return $m[0];
        return trim((string)$vars[$m[1]]) === '' ? '<span style="background:#fff3cd">……………</span>' : e($vars[$m[1]]);
    }, $tpl);
}

// ---------------------------------------------------------------- Absences & alertes
function absents_aujourdhui(): array
{
    $today = date('Y-m-d');
    $c = rows("SELECT p.id, p.nom, p.prenoms, p.sexe, p.photo, p.matricule, a.nom agence, t.libelle motif, c.date_debut debut, c.date_fin fin, 'conge' type
        FROM conges c JOIN personnel p ON p.id=c.personnel_id JOIN agences a ON a.id=p.agence_id JOIN types_conges t ON t.id=c.type_conge_id
        WHERE c.statut='VALIDE' AND ? BETWEEN c.date_debut AND c.date_fin AND p.deleted_at IS NULL", [$today]);
    $pm = rows("SELECT p.id, p.nom, p.prenoms, p.sexe, p.photo, p.matricule, a.nom agence, COALESCE(m.libelle,'Permission') motif, pe.date_depart debut, pe.date_retour_prevue fin, 'permission' type
        FROM permissions pe JOIN personnel p ON p.id=pe.personnel_id JOIN agences a ON a.id=p.agence_id LEFT JOIN motifs_permission m ON m.id=pe.motif_id
        WHERE pe.statut='VALIDE' AND DATE(pe.date_depart) <= ? AND DATE(pe.date_retour_prevue) >= ? AND (pe.date_retour_effectif IS NULL OR DATE(pe.date_retour_effectif) >= ?) AND p.deleted_at IS NULL", [$today, $today, $today]);
    return array_merge($c, $pm);
}

function compute_alertes(): array
{
    $t = date('Y-m-d');
    $base = PERSONNEL_SQL . ' WHERE p.actif=1 AND p.deleted_at IS NULL';
    $g = [];

    $n = (int)param('alerte_essai_jours', 15);
    $g[] = ['Fin de période d\'essai', 'bi-hourglass-split', 'warning', array_map(fn($p) => [$p, 'Fin d\'essai le ' . fdate($p['date_fin_essai']), $p['date_fin_essai']],
        rows($base . " AND s.code='ESSAI' AND p.date_fin_essai IS NOT NULL AND p.date_fin_essai <= DATE_ADD(?, INTERVAL ? DAY) ORDER BY p.date_fin_essai", [$t, $n]))];

    $n = (int)param('alerte_stage_jours', 15);
    $g[] = ['Fin de stage', 'bi-mortarboard', 'info', array_map(fn($p) => [$p, 'Fin de stage le ' . fdate($p['date_fin_stage']), $p['date_fin_stage']],
        rows($base . " AND s.code IN ('STAGE_ACAD','STAGE_PRO') AND p.date_fin_stage IS NOT NULL AND p.date_fin_stage <= DATE_ADD(?, INTERVAL ? DAY) ORDER BY p.date_fin_stage", [$t, $n]))];

    $n = (int)param('alerte_cdd_jours', 30);
    $g[] = ['Fin de CDD', 'bi-file-earmark-x', 'danger', array_map(fn($p) => [$p, 'CDD jusqu\'au ' . fdate($p['date_fin_contrat']), $p['date_fin_contrat']],
        rows($base . " AND p.type_contrat='CDD' AND p.date_fin_contrat IS NOT NULL AND p.date_fin_contrat <= DATE_ADD(?, INTERVAL ? DAY) ORDER BY p.date_fin_contrat", [$t, $n]))];

    $n = (int)param('alerte_cni_jours', 60);
    $g[] = ['CNI expirée ou bientôt expirée', 'bi-person-badge', 'danger', array_map(fn($p) => [$p, ($p['cni_expiration'] < $t ? 'Expirée depuis le ' : 'Expire le ') . fdate($p['cni_expiration']), $p['cni_expiration']],
        rows($base . ' AND p.cni_expiration IS NOT NULL AND p.cni_expiration <= DATE_ADD(?, INTERVAL ? DAY) ORDER BY p.cni_expiration', [$t, $n]))];

    $age = (int)param('retraite_age', 60);
    $g[] = ['Départs à la retraite (12 mois)', 'bi-sunset', 'secondary', array_map(function ($p) use ($age) {
        $dr = date_retraite($p);
        $m = (int)round((strtotime($dr) - time()) / (30.44 * 86400));
        return [$p, 'Retraite le ' . fdate($dr) . ($m > 0 ? " (dans $m mois)" : ' (atteinte)'), $dr];
    }, rows($base . ' AND p.date_naissance IS NOT NULL AND DATE_ADD(p.date_naissance, INTERVAL ? YEAR) <= DATE_ADD(?, INTERVAL 12 MONTH) ORDER BY p.date_naissance', [$age, $t]))];

    $g[] = ['Dossiers incomplets', 'bi-folder-x', 'warning', array_map(fn($p) => [$p, $p['manquants'] . ' pièce(s) manquante(s)', null],
        rows("SELECT x.*, (SELECT COUNT(*) FROM personnel_checklist c WHERE c.personnel_id=x.id AND c.fourni=0) manquants FROM (" . $base . ") x HAVING manquants > 0 ORDER BY manquants DESC"))];

    $ans = (int)param('conges_eligibilite_ans', 2);
    $g[] = ['Deviennent éligibles aux congés (30 j)', 'bi-calendar-check', 'success', array_map(fn($p) => [$p, 'Éligible le ' . fdate(date('Y-m-d', strtotime($p['date_confirmation'] . " +$ans years"))), null],
        rows($base . ' AND s.droit_conges=1 AND p.date_confirmation IS NOT NULL AND DATE_ADD(p.date_confirmation, INTERVAL ? YEAR) BETWEEN ? AND DATE_ADD(?, INTERVAL 30 DAY)', [$ans, $t, $t]))];

    $g[] = ['Retours de permission non confirmés', 'bi-door-open', 'danger', array_map(fn($p) => [$p, 'Retour prévu le ' . fdate($p['date_retour_prevue'], true) . ' — ' . $p['reference'], null],
        rows(str_replace('FROM personnel p', 'FROM permissions pe JOIN personnel p ON p.id = pe.personnel_id', str_replace('SELECT p.*', 'SELECT p.*, pe.date_retour_prevue, pe.reference', PERSONNEL_SQL))
            . ' WHERE pe.statut="VALIDE" AND pe.date_retour_effectif IS NULL AND pe.date_retour_prevue < NOW() AND pe.date_retour_prevue >= DATE_SUB(NOW(), INTERVAL 15 DAY) AND p.deleted_at IS NULL'))];

    $g[] = ['Reprises de congé (7 jours)', 'bi-calendar2-week', 'primary', array_map(fn($p) => [$p, 'Reprise le ' . fdate($p['date_reprise']) . ' — ' . $p['reference'], null],
        rows(str_replace('FROM personnel p', 'FROM conges c JOIN personnel p ON p.id = c.personnel_id', str_replace('SELECT p.*', 'SELECT p.*, c.date_reprise, c.reference', PERSONNEL_SQL))
            . ' WHERE c.statut="VALIDE" AND c.date_retour_effectif IS NULL AND c.date_reprise BETWEEN ? AND DATE_ADD(?, INTERVAL 7 DAY) AND p.deleted_at IS NULL', [$t, $t]))];

    return array_map(fn($x) => ['titre' => $x[0], 'icon' => $x[1], 'color' => $x[2], 'items' => $x[3]], $g);
}

/** Construit la requête filtrée (réutilisée pour l'export et l'impression). */
function personnel_filtre(array $g): array
{
    $w = ['p.deleted_at IS NULL'];
    $pr = [];
    $etat = $g['etat'] ?? 'actif';
    if ($etat === 'actif') $w[] = 'p.actif = 1';
    elseif ($etat === 'sortis') $w[] = 'p.actif = 0';
    if (!empty($g['q'])) {
        $w[] = '(p.nom LIKE ? OR p.prenoms LIKE ? OR p.matricule LIKE ? OR p.cni LIKE ? OR p.telephone LIKE ? OR CONCAT(p.nom," ",p.prenoms) LIKE ?)';
        array_push($pr, ...array_fill(0, 6, '%' . trim($g['q']) . '%'));
    }
    foreach (['statut' => 'p.statut_id', 'agence' => 'p.agence_id', 'poste' => 'p.poste_id', 'service' => 'p.service_id', 'region' => 'r.id'] as $k => $col) {
        if (!empty($g[$k])) { $w[] = "$col = ?"; $pr[] = (int)$g[$k]; }
    }
    if (!empty($g['sexe'])) { $w[] = 'p.sexe = ?'; $pr[] = $g['sexe'] === 'F' ? 'F' : 'M'; }
    if (($g['dossier'] ?? '') === 'incomplet') $w[] = 'EXISTS (SELECT 1 FROM personnel_checklist c WHERE c.personnel_id=p.id AND c.fourni=0)';
    if (($g['dossier'] ?? '') === 'complet') $w[] = 'NOT EXISTS (SELECT 1 FROM personnel_checklist c WHERE c.personnel_id=p.id AND c.fourni=0)';
    $tri = ['nom' => 'p.nom, p.prenoms', 'entree' => 'p.date_entree DESC', 'agence' => 'a.nom, p.nom', 'matricule' => 'p.matricule'][$g['tri'] ?? 'nom'] ?? 'p.nom, p.prenoms';
    return [PERSONNEL_SQL . ' WHERE ' . implode(' AND ', $w) . ' ORDER BY ' . $tri, $pr];
}
