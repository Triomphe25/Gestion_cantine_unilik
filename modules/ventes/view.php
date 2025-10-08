<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

// Vérifier que l'ID est présent
if (!isset($_GET['id']) || empty($_GET['id'])) {
    $_SESSION['message'] = '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">Aucune vente spécifiée.</div>';
    header('Location: index.php');
    exit();
}

$vente_id = intval($_GET['id']);

// Récupérer les informations de la vente
$vente_query = "
    SELECT v.*, 
           c.nom as client_nom, c.prenom as client_prenom, c.telephone as client_telephone, c.email as client_email,
           u.nom as vendeur_nom, u.prenom as vendeur_prenom
    FROM ventes v 
    LEFT JOIN clients c ON v.client_id = c.id 
    LEFT JOIN utilisateurs u ON v.utilisateur_id = u.id
    WHERE v.id = ?
";

$vente = fetchOne($vente_query, [$vente_id]);

// Vérifier que la vente existe
if (!$vente) {
    $_SESSION['message'] = '<div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4">Vente non trouvée.</div>';
    header('Location: index.php');
    exit();
}

// Récupérer les détails de la vente
$details_query = "
    SELECT dv.*, p.nom as produit_nom, p.reference as produit_reference
    FROM details_ventes dv
    JOIN produits p ON dv.produit_id = p.id
    WHERE dv.vente_id = ?
    ORDER BY dv.id
";

$details = fetchAll($details_query, [$vente_id]);

// Vérifier s'il y a une dette associée à cette vente
$dette_query = "
    SELECT * FROM dettes_clients 
    WHERE vente_id = ? AND statut IN ('en_cours', 'partiellement_paye', 'en_retard')
";

$dette = fetchOne($dette_query, [$vente_id]);

