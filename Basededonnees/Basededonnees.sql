-- =====================================================================
-- ConnectCom (Projet 8) : script SQL v3 (fusionné avec auth.sql)
-- Aligné sur le diagramme de classes de l'équipe
-- SGBD : MySQL 8 / MariaDB 10.4+   |   Encodage : utf8mb4
-- Exécution : phpMyAdmin > Importer, ou  mysql -u root -p < Basededonnes.sql
-- =====================================================================

DROP DATABASE IF EXISTS connectcom;
CREATE DATABASE connectcom CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE connectcom;

-- ---------------------------------------------------------------------
-- 1. UTILISATEUR + AUTHENTIFICATION
--    (comparer avec sql/auth.sql : en cas de différence de noms de
--     colonnes pour users / login_attempts, garder ceux de auth.sql)
-- ---------------------------------------------------------------------
CREATE TABLE users (                              -- classe Utilisateur
  id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom                  VARCHAR(80)  NOT NULL,
  prenom               VARCHAR(80)  NOT NULL,
  sexe                 ENUM('M','F','autre') NULL,
  email                VARCHAR(255) NOT NULL,
  password_hash        VARCHAR(255) NOT NULL,          -- motDePasseHash (bcrypt, password_hash() en PHP)
  telephone            VARCHAR(30)  NULL,
  role                 ENUM('utilisateur','admin') NOT NULL DEFAULT 'utilisateur',
  statut_compte        ENUM('en_attente','actif','rejete','suspendu') NOT NULL DEFAULT 'en_attente',
  consentement_rgpd_at DATETIME     NULL,              -- horodatage du consentement RGPD
  date_creation        TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT uq_users_email UNIQUE (email),
  INDEX idx_users_role_statut (role, statut_compte)
) ENGINE=InnoDB;

