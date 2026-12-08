<?php
declare(strict_types=1);

/**
 * POST /communication/newsletter.php  { "email": "...", "actif": true|false }
 * GET  /communication/newsletter.php?token=... (désinscription sécurisée)
 */
require __DIR__ . '/../config/bootstrap.php';
$method = require_method('GET', 'POST');

if ($method === 'GET') {
    $token = clean_text($_GET['token'] ?? '', 64);
    if ($token === '') {
        fail('Jeton de désinscription manquant', 400);
    }

    $st = $pdo->prepare('UPDATE abonnes_newsletter SET est_actif = 0 WHERE unsubscribe_token = ?');
    $st->execute([$token]);

    if ($st->rowCount() === 0) {
        fail('Lien de désinscription invalide ou déjà utilisé', 404);
    }

    json_out([
        'success' => true,
        'message' => 'Vous avez bien été désabonné de la newsletter ConnectCom.',
    ]);
}

// POST : abonnement ou mise à jour préférence
verify_csrf();
$data = input();
$user = currentUser($pdo);

$email = strtolower(clean_text($data['email'] ?? ($user['email'] ?? ''), 150));
$actif = isset($data['actif']) ? (bool) $data['actif'] : true;

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fail('Adresse email invalide', 422);
}

$token = bin2hex(random_bytes(32));
$st = $pdo->prepare(
    'INSERT INTO abonnes_newsletter (email, est_actif, unsubscribe_token)
     VALUES (?, ?, ?)
     ON DUPLICATE KEY UPDATE
       est_actif = VALUES(est_actif),
       unsubscribe_token = COALESCE(unsubscribe_token, VALUES(unsubscribe_token))'
);
$st->execute([$email, $actif ? 1 : 0, $token]);

json_out([
    'success' => true,
    'actif'   => $actif,
    'message' => $actif
        ? 'Inscription à la newsletter économique enregistrée.'
        : 'Vous êtes désabonné de la newsletter économique.',
]);
