<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reference = trim($_POST['reference']);
    $nom = trim($_POST['nom']);
    $description = trim($_POST['description']);
    $code_barre = trim($_POST['code_barre']);
    $prix_achat = floatval($_POST['prix_achat']);
    $prix_vente = floatval($_POST['prix_vente']);
    $quantite = intval($_POST['quantite']);
    $seuil_alerte = intval($_POST['seuil_alerte']);
    $unite = trim($_POST['unite']);
    $categorie_id = $_POST['categorie_id'] ?: null;
    $fournisseur_id = $_POST['fournisseur_id'] ?: null;
    
    // Validation
    if (empty($reference)) $errors['reference'] = 'La référence est obligatoire';
    if (empty($nom)) $errors['nom'] = 'Le nom est obligatoire';
    if ($prix_achat < 0) $errors['prix_achat'] = 'Le prix d\'achat doit être positif';
    if ($prix_vente < 0) $errors['prix_vente'] = 'Le prix de vente doit être positif';
    if ($quantite < 0) $errors['quantite'] = 'La quantité doit être positive';
    
    // Vérifier l'unicité de la référence
    if (empty($errors['reference'])) {
        $existing = fetchOne("SELECT id FROM produits WHERE reference = ?", [$reference]);
        if ($existing) {
            $errors['reference'] = 'Cette référence existe déjà';
        }
    }
    
    if (empty($errors)) {
        try {
            $db = getDatabase();
            $db->beginTransaction();
            
            // Insertion du produit
            $stmt = $db->prepare("
                INSERT INTO produits (reference, nom, description, code_barre, prix_achat, prix_vente, 
                                    quantite, seuil_alerte, unite, categorie_id, fournisseur_id) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $reference, $nom, $description, $code_barre, $prix_achat, $prix_vente,
                $quantite, $seuil_alerte, $unite, $categorie_id, $fournisseur_id
            ]);
            
            $produit_id = $db->lastInsertId();
            
            // Enregistrement du mouvement de stock initial
            if ($quantite > 0) {
                $stmt = $db->prepare("
                    INSERT INTO mouvements_stock (produit_id, type_mouvement, quantite, quantite_avant, 
                                                quantite_apres, reference, motif, utilisateur_id) 
                    VALUES (?, 'entree', ?, 0, ?, 'STOCK_INITIAL', 'Stock initial', ?)
                ");
                $stmt->execute([$produit_id, $quantite, $quantite, $_SESSION['user_id']]);
            }
            
            $db->commit();
            
            $_SESSION['message'] = showAlert('Produit ajouté avec succès', 'success');
            redirect('index.php');
            
        } catch (Exception $e) {
            $db->rollback();
            $errors['general'] = 'Erreur lors de l\'ajout du produit: ' . $e->getMessage();
        }
    }
}

