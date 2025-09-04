<?php
// Vérifier si l'utilisateur est connecté
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit();
}

// Récupérer les informations de l'utilisateur
$user = getCurrentUser();
?>
<!-- Sidebar -->
<nav class="w-64 bg-gray-800 text-white">
    <div class="p-4">
        <h1 class="text-xl font-bold">GESTION CANTINE UNILUK</h1>
        <p class="text-sm text-gray-300"><?= htmlspecialchars($user['prenom'] . ' ' . $user['nom']) ?></p>
    </div>
    <ul class="mt-4">
        <li><a href="../../index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-tachometer-alt mr-2"></i>Dashboard</a></li>
        <li><a href="../modules/produits/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-box mr-2"></i>Produits</a></li>
        <li><a href="../modules/ventes/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-cash-register mr-2"></i>Ventes</a></li>
        <li><a href="../modules/stock/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-warehouse mr-2"></i>Stock</a></li>
        <li><a href="../modules/achats/index.php" class="block px-4 py-2 hover:bg-gray-700"><i class="fas fa-shopping-cart mr-2"></i>Achats</a></li>
        
        <!-- Menu Rapports avec sous-menu -->
        <li class="relative">
            <a href="../modules/rapports/index.php" class="block px-4 py-2 hover:bg-gray-700 bg-gray-700">
                <i class="fas fa-chart-bar mr-2"></i>Rapports
                <i class="fas fa-chevron-down ml-2 text-xs"></i>
            </a>
            <!-- Sous-menu des rapports -->
            <ul class="ml-4 mt-1 space-y-1">
                <li><a href="../modules/rapports/fiche_stock.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                    <i class="fas fa-file-alt mr-2"></i>Fiche Stock CMP
                </a></li>
                <li><a href="../modules/rapports/ventes_journalieres.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                    <i class="fas fa-calendar-day mr-2"></i>Ventes Journalières
                </a></li>
                <!-- <li><a href="../modules/stock/bon_entree.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                    <i class="fas fa-sign-in-alt mr-2"></i>Bon d'Entrée
                </a></li>
                <li><a href="../modules/stock/bon_sortie.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                    <i class="fas fa-sign-out-alt mr-2"></i>Bon de Sortie
                </a></li> -->
                <li><a href="../modules/rapports/index.php" class="block px-4 py-2 hover:bg-gray-700 text-sm">
                    <i class="fas fa-chart-pie mr-2"></i>Rapports Généraux
                </a></li>
            </ul>
        </li>
        
        <li><a href="../../logout.php" class="block px-4 py-2 hover:bg-gray-700 text-red-300">
            <i class="fas fa-sign-out-alt mr-2"></i>Déconnexion
        </a></li>
    </ul>
</nav>