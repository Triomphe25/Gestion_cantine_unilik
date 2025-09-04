<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

// Récupération des paramètres de filtrage
$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';

// Construction de la requête
$where_conditions = ["p.statut = 'actif'"];
$params = [];

if ($search) {
    $where_conditions[] = "(p.nom LIKE ? OR p.reference LIKE ? OR p.code_barre LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($category) {
    $where_conditions[] = "p.categorie_id = ?";
    $params[] = $category;
}

$where_clause = implode(' AND ', $where_conditions);

$query = "
    SELECT p.*, c.nom as categorie_nom, f.nom as fournisseur_nom,
           CASE WHEN p.quantite <= p.seuil_alerte THEN 1 ELSE 0 END as alerte_stock
    FROM produits p 
    LEFT JOIN categories c ON p.categorie_id = c.id 
    LEFT JOIN fournisseurs f ON p.fournisseur_id = f.id
    WHERE $where_clause
    ORDER BY p.nom
";

$produits = fetchAll($query, $params);

// Génération du HTML pour le PDF
$html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Liste des Produits</title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 12px; }
        .header { text-align: center; margin-bottom: 30px; }
        .company-name { font-size: 24px; font-weight: bold; color: #2563eb; }
        .report-title { font-size: 18px; margin: 10px 0; }
        .report-date { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f8f9fa; font-weight: bold; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .alert-stock { background-color: #fee2e2; color: #dc2626; }
        .footer { margin-top: 30px; text-align: center; font-size: 10px; color: #666; }
        .summary { background-color: #f8f9fa; padding: 15px; margin-bottom: 20px; }
        .summary-item { display: inline-block; margin-right: 30px; }
    </style>
</head>
<body>
    <div class="header">
        <div class="company-name">' . APP_NAME . '</div>
        <div class="report-title">Liste des Produits</div>
        <div class="report-date">Généré le ' . formatDate(date('Y-m-d H:i:s')) . '</div>
    </div>

    <div class="summary">
        <div class="summary-item">
            <strong>Nombre de produits:</strong> ' . count($produits) . '
        </div>
        <div class="summary-item">
            <strong>Valeur du stock:</strong> ' . formatPrice(array_sum(array_column($produits, 'prix_achat'))) . '
        </div>
        <div class="summary-item">
            <strong>Alertes stock:</strong> ' . count(array_filter($produits, function($p) { return $p['alerte_stock']; })) . '
        </div>
    </div>

    <table>
        <thead>
            <tr>
                <th>Référence</th>
                <th>Nom</th>
                <th>Catégorie</th>
                <th class="text-right">Prix Achat</th>
                <th class="text-right">Prix Vente</th>
                <th class="text-center">Stock</th>
                <th>Fournisseur</th>
            </tr>
        </thead>
        <tbody>';

foreach ($produits as $produit) {
    $row_class = $produit['alerte_stock'] ? 'alert-stock' : '';
    $html .= '
        <tr class="' . $row_class . '">
            <td>' . htmlspecialchars($produit['reference']) . '</td>
            <td>' . htmlspecialchars($produit['nom']) . '</td>
            <td>' . htmlspecialchars($produit['categorie_nom'] ?? '-') . '</td>
            <td class="text-right">' . formatPrice($produit['prix_achat']) . '</td>
            <td class="text-right">' . formatPrice($produit['prix_vente']) . '</td>
            <td class="text-center">' . $produit['quantite'] . ' ' . $produit['unite'] . '</td>
            <td>' . htmlspecialchars($produit['fournisseur_nom'] ?? '-') . '</td>
        </tr>';
}

$html .= '
        </tbody>
    </table>

    <div class="footer">
        <p>Document généré automatiquement par ' . APP_NAME . ' - Version ' . APP_VERSION . '</p>
    </div>
</body>
</html>';

// Configuration des headers pour le PDF
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="liste_produits_' . date('Y-m-d') . '.pdf"');

// Utilisation de Dompdf via CDN (alternative simple)
// En production, il faudrait installer Dompdf via Composer
?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script>
    // Génération du PDF côté client
    const element = document.createElement('div');
    element.innerHTML = `<?= addslashes($html) ?>`;
    
    html2pdf()
        .from(element)
        .set({
            margin: 1,
            filename: 'liste_produits_<?= date('Y-m-d') ?>.pdf',
            html2canvas: { scale: 2 },
            jsPDF: { unit: 'cm', format: 'a4', orientation: 'landscape' }
        })
        .save();
</script>

<?php
// Pour une implémentation complète avec Dompdf serveur
/*
require_once '../../vendor/autoload.php';
use Dompdf\Dompdf;
use Dompdf\Options;

$options = new Options();
$options->set('defaultFont', 'Arial');
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'landscape');
$dompdf->render();
$dompdf->stream("liste_produits_" . date('Y-m-d') . ".pdf");
*/
?>