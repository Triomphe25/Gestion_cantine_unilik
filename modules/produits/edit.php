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
    <style>
        :root {
            --primary: #4f46e5;
            --primary-light: #6366f1;
            --primary-dark: #4338ca;
        }
        
        .sidebar {
            width: 260px;
            background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            transition: all 0.3s ease;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
            z-index: 100;
        }
        
        .sidebar.collapsed {
            width: 70px;
        }
        
        .sidebar.collapsed .sidebar-text {
            display: none;
        }
        
        .sidebar-header {
            padding: 1.5rem 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-menu li a {
            display: flex;
            align-items: center;
            padding: 0.75rem 1rem;
            color: rgba(255, 255, 255, 0.8);
            transition: all 0.2s ease;
            border-radius: 0.375rem;
            margin: 0.25rem 0.75rem;
        }
        
        .sidebar-menu li a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
        }
        
        .sidebar-menu li a.active {
            background-color: rgba(255, 255, 255, 0.15);
            color: white;
        }
        
        .sidebar-menu li a i {
            width: 20px;
            text-align: center;
            margin-right: 0.75rem;
        }
        
        .card {
            background-color: white;
            border-radius: 0.75rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .mobile-menu-btn {
            display: none;
            background: none;
            border: none;
            color: #4b5563;
            font-size: 1.25rem;
            cursor: pointer;
            padding: 0.5rem;
            border-radius: 0.375rem;
        }
        
        @media (max-width: 1024px) {
            .sidebar {
                position: fixed;
                height: 100%;
                transform: translateX(-100%);
                z-index: 40;
            }
            
            .sidebar.mobile-open {
                transform: translateX(0);
            }
            
            .mobile-menu-btn {
                display: block;
            }
            
            .overlay {
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background-color: rgba(0, 0, 0, 0.5);
                z-index: 30;
                display: none;
            }
            
            .overlay.active {
                display: block;
            }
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
            
            .main-content {
                padding: 1rem;
            }
            
            .header-content {
                flex-direction: column;
                align-items: flex-start;
                gap: 1rem;
            }
        }
        
        @media (max-width: 480px) {
            .card-body {
                padding: 1rem;
            }
            
            .form-section {
                padding: 1rem;
            }
        }
    </style>
</head>
<body class="bg-gray-50">
    <div class="flex min-h-screen">
        <!-- Overlay pour mobile -->
        <div class="overlay" id="overlay"></div>
        
        <!-- Sidebar -->
        <nav class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="flex items-center">
                    <div class="w-8 h-8 bg-white rounded-md flex items-center justify-center mr-3">
                        <i class="fas fa-store text-indigo-600"></i>
                    </div>
                    <h2 class="text-lg font-bold sidebar-text">CANTINE UNILUK</h2>
                </div>
            </div>
            <ul class="sidebar-menu mt-4">
                <li><a href="../../index.php"><i class="fas fa-tachometer-alt"></i> <span class="sidebar-text">Dashboard</span></a></li>
                <li><a href="index.php" class="active"><i class="fas fa-box"></i> <span class="sidebar-text">Produits</span></a></li>
                <li><a href="../ventes/index.php"><i class="fas fa-cash-register"></i> <span class="sidebar-text">Ventes</span></a></li>
                <li><a href="../stock/index.php"><i class="fas fa-warehouse"></i> <span class="sidebar-text">Stock</span></a></li>
                <li><a href="../achats/index.php"><i class="fas fa-shopping-cart"></i> <span class="sidebar-text">Achats</span></a></li>
                <li><a href="../rapports/index.php"><i class="fas fa-chart-bar"></i> <span class="sidebar-text">Rapports</span></a></li>
                <li class="mt-8"><a href="../../logout.php" class="text-red-300 hover:text-red-200"><i class="fas fa-sign-out-alt"></i> <span class="sidebar-text">Déconnexion</span></a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="flex-1 min-w-0">
            <!-- Header -->
            <header class="bg-white shadow-sm border-b">
                <div class="px-4 sm:px-6 lg:px-8">
                    <div class="header-content flex flex-col sm:flex-row justify-between items-start sm:items-center py-4 gap-4">
                        <div class="flex items-center">
                            <button class="mobile-menu-btn mr-4" id="mobileMenuBtn">
                                <i class="fas fa-bars"></i>
                            </button>
                            <div>
                                <a href="show.php?id=<?= $produit_id ?>" class="text-blue-600 hover:text-blue-800 mb-2 inline-block text-sm">
                                    <i class="fas fa-arrow-left mr-1"></i> Retour aux détails
                                </a>
                                <h1 class="text-2xl font-bold text-gray-900">Modifier le Produit</h1>
                                <p class="text-gray-600 mt-1">Mettre à jour les informations du produit</p>
                            </div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="main-content p-4 sm:p-6 lg:p-8">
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

                <div class="card">
                    <form method="POST">
                        <div class="px-4 sm:px-6 py-4 border-b bg-gray-50">
                            <h3 class="text-lg font-semibold">Informations du Produit</h3>
                        </div>
                        <div class="form-section p-4 sm:p-6">
                            <div class="form-grid grid grid-cols-1 lg:grid-cols-2 gap-6">
                                <!-- Colonne gauche -->
                                <div class="space-y-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Nom *</label>
                                        <input type="text" name="nom" value="<?= htmlspecialchars($nom) ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['nom']) ? 'border-red-500' : '' ?>"
                                               placeholder="Nom du produit">
                                        <?php if (isset($errors['nom'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= $errors['nom'] ?></p>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Référence *</label>
                                        <input type="text" name="reference" value="<?= htmlspecialchars($reference) ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['reference']) ? 'border-red-500' : '' ?>"
                                               placeholder="Référence unique">
                                        <?php if (isset($errors['reference'])): ?>
                                            <p class="mt-1 text-sm text-red-600"><?= $errors['reference'] ?></p>
                                        <?php endif; ?>
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Code-barres</label>
                                        <input type="text" name="code_barre" value="<?= htmlspecialchars($code_barre) ?>" 
                                               class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors"
                                               placeholder="Code-barres (optionnel)">
                                    </div>

                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-2">Description</label>
                                        <textarea name="description" rows="4" 
                                                  class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors"
                                                  placeholder="Description du produit"><?= htmlspecialchars($description) ?></textarea>
                                    </div>
                                </div>

                                <!-- Colonne droite -->
                                <div class="space-y-4">
                                    <div class="input-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Catégorie</label>
                                            <select name="categorie_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors">
                                                <option value="">Sélectionner une catégorie</option>
                                                <?php foreach ($categories as $categorie): ?>
                                                    <option value="<?= $categorie['id'] ?>" <?= $categorie_id == $categorie['id'] ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($categorie['nom']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Fournisseur</label>
                                            <select name="fournisseur_id" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors">
                                                <option value="">Sélectionner un fournisseur</option>
                                                <?php foreach ($fournisseurs as $fournisseur): ?>
                                                    <option value="<?= $fournisseur['id'] ?>" <?= $fournisseur_id == $fournisseur['id'] ? 'selected' : '' ?>>
                                                        <?= htmlspecialchars($fournisseur['nom']) ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="input-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Prix d'achat *</label>
                                            <div class="relative">
                                                <input type="number" name="prix_achat" step="0.01" min="0" value="<?= $prix_achat ?>" 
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
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Prix de vente *</label>
                                            <div class="relative">
                                                <input type="number" name="prix_vente" step="0.01" min="0" value="<?= $prix_vente ?>" 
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

                                    <div class="input-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Quantité *</label>
                                            <input type="number" name="quantite" step="0.01" min="0" value="<?= $quantite ?>" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['quantite']) ? 'border-red-500' : '' ?>"
                                                   placeholder="0">
                                            <?php if (isset($errors['quantite'])): ?>
                                                <p class="mt-1 text-sm text-red-600"><?= $errors['quantite'] ?></p>
                                            <?php endif; ?>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Seuil d'alerte *</label>
                                            <input type="number" name="seuil_alerte" step="0.01" min="0" value="<?= $seuil_alerte ?>" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['seuil_alerte']) ? 'border-red-500' : '' ?>"
                                                   placeholder="0">
                                            <?php if (isset($errors['seuil_alerte'])): ?>
                                                <p class="mt-1 text-sm text-red-600"><?= $errors['seuil_alerte'] ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="input-grid grid grid-cols-1 sm:grid-cols-2 gap-4">
                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Unité *</label>
                                            <input type="text" name="unite" value="<?= htmlspecialchars($unite) ?>" 
                                                   class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors <?= isset($errors['unite']) ? 'border-red-500' : '' ?>"
                                                   placeholder="kg, L, pièce...">
                                            <?php if (isset($errors['unite'])): ?>
                                                <p class="mt-1 text-sm text-red-600"><?= $errors['unite'] ?></p>
                                            <?php endif; ?>
                                        </div>

                                        <div>
                                            <label class="block text-sm font-medium text-gray-700 mb-2">Statut *</label>
                                            <select name="statut" class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent transition-colors">
                                                <option value="actif" <?= $statut === 'actif' ? 'selected' : '' ?>>Actif</option>
                                                <option value="inactif" <?= $statut === 'inactif' ? 'selected' : '' ?>>Inactif</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="flex form-actions justify-end space-x-3 pt-6 mt-6 border-t">
                                <a href="show.php?id=<?= $produit_id ?>" 
                                   class="flex items-center justify-center px-6 py-2 border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50 transition-colors">
                                    <i class="fas fa-times mr-2"></i>
                                    Annuler
                                </a>
                                <button type="submit" 
                                        class="flex items-center justify-center px-6 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors">
                                    <i class="fas fa-save mr-2"></i>
                                    Enregistrer les modifications
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Gestion du menu mobile
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.getElementById('sidebar');
            const mobileMenuBtn = document.getElementById('mobileMenuBtn');
            const overlay = document.getElementById('overlay');
            
            mobileMenuBtn.addEventListener('click', function() {
                sidebar.classList.toggle('mobile-open');
                overlay.classList.toggle('active');
            });
            
            overlay.addEventListener('click', function() {
                sidebar.classList.remove('mobile-open');
                overlay.classList.remove('active');
            });
            
            // Fermer le menu en redimensionnant
            window.addEventListener('resize', function() {
                if (window.innerWidth >= 1024) {
                    sidebar.classList.remove('mobile-open');
                    overlay.classList.remove('active');
                }
            });

            // Calcul automatique de la marge
            const prixAchat = document.querySelector('input[name="prix_achat"]');
            const prixVente = document.querySelector('input[name="prix_vente"]');
            
            function calculerMarge() {
                const achat = parseFloat(prixAchat.value) || 0;
                const vente = parseFloat(prixVente.value) || 0;
                
                if (achat > 0 && vente > 0) {
                    const marge = vente - achat;
                    const margePourcentage = (marge / achat) * 100;
                    
                    // Vous pouvez afficher ces valeurs quelque part si nécessaire
                    console.log(`Marge: ${marge.toFixed(2)}€ (${margePourcentage.toFixed(2)}%)`);
                }
            }
            
            prixAchat.addEventListener('input', calculerMarge);
            prixVente.addEventListener('input', calculerMarge);
        });
    </script>
</body>
</html>