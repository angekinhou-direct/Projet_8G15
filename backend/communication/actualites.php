<?php
declare(strict_types=1);

/**
 * GET /communication/actualites.php
 * Renvoie les actualités et annonces publiées (Module E).
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');

$type  = clean_text($_GET['type'] ?? '', 20);
$limit = min(50, max(1, (int) ($_GET['limit'] ?? 20)));

$where  = ['a.est_publie = 1'];
$params = [];

if ($type !== '' && in_array($type, ['annonce', 'actualite'], true)) {
    $where[]  = 'a.type = ?';
    $params[] = $type;
}

$sql = 'SELECT a.id, a.titre, a.contenu, a.type, a.date_publication,
               u.nom AS auteur_nom, u.prenom AS auteur_prenom
        FROM actualites_annonces a
        LEFT JOIN users u ON u.id = a.auteur_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY a.date_publication DESC, a.id DESC
        LIMIT ?';

$st = $pdo->prepare($sql);
$idx = 1;
foreach ($params as $val) {
    $st->bindValue($idx++, $val, PDO::PARAM_STR);
}
$st->bindValue($idx, $limit, PDO::PARAM_INT);
$st->execute();

json_out(['actualites' => $st->fetchAll()]);
