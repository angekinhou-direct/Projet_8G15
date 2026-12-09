<?php
declare(strict_types=1);

/**
 * GET /annuaire/rechercher.php
 * Recherche simple & avancée, filtrage, tri et pagination sur v_annuaire.
 * Paramètres : q, categorie_id, secteur_id, niveau_etude_id, localisation, sort, page, limit
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');

$q            = clean_text($_GET['q'] ?? '', 120);
$categorieId  = isset($_GET['categorie_id']) && $_GET['categorie_id'] !== '' ? (int) $_GET['categorie_id'] : null;
$secteurId    = isset($_GET['secteur_id']) && $_GET['secteur_id'] !== '' ? (int) $_GET['secteur_id'] : null;
$niveauId     = isset($_GET['niveau_etude_id']) && $_GET['niveau_etude_id'] !== '' ? (int) $_GET['niveau_etude_id'] : null;
$localisation = clean_text($_GET['localisation'] ?? '', 120);
$sort         = clean_text($_GET['sort'] ?? 'recent', 20);

$page  = max(1, (int) ($_GET['page'] ?? 1));
$limit = min(50, max(1, (int) ($_GET['limit'] ?? 12)));
$offset = ($page - 1) * $limit;

$where  = [];
$params = [];

if ($categorieId !== null && $categorieId > 0) {
    $where[]  = 'v.categorie_id = ?';
    $params[] = $categorieId;
}
if ($secteurId !== null && $secteurId > 0) {
    $where[]  = 'v.secteur_id = ?';
    $params[] = $secteurId;
}
if ($niveauId !== null && $niveauId > 0) {
    $where[]  = 'v.niveau_etude_id = ?';
    $params[] = $niveauId;
}
if ($localisation !== '') {
    $where[]  = 'v.localisation LIKE ?';
    $params[] = '%' . $localisation . '%';
}
if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = '(v.nom LIKE ? OR v.prenom LIKE ? OR v.titre_metier LIKE ? OR v.bio LIKE ? OR v.competences LIKE ? OR v.experiences LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like, $like);
}

$whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$orderSql = match ($sort) {
    'name_asc'  => 'ORDER BY v.nom ASC, v.prenom ASC',
    'name_desc' => 'ORDER BY v.nom DESC, v.prenom DESC',
    'category'  => 'ORDER BY v.categorie ASC, v.nom ASC',
    default     => 'ORDER BY v.date_validation DESC, v.id DESC',
};

$stCount = $pdo->prepare("SELECT COUNT(*) FROM v_annuaire v $whereSql");
$stCount->execute($params);
$total = (int) $stCount->fetchColumn();

$sql = "SELECT v.id, v.nom, v.prenom, v.titre_metier, v.localisation, v.bio,
               v.competences, v.experiences, v.categorie_id, v.categorie,
               v.secteur_id, v.secteur, v.niveau_etude_id, v.niveau_etude,
               v.date_validation, v.email, v.telephone,
               (SELECT d.id
                FROM documents_justificatifs d
                WHERE d.profil_id = v.id AND d.type_document = 'photo'
                ORDER BY d.id DESC LIMIT 1) AS photo_id
        FROM v_annuaire v
        $whereSql
        $orderSql
        LIMIT ? OFFSET ?";

$st = $pdo->prepare($sql);
$idx = 1;
foreach ($params as $val) {
    $st->bindValue($idx++, $val, is_int($val) ? PDO::PARAM_INT : PDO::PARAM_STR);
}
$st->bindValue($idx++, $limit, PDO::PARAM_INT);
$st->bindValue($idx++, $offset, PDO::PARAM_INT);
$st->execute();

$profiles = $st->fetchAll();

json_out([
    'profiles'   => $profiles,
    'pagination' => [
        'page'        => $page,
        'limit'       => $limit,
        'total'       => $total,
        'total_pages' => (int) ceil($total / $limit),
    ],
]);
