<?php
session_start();
// Correction du chemin d'inclusion
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/database.php';
require_once __DIR__ . '/../../includes/functions.php';

requireLogin();

// Paramètres
$date = $_GET['date'] ?? date('Y-m-d');
$categorie_id = $_GET['categorie_id'] ?? '';

// Récupérer les catégories
$categories = fetchAll("SELECT id, nom FROM categories WHERE statut = 'actif' ORDER BY nom");

// Récupérer les ventes du jour
$where_conditions = ["DATE(v.date_vente) = ?"];
$params = [$date];

if ($categorie_id) {
    $where_conditions[] = "p.categorie_id = ?";
    $params[] = $categorie_id;
}

$where_clause = implode(' AND ', $where_conditions);

$ventes = fetchAll("
    SELECT v.*, c.nom as client_nom, c.prenom as client_prenom,
           u.nom as vendeur_nom, u.prenom as vendeur_prenom,
           COUNT(dv.id) as nb_articles
    FROM ventes v 
    LEFT JOIN clients c ON v.client_id = c.id 
    LEFT JOIN utilisateurs u ON v.utilisateur_id = u.id
    LEFT JOIN details_ventes dv ON v.id = dv.vente_id
    LEFT JOIN produits p ON dv.produit_id = p.id
    WHERE $where_clause
    GROUP BY v.id
    ORDER BY v.date_vente DESC
", $params);

// Totaux
$totaux = fetchOne("
    SELECT 
        COUNT(*) as nb_ventes,
        SUM(v.total_ttc) as total_ttc,
        SUM(v.total_ht) as total_ht,
        SUM(v.total_tva) as total_tva,
        AVG(v.total_ttc) as panier_moyen
    FROM ventes v
    LEFT JOIN details_ventes dv ON v.id = dv.vente_id
    LEFT JOIN produits p ON dv.produit_id = p.id
    WHERE $where_clause
", $params);

// Produits vendus
$produits_vendus = fetchAll("
    SELECT 
        p.nom,
        p.reference,
        SUM(dv.quantite) as quantite_vendue,
        SUM(dv.sous_total) as chiffre_affaires
    FROM details_ventes dv
    LEFT JOIN produits p ON dv.produit_id = p.id
    LEFT JOIN ventes v ON dv.vente_id = v.id
    WHERE DATE(v.date_vente) = ?
    GROUP BY p.id, p.nom, p.reference
    ORDER BY quantite_vendue DESC
", [$date]);

// Fonctions utilitaires pour ce fichier
function getModePaiementText($mode) {
    $modes = [
        'especes' => 'Espèces',
        'carte' => 'Carte bancaire',
        'cheque' => 'Chèque',
        'virement' => 'Virement'
    ];
    return $modes[$mode] ?? $mode;
}

function formatPrice($price) {
    return number_format($price, 2, ',', ' ') . ' €';
}

function formatDate($date) {
    return date('d/m/Y', strtotime($date));
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ventes Journalières</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @media print {
            body * {
                visibility: hidden;
            }
            #ventes-journalieres-print, #ventes-journalieres-print * {
                visibility: visible;
            }
            #ventes-journalieres-print {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                background: white;
            }
            .no-print {
                display: none !important;
            }
            .print-break {
                page-break-before: always;
            }
            .print-small {
                font-size: 12px;
            }
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="flex h-screen">
        <!-- Sidebar intégrée directement -->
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
                <h2 class="text-2xl font-bold text-gray-800">Ventes Journalières</h2>
                <p class="text-gray-600">Rapport détaillé des ventes par jour</p>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-lg shadow mb-6 p-4 no-print">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Date</label>
                        <input type="date" name="date" value="<?= $date ?>" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Catégorie</label>
                        <select name="categorie_id" class="w-full px-3 py-2 border border-gray-300 rounded-md">
                            <option value="">Toutes catégories</option>
                            <?php foreach ($categories as $categorie): ?>
                                <option value="<?= $categorie['id'] ?>" <?= $categorie_id == $categorie['id'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($categorie['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="flex space-x-2">
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md">
                            <i class="fas fa-search mr-1"></i>Rechercher
                        </button>
                        <button type="button" onclick="imprimerVentesJournalieres()" class="px-4 py-2 bg-green-600 text-white rounded-md">
                            <i class="fas fa-print mr-1"></i>Imprimer
                        </button>
                    </div>
                </form>
            </div>

            <!-- Contenu à imprimer -->
            <div id="ventes-journalieres-print">
                <!-- En-tête du rapport -->
                <div class="bg-white rounded-lg shadow mb-6">
                    <div class="bg-gray-800 text-white px-6 py-4">
                        <div class="flex justify-between items-center">
                            <div>
                                <h1 class="text-xl font-bold">Gestion cantine</h1>
                                <p class="text-sm">Rapport des ventes journalières</p>
                            </div>
                            <div class="text-right">
                                <p class="text-sm">Généré le <?= date('d/m/Y H:i') ?></p>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Informations de la période -->
                    <div class="p-4 border-b">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <p><strong>Date:</strong> <?= formatDate($date) ?></p>
                                <?php if ($categorie_id): ?>
                                    <?php 
                                        $categorie_nom = '';
                                        foreach ($categories as $c) {
                                            if ($c['id'] == $categorie_id) {
                                                $categorie_nom = $c['nom'];
                                                break;
                                            }
                                        }
                                    ?>
                                    <p><strong>Catégorie:</strong> <?= htmlspecialchars($categorie_nom) ?></p>
                                <?php else: ?>
                                    <p><strong>Catégorie:</strong> Toutes catégories</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Statistiques -->
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 p-4 bg-gray-50">
                        <div class="text-center">
                            <p class="text-sm text-gray-600">Nombre de ventes</p>
                            <p class="text-xl font-bold text-gray-900"><?= $totaux['nb_ventes'] ?? 0 ?></p>
                        </div>
                        <div class="text-center">
                            <p class="text-sm text-gray-600">Chiffre d'affaires</p>
                            <p class="text-xl font-bold text-green-600"><?= formatPrice($totaux['total_ttc'] ?? 0) ?></p>
                        </div>
                        <div class="text-center">
                            <p class="text-sm text-gray-600">Panier moyen</p>
                            <p class="text-xl font-bold text-blue-600"><?= formatPrice($totaux['panier_moyen'] ?? 0) ?></p>
                        </div>
                        <div class="text-center">
                            <p class="text-sm text-gray-600">TVA collectée</p>
                            <p class="text-xl font-bold text-purple-600"><?= formatPrice($totaux['total_tva'] ?? 0) ?></p>
                        </div>
                    </div>
                </div>

                <!-- Détail des ventes -->
                <div class="bg-white rounded-lg shadow overflow-hidden mb-6">
                    <div class="bg-gray-800 text-white px-6 py-4">
                        <h3 class="text-lg font-semibold">DÉTAIL DES VENTES - <?= formatDate($date) ?></h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 print-small">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">N° Vente</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Heure</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Client</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Articles</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Total TTC</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Paiement</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Vendeur</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($ventes as $vente): ?>
                                <tr>
                                    <td class="px-4 py-2"><?= htmlspecialchars($vente['reference']) ?></td>
                                    <td class="px-4 py-2"><?= date('H:i', strtotime($vente['date_vente'])) ?></td>
                                    <td class="px-4 py-2">
                                        <?= $vente['client_id'] ? htmlspecialchars($vente['client_nom'] . ' ' . $vente['client_prenom']) : 'Anonyme' ?>
                                    </td>
                                    <td class="px-4 py-2"><?= $vente['nb_articles'] ?></td>
                                    <td class="px-4 py-2 font-bold"><?= formatPrice($vente['total_ttc']) ?></td>
                                    <td class="px-4 py-2">
                                        <span class="px-2 py-1 text-xs rounded-full bg-blue-100 text-blue-800">
                                            <?= getModePaiementText($vente['mode_paiement']) ?>
                                        </span>
                                    </td>
                                    <td class="px-4 py-2">
                                        <?= htmlspecialchars($vente['vendeur_nom'] . ' ' . $vente['vendeur_prenom']) ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Produits vendus -->
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="bg-gray-800 text-white px-6 py-4">
                        <h3 class="text-lg font-semibold">PRODUITS VENDUS</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200 print-small">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Produit</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Référence</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Quantité</th>
                                    <th class="px-4 py-2 text-left text-xs font-medium text-gray-500">Chiffre d'affaires</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <?php foreach ($produits_vendus as $produit): ?>
                                <tr>
                                    <td class="px-4 py-2"><?= htmlspecialchars($produit['nom']) ?></td>
                                    <td class="px-4 py-2"><?= htmlspecialchars($produit['reference']) ?></td>
                                    <td class="px-4 py-2"><?= $produit['quantite_vendue'] ?></td>
                                    <td class="px-4 py-2 font-bold"><?= formatPrice($produit['chiffre_affaires']) ?></td>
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
        function imprimerVentesJournalieres() {
            window.print();
        }
    </script>
</body>
</html>