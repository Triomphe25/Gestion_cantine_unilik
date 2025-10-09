<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

$search = $_GET['search'] ?? '';
$category = $_GET['category'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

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

// Récupération des produits
$query = "
    SELECT p.*, c.nom as categorie_nom, f.nom as fournisseur_nom,
           CASE WHEN p.quantite <= p.seuil_alerte THEN 1 ELSE 0 END as alerte_stock
    FROM produits p 
    LEFT JOIN categories c ON p.categorie_id = c.id 
    LEFT JOIN fournisseurs f ON p.fournisseur_id = f.id
    WHERE $where_clause
    ORDER BY p.nom
    LIMIT $limit OFFSET $offset
";

$produits = fetchAll($query, $params);

// Comptage total
$count_query = "SELECT COUNT(*) as total FROM produits p WHERE $where_clause";
$total_result = fetchOne($count_query, $params);
$total_produits = $total_result['total'];
$total_pages = ceil($total_produits / $limit);

// Récupération des catégories pour le filtre
$categories = fetchAll("SELECT id, nom FROM categories WHERE statut = 'actif' ORDER BY nom");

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
    <title>Gestion des Produits</title>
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
        }
        
        @media (max-width: 640px) {
            .filters-form {
                flex-direction: column;
                gap: 1rem;
            }
            
            .filters-form > div {
                width: 100%;
            }
            
            .header-actions {
                flex-direction: column;
                gap: 1rem;
                align-items: flex-start;
            }
            
            .pagination-container {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .pagination-buttons {
                justify-content: center;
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
                    <div class="flex justify-between items-center py-4">
                        <div class="flex items-center">
                            <button class="mobile-menu-btn mr-4" id="mobileMenuBtn">
                                <i class="fas fa-bars"></i>
                            </button>
                            <div>
                                <h1 class="text-2xl font-bold text-gray-900">Gestion des Produits</h1>
                                <p class="text-gray-600 mt-1">Gérez votre catalogue de produits</p>
                            </div>
                        </div>
                        <div class="header-actions flex items-center gap-4">
                            
                            <a href="add.php" class="flex items-center px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                <i class="fas fa-plus mr-2"></i>
                                <span>Nouveau Produit</span>
                            </a>
                        </div>
                    </div>
                </div>
            </header>

            <div class="p-4 sm:p-6 lg:p-8">
                <?php if ($message): ?>
                    <div class="mb-6">
                        <?= $message ?>
                    </div>
                <?php endif; ?>

                <!-- Filtres -->
                <div class="card mb-6">
                    <div class="p-4 sm:p-6">
                        <h3 class="text-lg font-semibold text-gray-800 mb-4">Filtres et Recherche</h3>
                        <form method="GET" class="filters-form flex flex-wrap gap-4 items-end">
                            <div class="flex-1 min-w-[200px]">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Recherche</label>
                                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" 
                                       placeholder="Nom, référence, code-barre..." 
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                            </div>
                            <div class="min-w-[200px]">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Catégorie</label>
                                <select name="category" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent">
                                    <option value="">Toutes les catégories</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= $cat['id'] ?>" <?= $category == $cat['id'] ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cat['nom']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="flex gap-2">
                                <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors flex items-center">
                                    <i class="fas fa-search mr-2"></i>
                                    <span class="hidden sm:inline">Rechercher</span>
                                </button>
                                <a href="index.php" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-lg hover:bg-gray-400 transition-colors flex items-center">
                                    <i class="fas fa-redo mr-2"></i>
                                    <span class="hidden sm:inline">Reset</span>
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Liste des produits -->
                <div class="card">
                    <div class="px-4 sm:px-6 py-4 border-b bg-gray-50">
                        <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                            <h3 class="text-lg font-semibold text-gray-800">
                                Produits (<?= $total_produits ?> résultat<?= $total_produits > 1 ? 's' : '' ?>)
                            </h3>
                            <a href="export_pdf.php?<?= http_build_query($_GET) ?>" target="_blank" 
                               class="sm:hidden flex items-center px-3 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors text-sm">
                                <i class="fas fa-file-pdf mr-2"></i>
                                PDF
                            </a>
                        </div>
                    </div>
                    
                    <!-- Table Desktop -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Catégorie</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Prix</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Stock</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statut</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="bg-white divide-y divide-gray-200">
                                <?php if (empty($produits)): ?>
                                    <tr>
                                        <td colspan="6" class="px-6 py-8 text-center text-gray-500">
                                            <i class="fas fa-box-open text-4xl text-gray-300 mb-2"></i>
                                            <p class="text-lg">Aucun produit trouvé</p>
                                            <p class="text-sm text-gray-400 mt-1">Essayez de modifier vos critères de recherche</p>
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($produits as $produit): ?>
                                        <tr class="hover:bg-gray-50 transition-colors">
                                            <td class="px-6 py-4">
                                                <div>
                                                    <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                                    <div class="text-sm text-gray-500">
                                                        Réf: <?= htmlspecialchars($produit['reference']) ?>
                                                        <?php if ($produit['code_barre']): ?>
                                                            | CB: <?= htmlspecialchars($produit['code_barre']) ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4 text-sm text-gray-900">
                                                <?= htmlspecialchars($produit['categorie_nom'] ?? 'Aucune') ?>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="text-sm">
                                                    <div class="font-medium">Vente: <?= formatPrice($produit['prix_vente']) ?></div>
                                                    <div class="text-gray-500">Achat: <?= formatPrice($produit['prix_achat']) ?></div>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex items-center">
                                                    <span class="text-sm font-medium"><?= $produit['quantite'] ?> <?= $produit['unite'] ?></span>
                                                    <?php if ($produit['alerte_stock']): ?>
                                                        <span class="ml-2 inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                            <i class="fas fa-exclamation-triangle mr-1"></i>Stock faible
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td class="px-6 py-4">
                                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                    Actif
                                                </span>
                                            </td>
                                            <td class="px-6 py-4">
                                                <div class="flex space-x-2">
                                                    <a href="view.php?id=<?= $produit['id'] ?>" 
                                                       class="inline-flex items-center px-3 py-1 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors text-sm">
                                                        <i class="fas fa-eye mr-1"></i>
                                                        <span>Voir</span>
                                                    </a>
                                                    <a href="edit.php?id=<?= $produit['id'] ?>" 
                                                       class="inline-flex items-center px-3 py-1 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-colors text-sm">
                                                        <i class="fas fa-edit mr-1"></i>
                                                        <span>Modifier</span>
                                                    </a>
                                                    <a href="delete.php?id=<?= $produit['id'] ?>" 
                                                       onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce produit ?')"
                                                       class="inline-flex items-center px-3 py-1 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition-colors text-sm">
                                                        <i class="fas fa-trash mr-1"></i>
                                                        <span>Supprimer</span>
                                                    </a>
                                                </div>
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
                            <?php if (empty($produits)): ?>
                                <div class="text-center py-8 text-gray-500">
                                    <i class="fas fa-box-open text-4xl text-gray-300 mb-2"></i>
                                    <p class="text-lg">Aucun produit trouvé</p>
                                    <p class="text-sm text-gray-400 mt-1">Essayez de modifier vos critères de recherche</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($produits as $produit): ?>
                                    <div class="table-row bg-white rounded-lg border border-gray-200 p-4">
                                        <div class="table-cell" data-label="Produit">
                                            <div class="text-right">
                                                <div class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></div>
                                                <div class="text-sm text-gray-500">
                                                    Réf: <?= htmlspecialchars($produit['reference']) ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="table-cell" data-label="Catégorie">
                                            <span class="text-sm text-gray-900"><?= htmlspecialchars($produit['categorie_nom'] ?? 'Aucune') ?></span>
                                        </div>
                                        <div class="table-cell" data-label="Prix">
                                            <div class="text-right text-sm">
                                                <div class="font-medium">Vente: <?= formatPrice($produit['prix_vente']) ?></div>
                                                <div class="text-gray-500">Achat: <?= formatPrice($produit['prix_achat']) ?></div>
                                            </div>
                                        </div>
                                        <div class="table-cell" data-label="Stock">
                                            <div class="text-right">
                                                <span class="text-sm font-medium"><?= $produit['quantite'] ?> <?= $produit['unite'] ?></span>
                                                <?php if ($produit['alerte_stock']): ?>
                                                    <span class="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800">
                                                        <i class="fas fa-exclamation-triangle mr-1"></i>Faible
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="table-cell" data-label="Statut">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                                                Actif
                                            </span>
                                        </div>
                                        <div class="table-cell" data-label="Actions">
                                            <div class="action-buttons">
                                                <a href="view.php?id=<?= $produit['id'] ?>" 
                                                   class="inline-flex items-center px-3 py-1 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors text-sm">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="edit.php?id=<?= $produit['id'] ?>" 
                                                   class="inline-flex items-center px-3 py-1 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-colors text-sm">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="delete.php?id=<?= $produit['id'] ?>" 
                                                   onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce produit ?')"
                                                   class="inline-flex items-center px-3 py-1 bg-red-100 text-red-700 rounded-lg hover:bg-red-200 transition-colors text-sm">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                        <div class="px-4 sm:px-6 py-4 border-t bg-gray-50">
                            <div class="pagination-container flex flex-col sm:flex-row items-center justify-between gap-4">
                                <div class="text-sm text-gray-700">
                                    Affichage de <?= $offset + 1 ?> à <?= min($offset + $limit, $total_produits) ?> 
                                    sur <?= $total_produits ?> résultats
                                </div>
                                <div class="pagination-buttons flex space-x-1 flex-wrap justify-center">
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <?php
                                        $query_params = $_GET;
                                        $query_params['page'] = $i;
                                        $url = 'index.php?' . http_build_query($query_params);
                                        ?>
                                        <a href="<?= $url ?>" 
                                           class="px-3 py-2 text-sm rounded <?= $i == $page ? 'bg-blue-600 text-white' : 'bg-gray-200 text-gray-700 hover:bg-gray-300' ?>">
                                            <?= $i ?>
                                        </a>
                                    <?php endfor; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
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