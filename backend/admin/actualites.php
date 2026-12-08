<?php
declare(strict_types=1);

/**
 * GET / POST / PUT / DELETE /admin/actualites.php
 * Gestion des actualités économiques et annonces de la mairie (Module E).
 */
require __DIR__ . '/../config/bootstrap.php';
$method = require_method('GET', 'POST', 'PUT', 'DELETE');
$admin  = requireAdmin($pdo);

if ($method === 'GET') {
    $items = $pdo->query(
        'SELECT a.id, a.titre, a.contenu, a.type, a.date_publication, a.est_publie,
                u.nom AS auteur_nom, u.prenom AS auteur_prenom
         FROM actualites_annonces a
         LEFT JOIN users u ON u.id = a.auteur_id
         ORDER BY a.id DESC'
    )->fetchAll();

    $abonnes = (int) $pdo->query('SELECT COUNT(*) FROM abonnes_newsletter WHERE est_actif = 1')->fetchColumn();

    json_out([
        'actualites'         => $items,
        'abonnes_newsletter' => $abonnes,
    ]);
}

verify_csrf();
$data = input();

if ($method === 'DELETE') {
    $id = (int) ($data['id'] ?? ($_GET['id'] ?? 0));
    if ($id <= 0) {
        fail('Identifiant requis', 400);
    }
    $st = $pdo->prepare('DELETE FROM actualites_annonces WHERE id = ?');
    $st->execute([$id]);
    if ($st->rowCount() === 0) {
        fail('Publication introuvable', 404);
    }
    log_admin_action($pdo, $admin['id'], 'SUPPRESSION_ACTUALITE', 'actualites_annonces', $id, 'Publication supprimée');
    json_out(['success' => true, 'message' => 'Publication supprimée.']);
}

$id        = isset($data['id']) && $data['id'] !== '' ? (int) $data['id'] : null;
$titre     = clean_text($data['titre'] ?? '', 200);
$contenu   = clean_text($data['contenu'] ?? '', 5000);
$type      = clean_text($data['type'] ?? 'annonce', 20);
$estPublie = isset($data['est_publie']) ? (bool) $data['est_publie'] : false;

if (!in_array($type, ['annonce', 'actualite'], true)) {
    fail('Type invalide (annonce ou actualite)', 422);
}

if ($id === null) {
    if ($titre === '' || $contenu === '') {
        fail('Titre et contenu sont obligatoires', 422);
    }
    $st = $pdo->prepare(
        'INSERT INTO actualites_annonces (auteur_id, titre, contenu, type, date_publication, est_publie)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $st->execute([
        $admin['id'],
        $titre,
        $contenu,
        $type,
        $estPublie ? date('Y-m-d H:i:s') : null,
        $estPublie ? 1 : 0,
    ]);
    $newId = (int) $pdo->lastInsertId();

    log_admin_action($pdo, $admin['id'], 'CREATION_ACTUALITE', 'actualites_annonces', $newId, $titre);
    json_out(['success' => true, 'id' => $newId, 'message' => 'Publication enregistrée.'], 201);
}

$st = $pdo->prepare('SELECT id, titre, contenu, type, date_publication, est_publie FROM actualites_annonces WHERE id = ? LIMIT 1');
$st->execute([$id]);
$existing = $st->fetch();
if (!$existing) {
    fail('Publication introuvable', 404);
}

$finalTitre   = $titre !== '' ? $titre : $existing['titre'];
$finalContenu = $contenu !== '' ? $contenu : $existing['contenu'];
$finalType    = array_key_exists('type', $data) ? $type : $existing['type'];
$finalPub     = array_key_exists('est_publie', $data) ? ($estPublie ? 1 : 0) : (int) $existing['est_publie'];
$finalDate    = $finalPub === 1 ? ($existing['date_publication'] ?: date('Y-m-d H:i:s')) : null;

$pdo->prepare(
    'UPDATE actualites_annonces SET titre = ?, contenu = ?, type = ?, date_publication = ?, est_publie = ? WHERE id = ?'
)->execute([$finalTitre, $finalContenu, $finalType, $finalDate, $finalPub, $id]);

log_admin_action(
    $pdo,
    $admin['id'],
    'PUBLICATION_ACTUALITE',
    'actualites_annonces',
    $id,
    $finalTitre . ' (publie=' . $finalPub . ')'
);

json_out(['success' => true, 'message' => 'Publication mise à jour.']);
