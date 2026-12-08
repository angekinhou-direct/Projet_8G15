<?php
declare(strict_types=1);

/**
 * POST /auth/login.php  { "email": "...", "password": "..." }
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('POST');
verify_csrf();

const MAX_ATTEMPTS = 5;
const LOCK_MINUTES = 15;

$data     = input();
$email    = strtolower(clean_text($data['email'] ?? '', 255));
$password = (string) ($data['password'] ?? '');
$ip       = client_ip();

if ($email === '' || $password === '') {
    fail('Adresse email et mot de passe requis', 422);
}

// Anti force brute : uniquement les échecs (success = 0) des 15 dernières minutes
$st = $pdo->prepare(
    'SELECT COUNT(*)
     FROM login_attempts
     WHERE (email = ? OR ip = ?)
       AND success = 0
       AND attempted_at > (NOW() - INTERVAL ' . LOCK_MINUTES . ' MINUTE)'
);
$st->execute([$email, $ip]);
if ((int) $st->fetchColumn() >= MAX_ATTEMPTS) {
    fail('Trop de tentatives échouées. Réessayez dans ' . LOCK_MINUTES . ' minutes.', 429);
}

$st = $pdo->prepare(
    'SELECT id, nom, prenom, sexe, email, password_hash, telephone, role, statut_compte
     FROM users
     WHERE email = ?
     LIMIT 1'
);
$st->execute([$email]);
$user = $st->fetch();

$dummy = '$2y$12$G4xHs.9fQlLr1whkiXno4uhWeZlnaOtDOLAhZ3tPBy/e2vh5vztB.';
$validPassword = password_verify($password, $user['password_hash'] ?? $dummy);
$ok = $user && $validPassword;

if (!$ok) {
    $pdo->prepare('INSERT INTO login_attempts (user_id, email, ip, success) VALUES (?, ?, ?, 0)')
        ->execute([$user['id'] ?? null, $email, $ip]);
    fail('Email ou mot de passe incorrect', 401);
}

if ($user['statut_compte'] === 'suspendu') {
    fail('Votre compte a été suspendu par l’administration.', 403);
}
if ($user['statut_compte'] === 'rejete') {
    fail('Votre compte a été rejeté par l’administration.', 403);
}
if ($user['statut_compte'] !== 'actif') {
    fail('Votre compte est en attente d’activation par l’administration.', 403);
}

// Enregistre le succès dans l'historique des authentifications
$pdo->prepare('INSERT INTO login_attempts (user_id, email, ip, success) VALUES (?, ?, ?, 1)')
    ->execute([(int) $user['id'], $email, $ip]);

if (password_needs_rehash($user['password_hash'], PASSWORD_BCRYPT, ['cost' => 12])) {
    $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
        ->execute([password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]), (int) $user['id']]);
}

$remember = !empty($data['remember']);
session_regenerate_id(true);
$_SESSION['user_id']    = (int) $user['id'];
$_SESSION['role']       = $user['role'];
$_SESSION['remember']   = $remember;
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));

if ($remember) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie(session_name(), session_id(), [
        'expires'  => time() + (14 * 86400),
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

json_out([
    'user' => [
        'id'            => (int) $user['id'],
        'nom'           => $user['nom'],
        'prenom'        => $user['prenom'],
        'sexe'          => $user['sexe'],
        'email'         => $user['email'],
        'telephone'     => $user['telephone'],
        'role'          => $user['role'],
        'statut_compte' => $user['statut_compte'],
    ],
    'csrf_token' => $_SESSION['csrf_token'],
]);
