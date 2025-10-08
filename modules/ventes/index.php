<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

$date_debut = $_GET['date_debut'] ?? date('Y-m-d');
$date_fin = $_GET['date_fin'] ?? date('Y-m-d');
$client = $_GET['client'] ?? '';
$statut = $_GET['statut'] ?? '';
$page = max(1, intval($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// Construction de la requête
$where_conditions = ['DATE(v.date_vente) BETWEEN ? AND ?'];
$params = [$date_debut, $date_fin];

if ($client) {
    $where_conditions[] = "(c.nom LIKE ? OR c.prenom LIKE ? OR c.telephone LIKE ?)";
    $params[] = "%$client%";
    $params[] = "%$client%";
    $params[] = "%$client%";
}

if ($statut) {
    $where_conditions[] = "v.statut = ?";
    $params[] = $statut;
}

$where_clause = implode(' AND ', $where_conditions);

// Récupération des ventes
$query = "
    SELECT v.*, c.nom as client_nom, c.prenom as client_prenom, 
           u.nom as vendeur_nom, u.prenom as vendeur_prenom,
           COUNT(dv.id) as nb_articles
    FROM ventes v 
    LEFT JOIN clients c ON v.client_id = c.id 
    LEFT JOIN utilisateurs u ON v.utilisateur_id = u.id
    LEFT JOIN details_ventes dv ON v.id = dv.vente_id
    WHERE $where_clause
    GROUP BY v.id
    ORDER BY v.date_vente DESC
    LIMIT $limit OFFSET $offset
";

$ventes = fetchAll($query, $params);

// Calcul des totaux
$totaux_query = "
    SELECT COUNT(*) as nb_ventes, SUM(total_ttc) as total_ca, AVG(total_ttc) as panier_moyen
    FROM ventes v 
    LEFT JOIN clients c ON v.client_id = c.id 
    WHERE $where_clause
";
$totaux = fetchOne($totaux_query, $params);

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
    <title>Gestion des Ventes</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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
                <li><a href="index.php" class="block px-4 py-2 hover:bg-gray-700 bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
                <li><a href="../stock/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
                <li><a href="../achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
                
                <li><a href="../rapports/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-chart-bar mr-2"></i>Rapports</a></li>
                <li><a href="../../logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300"><i class="fas fa-sign-out-alt mr-2"></i>Déconnexion</a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="flex-1 p-6">
            <div class="mb-6">
                <div class="flex justify-between items-center">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Gestion des Ventes</h2>
                        <p class="text-gray-600">Historique et gestion des ventes</p>
                    </div>
                    <a href="new_sale.php" class="bg-green-600 text-white px-4 py-2 rounded-lg hover:bg-green-700">
                        <i class="fas fa-plus mr-2"></i>Nouvelle Vente
                    </a>
                </div>
            </div>

            <?php if ($message): ?>
                <?= $message ?>
            <?php endif; ?>

            <!-- Statistiques -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-blue-100 text-blue-600">
                            <i class="fas fa-receipt"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Nombre de ventes</p>
                            <p class="text-2xl font-bold text-gray-900"><?= $totaux['nb_ventes'] ?? 0 ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-green-100 text-green-600">
                            <i class="fas fa-euro-sign"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Chiffre d'affaires</p>
                            <p class="text-2xl font-bold text-gray-900"><?= formatPrice($totaux['total_ca'] ?? 0) ?></p>
                        </div>
                    </div>
                </div>
                
                <div class="bg-white rounded-lg shadow p-6">
                    <div class="flex items-center">
                        <div class="p-3 rounded-full bg-purple-100 text-purple-600">
                            <i class="fas fa-shopping-basket"></i>
                        </div>
                        <div class="ml-4">
                            <p class="text-sm text-gray-600">Panier moyen</p>
                            <p class="text-2xl font-bold text-gray-900"><?= formatPrice($totaux['panier_moyen'] ?? 0) ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filtres -->
            <div class="bg-white rounded-lg shadow mb-6 p-4">
                <form method="GET" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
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
                        <label class="block text-sm font-medium text-gray-700 mb-1">Client</label>
                        <input type="text" name="client" value="<?= htmlspecialchars($client) ?>" 
                               placeholder="Nom, prénom ou téléphone..." 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                    </div>
                    <div class="flex space-x-2">
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                            <i class="fas fa-search"></i>
                        </button>
                        <a href="index.php" class="px-4 py-2 bg-gray-300 text-gray-700 rounded-md hover:bg-gray-400">
                            Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Liste des ventes -->
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 border-b bg-gray-50">
                    <div class="flex justify-between items-center">
                        <h3 class="text-lg font-semibold">
                            Ventes (<?= count($ventes) ?> résultat<?= count($ventes) > 1 ? 's' : '' ?>)
                        </h3>
                        <a href="export_pdf.php?<?= http_build_query($_GET) ?>" target="_blank" 
                           class="text-sm bg-red-600 text-white px-3 py-1 rounded hover:bg-red-700">
                            <i class="fas fa-file-pdf mr-1"></i>Export PDF
                        </a>
                    </div>
                </div>
                
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Référence</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Client</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Articles</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Total</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Paiement</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Statut</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($ventes)): ?>
                                <tr>
                                    <td colspan="8" class="px-6 py-4 text-center text-gray-500">
                                        Aucune vente trouvée
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($ventes as $vente): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-blue-600">
                                                <?= htmlspecialchars($vente['reference']) ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= formatDate($vente['date_vente']) ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <?php if ($vente['client_nom']): ?>
                                                <div class="text-sm">
                                                    <div class="font-medium text-gray-900">
                                                        <?= htmlspecialchars($vente['client_nom'] . ' ' . $vente['client_prenom']) ?>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-gray-500 italic">Client anonyme</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= $vente['nb_articles'] ?> article<?= $vente['nb_articles'] > 1 ? 's' : '' ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm">
                                                <div class="font-medium text-gray-900"><?= formatPrice($vente['total_ttc']) ?></div>
                                                <div class="text-gray-500">HT: <?= formatPrice($vente['total_ht']) ?></div>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                <?php
                                                switch ($vente['mode_paiement']) {
                                                    case 'especes': echo 'bg-green-100 text-green-800'; break;
                                                    case 'carte': echo 'bg-blue-100 text-blue-800'; break;
                                                    case 'cheque': echo 'bg-yellow-100 text-yellow-800'; break;
                                                    case 'virement': echo 'bg-purple-100 text-purple-800'; break;
                                                    default: echo 'bg-gray-100 text-gray-800';
                                                }
                                                ?>">
                                                <?php
                                                switch ($vente['mode_paiement']) {
                                                    case 'especes': echo 'Espèces'; break;
                                                    case 'carte': echo 'Carte'; break;
                                                    case 'cheque': echo 'Chèque'; break;
                                                    case 'virement': echo 'Virement'; break;
                                                    default: echo $vente['mode_paiement'];
                                                }
                                                ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4">
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                                <?php
                                                switch ($vente['statut']) {
                                                    case 'validee': echo 'bg-green-100 text-green-800'; break;
                                                    case 'en_cours': echo 'bg-yellow-100 text-yellow-800'; break;
                                                    case 'annulee': echo 'bg-red-100 text-red-800'; break;
                                                }
                                                ?>">
                                                <?php
                                                switch ($vente['statut']) {
                                                    case 'validee': echo 'Validée'; break;
                                                    case 'en_cours': echo 'En cours'; break;
                                                    case 'annulee': echo 'Annulée'; break;
                                                }
                                                ?>
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-medium">
                                            <div class="flex space-x-2">
                                                <a href="view.php?id=<?= $vente['id'] ?>" class="text-blue-600 hover:text-blue-900">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="invoice_pdf.php?id=<?= $vente['id'] ?>" target="_blank" class="text-green-600 hover:text-green-900">
                                                    <i class="fas fa-file-pdf"></i>
                                                </a>
                                                <?php if ($vente['statut'] === 'validee'): ?>
                                                    <a href="delete.php?id=<?= $vente['id'] ?>" 
                                                       onclick="return confirm('Êtes-vous sûr de vouloir annuler cette vente ?')"
                                                       class="text-red-600 hover:text-red-900">
                                                        <i class="fas fa-times"></i>
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</body>
</html>