CREATE TABLE login_attempts (                     -- historique des authentifications
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id      INT UNSIGNED NULL,                 -- NULL si l'email est inconnu
  email        VARCHAR(255) NOT NULL,
  ip           VARCHAR(45)  NOT NULL,             -- adresse de connexion (IPv4/IPv6), nom aligné sur auth.sql
  success      TINYINT(1)   NOT NULL DEFAULT 0,
  attempted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,   -- date et heure
  CONSTRAINT fk_login_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_login_email_date (email, attempted_at),
  INDEX idx_login_ip_date (ip, attempted_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 2. TABLES DE RÉFÉRENCE
-- ---------------------------------------------------------------------
CREATE TABLE categories (                         -- classe Categorie
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom               VARCHAR(80)  NOT NULL UNIQUE,
  description       VARCHAR(255) NULL,
  ordre_affichage   INT NOT NULL DEFAULT 0,
  est_active        TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

-- Écart volontaire avec le diagramme (secteurActivite et niveauEtude y sont des
-- "string") : tables de référence pour que les statistiques par secteur / niveau
-- soient fiables (pas de "Commerce", "commerce", "Comerce"...).
CREATE TABLE secteurs_activite (
  id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE niveaux_etude (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nom             VARCHAR(60) NOT NULL UNIQUE,
  ordre_affichage INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 3. PROFIL ÉCONOMIQUE (un utilisateur peut en avoir plusieurs : 1..*)
-- ---------------------------------------------------------------------
CREATE TABLE profils_economiques (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id           INT UNSIGNED NOT NULL,
  categorie_id      INT UNSIGNED NOT NULL,
  secteur_id        INT UNSIGNED NOT NULL,
  niveau_etude_id   INT UNSIGNED NULL,
  titre_metier      VARCHAR(120) NOT NULL,
  localisation      VARCHAR(120) NULL,
  bio               TEXT NULL,
  competences       TEXT NULL,                    -- string dans le diagramme
  experiences       TEXT NULL,                    -- string dans le diagramme
  statut_validation ENUM('en_attente','valide','rejete') NOT NULL DEFAULT 'en_attente',
  date_validation   DATETIME NULL,
  motif_rejet       VARCHAR(255) NULL,            -- raison communiquée à l'usager en cas de rejet
  date_creation     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  date_modification TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_pe_user      FOREIGN KEY (user_id)         REFERENCES users(id)             ON DELETE CASCADE,
  CONSTRAINT fk_pe_categorie FOREIGN KEY (categorie_id)    REFERENCES categories(id)        ON DELETE RESTRICT,
  CONSTRAINT fk_pe_secteur   FOREIGN KEY (secteur_id)      REFERENCES secteurs_activite(id) ON DELETE RESTRICT,
  CONSTRAINT fk_pe_niveau    FOREIGN KEY (niveau_etude_id) REFERENCES niveaux_etude(id)     ON DELETE SET NULL,
  -- index pour la recherche, le filtrage et le tri
  INDEX idx_pe_statut_cat (statut_validation, categorie_id),
  INDEX idx_pe_secteur (secteur_id),
  INDEX idx_pe_localisation (localisation),
  INDEX idx_pe_user (user_id),
  FULLTEXT INDEX ft_pe_recherche (titre_metier, bio, competences, experiences)
) ENGINE=InnoDB;

CREATE TABLE documents_justificatifs (            -- composition : supprimé avec le profil
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profil_id       INT UNSIGNED NOT NULL,
  type_document   ENUM('cv','photo','legal') NOT NULL,
  nom_fichier     VARCHAR(200) NOT NULL,
  chemin_stockage VARCHAR(255) NOT NULL,          -- chemin serveur, jamais le fichier lui-même
  mime_type       VARCHAR(100) NULL,
  taille_octets   INT UNSIGNED NULL,
  date_upload     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_doc_profil FOREIGN KEY (profil_id) REFERENCES profils_economiques(id) ON DELETE CASCADE,
  INDEX idx_doc_profil_type (profil_id, type_document)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 4. COMMUNICATION
-- ---------------------------------------------------------------------
CREATE TABLE actualites_annonces (
  id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  auteur_id        INT UNSIGNED NULL,             -- auteur/admin
  titre            VARCHAR(200) NOT NULL,
  contenu          TEXT NOT NULL,
  type             ENUM('annonce','actualite') NOT NULL DEFAULT 'annonce',
  date_publication DATETIME NULL,                 -- NULL tant que non publiée
  est_publie       TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_actu_auteur FOREIGN KEY (auteur_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_actu_pub (est_publie, date_publication)
) ENGINE=InnoDB;

CREATE TABLE abonnes_newsletter (
  id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email             VARCHAR(150) NOT NULL UNIQUE,
  est_actif         TINYINT(1) NOT NULL DEFAULT 1,
  unsubscribe_token VARCHAR(64) NULL UNIQUE,
  date_inscription  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 5. JOURNAL D'AUDIT ADMIN
-- ---------------------------------------------------------------------
CREATE TABLE journal_audit_admin (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  admin_id    INT UNSIGNED NULL,
  action      VARCHAR(80) NOT NULL,               -- ex : VALIDATION_PROFIL, SUSPENSION_COMPTE
  cible_type  VARCHAR(60) NULL,                   -- ex : profils_economiques
  cible_id    INT UNSIGNED NULL,
  details     VARCHAR(255) NULL,
  date_action DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_audit_date (date_action),
  INDEX idx_audit_admin (admin_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- 6. VUES POUR LES STATISTIQUES ET L'ANNUAIRE
-- ---------------------------------------------------------------------
CREATE VIEW v_stats_total AS
  SELECT (SELECT COUNT(*) FROM users WHERE role = 'utilisateur') AS comptes_utilisateurs,
         COUNT(*)                         AS nombre_profils,
         SUM(statut_validation='valide')     AS valides,
         SUM(statut_validation='en_attente') AS en_attente,
         SUM(statut_validation='rejete')     AS rejetes
  FROM profils_economiques;

CREATE VIEW v_stats_par_secteur AS
  SELECT s.nom AS secteur, COUNT(p.id) AS total
  FROM secteurs_activite s
  LEFT JOIN profils_economiques p ON p.secteur_id = s.id AND p.statut_validation = 'valide'
  GROUP BY s.id, s.nom;

CREATE VIEW v_stats_par_niveau AS
  SELECT n.nom AS niveau_etude, COUNT(p.id) AS total
  FROM niveaux_etude n
  LEFT JOIN profils_economiques p ON p.niveau_etude_id = n.id AND p.statut_validation = 'valide'
  GROUP BY n.id, n.nom;

CREATE VIEW v_stats_par_categorie AS
  SELECT c.nom AS categorie, COUNT(p.id) AS total
  FROM categories c
  LEFT JOIN profils_economiques p ON p.categorie_id = c.id AND p.statut_validation = 'valide'
  GROUP BY c.id, c.nom;

-- Annuaire public : seulement les profils validés de comptes actifs
CREATE VIEW v_annuaire AS
  SELECT p.id, p.user_id, u.nom, u.prenom, u.email, u.telephone,
         p.titre_metier, p.localisation, p.bio, p.competences, p.experiences,
         p.date_validation, p.date_creation,
         c.id AS categorie_id, c.nom AS categorie,
         s.id AS secteur_id,   s.nom AS secteur,
         n.id AS niveau_etude_id, n.nom AS niveau_etude,
         (SELECT d.chemin_stockage
          FROM documents_justificatifs d
          WHERE d.profil_id = p.id AND d.type_document = 'photo'
          ORDER BY d.id DESC LIMIT 1) AS photo_chemin
  FROM profils_economiques p
  JOIN users u              ON u.id = p.user_id AND u.statut_compte = 'actif'
  JOIN categories c         ON c.id = p.categorie_id AND c.est_active = 1
  JOIN secteurs_activite s  ON s.id = p.secteur_id
  LEFT JOIN niveaux_etude n ON n.id = p.niveau_etude_id
  WHERE p.statut_validation = 'valide';

-- ---------------------------------------------------------------------
-- 7. DONNÉES D'INITIALISATION
-- ---------------------------------------------------------------------
INSERT INTO categories (nom, description, ordre_affichage) VALUES
 ('Cadres administratifs',      'Cadres de l''administration publique et privée', 1),
 ('Cadres techniques',          'Ingénieurs, techniciens, experts',               2),
 ('Chefs d''entreprise',        'Dirigeants d''entreprises locales',              3),
 ('Artisans',                   'Métiers de l''artisanat',                        4),
 ('Commerçants',                'Commerce de détail et de gros',                  5),
 ('Jeunes entrepreneurs',       'Porteurs de projets et start-ups',               6),
 ('Investisseurs / partenaires','Investisseurs et partenaires financiers',        7);

INSERT INTO secteurs_activite (nom) VALUES
 ('Agriculture'), ('Commerce'), ('Artisanat'), ('Santé'), ('Éducation'),
 ('Numérique / TIC'), ('BTP'), ('Transport'), ('Finance'), ('Restauration / Hôtellerie');

INSERT INTO niveaux_etude (nom, ordre_affichage) VALUES
 ('Sans diplôme', 1), ('CEP / BEPC', 2), ('Baccalauréat', 3),
 ('Licence', 4), ('Master', 5), ('Doctorat', 6);

-- ---------------------------------------------------------------------
-- 8. DONNÉES DE TEST
--    Remplacer HASH_A_GENERER par un vrai hash. En PHP :
--      php -r "echo password_hash('Admin@2026', PASSWORD_DEFAULT);"
-- ---------------------------------------------------------------------
INSERT INTO users (nom, prenom, sexe, email, password_hash, telephone, role, statut_compte, consentement_rgpd_at) VALUES
 ('Mairie', 'Admin',  NULL, 'admin@commune.bj',  'HASH_A_GENERER', NULL,           'admin',       'actif',      NOW()),
 ('Koffi',  'Marc',   'M',  'koffi@example.com', 'HASH_A_GENERER', '+22900000001', 'utilisateur', 'actif',      NOW()),
 ('Sika',   'Awa',    'F',  'awa@example.com',   'HASH_A_GENERER', '+22900000002', 'utilisateur', 'actif',      NOW()),
 ('Dossou', 'Jean',   'M',  'jean@example.com',  'HASH_A_GENERER', '+22900000003', 'utilisateur', 'en_attente', NOW()),
 ('Agbo',   'Paul',   'M',  'paul@example.com',  'HASH_A_GENERER', '+22900000004', 'utilisateur', 'suspendu',   NOW());

INSERT INTO profils_economiques
 (user_id, categorie_id, secteur_id, niveau_etude_id, titre_metier, localisation, bio, competences, experiences, statut_validation, date_validation, motif_rejet) VALUES
 (2, 2, 6, 4, 'Ingénieur logiciel',   'Cotonou',        'Développeur web depuis 5 ans.',  'PHP, React, MySQL', 'Agence Digitale (2021-aujourd''hui)', 'valide',     NOW(), NULL),
 (3, 4, 3, 2, 'Couturière',           'Abomey-Calavi', 'Atelier de couture sur mesure.', 'Couture, retouche',  'Atelier Sika (2018-aujourd''hui)',   'valide',     NOW(), NULL),
 (4, 6, 2, 3, 'Commerçant en ligne',  'Porto-Novo',    'Vente de produits locaux.',      'Vente, marketing',  NULL,                                  'en_attente', NULL,  NULL),
 (2, 6, 6, 4, 'Consultant freelance', 'Cotonou',       'Missions de conseil numérique.', 'Audit, formation',  NULL,                                  'rejete',     NOW(), 'Justificatifs manquants');

INSERT INTO documents_justificatifs (profil_id, type_document, nom_fichier, chemin_stockage) VALUES
 (1, 'cv',    'cv_koffi.pdf',   'uploads/cv/cv_koffi.pdf'),
 (1, 'photo', 'koffi.jpg',      'uploads/photos/koffi.jpg'),
 (2, 'legal', 'ifu_sika.pdf',   'uploads/legal/ifu_sika.pdf');

INSERT INTO abonnes_newsletter (email) VALUES ('abonne1@example.com'), ('abonne2@example.com');

INSERT INTO actualites_annonces (auteur_id, titre, contenu, type, date_publication, est_publie) VALUES
 (1, 'Lancement de ConnectCom', 'La mairie lance la plateforme des acteurs économiques.', 'annonce', NOW(), 1),
 (1, 'Brouillon : foire commerciale', 'Détails à venir.', 'actualite', NULL, 0);

INSERT INTO journal_audit_admin (admin_id, action, cible_type, cible_id, details) VALUES
 (1, 'VALIDATION_PROFIL', 'profils_economiques', 1, 'Profil validé'),
 (1, 'SUSPENSION_COMPTE', 'users', 5, 'Compte suspendu');

INSERT INTO login_attempts (user_id, email, ip, success) VALUES
 (1, 'admin@commune.bj', '127.0.0.1', 1),
 (NULL, 'inconnu@test.com', '192.168.1.20', 0);

-- ---------------------------------------------------------------------
-- 9. REQUÊTES DE VÉRIFICATION (à lancer après l'import)
-- ---------------------------------------------------------------------
-- SELECT * FROM v_stats_total;               -- 4 profils : 2 valides, 1 en attente, 1 rejeté
-- SELECT * FROM v_stats_par_secteur;
-- SELECT * FROM v_annuaire;                  -- 2 profils visibles
-- SELECT * FROM v_annuaire WHERE categorie = 'Artisans';
-- SELECT id, titre_metier FROM profils_economiques
--   WHERE MATCH(titre_metier, bio, competences, experiences) AGAINST('développeur web' IN NATURAL LANGUAGE MODE);
-- EXPLAIN SELECT * FROM profils_economiques WHERE statut_validation='valide' AND categorie_id=2;
-- Test d'intégrité (doit échouer) :
-- INSERT INTO profils_economiques (user_id, categorie_id, secteur_id, titre_metier) VALUES (2, 999, 1, 'Test');
