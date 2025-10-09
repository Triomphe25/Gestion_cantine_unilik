<?php
session_start();
// Correction du chemin d'inclusion
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/database.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

// Paramètres
$produit_id = $_GET['produit_id'] ?? '';
$date_debut = $_GET['date_debut'] ?? date('Y-m-01');
$date_fin = $_GET['date_fin'] ?? date('Y-m-t');
$categorie_id = $_GET['categorie_id'] ?? '';

// Récupérer les catégories et fournisseurs pour les filtres
$categories = fetchAll("SELECT id, nom FROM categories WHERE statut = 'actif' ORDER BY nom");
$produits = fetchAll("SELECT id, nom, reference FROM produits WHERE statut = 'actif' ORDER BY nom");

// Calcul du coût moyen pondéré
if ($produit_id) {
    $cmp_query = "
        SELECT 
            p.*,
            c.nom as categorie_nom,
            f.nom as fournisseur_nom,
            COALESCE((
                SELECT SUM(da.quantite * da.prix_achat) / NULLIF(SUM(da.quantite), 0)
                FROM details_achats da
                JOIN achats a ON da.achat_id = a.id
                WHERE da.produit_id = p.id AND a.date_achat <= ?
            ), p.prix_achat) as cmp
        FROM produits p
        LEFT JOIN categories c ON p.categorie_id = c.id
        LEFT JOIN fournisseurs f ON p.fournisseur_id = f.id
        WHERE p.id = ?
    ";
    
    $fiche_stock = fetchOne($cmp_query, [$date_fin, $produit_id]);
    
    // Mouvements de stock
    $mouvements = fetchAll("
        SELECT m.*, u.nom as utilisateur_nom, u.prenom as utilisateur_prenom
        FROM mouvements_stock m
        LEFT JOIN utilisateurs u ON m.utilisateur_id = u.id
        WHERE m.produit_id = ? AND DATE(m.date_mouvement) BETWEEN ? AND ?
        ORDER BY m.date_mouvement DESC
    ", [$produit_id, $date_debut, $date_fin]);
    
    // Valeur du stock
    if ($fiche_stock) {
        $valeur_stock = $fiche_stock['quantite'] * $fiche_stock['cmp'];
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fiche Stock</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @media print {
            body * {
                visibility: hidden;
            }
            #fiche-stock-print, #fiche-stock-print * {
                visibility: visible;
            }
            #fiche-stock-print {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
            }
            .no-print {
                display: none !important;
            }
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="flex h-screen">
        <!-- Sidebar -->
        <nav class="w-64 bg-gray-800 text-white no-print">
            <div class="p-4">
                <h1 class="text-xl font-bold">Gestion cantine</h1>
            </div>
            <ul class="mt-4">
                <li><a href="../../index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-tachometer-alt mr-2"></i>Dashboard</a></li>
                <li><a href="../produits/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-box mr-2"></i>Produits</a></li>
                <li><a href="../ventes/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
                <li><a href="../stock/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
                <li><a href="../achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
                
                <!-- Menu Rapports -->
                <li class="relative">
                    <a href="index.php" class="block px-4 py-2 hover:bg-gray-700 bg-gray-700">
                        <i class="fas fa-chart-bar mr-2"></i>Rapports
                        <i class="fas fa-chevron-down ml-2 text-xs"></i>
                    </a>
                    <!-- Sous-menu des rapports -->
                    <ul class="ml-4 mt-1 space-y-1">
                        <li><a href="fiche_stock.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-file-alt mr-2"></i>Fiche Stock 
                        </a></li>
                        <li><a href="ventes_journalieres.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-calendar-day mr-2"></i>Ventes Journalières
                        </a></li>
                        
                        <li><a href="index.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                            <i class="fas fa-chart-pie mr-2"></i>Rapports Généraux
                        </a></li>
                    </ul>
                </li>
                
                <li><a href="../../logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300"><i class="fas fa-sign-out-alt mr-2"></i>Déconnexion</a></li>
            </ul>
        </nav>
        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6 no-print">
                <h2 class="text-2xl font-bold text-gray-800">Fiche Stock</h2>
                <p class="text-gray-600">Détail des stocks avec calcul du coût moyen</p>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-lg shadow mb-6 p-4 no-print">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Produit</label>
                        <select name="produit_id" required class="w-full px-3 py-2 border border-gray-300 rounded-md">
                            <option value="">Sélectionner un produit</option>
                            <?php foreach ($produits as $p): ?>
                                <option value="<?= $p['id'] ?>" <?= $produit_id == $p['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($p['reference']) ?> - <?= htmlspecialchars($p['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Date début</label>
                        <input type="date" name="date_debut" value="<?= $date_debut ?>" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Date fin</label>
                        <input type="date" name="date_fin" value="<?= $date_fin ?>" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                    </div>
                    <div class="flex space-x-2">
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md">
                            <i class="fas fa-search mr-1"></i>Générer
                        </button>
                        <?php if ($produit_id && isset($fiche_stock)): ?>
                        <button type="button" onclick="imprimerFicheStock()" class="px-4 py-2 bg-green-600 text-white rounded-md">
                            <i class="fas fa-print mr-1"></i>Imprimer
                        </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <?php if ($produit_id && isset($fiche_stock)): ?>
            <!-- Fiche Stock -->
            <div class="bg-white rounded-lg shadow overflow-hidden" id="fiche-stock-print">
                <!-- En-tête -->
                <div class="bg-gray-800 text-white px-6 py-4">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-lg font-semibold">FICHE STOCK</h3>
                            <p class="text-sm">Période du <?= formatDate($date_debut) ?> au <?= formatDate($date_fin) ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm">Généré le <?= date('d/m/Y H:i') ?></p>
                        </div>
                    </div>
                </div>

                <!-- Informations produit -->
                <div class="p-6 border-b">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-2">INFORMATIONS PRODUIT</h4>
                            <p><strong>Produit:</strong> <?= htmlspecialchars($fiche_stock['nom']) ?></p>
                            <p><strong>Référence:</strong> <?= htmlspecialchars($fiche_stock['reference']) ?></p>
                            <p><strong>Fournisseur:</strong> <?= htmlspecialchars($fiche_stock['fournisseur_nom'] ?? 'N/A') ?></p>
                        </div>
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-2">CLASSIFICATION</h4>
                            <p><strong>Catégorie:</strong> <?= htmlspecialchars($fiche_stock['categorie_nom'] ?? 'N/A') ?></p>
                            <p><strong>Unité:</strong> <?= $fiche_stock['unite'] ?></p>
                            <p><strong>Statut:</strong> <span class="px-2 py-1 text-xs rounded-full <?= $fiche_stock['statut'] === 'actif' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>"><?= $fiche_stock['statut'] === 'actif' ? 'Actif' : 'Inactif' ?></span></p>
                        </div>
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-2">ÉTAT DU STOCK</h4>
                            <p class="text-2xl font-bold <?= $fiche_stock['quantite'] <= $fiche_stock['seuil_alerte'] ? 'text-red-600' : 'text-green-600' ?>">
                                <?= $fiche_stock['quantite'] ?> <?= $fiche_stock['unite'] ?>
                            </p>
                            <p class="text-sm">Seuil alerte: <?= $fiche_stock['seuil_alerte'] ?> <?= $fiche_stock['unite'] ?></p>
                        </div>
                    </div>
                </div>

                <!-- Coût et valeur -->
                <div class="p-6 border-b bg-gray-50">
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 text-center">
                        <div>
                            <p class="text-sm text-gray-600">Prix d'achat</p>
                            <p class="font-bold"><?= formatPrice($fiche_stock['prix_achat']) ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Prix de vente</p>
                            <p class="font-bold"><?= formatPrice($fiche_stock['prix_vente']) ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Coût Moyen Pondéré</p>
                            <p class="font-bold text-blue-600"><?= formatPrice($fiche_stock['cmp']) ?></p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-600">Valeur du stock</p>
                            <p class="font-bold text-green-600"><?= formatPrice($valeur_stock) ?></p>
                        </div>
                    </div>
                </div>

                <!-- Mouvements de stock -->
                <div class="p-6">
                    <h4 class="font-semibold text-gray-700 mb-4">MOUVEMENTS DE STOCK</h4>
                    <?php if (!empty($mouvements)): ?>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Date</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Type</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Quantité</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Stock avant</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Stock après</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Référence</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Utilisateur</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    <?php foreach ($mouvements as $mouvement): ?>
                                    <tr>
                                        <td class="px-4 py-2"><?= formatDateTime($mouvement['date_mouvement']) ?></td>
                                        <td class="px-4 py-2">
                                            <span class="px-2 py-1 text-xs rounded-full 
                                                <?= $mouvement['type_mouvement'] === 'entree' ? 'bg-green-100 text-green-800' : 
                                                   ($mouvement['type_mouvement'] === 'sortie' ? 'bg-red-100 text-red-800' : 
                                                   'bg-gray-100 text-gray-800') ?>">
                                                <?= ucfirst($mouvement['type_mouvement']) ?>
                                            </span>
                                        </td>
                                        <td class="px-4 py-2 <?= $mouvement['type_mouvement'] === 'entree' ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= $mouvement['type_mouvement'] === 'entree' ? '+' : '-' ?><?= $mouvement['quantite'] ?>
                                        </td>
                                        <td class="px-4 py-2"><?= $mouvement['quantite_avant'] ?></td>
                                        <td class="px-4 py-2"><?= $mouvement['quantite_apres'] ?></td>
                                        <td class="px-4 py-2"><?= htmlspecialchars($mouvement['reference']) ?></td>
                                        <td class="px-4 py-2"><?= htmlspecialchars($mouvement['utilisateur_nom'] . ' ' . $mouvement['utilisateur_prenom']) ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p class="text-gray-500 text-center py-4">Aucun mouvement de stock pour cette période.</p>
                    <?php endif; ?>
                </div>
            </div>
            <?php elseif ($produit_id): ?>
                <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4">
                    <p class="text-yellow-700">Aucune donnée trouvée pour ce produit.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        function imprimerFicheStock() {
            window.print();
        }
    </script>
</body>
</html>