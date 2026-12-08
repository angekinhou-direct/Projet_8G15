<?php
declare(strict_types=1);

/**
 * Middleware d'authentification et de contrôle d'accès par rôle.
 * Re-vérifie systématiquement le compte en base afin de bloquer
 * immédiatement un utilisateur suspendu ou rejeté.
 */
function currentUser(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $st = $pdo->prepare(
        'SELECT id, nom, prenom, sexe, email, telephone, role, statut_compte
         FROM users
         WHERE id = ?
         LIMIT 1'
    );
    $st->execute([(int) $_SESSION['user_id']]);
    $user = $st->fetch();

    if (!$user) {
        $_SESSION = [];
        return null;
    }

    $user['id'] = (int) $user['id'];
    return $user;
}

function requireAuth(PDO $pdo): array
{
    $user = currentUser($pdo);
    if ($user === null) {
        fail('Authentification requise', 401);
    }

    if ($user['statut_compte'] === 'suspendu') {
        $_SESSION = [];
        fail('Votre compte a été suspendu par l’administration.', 403);
    }
    if ($user['statut_compte'] === 'rejete') {
        $_SESSION = [];
        fail('Votre compte a été rejeté par l’administration.', 403);
    }
    if ($user['statut_compte'] !== 'actif') {
        fail('Votre compte est en attente de validation.', 403);
    }

    return $user;
}

function requireAdmin(PDO $pdo): array
{
    $user = requireAuth($pdo);
    if ($user['role'] !== 'admin') {
        fail('Accès réservé aux administrateurs', 403);
    }
    return $user;
}
