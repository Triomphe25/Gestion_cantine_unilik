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
</head>
<body class="bg-gray-100">
    <div class="min-h-screen py-6">
        <div class="max-w-4xl mx-auto px-4">
            <div class="mb-6">
                <div class="flex items-center space-x-2">
                    <a href="index.php" class="text-blue-600 hover:text-blue-800">
                        <i class="fas fa-arrow-left"></i> Retour à la liste
                    </a>
                </div>
                <h1 class="text-2xl font-bold text-gray-900 mt-2">Ajouter un Produit</h1>
            </div>

            <?php if (isset($errors['general'])): ?>
                <?= showAlert($errors['general'], 'error') ?>
            <?php endif; ?>

            <div class="bg-white rounded-lg shadow">
                <form method="POST" class="p-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <!-- Référence -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Référence <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="reference" value="<?= $_POST['reference'] ?? generateReference('PRD') ?>" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['reference']) ? 'border-red-500' : '' ?>">
                            <?php if (isset($errors['reference'])): ?>
                                <p class="mt-1 text-sm text-red-600"><?= $errors['reference'] ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Nom -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">
                                Nom du produit <span class="text-red-500">*</span>
                            </label>
                            <input type="text" name="nom" value="<?= $_POST['nom'] ?? '' ?>" required
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['nom']) ? 'border-red-500' : '' ?>">
                            <?php if (isset($errors['nom'])): ?>
                                <p class="mt-1 text-sm text-red-600"><?= $errors['nom'] ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Code-barres -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Code-barres</label>
                            <input type="text" name="code_barre" value="<?= $_POST['code_barre'] ?? '' ?>"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                        </div>

                        <!-- Catégorie -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Catégorie</label>
                            <select name="categorie_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Sélectionner une catégorie</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= $cat['id'] ?>" <?= ($_POST['categorie_id'] ?? '') == $cat['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($cat['nom']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Fournisseur -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Fournisseur</label>
                            <select name="fournisseur_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="">Sélectionner un fournisseur</option>
                                <?php foreach ($fournisseurs as $fournisseur): ?>
                                    <option value="<?= $fournisseur['id'] ?>" <?= ($_POST['fournisseur_id'] ?? '') == $fournisseur['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($fournisseur['nom']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Unité -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Unité</label>
                            <select name="unite" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                <option value="pièce" <?= ($_POST['unite'] ?? 'pièce') === 'pièce' ? 'selected' : '' ?>>Pièce</option>
                                <option value="kg" <?= ($_POST['unite'] ?? '') === 'kg' ? 'selected' : '' ?>>Kilogramme</option>
                                <option value="litre" <?= ($_POST['unite'] ?? '') === 'litre' ? 'selected' : '' ?>>Litre</option>
                                <option value="mètre" <?= ($_POST['unite'] ?? '') === 'mètre' ? 'selected' : '' ?>>Mètre</option>
                                <option value="boîte" <?= ($_POST['unite'] ?? '') === 'boîte' ? 'selected' : '' ?>>Boîte</option>
                                <option value="paquet" <?= ($_POST['unite'] ?? '') === 'paquet' ? 'selected' : '' ?>>Paquet</option>
                            </select>
                        </div>

                        <!-- Prix d'achat -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Prix d'achat ($)</label>
                            <input type="number" name="prix_achat" value="<?= $_POST['prix_achat'] ?? '0' ?>" step="0.01" min="0"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['prix_achat']) ? 'border-red-500' : '' ?>">
                            <?php if (isset($errors['prix_achat'])): ?>
                                <p class="mt-1 text-sm text-red-600"><?= $errors['prix_achat'] ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Prix de vente -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Prix de vente ($)</label>
                            <input type="number" name="prix_vente" value="<?= $_POST['prix_vente'] ?? '0' ?>" step="0.01" min="0"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['prix_vente']) ? 'border-red-500' : '' ?>">
                            <?php if (isset($errors['prix_vente'])): ?>
                                <p class="mt-1 text-sm text-red-600"><?= $errors['prix_vente'] ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Quantité initiale -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Quantité initiale</label>
                            <input type="number" name="quantite" value="<?= $_POST['quantite'] ?? '0' ?>" min="0"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['quantite']) ? 'border-red-500' : '' ?>">
                            <?php if (isset($errors['quantite'])): ?>
                                <p class="mt-1 text-sm text-red-600"><?= $errors['quantite'] ?></p>
                            <?php endif; ?>
                        </div>

                        <!-- Seuil d'alerte -->
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Seuil d'alerte</label>
                            <input type="number" name="seuil_alerte" value="<?= $_POST['seuil_alerte'] ?? '5' ?>" min="0"
                                   class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                            <p class="mt-1 text-sm text-gray-500">Quantité minimale avant alerte de stock faible</p>
                        </div>
                    </div>

                    <!-- Description -->
                    <div class="mt-6">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                        <textarea name="description" rows="3" 
                                  class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"><?= $_POST['description'] ?? '' ?></textarea>
                    </div>

                    <!-- Boutons -->
                    <div class="mt-6 flex justify-end space-x-4">
                        <a href="index.php" class="px-4 py-2 text-gray-700 bg-gray-200 rounded-md hover:bg-gray-300">
                            Annuler
                        </a>
                        <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                            <i class="fas fa-save mr-2"></i>Enregistrer
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>