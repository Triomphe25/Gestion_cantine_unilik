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
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion de Boutique - Dashboard</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        /* Empêcher le défilement infini */
        html, body {
            height: 100%;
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
    </style>
</head>
<body class="bg-gray-100">
    <!-- Main Container -->
    <div class="main-container">
        <!-- Sidebar et Content wrapper -->
        <div class="flex flex-1 min-h-0"> <!-- min-h-0 important pour le flex -->
            <!-- Sidebar -->
            <nav class="w-64 bg-gray-800 text-white flex-shrink-0">
                <div class="p-4">
                    <h1 class="text-xl font-bold">GESTION CANTINE UNILUK</h1>
                    <p class="text-sm text-gray-300">Bienvenue <?= htmlspecialchars($user['nom']) ?></p>
                </div>
                <ul class="mt-4">
                    <li><a href="index.php" class="block px-4 py-2 hover:bg-gray-700 bg-gray-700"><i class="fas fa-tachometer-alt mr-2"></i>Dashboard</a></li>
                    <li><a href="modules/produits/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-box mr-2"></i>Produits</a></li>
                    <li><a href="modules/ventes/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
                    <li><a href="modules/stock/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
                    <li><a href="modules/achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
                    <li><a href="modules/rapports/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-chart-bar mr-2"></i>Rapports</a></li>
                    <li><a href="logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300"><i class="fas fa-sign-out-alt mr-2"></i>Déconnexion</a></li>
                </ul>
            </nav>

            <!-- Main Content -->
            <div class="content flex-1 p-6">
                <div class="mb-6">
                    <h2 class="text-2xl font-bold text-gray-800">Tableau de Bord</h2>
                    <p class="text-gray-600">Vue d'ensemble de votre boutique</p>
                </div>

                <!-- KPIs -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <div class="bg-white rounded-lg shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                                <i class="fas fa-euro-sign"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">CA Aujourd'hui</p>
                                <p class="text-2xl font-bold text-gray-900" id="ca-today">0 $</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-lg shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-green-100 text-green-600">
                                <i class="fas fa-shopping-bag"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Ventes Aujourd'hui</p>
                                <p class="text-2xl font-bold text-gray-900" id="ventes-today">0</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-lg shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-yellow-100 text-yellow-600">
                                <i class="fas fa-box"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Produits en Stock</p>
                                <p class="text-2xl font-bold text-gray-900" id="stock-count">0</p>
                            </div>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-lg shadow p-6">
                        <div class="flex items-center">
                            <div class="p-3 rounded-full bg-red-100 text-red-600">
                                <i class="fas fa-exclamation-triangle"></i>
                            </div>
                            <div class="ml-4">
                                <p class="text-sm text-gray-600">Alertes Stock</p>
                                <p class="text-2xl font-bold text-gray-900" id="alerts-count">0</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Charts -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-semibold mb-4">Ventes des 7 derniers jours</h3>
                        <div class="h-64"> <!-- Conteneur avec hauteur fixe -->
                            <canvas id="salesChart"></canvas>
                        </div>
                    </div>
                    
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-semibold mb-4">Top 5 Produits</h3>
                        <div class="h-64"> <!-- Conteneur avec hauteur fixe -->
                            <canvas id="productsChart"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="bg-white rounded-lg shadow">
                    <div class="px-6 py-4 border-b">
                        <h3 class="text-lg font-semibold">Activité Récente</h3>
                    </div>
                    <div class="p-6">
                        <div id="recent-activity" class="max-h-64 overflow-y-auto"> <!-- Limite de hauteur avec défilement -->
                            <p class="text-gray-500">Chargement...</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

        <!-- <script>
            // Dashboard JavaScript
            document.addEventListener('DOMContentLoaded', function() {
                loadDashboardData();
                initCharts();
                loadRecentActivity();
            });

            async function loadDashboardData() {
                try {
                    // Simulation des données - À remplacer par des appels AJAX réels
                    document.getElementById('ca-today').textContent = '1,250.50 $';
                    document.getElementById('ventes-today').textContent = '15';
                    document.getElementById('stock-count').textContent = '156';
                    document.getElementById('alerts-count').textContent = '3';
                } catch (error) {
                    console.error('Erreur lors du chargement des données:', error);
                }
            }

            // function initCharts() {
            //     // Graphique des ventes
            //     const salesCtx = document.getElementById('salesChart').getContext('2d');
            //     new Chart(salesCtx, {
            //         type: 'line',
            //         data: {
            //             labels: ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'],
            //             datasets: [{
            //                 label: 'Ventes ($)',
            //                 data: [1200, 1900, 800, 1500, 2000, 1800, 1250],
            //                 borderColor: '#3b82f6',
            //                 backgroundColor: 'rgba(59, 130, 246, 0.1)',
            //                 tension: 0.4,
            //                 fill: true
            //             }]
            //         },
            //         options: {
            //             responsive: true,
            //             maintainAspectRatio: false, // Important pour les conteneurs de hauteur fixe
            //             scales: {
            //                 y: {
            //                     beginAtZero: true,
            //                     ticks: {
            //                         callback: function(value) {
            //                             return value + ' $';
            //                         }
            //                     }
            //                 }
            //             },
            //             plugins: {
            //                 legend: {
            //                     display: false
            //                 }
            //             }
            //         }
            //     });

            //     // Graphique des produits populaires
            //     const productsCtx = document.getElementById('productsChart').getContext('2d');
            //     new Chart(productsCtx, {
            //         type: 'doughnut',
            //         data: {
            //             labels: ['Produit A', 'Produit B', 'Produit C', 'Produit D', 'Autres'],
            //             datasets: [{
            //                 data: [30, 25, 20, 15, 10],
            //                 backgroundColor: [
            //                     '#3b82f6',
            //                     '#10b981',
            //                     '#f59e0b',
            //                     '#ef4444',
            //                     '#6b7280'
            //                 ]
            //             }]
            //         },
            //         options: {
            //             responsive: true,
            //             maintainAspectRatio: false, // Important pour les conteneurs de hauteur fixe
            //             plugins: {
            //                 legend: {
            //                     position: 'bottom'
            //                 }
            //             }
            //         }
            //     });
            // }

            // function loadRecentActivity() {
            //     const activities = [
            //         { type: 'vente', message: 'Nouvelle vente VTE202501001', time: 'Il y a 5 minutes' },
            //         { type: 'stock', message: 'Stock faible pour Produit ABC', time: 'Il y a 15 minutes' },
            //         { type: 'achat', message: 'Réception commande ACH202501001', time: 'Il y a 1 heure' },
            //         { type: 'vente', message: 'Vente annulée VTE202501000', time: 'Il y a 2 heures' },
            //         { type: 'stock', message: 'Mise à jour inventaire terminée', time: 'Il y a 3 heures' },
            //         { type: 'vente', message: 'Nouvelle vente VTE202501002', time: 'Il y a 4 heures' },
            //         { type: 'achat', message: 'Commande fournisseur passée', time: 'Il y a 5 heures' }
            //     ];

            //     const container = document.getElementById('recent-activity');
            //     container.innerHTML = '';

            //     activities.forEach(activity => {
            //         const item = document.createElement('div');
            //         item.className = 'flex items-center space-x-3 py-3 border-b last:border-b-0';
                    
            //         const iconClass = {
            //             vente: 'fas fa-shopping-cart text-green-500',
            //             stock: 'fas fa-exclamation-triangle text-yellow-500',
            //             achat: 'fas fa-truck text-blue-500'
            //         }[activity.type] || 'fas fa-info-circle text-gray-500';

            //         item.innerHTML = `
            //             <div class="flex-shrink-0">
            //                 <i class="${iconClass}"></i>
            //             </div>
            //             <div class="flex-1 min-w-0">
            //                 <p class="text-sm font-medium text-gray-900">${activity.message}</p>
            //                 <p class="text-xs text-gray-500">${activity.time}</p>
            //             </div>
            //         `;
                    
            //         container.appendChild(item);
            //     });
            // }

            // Actualisation automatique des données
            setInterval(loadDashboardData, 60000); // Actualise toutes les minutes
        </script> -->
</body>
</html>