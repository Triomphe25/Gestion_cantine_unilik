<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

// Vérifier que l'ID de la vente est présent
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['message'] = '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">Aucune vente spécifiée.</div>';
    header('Location: index.php');
    exit();
}

$vente_id = intval($_GET['id']);

// Récupérer la vente
$vente = fetchOne("SELECT * FROM ventes WHERE id = ?", [$vente_id]);
if (!$vente) {
    $_SESSION['message'] = '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">Vente non trouvée.</div>';
    header('Location: index.php');
    exit();
}

// Vérifier si une dette est associée
$dette = fetchOne("SELECT * FROM dettes_clients WHERE vente_id = ?", [$vente_id]);

// Si formulaire soumis
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if ($dette) {
            throw new Exception("Impossible de supprimer cette vente car elle est associée à une dette client.");
        }

        // Désactiver l'autocommit pour simuler une transaction
        executeQuery("SET autocommit = 0");
        executeQuery("START TRANSACTION");

        // Supprimer les détails
        executeQuery("DELETE FROM details_ventes WHERE vente_id = ?", [$vente_id]);

        // Supprimer la vente
        executeQuery("DELETE FROM ventes WHERE id = ?", [$vente_id]);

        // Valider la transaction
        executeQuery("COMMIT");
        executeQuery("SET autocommit = 1");
        
        $_SESSION['message'] = '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4">Vente supprimée avec succès.</div>';
        header('Location: index.php');
        exit();
        
    } catch (Exception $e) {
        // Annuler la transaction en cas d'erreur
        executeQuery("ROLLBACK");
        executeQuery("SET autocommit = 1");
        
        $_SESSION['message'] = '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">' . $e->getMessage() . '</div>';
        header('Location: view.php?id=' . $vente_id);
        exit();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supprimer la Vente - <?= htmlspecialchars($vente['reference']) ?></title>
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
                <li><a href="index.php" class="block px-4 py-2 bg-gray-700 hover:bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
                <li><a href="../stock/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
                <li><a href="../achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
                <li><a href="../rapports/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-chart-bar mr-2"></i>Rapports</a></li>
                <li><a href="../../logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300"><i class="fas fa-sign-out-alt mr-2"></i>Déconnexion</a></li>
            </ul>
        </nav>

        <!-- Main content -->
        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6">
                <a href="view.php?id=<?= $vente_id ?>" class="text-blue-600 hover:text-blue-800 inline-block mb-2">
                    <i class="fas fa-arrow-left mr-1"></i> Retour aux détails
                </a>
                <h2 class="text-2xl font-bold text-gray-800">Supprimer la Vente</h2>
                <p class="text-gray-600">Confirmer la suppression de la vente #<?= htmlspecialchars($vente['reference']) ?></p>
            </div>

            <?php if (isset($_SESSION['message'])): ?>
                <div class="mb-6">
                    <?= $_SESSION['message']; unset($_SESSION['message']); ?>
                </div>
            <?php endif; ?>

            <div class="bg-white rounded-lg shadow">
                <div class="px-6 py-4 border-b bg-red-50">
                    <h3 class="text-lg font-semibold text-red-800">Attention !</h3>
                </div>
                <div class="p-6">
                    <div class="mb-6">
                        <div class="bg-red-50 border border-red-200 rounded-md p-4">
                            <div class="flex">
                                <i class="fas fa-exclamation-triangle text-red-400 text-xl"></i>
                                <div class="ml-3">
                                    <h3 class="text-sm font-medium text-red-800">
                                        Cette suppression est définitive
                                    </h3>
                                    <p class="mt-2 text-sm text-red-700">
                                        Toutes les informations de cette vente seront perdues. 
                                        <?php if ($dette): ?>
                                            <strong>Cette vente est associée à une dette client. Elle ne peut pas être supprimée.</strong>
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mb-6">
                        <h4 class="font-medium text-gray-700 mb-3">Informations de la vente :</h4>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <span class="text-sm text-gray-500">Référence :</span>
                                <span class="font-medium"><?= htmlspecialchars($vente['reference']) ?></span>
                            </div>
                            <div>
                                <span class="text-sm text-gray-500">Date :</span>
                                <span class="font-medium"><?= formatDateTime($vente['date_vente']) ?></span>
                            </div>
                            <div>
                                <span class="text-sm text-gray-500">Montant total :</span>
                                <span class="font-medium"><?= formatPrice($vente['total_ttc']) ?></span>
                            </div>
                            <div>
                                <span class="text-sm text-gray-500">Statut :</span>
                                <span class="font-medium"><?= ucfirst($vente['statut']) ?></span>
                            </div>
                        </div>
                    </div>

                    <form method="POST">
                        <div class="flex justify-end space-x-3 pt-6 border-t">
                            <a href="view.php?id=<?= $vente_id ?>" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                                <i class="fas fa-times mr-2"></i>Annuler
                            </a>

                            <?php if ($dette): ?>
                                <button type="button" disabled class="px-4 py-2 bg-gray-400 text-white rounded-md cursor-not-allowed">
                                    <i class="fas fa-ban mr-2"></i> Suppression impossible
                                </button>
                            <?php else: ?>
                                <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-md hover:bg-red-700"
                                    onclick="return confirm('Êtes-vous sûr de vouloir supprimer cette vente ? Cette action est irréversible.')">
                                    <i class="fas fa-trash mr-2"></i> Confirmer la suppression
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