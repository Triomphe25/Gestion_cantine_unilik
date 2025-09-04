<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

$errors = [];
$panier = $_SESSION['panier'] ?? [];

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_product') {
        $produit_id = intval($_POST['produit_id']);
        $quantite = intval($_POST['quantite']);
        
        if ($produit_id && $quantite > 0) {
            // Vérifier le stock
            $produit = fetchOne("SELECT * FROM produits WHERE id = ? AND statut = 'actif'", [$produit_id]);
            
            if ($produit && $produit['quantite'] >= $quantite) {
                $key = $produit_id;
                if (isset($panier[$key])) {
                    $panier[$key]['quantite'] += $quantite;
                } else {
                    $panier[$key] = [
                        'produit_id' => $produit_id,
                        'nom' => $produit['nom'],
                        'prix_unitaire' => $produit['prix_vente'],
                        'quantite' => $quantite,
                        'sous_total' => $produit['prix_vente'] * $quantite
                    ];
                }
                
                // Vérifier le stock total demandé
                $stock_restant = $produit['quantite'] - $panier[$key]['quantite'];
                if ($stock_restant < 0) {
                    $panier[$key]['quantite'] = $produit['quantite'];
                    $errors[] = "Stock insuffisant pour " . $produit['nom'] . ". Quantité ajustée.";
                }
                
                $panier[$key]['sous_total'] = $panier[$key]['prix_unitaire'] * $panier[$key]['quantite'];
                $_SESSION['panier'] = $panier;
            } else {
                $errors[] = "Produit non disponible ou stock insuffisant";
            }
        }
    }
    
    elseif ($action === 'remove_product') {
        $key = $_POST['key'];
        unset($panier[$key]);
        $_SESSION['panier'] = $panier;
    }
    
    elseif ($action === 'validate_sale') {
        $client_id = $_POST['client_id'] ?: null;
        $mode_paiement = $_POST['mode_paiement'];
        $montant_regle = floatval($_POST['montant_regle']);
        
        if (empty($panier)) {
            $errors[] = "Le panier est vide";
        } else {
            // Calculer les totaux
            $total_ht = 0;
            foreach ($panier as $item) {
                $total_ht += $item['sous_total'];
            }
            $total_tva = calculateTVA($total_ht);
            $total_ttc = calculateTTC($total_ht);
            
            if ($montant_regle < $total_ttc) {
                $errors[] = "Le montant réglé est insuffisant";
            } else {
                try {
                    $db = getDatabase();
                    $db->beginTransaction();
                    
                    // Créer la vente
                    $reference = generateReference('VTE');
                    $montant_rendu = $montant_regle - $total_ttc;
                    
                    $stmt = $db->prepare("
                        INSERT INTO ventes (reference, client_id, utilisateur_id, total_ht, total_tva, 
                                          total_ttc, montant_regle, montant_rendu, mode_paiement) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    
                    $stmt->execute([
                        $reference, $client_id, $_SESSION['user_id'], $total_ht, $total_tva,
                        $total_ttc, $montant_regle, $montant_rendu, $mode_paiement
                    ]);
                    
                    $vente_id = $db->lastInsertId();
                    
                    // Ajouter les détails et mettre à jour le stock
                    foreach ($panier as $item) {
                        // Détail de vente
                        $stmt = $db->prepare("
                            INSERT INTO details_ventes (vente_id, produit_id, quantite, prix_unitaire, sous_total) 
                            VALUES (?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([
                            $vente_id, $item['produit_id'], $item['quantite'], 
                            $item['prix_unitaire'], $item['sous_total']
                        ]);
                        
                        // Mise à jour du stock
                        $stmt = $db->prepare("UPDATE produits SET quantite = quantite - ? WHERE id = ?");
                        $stmt->execute([$item['quantite'], $item['produit_id']]);
                        
                        // Mouvement de stock
                        $produit = fetchOne("SELECT quantite FROM produits WHERE id = ?", [$item['produit_id']]);
                        $stmt = $db->prepare("
                            INSERT INTO mouvements_stock (produit_id, type_mouvement, quantite, quantite_avant, 
                                                        quantite_apres, reference, motif, utilisateur_id) 
                            VALUES (?, 'sortie', ?, ?, ?, ?, 'Vente', ?)
                        ");
                        $stmt->execute([
                            $item['produit_id'], $item['quantite'], 
                            $produit['quantite'] + $item['quantite'], $produit['quantite'],
                            $reference, $_SESSION['user_id']
                        ]);
                    }
                    
                    $db->commit();
                    
                    // Vider le panier
                    unset($_SESSION['panier']);
                    
                    $_SESSION['message'] = showAlert('Vente enregistrée avec succès', 'success');
                    redirect('view.php?id=' . $vente_id);
                    
                } catch (Exception $e) {
                    $db->rollback();
                    $errors[] = 'Erreur lors de l\'enregistrement: ' . $e->getMessage();
                }
            }
        }
    }
}

// Calculer les totaux du panier
$total_ht = 0;
$total_articles = 0;
foreach ($panier as $item) {
    $total_ht += $item['sous_total'];
    $total_articles += $item['quantite'];
}
$total_tva = calculateTVA($total_ht);
$total_ttc = calculateTTC($total_ht);

// Récupérer les produits pour la recherche
$search_product = $_GET['search'] ?? '';
$produits = [];
if ($search_product) {
    $produits = fetchAll("
        SELECT * FROM produits 
        WHERE statut = 'actif' AND quantite > 0 
        AND (nom LIKE ? OR reference LIKE ? OR code_barre LIKE ?)
        ORDER BY nom LIMIT 10
    ", ["%$search_product%", "%$search_product%", "%$search_product%"]);
}

// Récupérer les clients
$clients = fetchAll("SELECT id, nom, prenom, telephone FROM clients WHERE statut = 'actif' ORDER BY nom");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouvelle Vente</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-gray-100">
    <div class="min-h-screen py-6">
        <div class="max-w-6xl mx-auto px-4">
            <div class="mb-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center space-x-2">
                        <a href="index.php" class="text-blue-600 hover:text-blue-800">
                            <i class="fas fa-arrow-left"></i> Retour
                        </a>
                        <h1 class="text-2xl font-bold text-gray-900">Nouvelle Vente</h1>
                    </div>
                    <div class="bg-white px-4 py-2 rounded-lg shadow">
                        <span class="text-sm text-gray-600">Total: </span>
                        <span class="text-lg font-bold text-green-600"><?= formatPrice($total_ttc) ?></span>
                    </div>
                </div>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="mb-4">
                    <?php foreach ($errors as $error): ?>
                        <?= showAlert($error, 'error') ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Recherche de produits -->
                <div class="lg:col-span-2 space-y-6">
                    <!-- Recherche -->
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-semibold mb-4">Ajouter un produit</h3>
                        <form method="GET" class="flex gap-4 mb-4">
                            <input type="text" name="search" value="<?= htmlspecialchars($search_product) ?>" 
                                   placeholder="Rechercher par nom, référence ou code-barre..." 
                                   class="flex-1 px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                <i class="fas fa-search"></i>
                            </button>
                        </form>

                        <!-- Résultats de recherche -->
                        <?php if (!empty($produits)): ?>
                            <div class="space-y-2">
                                <?php foreach ($produits as $produit): ?>
                                    <div class="flex items-center justify-between p-3 border rounded-lg">
                                        <div class="flex-1">
                                            <div class="font-medium"><?= htmlspecialchars($produit['nom']) ?></div>
                                            <div class="text-sm text-gray-500">
                                                Réf: <?= htmlspecialchars($produit['reference']) ?> | 
                                                Stock: <?= $produit['quantite'] ?> <?= $produit['unite'] ?> | 
                                                Prix: <?= formatPrice($produit['prix_vente']) ?>
                                            </div>
                                        </div>
                                        <form method="POST" class="flex items-center space-x-2">
                                            <input type="hidden" name="action" value="add_product">
                                            <input type="hidden" name="produit_id" value="<?= $produit['id'] ?>">
                                            <input type="number" name="quantite" value="1" min="1" max="<?= $produit['quantite'] ?>" 
                                                   class="w-16 px-2 py-1 border rounded text-center">
                                            <button type="submit" class="px-3 py-1 bg-green-600 text-white rounded hover:bg-green-700">
                                                <i class="fas fa-plus"></i>
                                            </button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($search_product): ?>
                            <p class="text-gray-500 text-center py-4">Aucun produit trouvé</p>
                        <?php endif; ?>
                    </div>

                    <!-- Panier -->
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-semibold mb-4">
                            Panier (<?= $total_articles ?> article<?= $total_articles > 1 ? 's' : '' ?>)
                        </h3>
                        
                        <?php if (empty($panier)): ?>
                            <p class="text-gray-500 text-center py-8">Le panier est vide</p>
                        <?php else: ?>
                            <div class="space-y-3">
                                <?php foreach ($panier as $key => $item): ?>
                                    <div class="flex items-center justify-between p-3 border rounded-lg">
                                        <div class="flex-1">
                                            <div class="font-medium"><?= htmlspecialchars($item['nom']) ?></div>
                                            <div class="text-sm text-gray-500">
                                                <?= $item['quantite'] ?> × <?= formatPrice($item['prix_unitaire']) ?>
                                            </div>
                                        </div>
                                        <div class="flex items-center space-x-3">
                                            <span class="font-medium"><?= formatPrice($item['sous_total']) ?></span>
                                            <form method="POST" class="inline">
                                                <input type="hidden" name="action" value="remove_product">
                                                <input type="hidden" name="key" value="<?= $key ?>">
                                                <button type="submit" class="text-red-600 hover:text-red-800">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Totaux -->
                            <div class="mt-6 pt-4 border-t">
                                <div class="space-y-2 text-right">
                                    <div class="flex justify-between">
                                        <span>Total HT:</span>
                                        <span><?= formatPrice($total_ht) ?></span>
                                    </div>
                                    <div class="flex justify-between text-sm text-gray-600">
                                        <span>TVA (20%):</span>
                                        <span><?= formatPrice($total_tva) ?></span>
                                    </div>
                                    <div class="flex justify-between text-lg font-bold border-t pt-2">
                                        <span>Total TTC:</span>
                                        <span><?= formatPrice($total_ttc) ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Validation de vente -->
                <div class="space-y-6">
                    <?php if (!empty($panier)): ?>
                        <div class="bg-white rounded-lg shadow p-6">
                            <h3 class="text-lg font-semibold mb-4">Finaliser la vente</h3>
                            
                            <form method="POST">
                                <input type="hidden" name="action" value="validate_sale">
                                
                                <!-- Client -->
                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Client (optionnel)</label>
                                    <select name="client_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">Client anonyme</option>
                                        <?php foreach ($clients as $client): ?>
                                            <option value="<?= $client['id'] ?>">
                                                <?= htmlspecialchars($client['nom'] . ' ' . $client['prenom']) ?>
                                                <?php if ($client['telephone']): ?>
                                                    (<?= $client['telephone'] ?>)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Mode de paiement -->
                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Mode de paiement</label>
                                    <select name="mode_paiement" required 
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="especes">Espèces</option>
                                        <option value="carte">Carte bancaire</option>
                                        <option value="cheque">Chèque</option>
                                        <option value="virement">Virement</option>
                                    </select>
                                </div>

                                <!-- Montant réglé -->
                                <div class="mb-6">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Montant réglé ($)</label>
                                    <input type="number" name="montant_regle" value="<?= $total_ttc ?>" step="0.01" min="0" required
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                    <p class="mt-1 text-sm text-gray-500">Minimum: <?= formatPrice($total_ttc) ?></p>
                                </div>

                                <button type="submit" class="w-full bg-green-600 text-white py-3 rounded-lg hover:bg-green-700 font-medium">
                                    <i class="fas fa-check mr-2"></i>Valider la vente
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <!-- Actions rapides -->
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-semibold mb-4">Actions rapides</h3>
                        <div class="space-y-2">
                            <a href="#" class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 rounded">
                                <i class="fas fa-user-plus mr-2"></i>Nouveau client
                            </a>
                            <form method="POST" class="inline w-full">
                                <input type="hidden" name="action" value="clear_cart">
                                <button type="submit" class="block w-full text-left px-4 py-2 text-sm text-red-600 hover:bg-gray-50 rounded">
                                    <i class="fas fa-trash mr-2"></i>Vider le panier
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Calculateur de monnaie rendue
        document.querySelector('input[name="montant_regle"]').addEventListener('input', function() {
            const montantRegle = parseFloat(this.value) || 0;
            const totalTTC = <?= $total_ttc ?>;
            const monnaieRendue = montantRegle - totalTTC;
            
            // Afficher la monnaie rendue si elle est positive
            let info = document.querySelector('.monnaie-rendue');
            if (!info) {
                info = document.createElement('p');
                info.className = 'monnaie-rendue mt-1 text-sm';
                this.parentNode.appendChild(info);
            }
            
            if (monnaieRendue >= 0) {
                info.className = 'monnaie-rendue mt-1 text-sm text-green-600';
                info.textContent = `Monnaie à rendre: ${monnaieRendue.toFixed(2).replace('.', ',')} $`;
            } else {
                info.className = 'monnaie-rendue mt-1 text-sm text-red-600';
                info.textContent = `Montant insuffisant: ${Math.abs(monnaieRendue).toFixed(2).replace('.', ',')} $ manquant`;
            }
        });
    </script>
</body>
</html>