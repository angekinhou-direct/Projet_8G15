<?php
declare(strict_types=1);

/**
 * Gestion sécurisée de l'upload de pièces justificatives (Module A).
 */
function save_uploaded_document(array $file, string $type, string $baseStoragePath): array
{
    $rules = [
        'photo' => [
            'max_bytes' => 2 * 1024 * 1024,
            'mimes'     => ['image/jpeg' => 'jpg', 'image/png' => 'png'],
        ],
        'cv' => [
            'max_bytes' => 5 * 1024 * 1024,
            'mimes'     => ['application/pdf' => 'pdf'],
        ],
        'legal' => [
            'max_bytes' => 5 * 1024 * 1024,
            'mimes'     => ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'],
        ],
    ];

    if (!isset($rules[$type])) {
        fail('Type de document non autorisé', 422);
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        fail("Erreur lors de l'envoi du fichier ($type)", 422);
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > $rules[$type]['max_bytes']) {
        $maxMo = (int) ($rules[$type]['max_bytes'] / (1024 * 1024));
        fail("Le fichier ($type) dépasse la taille maximale de {$maxMo} Mo", 422);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($file['tmp_name']) ?: '';
    if (!isset($rules[$type]['mimes'][$mime])) {
        fail("Format de fichier invalide pour $type", 422);
    }

    $ext       = $rules[$type]['mimes'][$mime];
    $targetDir = rtrim($baseStoragePath, '/\\') . DIRECTORY_SEPARATOR . $type;
    if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
        fail('Impossible de créer le dossier de stockage', 500);
    }

    $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
    $targetPath = $targetDir . DIRECTORY_SEPARATOR . $storedName;

    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        fail("Impossible d'enregistrer le fichier sur le serveur", 500);
    }

    $originalName = clean_text(basename((string) ($file['name'] ?? ($type . '.' . $ext))), 200);

    return [
        'type_document'   => $type,
        'nom_fichier'     => $originalName,
        'chemin_stockage' => $type . '/' . $storedName,
        'mime_type'       => $mime,
        'taille_octets'   => $size,
    ];
}
