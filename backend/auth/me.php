<?php
declare(strict_types=1);

// GET /auth/me.php : renvoie l'utilisateur connecté (401 si non authentifié, ou 200 avec ?optional=1)
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');

if (isset($_GET['optional'])) {
    $user = currentUser($pdo);
    $isActive = $user !== null && ($user['statut_compte'] ?? '') === 'actif';
    json_out([
        'authenticated' => $isActive,
        'user'          => $isActive ? $user : null,
        'csrf_token'    => csrf_token(),
    ]);
}

$user = requireAuth($pdo);
json_out([
    'authenticated' => true,
    'user'          => $user,
    'csrf_token'    => csrf_token(),
]);
