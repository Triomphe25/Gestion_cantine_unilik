<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

// Paramètres de filtrage
$date_debut = $_GET['date_debut'] ?? date('Y-m-01');
$date_fin = $_GET['date_fin'] ?? date('Y-m-t');
$categorie_id = $_GET['categorie_id'] ?? '';
$type_mouvement = $_GET['type_mouvement'] ?? '';
$seuil_alerte = isset($_GET['seuil_alerte']) ? (bool)$_GET['seuil_alerte'] : false;

// Récupérer les catégories pour le filtre
$categories = fetchAll("SELECT id, nom FROM categories WHERE statut = 'actif' ORDER BY nom");

// Rapport 1: Produits avec stock faible
$produits_stock_faible = [];
if ($seuil_alerte) {
    $query = "
        SELECT p.*, c.nom as categorie_nom 
        FROM produits p 
        LEFT JOIN categories c ON p.categorie_id = c.id 
        WHERE p.quantite <= p.seuil_alerte AND p.statut = 'actif'
        ORDER BY p.quantite ASC
    ";
    $produits_stock_faible = fetchAll($query);
}

// Rapport 2: Mouvements de stock
$where_conditions = ["DATE(m.date_mouvement) BETWEEN ? AND ?"];
$params = [$date_debut, $date_fin];

if ($categorie_id) {
    $where_conditions[] = "p.categorie_id = ?";
    $params[] = $categorie_id;
}

if ($type_mouvement) {
    $where_conditions[] = "m.type_mouvement = ?";
    $params[] = $type_mouvement;
}

$where_clause = implode(' AND ', $where_conditions);

$mouvements_query = "
    SELECT m.*, p.nom as produit_nom, p.reference, c.nom as categorie_nom,
           u.nom as utilisateur_nom, u.prenom as utilisateur_prenom
    FROM mouvements_stock m
    LEFT JOIN produits p ON m.produit_id = p.id
    LEFT JOIN categories c ON p.categorie_id = c.id
    LEFT JOIN utilisateurs u ON m.utilisateur_id = u.id
    WHERE $where_clause
    ORDER BY m.date_mouvement DESC
";

$mouvements_stock = fetchAll($mouvements_query, $params);

// Rapport 3: Valeur du stock par catégorie
$valeur_stock_query = "
    SELECT 
        c.nom as categorie,
        COUNT(p.id) as nb_produits,
        SUM(p.quantite) as total_quantite,
        SUM(p.quantite * p.prix_achat) as valeur_achat,
        SUM(p.quantite * p.prix_vente) as valeur_vente
    FROM produits p
    LEFT JOIN categories c ON p.categorie_id = c.id
    WHERE p.statut = 'actif'
    GROUP BY c.id, c.nom
    ORDER BY valeur_achat DESC
";

$valeur_stock = fetchAll($valeur_stock_query);

// Rapport 4: Produits les plus vendus (30 derniers jours)
$produits_vendus_query = "
    SELECT 
        p.id,
        p.nom,
        p.reference,
        SUM(dv.quantite) as quantite_vendue,
        SUM(dv.sous_total) as chiffre_affaires
    FROM details_ventes dv
    LEFT JOIN produits p ON dv.produit_id = p.id
    LEFT JOIN ventes v ON dv.vente_id = v.id
    WHERE v.date_vente >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    AND v.statut = 'validee'
    GROUP BY p.id, p.nom, p.reference
    ORDER BY quantite_vendue DESC
    LIMIT 10
";

$produits_vendus = fetchAll($produits_vendus_query);

// Rapport 5: Produits les plus achetés (30 derniers jours)
$produits_achetes_query = "
    SELECT 
        p.id,
        p.nom,
        p.reference,
        SUM(da.quantite) as quantite_achetee,
        SUM(da.sous_total) as montant_achat
    FROM details_achats da
    LEFT JOIN produits p ON da.produit_id = p.id
    LEFT JOIN achats a ON da.achat_id = a.id
    WHERE a.date_achat >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    GROUP BY p.id, p.nom, p.reference
    ORDER BY quantite_achetee DESC
    LIMIT 10