// Récupération des données pour les listes déroulantes
$categories = fetchAll("SELECT id, nom FROM categories WHERE statut = 'actif' ORDER BY nom");
$fournisseurs = fetchAll("SELECT id, nom FROM fournisseurs WHERE statut = 'actif' ORDER BY nom");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ajouter un Produit</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-light: #6366f1;
            --primary-dark: #4338ca;
        }
        
        .card {
            background-color: white;
            border-radius: 0.75rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .form-actions a,
            .form-actions button {
                width: 100%;
                justify-content: center;
            }
        }
        
        @media (max-width: 640px) {
            .input-grid {
                grid-template-columns: 1fr;
            }
            
            .main-container {
                padding: 1rem;
            }
        }
        
        @media (max-width: 480px) {
            .card-body {
                padding: 1rem;
            }
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="min-h-screen">
        <!-- Header -->
        <header class="bg-white shadow-sm border-b">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between items-center py-4">
                    <div class="flex items-center">
                        <a href="index.php" class="text-blue-600 hover:text-blue-800 mr-4">
                            <i class="fas fa-arrow-left"></i>
                        </a>
                        <div>
                            <h1 class="text-2xl font-bold text-gray-900">Ajouter un Produit</h1>
                            <p class="text-gray-600 mt-1">Créer un nouveau produit dans l'inventaire</p>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <div class="main-container max-w-4xl mx-auto p-4 sm:p-6 lg:p-8">
            <?php if (isset($errors['general'])): ?>
                <div class="mb-6">
                    <?= showAlert($errors['general'], 'error') ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="px-4 sm:px-6 py-4 border-b bg-gray-50">
                    <h2 class="text-lg font-semibold text-gray-800">Informations du produit</h2>
                    <p class="text-sm text-gray-600 mt-1">Renseignez les détails du nouveau produit</p>
                </div>
                
                <form method="POST" class="p-4 sm:p-6">
                    <div class="form-grid grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6">
                        <!-- Colonne gauche -->
                        <div class="space-y-4 sm:space-y-6">
                            <!-- Référence -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Référence <span class="text-red-500">*</span>
                                </label>
                                <input type="text" name="reference" value="<?= $_POST['reference'] ?? generateReference('PRD') ?>" required
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['reference']) ? 'border-red-500' : '' ?>"
                                       placeholder="Référence unique du produit">
                                <?php if (isset($errors['reference'])): ?>
                                    <p class="mt-1 text-sm text-red-600"><?= $errors['reference'] ?></p>
                                <?php endif; ?>
                            </div>

                            <!-- Nom -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">
                                    Nom du produit <span class="text-red-500">*</span>
                                </label>
                                <input type="text" name="nom" value="<?= $_POST['nom'] ?? '' ?>" required
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['nom']) ? 'border-red-500' : '' ?>"
                                       placeholder="Nom complet du produit">
                                <?php if (isset($errors['nom'])): ?>
                                    <p class="mt-1 text-sm text-red-600"><?= $errors['nom'] ?></p>
                                <?php endif; ?>
                            </div>

                            <!-- Code-barres -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Code-barres</label>
                                <input type="text" name="code_barre" value="<?= $_POST['code_barre'] ?? '' ?>"
                                       class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors"
                                       placeholder="Code-barres (optionnel)">
                            </div>

                            <!-- Description -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                                <textarea name="description" rows="4" 
                                          class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors"
                                          placeholder="Description détaillée du produit"><?= $_POST['description'] ?? '' ?></textarea>
                            </div>
                        </div>

                        <!-- Colonne droite -->
                        <div class="space-y-4 sm:space-y-6">
                            <!-- Catégorie et Fournisseur -->
                            <div class="input-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Catégorie</label>
                                    <select name="categorie_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors">
                                        <option value="">Sélectionner une catégorie</option>
                                        <?php foreach ($categories as $cat): ?>
                                            <option value="<?= $cat['id'] ?>" <?= ($_POST['categorie_id'] ?? '') == $cat['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($cat['nom']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Fournisseur</label>
                                    <select name="fournisseur_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors">
                                        <option value="">Sélectionner un fournisseur</option>
                                        <?php foreach ($fournisseurs as $fournisseur): ?>
                                            <option value="<?= $fournisseur['id'] ?>" <?= ($_POST['fournisseur_id'] ?? '') == $fournisseur['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($fournisseur['nom']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <!-- Unité -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-2">Unité</label>
                                <select name="unite" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors">
                                    <option value="pièce" <?= ($_POST['unite'] ?? 'pièce') === 'pièce' ? 'selected' : '' ?>>Pièce</option>
                                    <option value="kg" <?= ($_POST['unite'] ?? '') === 'kg' ? 'selected' : '' ?>>Kilogramme</option>
                                    <option value="litre" <?= ($_POST['unite'] ?? '') === 'litre' ? 'selected' : '' ?>>Litre</option>
                                    <option value="mètre" <?= ($_POST['unite'] ?? '') === 'mètre' ? 'selected' : '' ?>>Mètre</option>
                                    <option value="boîte" <?= ($_POST['unite'] ?? '') === 'boîte' ? 'selected' : '' ?>>Boîte</option>
                                    <option value="paquet" <?= ($_POST['unite'] ?? '') === 'paquet' ? 'selected' : '' ?>>Paquet</option>
                                </select>
                            </div>

                            <!-- Prix d'achat et Prix de vente -->
                            <div class="input-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Prix d'achat (€)</label>
                                    <div class="relative">
                                        <input type="number" name="prix_achat" value="<?= $_POST['prix_achat'] ?? '0' ?>" step="0.01" min="0"
                                               class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['prix_achat']) ? 'border-red-500' : '' ?>"
                                               placeholder="0.00">
                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">€</span>
                                        </div>
                                    </div>
                                    <?php if (isset($errors['prix_achat'])): ?>
                                        <p class="mt-1 text-sm text-red-600"><?= $errors['prix_achat'] ?></p>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Prix de vente (€)</label>
                                    <div class="relative">
                                        <input type="number" name="prix_vente" value="<?= $_POST['prix_vente'] ?? '0' ?>" step="0.01" min="0"
                                               class="w-full pl-8 pr-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['prix_vente']) ? 'border-red-500' : '' ?>"
                                               placeholder="0.00">
                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                            <span class="text-gray-500">€</span>
                                        </div>
                                    </div>
                                    <?php if (isset($errors['prix_vente'])): ?>
                                        <p class="mt-1 text-sm text-red-600"><?= $errors['prix_vente'] ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Quantité et Seuil d'alerte -->
                            <div class="input-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Quantité initiale</label>
                                    <input type="number" name="quantite" value="<?= $_POST['quantite'] ?? '0' ?>" min="0"
                                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['quantite']) ? 'border-red-500' : '' ?>"
                                           placeholder="0">
                                    <?php if (isset($errors['quantite'])): ?>
                                        <p class="mt-1 text-sm text-red-600"><?= $errors['quantite'] ?></p>
                                    <?php endif; ?>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Seuil d'alerte</label>
                                    <input type="number" name="seuil_alerte" value="<?= $_POST['seuil_alerte'] ?? '5' ?>" min="0"
                                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors"
                                           placeholder="5">
                                    <p class="mt-1 text-xs text-gray-500">Alerte quand le stock est faible</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Boutons -->
                    <div class="form-actions flex flex-col sm:flex-row justify-end space-y-3 sm:space-y-0 sm:space-x-4 pt-6 mt-6 border-t">
                        <a href="index.php" 
                           class="flex items-center justify-center px-6 py-3 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                            <i class="fas fa-times mr-2"></i>
                            Annuler
                        </a>
                        <button type="submit" 
                                class="flex items-center justify-center px-6 py-3 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                            <i class="fas fa-save mr-2"></i>
                            Enregistrer le produit
                        </button>
                    </div>
                </form>
            </div>

            <!-- Aide contextuelle -->
            <div class="mt-6 bg-blue-50 border border-blue-200 rounded-lg p-4">
                <div class="flex">
                    <div class="flex-shrink-0">
                        <i class="fas fa-info-circle text-blue-400 text-lg"></i>
                    </div>
                    <div class="ml-3">
                        <h3 class="text-sm font-medium text-blue-800">Conseils</h3>
                        <div class="mt-2 text-sm text-blue-700">
                            <ul class="list-disc list-inside space-y-1">
                                <li>La référence doit être unique pour chaque produit</li>
                                <li>Le prix de vente doit être supérieur au prix d'achat</li>
                                <li>Le seuil d'alerte déclenche une notification quand le stock est faible</li>
                                <li>La quantité initiale crée automatiquement un mouvement de stock</li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Calcul automatique de la marge
        document.addEventListener('DOMContentLoaded', function() {
            const prixAchat = document.querySelector('input[name="prix_achat"]');
            const prixVente = document.querySelector('input[name="prix_vente"]');
            
            function calculerMarge() {
                const achat = parseFloat(prixAchat.value) || 0;
                const vente = parseFloat(prixVente.value) || 0;
                
                if (achat > 0 && vente > 0) {
                    const marge = vente - achat;
                    const margePourcentage = (marge / achat) * 100;
                    
                    // Afficher un message informatif
                    if (marge < 0) {
                        console.warn('⚠️ Le prix de vente est inférieur au prix d\'achat !');
                    }
                }
            }
            
            prixAchat.addEventListener('input', calculerMarge);
            prixVente.addEventListener('input', calculerMarge);
            
            // Validation en temps réel
            const form = document.querySelector('form');
            form.addEventListener('submit', function(e) {
                const achat = parseFloat(prixAchat.value) || 0;
                const vente = parseFloat(prixVente.value) || 0;
                
                if (vente < achat) {
                    if (!confirm('⚠️ Le prix de vente est inférieur au prix d\'achat. Voulez-vous continuer ?')) {
                        e.preventDefault();
                    }
                }
            });
        });
    </script>
</body>
</html>