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
$export_type = $_GET['type'] ?? 'pdf';

// Vérifier si c'est une requête HTML pour debug
if (isset($_GET['debug']) && $_GET['debug'] == 'html') {
    $export_type = 'html';
}

// Construction de la requête
$where_conditions = ["p.statut = 'actif'"];
$params = [];

if (!empty($search)) {
    $where_conditions[] = "(p.nom LIKE ? OR p.reference LIKE ? OR p.code_barre LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if (!empty($category) && $category != 'all') {
    $where_conditions[] = "p.categorie_id = ?";
    $params[] = $category;
}

$where_clause = count($where_conditions) > 0 ? implode(' AND ', $where_conditions) : '1=1';

$query = "
    SELECT p.*, c.nom as categorie_nom, f.nom as fournisseur_nom,
           CASE WHEN p.quantite <= p.seuil_alerte THEN 1 ELSE 0 END as alerte_stock
    FROM produits p 
    LEFT JOIN categories c ON p.categorie_id = c.id 
    LEFT JOIN fournisseurs f ON p.fournisseur_id = f.id
    WHERE $where_clause
    ORDER BY p.nom
";

try {
    $produits = fetchAll($query, $params);
} catch (Exception $e) {
    die("Erreur lors de la récupération des produits: " . $e->getMessage());
}

// Calcul des statistiques
$total_produits = count($produits);
$total_valeur_stock = array_sum(array_column($produits, 'prix_achat'));
$total_alertes = count(array_filter($produits, function($p) { 
    return $p['alerte_stock'] == 1; 
}));
$total_valeur_vente = array_sum(array_column($produits, 'prix_vente'));

