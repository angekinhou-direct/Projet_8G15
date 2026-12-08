<?php
declare(strict_types=1);

/**
 * GET /referentiels/index.php
 * Renvoie les listes de référence (catégories actives, secteurs, niveaux d'étude).
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');

$categories = $pdo->query(
    'SELECT id, nom, description, ordre_affichage
     FROM categories
     WHERE est_active = 1
     ORDER BY ordre_affichage ASC, nom ASC'
)->fetchAll();

$secteurs = $pdo->query(
    'SELECT id, nom
     FROM secteurs_activite
     ORDER BY nom ASC'
)->fetchAll();

$niveaux = $pdo->query(
    'SELECT id, nom, ordre_affichage
     FROM niveaux_etude
     ORDER BY ordre_affichage ASC, id ASC'
)->fetchAll();

json_out([
    'categories'    => $categories,
    'secteurs'      => $secteurs,
    'niveaux_etude' => $niveaux,
]);
