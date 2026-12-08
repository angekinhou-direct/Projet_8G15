<?php
declare(strict_types=1);

// Usage CLI :
//   C:\xampp\php\php.exe scripts/create_admin.php admin@commune.bj Admin@2026 Mairie Admin
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI uniquement');
}

require __DIR__ . '/../config/db.php';

$email    = strtolower(trim((string) ($argv[1] ?? '')));
$password = (string) ($argv[2] ?? '');
$nom      = trim((string) ($argv[3] ?? 'Mairie'));
$prenom   = trim((string) ($argv[4] ?? 'Admin'));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) {
    exit("Usage : php scripts/create_admin.php email motdepasse(12+ caracteres) [nom] [prenom]\n");
}

$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
$st = $pdo->prepare(
    "INSERT INTO users (nom, prenom, email, password_hash, role, statut_compte, consentement_rgpd_at)
     VALUES (?, ?, ?, ?, 'admin', 'actif', NOW())
     ON DUPLICATE KEY UPDATE
       password_hash = VALUES(password_hash),
       role = 'admin',
       statut_compte = 'actif'"
);
$st->execute([$nom, $prenom, $email, $hash]);

echo "Administrateur prêt : $email\n";
