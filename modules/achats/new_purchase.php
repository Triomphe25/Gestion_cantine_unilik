<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

$errors = [];
$panier_achat = $_SESSION['panier_achat'] ?? [];

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_product') {
        $produit_id = intval($_POST['produit_id']);
        $quantite = intval($_POST['quantite']);
        $prix_achat = floatval($_POST['prix_achat']);
        
        if ($produit_id && $quantite > 0 && $prix_achat > 0) {
            // Récupérer les informations du produit
            $produit = fetchOne("SELECT * FROM produits WHERE id = ?", [$produit_id]);
            
            if ($produit) {
                $key = $produit_id;
                if (isset($panier_achat[$key])) {
                    $panier_achat[$key]['quantite'] += $quantite;
                } else {
                    $panier_achat[$key] = [
                        'produit_id' => $produit_id,
                        'nom' => $produit['nom'],
                        'reference' => $produit['reference'],
                        'prix_achat' => $prix_achat,
                        'quantite' => $quantite,
                        'sous_total' => $prix_achat * $quantite
                    ];
                }
                
                $panier_achat[$key]['sous_total'] = $panier_achat[$key]['prix_achat'] * $panier_achat[$key]['quantite'];
                $_SESSION['panier_achat'] = $panier_achat;
            } else {
                $errors[] = "Produit non trouvé";
            }
        } else {
            $errors[] = "Veuillez remplir tous les champs correctement";
        }
    }
    
    elseif ($action === 'remove_product') {
        $key = $_POST['key'];
        unset($panier_achat[$key]);
        $_SESSION['panier_achat'] = $panier_achat;
    }
    
    elseif ($action === 'update_quantity') {
        $key = $_POST['key'];
        $quantite = intval($_POST['quantite']);
        
        if (isset($panier_achat[$key]) && $quantite > 0) {
            $panier_achat[$key]['quantite'] = $quantite;
            $panier_achat[$key]['sous_total'] = $panier_achat[$key]['prix_achat'] * $quantite;
            $_SESSION['panier_achat'] = $panier_achat;
        }
    }
    
    elseif ($action === 'validate_purchase') {
        $fournisseur_id = intval($_POST['fournisseur_id']);
        $date_livraison = $_POST['date_livraison'] ?: null;
        
        if (empty($panier_achat)) {
            $errors[] = "Le panier d'achat est vide";
        } elseif (!$fournisseur_id) {
            $errors[] = "Veuillez sélectionner un fournisseur";
        } else {
            // Calculer le total
            $total = 0;
            foreach ($panier_achat as $item) {
                $total += $item['sous_total'];
            }
            
            try {
                $db = getDatabase();
                $db->beginTransaction();
                
                // Créer l'achat
                $reference = generateReference('ACH');
                
                $stmt = $db->prepare("
                    INSERT INTO achats (reference, fournisseur_id, date_livraison, total, utilisateur_id) 
                    VALUES (?, ?, ?, ?, ?)
                ");
                
                $stmt->execute([
                    $reference, $fournisseur_id, $date_livraison, $total, $_SESSION['user_id']
                ]);
                
                $achat_id = $db->lastInsertId();
                
                // Ajouter les détails et mettre à jour le stock
                foreach ($panier_achat as $item) {
                    // Détail d'achat
                    $stmt = $db->prepare("
                        INSERT INTO details_achats (achat_id, produit_id, quantite, prix_achat, sous_total) 
                        VALUES (?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([
                        $achat_id, $item['produit_id'], $item['quantite'], 
                        $item['prix_achat'], $item['sous_total']
                    ]);
                    
                    // Mise à jour du prix d'achat du produit
                    $stmt = $db->prepare("UPDATE produits SET prix_achat = ? WHERE id = ?");
                    $stmt->execute([$item['prix_achat'], $item['produit_id']]);
                    
                    // Mise à jour du stock
                    $stmt = $db->prepare("UPDATE produits SET quantite = quantite + ? WHERE id = ?");
                    $stmt->execute([$item['quantite'], $item['produit_id']]);
                    
                    // Mouvement de stock
                    $produit = fetchOne("SELECT quantite FROM produits WHERE id = ?", [$item['produit_id']]);
                    $quantite_avant = $produit['quantite'] - $item['quantite'];
                    
                    $stmt = $db->prepare("
                        INSERT INTO mouvements_stock (produit_id, type_mouvement, quantite, quantite_avant, 
                                                    quantite_apres, reference, motif, utilisateur_id) 
                        VALUES (?, 'entree', ?, ?, ?, ?, 'Achat', ?)
                    ");
                    $stmt->execute([
                        $item['produit_id'], $item['quantite'], 
                        $quantite_avant, $produit['quantite'],
                        $reference, $_SESSION['user_id']
                    ]);
                }
                
                $db->commit();
                
                // Vider le panier
                unset($_SESSION['panier_achat']);
                
                $_SESSION['message'] = showAlert('Achat enregistré avec succès', 'success');
                redirect('view.php?id=' . $achat_id);
                
            } catch (Exception $e) {
                $db->rollback();
                $errors[] = 'Erreur lors de l\'enregistrement: ' . $e->getMessage();
            }
        }
    }
    
    elseif ($action === 'clear_cart') {
        unset($_SESSION['panier_achat']);
        $panier_achat = [];
    }
}

// Calculer les totaux du panier
$total = 0;
$total_articles = 0;
foreach ($panier_achat as $item) {
    $total += $item['sous_total'];
    $total_articles += $item['quantite'];
}

// Récupérer les produits pour la recherche
$search_product = $_GET['search'] ?? '';
$produits = [];
if ($search_product) {
    $produits = fetchAll("
        SELECT * FROM produits 
        WHERE (nom LIKE ? OR reference LIKE ? OR code_barre LIKE ?)
        ORDER BY nom LIMIT 10
    ", ["%$search_product%", "%$search_product%", "%$search_product%"]);
}

// Récupérer les fournisseurs
$fournisseurs = fetchAll("SELECT id, nom, contact FROM fournisseurs WHERE statut = 'actif' ORDER BY nom");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nouvel Achat</title>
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
                        <h1 class="text-2xl font-bold text-gray-900">Nouvel Achat</h1>
                    </div>
                    <div class="bg-white px-4 py-2 rounded-lg shadow">
                        <span class="text-sm text-gray-600">Total: </span>
                        <span class="text-lg font-bold text-green-600"><?= formatPrice($total) ?></span>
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
                                    <div class="p-3 border rounded-lg">
                                        <div class="flex items-center justify-between mb-2">
                                            <div class="flex-1">
                                                <div class="font-medium"><?= htmlspecialchars($produit['nom']) ?></div>
                                                <div class="text-sm text-gray-500">
                                                    Réf: <?= htmlspecialchars($produit['reference']) ?> | 
                                                    Stock actuel: <?= $produit['quantite'] ?> <?= $produit['unite'] ?> | 
                                                    Prix d'achat actuel: <?= formatPrice($produit['prix_achat']) ?>
                                                </div>
                                            </div>
                                        </div>
                                        <form method="POST" class="flex items-end gap-2">
                                            <input type="hidden" name="action" value="add_product">
                                            <input type="hidden" name="produit_id" value="<?= $produit['id'] ?>">
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Quantité</label>
                                                <input type="number" name="quantite" value="1" min="1" 
                                                       class="w-20 px-2 py-1 border rounded text-center" required>
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Prix d'achat</label>
                                                <input type="number" name="prix_achat" value="<?= $produit['prix_achat'] ?>" 
                                                       step="0.01" min="0.01" class="w-24 px-2 py-1 border rounded" required>
                                            </div>
                                            
                                            <button type="submit" class="px-3 py-1 bg-green-600 text-white rounded hover:bg-green-700">
                                                <i class="fas fa-plus"></i> Ajouter
                                            </button>
                                        </form>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif ($search_product): ?>
                            <p class="text-gray-500 text-center py-4">Aucun produit trouvé</p>
                        <?php endif; ?>
                    </div>

                    <!-- Panier d'achat -->
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-semibold mb-4">
                            Panier d'achat (<?= $total_articles ?> article<?= $total_articles > 1 ? 's' : '' ?>)
                        </h3>
                        
                        <?php if (empty($panier_achat)): ?>
                            <p class="text-gray-500 text-center py-8">Le panier d'achat est vide</p>
                        <?php else: ?>
                            <div class="space-y-3">
                                <?php foreach ($panier_achat as $key => $item): ?>
                                    <div class="p-3 border rounded-lg">
                                        <div class="flex items-center justify-between mb-2">
                                            <div class="flex-1">
                                                <div class="font-medium"><?= htmlspecialchars($item['nom']) ?></div>
                                                <div class="text-sm text-gray-500">
                                                    Réf: <?= htmlspecialchars($item['reference']) ?>
                                                </div>
                                            </div>
                                            <form method="POST" class="inline">
                                                <input type="hidden" name="action" value="remove_product">
                                                <input type="hidden" name="key" value="<?= $key ?>">
                                                <button type="submit" class="text-red-600 hover:text-red-800">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                        
                                        <div class="flex items-end gap-4">
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Quantité</label>
                                                <form method="POST" class="flex items-center gap-2">
                                                    <input type="hidden" name="action" value="update_quantity">
                                                    <input type="hidden" name="key" value="<?= $key ?>">
                                                    <input type="number" name="quantite" value="<?= $item['quantite'] ?>" min="1" 
                                                           class="w-20 px-2 py-1 border rounded text-center">
                                                    <button type="submit" class="px-2 py-1 bg-blue-100 text-blue-600 rounded hover:bg-blue-200">
                                                        <i class="fas fa-sync-alt"></i>
                                                    </button>
                                                </form>
                                            </div>
                                            
                                            <div>
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Prix unitaire</label>
                                                <div class="text-lg font-medium"><?= formatPrice($item['prix_achat']) ?></div>
                                            </div>
                                            
                                            <div class="ml-auto">
                                                <label class="block text-sm font-medium text-gray-700 mb-1">Sous-total</label>
                                                <div class="text-lg font-bold"><?= formatPrice($item['sous_total']) ?></div>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Totaux -->
                            <div class="mt-6 pt-4 border-t">
                                <div class="space-y-2 text-right">
                                    <div class="flex justify-between text-lg font-bold border-t pt-2">
                                        <span>Total:</span>
                                        <span><?= formatPrice($total) ?></span>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Validation d'achat -->
                <div class="space-y-6">
                    <?php if (!empty($panier_achat)): ?>
                        <div class="bg-white rounded-lg shadow p-6">
                            <h3 class="text-lg font-semibold mb-4">Finaliser l'achat</h3>
                            
                            <form method="POST">
                                <input type="hidden" name="action" value="validate_purchase">
                                
                                <!-- Fournisseur -->
                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Fournisseur *</label>
                                    <select name="fournisseur_id" required 
                                            class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">Sélectionner un fournisseur</option>
                                        <?php foreach ($fournisseurs as $fournisseur): ?>
                                            <option value="<?= $fournisseur['id'] ?>">
                                                <?= htmlspecialchars($fournisseur['nom']) ?>
                                                <?php if ($fournisseur['contact']): ?>
                                                    (<?= $fournisseur['contact'] ?>)
                                                <?php endif; ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <!-- Date de livraison -->
                                <div class="mb-6">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Date de livraison prévue (optionnel)</label>
                                    <input type="date" name="date_livraison" 
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>

                                <button type="submit" class="w-full bg-green-600 text-white py-3 rounded-lg hover:bg-green-700 font-medium">
                                    <i class="fas fa-check mr-2"></i>Valider l'achat
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>

                    <!-- Actions rapides -->
                    <div class="bg-white rounded-lg shadow p-6">
                        <h3 class="text-lg font-semibold mb-4">Actions rapides</h3>
                        <div class="space-y-2">
                            <a href="../fournisseurs/new.php" class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-50 rounded">
                                <i class="fas fa-plus mr-2"></i>Nouveau fournisseur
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
</body>
</html>