// Génération du HTML pour le PDF
ob_start(); // Commencer la capture de sortie
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Liste des Produits - <?= htmlspecialchars(APP_NAME) ?></title>
    <style>
        @page {
            margin: 1cm;
            size: A4 landscape;
        }
        body { 
            font-family: "DejaVu Sans", "Arial", sans-serif; 
            font-size: 10px; 
            line-height: 1.4;
            color: #333;
            margin: 0;
            padding: 0;
        }
        .header { 
            text-align: center; 
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 2px solid #2563eb;
        }
        .company-name { 
            font-size: 20px; 
            font-weight: bold; 
            color: #2563eb;
            margin-bottom: 5px;
        }
        .report-title { 
            font-size: 16px; 
            margin: 8px 0;
            color: #374151;
        }
        .report-date { 
            color: #6b7280;
            font-size: 9px;
        }
        .filters-info {
            font-size: 9px;
            color: #6b7280;
            margin: 10px 0;
            text-align: center;
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin-top: 15px;
            font-size: 9px;
        }
        th, td { 
            border: 1px solid #d1d5db; 
            padding: 6px 4px; 
            text-align: left;
        }
        th { 
            background-color: #f3f4f6; 
            font-weight: bold;
            color: #374151;
        }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .alert-stock { 
            background-color: #fef2f2; 
        }
        .alert-text {
            color: #dc2626;
            font-weight: bold;
        }
        .footer { 
            margin-top: 25px; 
            text-align: center; 
            font-size: 8px; 
            color: #9ca3af;
            border-top: 1px solid #e5e7eb;
            padding-top: 10px;
        }
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 10px;
            margin-bottom: 20px;
            background-color: #f8fafc;
            padding: 12px;
            border-radius: 4px;
            border: 1px solid #e2e8f0;
        }
        .summary-card {
            text-align: center;
            padding: 8px;
        }
        .summary-value {
            font-size: 14px;
            font-weight: bold;
            color: #1e40af;
        }
        .summary-label {
            font-size: 8px;
            color: #6b7280;
            margin-top: 2px;
        }
        .no-data {
            text-align: center;
            padding: 30px;
            color: #6b7280;
            font-style: italic;
        }
        .marge-positive {
            color: #059669;
        }
        .marge-negative {
            color: #dc2626;
        }
        .logo {
            text-align: center;
            margin-bottom: 10px;
        }
        .logo-text {
            font-size: 18px;
            font-weight: bold;
            color: #2563eb;
            background-color: #eff6ff;
            padding: 8px 16px;
            border-radius: 4px;
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="logo">
            <div class="logo-text"><?= htmlspecialchars(APP_NAME) ?></div>
        </div>
        <div class="report-title">INVENTAIRE DES PRODUITS</div>
        <div class="report-date">Généré le <?= formatDate(date('Y-m-d H:i:s')) ?></div>
        
        <?php
        // Affichage des filtres appliqués
        $filters = [];
        if (!empty($search)) $filters[] = 'Recherche: "' . htmlspecialchars($search) . '"';
        if (!empty($category) && $category != 'all') {
            $cat_name = fetchOne("SELECT nom FROM categories WHERE id = ?", [$category]);
            if ($cat_name) $filters[] = 'Catégorie: ' . htmlspecialchars($cat_name['nom']);
        }
        
        if (!empty($filters)): ?>
            <div class="filters-info">Filtres appliqués: <?= implode(' | ', $filters) ?></div>
        <?php endif; ?>
    </div>

    <div class="summary-grid">
        <div class="summary-card">
            <div class="summary-value"><?= $total_produits ?></div>
            <div class="summary-label">PRODUITS</div>
        </div>
        <div class="summary-card">
            <div class="summary-value"><?= formatPrice($total_valeur_stock) ?></div>
            <div class="summary-label">VALEUR STOCK</div>
        </div>
        <div class="summary-card">
            <div class="summary-value"><?= formatPrice($total_valeur_vente) ?></div>
            <div class="summary-label">VALEUR VENTE</div>
        </div>
        <div class="summary-card">
            <div class="summary-value"><?= $total_alertes ?></div>
            <div class="summary-label">ALERTES STOCK</div>
        </div>
    </div>

    <?php if (empty($produits)): ?>
        <div class="no-data">
            Aucun produit trouvé avec les critères de recherche actuels.
        </div>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th width="10%">Référence</th>
                    <th width="18%">Nom du Produit</th>
                    <th width="12%">Catégorie</th>
                    <th width="10%" class="text-right">Prix Achat</th>
                    <th width="10%" class="text-right">Prix Vente</th>
                    <th width="8%" class="text-right">Marge</th>
                    <th width="8%" class="text-center">Stock</th>
                    <th width="8%" class="text-center">Seuil</th>
                    <th width="10%">Unité</th>
                    <th width="16%">Fournisseur</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($produits as $produit): 
                    $marge = $produit['prix_vente'] - $produit['prix_achat'];
                    $marge_pourcentage = $produit['prix_achat'] > 0 ? ($marge / $produit['prix_achat']) * 100 : 0;
                    $marge_class = $marge >= 0 ? 'marge-positive' : 'marge-negative';
                    $row_class = $produit['alerte_stock'] ? 'alert-stock' : '';
                ?>
                    <tr class="<?= $row_class ?>">
                        <td><strong><?= htmlspecialchars($produit['reference']) ?></strong></td>
                        <td><?= htmlspecialchars($produit['nom']) ?></td>
                        <td><?= htmlspecialchars($produit['categorie_nom'] ?? '-') ?></td>
                        <td class="text-right"><?= formatPrice($produit['prix_achat']) ?></td>
                        <td class="text-right"><?= formatPrice($produit['prix_vente']) ?></td>
                        <td class="text-right <?= $marge_class ?>">
                            <?= formatPrice($marge) ?><br>
                            <small>(<?= number_format($marge_pourcentage, 1) ?>%)</small>
                        </td>
                        <td class="text-center">
                            <?php if ($produit['alerte_stock']): ?>
                                <span class="alert-text"><?= $produit['quantite'] ?></span>
                            <?php else: ?>
                                <?= $produit['quantite'] ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= $produit['seuil_alerte'] ?></td>
                        <td class="text-center"><?= htmlspecialchars($produit['unite']) ?></td>
                        <td><?= htmlspecialchars($produit['fournisseur_nom'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="footer">
        <p><?= htmlspecialchars(APP_NAME) ?> - <?= APP_VERSION ?> | Page 1/1 | Document confidentiel</p>
        <p>Généré automatiquement le <?= date('d/m/Y à H:i') ?></p>
    </div>
</body>
</html>
<?php
$html = ob_get_clean(); // Récupérer le contenu HTML

// Gestion du type d'export
if ($export_type === 'html') {
    // Export HTML simple
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="liste_produits_' . date('Y-m-d') . '.html"');
    echo $html;
    exit;
}

// Pour debug, afficher le HTML directement
if (isset($_GET['preview'])) {
    echo $html;
    exit;
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Génération du PDF - Liste des Produits</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        body {
            font-family: Arial, sans-serif;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            margin: 0;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        .loading-container {
            text-align: center;
            padding: 40px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 15px;
            backdrop-filter: blur(10px);
            max-width: 500px;
            width: 90%;
        }
        .spinner {
            border: 4px solid rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            border-top: 4px solid white;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .btn {
            background: white;
            color: #667eea;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            margin: 10px 5px;
        }
        .debug-info {
            background: rgba(255, 255, 255, 0.1);
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            font-size: 12px;
            text-align: left;
        }
    </style>
</head>
<body>
    <div class="loading-container">
        <div class="spinner"></div>
        <h2>Génération du PDF en cours</h2>
        <p>Préparation de la liste des produits...</p>
        
        <div style="margin-top: 20px;">
            <button class="btn" onclick="generatePDF()">
                Générer le PDF maintenant
            </button>
            <button class="btn" onclick="window.history.back()">
                Retour à la liste
            </button>
        </div>

        <!-- Info de debug -->
        <div class="debug-info">
            <strong>Informations de debug:</strong><br>
            Produits trouvés: <?= $total_produits ?><br>
            Filtre recherche: "<?= htmlspecialchars($search) ?>"<br>
            Filtre catégorie: "<?= htmlspecialchars($category) ?>"<br>
            <a href="?<?= http_build_query(array_merge($_GET, ['preview' => 1])) ?>" target="_blank" style="color: #90cdf4;">
                Voir l'aperçu HTML
            </a>
        </div>
    </div>

    <!-- Contenu caché pour la génération du PDF -->
    <div id="pdf-content" style="display: none;">
        <?= $html ?>
    </div>

    <script>
        function generatePDF() {
            const element = document.getElementById('pdf-content');
            const filename = 'liste_produits_<?= date('Y-m-d') ?>.pdf';
            
            const options = {
                margin: [0.5, 0.5, 0.5, 0.5],
                filename: filename,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { 
                    scale: 2,
                    useCORS: true,
                    logging: true
                },
                jsPDF: { 
                    unit: 'cm', 
                    format: 'a4', 
                    orientation: 'landscape'
                }
            };
            
            html2pdf()
                .set(options)
                .from(element)
                .save()
                .then(() => {
                    document.querySelector('.loading-container').innerHTML = `
                        <div style="text-align: center;">
                            <div style="font-size: 48px; color: #10b981; margin-bottom: 20px;">✓</div>
                            <h2>PDF Généré avec Succès</h2>
                            <p>Le fichier "${filename}" a été téléchargé.</p>
                            <button class="btn" onclick="window.location.href='index.php'" style="margin-top: 20px;">
                                Retour aux produits
                            </button>
                        </div>
                    `;
                })
                .catch(error => {
                    console.error('Erreur:', error);
                    alert('Erreur lors de la génération du PDF: ' + error.message);
                });
        }
        
        // Démarrer automatiquement
        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(generatePDF, 1000);
        });
    </script>
</body>
</html>