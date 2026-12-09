-- =========================================================
-- MicroFinance HR - Schéma de la base de données (MySQL / MariaDB)
-- =========================================================
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(150) NOT NULL,
  login VARCHAR(60) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('superadmin','rh','direction') NOT NULL DEFAULT 'rh',
  photo VARCHAR(255) NULL,
  login_token VARCHAR(64) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  last_login DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parametres (
  cle VARCHAR(80) PRIMARY KEY,
  valeur TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS regions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS villes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  region_id INT NOT NULL,
  nom VARCHAR(100) NOT NULL,
  UNIQUE KEY uq_ville (region_id, nom),
  FOREIGN KEY (region_id) REFERENCES regions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS agences (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ville_id INT NOT NULL,
  nom VARCHAR(120) NOT NULL,
  code VARCHAR(10) NOT NULL UNIQUE,
  is_dg TINYINT(1) NOT NULL DEFAULT 0,
  adresse VARCHAR(255) NULL,
  telephone VARCHAR(50) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  FOREIGN KEY (ville_id) REFERENCES villes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(120) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS statuts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,
  libelle VARCHAR(80) NOT NULL,
  droit_conges TINYINT(1) NOT NULL DEFAULT 0,
  ordre INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS checklist_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  statut_id INT NOT NULL,
  libelle VARCHAR(150) NOT NULL,
  ordre INT NOT NULL DEFAULT 0,
  FOREIGN KEY (statut_id) REFERENCES statuts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS postes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(120) NOT NULL,
  niveau ENUM('DG','AGENCE') NOT NULL DEFAULT 'AGENCE',
  service_id INT NULL,
  superieur_id INT NULL,
  description TEXT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL,
  FOREIGN KEY (superieur_id) REFERENCES postes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fiches_poste (
  id INT AUTO_INCREMENT PRIMARY KEY,
  poste_id INT NOT NULL,
  version INT NOT NULL DEFAULT 1,
  mode ENUM('CREEE','IMPORTEE') NOT NULL,
  intitule VARCHAR(150) NULL,
  rattachement VARCHAR(150) NULL,
  mission TEXT NULL,
  taches TEXT NULL,
  competences TEXT NULL,
  diplome_requis VARCHAR(255) NULL,
  experience_requise VARCHAR(255) NULL,
  conditions TEXT NULL,
  fichier VARCHAR(255) NULL,
  nom_fichier VARCHAR(255) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  FOREIGN KEY (poste_id) REFERENCES postes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel (
  id INT AUTO_INCREMENT PRIMARY KEY,
  matricule VARCHAR(40) NOT NULL UNIQUE,
  nom VARCHAR(100) NOT NULL,
  prenoms VARCHAR(150) NULL,
  sexe ENUM('M','F') NOT NULL,
  date_naissance DATE NULL,
  lieu_naissance VARCHAR(120) NULL,
  nationalite VARCHAR(60) NULL DEFAULT 'Camerounaise',
  cni VARCHAR(40) NULL,
  cni_delivrance DATE NULL,
  cni_expiration DATE NULL,
  situation_matrimoniale VARCHAR(30) NULL,
  nb_enfants INT NOT NULL DEFAULT 0,
  adresse VARCHAR(255) NULL,
  telephone VARCHAR(40) NULL,
  telephone2 VARCHAR(40) NULL,
  email VARCHAR(150) NULL,
  photo VARCHAR(255) NULL,
  urgence_nom VARCHAR(150) NULL,
  urgence_lien VARCHAR(60) NULL,
  urgence_tel VARCHAR(40) NULL,
  cnps VARCHAR(40) NULL,
  diplome VARCHAR(150) NULL,
  statut_id INT NOT NULL,
  poste_id INT NULL,
  agence_id INT NOT NULL,
  service_id INT NULL,
  date_entree DATE NOT NULL,
  date_confirmation DATE NULL,
  type_contrat ENUM('CDI','CDD') NULL,
  date_fin_contrat DATE NULL,
  ecole VARCHAR(150) NULL,
  filiere VARCHAR(150) NULL,
  encadreur VARCHAR(150) NULL,
  date_debut_stage DATE NULL,
  date_fin_stage DATE NULL,
  date_fin_essai DATE NULL,
  essai_renouvele TINYINT(1) NOT NULL DEFAULT 0,
  zone_collecte VARCHAR(150) NULL,
  caution DECIMAL(14,2) NULL,
  objectif VARCHAR(150) NULL,
  solde_conges_initial DECIMAL(6,1) NOT NULL DEFAULT 0,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  date_sortie DATE NULL,
  motif_sortie VARCHAR(80) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  deleted_at DATETIME NULL,
  KEY idx_nom (nom, prenoms),
  KEY idx_cni (cni),
  FOREIGN KEY (statut_id) REFERENCES statuts(id),
  FOREIGN KEY (poste_id) REFERENCES postes(id) ON DELETE SET NULL,
  FOREIGN KEY (agence_id) REFERENCES agences(id),
  FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel_checklist (
  id INT AUTO_INCREMENT PRIMARY KEY,
  personnel_id INT NOT NULL,
  libelle VARCHAR(150) NOT NULL,
  fourni TINYINT(1) NOT NULL DEFAULT 0,
  updated_at DATETIME NULL,
  FOREIGN KEY (personnel_id) REFERENCES personnel(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  personnel_id INT NOT NULL,
  categorie ENUM('PERSONNEL','OUVERTURE_COMPTE','CREDIT','AUTRE') NOT NULL,
  libelle VARCHAR(200) NOT NULL,
  fichier VARCHAR(255) NOT NULL,
  nom_original VARCHAR(255) NOT NULL,
  taille INT NOT NULL DEFAULT 0,
  mime VARCHAR(120) NULL,
  uploaded_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  FOREIGN KEY (personnel_id) REFERENCES personnel(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS carriere (
  id INT AUTO_INCREMENT PRIMARY KEY,
  personnel_id INT NOT NULL,
  type_evenement VARCHAR(40) NOT NULL,
  date_effet DATE NOT NULL,
  ancien_statut_id INT NULL, nouveau_statut_id INT NULL,
  ancien_poste_id INT NULL, nouveau_poste_id INT NULL,
  ancienne_agence_id INT NULL, nouvelle_agence_id INT NULL,
  ancien_service_id INT NULL, nouveau_service_id INT NULL,
  reference VARCHAR(100) NULL,
  observation TEXT NULL,
  fichier VARCHAR(255) NULL,
  nom_fichier VARCHAR(255) NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_pers (personnel_id, date_effet),
  FOREIGN KEY (personnel_id) REFERENCES personnel(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS types_conges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(120) NOT NULL,
  deductible TINYINT(1) NOT NULL DEFAULT 0,
  soumis_eligibilite TINYINT(1) NOT NULL DEFAULT 0,
  duree_max_jours INT NULL,
  mode_calcul ENUM('OUVRABLES','CALENDAIRES') NOT NULL DEFAULT 'OUVRABLES',
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS conges (
  id INT AUTO_INCREMENT PRIMARY KEY,
  personnel_id INT NOT NULL,
  type_conge_id INT NOT NULL,
  date_debut DATE NOT NULL,
  date_fin DATE NOT NULL,
  date_reprise DATE NULL,
  nb_jours DECIMAL(6,1) NOT NULL,
  interimaire_id INT NULL,
  observation TEXT NULL,
  reference VARCHAR(40) NOT NULL,
  date_retour_effectif DATE NULL,
  statut ENUM('VALIDE','ANNULE') NOT NULL DEFAULT 'VALIDE',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dates (date_debut, date_fin),
  FOREIGN KEY (personnel_id) REFERENCES personnel(id),
  FOREIGN KEY (type_conge_id) REFERENCES types_conges(id),
  FOREIGN KEY (interimaire_id) REFERENCES personnel(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jours_feries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(120) NOT NULL,
  date_ferie DATE NOT NULL,
  recurrent TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS motifs_permission (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(120) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS permissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  personnel_id INT NOT NULL,
  motif_id INT NULL,
  motif_detail TEXT NULL,
  date_depart DATETIME NOT NULL,
  date_retour_prevue DATETIME NOT NULL,
  duree_heures DECIMAL(7,2) NOT NULL DEFAULT 0,
  date_retour_effectif DATETIME NULL,
  depassement_force TINYINT(1) NOT NULL DEFAULT 0,
  reference VARCHAR(40) NOT NULL,
  statut ENUM('VALIDE','ANNULE') NOT NULL DEFAULT 'VALIDE',
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dates (date_depart, date_retour_prevue),
  FOREIGN KEY (personnel_id) REFERENCES personnel(id),
  FOREIGN KEY (motif_id) REFERENCES motifs_permission(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS signataires (
  id INT AUTO_INCREMENT PRIMARY KEY,
  doc_type VARCHAR(60) NOT NULL,
  ordre INT NOT NULL DEFAULT 1,
  libelle VARCHAR(120) NOT NULL,
  nom VARCHAR(150) NULL,
  KEY idx_doc (doc_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lettre_modeles (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(40) NOT NULL UNIQUE,
  titre VARCHAR(150) NOT NULL,
  contenu MEDIUMTEXT NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lettres (
  id INT AUTO_INCREMENT PRIMARY KEY,
  personnel_id INT NOT NULL,
  modele_id INT NULL,
  titre VARCHAR(150) NOT NULL,
  contenu MEDIUMTEXT NOT NULL,
  reference VARCHAR(40) NOT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NULL,
  deleted_at DATETIME NULL,
  FOREIGN KEY (personnel_id) REFERENCES personnel(id),
  FOREIGN KEY (modele_id) REFERENCES lettre_modeles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS elements_sortie (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(120) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS departs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  personnel_id INT NOT NULL UNIQUE,
  type_depart VARCHAR(60) NOT NULL,
  date_depart DATE NOT NULL,
  reference VARCHAR(100) NULL,
  observation TEXT NULL,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (personnel_id) REFERENCES personnel(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS depart_checklist (
  id INT AUTO_INCREMENT PRIMARY KEY,
  depart_id INT NOT NULL,
  element VARCHAR(150) NOT NULL,
  etat ENUM('REMIS','PERDU','NON_FOURNI') NOT NULL DEFAULT 'NON_FOURNI',
  observation VARCHAR(255) NULL,
  FOREIGN KEY (depart_id) REFERENCES departs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS journal (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  action VARCHAR(60) NOT NULL,
  cible VARCHAR(150) NULL,
  details TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
