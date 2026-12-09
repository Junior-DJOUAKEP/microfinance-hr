<?php
/**
 * Données initiales de MicroFinance HR (paramètres, référentiels, modèles de lettres).
 */
function seed_database(PDO $db, bool $demo = false): void
{
    // ---------- Paramètres ----------
    $params = [
        'entreprise_nom'        => 'DEMO MICROFINANCE',
        'entreprise_raison'     => 'Établissement de Microfinance',
        'entreprise_adresse'    => 'B.P. ---- Douala, Cameroun',
        'entreprise_telephone'  => '(+237) 6XX XX XX XX',
        'entreprise_email'      => 'contact@exemple.cm',
        'entreprise_ville'      => 'Douala',
        'matricule_prefixe'     => 'MFH',
        'conges_jours_par_mois' => '1.5',
        'conges_majoration_jours' => '2',
        'conges_majoration_periode' => '5',
        'conges_eligibilite_ans' => '2',
        'conges_exclure_samedi' => '0',
        'permission_plafond_jours' => '10',
        'heures_par_jour'       => '8',
        'heure_debut_travail'   => '08:00',
        'heure_fin_travail'     => '17:00',
        'retraite_age'          => '60',
        'alerte_essai_jours'    => '15',
        'alerte_stage_jours'    => '15',
        'alerte_cdd_jours'      => '30',
        'alerte_cni_jours'      => '60',
        'upload_max_mo'         => '20',
        'backup_auto'           => '1',
        'backup_auto_garder'    => '7',
        'db_version'            => '3',
    ];
    if (!function_exists('backup_params_defaut')) require_once dirname(__DIR__) . '/includes/migrations.php';
    $params += backup_params_defaut();
    $st = $db->prepare('INSERT IGNORE INTO parametres (cle, valeur) VALUES (?, ?)');
    foreach ($params as $k => $v) $st->execute([$k, $v]);

    // ---------- Régions & villes ----------
    $regions = [
        'Adamaoua' => ['Ngaoundéré', 'Meiganga', 'Tibati'],
        'Centre' => ['Yaoundé', 'Mbalmayo', 'Obala', 'Bafia'],
        'Est' => ['Bertoua', 'Batouri', 'Abong-Mbang'],
        'Extrême-Nord' => ['Maroua', 'Kousséri', 'Mokolo'],
        'Littoral' => ['Douala', 'Nkongsamba', 'Édéa', 'Loum'],
        'Nord' => ['Garoua', 'Guider', 'Figuil'],
        'Nord-Ouest' => ['Bamenda', 'Kumbo', 'Wum'],
        'Ouest' => ['Bafoussam', 'Dschang', 'Mbouda', 'Bangangté', 'Foumban'],
        'Sud' => ['Ebolowa', 'Kribi', 'Sangmélima'],
        'Sud-Ouest' => ['Buea', 'Limbé', 'Kumba'],
    ];
    $sr = $db->prepare('INSERT INTO regions (nom) VALUES (?)');
    $sv = $db->prepare('INSERT INTO villes (region_id, nom) VALUES (?, ?)');
    foreach ($regions as $r => $villes) {
        $sr->execute([$r]);
        $rid = (int)$db->lastInsertId();
        foreach ($villes as $v) $sv->execute([$rid, $v]);
    }
    $douala = (int)$db->query("SELECT id FROM villes WHERE nom='Douala'")->fetchColumn();

    // ---------- Direction Générale ----------
    $db->prepare('INSERT INTO agences (ville_id, nom, code, is_dg) VALUES (?, ?, ?, 1)')
       ->execute([$douala, 'Direction Générale', 'DG']);

    // ---------- Services (DG) ----------
    $services = ['Direction Générale', 'Ressources Humaines', 'Comptabilité & Finances',
                 'Exploitation & Crédit', 'Audit & Contrôle Interne', 'Informatique', 'Moyens Généraux'];
    $ss = $db->prepare('INSERT INTO services (nom) VALUES (?)');
    foreach ($services as $s) $ss->execute([$s]);
    $svc = fn($n) => (int)$db->query('SELECT id FROM services WHERE nom=' . $db->quote($n))->fetchColumn();

    // ---------- Statuts + checklists ----------
    $statuts = [
        ['STAGE_ACAD', 'Stagiaire académique', 0, ['Demande de stage', 'Copie CNI', 'Certificat de scolarité', 'Lettre de recommandation / convention de l\'école', 'Photo 4x4', 'Plan de localisation']],
        ['STAGE_PRO', 'Stagiaire professionnel', 0, ['Demande de stage', 'Curriculum Vitae', 'Copie CNI', 'Copie du diplôme', 'Acte de naissance', 'Photo 4x4', 'Plan de localisation']],
        ['ESSAI', 'Période d\'essai', 0, ['Curriculum Vitae', 'Lettre de motivation', 'Copie CNI', 'Acte de naissance', 'Copie des diplômes', 'Extrait de casier judiciaire', 'Certificat médical', 'Photos 4x4', 'Plan de localisation']],
        ['EMPLOYE', 'Employé(e)', 1, ['Curriculum Vitae', 'Copie CNI', 'Acte de naissance', 'Copie des diplômes', 'Extrait de casier judiciaire', 'Certificat médical', 'Contrat de travail signé', 'Photos 4x4', 'Plan de localisation', 'Actes de mariage / naissance des enfants (le cas échéant)']],
        ['COLLECTEUR', 'Collecteur(trice)', 1, ['Copie CNI', 'Acte de naissance', 'Extrait de casier judiciaire', 'Certificat médical', 'Reçu de versement de la caution', 'Contrat signé', 'Photos 4x4', 'Plan de localisation']],
    ];
    $st = $db->prepare('INSERT INTO statuts (code, libelle, droit_conges, ordre) VALUES (?, ?, ?, ?)');
    $sc = $db->prepare('INSERT INTO checklist_items (statut_id, libelle, ordre) VALUES (?, ?, ?)');
    foreach ($statuts as $i => [$code, $lib, $dc, $items]) {
        $st->execute([$code, $lib, $dc, $i + 1]);
        $sid = (int)$db->lastInsertId();
        foreach ($items as $j => $it) $sc->execute([$sid, $it, $j + 1]);
    }

    // ---------- Postes ----------
    $ip = $db->prepare('INSERT INTO postes (libelle, niveau, service_id, superieur_id) VALUES (?, ?, ?, ?)');
    $add = function ($lib, $niv, $svcName, $sup) use ($ip, $db, $svc) {
        $ip->execute([$lib, $niv, $svcName ? $svc($svcName) : null, $sup]);
        return (int)$db->lastInsertId();
    };
    $dg   = $add('Directeur Général', 'DG', 'Direction Générale', null);
    $add('Assistant(e) de Direction', 'DG', 'Direction Générale', $dg);
    $rrh  = $add('Responsable des Ressources Humaines', 'DG', 'Ressources Humaines', $dg);
    $add('Assistant(e) RH', 'DG', 'Ressources Humaines', $rrh);
    $daf  = $add('Chef Comptable', 'DG', 'Comptabilité & Finances', $dg);
    $add('Comptable', 'DG', 'Comptabilité & Finances', $daf);
    $dex  = $add('Directeur de l\'Exploitation', 'DG', 'Exploitation & Crédit', $dg);
    $add('Analyste Crédit', 'DG', 'Exploitation & Crédit', $dex);
    $add('Auditeur Interne', 'DG', 'Audit & Contrôle Interne', $dg);
    $add('Responsable Informatique', 'DG', 'Informatique', $dg);
    $ca   = $add('Chef d\'Agence', 'AGENCE', null, $dex);
    $add('Chargé(e) de Clientèle', 'AGENCE', null, $ca);
    $add('Caissier(e)', 'AGENCE', null, $ca);
    $add('Agent de Crédit', 'AGENCE', null, $ca);
    $add('Collecteur(trice)', 'AGENCE', null, $ca);
    $add('Agent d\'entretien', 'AGENCE', null, $ca);
    $add('Agent de sécurité', 'AGENCE', null, $ca);

    // ---------- Types de congés (base légale modifiable) ----------
    $tc = $db->prepare('INSERT INTO types_conges (libelle, deductible, soumis_eligibilite, duree_max_jours, mode_calcul) VALUES (?, ?, ?, ?, ?)');
    foreach ([
        ['Congé annuel', 1, 1, null, 'OUVRABLES'],
        ['Congé de maternité', 0, 0, 98, 'CALENDAIRES'],
        ['Congé de maladie (certificat médical)', 0, 0, null, 'CALENDAIRES'],
        ['Congé exceptionnel - Mariage du travailleur', 0, 0, 3, 'OUVRABLES'],
        ['Congé exceptionnel - Naissance d\'un enfant', 0, 0, 2, 'OUVRABLES'],
        ['Congé exceptionnel - Décès (conjoint, enfant, parent)', 0, 0, 3, 'OUVRABLES'],
    ] as $r) $tc->execute($r);

    // ---------- Jours fériés fixes (Cameroun) ----------
    $jf = $db->prepare('INSERT INTO jours_feries (libelle, date_ferie, recurrent) VALUES (?, ?, 1)');
    foreach ([
        ['Nouvel An', '2000-01-01'], ['Fête de la Jeunesse', '2000-02-11'],
        ['Fête du Travail', '2000-05-01'], ['Fête Nationale', '2000-05-20'],
        ['Assomption', '2000-08-15'], ['Noël', '2000-12-25'],
    ] as $r) $jf->execute($r);

    // ---------- Motifs de permission ----------
    $mp = $db->prepare('INSERT INTO motifs_permission (libelle) VALUES (?)');
    foreach (['Raison personnelle', 'Santé / Rendez-vous médical', 'Événement familial', 'Démarche administrative', 'Décès d\'un proche', 'Autre'] as $m) $mp->execute([$m]);

    // ---------- Éléments de la checklist de sortie ----------
    $es = $db->prepare('INSERT INTO elements_sortie (libelle) VALUES (?)');
    foreach (['Badge', 'Clés (bureau / coffre)', 'Ordinateur', 'Téléphone de service', 'Uniforme / tenue', 'Carnet de collecte / TPE', 'Documents de l\'entreprise'] as $e) $es->execute([$e]);

    // ---------- Modèles de lettres ----------
    $tpl = lettres_modeles_defaut();
    $lm = $db->prepare('INSERT INTO lettre_modeles (code, titre, contenu) VALUES (?, ?, ?)');
    foreach ($tpl as $code => [$titre, $contenu]) $lm->execute([$code, $titre, $contenu]);

    // ---------- Signataires par document ----------
    $sig = $db->prepare('INSERT INTO signataires (doc_type, ordre, libelle) VALUES (?, ?, ?)');
    $sigs = [
        'permission' => ['L\'employé(e)', 'Le Responsable RH'],
        'conge' => ['L\'employé(e)', 'Le Responsable RH', 'La Direction'],
        'depart' => ['L\'employé(e)', 'Le Responsable RH'],
        'fiche_personnel' => ['Le Responsable RH'],
        'parcours' => ['Le Responsable RH'],
        'fiche_poste' => ['Le Responsable RH', 'La Direction'],
        'lettre_ATTESTATION_TRAVAIL' => ['La Direction'],
        'lettre_CERTIFICAT_TRAVAIL' => ['La Direction'],
        'lettre_CONFIRMATION' => ['Le Responsable RH', 'La Direction'],
        'lettre_FIN_ESSAI' => ['La Direction'],
        'lettre_FIN_STAGE' => ['La Direction'],
        'lettre_FIN_STAGE_NC' => ['La Direction'],
        'lettre_FIN_CDD' => ['La Direction'],
        'lettre_RUPTURE' => ['La Direction'],
        'lettre_CONTRAT' => ['L\'employé(e) (lu et approuvé)', 'La Direction'],
    ];
    foreach ($sigs as $doc => $libs) foreach ($libs as $i => $l) $sig->execute([$doc, $i + 1, $l]);

    if ($demo) seed_demo($db);
}

