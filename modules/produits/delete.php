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
if ($ventes['count'] > 0) {
    $_SESSION['message'] = showAlert(
        '❌ Ce produit est lié à ' . $ventes['count'] . ' vente(s) et ne peut pas être supprimé.',
        'error'
    );
} elseif ($achats['count'] > 0) {
    $_SESSION['message'] = showAlert(
        '❌ Ce produit est lié à ' . $achats['count'] . ' achat(s) et ne peut pas être supprimé.',
        'error'
    );
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supprimer le Produit - <?= htmlspecialchars($produit['nom']) ?></title>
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
                        <a href="show.php?id=<?= $produit_id ?>" class="text-blue-600 hover:text-blue-800 mb-2 inline-block">
                            <i class="fas fa-arrow-left mr-1"></i> Retour aux détails
                        </a>
                        <h2 class="text-2xl font-bold text-gray-800">Supprimer le Produit</h2>
                        <p class="text-gray-600">Confirmer la suppression du produit</p>
                    </div>
                </div>
            </div>

            <?php if (isset($_SESSION['message'])): ?>
                <div class="mb-6">
                    <?= $_SESSION['message'] ?>
                    <?php unset($_SESSION['message']); ?>
                </div>
            <?php endif; ?>

            <div class="bg-white rounded-lg shadow overflow-hidden">
                <div class="px-6 py-4 border-b bg-red-50">
                    <h3 class="text-lg font-semibold text-red-800">Attention !</h3>
                </div>
                <div class="p-6">
                    <div class="mb-6">
                        <div class="bg-red-50 border border-red-200 rounded-md p-4">
                            <div class="flex">
                                <div class="flex-shrink-0">
                                    <i class="fas fa-exclamation-triangle text-red-400 text-xl"></i>
                                </div>
                                <div class="ml-3">
                                    <h3 class="text-sm font-medium text-red-800">
                                        Vous êtes sur le point de supprimer définitivement ce produit
                                    </h3>
                                    <div class="mt-2 text-sm text-red-700">
                                        <p>Cette action est irréversible. Toutes les données associées à ce produit seront perdues.</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-6">
                        <h4 class="font-medium text-gray-700 mb-3">Informations du produit à supprimer :</h4>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <span class="text-sm text-gray-500">Nom :</span>
                                <span class="font-medium"><?= htmlspecialchars($produit['nom']) ?></span>
                            </div>
                            <div>
                                <span class="text-sm text-gray-500">Référence :</span>
                                <span class="font-mono"><?= htmlspecialchars($produit['reference']) ?></span>
                            </div>
                            <div>
                                <span class="text-sm text-gray-500">Stock actuel :</span>
                                <span class="font-medium"><?= $produit['quantite'] ?> <?= $produit['unite'] ?></span>
                            </div>
                            <div>
                                <span class="text-sm text-gray-500">Statut :</span>
                                <span class="font-medium <?= $produit['statut'] === 'actif' ? 'text-green-600' : 'text-red-600' ?>">
                                    <?= $produit['statut'] === 'actif' ? 'Actif' : 'Inactif' ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <form method="POST">
                        <div class="flex justify-end space-x-3 pt-6 border-t">
                            <a href="index.php?>" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                                <i class="fas fa-times mr-2"></i>Annuler
                            </a>

                            <?php if ($ventes['count'] > 0 || $achats['count'] > 0): ?>
                                <button type="button" class="px-4 py-2 bg-gray-400 text-white rounded-md cursor-not-allowed" disabled>
                                    <i class="fas fa-ban mr-2"></i> Suppression impossible
                                </button>
                            <?php else: ?>
                                <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700" 
                                        onclick="return confirm('Êtes-vous ABSOLUMENT sûr de vouloir supprimer ce produit ? Cette action est irréversible.')">
                                    <i class="fas fa-trash mr-2"></i>Confirmer la suppression
                                </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
