<?php
declare(strict_types=1);

/**
 * GET /admin/audit.php
 * Consultation du journal d'audit administrateur (Module F).
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');
requireAdmin($pdo);

$limit = min(200, max(1, (int) ($_GET['limit'] ?? 50)));

$st = $pdo->prepare(
    'SELECT j.id, j.action, j.cible_type, j.cible_id, j.details, j.date_action,
            u.email AS admin_email, u.nom AS admin_nom, u.prenom AS admin_prenom
     FROM journal_audit_admin j
     LEFT JOIN users u ON u.id = j.admin_id
     ORDER BY j.date_action DESC, j.id DESC
     LIMIT ?'
);
$st->bindValue(1, $limit, PDO::PARAM_INT);
$st->execute();

json_out(['logs' => $st->fetchAll()]);