// Récupérer les paiements de la dette si elle existe
$paiements_dette = [];
if ($dette) {
    $paiements_query = "
        SELECT pd.*, u.nom as caissier_nom, u.prenom as caissier_prenom
        FROM paiements_dettes pd
        JOIN utilisateurs u ON pd.utilisateur_id = u.id
        WHERE pd.dette_id = ?
        ORDER BY pd.date_paiement DESC
    ";
    $paiements_dette = fetchAll($paiements_query, [$dette['id']]);
}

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
    <title>Détails de la Vente #<?= $vente['reference'] ?></title>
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
        <div class="flex-1 p-6 overflow-y-auto">
            <div class="mb-6">
                <div class="flex justify-between items-center">
                    <div>
                        <h2 class="text-2xl font-bold text-gray-800">Détails de la Vente</h2>
                        <p class="text-gray-600">Référence: <?= htmlspecialchars($vente['reference']) ?></p>
                    </div>
                    <div class="flex space-x-2">
                        <a href="index.php" class="bg-gray-600 text-white px-4 py-2 rounded-lg hover:bg-gray-700">
                            <i class="fas fa-arrow-left mr-2"></i>Retour
                        </a>
                        <a href="invoice_pdf.php?id=<?= $vente['id'] ?>" target="_blank" class="bg-red-600 text-white px-4 py-2 rounded-lg hover:bg-red-700">
                            <i class="fas fa-file-pdf mr-2"></i>Facture PDF
                        </a>
                    </div>
                </div>
            </div>

            <?php if ($message): ?>
                <?= $message ?>
            <?php endif; ?>

            <!-- Informations générales -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4 text-gray-800 border-b pb-2">Informations de la vente</h3>
                    <div class="space-y-3">
                        <div class="flex justify-between">
                            <span class="text-gray-600">Référence:</span>
                            <span class="font-medium"><?= htmlspecialchars($vente['reference']) ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Date:</span>
                            <span class="font-medium"><?= formatDateTime($vente['date_vente']) ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Vendeur:</span>
                            <span class="font-medium"><?= htmlspecialchars($vente['vendeur_nom'] . ' ' . $vente['vendeur_prenom']) ?></span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Mode de paiement:</span>
                            <span class="font-medium">
                                <?php
                                switch ($vente['mode_paiement']) {
                                    case 'especes': echo 'Espèces'; break;
                                    case 'carte': echo 'Carte'; break;
                                    case 'cheque': echo 'Chèque'; break;
                                    case 'virement': echo 'Virement'; break;
                                    default: echo htmlspecialchars($vente['mode_paiement']);
                                }
                                ?>
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-gray-600">Statut:</span>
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
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-lg shadow p-6">
                    <h3 class="text-lg font-semibold mb-4 text-gray-800 border-b pb-2">Informations client</h3>
                    <?php if ($vente['client_nom']): ?>
                        <div class="space-y-3">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Nom:</span>
                                <span class="font-medium"><?= htmlspecialchars($vente['client_nom'] . ' ' . $vente['client_prenom']) ?></span>
                            </div>
                            <?php if ($vente['client_telephone']): ?>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Téléphone:</span>
                                    <span class="font-medium"><?= htmlspecialchars($vente['client_telephone']) ?></span>
                                </div>
                            <?php endif; ?>
                            <?php if ($vente['client_email']): ?>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Email:</span>
                                    <span class="font-medium"><?= htmlspecialchars($vente['client_email']) ?></span>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-gray-500 italic">Client anonyme</p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Détails des articles -->
            <div class="bg-white rounded-lg shadow mb-6">
                <div class="px-6 py-4 border-b bg-gray-50">
                    <h3 class="text-lg font-semibold">Articles vendus</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Référence</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Produit</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Quantité</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Prix unitaire</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Sous-total</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <?php if (empty($details)): ?>
                                <tr>
                                    <td colspan="5" class="px-6 py-4 text-center text-gray-500">
                                        Aucun article trouvé pour cette vente
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($details as $detail): ?>
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= htmlspecialchars($detail['produit_reference']) ?>
                                        </td>
                                        <td class="px-6 py-4">
                                            <div class="text-sm font-medium text-gray-900">
                                                <?= htmlspecialchars($detail['produit_nom']) ?>
                                            </div>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= $detail['quantite'] ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm text-gray-900">
                                            <?= formatPrice($detail['prix_unitaire']) ?>
                                        </td>
                                        <td class="px-6 py-4 text-sm font-medium text-gray-900">
                                            <?= formatPrice($detail['sous_total']) ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="bg-gray-50">
                            <tr>
                                <td colspan="4" class="px-6 py-4 text-right text-sm font-medium text-gray-900">Total HT</td>
                                <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= formatPrice($vente['total_ht']) ?></td>
                            </tr>
                            <tr>
                                <td colspan="4" class="px-6 py-4 text-right text-sm font-medium text-gray-900">TVA</td>
                                <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= formatPrice($vente['total_tva']) ?></td>
                            </tr>
                            <tr>
                                <td colspan="4" class="px-6 py-4 text-right text-sm font-medium text-gray-900">Total TTC</td>
                                <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= formatPrice($vente['total_ttc']) ?></td>
                            </tr>
                            <tr>
                                <td colspan="4" class="px-6 py-4 text-right text-sm font-medium text-gray-900">Montant réglé</td>
                                <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= formatPrice($vente['montant_regle']) ?></td>
                            </tr>
                            <?php if ($vente['montant_rendu'] > 0): ?>
                                <tr>
                                    <td colspan="4" class="px-6 py-4 text-right text-sm font-medium text-gray-900">Montant rendu</td>
                                    <td class="px-6 py-4 text-sm font-medium text-gray-900"><?= formatPrice($vente['montant_rendu']) ?></td>
                                </tr>
                            <?php endif; ?>
                        </tfoot>
                    </table>
                </div>
            </div>

            <!-- Section dette client si applicable -->
            <?php if ($dette): ?>
                <div class="bg-white rounded-lg shadow mb-6">
                    <div class="px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Dette client</h3>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                            <div>
                                <h4 class="text-md font-medium mb-3">Informations sur la dette</h4>
                                <div class="space-y-2">
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Montant initial:</span>
                                        <span class="font-medium"><?= formatPrice($dette['montant_initial']) ?></span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Montant restant:</span>
                                        <span class="font-medium <?= $dette['montant_restant'] > 0 ? 'text-red-600' : 'text-green-600' ?>">
                                            <?= formatPrice($dette['montant_restant']) ?>
                                        </span>
                                    </div>
                                    <div class="flex justify-between">
                                        <span class="text-gray-600">Statut:</span>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium 
                                            <?php
                                            switch ($dette['statut']) {
                                                case 'paye': echo 'bg-green-100 text-green-800'; break;
                                                case 'partiellement_paye': echo 'bg-yellow-100 text-yellow-800'; break;
                                                case 'en_retard': echo 'bg-red-100 text-red-800'; break;
                                                default: echo 'bg-blue-100 text-blue-800';
                                            }
                                            ?>">
                                            <?php
                                            switch ($dette['statut']) {
                                                case 'paye': echo 'Payé'; break;
                                                case 'partiellement_paye': echo 'Partiellement payé'; break;
                                                case 'en_retard': echo 'En retard'; break;
                                                default: echo 'En cours';
                                            }
                                            ?>
                                        </span>
                                    </div>
                                    <?php if ($dette['date_echeance']): ?>
                                        <div class="flex justify-between">
                                            <span class="text-gray-600">Date d'échéance:</span>
                                            <span class="font-medium <?= (strtotime($dette['date_echeance']) < time() && $dette['statut'] != 'paye') ? 'text-red-600' : '' ?>">
                                                <?= formatDate($dette['date_echeance']) ?>
                                            </span>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php if ($dette['montant_restant'] > 0 && $dette['statut'] != 'paye'): ?>
                                <div>
                                    <h4 class="text-md font-medium mb-3">Enregistrer un paiement</h4>
                                    <form action="process_payment.php" method="POST" class="space-y-3">
                                        <input type="hidden" name="dette_id" value="<?= $dette['id'] ?>">
                                        <input type="hidden" name="vente_id" value="<?= $vente_id ?>">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Montant à payer</label>
                                            <input type="number" name="montant" step="0.01" min="0.01" max="<?= $dette['montant_restant'] ?>" 
                                                   value="<?= $dette['montant_restant'] ?>" required
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-1">Mode de paiement</label>
                                            <select name="mode_paiement" required
                                                    class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                                <option value="especes">Espèces</option>
                                                <option value="carte">Carte</option>
                                                <option value="cheque">Chèque</option>
                                                <option value="virement">Virement</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="w-full bg-blue-600 text-white px-4 py-2 rounded-md hover:bg-blue-700">
                                            Enregistrer le paiement
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Historique des paiements -->
                        <?php if (!empty($paiements_dette)): ?>
                            <h4 class="text-md font-medium mb-3">Historique des paiements</h4>
                            <div class="overflow-x-auto">
                                <table class="min-w-full divide-y divide-gray-200">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Montant</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Mode</th>
                                            <th class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Caissier</th>
                                        </tr>
                                    </thead>
                                    <tbody class="bg-white divide-y divide-gray-200">
                                        <?php foreach ($paiements_dette as $paiement): ?>
                                            <tr class="hover:bg-gray-50">
                                                <td class="px-6 py-4 text-sm text-gray-900">
                                                    <?= formatDateTime($paiement['date_paiement']) ?>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-900">
                                                    <?= formatPrice($paiement['montant']) ?>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-900">
                                                    <?php
                                                    switch ($paiement['mode_paiement']) {
                                                        case 'especes': echo 'Espèces'; break;
                                                        case 'carte': echo 'Carte'; break;
                                                        case 'cheque': echo 'Chèque'; break;
                                                        case 'virement': echo 'Virement'; break;
                                                        default: echo htmlspecialchars($paiement['mode_paiement']);
                                                    }
                                                    ?>
                                                </td>
                                                <td class="px-6 py-4 text-sm text-gray-900">
                                                    <?= htmlspecialchars($paiement['caissier_nom'] . ' ' . $paiement['caissier_prenom']) ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>