function lettres_modeles_defaut(): array
{
    $p = fn($s) => '<p>' . $s . '</p>';
    return [
        'ATTESTATION_TRAVAIL' => ['Attestation de travail',
            $p('Je soussigné(e), représentant la Direction de <b>{{entreprise}}</b>, atteste que <b>{{civilite}} {{nom_complet}}</b>, né(e) le {{date_naissance}} à {{lieu_naissance}}, titulaire de la CNI n° {{cni}}, matricule <b>{{matricule}}</b>, est employé(e) au sein de notre établissement depuis le <b>{{date_entree}}</b>.')
            . $p('Il/Elle y occupe actuellement le poste de <b>{{poste}}</b> à <b>{{agence}}</b>.')
            . $p('En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.')],
        'CERTIFICAT_TRAVAIL' => ['Certificat de travail',
            $p('Je soussigné(e), représentant la Direction de <b>{{entreprise}}</b>, certifie que <b>{{civilite}} {{nom_complet}}</b>, né(e) le {{date_naissance}} à {{lieu_naissance}}, matricule <b>{{matricule}}</b>, a été employé(e) au sein de notre établissement du <b>{{date_entree}}</b> au <b>{{date_sortie}}</b>.')
            . $p('Durant cette période, il/elle a occupé en dernier lieu le poste de <b>{{poste}}</b> à <b>{{agence}}</b>.')
            . $p('Il/Elle nous quitte libre de tout engagement.')
            . $p('En foi de quoi, le présent certificat lui est délivré pour servir et valoir ce que de droit.')],
        'CONFIRMATION' => ['Lettre de confirmation (fin de période d\'essai concluante)',
            $p('Objet : <b>Confirmation à votre poste</b>')
            . $p('{{civilite}} {{nom_complet}},')
            . $p('Suite à votre période d\'essai débutée le {{date_entree}} au poste de <b>{{poste}}</b>, nous avons le plaisir de vous informer que celle-ci a été jugée concluante.')
            . $p('Vous êtes par conséquent confirmé(e) dans vos fonctions à compter du <b>{{date_confirmation}}</b>.')
            . $p('Nous vous adressons nos félicitations et comptons sur votre engagement.')
            . $p('Veuillez agréer, {{civilite}}, l\'expression de nos salutations distinguées.')],
        'FIN_ESSAI' => ['Notification de fin de période d\'essai',
            $p('Objet : <b>Fin de période d\'essai</b>')
            . $p('{{civilite}} {{nom_complet}},')
            . $p('Vous avez été engagé(e) le {{date_entree}} au poste de <b>{{poste}}</b> à <b>{{agence}}</b>, avec une période d\'essai prenant fin le {{date_fin_essai}}.')
            . $p('Nous avons le regret de vous informer que nous mettons fin à cette période d\'essai, qui n\'a pas été jugée concluante. Votre dernier jour de travail est fixé au <b>{{date_sortie}}</b>.')
            . $p('Veuillez agréer, {{civilite}}, l\'expression de nos salutations distinguées.')],
        'FIN_STAGE' => ['Attestation de fin de stage',
            $p('Je soussigné(e), représentant la Direction de <b>{{entreprise}}</b>, atteste que <b>{{civilite}} {{nom_complet}}</b>, étudiant(e) à <b>{{ecole}}</b> en filière <b>{{filiere}}</b>, a effectué un stage au sein de notre établissement du <b>{{date_debut_stage}}</b> au <b>{{date_fin_stage}}</b>, à <b>{{agence}}</b>, au poste de {{poste}}.')
            . $p('Durant ce stage, il/elle a fait preuve de sérieux et d\'assiduité.')
            . $p('En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.')],
        'FIN_STAGE_NC' => ['Attestation de fin de stage (non concluant)',
            $p('Je soussigné(e), représentant la Direction de <b>{{entreprise}}</b>, atteste que <b>{{civilite}} {{nom_complet}}</b>, étudiant(e) à <b>{{ecole}}</b> en filière <b>{{filiere}}</b>, a effectué un stage au sein de notre établissement du <b>{{date_debut_stage}}</b> au <b>{{date_fin_stage}}</b>, à <b>{{agence}}</b>, au poste de {{poste}}.')
            . $p('En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.')],
        'FIN_CDD' => ['Notification de fin de contrat à durée déterminée',
            $p('Objet : <b>Fin de votre contrat à durée déterminée</b>')
            . $p('{{civilite}} {{nom_complet}},')
            . $p('Nous vous rappelons que le contrat à durée déterminée qui vous lie à <b>{{entreprise}}</b> depuis le {{date_entree}}, au poste de <b>{{poste}}</b>, arrive à son terme le <b>{{date_fin_contrat}}</b>.')
            . $p('Nous vous informons que ce contrat ne sera pas renouvelé. Vous voudrez bien vous rapprocher du service des Ressources Humaines pour les formalités de fin de contrat.')
            . $p('Veuillez agréer, {{civilite}}, l\'expression de nos salutations distinguées.')],
        'RUPTURE' => ['Notification de rupture du contrat de travail',
            $p('Objet : <b>Rupture du contrat de travail</b>')
            . $p('{{civilite}} {{nom_complet}},')
            . $p('Par la présente, nous vous notifions la rupture de votre contrat de travail, conclu le {{date_entree}} pour le poste de <b>{{poste}}</b>, avec effet au <b>{{date_sortie}}</b>.')
            . $p('Motif : {{motif_sortie}}.')
            . $p('Vous voudrez bien vous rapprocher du service des Ressources Humaines pour la remise du matériel et les formalités de sortie.')
            . $p('Veuillez agréer, {{civilite}}, l\'expression de nos salutations distinguées.')],
        'CONTRAT' => ['Contrat de travail',
            $p('<b>ENTRE LES SOUSSIGNÉS :</b>')
            . $p('<b>{{entreprise}}</b>, {{entreprise_adresse}}, représenté(e) par sa Direction, ci-après dénommé(e) « l\'Employeur », d\'une part,')
            . $p('<b>ET</b> {{civilite}} <b>{{nom_complet}}</b>, né(e) le {{date_naissance}} à {{lieu_naissance}}, CNI n° {{cni}}, demeurant à {{adresse}}, ci-après dénommé(e) « l\'Employé(e) », d\'autre part,')
            . $p('<b>IL A ÉTÉ CONVENU CE QUI SUIT :</b>')
            . $p('<b>Article 1 – Engagement :</b> L\'Employé(e) est engagé(e) en qualité de <b>{{poste}}</b>, affecté(e) à <b>{{agence}}</b>, à compter du <b>{{date_entree}}</b>.')
            . $p('<b>Article 2 – Durée :</b> Le présent contrat est conclu pour une durée <b>{{type_contrat}}</b>.')
            . $p('<b>Article 3 – Obligations :</b> L\'Employé(e) s\'engage à respecter le règlement intérieur et les instructions de sa hiérarchie.')
            . $p('<b>Article 4 – Dispositions diverses :</b> Pour tout ce qui n\'est pas prévu au présent contrat, les parties se réfèrent au Code du travail en vigueur au Cameroun.')],
    ];
}

