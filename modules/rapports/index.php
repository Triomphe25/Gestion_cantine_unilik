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

// Calcul des indicateurs clés
$total_produits = fetchOne("SELECT COUNT(*) as total FROM produits WHERE statut = 'actif'")['total'];
$total_valeur_achat = fetchOne("SELECT SUM(quantite * prix_achat) as total FROM produits WHERE statut = 'actif'")['total'];
$total_valeur_vente = fetchOne("SELECT SUM(quantite * prix_vente) as total FROM produits WHERE statut = 'actif'")['total'];
$produits_alerte = fetchOne("SELECT COUNT(*) as total FROM produits WHERE quantite <= seuil_alerte AND statut = 'actif'")['total'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rapports de Stock</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-50">
    <div class="min-h-screen">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between items-center py-4">
                    <div>
                        <h1 class="text-2xl font-bold text-gray-900">Rapports de Gestion de Stock</h1>
                        <p class="text-gray-600 mt-1">Analyse et suivi de votre inventaire</p>
                    </div>
                    <div class="flex items-center space-x-4">
                        <a href="index.php" class="text-blue-600 hover:text-blue-800 text-sm">
                            <i class="fas fa-sync-alt mr-1"></i>Actualiser
                        </a>
                        <a href="../../index.php" class="text-gray-600 hover:text-gray-800 text-sm">
                            <i class="fas fa-home mr-1"></i>Dashboard
                        </a>
                    </div>
                </div>
            </div>
        </header>

        <div class="max-w-7xl mx-auto py-6 px-4 sm:px-6 lg:px-8">
            <!-- Filtres -->
            <div class="bg-white rounded-lg shadow-sm border border-gray-200 mb-6">
                <div class="p-4 border-b border-gray-200">
                    <h2 class="text-lg font-semibold text-gray-800">Filtres de rapport</h2>
                </div>
                <form method="GET" class="p-4">
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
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
                        <div class="flex flex-col justify-end space-y-2">
                            <button type="submit" class="w-full px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700 transition-colors">
                                <i class="fas fa-filter mr-2"></i>Appliquer
                            </button>
                            <div class="flex items-center space-x-2">
                                <input type="checkbox" name="seuil_alerte" value="1" <?= $seuil_alerte ? 'checked' : '' ?> 
                                       class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                <label class="text-sm text-gray-700">Stock faible</label>
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Indicateurs clés -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="bg-white rounded-lg border border-gray-200 p-6 text-center">
                    <div class="text-2xl font-bold text-blue-600 mb-2"><?= $total_produits ?></div>
                    <div class="text-sm text-gray-600">Produits en stock</div>
                </div>
                <div class="bg-white rounded-lg border border-gray-200 p-6 text-center">
                    <div class="text-2xl font-bold text-green-600 mb-2"><?= formatPrice($total_valeur_achat) ?></div>
                    <div class="text-sm text-gray-600">Valeur stock (achat)</div>
                </div>
                <div class="bg-white rounded-lg border border-gray-200 p-6 text-center">
                    <div class="text-2xl font-bold text-purple-600 mb-2"><?= formatPrice($total_valeur_vente) ?></div>
                    <div class="text-sm text-gray-600">Valeur stock (vente)</div>
                </div>
                <div class="bg-white rounded-lg border border-gray-200 p-6 text-center">
                    <div class="text-2xl font-bold text-red-600 mb-2"><?= $produits_alerte ?></div>
                    <div class="text-sm text-gray-600">Alertes stock</div>
                </div>
            </div>

            <!-- Alertes stock faible -->
            <?php if ($seuil_alerte && !empty($produits_stock_faible)): ?>
                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4 mb-6">
                    <div class="flex items-center">
                        <i class="fas fa-exclamation-triangle text-yellow-500 mr-3 text-xl"></i>
                        <div>
                            <h3 class="font-semibold text-yellow-800">Alertes de stock faible</h3>
                            <p class="text-yellow-700 text-sm"><?= count($produits_stock_faible) ?> produit(s) ont atteint leur seuil d'alerte.</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Rapport : Produits avec stock faible -->
            <?php if ($seuil_alerte && !empty($produits_stock_faible)): ?>
                <div class="bg-white rounded-lg border border-gray-200 mb-6">
                    <div class="p-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-800">Produits avec stock faible</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Produit</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Catégorie</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Stock actuel</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Seuil alerte</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($produits_stock_faible as $produit): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($produit['reference']) ?></div>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= htmlspecialchars($produit['categorie_nom'] ?? 'Non catégorisé') ?>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <span class="font-medium text-red-600"><?= $produit['quantite'] ?></span> <?= $produit['unite'] ?>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= $produit['seuil_alerte'] ?> <?= $produit['unite'] ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Rapport : Mouvements de stock -->
            <div class="bg-white rounded-lg border border-gray-200 mb-6">
                <div class="p-4 border-b border-gray-200 flex justify-between items-center">
                    <h3 class="text-lg font-semibold text-gray-800">Mouvements de stock</h3>
                    <span class="text-sm text-gray-500 bg-gray-100 px-2 py-1 rounded">
                        <?= count($mouvements_stock) ?> résultat(s)
                    </span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Date</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Produit</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Type</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Quantité</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Utilisateur</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php if (empty($mouvements_stock)): ?>
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-gray-500">
                                        <i class="fas fa-inbox text-4xl text-gray-300 mb-2"></i>
                                        <p>Aucun mouvement de stock trouvé</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($mouvements_stock as $mouvement): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= date('d/m/Y H:i', strtotime($mouvement['date_mouvement'])) ?>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($mouvement['produit_nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($mouvement['reference']) ?></div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <?php
                                            $type_color = [
                                                'entree' => 'bg-green-100 text-green-800',
                                                'sortie' => 'bg-red-100 text-red-800',
                                                'ajustement' => 'bg-blue-100 text-blue-800',
                                                'inventaire' => 'bg-purple-100 text-purple-800'
                                            ];
                                            $type_label = [
                                                'entree' => 'Entrée',
                                                'sortie' => 'Sortie',
                                                'ajustement' => 'Ajustement',
                                                'inventaire' => 'Inventaire'
                                            ];
                                            $color = $type_color[$mouvement['type_mouvement']] ?? 'bg-gray-100 text-gray-800';
                                            $label = $type_label[$mouvement['type_mouvement']] ?? $mouvement['type_mouvement'];
                                            ?>
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?= $color ?>">
                                                <?= $label ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= $mouvement['quantite'] ?>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= htmlspecialchars($mouvement['utilisateur_nom'] . ' ' . $mouvement['utilisateur_prenom']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Rapport : Valeur du stock par catégorie -->
            <div class="bg-white rounded-lg border border-gray-200 mb-6">
                <div class="p-4 border-b border-gray-200">
                    <h3 class="text-lg font-semibold text-gray-800">Valeur du stock par catégorie</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Catégorie</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Nb. produits</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Quantité totale</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Valeur achat</th>
                                <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Valeur vente</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            <?php foreach ($valeur_stock as $categorie): ?>
                                <tr class="hover:bg-gray-50">
                                    <td class="px-4 py-3 font-medium text-gray-900">
                                        <?= htmlspecialchars($categorie['categorie'] ?? 'Non catégorisé') ?>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">
                                        <?= $categorie['nb_produits'] ?>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">
                                        <?= $categorie['total_quantite'] ?>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">
                                        <?= formatPrice($categorie['valeur_achat']) ?>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">
                                        <?= formatPrice($categorie['valeur_vente']) ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Rapport : Top produits -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <!-- Top produits vendus -->
                <div class="bg-white rounded-lg border border-gray-200">
                    <div class="p-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-800">Top 10 produits vendus (30 jours)</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Produit</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Quantité vendue</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Chiffre d'affaires</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($produits_vendus as $produit): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($produit['reference']) ?></div>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= $produit['quantite_vendue'] ?>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= formatPrice($produit['chiffre_affaires']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Top produits achetés -->
                <div class="bg-white rounded-lg border border-gray-200">
                    <div class="p-4 border-b border-gray-200">
                        <h3 class="text-lg font-semibold text-gray-800">Top 10 produits achetés (30 jours)</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Produit</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Quantité achetée</th>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-700">Montant achat</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($produits_achetes as $produit): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-4 py-3">
                                            <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <div class="text-sm text-gray-500"><?= htmlspecialchars($produit['reference']) ?></div>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
                                            <?= $produit['quantite_achetee'] ?>
                                        </td>
                                        <td class="px-4 py-3 text-sm text-gray-600">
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
</body>
</html>