";

$produits_achetes = fetchAll($produits_achetes_query);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports de Stock</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body class="bg-gray-100">
    <div class="flex h-screen">
        <!-- Sidebar -->
        <nav class="w-64 bg-gray-800 text-white">
            <div class="p-4">
                <h1 class="text-xl font-bold">GESTION CANTINE UNILUK</h1>
            </div>
            <ul class="mt-4">
                <li><a href="../../index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-tachometer-alt mr-2"></i>Dashboard</a></li>
                <li><a href="../produits/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-box mr-2"></i>Produits</a></li>
                <li><a href="../ventes/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
                <li><a href="../stock/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
                <li><a href="../achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
                
                <!-- Menu Rapports avec sous-menu -->
                <li class="relative">
                    <a href="index.php" class="block px-4 py-2 hover:bg-gray-700 bg-gray-700">
                        <i class="fas fa-chart-bar mr-2"></i>Rapports
                        <i class="fas fa-chevron-down ml-2 text-xs"></i>
                    </a>
                    <!-- Sous-menu des rapports -->
                    <ul class="ml-4 mt-1 space-y-1">
                        <li><a href="fiche_stock.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-file-alt mr-2"></i>Fiche Stock CMP
                        </a></li>
                        <li><a href="ventes_journalieres.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-calendar-day mr-2"></i>Ventes Journalières
                        </a></li>
                        <li><a href="../stock/bon_entree.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-sign-in-alt mr-2"></i>Bon d'Entrée
                        </a></li>
                        <li><a href="../stock/bon_sortie.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-sign-out-alt mr-2"></i>Bon de Sortie
                        </a></li>
                        <li><a href="index.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-chart-pie mr-2"></i>Rapports Généraux
                        </a></li>
                    </ul>
                </li>
                
                <li><a href="../../logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300">
                    <i class="fas fa-sign-out-alt mr-2"></i>Déconnexion
                </a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6">
                <h2 class="text-2xl font-bold text-gray-800">Rapports de Gestion de Stock</h2>
                <p class="text-gray-600">Analyse et suivi de votre inventaire</p>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-lg shadow mb-6 p-4">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-5 gap-4 items-end">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Date début</label>
                        <input type="date" name="date_debut" value="<?= $date_debut ?>" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Date fin</label>
                        <input type="date" name="date_fin" value="<?= $date_fin ?>" 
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
                        <label class="block text-sm font-medium text-gray-700 mb-1">Type mouvement</label>
                        <select name="type_mouvement" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <option value="">Tous types</option>
                            <option value="entree" <?= $type_mouvement === 'entree' ? 'selected' : '' ?>>Entrées</option>
                            <option value="sortie" <?= $type_mouvement === 'sortie' ? 'selected' : '' ?>>Sorties</option>
                            <option value="ajustement" <?= $type_mouvement === 'ajustement' ? 'selected' : '' ?>>Ajustements</option>
                        </select>
                    </div>
                    <div class="flex space-x-2">
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                            <i class="fas fa-filter mr-1"></i>Filtrer
                        </button>
                        <a href="index.php" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400">
                            Reset
                        </a>
                        <label class="flex items-center space-x-2">
                            <input type="checkbox" name="seuil_alerte" value="1" <?= $seuil_alerte ? 'checked' : '' ?> class="rounded">
                            <span class="text-sm">Stock faible</span>
                        </label>
                    </div>
                </form>
            </div>

            <!-- Alertes stock faible -->
            <?php if ($seuil_alerte && !empty($produits_stock_faible)): ?>
                <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4 mb-6">
                    <div class="flex">
                        <div class="flex-shrink-0">
                            <i class="fas fa-exclamation-triangle h-5 w-5 text-yellow-400"></i>
                        </div>
                        <div class="ml-3">
                            <h3 class="text-sm font-medium text-yellow-800">
                                Alertes de stock faible
                            </h3>
                            <div class="mt-2 text-sm text-yellow-700">
                                <p><?= count($produits_stock_faible) ?> produit(s) ont atteint leur seuil d'alerte.</p>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Cartes de résumé -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                <?php
                // Calcul des indicateurs clés
                $total_produits = fetchOne("SELECT COUNT(*) as total FROM produits WHERE statut = 'actif'")['total'];
                $total_valeur_achat = fetchOne("SELECT SUM(quantite * prix_achat) as total FROM produits WHERE statut = 'actif'")['total'];
                $total_valeur_vente = fetchOne("SELECT SUM(quantite * prix_vente) as total FROM produits WHERE statut = 'actif'")['total'];
                $produits_alerte = fetchOne("SELECT COUNT(*) as total FROM produits WHERE quantite <= seuil_alerte AND statut = 'actif'")['total'];
                ?>

                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                            <i class="fas fa-boxes"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Produits en stock</p>
                            <p class="text-2xl font-bold text-gray-900"><?= $total_produits ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-green-100 text-green-600">
                            <i class="fas fa-euro-sign"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Valeur stock (achat)</p>
                            <p class="text-2xl font-bold text-gray-900"><?= formatPrice($total_valeur_achat) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-purple-100 text-purple-600">
                            <i class="fas fa-euro-sign"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Valeur stock (vente)</p>
                            <p class="text-2xl font-bold text-gray-900"><?= formatPrice($total_valeur_vente) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-red-100 text-red-600">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Alertes stock</p>
                            <p class="text-2xl font-bold text-gray-900"><?= $produits_alerte ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Graphiques -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <!-- Valeur du stock par catégorie -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4">Valeur du stock par catégorie</h3>
                    <div class="h-64">
                        <canvas id="stockValueChart"></canvas>
                    </div>
                </div>

                <!-- Mouvements de stock -->
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4">Mouvements de stock (30 jours)</h3>
                    <div class="h-64">
                        <canvas id="stockMovementChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Rapport détaillé : Produits avec stock faible -->
            <?php if ($seuil_alerte && !empty($produits_stock_faible)): ?>
                <div class="bg-white rounded-lg shadow overflow-hidden mb-6">
                    <div class="px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Produits avec stock faible</h3>
                        <p class="text-sm text-gray-600">Produits atteignant ou dépassant leur seuil d'alerte</p>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Catégorie</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stock actuel</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Seuil alerte</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">État</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($produits_stock_faible as $produit): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($produit['reference']) ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= htmlspecialchars($produit['categorie_nom'] ?? 'Non catégorisé') ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= $produit['quantite'] ?> <?= $produit['unite'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= $produit['seuil_alerte'] ?> <?= $produit['unite'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-red-100 text-red-800">
                                                Stock faible
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Rapport détaillé : Mouvements de stock -->
            <div class="bg-white rounded-lg shadow overflow-hidden mb-6">
                <div class="px-6 py-4 border-b bg-gray-50">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-lg font-semibold">Mouvements de stock</h3>
                            <p class="text-sm text-gray-600">Historique des entrées, sorties et ajustements</p>
                        </div>
                        <span class="text-sm text-gray-500">
                            <?= count($mouvements_stock) ?> résultat(s)
                        </span>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quantité</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Référence</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Utilisateur</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($mouvements_stock)): ?>
                                <tr>
                                    <td colspan="6" class="px-6 py-4 text-center text-gray-500">
                                        Aucun mouvement de stock trouvé
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($mouvements_stock as $mouvement): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= formatDateTime($mouvement['date_mouvement']) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($mouvement['produit_nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($mouvement['reference']) ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                <?php
                                                switch ($mouvement['type_mouvement']) {
                                                    case 'entree': echo 'bg-green-100 text-green-800'; break;
                                                    case 'sortie': echo 'bg-red-100 text-red-800'; break;
                                                    default: echo 'bg-gray-100 text-gray-800';
                                                }
                                                ?>">
                                                <?php
                                                switch ($mouvement['type_mouvement']) {
                                                    case 'entree': echo 'Entrée'; break;
                                                    case 'sortie': echo 'Sortie'; break;
                                                    case 'ajustement': echo 'Ajustement'; break;
                                                    case 'inventaire': echo 'Inventaire'; break;
                                                    default: echo $mouvement['type_mouvement'];
                                                }
                                                ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= $mouvement['quantite'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= htmlspecialchars($mouvement['reference']) ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= htmlspecialchars($mouvement['utilisateur_nom'] . ' ' . $mouvement['utilisateur_prenom']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Rapport détaillé : Valeur du stock par catégorie -->
            <div class="bg-white rounded-lg shadow overflow-hidden mb-6">
                <div class="px-6 py-4 border-b bg-gray-50">
                    <h3 class="text-lg font-semibold">Valeur du stock par catégorie</h3>
                    <p class="text-sm text-gray-600">Répartition de la valeur du stock</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Catégorie</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Nb. produits</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quantité totale</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valeur achat</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Valeur vente</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php foreach ($valeur_stock as $categorie): ?>
                                <tr>
                                    <td class="px-6 py-4 whitespace-nowrap font-medium text-gray-900">
                                        <?= htmlspecialchars($categorie['categorie'] ?? 'Non catégorisé') ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?= $categorie['nb_produits'] ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?= $categorie['total_quantite'] ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?= formatPrice($categorie['valeur_achat']) ?>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                        <?= formatPrice($categorie['valeur_vente']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Rapport détaillé : Top produits vendus et achetés -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <!-- Top produits vendus -->
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Top 10 des produits vendus (30 jours)</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quantité vendue</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Chiffre d'affaires</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($produits_vendus as $produit): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($produit['reference']) ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= $produit['quantite_vendue'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= formatPrice($produit['chiffre_affaires']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Top produits achetés -->
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Top 10 des produits achetés (30 jours)</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quantité achetée</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant achat</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php foreach ($produits_achetes as $produit): ?>
                                    <tr>
                                        <td class="px-6 py-4 whitespace-nowrap">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($produit['reference']) ?></div>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= $produit['quantite_achetee'] ?>
                                        </td>
                                        <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                            <?= formatPrice($produit['montant_achat']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Graphique de la valeur du stock par catégorie
        const stockValueCtx = document.getElementById('stockValueChart').getContext('2d');
        const stockValueChart = new Chart(stockValueCtx, {
            type: 'pie',
            data: {
                labels: [<?php 
                    foreach ($valeur_stock as $categorie) {
                        echo "'" . addslashes($categorie['categorie'] ?? 'Non catégorisé') . "',";
                    }
                ?>],
                datasets: [{
                    data: [<?php 
                        foreach ($valeur_stock as $categorie) {
                            echo $categorie['valeur_achat'] . ",";
                        }
                    ?>],
                    backgroundColor: [
                        '#3B82F6', '#10B981', '#EF4444', '#F59E0B', '#8B5CF6',
                        '#EC4899', '#06B6D4', '#84CC16', '#F97316', '#6366F1'
                    ]
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                    },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                return context.label + ': ' + formatPrice(context.raw);
                            }
                        }
                    }
                }
            }
        });

        // Graphique des mouvements de stock (données factices pour l'exemple)
        const movementCtx = document.getElementById('stockMovementChart').getContext('2d');
        const movementChart = new Chart(movementCtx, {
            type: 'bar',
            data: {
                labels: ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'],
                datasets: [
                    {
                        label: 'Entrées',
                        data: [12, 19, 8, 15, 10, 5, 7],
                        backgroundColor: '#10B981',
                    },
                    {
                        label: 'Sorties',
                        data: [8, 12, 6, 9, 14, 7, 10],
                        backgroundColor: '#EF4444',
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        stacked: false,
                    },
                    y: {
                        stacked: false,
                        beginAtZero: true
                    }
                }
            }
        });

        // Fonction pour formater les prix
        function formatPrice(value) {
            return new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }).format(value);
        }
    </script>
</body>
</html>