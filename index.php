<?php
session_start();
require_once 'includes/config.php';
require_once 'includes/auth.php';

// Redirection si non connecté
if (!isLoggedIn()) {
    header('Location: login.php');
    exit();
}

$user = getCurrentUser();

// Récupération des données réelles depuis la BDD
try {
    // Vérifier si la connexion PDO existe
    if (!isset($pdo) || $pdo === null) {
        // Créer une nouvelle connexion PDO
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
            ]
        );
    }
    
    // Chiffre d'affaires du jour
    $stmt = $pdo->prepare("SELECT SUM(montant_total) as ca_jour FROM ventes WHERE DATE(date_vente) = CURDATE()");
    $stmt->execute();
    $ca_today = $stmt->fetch(PDO::FETCH_ASSOC)['ca_jour'] ?? 0;
    
    // Nombre de ventes aujourd'hui
    $stmt = $pdo->prepare("SELECT COUNT(*) as nb_ventes FROM ventes WHERE DATE(date_vente) = CURDATE()");
    $stmt->execute();
    $ventes_today = $stmt->fetch(PDO::FETCH_ASSOC)['nb_ventes'] ?? 0;
    
    // Nombre de produits en stock
    $stmt = $pdo->prepare("SELECT COUNT(*) as total_produits FROM produits WHERE quantite > 0");
    $stmt->execute();
    $stock_count = $stmt->fetch(PDO::FETCH_ASSOC)['total_produits'] ?? 0;
    
    // Alertes stock (produits avec quantité faible)
    $stmt = $pdo->prepare("SELECT COUNT(*) as alertes FROM produits WHERE quantite <= seuil_alerte AND quantite > 0");
    $stmt->execute();
    $alerts_count = $stmt->fetch(PDO::FETCH_ASSOC)['alertes'] ?? 0;
    
    // Dernières activités
    $stmt = $pdo->prepare("
        (SELECT 'vente' as type, CONCAT('Vente #', id) as message, date_vente as date 
         FROM ventes ORDER BY date_vente DESC LIMIT 3)
        UNION
        (SELECT 'achat' as type, CONCAT('Achat #', id) as message, date_achat as date 
         FROM achats ORDER BY date_achat DESC LIMIT 2)
        UNION
        (SELECT 'stock' as type, CONCAT('Stock faible: ', nom) as message, NOW() as date 
         FROM produits WHERE quantite <= seuil_alerte AND quantite > 0 LIMIT 2)
        ORDER BY date DESC LIMIT 5
    ");
    $stmt->execute();
    $recent_activities = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
} catch (PDOException $e) {
    // En cas d'erreur, on utilise des valeurs par défaut
    $ca_today = 0;
    $ventes_today = 0;
    $stock_count = 0;
    $alerts_count = 0;
    $recent_activities = [];
    error_log("Erreur BDD dashboard: " . $e->getMessage());
}

