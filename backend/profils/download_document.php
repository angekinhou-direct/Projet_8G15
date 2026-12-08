<?php
declare(strict_types=1);

/**
 * GET /profils/download_document.php?id=...
 * Sert un document stocké hors accès web public avec contrôle strict des droits :
 * - 'photo' : publique si le profil est validé et le compte actif, sinon propriétaire/admin
 * - 'cv' et 'legal' : strictement réservés au propriétaire du profil ou à un admin
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');

$config = require __DIR__ . '/../config/env.php';
$docId  = (int) ($_GET['id'] ?? 0);
if ($docId <= 0) {
    fail('Identifiant de document invalide', 400);
}

$st = $pdo->prepare(
    'SELECT d.id, d.type_document, d.nom_fichier, d.chemin_stockage, d.mime_type,
            p.user_id, p.statut_validation, u.statut_compte
     FROM documents_justificatifs d
     JOIN profils_economiques p ON p.id = d.profil_id
     JOIN users u ON u.id = p.user_id
     WHERE d.id = ?
     LIMIT 1'
);
$st->execute([$docId]);
$doc = $st->fetch();

if (!$doc) {
    fail('Document introuvable', 404);
}

$user    = currentUser($pdo);
$isAdmin = $user !== null && $user['role'] === 'admin' && $user['statut_compte'] === 'actif';
$isOwner = $user !== null && $user['id'] === (int) $doc['user_id'] && $user['statut_compte'] === 'actif';

$isPublicPhoto = $doc['type_document'] === 'photo'
    && $doc['statut_validation'] === 'valide'
    && $doc['statut_compte'] === 'actif';

if (!$isPublicPhoto && !$isOwner && !$isAdmin) {
    fail($user === null ? 'Authentification requise' : 'Accès refusé à ce document', $user === null ? 401 : 403);
}

$baseDir  = realpath($config['storage_path']);
$fullPath = $baseDir !== false ? realpath($baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $doc['chemin_stockage'])) : false;

if ($baseDir === false || $fullPath === false || !str_starts_with($fullPath, $baseDir) || !is_file($fullPath)) {
    fail('Fichier introuvable sur le serveur', 404);
}

$mime = $doc['mime_type'] ?: 'application/octet-stream';
$disposition = $doc['type_document'] === 'photo' ? 'inline' : 'attachment';
$safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $doc['nom_fichier']);

header_remove('Content-Type');
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;
