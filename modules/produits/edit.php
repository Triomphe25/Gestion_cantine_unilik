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

// Récupérer les catégories et fournisseurs
$categories = fetchAll("SELECT * FROM categories ORDER BY nom");
$fournisseurs = fetchAll("SELECT * FROM fournisseurs ORDER BY nom");

$errors = [];
$success = false;

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Récupération et validation des données
    $nom = trim($_POST['nom']);
    $reference = trim($_POST['reference']);
    $code_barre = trim($_POST['code_barre']);
    $description = trim($_POST['description']);
    $categorie_id = !empty($_POST['categorie_id']) ? intval($_POST['categorie_id']) : null;
    $fournisseur_id = !empty($_POST['fournisseur_id']) ? intval($_POST['fournisseur_id']) : null;
    $prix_achat = floatval($_POST['prix_achat']);
    $prix_vente = floatval($_POST['prix_vente']);
    $quantite = floatval($_POST['quantite']);
    $seuil_alerte = floatval($_POST['seuil_alerte']);
    $unite = trim($_POST['unite']);
    $statut = $_POST['statut'];

    // Validation
    if (empty($nom)) {
        $errors['nom'] = 'Le nom est obligatoire';
    }

    if (empty($reference)) {
        $errors['reference'] = 'La référence est obligatoire';
    }

    if ($prix_achat <= 0) {
        $errors['prix_achat'] = 'Le prix d\'achat doit être positif';
    }

    if ($prix_vente <= 0) {
        $errors['prix_vente'] = 'Le prix de vente doit être positif';
    }

    if ($prix_vente < $prix_achat) {
        $errors['prix_vente'] = 'Le prix de vente ne peut pas être inférieur au prix d\'achat';
    }

    if ($quantite < 0) {
        $errors['quantite'] = 'La quantité ne peut pas être négative';
    }

    if ($seuil_alerte < 0) {
        $errors['seuil_alerte'] = 'Le seuil d\'alerte ne peut pas être négatif';
    }

    if (empty($unite)) {
        $errors['unite'] = 'L\'unité est obligatoire';
    }

    // Vérifier si la référence existe déjà pour un autre produit
    $existing = fetchOne("SELECT id FROM produits WHERE reference = ? AND id != ?", [$reference, $produit_id]);
    if ($existing) {
        $errors['reference'] = 'Cette référence est déjà utilisée par un autre produit';
    }

    // Si pas d'erreurs, mise à jour
    if (empty($errors)) {
        try {
            $conn->beginTransaction();

            // Mise à jour du produit
            $stmt = $conn->prepare("
                UPDATE produits 
                SET nom = ?, reference = ?, code_barre = ?, description = ?, 
                    categorie_id = ?, fournisseur_id = ?, prix_achat = ?, prix_vente = ?, 
                    quantite = ?, seuil_alerte = ?, unite = ?, statut = ?, date_modification = NOW()
                WHERE id = ?
            ");

            $stmt->execute([
                $nom, $reference, $code_barre, $description,
                $categorie_id, $fournisseur_id, $prix_achat, $prix_vente,
                $quantite, $seuil_alerte, $unite, $statut, $produit_id
            ]);

            // Enregistrer le mouvement de stock si la quantité a changé
            $ancienne_quantite = $produit['quantite'];
            if ($quantite != $ancienne_quantite) {
                $difference = $quantite - $ancienne_quantite;
                
                $stmt_mouvement = $conn->prepare("
                    INSERT INTO mouvements_stock 
                    (produit_id, type_mouvement, quantite, quantite_avant, quantite_apres, 
                     reference, utilisateur_id, date_mouvement)
                    VALUES (?, 'ajustement', ?, ?, ?, 'Mise à jour manuelle', ?, NOW())
                ");
                
                $stmt_mouvement->execute([
                    $produit_id, 
                    $difference,
                    $ancienne_quantite,
                    $quantite,
                    $_SESSION['user_id']
                ]);
            }

            $conn->commit();

            $_SESSION['message'] = showAlert('Produit modifié avec succès', 'success');
            redirect('show.php?id=' . $produit_id);

        } catch (PDOException $e) {
            $conn->rollBack();
            $errors['general'] = 'Erreur lors de la modification: ' . $e->getMessage();
        }
    }
}

// Si on arrive ici, c'est qu'il y a des erreurs ou que c'est la première visite
// On pré-remplit le formulaire avec les données existantes
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $nom = $produit['nom'];
    $reference = $produit['reference'];
    $code_barre = $produit['code_barre'];
    $description = $produit['description'];
    $categorie_id = $produit['categorie_id'];
    $fournisseur_id = $produit['fournisseur_id'];
    $prix_achat = $produit['prix_achat'];
    $prix_vente = $produit['prix_vente'];
    $quantite = $produit['quantite'];
    $seuil_alerte = $produit['seuil_alerte'];
    $unite = $produit['unite'];
    $statut = $produit['statut'];
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le Produit - <?= htmlspecialchars($produit['nom']) ?></title>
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
                        <h2 class="text-2xl font-bold text-gray-800">Modifier le Produit</h2>
                        <p class="text-gray-600">Mettre à jour les informations du produit</p>
                    </div>
                </div>
            </div>

            <?php if (isset($_SESSION['message'])): ?>
                <div class="mb-6">
                    <?= $_SESSION['message'] ?>
                    <?php unset($_SESSION['message']); ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($errors['general'])): ?>
                <div class="mb-6">
                    <?= showAlert($errors['general'], 'error') ?>
                </div>
            <?php endif; ?>

            <div class="bg-white rounded-lg shadow overflow-hidden">
                <form method="POST">
                    <div class="px-6 py-4 border-b bg-gray-50">
                        <h3 class="text-lg font-semibold">Informations du Produit</h3>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <!-- Colonne gauche -->
                            <div>
                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Nom *</label>
                                    <input type="text" name="nom" value="<?= htmlspecialchars($nom) ?>" 
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['nom']) ? 'border-red-500' : '' ?>">
                                    <?php if (isset($errors['nom'])): ?>
                                        <p class="mt-1 text-sm text-red-600"><?= $errors['nom'] ?></p>
                                    <?php endif; ?>
                                </div>

                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Référence *</label>
                                    <input type="text" name="reference" value="<?= htmlspecialchars($reference) ?>" 
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['reference']) ? 'border-red-500' : '' ?>">
                                    <?php if (isset($errors['reference'])): ?>
                                        <p class="mt-1 text-sm text-red-600"><?= $errors['reference'] ?></p>
                                    <?php endif; ?>
                                </div>

                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Code-barres</label>
                                    <input type="text" name="code_barre" value="<?= htmlspecialchars($code_barre) ?>" 
                                           class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                </div>

                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Description</label>
                                    <textarea name="description" rows="3" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500"><?= htmlspecialchars($description) ?></textarea>
                                </div>
                            </div>

                            <!-- Colonne droite -->
                            <div>
                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Catégorie</label>
                                    <select name="categorie_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">Sélectionner une catégorie</option>
                                        <?php foreach ($categories as $categorie): ?>
                                            <option value="<?= $categorie['id'] ?>" <?= $categorie_id == $categorie['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($categorie['nom']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="mb-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Fournisseur</label>
                                    <select name="fournisseur_id" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                        <option value="">Sélectionner un fournisseur</option>
                                        <?php foreach ($fournisseurs as $fournisseur): ?>
                                            <option value="<?= $fournisseur['id'] ?>" <?= $fournisseur_id == $fournisseur['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($fournisseur['nom']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="grid grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Prix d'achat *</label>
                                        <input type="number" name="prix_achat" step="0.01" min="0" value="<?= $prix_achat ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['prix_achat']) ? 'border-red-500' : '' ?>">
                                        <?php if (isset($errors['prix_achat'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= $errors['prix_achat'] ?></p>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Prix de vente *</label>
                                        <input type="number" name="prix_vente" step="0.01" min="0" value="<?= $prix_vente ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['prix_vente']) ? 'border-red-500' : '' ?>">
                                        <?php if (isset($errors['prix_vente'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= $errors['prix_vente'] ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Quantité *</label>
                                        <input type="number" name="quantite" step="0.01" min="0" value="<?= $quantite ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['quantite']) ? 'border-red-500' : '' ?>">
                                        <?php if (isset($errors['quantite'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= $errors['quantite'] ?></p>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Seuil d'alerte *</label>
                                        <input type="number" name="seuil_alerte" step="0.01" min="0" value="<?= $seuil_alerte ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['seuil_alerte']) ? 'border-red-500' : '' ?>">
                                        <?php if (isset($errors['seuil_alerte'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= $errors['seuil_alerte'] ?></p>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-4 mb-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Unité *</label>
                                        <input type="text" name="unite" value="<?= htmlspecialchars($unite) ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 <?= isset($errors['unite']) ? 'border-red-500' : '' ?>">
                                        <?php if (isset($errors['unite'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= $errors['unite'] ?></p>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Statut *</label>
                                        <select name="statut" class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500">
                                            <option value="actif" <?= $statut === 'actif' ? 'selected' : '' ?>>Actif</option>
                                            <option value="inactif" <?= $statut === 'inactif' ? 'selected' : '' ?>>Inactif</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="flex justify-end space-x-3 pt-6 border-t">
                            <a href="show.php?id=<?= $produit_id ?>" class="px-4 py-2 border border-gray-300 rounded-md text-gray-700 hover:bg-gray-50">
                                Annuler
                            </a>
                            <button type="submit" class="px-4 py-2 bg-blue-600 text-white rounded-md hover:bg-blue-700">
                                <i class="fas fa-save mr-2"></i>Enregistrer les modifications
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</body>
</html>