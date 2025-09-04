<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';


requireLogin();

// Paramètres de filtrage
$search = $_GET['search'] ?? '';
$categorie_id = $_GET['categorie_id'] ?? '';
$fournisseur_id = $_GET['fournisseur_id'] ?? '';
$seuil_alerte = isset($_GET['seuil_alerte']) ? (bool)$_GET['seuil_alerte'] : false;
$stock_faible = isset($_GET['stock_faible']) ? (bool)$_GET['stock_faible'] : false;
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 50;
$offset = ($page - 1) * $limit;

// Récupérer les catégories et fournisseurs pour les filtres
$categories = fetchAll("SELECT id, nom FROM categories WHERE statut = 'actif' ORDER BY nom");
$fournisseurs = fetchAll("SELECT id, nom FROM fournisseurs WHERE statut = 'actif' ORDER BY nom");

// Construction de la requête
$where_conditions = ["p.statut = 'actif'"];
$params = [];

if ($search) {
    $where_conditions[] = "(p.nom LIKE ? OR p.reference LIKE ? OR p.code_barre LIKE ?)";
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($categorie_id) {
    $where_conditions[] = "p.categorie_id = ?";
    $params[] = $categorie_id;
}

if ($fournisseur_id) {
    $where_conditions[] = "p.fournisseur_id = ?";
    $params[] = $fournisseur_id;
}

if ($seuil_alerte) {
    $where_conditions[] = "p.quantite <= p.seuil_alerte";
}

if ($stock_faible) {
    $where_conditions[] = "p.quantite <= 5";
}

$where_clause = implode(' AND ', $where_conditions);

// Récupération des produits
$query = "
    SELECT p.*, c.nom as categorie_nom, f.nom as fournisseur_nom,
           (p.quantite * p.prix_achat) as valeur_achat,
           (p.quantite * p.prix_vente) as valeur_vente
    FROM produits p 
    LEFT JOIN categories c ON p.categorie_id = c.id 
    LEFT JOIN fournisseurs f ON p.fournisseur_id = f.id 
    WHERE $where_clause
    ORDER BY p.quantite ASC, p.nom ASC
    LIMIT $limit OFFSET $offset
";

$produits = fetchAll($query, $params);

// Calcul des totaux
$totaux_query = "
    SELECT 
        COUNT(*) as nb_produits,
        SUM(p.quantite) as total_quantite,
        SUM(p.quantite * p.prix_achat) as total_valeur_achat,
        SUM(p.quantite * p.prix_vente) as total_valeur_vente,
        SUM(CASE WHEN p.quantite <= p.seuil_alerte THEN 1 ELSE 0 END) as nb_alertes
    FROM produits p 
    WHERE $where_clause
";

$totaux = fetchOne($totaux_query, $params);

// Récupérer les produits en alerte de stock
$produits_alerte = fetchAll("
    SELECT COUNT(*) as count 
    FROM produits 
    WHERE quantite <= seuil_alerte AND statut = 'actif'
")[0]['count'];

$message = '';
if (isset($_SESSION['message'])) {
    $message = $_SESSION['message'];
    unset($_SESSION['message']);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion du Stock</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <div class="flex h-screen">
        <!-- Sidebar -->
        <nav class="w-64 bg-gray-800 text-white">
            <div class="p-4">
                <h1 class="text-xl font-bold">GESTION CANTINE UNILUK</h1>
            </div>
            <ul class="mt-4">
                <li><a href="../index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-tachometer-alt mr-2"></i>Dashboard</a></li>
                <li><a href="../produits/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-box mr-2"></i>Produits</a></li>
                <li><a href="../ventes/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
                <li><a href="index.php" class="block px-4 py-2 hover:bg-gray-700 bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
                <li><a href="../achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
                <li><a href="../rapports/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-chart-bar mr-2"></i>Rapports</a></li>
                <li><a href="../logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300"><i class="fas fa-sign-out-alt mr-2"></i>Déconnexion</a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6">
                <div class="flex justify-between items-center">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Gestion du Stock</h2>
                        <p class="text-gray-600">Suivi et gestion de l'inventaire</p>
                    </div>
                    <div class="flex space-x-2">
                        <a href="ajustement.php" class="bg-blue-600 text-white px-4 py-2 rounded-lg hover:bg-blue-700">
                            <i class="fas fa-adjust mr-2"></i>Ajustement
                        </a>
                        <a href="inventaire.php" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
                            <i class="fas fa-clipboard-list mr-2"></i>Inventaire
                        </a>
                    </div>
                </div>
            </div>

            <?php if ($message): ?>
                <?= $message ?>
            <?php endif; ?>

            <!-- Alertes stock faible -->
            <?php if ($produits_alerte > 0 && !$seuil_alerte): ?>
                <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-6">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="fas fa-exclamation-triangle h-5 w-5 text-yellow-400"></i>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-yellow-800">
                                Alertes de stock
                            </h3>
                            <div class="mt-2 text-sm text-yellow-700">
                                <p><?= $produits_alerte ?> produit(s) ont atteint leur seuil d'alerte.</p>
                                <a href="?seuil_alerte=1" class="font-medium underline mt-1 inline-block">
                                    Voir les produits concernés
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Statistiques -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                            <i class="fas fa-boxes"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Produits en stock</p>
                            <p class="text-2xl font-bold text-gray-900"><?= $totaux['nb_produits'] ?? 0 ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-green-100 text-green-600">
                            <i class="fas fa-cubes"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Quantité totale</p>
                            <p class="text-2xl font-bold text-gray-900"><?= $totaux['total_quantite'] ?? 0 ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-purple-100 text-purple-600">
                            <i class="fas fa-euro-sign"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Valeur stock (achat)</p>
                            <p class="text-2xl font-bold text-gray-900"><?= formatPrice($totaux['total_valeur_achat'] ?? 0) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-orange-100 text-orange-600">
                            <i class="fas fa-euro-sign"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Valeur stock (vente)</p>
                            <p class="text-2xl font-bold text-gray-900"><?= formatPrice($totaux['total_valeur_vente'] ?? 0) ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-lg shadow mb-6 p-4">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Recherche</label>
                        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                               placeholder="Nom, référence, code-barre..." 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Catégorie</label>
                        <select name="categorie_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Toutes catégories</option>
                            <?php foreach ($categories as $categorie): ?>
                                <option value="<?= $categorie['id'] ?>" <?= $categorie_id == $categorie['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($categorie['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Fournisseur</label>
                        <select name="fournisseur_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Tous fournisseurs</option>
                            <?php foreach ($fournisseurs as $fournisseur): ?>
                                <option value="<?= $fournisseur['id'] ?>" <?= $fournisseur_id == $fournisseur['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($fournisseur['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex flex-col space-y-2">
                        <label class="flex items-center space-x-2">
                            <input type="checkbox" name="seuil_alerte" value="1" <?= $seuil_alerte ? 'checked' : '' ?> class="rounded">
                            <span class="text-sm">Seuil alerte</span>
                        </label>
                        <label class="flex items-center space-x-2">
                            <input type="checkbox" name="stock_faible" value="1" <?= $stock_faible ? 'checked' : '' ?> class="rounded">
                            <span class="text-sm">Stock faible (<5)</span>
                        </label>
                    </div>
                    <div class="flex space-x-2">
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                            <i class="fas fa-filter mr-1"></i>Filtrer
                        </button>
                        <a href="index.php" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400">
                            Reset
                        </a>
                        <a href="export.php?<?= http_build_query($_GET) ?>" class="px-4 py-2 bg-green-600 text-white rounded-md hover:bg-green-700">
                            <i class="fas fa-file-export mr-1"></i>Export
                        </a>
                    </div>
                </form>
            </div>

            <!-- Liste des produits -->
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 border-b bg-gray-50">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold">
                            Produits (<?= count($produits) ?> sur <?= $totaux['nb_produits'] ?? 0 ?>)
                        </h3>
                        <span class="text-sm text-gray-500">
                            <?php if ($seuil_alerte): ?>
                                <i class="fas fa-exclamation-triangle text-yellow-500 mr-1"></i>
                                <?= $totaux['nb_alertes'] ?? 0 ?> produit(s) en alerte
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Référence</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Catégorie</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stock</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Seuil</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Prix Achat</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Prix Vente</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valeur</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($produits)): ?>
                                <tr>
                                    <td colspan="9" class="px-6 py-4 text-center text-gray-500">
                                        Aucun produit trouvé
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($produits as $produit): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <?php if ($produit['description']): ?>
                                                <div class="text-sm text-gray-500 truncate max-w-xs"><?= htmlspecialchars($produit['description']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <div class="font-mono"><?= htmlspecialchars($produit['reference']) ?></div>
                                            <?php if ($produit['code_barre']): ?>
                                                <div class="text-xs text-gray-500"><?= htmlspecialchars($produit['code_barre']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-500">
                                            <?= htmlspecialchars($produit['categorie_nom'] ?? 'N/A') ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="flex items-center">
                                                <span class="text-sm font-medium <?= $produit['quantite'] <= $produit['seuil_alerte'] ? 'text-red-600' : 'text-green-600' ?>">
                                                    <?= $produit['quantite'] ?> <?= $produit['unite'] ?>
                                                </span>
                                                <?php if ($produit['quantite'] <= $produit['seuil_alerte']): ?>
                                                    <i class="fas fa-exclamation-triangle ml-2 text-yellow-500" title="Stock faible"></i>
                                                <?php endif; ?>
                                            </div>
                                            <div class="w-full bg-gray-200 rounded-full h-1 mt-1">
                                                <div class="bg-<?= $produit['quantite'] <= $produit['seuil_alerte'] ? 'red' : 'green' ?>-500 h-1 rounded-full" 
                                                     style="width: <?= min(100, ($produit['quantite'] / max($produit['seuil_alerte'] * 2, 1)) * 100) ?>%">
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-500">
                                            <?= $produit['seuil_alerte'] ?> <?= $produit['unite'] ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= formatPrice($produit['prix_achat']) ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= formatPrice($produit['prix_vente']) ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <div class="font-medium"><?= formatPrice($produit['valeur_vente']) ?></div>
                                            <div class="text-xs text-gray-500">Achat: <?= formatPrice($produit['valeur_achat']) ?></div>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-medium">
                                            <div class="flex space-x-2">
                                                <a href="../produits/view.php?id=<?= $produit['id'] ?>" class="text-blue-600 hover:text-blue-900" title="Voir">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="../produits/edit.php?id=<?= $produit['id'] ?>" class="text-yellow-600 hover:text-yellow-900" title="Modifier">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="ajustement.php?produit_id=<?= $produit['id'] ?>" class="text-purple-600 hover:text-purple-900" title="Ajuster stock">
                                                    <i class="fas fa-adjust"></i>
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Pagination -->
            <?php if ($totaux['nb_produits'] > $limit): ?>
                <div class="mt-6 flex justify-center">
                    <nav class="flex items-center space-x-2">
                        <?php if ($page > 1): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page - 1])) ?>" class="px-3 py-1 border rounded-md text-sm">
                                <i class="fas fa-chevron-left"></i> Précédent
                            </a>
                        <?php endif; ?>
                        
                        <span class="text-sm text-gray-600">
                            Page <?= $page ?> sur <?= ceil($totaux['nb_produits'] / $limit) ?>
                        </span>
                        
                        <?php if ($page * $limit < $totaux['nb_produits']): ?>
                            <a href="?<?= http_build_query(array_merge($_GET, ['page' => $page + 1])) ?>" class="px-3 py-1 border rounded-md text-sm">
                                Suivant <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Fonction pour confirmer la suppression
        function confirmDelete() {
            return confirm('Êtes-vous sûr de vouloir supprimer ce produit ? Cette action est irréversible.');
        }

        // Auto-submit des checkboxes
        document.querySelectorAll('input[type="checkbox"][name="seuil_alerte"], input[type="checkbox"][name="stock_faible"]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                this.form.submit();
            });
        });
    </script>
</body>
</html>