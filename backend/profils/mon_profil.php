<?php
declare(strict_types=1);

/**
 * GET / POST / PUT /profils/mon_profil.php
 * Récupère ou met à jour le compte et le profil économique de l'utilisateur connecté.
 */
require __DIR__ . '/../config/bootstrap.php';
$method = require_method('GET', 'POST', 'PUT');
$user   = requireAuth($pdo);

if ($method === 'GET') {
    $st = $pdo->prepare(
        'SELECT p.id, p.user_id, p.categorie_id, p.secteur_id, p.niveau_etude_id,
                p.titre_metier, p.localisation, p.bio, p.competences, p.experiences,
                p.statut_validation, p.date_validation, p.motif_rejet,
                p.date_creation, p.date_modification,
                c.nom AS categorie, s.nom AS secteur, n.nom AS niveau_etude
         FROM profils_economiques p
         JOIN categories c         ON c.id = p.categorie_id
         JOIN secteurs_activite s  ON s.id = p.secteur_id
         LEFT JOIN niveaux_etude n ON n.id = p.niveau_etude_id
         WHERE p.user_id = ?
         ORDER BY p.id DESC
         LIMIT 1'
    );
    $st->execute([$user['id']]);
    $profil = $st->fetch();

    $documents = [];
    if ($profil) {
        $stDocs = $pdo->prepare(
            'SELECT id, type_document, nom_fichier, mime_type, taille_octets, date_upload
             FROM documents_justificatifs
             WHERE profil_id = ?
             ORDER BY id DESC'
        );
        $stDocs->execute([(int) $profil['id']]);
        $documents = $stDocs->fetchAll();
    }

    // État newsletter pour cet email
    $stNl = $pdo->prepare('SELECT est_actif FROM abonnes_newsletter WHERE email = ? LIMIT 1');
    $stNl->execute([$user['email']]);
    $nlRow = $stNl->fetch();

    json_out([
        'user'       => $user,
        'profil'     => $profil ?: null,
        'documents'  => $documents,
        'newsletter' => $nlRow ? ((int) $nlRow['est_actif'] === 1) : false,
    ]);
}

// --- Mise à jour (POST / PUT) ---
verify_csrf();
$data = input();

$nom          = clean_text($data['nom'] ?? $user['nom'], 80);
$prenom       = clean_text($data['prenom'] ?? $user['prenom'], 80);
$sexe         = clean_text($data['sexe'] ?? ($user['sexe'] ?? ''), 10);
$telephone    = clean_text($data['telephone'] ?? ($user['telephone'] ?? ''), 30);

$categorieId  = (int) ($data['categorie_id'] ?? 0);
$secteurId    = (int) ($data['secteur_id'] ?? 0);
$niveauId     = isset($data['niveau_etude_id']) && $data['niveau_etude_id'] !== '' ? (int) $data['niveau_etude_id'] : null;
$titreMetier  = clean_text($data['titre_metier'] ?? '', 120);
$localisation = clean_text($data['localisation'] ?? '', 120);
$bio          = clean_text($data['bio'] ?? '', 3000);
$competences  = clean_text($data['competences'] ?? '', 2000);
$experiences  = clean_text($data['experiences'] ?? '', 3000);

if ($nom === '' || $prenom === '' || $categorieId <= 0 || $secteurId <= 0 || $titreMetier === '') {
    fail('Nom, prénom, catégorie, secteur et titre du métier sont obligatoires', 422);
}
if ($sexe !== '' && !in_array($sexe, ['M', 'F', 'autre'], true)) {
    fail('Valeur invalide pour le sexe', 422);
}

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

try {
    $pdo->beginTransaction();

    $pdo->prepare('UPDATE users SET nom = ?, prenom = ?, sexe = ?, telephone = ? WHERE id = ?')
        ->execute([
            $nom,
            $prenom,
            $sexe !== '' ? $sexe : null,
            $telephone !== '' ? $telephone : null,
            $user['id'],
        ]);

    $stExist = $pdo->prepare('SELECT id FROM profils_economiques WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $stExist->execute([$user['id']]);
    $existing = $stExist->fetch();

    if ($existing) {
        $profilId = (int) $existing['id'];
        $pdo->prepare(
            "UPDATE profils_economiques
             SET categorie_id = ?, secteur_id = ?, niveau_etude_id = ?,
                 titre_metier = ?, localisation = ?, bio = ?, competences = ?, experiences = ?,
                 statut_validation = 'en_attente', date_validation = NULL, motif_rejet = NULL
             WHERE id = ? AND user_id = ?"
        )->execute([
            $categorieId,
            $secteurId,
            $niveauId,
            $titreMetier,
            $localisation !== '' ? $localisation : null,
            $bio !== '' ? $bio : null,
            $competences !== '' ? $competences : null,
            $experiences !== '' ? $experiences : null,
            $profilId,
            $user['id'],
        ]);
    } else {
        $pdo->prepare(
            "INSERT INTO profils_economiques
             (user_id, categorie_id, secteur_id, niveau_etude_id, titre_metier, localisation, bio, competences, experiences, statut_validation)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'en_attente')"
        )->execute([
            $user['id'],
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
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail('Impossible de mettre à jour le profil', 500);
}

json_out([
    'success'   => true,
    'profil_id' => $profilId,
    'statut'    => 'en_attente',
    'message'   => 'Profil mis à jour et replacé en attente de validation.',
]);
