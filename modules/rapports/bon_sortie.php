<?php
session_start();
require_once '../includes/config.php';
require_once '../includes/auth.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';

requireLogin();

// Paramètres
$mouvement_id = $_GET['id'] ?? '';
$type = 'sortie';

if ($mouvement_id) {
    $mouvement = fetchOne("
        SELECT m.*, p.nom as produit_nom, p.reference as produit_reference, p.unite,
               u.nom as utilisateur_nom, u.prenom as utilisateur_prenom,
               v.reference as vente_reference, c.nom as client_nom, c.prenom as client_prenom
        FROM mouvements_stock m
        LEFT JOIN produits p ON m.produit_id = p.id
        LEFT JOIN utilisateurs u ON m.utilisateur_id = u.id
        LEFT JOIN ventes v ON m.reference = v.reference
        LEFT JOIN clients c ON v.client_id = c.id
        WHERE m.id = ? AND m.type_mouvement = 'sortie'
    ", [$mouvement_id]);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bon de Sortie</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @media print {
            .no-print { display: none; }
            body { margin: 0; padding: 15mm; }
        }
    </style>
</head>
<body class="bg-gray-100">
    <div class="flex h-screen">
        <!-- Sidebar -->
        <?php include '../includes/sidebar.php'; ?>

        <!-- Main Content -->
        <div class="flex-1 overflow-y-auto p-6">
            <div class="mb-6 no-print">
                <h2 class="text-2xl font-bold text-gray-800">Bon de Sortie</h2>
                <p class="text-gray-600">Document de sortie de stock</p>
            </div>

            <!-- Recherche -->
            <div class="bg-white rounded-lg shadow mb-6 p-4 no-print">
                <form method="GET" class="flex gap-4 items-end">
                    <div class="flex-1">
                        <label class="block text-sm font-medium text-gray-700 mb-1">ID Mouvement</label>
                        <input type="text" name="id" value="<?= $mouvement_id ?>" 
                               placeholder="Entrez l'ID du mouvement" 
                               class="w-full px-3 py-2 border border-gray-300 rounded-md">
                    </div>
                    <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md">
                        <i class="fas fa-search mr-1"></i>Rechercher
                    </button>
                </form>
            </div>

            <?php if ($mouvement): ?>
            <!-- Bon de Sortie -->
            <div class="bg-white rounded-lg shadow overflow-hidden">
                <!-- En-tête -->
                <div class="bg-red-800 text-white px-6 py-4">
                    <div class="flex justify-between items-center">
                        <div>
                            <h3 class="text-lg font-semibold">BON DE SORTIE DE STOCK</h3>
                            <p class="text-sm">N°: SRT-<?= str_pad($mouvement['id'], 6, '0', STR_PAD_LEFT) ?></p>
                        </div>
                        <div class="text-right">
                            <p class="text-sm">Date: <?= formatDate($mouvement['date_mouvement']) ?></p>
                            <p class="text-sm">Heure: <?= date('H:i', strtotime($mouvement['date_mouvement'])) ?></p>
                        </div>
                    </div>
                </div>

                <!-- Informations -->
                <div class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-2">INFORMATIONS PRODUIT</h4>
                            <p><strong>Produit:</strong> <?= htmlspecialchars($mouvement['produit_nom']) ?></p>
                            <p><strong>Référence:</strong> <?= htmlspecialchars($mouvement['produit_reference']) ?></p>
                            <p><strong>Unité:</strong> <?= $mouvement['unite'] ?></p>
                        </div>
                        <div>
                            <h4 class="font-semibold text-gray-700 mb-2">DÉTAILS SORTIE</h4>
                            <p><strong>Type:</strong> Sortie de stock</p>
                            <p><strong>Référence:</strong> <?= htmlspecialchars($mouvement['reference']) ?></p>
                            <p><strong>Motif:</strong> <?= htmlspecialchars($mouvement['motif']) ?></p>
                            <?php if ($mouvement['vente_reference']): ?>
                                <p><strong>Vente:</strong> <?= htmlspecialchars($mouvement['vente_reference']) ?></p>
                                <p><strong>Client:</strong> <?= htmlspecialchars($mouvement['client_nom'] . ' ' . $mouvement['client_prenom']) ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Quantités -->
                    <div class="bg-red-50 p-4 rounded-lg mb-6">
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-center">
                            <div>
                                <p class="text-sm text-gray-600">Stock avant</p>
                                <p class="text-2xl font-bold"><?= $mouvement['quantite_avant'] ?> <?= $mouvement['unite'] ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Quantité sortante</p>
                                <p class="text-2xl font-bold text-red-600">-<?= $mouvement['quantite'] ?> <?= $mouvement['unite'] ?></p>
                            </div>
                            <div>
                                <p class="text-sm text-gray-600">Stock après</p>
                                <p class="text-2xl font-bold"><?= $mouvement['quantite_apres'] ?> <?= $mouvement['unite'] ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Signatures -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mt-8">
                        <div class="text-center">
                            <p class="border-t border-gray-300 pt-8">Responsable Stock</p>
                            <p class="text-sm text-gray-600">Nom et signature</p>
                        </div>
                        <div class="text-center">
                            <p class="border-t border-gray-300 pt-8">Destinataire</p>
                            <p class="text-sm text-gray-600">Nom et signature</p>
                        </div>
                    </div>
                </div>

                <!-- Pied de page -->
                <div class="bg-gray-100 px-6 py-4 text-center text-xs text-gray-600">
                    <p>Document généré le <?= date('d/m/Y à H:i') ?> par <?= htmlspecialchars($mouvement['utilisateur_nom'] . ' ' . $mouvement['utilisateur_prenom']) ?></p>
                    <p>Bon de sortie N° SRT-<?= str_pad($mouvement['id'], 6, '0', STR_PAD_LEFT) ?></p>
                </div>
            </div>

            <div class="mt-4 no-print">
                <button onclick="window.print()" class="px-4 py-2 bg-red-600 text-white rounded-md">
                    <i class="fas fa-print mr-1"></i>Imprimer le bon
                </button>
            </div>
            <?php elseif ($mouvement_id): ?>
                <div class="bg-yellow-50 border-l-4 border-yellow-400 p-4">
                    <p class="text-yellow-700">Aucun bon de sortie trouvé avec cet ID.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>