<?php
declare(strict_types=1);

/**
 * POST /auth/change_password.php
 * { "old_password": "...", "new_password": "...", "confirm_password": "..." }
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('POST');
verify_csrf();

$user = requireAuth($pdo);
$data = input();

$oldPwd     = (string) ($data['old_password'] ?? '');
$newPwd     = (string) ($data['new_password'] ?? '');
$confirmPwd = (string) ($data['confirm_password'] ?? '');

if ($oldPwd === '') {
    fail('Le mot de passe actuel est requis', 422);
}
if (strlen($newPwd) < 12 || strlen($newPwd) > 72) {
    fail('Le nouveau mot de passe doit contenir entre 12 et 72 caractères', 422);
}
if (!preg_match('/[A-Za-z]/', $newPwd) || !preg_match('/\d/', $newPwd)) {
    fail('Le nouveau mot de passe doit contenir au moins une lettre et un chiffre', 422);
}
if ($newPwd !== $confirmPwd) {
    fail('La confirmation du mot de passe ne correspond pas', 422);
}

$st = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
$st->execute([$user['id']]);
$row = $st->fetch();

if (!$row || !password_verify($oldPwd, $row['password_hash'])) {
    fail('Mot de passe actuel incorrect', 401);
}

$newHash = password_hash($newPwd, PASSWORD_BCRYPT, ['cost' => 12]);
$pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, $user['id']]);
session_regenerate_id(true);

json_out([
    'success' => true,
    'message' => 'Mot de passe mis à jour avec succès.',
]);
