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
$produit = fetchOne("SELECT * FROM produits WHERE id = ?", [$produit_id]);

// Vérifier que le produit existe
if (!$produit) {
    $_SESSION['message'] = showAlert('Produit non trouvé', 'error');
    redirect('index.php');
}

// Vérifier si le produit est utilisé dans des ventes ou achats
$ventes = fetchOne("SELECT COUNT(*) as count FROM details_ventes WHERE produit_id = ?", [$produit_id]);
$achats = fetchOne("SELECT COUNT(*) as count FROM details_achats WHERE produit_id = ?", [$produit_id]);

// Traitement de la suppression
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $conn->beginTransaction();

        // Vérifier à nouveau avant suppression
        if ($ventes['count'] > 0 || $achats['count'] > 0) {
            throw new Exception('Impossible de supprimer ce produit car il est utilisé dans des transactions.');
        }

        // Supprimer les mouvements de stock associés
        $conn->prepare("DELETE FROM mouvements_stock WHERE produit_id = ?")->execute([$produit_id]);

        // Supprimer le produit
        $stmt = $conn->prepare("DELETE FROM produits WHERE id = ?");
        $stmt->execute([$produit_id]);

        $conn->commit();

        $_SESSION['message'] = showAlert('Produit supprimé avec succès', 'success');
        redirect('index.php');

    } catch (Exception $e) {
        $conn->rollBack();
        $_SESSION['message'] = showAlert($e->getMessage(), 'error');
        redirect('show.php?id=' . $produit_id);
    }
}

