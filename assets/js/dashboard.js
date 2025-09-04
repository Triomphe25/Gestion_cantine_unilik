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

function initCharts() {
    // Graphique des ventes
    const salesCtx = document.getElementById('salesChart').getContext('2d');
    new Chart(salesCtx, {
        type: 'line',
        data: {
            labels: ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'],
            datasets: [{
                label: 'Ventes ($)',
                data: [1200, 1900, 800, 1500, 2000, 1800, 1250],
                borderColor: '#3b82f6',
                backgroundColor: 'rgba(59, 130, 246, 0.1)',
                tension: 0.4,
                fill: true
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) {
                            return value + ' $';
                        }
                    }
                }
            },
            plugins: {
                legend: {
                    display: false
                }
            }
        }
    });

    // Graphique des produits populaires
    const productsCtx = document.getElementById('productsChart').getContext('2d');
    new Chart(productsCtx, {
        type: 'doughnut',
        data: {
            labels: ['Produit A', 'Produit B', 'Produit C', 'Produit D', 'Autres'],
            datasets: [{
                data: [30, 25, 20, 15, 10],
                backgroundColor: [
                    '#3b82f6',
                    '#10b981',
                    '#f59e0b',
                    '#ef4444',
                    '#6b7280'
                ]
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    position: 'bottom'
                }
            }
        }
    });
}

function loadRecentActivity() {
    const activities = [
        { type: 'vente', message: 'Nouvelle vente VTE202501001', time: 'Il y a 5 minutes' },
        { type: 'stock', message: 'Stock faible pour Produit ABC', time: 'Il y a 15 minutes' },
        { type: 'achat', message: 'Réception commande ACH202501001', time: 'Il y a 1 heure' },
        { type: 'vente', message: 'Vente annulée VTE202501000', time: 'Il y a 2 heures' }
    ];

    const container = document.getElementById('recent-activity');
    container.innerHTML = '';

    activities.forEach(activity => {
        const item = document.createElement('div');
        item.className = 'flex items-center space-x-3 py-3 border-b last:border-b-0';
        
        const iconClass = {
            vente: 'fas fa-shopping-cart text-green-500',
            stock: 'fas fa-exclamation-triangle text-yellow-500',
            achat: 'fas fa-truck text-blue-500'
        }[activity.type] || 'fas fa-info-circle text-gray-500';

        item.innerHTML = `
            <div class="flex-shrink-0">
                <i class="${iconClass}"></i>
            </div>
            <div class="flex-1 min-w-0">
                <p class="text-sm font-medium text-gray-900">${activity.message}</p>
                <p class="text-xs text-gray-500">${activity.time}</p>
            </div>
        `;
        
        container.appendChild(item);
    });
}

// Actualisation automatique des données
setInterval(loadDashboardData, 60000); // Actualise toutes les minutes