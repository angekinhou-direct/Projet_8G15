<?php
declare(strict_types=1);

/**
 * POST /profils/upload_document.php (multipart/form-data)
 * Champs : type_document ('photo' | 'cv' | 'legal'), file (fichier), profil_id (optionnel)
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('POST');
verify_csrf();

$user   = requireAuth($pdo);
$config = require __DIR__ . '/../config/env.php';

$typeDoc = clean_text($_POST['type_document'] ?? '', 20);
if (!in_array($typeDoc, ['photo', 'cv', 'legal'], true)) {
    fail('Type de document invalide (photo, cv ou legal)', 422);
}
if (empty($_FILES['file'])) {
    fail('Aucun fichier envoyé', 422);
}

$requestedProfilId = isset($_POST['profil_id']) && $_POST['profil_id'] !== '' ? (int) $_POST['profil_id'] : null;

if ($requestedProfilId !== null) {
    $st = $pdo->prepare('SELECT id FROM profils_economiques WHERE id = ? AND user_id = ? LIMIT 1');
    $st->execute([$requestedProfilId, $user['id']]);
} else {
    $st = $pdo->prepare('SELECT id FROM profils_economiques WHERE user_id = ? ORDER BY id DESC LIMIT 1');
    $st->execute([$user['id']]);
}

$profil = $st->fetch();
if (!$profil) {
    fail('Profil introuvable pour cet utilisateur', 404);
}
$profilId = (int) $profil['id'];

$saved = save_uploaded_document($_FILES['file'], $typeDoc, $config['storage_path']);
$newDiskPath = $config['storage_path'] . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $saved['chemin_stockage']);

try {
    $pdo->beginTransaction();

    // Récupère l'ancien document du même type pour suppression propre après commit
    $stOld = $pdo->prepare('SELECT id, chemin_stockage FROM documents_justificatifs WHERE profil_id = ? AND type_document = ?');
    $stOld->execute([$profilId, $typeDoc]);
    $oldDocs = $stOld->fetchAll();

    $pdo->prepare('DELETE FROM documents_justificatifs WHERE profil_id = ? AND type_document = ?')
        ->execute([$profilId, $typeDoc]);

    $stIns = $pdo->prepare(
        'INSERT INTO documents_justificatifs (profil_id, type_document, nom_fichier, chemin_stockage, mime_type, taille_octets)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stIns->execute([
        $profilId,
        $saved['type_document'],
        $saved['nom_fichier'],
        $saved['chemin_stockage'],
        $saved['mime_type'],
        $saved['taille_octets'],
    ]);
    $docId = (int) $pdo->lastInsertId();

    $pdo->commit();

    foreach ($oldDocs as $old) {
        $oldPath = $config['storage_path'] . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $old['chemin_stockage']);
        if (is_file($oldPath)) {
            @unlink($oldPath);
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (is_file($newDiskPath)) {
        @unlink($newDiskPath);
    }
    fail("Erreur lors de l'enregistrement du document", 500);
}

json_out([
    'success'  => true,
    'document' => [
        'id'            => $docId,
        'type_document' => $saved['type_document'],
        'nom_fichier'   => $saved['nom_fichier'],
        'mime_type'     => $saved['mime_type'],
        'taille_octets' => $saved['taille_octets'],
    ],
], 201);
