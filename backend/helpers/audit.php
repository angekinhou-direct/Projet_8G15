<?php
declare(strict_types=1);

/**
 * Enregistre une action d'administration dans journal_audit_admin (Module F).
 */
function log_admin_action(
    PDO $pdo,
    ?int $adminId,
    string $action,
    ?string $cibleType = null,
    ?int $cibleId = null,
    ?string $details = null
): void {
    $cleanDetails = $details !== null ? clean_text($details, 255) : null;
    $st = $pdo->prepare(
        'INSERT INTO journal_audit_admin (admin_id, action, cible_type, cible_id, details)
         VALUES (?, ?, ?, ?, ?)'
    );
    $st->execute([
        $adminId,
        clean_text($action, 80),
        $cibleType !== null ? clean_text($cibleType, 60) : null,
        $cibleId,
        $cleanDetails,
    ]);
}