// Définir un message si le produit est lié à des transactions
$has_transactions = $ventes['count'] > 0 || $achats['count'] > 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supprimer le Produit - <?= htmlspecialchars($produit['nom']) ?></title>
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
            .product-info-grid {
                grid-template-columns: 1fr;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .action-buttons a,
            .action-buttons button {
                width: 100%;
                justify-content: center;
            }
        }
        
        @media (max-width: 640px) {
            .main-content {
                padding: 1rem;
            }
            
            .header-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
            
            .warning-section {
                padding: 1rem;
            }
        }
        
        @media (max-width: 480px) {
            .card-body {
                padding: 1rem;
            }
            
            .info-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.25rem;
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
                    <div class="header-content flex flex-col sm:flex-row justify-between items-start sm:items-center py-4 gap-4">
                        <div class="flex items-center">
                            <button class="mobile-menu-btn mr-4" id="mobileMenuBtn">
                                <i class="fas fa-bars"></i>
                            </button>
                            <div>
                                <a href="show.php?id=<?= $produit_id ?>" class="text-blue-600 hover:text-blue-800 mb-2 inline-block text-sm">
                                    <i class="fas fa-arrow-left mr-1"></i> Retour aux détails
                                </a>
                                <h1 class="text-2xl font-bold text-gray-900">Supprimer le Produit</h1>
                                <p class="text-gray-600 mt-1">Confirmer la suppression du produit</p>
                            </div>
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

                <div class="card">
                    <div class="px-4 sm:px-6 py-4 border-b bg-red-50">
                        <div class="flex items-center">
                            <i class="fas fa-exclamation-triangle text-red-500 mr-3 text-xl"></i>
                            <h3 class="text-lg font-semibold text-red-800">Attention !</h3>
                        </div>
                    </div>
                    
                    <div class="warning-section p-4 sm:p-6">
                        <!-- Alerte principale -->
                        <div class="mb-6">
                            <div class="bg-red-50 border border-red-200 rounded-lg p-4">
                                <div class="flex flex-col sm:flex-row items-start sm:items-center">
                                    <div class="flex-shrink-0 mb-3 sm:mb-0 sm:mr-4">
                                        <div class="w-12 h-12 bg-red-100 rounded-full flex items-center justify-center">
                                            <i class="fas fa-exclamation-triangle text-red-500 text-xl"></i>
                                        </div>
                                    </div>
                                    <div class="flex-1">
                                        <h3 class="text-lg font-medium text-red-800 mb-2">
                                            Vous êtes sur le point de supprimer définitivement ce produit
                                        </h3>
                                        <div class="text-red-700">
                                            <p class="mb-2">Cette action est irréversible. Toutes les données associées à ce produit seront perdues.</p>
                                            <?php if ($has_transactions): ?>
                                                <p class="font-medium">⚠️ Ce produit ne peut pas être supprimé car il est lié à des transactions existantes.</p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Informations du produit -->
                        <div class="mb-6">
                            <h4 class="font-medium text-gray-700 mb-4 text-lg">Informations du produit à supprimer :</h4>
                            <div class="product-info-grid grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="info-item flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="text-sm text-gray-500">Nom :</span>
                                    <span class="font-medium text-gray-900"><?= htmlspecialchars($produit['nom']) ?></span>
                                </div>
                                <div class="info-item flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="text-sm text-gray-500">Référence :</span>
                                    <span class="font-mono text-gray-900"><?= htmlspecialchars($produit['reference']) ?></span>
                                </div>
                                <div class="info-item flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="text-sm text-gray-500">Stock actuel :</span>
                                    <span class="font-medium text-gray-900"><?= $produit['quantite'] ?> <?= $produit['unite'] ?></span>
                                </div>
                                <div class="info-item flex justify-between items-center py-2 border-b border-gray-100">
                                    <span class="text-sm text-gray-500">Statut :</span>
                                    <span class="font-medium <?= $produit['statut'] === 'actif' ? 'text-green-600' : 'text-red-600' ?>">
                                        <?= $produit['statut'] === 'actif' ? 'Actif' : 'Inactif' ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Détails des transactions (si bloquant) -->
                        <?php if ($has_transactions): ?>
                            <div class="mb-6">
                                <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                                    <h4 class="font-medium text-yellow-800 mb-3">Ce produit est lié aux transactions suivantes :</h4>
                                    <div class="space-y-2">
                                        <?php if ($ventes['count'] > 0): ?>
                                            <div class="flex items-center text-yellow-700">
                                                <i class="fas fa-shopping-cart mr-2"></i>
                                                <span><?= $ventes['count'] ?> vente(s) enregistrée(s)</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($achats['count'] > 0): ?>
                                            <div class="flex items-center text-yellow-700">
                                                <i class="fas fa-truck mr-2"></i>
                                                <span><?= $achats['count'] ?> achat(s) enregistré(s)</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <p class="text-sm text-yellow-600 mt-3">
                                        <strong>Solution :</strong> Désactivez le produit plutôt que de le supprimer pour conserver l'historique des transactions.
                                    </p>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Actions -->
                        <form method="POST">
                            <div class="flex action-buttons justify-end space-x-3 pt-6 mt-6 border-t">
                                <a href="show.php?id=<?= $produit_id ?>" 
                                   class="flex items-center justify-center px-6 py-3 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                                    <i class="fas fa-times mr-2"></i>
                                    Annuler
                                </a>

                                <?php if ($has_transactions): ?>
                                    <button type="button" 
                                            class="flex items-center justify-center px-6 py-3 bg-gray-400 text-white rounded-lg cursor-not-allowed transition-colors"
                                            disabled>
                                        <i class="fas fa-ban mr-2"></i>
                                        Suppression impossible
                                    </button>
                                    <a href="edit.php?id=<?= $produit_id ?>" 
                                       class="flex items-center justify-center px-6 py-3 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors">
                                        <i class="fas fa-edit mr-2"></i>
                                        Désactiver le produit
                                    </a>
                                <?php else: ?>
                                    <button type="submit" 
                                            class="flex items-center justify-center px-6 py-3 bg-red-600 text-white rounded-lg hover:bg-red-700 transition-colors delete-confirm"
                                            data-product-name="<?= htmlspecialchars($produit['nom']) ?>">
                                        <i class="fas fa-trash mr-2"></i>
                                        Confirmer la suppression
                                    </button>
                                <?php endif; ?>
                            </div>
                        </form>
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

            // Confirmation de suppression
            const deleteButtons = document.querySelectorAll('.delete-confirm');
            deleteButtons.forEach(button => {
                button.addEventListener('click', function(e) {
                    const productName = this.getAttribute('data-product-name');
                    const confirmation = confirm(
                        `⚠️ ÊTES-VOUS ABSOLUMENT SÛR ?\n\n` +
                        `Vous êtes sur le point de supprimer définitivement :\n"${productName}"\n\n` +
                        `Cette action est IRREVERSIBLE !\n` +
                        `Toutes les données associées seront PERDUES.\n\n` +
                        `Cliquez sur OK pour confirmer la suppression.`
                    );
                    
                    if (!confirmation) {
                        e.preventDefault();
                    }
                });
            });
        });
    </script>
</body>
</html>