// Si les tables n'existent pas encore, utiliser des valeurs par défaut
if ($ca_today === null) $ca_today = 0;
if ($ventes_today === null) $ventes_today = 0;
if ($stock_count === null) $stock_count = 0;
if ($alerts_count === null) $alerts_count = 0;
if ($recent_activities === null) $recent_activities = [];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion de Boutique - Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-light: #6366f1;
            --primary-dark: #4338ca;
            --secondary: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
        }
        
        * {
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: #f8fafc;
            height: 100vh;
            overflow: hidden;
        }
        
        .main-container {
            height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        .content {
            flex: 1;
            overflow-y: auto;
            padding: 1.5rem;
        }
        
        /* Sidebar amélioré */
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
        
        .sidebar.collapsed .logo-text {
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
        
        /* Header amélioré */
        .header {
            background-color: white;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            padding: 1rem 1.5rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            z-index: 50;
        }
        
        .header-left {
            display: flex;
            align-items: center;
        }
        
        .toggle-sidebar {
            background: none;
            border: none;
            color: #4b5563;
            font-size: 1.25rem;
            cursor: pointer;
            margin-right: 1rem;
            padding: 0.25rem;
            border-radius: 0.375rem;
            transition: background-color 0.2s;
        }
        
        .toggle-sidebar:hover {
            background-color: #f3f4f6;
        }
        
        .user-menu {
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }
        
        /* Cards améliorées */
        .card {
            background-color: white;
            border-radius: 0.75rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            overflow: hidden;
        }
        
        .card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            transform: translateY(-2px);
        }
        
        .card-header {
            padding: 1.25rem 1.5rem 0;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .card-body {
            padding: 1.5rem;
        }
        
        .kpi-card {
            padding: 1.5rem;
            display: flex;
            align-items: center;
        }
        
        .kpi-icon {
            width: 60px;
            height: 60px;
            border-radius: 0.75rem;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1rem;
            font-size: 1.5rem;
        }
        
        .kpi-icon.primary {
            background-color: rgba(79, 70, 229, 0.1);
            color: var(--primary);
        }
        
        .kpi-icon.success {
            background-color: rgba(16, 185, 129, 0.1);
            color: var(--secondary);
        }
        
        .kpi-icon.warning {
            background-color: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        .kpi-icon.danger {
            background-color: rgba(239, 68, 68, 0.1);
            color: var(--danger);
        }
        
        .kpi-value {
            font-size: 1.75rem;
            font-weight: 700;
            line-height: 1;
            margin-bottom: 0.25rem;
        }
        
        .kpi-label {
            font-size: 0.875rem;
            color: #64748b;
        }
        
        /* Style pour l'activité récente */
        .activity-item {
            display: flex;
            align-items: center;
            padding: 0.75rem 0;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .activity-item:last-child {
            border-bottom: none;
        }
        
        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 1rem;
            flex-shrink: 0;
        }
        
        .activity-icon.vente {
            background-color: rgba(16, 185, 129, 0.1);
            color: var(--secondary);
        }
        
        .activity-icon.achat {
            background-color: rgba(59, 130, 246, 0.1);
            color: #3b82f6;
        }
        
        .activity-icon.stock {
            background-color: rgba(245, 158, 11, 0.1);
            color: var(--warning);
        }
        
        /* Style personnalisé pour la scrollbar */
        .content::-webkit-scrollbar {
            width: 8px;
        }
        
        .content::-webkit-scrollbar-track {
            background: #f1f1f1;
        }
        
        .content::-webkit-scrollbar-thumb {
            background: #c1c1c1;
            border-radius: 4px;
        }
        
        .content::-webkit-scrollbar-thumb:hover {
            background: #a8a8a8;
        }
        
        /* Responsive */
        @media (max-width: 1024px) {
            .sidebar {
                position: fixed;
                height: 100%;
                transform: translateX(-100%);
            }
            
            .sidebar.mobile-open {
                transform: translateX(0);
            }
            
            .overlay {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 90;
                display: none;
            }
            
            .overlay.active {
                display: block;
            }
        }
        
        @media (max-width: 768px) {
            .content {
                padding: 1rem;
            }
            
            .kpi-card {
                padding: 1rem;
            }
            
            .kpi-icon {
                width: 50px;
                height: 50px;
                font-size: 1.25rem;
            }
            
            .kpi-value {
                font-size: 1.5rem;
            }
        }
        
        @media (max-width: 640px) {
            .header {
                padding: 0.75rem 1rem;
            }
            
            .user-info {
                display: none;
            }
            
            .grid-cols-1 {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="bg-gray-50">
    <!-- Main Container -->
    <div class="main-container">
        <!-- Header -->
        <header class="header">
            <div class="header-left">
                <button class="toggle-sidebar" id="toggleSidebar">
                    <i class="fas fa-bars"></i>
                </button>
                <h1 class="text-xl font-bold text-gray-800">Tableau de Bord</h1>
            </div>
            <div class="user-menu">
                <div class="user-info hidden sm:block">
                    <p class="text-sm font-medium"><?= htmlspecialchars($user['nom']) ?></p>
                    <p class="text-xs text-gray-500">Administrateur</p>
                </div>
                <div class="user-avatar">
                    <?= strtoupper(substr($user['nom'], 0, 1)) ?>
                </div>
            </div>
        </header>
        
        <!-- Sidebar et Content wrapper -->
        <div class="flex flex-1 min-h-0">
            <!-- Overlay pour mobile -->
            <div class="overlay" id="overlay"></div>
            
            <!-- Sidebar -->
            <nav class="sidebar" id="sidebar">
                <div class="sidebar-header">
                    <div class="flex items-center">
                        <div class="w-8 h-8 bg-white rounded-md flex items-center justify-center mr-3">
                            <i class="fas fa-store text-indigo-600"></i>
                        </div>
                        <h2 class="logo-text text-lg font-bold">CANTINE UNILUK</h2>
                    </div>
                    <p class="sidebar-text text-sm text-indigo-200 mt-1">Bienvenue <?= htmlspecialchars($user['nom']) ?></p>
                </div>
                <ul class="sidebar-menu mt-4">
                    <li><a href="index.php" class="active"><i class="fas fa-tachometer-alt"></i> <span class="sidebar-text">Dashboard</span></a></li>
                    <li><a href="modules/produits/index.php"><i class="fas fa-box"></i> <span class="sidebar-text">Produits</span></a></li>
                    <li><a href="modules/ventes/index.php"><i class="fas fa-cash-register"></i> <span class="sidebar-text">Ventes</span></a></li>
                    <li><a href="modules/stock/index.php"><i class="fas fa-warehouse"></i> <span class="sidebar-text">Stock</span></a></li>
                    <li><a href="modules/achats/index.php"><i class="fas fa-shopping-cart"></i> <span class="sidebar-text">Achats</span></a></li>
                    <li><a href="modules/rapports/index.php"><i class="fas fa-chart-bar"></i> <span class="sidebar-text">Rapports</span></a></li>
                    <li class="mt-8"><a href="logout.php" class="text-red-300 hover:text-red-200"><i class="fas fa-sign-out-alt"></i> <span class="sidebar-text">Déconnexion</span></a></li>
                </ul>
            </nav>

            <!-- Main Content -->
            <div class="content flex-1">
                <div class="mb-6">
                    <h2 class="text-2xl font-bold text-gray-800">Vue d'ensemble</h2>
                    <p class="text-gray-600">Résumé des performances de votre boutique</p>
                </div>

                <!-- KPIs -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="card kpi-card">
                        <div class="kpi-icon primary">
                            <i class="fas fa-euro-sign"></i>
                        </div>
                        <div>
                            <p class="kpi-value"><?= number_format($ca_today, 2, ',', ' ') ?> €</p>
                            <p class="kpi-label">CA Aujourd'hui</p>
                        </div>
                    </div>
                    
                    <div class="card kpi-card">
                        <div class="kpi-icon success">
                            <i class="fas fa-shopping-bag"></i>
                        </div>
                        <div>
                            <p class="kpi-value"><?= $ventes_today ?></p>
                            <p class="kpi-label">Ventes Aujourd'hui</p>
                        </div>
                    </div>
                    
                    <div class="card kpi-card">
                        <div class="kpi-icon warning">
                            <i class="fas fa-box"></i>
                        </div>
                        <div>
                            <p class="kpi-value"><?= $stock_count ?></p>
                            <p class="kpi-label">Produits en Stock</p>
                        </div>
                    </div>
                    
                    <div class="card kpi-card">
                        <div class="kpi-icon danger">
                            <i class="fas fa-exclamation-triangle"></i>
                        </div>
                        <div>
                            <p class="kpi-value"><?= $alerts_count ?></p>
                            <p class="kpi-label">Alertes Stock</p>
                        </div>
                    </div>
                </div>

                <!-- Sections utiles -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                    <!-- Actions rapides -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="text-lg font-semibold text-gray-800">Actions Rapides</h3>
                        </div>
                        <div class="card-body">
                            <div class="grid grid-cols-2 gap-4">
                                <a href="modules/ventes/create.php" class="bg-blue-50 hover:bg-blue-100 text-blue-700 p-4 rounded-lg text-center transition-colors">
                                    <i class="fas fa-plus-circle text-xl mb-2"></i>
                                    <p class="font-medium">Nouvelle Vente</p>
                                </a>
                                <a href="modules/produits/create.php" class="bg-green-50 hover:bg-green-100 text-green-700 p-4 rounded-lg text-center transition-colors">
                                    <i class="fas fa-boxes text-xl mb-2"></i>
                                    <p class="font-medium">Ajouter Produit</p>
                                </a>
                                <a href="modules/achats/create.php" class="bg-purple-50 hover:bg-purple-100 text-purple-700 p-4 rounded-lg text-center transition-colors">
                                    <i class="fas fa-truck-loading text-xl mb-2"></i>
                                    <p class="font-medium">Nouvel Achat</p>
                                </a>
                                <a href="modules/rapports/index.php" class="bg-orange-50 hover:bg-orange-100 text-orange-700 p-4 rounded-lg text-center transition-colors">
                                    <i class="fas fa-chart-line text-xl mb-2"></i>
                                    <p class="font-medium">Rapports</p>
                                </a>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Produits à réapprovisionner -->
                    <div class="card">
                        <div class="card-header">
                            <h3 class="text-lg font-semibold text-gray-800">Stock à Surveiller</h3>
                        </div>
                        <div class="card-body">
                            <?php
                            try {
                                $stmt = $pdo->prepare("
                                    SELECT nom, quantite, seuil_alerte 
                                    FROM produits 
                                    WHERE quantite <= seuil_alerte AND quantite > 0 
                                    ORDER BY quantite ASC 
                                    LIMIT 5
                                ");
                                $stmt->execute();
                                $produits_alerte = $stmt->fetchAll(PDO::FETCH_ASSOC);
                                
                                if (count($produits_alerte) > 0) {
                                    foreach ($produits_alerte as $produit) {
                                        $pourcentage = ($produit['quantite'] / $produit['seuil_alerte']) * 100;
                                        $couleur = $pourcentage < 25 ? 'bg-red-500' : ($pourcentage < 50 ? 'bg-yellow-500' : 'bg-blue-500');
                                        echo '
                                        <div class="mb-4 last:mb-0">
                                            <div class="flex justify-between text-sm mb-1">
                                                <span class="font-medium">' . htmlspecialchars($produit['nom']) . '</span>
                                                <span>' . $produit['quantite'] . ' / ' . $produit['seuil_alerte'] . '</span>
                                            </div>
                                            <div class="w-full bg-gray-200 rounded-full h-2">
                                                <div class="h-2 rounded-full ' . $couleur . '" style="width: ' . min($pourcentage, 100) . '%"></div>
                                            </div>
                                        </div>';
                                    }
                                } else {
                                    echo '<p class="text-gray-500 text-center py-4">Aucun produit nécessitant un réapprovisionnement</p>';
                                }
                            } catch (PDOException $e) {
                                echo '<p class="text-red-500 text-center py-4">Erreur de chargement des données</p>';
                            }
                            ?>
                        </div>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="text-lg font-semibold text-gray-800">Activité Récente</h3>
                    </div>
                    <div class="card-body">
                        <div id="recent-activity">
                            <?php
                            if (count($recent_activities) > 0) {
                                foreach ($recent_activities as $activity) {
                                    $icon_class = '';
                                    $bg_class = '';
                                    
                                    switch ($activity['type']) {
                                        case 'vente':
                                            $icon_class = 'fas fa-shopping-cart';
                                            $bg_class = 'activity-icon vente';
                                            break;
                                        case 'achat':
                                            $icon_class = 'fas fa-truck-loading';
                                            $bg_class = 'activity-icon achat';
                                            break;
                                        case 'stock':
                                            $icon_class = 'fas fa-exclamation-triangle';
                                            $bg_class = 'activity-icon stock';
                                            break;
                                        default:
                                            $icon_class = 'fas fa-info-circle';
                                            $bg_class = 'activity-icon vente';
                                    }
                                    
                                    $time_ago = '';
                                    $date = new DateTime($activity['date']);
                                    $now = new DateTime();
                                    $interval = $date->diff($now);
                                    
                                    if ($interval->d > 0) {
                                        $time_ago = 'Il y a ' . $interval->d . ' jour' . ($interval->d > 1 ? 's' : '');
                                    } elseif ($interval->h > 0) {
                                        $time_ago = 'Il y a ' . $interval->h . ' heure' . ($interval->h > 1 ? 's' : '');
                                    } else {
                                        $time_ago = 'Il y a ' . $interval->i . ' minute' . ($interval->i > 1 ? 's' : '');
                                    }
                                    
                                    echo '
                                    <div class="activity-item">
                                        <div class="' . $bg_class . '">
                                            <i class="' . $icon_class . '"></i>
                                        </div>
                                        <div class="flex-1">
                                            <p class="font-medium text-gray-900">' . htmlspecialchars($activity['message']) . '</p>
                                            <p class="text-sm text-gray-500">' . $time_ago . '</p>
                                        </div>
                                    </div>';
                                }
                            } else {
                                echo '<p class="text-gray-500 text-center py-4">Aucune activité récente</p>';
                            }
                            ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Gestion du sidebar responsive
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sidebar');
            const toggleSidebar = document.getElementById('toggleSidebar');
            const overlay = document.getElementById('overlay');
            
            // Toggle sidebar sur desktop
            toggleSidebar.addEventListener('click', function() {
                if (window.innerWidth >= 1024) {
                    sidebar.classList.toggle('collapsed');
                } else {
                    sidebar.classList.toggle('mobile-open');
                    overlay.classList.toggle('active');
                }
            });
            
            // Fermer sidebar mobile en cliquant sur l'overlay
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('mobile-open');
                overlay.classList.remove('active');
            });
            
            // Fermer sidebar mobile lors du redimensionnement
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 1024) {
                    sidebar.classList.remove('mobile-open');
                    overlay.classList.remove('active');
                }
            });
        });

        // Actualisation automatique des données toutes les 2 minutes
        setInterval(function() {
            window.location.reload();
        }, 120000);
    </script>
</body>
</html>