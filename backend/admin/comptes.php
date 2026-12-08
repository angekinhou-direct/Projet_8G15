<?php
declare(strict_types=1);

/**
 * GET / POST / PUT /admin/comptes.php
 * Gestion des comptes utilisateurs (actif, suspendu, rejete, en_attente).
 */
require __DIR__ . '/../config/bootstrap.php';
$method = require_method('GET', 'POST', 'PUT');
$admin  = requireAdmin($pdo);

if ($method === 'GET') {
    $statut = clean_text($_GET['statut'] ?? '', 20);
    $q      = clean_text($_GET['q'] ?? '', 120);

    $where  = [];
    $params = [];

    if ($statut !== '' && in_array($statut, ['actif', 'en_attente', 'suspendu', 'rejete'], true)) {
        $where[]  = 'statut_compte = ?';
        $params[] = $statut;
    }
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(nom LIKE ? OR prenom LIKE ? OR email LIKE ?)';
        array_push($params, $like, $like, $like);
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $st = $pdo->prepare(
        "SELECT id, nom, prenom, sexe, email, telephone, role, statut_compte, date_creation
         FROM users
         $whereSql
         ORDER BY id DESC"
    );
    $st->execute($params);

    json_out(['users' => $st->fetchAll()]);
}

verify_csrf();
$data      = input();
$userId    = (int) ($data['user_id'] ?? 0);
$newStatut = clean_text($data['statut_compte'] ?? '', 20);

if ($userId <= 0 || !in_array($newStatut, ['actif', 'suspendu', 'rejete', 'en_attente'], true)) {
    fail('Paramètres invalides', 422);
}

$st = $pdo->prepare('SELECT id, nom, prenom, role, statut_compte FROM users WHERE id = ? LIMIT 1');
$st->execute([$userId]);
$target = $st->fetch();

if (!$target) {
    fail('Utilisateur introuvable', 404);
}
if ($target['role'] === 'admin') {
    fail('Impossible de modifier le statut d’un compte administrateur depuis cet écran', 403);
}

$pdo->prepare('UPDATE users SET statut_compte = ? WHERE id = ?')->execute([$newStatut, $userId]);

$actionLog = match ($newStatut) {
    'actif'    => 'ACTIVATION_COMPTE',
    'suspendu' => 'SUSPENSION_COMPTE',
    'rejete'   => 'REJET_COMPTE',
    default    => 'MODIF_STATUT_COMPTE',
};

log_admin_action(
    $pdo,
    $admin['id'],
    $actionLog,
    'users',
    $userId,
    $target['prenom'] . ' ' . $target['nom'] . ' -> ' . $newStatut
);

json_out([
    'success'       => true,
    'user_id'       => $userId,
    'statut_compte' => $newStatut,
    'message'       => 'Statut du compte mis à jour.',
]);
