# ConnectCom — Portail Communal des Compétences et Acteurs Économiques

> **Projet 8 — Groupe 15**  
> Plateforme web communale permettant de recenser, vérifier, valoriser et connecter les cadres, entrepreneurs, artisans, commerçants et partenaires économiques d'une municipalité.

---

## Sommaire

1. [Présentation et modules fonctionnels (A à F)](#1-présentation-et-modules-fonctionnels-a-à-f)
2. [Technologies utilisées](#2-technologies-utilisées)
3. [Architecture du projet](#3-architecture-du-projet)
4. [Installation et lancement en local (XAMPP)](#4-installation-et-lancement-en-local-xampp)
5. [Comptes de test](#5-comptes-de-test)
6. [Endpoints principaux du back-end](#6-endpoints-principaux-du-back-end)
7. [Sécurité mise en place](#7-sécurité-mise-en-place)
8. [Documentation & Modélisation](#8-documentation--modélisation)
9. [Équipe et répartition des tâches](#9-équipe-et-répartition-des-tâches)

---

## 1. Présentation et modules fonctionnels (A à F)

- **Module A — Inscription & dépôt de dossier** : création de compte et soumission du profil économique en 2 étapes avec téléversement de pièces justificatives (`photo`, `cv`, document `legal`) et consentement RGPD.
- **Module B — Annuaire public & recherche** : recherche par mot-clé (`FULLTEXT` / `LIKE`), filtrage par catégorie, secteur d'activité, niveau d'étude et localisation, tri et fiche détaillée.
- **Module C — Espace membre** : consultation et mise à jour du profil, suivi en temps réel du statut de validation (`en_attente`, `valide`, `rejete` avec affichage du `motif_rejet`), gestion des pièces jointes et changement de mot de passe.
- **Module D — Back-office administrateur, statistiques & exports** : modération des profils (validation / rejet avec motif obligatoire), statistiques issues des vues SQL, gestion des comptes et catégories, export Excel (`.csv` UTF-8 BOM) et rapport imprimable PDF.
- **Module E — Communication municipale** : gestion et affichage des actualités/annonces de la mairie et abonnement / désinscription sécurisée à la newsletter.
- **Module F — Authentification, rôles & audit** : connexion sécurisée par session, séparation des rôles (`utilisateur` / `admin`), protection anti-force brute et journalisation des actions d'administration (`journal_audit_admin`).

---

## 2. Technologies utilisées

- **Front-end** : HTML5, Tailwind CSS (CDN), JavaScript Vanilla (`front-end/api-client.js`)
- **Back-end** : PHP 8+ (API JSON, PDO, sessions sécurisées)
- **Base de données** : MySQL 8 / MariaDB 10.4+ (base `connectcom`, encodage `utf8mb4`, moteur `InnoDB`)
- **Environnement local** : XAMPP (Apache + MySQL + PHP) ou serveur PHP intégré

---

## 3. Architecture du projet

```text
projet8G15/
├── docs/
│   └── MCD_MLD_ConnectCom.pdf           # Modèle Conceptuel & Logique de Données (Merise + relationnel)
├── front-end/
│   ├── Acceuil.html                     # Page d'accueil vitrine et catégories
│   ├── comment-ca-marche.html           # Guide d'utilisation et FAQ
│   ├── annuaire-profils.html            # Annuaire public, recherche et filtres
│   ├── Inscription.html                 # Inscription en 2 étapes + upload de pièces
│   ├── confirmation-attente.html        # Récapitulatif après soumission du dossier
│   ├── connexion.html                   # Connexion utilisateur / administrateur
│   ├── tableau-de-bord-utilisateur.html # Tableau de bord membre (statut, actus, newsletter)
│   ├── mon-profil.html                  # Édition du profil, justificatifs et mot de passe
│   ├── admin-tableau-de-bord.html       # Tableau de bord admin, stats, modération & exports
│   ├── admin-gestion.html               # Gestion comptes, catégories, actualités & audit
│   ├── api-client.js                    # Client HTTP partagé (cookies de session + CSRF)
│   ├── connect com.jpeg                 # Logo officiel ConnectCom
│   └── inscription-illustration.jpg     # Illustration des pages d'inscription et connexion
└── backend/
    ├── .htaccess                        # Bloque l'accès web direct aux dossiers internes
    ├── config/
    │   ├── env.php                      # Paramètres MySQL, CORS, session et stockage
    │   ├── db.php                       # Connexion PDO utf8mb4
    │   └── bootstrap.php                # Amorçage commun (CORS, session, CSRF, helpers HTTP)
    ├── middlewares/
    │   └── auth.php                     # Contrôle d'authentification et de rôle (requireAuth, requireAdmin)
    ├── helpers/
    │   ├── upload.php                   # Validation taille/MIME (finfo) et stockage sécurisé
    │   └── audit.php                    # Journalisation dans journal_audit_admin
    ├── auth/                            # csrf.php, register.php, login.php, logout.php, me.php, change_password.php
    ├── referentiels/                    # index.php (catégories actives, secteurs, niveaux d'étude)
    ├── profils/                         # mon_profil.php, upload_document.php, download_document.php
    ├── annuaire/                        # rechercher.php, detail.php
    ├── communication/                   # actualites.php, newsletter.php
    ├── admin/                           # stats.php, profils.php, comptes.php, categories.php, actualites.php, audit.php, export.php
    ├── scripts/                         # seed_passwords.php, create_admin.php (CLI)
    └── storage/
        ├── .htaccess                    # Interdit l'accès HTTP direct aux pièces uploadées
        └── uploads/                     # Stockage des fichiers (photo, cv, legal)
```

---

## 4. Installation et lancement en local (XAMPP)

### Prérequis
- [XAMPP](https://www.apachefriends.org/) avec **PHP 8+** et **MySQL / MariaDB**.

### Étape 1 — Importer la base de données
1. Démarrez **MySQL** depuis le panneau de contrôle XAMPP.
2. Importez `Basededonnes.sql` via **phpMyAdmin** (onglet *Importer*) ou en PowerShell :
   ```powershell
   cmd /c 'C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 < "chemin\vers\Basededonnes.sql"'
   ```
   Cela crée la base **`connectcom`** (10 tables et 5 vues SQL : `v_stats_total`, `v_stats_par_secteur`, `v_stats_par_niveau`, `v_stats_par_categorie`, `v_annuaire`).

### Étape 2 — Vérifier la configuration
Adaptez si besoin `backend/config/env.php` (`host`, `port`, `name => 'connectcom'`, `user`, `pass`).

### Étape 3 — Initialiser les mots de passe des comptes de test
Exécutez une fois en ligne de commande :
```powershell
C:\xampp\php\php.exe backend\scripts\seed_passwords.php
```
*(Pour créer un nouvel administrateur en CLI : `C:\xampp\php\php.exe backend\scripts\create_admin.php email@domaine.bj MotDePasse123 Nom Prenom`.)*

### Étape 4 — Démarrer l'application en HTTP
> Important : ne pas ouvrir les pages HTML en `file://` (les cookies de session PHP nécessitent HTTP).

- **Option A — Serveur PHP intégré** (depuis la racine du projet) :
  ```powershell
  C:\xampp\php\php.exe -S localhost:8000 -t .
  ```
  Puis ouvrez : `http://localhost:8000/front-end/Acceuil.html`

- **Option B — Apache (XAMPP)** :
  Placez le dossier dans `C:\xampp\htdocs\projet8G15`, démarrez **Apache**, puis ouvrez :  
  `http://localhost/projet8G15/front-end/Acceuil.html`

---

## 5. Comptes de test

*(Après exécution de `backend/scripts/seed_passwords.php`)*

| Rôle / Statut | Email | Mot de passe | Comportement attendu |
|---|---|---|---|
| **Administrateur** | `admin@commune.bj` | `Admin@2026` | Accès au back-office (`admin-tableau-de-bord.html`) |
| **Utilisateur actif** | `koffi@example.com` | `User@2026123` | Accès espace membre + 1 profil validé et 1 rejeté |
| **Utilisatrice active** | `awa@example.com` | `User@2026123` | Accès espace membre + profil validé dans l'annuaire |
| **Compte en attente** | `jean@example.com` | `User@2026123` | Connexion bloquée tant que le compte n'est pas activé |
| **Compte suspendu** | `paul@example.com` | `User@2026123` | Connexion bloquée (compte suspendu) |

---

## 6. Endpoints principaux du back-end

| Groupe | Endpoints |
|---|---|
| **Authentification** | `GET /auth/csrf.php`, `POST /auth/register.php`, `POST /auth/login.php`, `POST /auth/logout.php`, `GET /auth/me.php`, `POST /auth/change_password.php` |
| **Référentiels** | `GET /referentiels/index.php` |
| **Profils & Documents** | `GET/POST/PUT /profils/mon_profil.php`, `POST /profils/upload_document.php`, `GET /profils/download_document.php?id=...` |
| **Annuaire** | `GET /annuaire/rechercher.php`, `GET /annuaire/detail.php?id=...` |
| **Communication** | `GET /communication/actualites.php`, `GET/POST /communication/newsletter.php` |
| **Administration** | `GET /admin/stats.php`, `GET/POST/PUT /admin/profils.php`, `GET/POST/PUT /admin/comptes.php`, `GET/POST/PUT /admin/categories.php`, `GET/POST/PUT/DELETE /admin/actualites.php`, `GET /admin/audit.php`, `GET /admin/export.php?format=csv\|pdf` |

---

## 7. Sécurité mise en place

- **Mots de passe** : hachage `bcrypt` (`PASSWORD_BCRYPT`, coût `12`).
- **Requêtes SQL** : requêtes préparées PDO (`ATTR_EMULATE_PREPARES => false`) contre les injections SQL.
- **Sessions & CSRF** : cookie `CONNECTCOM_SID` (`HttpOnly`, `SameSite=Lax`), régénération d'ID à la connexion et jeton `X-CSRF-Token` requis sur les requêtes modificatrices.
- **Anti-force brute** : journalisation des tentatives dans `login_attempts` (blocage après 5 échecs sur 15 minutes).
- **Contrôle des accès** : vérification systématique du rôle et du `statut_compte` en base (`requireAuth`, `requireAdmin`).
- **Protection XSS** : rendu DOM sécurisé côté front-end via `textContent` et `createElement`.
- **Upload sécurisé** : validation de taille, extension et type MIME réel (`finfo`), stockage hors accès direct (`storage/.htaccess`) et téléchargement filtré par `download_document.php`.

---

## 8. Documentation & Modélisation

- **MCD & MLD** : consultez [docs/MCD_MLD_ConnectCom.pdf](docs/MCD_MLD_ConnectCom.pdf) pour le schéma Merise complet (entités, associations, cardinalités) et le schéma relationnel des 10 tables et 5 vues SQL.

---

## 9. Équipe et répartition des tâches

| # | Membre | Rôle |
|---|---|---|
| 1 | **KINHOU Ange** | Chef de projet et conception (cahier des charges, UML, coordination) |
| 2 | **ADINGUI Canélia** | Base de données et architecture (MCD, MLD, SQL, vues, données de test) |
| 3 | **FAGBEDJI Jacob** | Back-end — authentification, sessions, rôles et sécurité |
| 4 | **DAGBO Ohél** | Back-end — fiches économiques, statuts et uploads sécurisés |
| 5 | **DAOUDA Mohamed** | Back-end — back-office admin, modération, statistiques, audit et exports |
| 6 | **SACCA Furine** | Front-end — espace public, accueil et annuaire de recherche |
| 7 | **da SILVA Chimed** | Front-end — espace utilisateur, inscription, connexion et profil |
| 8 | **AGBOGAN Nina** | Front-end — interfaces d'administration et de modération |
| 9 | **GUEDOU Tédy** | Tableau de bord, graphiques, intégration, tests et qualité |
| 10 | **HOUADJETO Raphaël** | Déploiement PHP/MySQL, manuels utilisateur/administrateur et soutenance |
