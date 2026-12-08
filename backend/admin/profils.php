<?php
declare(strict_types=1);

/**
 * GET / POST / PUT /admin/profils.php
 * Liste les profils pour modération, puis valide ou rejette avec motif + audit.
 */
require __DIR__ . '/../config/bootstrap.php';
$method = require_method('GET', 'POST', 'PUT');
$admin  = requireAdmin($pdo);

if ($method === 'GET') {
    $statut = clean_text($_GET['statut'] ?? '', 20);
    $q      = clean_text($_GET['q'] ?? '', 120);

    $where  = [];
    $params = [];

    if ($statut !== '' && in_array($statut, ['en_attente', 'valide', 'rejete'], true)) {
        $where[]  = 'p.statut_validation = ?';
        $params[] = $statut;
    }
    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = '(u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ? OR p.titre_metier LIKE ? OR s.nom LIKE ?)';
        array_push($params, $like, $like, $like, $like, $like);
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $st = $pdo->prepare(
        "SELECT p.id, p.user_id, p.titre_metier, p.localisation, p.bio, p.competences, p.experiences,
                p.statut_validation, p.date_validation, p.motif_rejet, p.date_creation,
                u.nom, u.prenom, u.email, u.telephone, u.statut_compte,
                c.nom AS categorie, s.nom AS secteur, n.nom AS niveau_etude
         FROM profils_economiques p
         JOIN users u              ON u.id = p.user_id
         JOIN categories c         ON c.id = p.categorie_id
         JOIN secteurs_activite s  ON s.id = p.secteur_id
         LEFT JOIN niveaux_etude n ON n.id = p.niveau_etude_id
         $whereSql
         ORDER BY FIELD(p.statut_validation, 'en_attente', 'valide', 'rejete'), p.id DESC"
    );
    $st->execute($params);
    $profiles = $st->fetchAll();

    // Attache les documents justificatifs de chaque profil
    $stDocs = $pdo->prepare(
        'SELECT id, type_document, nom_fichier, mime_type, taille_octets
         FROM documents_justificatifs
         WHERE profil_id = ?
         ORDER BY id DESC'
    );
    foreach ($profiles as &$prof) {
        $stDocs->execute([(int) $prof['id']]);
        $prof['documents'] = $stDocs->fetchAll();
    }
    unset($prof);

    json_out(['profiles' => $profiles]);
}

// POST / PUT : valider ou rejeter un profil
verify_csrf();
$data     = input();
$profilId = (int) ($data['profil_id'] ?? 0);
$action   = clean_text($data['action'] ?? '', 20);
$motif    = clean_text($data['motif_rejet'] ?? '', 255);

if ($profilId <= 0 || !in_array($action, ['valider', 'rejeter'], true)) {
    fail('Paramètres invalides (profil_id et action valider/rejeter requis)', 422);
}
if ($action === 'rejeter' && $motif === '') {
    fail('Veuillez préciser le motif du rejet', 422);
}

$st = $pdo->prepare(
    'SELECT p.id, p.user_id, u.nom, u.prenom
     FROM profils_economiques p
     JOIN users u ON u.id = p.user_id
     WHERE p.id = ?
     LIMIT 1'
);
$st->execute([$profilId]);
$target = $st->fetch();

if (!$target) {
    fail('Profil introuvable', 404);
}

try {
    $pdo->beginTransaction();

    if ($action === 'valider') {
        $pdo->prepare(
            "UPDATE profils_economiques
             SET statut_validation = 'valide', date_validation = NOW(), motif_rejet = NULL
             WHERE id = ?"
        )->execute([$profilId]);

        $pdo->prepare(
            "UPDATE users SET statut_compte = 'actif' WHERE id = ? AND statut_compte = 'en_attente'"
        )->execute([(int) $target['user_id']]);

        log_admin_action(
            $pdo,
            $admin['id'],
            'VALIDATION_PROFIL',
            'profils_economiques',
            $profilId,
            'Profil validé : ' . $target['prenom'] . ' ' . $target['nom']
        );
    } else {
        $pdo->prepare(
            "UPDATE profils_economiques
             SET statut_validation = 'rejete', date_validation = NOW(), motif_rejet = ?
             WHERE id = ?"
        )->execute([$motif, $profilId]);

        log_admin_action(
            $pdo,
            $admin['id'],
            'REJET_PROFIL',
            'profils_economiques',
            $profilId,
            $motif
        );
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail('Erreur lors de la mise à jour du statut du profil', 500);
}

json_out([
    'success'   => true,
    'profil_id' => $profilId,
    'statut'    => $action === 'valider' ? 'valide' : 'rejete',
    'message'   => $action === 'valider' ? 'Profil validé avec succès.' : 'Profil rejeté avec motif enregistré.',
]);
