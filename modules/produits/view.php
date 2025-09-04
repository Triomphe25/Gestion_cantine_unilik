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
                <li><a href="index.php" class="block px-4 py-2 hover:bg-gray-700 bg-gray-700"><i class="fas fa-box mr-2"></i>Produits</a></li>
                <li><a href="../ventes/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
                <li><a href="../stock/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
                <li><a href="../achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
                
                <li><a href="../rapports/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-chart-bar mr-2"></i>Rapports</a></li>
                <li><a href="../../logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300"><i class="fas fa-sign-out-alt mr-2"></i>Déconnexion</a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto p-6">
            <!-- Header -->
            <div class="mb-6">
                <div class="flex items-center justify-between">
                    <div>
                        <a href="index.php" class="text-blue-600 hover:text-blue-800 mb-2 inline-block">
                            <i class="fas fa-arrow-left mr-1"></i> Retour à la liste
                        </a>
                        <h2 class="text-2xl font-bold text-gray-800">Détails du Produit</h2>
                        <p class="text-gray-600">Informations complètes et historique</p>
                    </div>
                    <div class="flex space-x-2">
                        <a href="edit.php?id=<?= $produit['id'] ?>" class="bg-yellow-600 text-white px-4 py-2 rounded-lg hover:bg-yellow-700">
                            <i class="fas fa-edit mr-2"></i>Modifier
                        </a>
                        <a href="delete.php?id=<?= $produit['id'] ?>" 
                           onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce produit ?')"
                           class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700">
                            <i class="fas fa-trash mr-2"></i>Supprimer
                        </a>
                    </div>
                </div>
            </div>

            <?php if (isset($_SESSION['message'])): ?>
                <div class="mb-6">
                    <?= $_SESSION['message'] ?>
                    <?php unset($_SESSION['message']); ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <!-- Informations principales -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-lg shadow overflow-hidden">
                        <div class="px-6 py-4 border-b bg-gray-50">
                            <h3 class="text-lg font-semibold">Informations du Produit</h3>
                        </div>
                        <div class="p-6">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <h4 class="font-medium text-gray-700 mb-2">Identité</h4>
                                    <dl class="space-y-2">
                                        <div>
                                            <dt class="text-sm text-gray-500">Nom</dt>
                                            <dd class="font-medium"><?= htmlspecialchars($produit['nom']) ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-gray-500">Référence</dt>
                                            <dd class="font-mono"><?= htmlspecialchars($produit['reference']) ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-gray-500">Code-barres</dt>
                                            <dd class="font-mono"><?= htmlspecialchars($produit['code_barre'] ?? 'Non défini') ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-gray-500">Description</dt>
                                            <dd class="text-gray-700"><?= nl2br(htmlspecialchars($produit['description'] ?? 'Aucune description')) ?></dd>
                                        </div>
                                    </dl>
                                </div>

                                <div>
                                    <h4 class="font-medium text-gray-700 mb-2">Classification</h4>
                                    <dl class="space-y-2">
                                        <div>
                                            <dt class="text-sm text-gray-500">Catégorie</dt>
                                            <dd class="font-medium"><?= htmlspecialchars($produit['categorie_nom'] ?? 'Non catégorisé') ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-gray-500">Fournisseur</dt>
                                            <dd class="font-medium"><?= htmlspecialchars($produit['fournisseur_nom'] ?? 'Non défini') ?></dd>
                                        </div>
                                        <div>
                                            <dt class="text-sm text-gray-500">Unité</dt>
                                            <dd class="font-medium"><?= htmlspecialchars($produit['unite']) ?></dd>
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
                <div class="space-y-6">
                    <!-- Stock -->
                    <div class="bg-white rounded-lg shadow p-6">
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
                                    <div class="bg-<?= $produit['quantite'] <= $produit['seuil_alerte'] ? 'red' : 'green' ?>-500 h-2 rounded-full" 
                                         style="width: <?= min(100, ($produit['quantite'] / max($produit['seuil_alerte'] * 2, 1)) * 100) ?>%">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Prix et marge -->
                    <div class="bg-white rounded-lg shadow p-6">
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
                                    <span class="font-medium text-<?= $marge_unitaire >= 0 ? 'green' : 'red' ?>-600">
                                        <?= formatPrice($marge_unitaire) ?>
                                    </span>
                                </div>
                                <div class="flex justify-between mt-1">
                                    <span class="text-sm text-gray-600">Marge (%)</span>
                                    <span class="font-medium text-<?= $marge_pourcentage >= 0 ? 'green' : 'red' ?>-600">
                                        <?= number_format($marge_pourcentage, 2) ?>%
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Statistiques de vente et achat -->
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                <!-- Statistiques de vente -->
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Ventes (30 derniers jours)</h3>
                    </div>
                    <div class="p-6">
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
                <div class="bg-white rounded-lg shadow overflow-hidden">
                    <div class="px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Achats (30 derniers jours)</h3>
                    </div>
                    <div class="p-6">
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
            <div class="bg-white rounded-lg shadow overflow-hidden mb-6">
                <div class="px-6 py-4 border-b bg-gray-50">
                    <h3 class="text-lg font-semibold">Historique des mouvements de stock</h3>
                    <p class="text-sm text-gray-600">20 derniers mouvements</p>
                </div>
                <div class="overflow-x-auto">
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
                                    <td colspan="7" class="px-6 py-4 text-center text-gray-500">
                                        Aucun mouvement de stock enregistré
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($mouvements as $mouvement): ?>
                                    <tr>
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
            </div>
        </div>
    </div>
</body>
</html>