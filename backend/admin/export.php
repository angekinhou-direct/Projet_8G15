<?php
declare(strict_types=1);

/**
 * GET /admin/export.php?format=csv|pdf
 * Exportation des données (Excel .csv UTF-8 BOM ou rapport imprimable PDF) (Module D).
 */
require __DIR__ . '/../config/bootstrap.php';
require_method('GET');
$admin = requireAdmin($pdo);

$format = strtolower(clean_text($_GET['format'] ?? 'csv', 10));
if (!in_array($format, ['csv', 'pdf'], true)) {
    fail('Format non supporté (csv ou pdf)', 422);
}

$rows = $pdo->query(
    "SELECT p.id, u.nom, u.prenom, u.email, u.telephone,
            c.nom AS categorie, s.nom AS secteur, n.nom AS niveau_etude,
            p.titre_metier, p.localisation, p.statut_validation, p.date_creation
     FROM profils_economiques p
     JOIN users u              ON u.id = p.user_id
     JOIN categories c         ON c.id = p.categorie_id
     JOIN secteurs_activite s  ON s.id = p.secteur_id
     LEFT JOIN niveaux_etude n ON n.id = p.niveau_etude_id
     ORDER BY p.id DESC"
)->fetchAll();

if ($format === 'csv') {
    log_admin_action($pdo, $admin['id'], 'EXPORT_EXCEL', 'profils_economiques', null, count($rows) . ' profil(s) exporté(s)');

    header_remove('Content-Type');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="connectcom-export-profils.csv"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM UTF-8 pour ouverture directe dans Excel
    fputcsv($out, [
        'ID', 'Nom', 'Prénom', 'Email', 'Téléphone',
        'Catégorie', 'Secteur', "Niveau d'étude", 'Métier', 'Localisation', 'Statut', 'Date création',
    ], ';');

    foreach ($rows as $r) {
        fputcsv($out, [
            $r['id'],
            $r['nom'],
            $r['prenom'],
            $r['email'],
            $r['telephone'] ?? '',
            $r['categorie'],
            $r['secteur'],
            $r['niveau_etude'] ?? '',
            $r['titre_metier'],
            $r['localisation'] ?? '',
            $r['statut_validation'],
            $r['date_creation'],
        ], ';');
    }
    fclose($out);
    exit;
}

// Format PDF : page HTML propre prête à imprimer / enregistrer en PDF
$totaux = $pdo->query('SELECT * FROM v_stats_total')->fetch() ?: [];
log_admin_action($pdo, $admin['id'], 'EXPORT_PDF', 'rapport_communal', null, count($rows) . ' profil(s)');

header_remove('Content-Type');
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Rapport ConnectCom — Export PDF</title>
  <style>
    body { font-family: Arial, sans-serif; color: #1e293b; margin: 28px; font-size: 12px; }
    h1 { color: #166534; margin-bottom: 4px; }
    .meta { color: #64748b; margin-bottom: 18px; }
    .kpis { display: flex; gap: 16px; margin-bottom: 20px; }
    .kpi { border: 1px solid #cbd5e1; border-radius: 6px; padding: 10px 14px; min-width: 120px; }
    .kpi strong { display: block; font-size: 18px; color: #0f172a; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th, td { border: 1px solid #cbd5e1; padding: 6px 8px; text-align: left; }
    th { background: #f1f5f9; font-size: 11px; text-transform: uppercase; }
    @media print { .no-print { display: none; } }
  </style>
</head>
<body>
  <div class="no-print" style="margin-bottom: 16px;">
    <button onclick="window.print()" style="padding:8px 14px;background:#166534;color:#fff;border:none;border-radius:6px;cursor:pointer;font-weight:bold;">
      Imprimer / Enregistrer en PDF
    </button>
  </div>
  <h1>ConnectCom — Rapport des profils &amp; statistiques</h1>
  <p class="meta">Généré le <?= e(date('d/m/Y à H:i')) ?> par <?= e($admin['email']) ?></p>

  <div class="kpis">
    <div class="kpi"><span>Utilisateurs</span><strong><?= (int) ($totaux['comptes_utilisateurs'] ?? 0) ?></strong></div>
    <div class="kpi"><span>Total profils</span><strong><?= (int) ($totaux['nombre_profils'] ?? 0) ?></strong></div>
    <div class="kpi"><span>Validés</span><strong><?= (int) ($totaux['valides'] ?? 0) ?></strong></div>
    <div class="kpi"><span>En attente</span><strong><?= (int) ($totaux['en_attente'] ?? 0) ?></strong></div>
    <div class="kpi"><span>Rejetés</span><strong><?= (int) ($totaux['rejetes'] ?? 0) ?></strong></div>
  </div>

  <table>
    <thead>
      <tr>
        <th>Nom complet</th><th>Email</th><th>Catégorie</th><th>Secteur</th>
        <th>Métier</th><th>Localisation</th><th>Statut</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td><?= e($r['prenom'] . ' ' . $r['nom']) ?></td>
        <td><?= e($r['email']) ?></td>
        <td><?= e($r['categorie']) ?></td>
        <td><?= e($r['secteur']) ?></td>
        <td><?= e($r['titre_metier']) ?></td>
        <td><?= e($r['localisation'] ?? '') ?></td>
        <td><?= e($r['statut_validation']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</body>
</html>
<?php
exit;
