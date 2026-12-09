<?php
declare(strict_types=1);

/**
 * GET /annuaire/detail.php?id=...
 * Fiche détaillée d'un profil validé (Module B : bio, compétences, expériences, contacts).
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    fail('Identifiant de profil invalide', 400);
}

$st = $pdo->prepare(
    "SELECT v.id, v.nom, v.prenom, v.email, v.telephone,
            v.titre_metier, v.localisation, v.bio, v.competences, v.experiences,
            v.categorie_id, v.categorie, v.secteur_id, v.secteur,
            v.niveau_etude_id, v.niveau_etude, v.date_validation,
            (SELECT d.id
             FROM documents_justificatifs d
             WHERE d.profil_id = v.id AND d.type_document = 'photo'
             ORDER BY d.id DESC LIMIT 1) AS photo_id
     FROM v_annuaire v
     WHERE v.id = ?
     LIMIT 1"
);
$st->execute([$id]);
$profil = $st->fetch();

if (!$profil) {
    fail('Profil introuvable ou non publié', 404);
}

json_out(['profil' => $profil]);