function seed_demo(PDO $db): void
{
    $vid = fn($n) => (int)$db->query('SELECT id FROM villes WHERE nom=' . $db->quote($n))->fetchColumn();
    $ia = $db->prepare('INSERT INTO agences (ville_id, nom, code) VALUES (?, ?, ?)');
    $ia->execute([$vid('Douala'), 'Agence Akwa', 'AKW']);
    $ia->execute([$vid('Douala'), 'Agence Bonabéri', 'BNB']);
    $ia->execute([$vid('Yaoundé'), 'Agence Mvog-Mbi', 'MVG']);
    $ag = fn($c) => (int)$db->query('SELECT id FROM agences WHERE code=' . $db->quote($c))->fetchColumn();
    $stt = fn($c) => (int)$db->query('SELECT id FROM statuts WHERE code=' . $db->quote($c))->fetchColumn();
    $pst = fn($l) => (int)$db->query('SELECT id FROM postes WHERE libelle=' . $db->quote($l))->fetchColumn();

    $rows = [
        // nom, prenoms, sexe, naissance, statut, poste, agence, entree, confirmation
        ['MBALLA', 'Jean-Pierre', 'M', '1968-04-12', 'EMPLOYE', 'Directeur Général', 'DG', '2008-01-02', '2008-07-01'],
        ['NGO BIYONG', 'Martine', 'F', '1985-09-03', 'EMPLOYE', 'Responsable des Ressources Humaines', 'DG', '2012-03-01', '2012-09-01'],
        ['FOTSO', 'Hervé', 'M', '1979-02-20', 'EMPLOYE', 'Directeur de l\'Exploitation', 'DG', '2010-05-03', '2010-11-01'],
        ['EKANE', 'Paul', 'M', '1988-11-15', 'EMPLOYE', 'Chef d\'Agence', 'AKW', '2015-02-02', '2015-08-01'],
        ['TCHOUA', 'Sandrine', 'F', '1993-06-21', 'EMPLOYE', 'Caissier(e)', 'AKW', '2019-03-12', '2020-09-01'],
        ['NJOYA', 'Ibrahim', 'M', '1996-01-30', 'COLLECTEUR', 'Collecteur(trice)', 'AKW', '2021-06-01', '2021-12-01'],
        ['ABENA', 'Christelle', 'F', '1999-08-08', 'ESSAI', 'Chargé(e) de Clientèle', 'AKW', date('Y-m-d', strtotime('-80 days')), null],
        ['KAMGA', 'Boris', 'M', '1990-12-01', 'EMPLOYE', 'Chef d\'Agence', 'BNB', '2017-04-03', '2017-10-01'],
        ['ESSOMBA', 'Lucie', 'F', '2002-03-17', 'STAGE_ACAD', 'Agent de Crédit', 'BNB', date('Y-m-d', strtotime('-50 days')), null],
        ['ONANA', 'Thierry', 'M', '1966-10-05', 'EMPLOYE', 'Agent de sécurité', 'MVG', '2005-01-10', '2005-07-01'],
    ];
    $ins = $db->prepare('INSERT INTO personnel (matricule, nom, prenoms, sexe, date_naissance, lieu_naissance, cni, telephone, statut_id, poste_id, agence_id, date_entree, date_confirmation, type_contrat, date_fin_essai, ecole, filiere, date_debut_stage, date_fin_stage, zone_collecte)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $car = $db->prepare('INSERT INTO carriere (personnel_id, type_evenement, date_effet, nouveau_statut_id, nouveau_poste_id, nouvelle_agence_id, observation) VALUES (?,?,?,?,?,?,?)');
    foreach ($rows as $i => $r) {
        [$nom, $pre, $sx, $dn, $sc, $pl, $ac, $de, $dc] = $r;
        $isEmp = in_array($sc, ['EMPLOYE', 'COLLECTEUR']);
        $mat = sprintf('MFH-%s-%s-%04d', $ac, substr($de, 0, 4), $i + 1);
        $ins->execute([$mat, $nom, $pre, $sx, $dn, 'Douala', '1000' . (234500 + $i), '6' . (90000000 + $i * 1111),
            $stt($sc), $pst($pl), $ag($ac), $de, $isEmp ? $dc : null, $isEmp ? 'CDI' : null,
            $sc === 'ESSAI' ? date('Y-m-d', strtotime($de . ' +3 months')) : null,
            $sc === 'STAGE_ACAD' ? 'Université de Douala' : null, $sc === 'STAGE_ACAD' ? 'Banque & Finance' : null,
            $sc === 'STAGE_ACAD' ? $de : null, $sc === 'STAGE_ACAD' ? date('Y-m-d', strtotime($de . ' +3 months')) : null,
            $sc === 'COLLECTEUR' ? 'Marché Central' : null]);
        $pid = (int)$db->lastInsertId();
        $car->execute([$pid, 'ENTREE', $de, $stt($sc), $pst($pl), $ag($ac), 'Entrée dans l\'entreprise']);
        if ($isEmp && $dc) $car->execute([$pid, 'CONFIRMATION', $dc, $stt($sc), $pst($pl), $ag($ac), 'Confirmation']);
        // checklist
        $items = $db->query('SELECT libelle FROM checklist_items WHERE statut_id=' . $stt($sc) . ' ORDER BY ordre')->fetchAll(PDO::FETCH_COLUMN);
        $ic = $db->prepare('INSERT INTO personnel_checklist (personnel_id, libelle, fourni) VALUES (?,?,?)');
        foreach ($items as $k => $it) $ic->execute([$pid, $it, ($i % 3 === 0 && $k === 1) ? 0 : 1]);
    }
}
