<?php
declare(strict_types=1);

/**
 * POST /auth/register.php
 * Inscription complète (compte utilisateur + profil économique + pièces justificatives).
 * Accepte multipart/form-data (avec fichiers) ou application/json.
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('POST');
verify_csrf();

$config = require __DIR__ . '/../config/env.php';
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$data = str_contains($contentType, 'application/json') ? input() : $_POST;

// --- Extraction et nettoyage ---
$nom         = clean_text($data['nom'] ?? '', 80);
$prenom      = clean_text($data['prenom'] ?? '', 80);
$sexe        = clean_text($data['sexe'] ?? '', 10);
$email       = strtolower(clean_text($data['email'] ?? '', 255));
$telephone   = clean_text($data['telephone'] ?? '', 30);
$password    = (string) ($data['password'] ?? '');
$confirmPwd  = (string) ($data['confirm_password'] ?? $password);
$acceptRgpd  = filter_var($data['accept_rgpd'] ?? false, FILTER_VALIDATE_BOOLEAN);
$newsletter  = filter_var($data['newsletter_optin'] ?? false, FILTER_VALIDATE_BOOLEAN);

$categorieId = (int) ($data['categorie_id'] ?? 0);
$secteurId   = (int) ($data['secteur_id'] ?? 0);
$niveauId    = isset($data['niveau_etude_id']) && $data['niveau_etude_id'] !== '' ? (int) $data['niveau_etude_id'] : null;
$titreMetier = clean_text($data['titre_metier'] ?? '', 120);
$localisation = clean_text($data['localisation'] ?? '', 120);
$bio         = clean_text($data['bio'] ?? '', 3000);
$competences = clean_text($data['competences'] ?? '', 2000);
$experiences = clean_text($data['experiences'] ?? '', 3000);

// --- Validations ---
if ($nom === '' || $prenom === '') {
    fail('Le nom et le prénom sont obligatoires', 422);
}
if ($sexe !== '' && !in_array($sexe, ['M', 'F', 'autre'], true)) {
    fail('Valeur invalide pour le sexe', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail('Adresse email invalide', 422);
}
if (strlen($password) < 12 || strlen($password) > 72) {
    fail('Le mot de passe doit contenir entre 12 et 72 caractères', 422);
}
if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
    fail('Le mot de passe doit contenir au moins une lettre et un chiffre', 422);
}
if ($password !== $confirmPwd) {
    fail('La confirmation du mot de passe ne correspond pas', 422);
}
if (!$acceptRgpd) {
    fail('Vous devez accepter les conditions de protection des données', 422);
}
if ($categorieId <= 0 || $secteurId <= 0 || $titreMetier === '') {
    fail('La catégorie, le secteur d’activité et le titre du métier sont obligatoires', 422);
}

// Vérification des clés étrangères de référence
$st = $pdo->prepare('SELECT id FROM categories WHERE id = ? AND est_active = 1');
$st->execute([$categorieId]);
if (!$st->fetch()) {
    fail('Catégorie invalide ou inactive', 422);
}

$st = $pdo->prepare('SELECT id FROM secteurs_activite WHERE id = ?');
$st->execute([$secteurId]);
if (!$st->fetch()) {
    fail("Secteur d'activité invalide", 422);
}

if ($niveauId !== null) {
    $st = $pdo->prepare('SELECT id FROM niveaux_etude WHERE id = ?');
    $st->execute([$niveauId]);
    if (!$st->fetch()) {
        fail("Niveau d'étude invalide", 422);
    }
}

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
$storedFiles = [];

try {
    $pdo->beginTransaction();

    // Compte actif dès l'inscription pour consulter/modifier son dossier,
    // tandis que le profil économique reste "en_attente" jusqu'à validation admin.
    $stUser = $pdo->prepare(
        "INSERT INTO users (nom, prenom, sexe, email, password_hash, telephone, role, statut_compte, consentement_rgpd_at)
         VALUES (?, ?, ?, ?, ?, ?, 'utilisateur', 'actif', NOW())"
    );
    $stUser->execute([
        $nom,
        $prenom,
        $sexe !== '' ? $sexe : null,
        $email,
        $hash,
        $telephone !== '' ? $telephone : null,
    ]);
    $userId = (int) $pdo->lastInsertId();

    $stProfil = $pdo->prepare(
        "INSERT INTO profils_economiques
         (user_id, categorie_id, secteur_id, niveau_etude_id, titre_metier, localisation, bio, competences, experiences, statut_validation)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'en_attente')"
    );
    $stProfil->execute([
        $userId,
        $categorieId,
        $secteurId,
        $niveauId,
        $titreMetier,
        $localisation !== '' ? $localisation : null,
        $bio !== '' ? $bio : null,
        $competences !== '' ? $competences : null,
        $experiences !== '' ? $experiences : null,
    ]);
    $profilId = (int) $pdo->lastInsertId();

    // Upload optionnel des pièces justificatives (doc_photo, doc_cv, doc_legal)
    $fileInputs = [
        'doc_photo' => 'photo',
        'doc_cv'    => 'cv',
        'doc_legal' => 'legal',
    ];
    $stDoc = $pdo->prepare(
        'INSERT INTO documents_justificatifs (profil_id, type_document, nom_fichier, chemin_stockage, mime_type, taille_octets)
         VALUES (?, ?, ?, ?, ?, ?)'
    );

    foreach ($fileInputs as $field => $docType) {
        if (!empty($_FILES[$field]) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $saved = save_uploaded_document($_FILES[$field], $docType, $config['storage_path']);
            $storedFiles[] = $config['storage_path'] . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $saved['chemin_stockage']);
            $stDoc->execute([
                $profilId,
                $saved['type_document'],
                $saved['nom_fichier'],
                $saved['chemin_stockage'],
                $saved['mime_type'],
                $saved['taille_octets'],
            ]);
        }
    }

    // Newsletter optionnelle
    if ($newsletter) {
        $token = bin2hex(random_bytes(32));
        $stNl = $pdo->prepare(
            'INSERT INTO abonnes_newsletter (email, est_actif, unsubscribe_token)
             VALUES (?, 1, ?)
             ON DUPLICATE KEY UPDATE est_actif = 1'
        );
        $stNl->execute([$email, $token]);
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($storedFiles as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
    if ($e->getCode() === '23000') {
        fail('Cette adresse email est déjà utilisée', 409);
    }
    fail("Erreur lors de l'enregistrement du dossier", 500);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    foreach ($storedFiles as $path) {
        if (is_file($path)) {
            @unlink($path);
        }
    }
    throw $e;
}

json_out([
    'success'   => true,
    'message'   => 'Compte créé et profil soumis pour validation par l’administrateur.',
    'user_id'   => $userId,
    'profil_id' => $profilId,
    'statut'    => 'en_attente',
], 201);
