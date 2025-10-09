<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

// Vérifier que l'ID du produit est présent
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['message'] = showAlert('ID produit manquant', 'error');
    redirect('index.php');
}

$produit_id = intval($_GET['id']);

// Récupérer les informations du produit
$produit = fetchOne("
    SELECT p.*, c.nom as categorie_nom, f.nom as fournisseur_nom 
    FROM produits p 
    LEFT JOIN categories c ON p.categorie_id = c.id 
    LEFT JOIN fournisseurs f ON p.fournisseur_id = f.id 
    WHERE p.id = ?
", [$produit_id]);

// Vérifier que le produit existe
if (!$produit) {
    $_SESSION['message'] = showAlert('Produit non trouvé', 'error');
    redirect('index.php');
}

// Récupérer l'historique des mouvements de stock
$mouvements = fetchAll("
    SELECT m.*, u.nom as utilisateur_nom, u.prenom as utilisateur_prenom 
    FROM mouvements_stock m 
    LEFT JOIN utilisateurs u ON m.utilisateur_id = u.id 
    WHERE m.produit_id = ? 
    ORDER BY m.date_mouvement DESC 
    LIMIT 20
", [$produit_id]);

// Récupérer les statistiques de vente (30 derniers jours)
$stats_ventes = fetchOne("
    SELECT 
        SUM(dv.quantite) as total_vendu,
        SUM(dv.sous_total) as ca_total,
        COUNT(DISTINCT dv.vente_id) as nb_ventes
    FROM details_ventes dv
    LEFT JOIN ventes v ON dv.vente_id = v.id
    WHERE dv.produit_id = ? 
    AND v.date_vente >= DATE_SUB(NOW(), INTERVAL 30 DAY)
    AND v.statut = 'validee'
", [$produit_id]);

// Récupérer les statistiques d'achat (30 derniers jours)
$stats_achats = fetchOne("
    SELECT 
        SUM(da.quantite) as total_achete,
        SUM(da.sous_total) as montant_achat_total,
        COUNT(DISTINCT da.achat_id) as nb_achats
    FROM details_achats da
    LEFT JOIN achats a ON da.achat_id = a.id
    WHERE da.produit_id = ? 
    AND a.date_achat >= DATE_SUB(NOW(), INTERVAL 30 DAY)
", [$produit_id]);

// Calculer la marge
$marge_unitaire = $produit['prix_vente'] - $produit['prix_achat'];
$marge_pourcentage = $produit['prix_achat'] > 0 ? ($marge_unitaire / $produit['prix_achat']) * 100 : 0;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Détails du Produit - <?= htmlspecialchars($produit['nom']) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-light: #6366f1;
            --primary-dark: #4338ca;
        }
        
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            transition: all 0.3s ease;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            z-index: 100;
        }
        
        .sidebar.collapsed {
            width: 70px;
        }
        
        .sidebar.collapsed .sidebar-text {
            display: none;
        }
        
        .sidebar-header {
            padding: 1.5rem 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-menu li a {
            display: flex;
            align-items: center;
            padding: 0.75rem 1rem;
            color: rgba(255, 255, 255, 0.8);
            transition: all 0.2s ease;
            border-radius: 0.375rem;
            margin: 0.25rem 0.75rem;
        }
        
        .sidebar-menu li a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
        }
        
        .sidebar-menu li a.active {
            background-color: rgba(255, 255, 255, 0.15);
            color: white;
        }
        
        .sidebar-menu li a i {
            width: 20px;
            text-align: center;
            margin-right: 0.75rem;
        }
        
        .card {
            background-color: white;
            border-radius: 0.75rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .mobile-menu-btn {
            display: none;
            background: none;
            border: none;
            color: #4b5563;
            font-size: 1.25rem;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 0.375rem;
        }
        
        @media (max-width: 1024px) {
            .sidebar {
                position: fixed;
                height: 100%;
                transform: translateX(-100%);
                z-index: 40;
            }
            
            .sidebar.mobile-open {
                transform: translateX(0);
            }
            
            .mobile-menu-btn {
                display: block;
            }
            
            .overlay {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 30;
                display: none;
            }
            
            .overlay.active {
                display: block;
            }
        }
        
        @media (max-width: 768px) {
            .table-header {
                display: none;
            }
            
            .table-row {
                display: block;
                border: 1px solid #e5e7eb;
                border-radius: 0.5rem;
                margin-bottom: 1rem;
                padding: 1rem;
            }
            
            .table-cell {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 0.5rem 0;
                border-bottom: 1px solid #f3f4f6;
            }
            
            .table-cell:last-child {
                border-bottom: none;
            }
            
            .table-cell::before {
                content: attr(data-label);
                font-weight: 600;
                color: #374151;
                text-transform: uppercase;
                font-size: 0.75rem;
            }
            
            .action-buttons {
                display: flex;
                justify-content: center;
                gap: 0.5rem;
                margin-top: 0.5rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 640px) {
            .header-actions {
                flex-direction: column;
                gap: 0.5rem;
                width: 100%;
            }
            
            .header-actions a {
                width: 100%;
                justify-content: center;
            }
            
            .product-info-grid {
                grid-template-columns: 1fr;
            }
            
            .main-content {
                padding: 1rem;
            }
        }
        
        @media (max-width: 480px) {
            .kpi-card {
                padding: 1rem;
            }
            
            .kpi-value {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="flex min-h-screen">
        <!-- Overlay pour mobile -->
        <div class="overlay" id="overlay"></div>
        
        <!-- Sidebar -->
        <nav class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="flex items-center">
                    <div class="w-8 h-8 bg-white rounded-md flex items-center justify-center mr-3">
                        <i class="fas fa-store text-indigo-600"></i>
                    </div>
                    <h2 class="text-lg font-bold sidebar-text">CANTINE UNILUK</h2>
                </div>
            </div>
            <ul class="sidebar-menu mt-4">
                <li><a href="../../index.php"><i class="fas fa-tachometer-alt"></i> <span class="sidebar-text">Dashboard</span></a></li>
                <li><a href="index.php" class="active"><i class="fas fa-box"></i> <span class="sidebar-text">Produits</span></a></li>
                <li><a href="../ventes/index.php"><i class="fas fa-cash-register"></i> <span class="sidebar-text">Ventes</span></a></li>
                <li><a href="../stock/index.php"><i class="fas fa-warehouse"></i> <span class="sidebar-text">Stock</span></a></li>
                <li><a href="../achats/index.php"><i class="fas fa-shopping-cart"></i> <span class="sidebar-text">Achats</span></a></li>
                <li><a href="../rapports/index.php"><i class="fas fa-chart-bar"></i> <span class="sidebar-text">Rapports</span></a></li>
                <li class="mt-8"><a href="../../logout.php" class="text-red-300 hover:text-red-200"><i class="fas fa-sign-out-alt"></i> <span class="sidebar-text">Déconnexion</span></a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="flex-1 min-w-0">
            <!-- Header -->
            <header class="bg-white shadow-sm border-b">
                <div class="px-4 sm:px-6 lg:px-8">
                    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center py-4 gap-4">
                        <div class="flex items-center">
                            <button class="mobile-menu-btn mr-4" id="mobileMenuBtn">
                                <i class="fas fa-bars"></i>
                            </button>
                            <div>
                                <a href="index.php" class="text-blue-600 hover:text-blue-800 mb-2 inline-block text-sm">
                                    <i class="fas fa-arrow-left mr-1"></i> Retour à la liste
                                </a>
                                <h1 class="text-2xl font-bold text-gray-900">Détails du Produit</h1>
                                <p class="text-gray-600 mt-1">Informations complètes et historique</p>
                            </div>
                        </div>
                        <div class="header-actions flex flex-col sm:flex-row gap-2 w-full sm:w-auto">
                            <a href="edit.php?id=<?= $produit['id'] ?>" 
                               class="flex items-center justify-center px-4 py-2 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors">
                                <i class="fas fa-edit mr-2"></i>
                                <span>Modifier</span>
                            </a>
                            <a href="delete.php?id=<?= $produit['id'] ?>" 
                               onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce produit ?')"
                               class="flex items-center justify-center px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors">
                                <i class="fas fa-trash mr-2"></i>
                                <span>Supprimer</span>
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <div class="main-content p-4 sm:p-6 lg:p-8">
                <?php if (isset($_SESSION['message'])): ?>
                    <div class="mb-6">
                        <?= $_SESSION['message'] ?>
                        <?php unset($_SESSION['message']); ?>
                    </div>
                <?php endif; ?>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                    <!-- Informations principales -->
                    <div class="lg:col-span-2">
                        <div class="card">
                            <div class="px-4 sm:px-6 py-4 border-b bg-gray-50">
                                <h3 class="text-lg font-semibold">Informations du Produit</h3>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="product-info-grid grid grid-cols-1 md:grid-cols-2 gap-4 sm:gap-6">
                                    <div>
                                        <h4 class="font-medium text-gray-700 mb-3">Identité</h4>
                                        <dl class="space-y-3">
                                            <div>
                                                <dt class="text-sm text-gray-500">Nom</dt>
                                                <dd class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></dd>
                                            </div>
                                            <div>
                                                <dt class="text-sm text-gray-500">Référence</dt>
                                                <dd class="font-mono text-gray-900"><?= htmlspecialchars($produit['reference']) ?></dd>
                                            </div>
                                            <div>
                                                <dt class="text-sm text-gray-500">Code-barres</dt>
                                                <dd class="font-mono text-gray-900"><?= htmlspecialchars($produit['code_barre'] ?? 'Non défini') ?></dd>
                                            </div>
                                            <div>
                                                <dt class="text-sm text-gray-500">Description</dt>
                                                <dd class="text-gray-700 text-sm"><?= nl2br(htmlspecialchars($produit['description'] ?? 'Aucune description')) ?></dd>
                                            </div>
                                        </dl>
                                    </div>

                                    <div>
                                        <h4 class="font-medium text-gray-700 mb-3">Classification</h4>
                                        <dl class="space-y-3">
                                            <div>
                                                <dt class="text-sm text-gray-500">Catégorie</dt>
                                                <dd class="font-medium text-gray-900"><?= htmlspecialchars($produit['categorie_nom'] ?? 'Non catégorisé') ?></dd>
                                            </div>
                                            <div>
                                                <dt class="text-sm text-gray-500">Fournisseur</dt>
                                                <dd class="font-medium text-gray-900"><?= htmlspecialchars($produit['fournisseur_nom'] ?? 'Non défini') ?></dd>
                                            </div>
                                            <div>
                                                <dt class="text-sm text-gray-500">Unité</dt>
                                                <dd class="font-medium text-gray-900"><?= htmlspecialchars($produit['unite']) ?></dd>
                                            </div>
                                            <div>
                                                <dt class="text-sm text-gray-500">Statut</dt>
                                                <dd>
                                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                        <?= $produit['statut'] === 'actif' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' ?>">
                                                        <?= $produit['statut'] === 'actif' ? 'Actif' : 'Inactif' ?>
                                                    </span>
                                                </dd>
                                            </div>
                                        </dl>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Statistiques rapides -->
                    <div class="space-y-4 sm:space-y-6">
                        <!-- Stock -->
                        <div class="card kpi-card">
                            <h3 class="text-lg font-semibold mb-4">État du Stock</h3>
                            <div class="text-center">
                                <div class="text-3xl font-bold 
                                    <?= $produit['quantite'] <= $produit['seuil_alerte'] ? 'text-red-600' : 'text-green-600' ?>">
                                    <?= $produit['quantite'] ?> <?= $produit['unite'] ?>
                                </div>
                                <p class="text-sm text-gray-600 mt-1">Stock actuel</p>
                                
                                <div class="mt-4">
                                    <div class="flex justify-between text-sm text-gray-600">
                                        <span>Seuil d'alerte</span>
                                        <span><?= $produit['seuil_alerte'] ?> <?= $produit['unite'] ?></span>
                                    </div>
                                    <div class="mt-1 bg-gray-200 rounded-full h-2">
                                        <div class="h-2 rounded-full <?= $produit['quantite'] <= $produit['seuil_alerte'] ? 'bg-red-500' : 'bg-green-500' ?>" 
                                             style="width: <?= min(100, ($produit['quantite'] / max($produit['seuil_alerte'] * 2, 1)) * 100) ?>%">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Prix et marge -->
                        <div class="card kpi-card">
                            <h3 class="text-lg font-semibold mb-4">Prix et Marge</h3>
                            <div class="space-y-3">
                                <div>
                                    <div class="flex justify-between text-sm">
                                        <span class="text-gray-600">Prix d'achat</span>
                                        <span class="font-medium"><?= formatPrice($produit['prix_achat']) ?></span>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-sm">
                                        <span class="text-gray-600">Prix de vente</span>
                                        <span class="font-medium"><?= formatPrice($produit['prix_vente']) ?></span>
                                    </div>
                                </div>
                                <div class="pt-2 border-t">
                                    <div class="flex justify-between">
                                        <span class="text-sm text-gray-600">Marge unitaire</span>
                                        <span class="font-medium <?= $marge_unitaire >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= formatPrice($marge_unitaire) ?>
                                        </span>
                                    </div>
                                    <div class="flex justify-between mt-1">
                                        <span class="text-sm text-gray-600">Marge (%)</span>
                                        <span class="font-medium <?= $marge_pourcentage >= 0 ? 'text-green-600' : 'text-red-600' ?>">
                                            <?= number_format($marge_pourcentage, 2) ?>%
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Statistiques de vente et achat -->
                <div class="stats-grid grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- Statistiques de vente -->
                    <div class="card">
                        <div class="px-4 sm:px-6 py-4 border-b bg-gray-50">
                            <h3 class="text-lg font-semibold">Ventes (30 derniers jours)</h3>
                        </div>
                        <div class="p-4 sm:p-6">
                            <?php if ($stats_ventes && $stats_ventes['total_vendu'] > 0): ?>
                                <div class="grid grid-cols-2 gap-4 text-center">
                                    <div>
                                        <div class="text-2xl font-bold text-blue-600"><?= $stats_ventes['total_vendu'] ?></div>
                                        <div class="text-sm text-gray-600">Quantité vendue</div>
                                    </div>
                                    <div>
                                        <div class="text-2xl font-bold text-green-600"><?= formatPrice($stats_ventes['ca_total']) ?></div>
                                        <div class="text-sm text-gray-600">Chiffre d'affaires</div>
                                    </div>
                                    <div class="col-span-2">
                                        <div class="text-lg font-medium"><?= $stats_ventes['nb_ventes'] ?></div>
                                        <div class="text-sm text-gray-600">Nombre de ventes</div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-center py-4">Aucune vente enregistrée</p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Statistiques d'achat -->
                    <div class="card">
                        <div class="px-4 sm:px-6 py-4 border-b bg-gray-50">
                            <h3 class="text-lg font-semibold">Achats (30 derniers jours)</h3>
                        </div>
                        <div class="p-4 sm:p-6">
                            <?php if ($stats_achats && $stats_achats['total_achete'] > 0): ?>
                                <div class="grid grid-cols-2 gap-4 text-center">
                                    <div>
                                        <div class="text-2xl font-bold text-blue-600"><?= $stats_achats['total_achete'] ?></div>
                                        <div class="text-sm text-gray-600">Quantité achetée</div>
                                    </div>
                                    <div>
                                        <div class="text-2xl font-bold text-purple-600"><?= formatPrice($stats_achats['montant_achat_total']) ?></div>
                                        <div class="text-sm text-gray-600">Montant total</div>
                                    </div>
                                    <div class="col-span-2">
                                        <div class="text-lg font-medium"><?= $stats_achats['nb_achats'] ?></div>
                                        <div class="text-sm text-gray-600">Nombre d'achats</div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <p class="text-gray-500 text-center py-4">Aucun achat enregistré</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Historique des mouvements de stock -->
                <div class="card">
                    <div class="px-4 sm:px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Historique des mouvements de stock</h3>
                        <p class="text-sm text-gray-600">20 derniers mouvements</p>
                    </div>
                    
                    <!-- Table Desktop -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Type</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quantité</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stock avant</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stock après</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Référence</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Utilisateur</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($mouvements)): ?>
                                    <tr>
                                        <td colspan="7" class="px-6 py-8 text-center text-gray-500">
                                            <i class="fas fa-exchange-alt text-4xl text-gray-300 mb-2"></i>
                                            <p class="text-lg">Aucun mouvement de stock</p>
                                            <p class="text-sm text-gray-400 mt-1">Les mouvements apparaîtront ici</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($mouvements as $mouvement): ?>
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= formatDateTime($mouvement['date_mouvement']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap">
                                                <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                    <?php
                                                    switch ($mouvement['type_mouvement']) {
                                                        case 'entree': echo 'bg-green-100 text-green-800'; break;
                                                        case 'sortie': echo 'bg-red-100 text-red-800'; break;
                                                        case 'ajustement': echo 'bg-yellow-100 text-yellow-800'; break;
                                                        case 'inventaire': echo 'bg-blue-100 text-blue-800'; break;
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
                                                <?= $mouvement['quantite'] > 0 ? '+' : '' ?><?= $mouvement['quantite'] ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= $mouvement['quantite_avant'] ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= $mouvement['quantite_apres'] ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($mouvement['reference']) ?>
                                            </td>
                                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                                <?= htmlspecialchars($mouvement['utilisateur_prenom'] . ' ' . $mouvement['utilisateur_nom']) ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Table Mobile -->
                    <div class="md:hidden">
                        <div class="p-4 space-y-4">
                            <?php if (empty($mouvements)): ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i class="fas fa-exchange-alt text-4xl text-gray-300 mb-2"></i>
                                    <p class="text-lg">Aucun mouvement de stock</p>
                                    <p class="text-sm text-gray-400 mt-1">Les mouvements apparaîtront ici</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($mouvements as $mouvement): ?>
                                    <div class="table-row bg-white rounded-lg border border-gray-200 p-4">
                                        <div class="table-cell" data-label="Date">
                                            <span class="text-sm text-gray-500"><?= formatDateTime($mouvement['date_mouvement']) ?></span>
                                        </div>
                                        <div class="table-cell" data-label="Type">
                                            <span class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full 
                                                <?php
                                                switch ($mouvement['type_mouvement']) {
                                                    case 'entree': echo 'bg-green-100 text-green-800'; break;
                                                    case 'sortie': echo 'bg-red-100 text-red-800'; break;
                                                    case 'ajustement': echo 'bg-yellow-100 text-yellow-800'; break;
                                                    case 'inventaire': echo 'bg-blue-100 text-blue-800'; break;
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
                                        </div>
                                        <div class="table-cell" data-label="Quantité">
                                            <span class="text-sm text-gray-500"><?= $mouvement['quantite'] > 0 ? '+' : '' ?><?= $mouvement['quantite'] ?></span>
                                        </div>
                                        <div class="table-cell" data-label="Stock avant">
                                            <span class="text-sm text-gray-500"><?= $mouvement['quantite_avant'] ?></span>
                                        </div>
                                        <div class="table-cell" data-label="Stock après">
                                            <span class="text-sm text-gray-500"><?= $mouvement['quantite_apres'] ?></span>
                                        </div>
                                        <div class="table-cell" data-label="Référence">
                                            <span class="text-sm text-gray-500"><?= htmlspecialchars($mouvement['reference']) ?></span>
                                        </div>
                                        <div class="table-cell" data-label="Utilisateur">
                                            <span class="text-sm text-gray-500"><?= htmlspecialchars($mouvement['utilisateur_prenom'] . ' ' . $mouvement['utilisateur_nom']) ?></span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Gestion du menu mobile
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sidebar');
            const mobileMenuBtn = document.getElementById('mobileMenuBtn');
            const overlay = document.getElementById('overlay');
            
            mobileMenuBtn.addEventListener('click', function() {
                sidebar.classList.toggle('mobile-open');
                overlay.classList.toggle('active');
            });
            
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('mobile-open');
                overlay.classList.remove('active');
            });
            
            // Fermer le menu en redimensionnant
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 1024) {
                    sidebar.classList.remove('mobile-open');
                    overlay.classList.remove('active');
                }
            });
        });
    </script>
</body>
</html>