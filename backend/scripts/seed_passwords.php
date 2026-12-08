<?php
declare(strict_types=1);

// Initialise de vrais hash bcrypt sur les comptes de test issus de Basededonnes.sql.
// Usage CLI : C:\xampp\php\php.exe scripts/seed_passwords.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI uniquement');
}

require __DIR__ . '/../config/db.php';

$adminHash = password_hash('Admin@2026', PASSWORD_BCRYPT, ['cost' => 12]);
$userHash  = password_hash('User@2026123', PASSWORD_BCRYPT, ['cost' => 12]);

$pdo->prepare("UPDATE users SET password_hash = ? WHERE role = 'admin' AND password_hash = 'HASH_A_GENERER'")
    ->execute([$adminHash]);
$pdo->prepare("UPDATE users SET password_hash = ? WHERE role = 'utilisateur' AND password_hash = 'HASH_A_GENERER'")
    ->execute([$userHash]);

echo "Mots de passe de test initialisés (admin: Admin@2026 | utilisateurs: User@2026123).\n";
