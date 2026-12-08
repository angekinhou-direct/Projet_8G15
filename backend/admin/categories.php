<?php
declare(strict_types=1);

/**
 * GET / POST / PUT /admin/categories.php
 * Gestion des catégories de l'annuaire (Module D).
 */
require __DIR__ . '/../config/bootstrap.php';
$method = require_method('GET', 'POST', 'PUT');
$admin  = requireAdmin($pdo);

if ($method === 'GET') {
    $categories = $pdo->query(
        'SELECT id, nom, description, ordre_affichage, est_active
         FROM categories
         ORDER BY ordre_affichage ASC, id ASC'
    )->fetchAll();
    json_out(['categories' => $categories]);
}

verify_csrf();
$data = input();

$id          = isset($data['id']) && $data['id'] !== '' ? (int) $data['id'] : null;
$nom         = clean_text($data['nom'] ?? '', 80);
$description = clean_text($data['description'] ?? '', 255);
$ordre       = isset($data['ordre_affichage']) ? (int) $data['ordre_affichage'] : 0;
$estActive   = isset($data['est_active']) ? (bool) $data['est_active'] : true;

if ($id === null) {
    if ($nom === '') {
        fail('Le nom de la catégorie est obligatoire', 422);
    }
    try {
        $st = $pdo->prepare(
            'INSERT INTO categories (nom, description, ordre_affichage, est_active) VALUES (?, ?, ?, ?)'
        );
        $st->execute([$nom, $description !== '' ? $description : null, $ordre, $estActive ? 1 : 0]);
        $newId = (int) $pdo->lastInsertId();
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            fail('Une catégorie avec ce nom existe déjà', 409);
        }
        fail('Erreur lors de la création de la catégorie', 500);
    }

    log_admin_action($pdo, $admin['id'], 'AJOUT_CATEGORIE', 'categories', $newId, $nom);
    json_out(['success' => true, 'id' => $newId, 'message' => 'Catégorie créée.'], 201);
}

// Mise à jour ou activation/désactivation d'une catégorie existante
$st = $pdo->prepare('SELECT id, nom, description, ordre_affichage, est_active FROM categories WHERE id = ? LIMIT 1');
$st->execute([$id]);
$existing = $st->fetch();
if (!$existing) {
    fail('Catégorie introuvable', 404);
}

$finalNom   = $nom !== '' ? $nom : $existing['nom'];
$finalDesc  = array_key_exists('description', $data) ? ($description !== '' ? $description : null) : $existing['description'];
$finalOrdre = array_key_exists('ordre_affichage', $data) ? $ordre : (int) $existing['ordre_affichage'];
$finalAct   = array_key_exists('est_active', $data) ? ($estActive ? 1 : 0) : (int) $existing['est_active'];

try {
    $pdo->prepare(
        'UPDATE categories SET nom = ?, description = ?, ordre_affichage = ?, est_active = ? WHERE id = ?'
    )->execute([$finalNom, $finalDesc, $finalOrdre, $finalAct, $id]);
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        fail('Une autre catégorie porte déjà ce nom', 409);
    }
    fail('Erreur lors de la mise à jour', 500);
}

log_admin_action(
    $pdo,
    $admin['id'],
    'MODIF_CATEGORIE',
    'categories',
    $id,
    $finalNom . ' (active=' . $finalAct . ')'
);

json_out(['success' => true, 'message' => 'Catégorie mise à jour.']);
