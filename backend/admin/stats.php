<?php
declare(strict_types=1);

/**
 * GET /admin/stats.php
 * Statistiques municipales issues des vues SQL (Module D).
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');
requireAdmin($pdo);

$totaux       = $pdo->query('SELECT * FROM v_stats_total')->fetch() ?: [];
$parSecteur   = $pdo->query('SELECT secteur, total FROM v_stats_par_secteur ORDER BY total DESC, secteur ASC')->fetchAll();
$parNiveau    = $pdo->query(
    'SELECT n.nom AS niveau_etude, COUNT(p.id) AS total
     FROM niveaux_etude n
     LEFT JOIN profils_economiques p ON p.niveau_etude_id = n.id AND p.statut_validation = \'valide\'
     GROUP BY n.id, n.nom, n.ordre_affichage
     ORDER BY n.ordre_affichage ASC, n.id ASC'
)->fetchAll();
$parCategorie = $pdo->query('SELECT categorie, total FROM v_stats_par_categorie ORDER BY total DESC, categorie ASC')->fetchAll();
$abonnesActifs = (int) $pdo->query('SELECT COUNT(*) FROM abonnes_newsletter WHERE est_actif = 1')->fetchColumn();

json_out([
    'totaux'         => [
        'comptes_utilisateurs' => (int) ($totaux['comptes_utilisateurs'] ?? 0),
        'nombre_profils'       => (int) ($totaux['nombre_profils'] ?? 0),
        'valides'              => (int) ($totaux['valides'] ?? 0),
        'en_attente'           => (int) ($totaux['en_attente'] ?? 0),
        'rejetes'              => (int) ($totaux['rejetes'] ?? 0),
        'abonnes_newsletter'   => $abonnesActifs,
    ],
    'par_secteur'    => $parSecteur,
    'par_niveau'     => $parNiveau,
    'par_categorie'  => $parCategorie,
]);
