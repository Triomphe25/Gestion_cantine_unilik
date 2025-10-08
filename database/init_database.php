<?php
require_once '../includes/config.php';

try {
    // Connexion pour créer la base de données
    $pdo = new PDO("mysql:host=" . DB_HOST, DB_USER, DB_PASS);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // Création de la base de données
    $pdo->exec("CREATE DATABASE IF NOT EXISTS " . DB_NAME . " CHARACTER SET utf8 COLLATE utf8_general_ci");
    $pdo->exec("USE " . DB_NAME);
    
    // Table utilisateurs
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS utilisateurs (
            id INT PRIMARY KEY AUTO_INCREMENT,
            username VARCHAR(50) UNIQUE NOT NULL,
            nom VARCHAR(100) NOT NULL,
            prenom VARCHAR(100) NOT NULL,
            mot_de_passe VARCHAR(255) NOT NULL,
            role ENUM('admin', 'gestionnaire', 'caissier') DEFAULT 'caissier',
            statut ENUM('actif', 'inactif') DEFAULT 'actif',
            date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    // Table categories
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS categories (
            id INT PRIMARY KEY AUTO_INCREMENT,
            nom VARCHAR(100) NOT NULL,
            description TEXT,
            statut ENUM('actif', 'inactif') DEFAULT 'actif',
            date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    // Table fournisseurs
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS fournisseurs (
            id INT PRIMARY KEY AUTO_INCREMENT,
            nom VARCHAR(200) NOT NULL,
            contact VARCHAR(100),
            adresse TEXT,
            telephone VARCHAR(20),
            email VARCHAR(100),
            statut ENUM('actif', 'inactif') DEFAULT 'actif',
            date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    // Table produits
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS produits (
            id INT PRIMARY KEY AUTO_INCREMENT,
            reference VARCHAR(50) UNIQUE NOT NULL,
            nom VARCHAR(200) NOT NULL,
            description TEXT,
            code_barre VARCHAR(100),
            prix_achat DECIMAL(10,2) NOT NULL DEFAULT 0,
            prix_vente DECIMAL(10,2) NOT NULL DEFAULT 0,
            quantite INT NOT NULL DEFAULT 0,
            seuil_alerte INT DEFAULT 5,
            unite VARCHAR(20) DEFAULT 'pièce',
            categorie_id INT,
            fournisseur_id INT,
            statut ENUM('actif', 'inactif') DEFAULT 'actif',
            date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (categorie_id) REFERENCES categories(id),
            FOREIGN KEY (fournisseur_id) REFERENCES fournisseurs(id)
        )
    ");
    
    // Table clients
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS clients (
            id INT PRIMARY KEY AUTO_INCREMENT,
            nom VARCHAR(100) NOT NULL,
            prenom VARCHAR(100),
            telephone VARCHAR(20),
            email VARCHAR(100),
            adresse TEXT,
            statut ENUM('actif', 'inactif') DEFAULT 'actif',
            date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    
    // Table ventes
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ventes (
            id INT PRIMARY KEY AUTO_INCREMENT,
            reference VARCHAR(50) UNIQUE NOT NULL,
            date_vente TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            client_id INT NULL,
            utilisateur_id INT NOT NULL,
            total_ht DECIMAL(10,2) NOT NULL DEFAULT 0,
            total_tva DECIMAL(10,2) NOT NULL DEFAULT 0,
            total_ttc DECIMAL(10,2) NOT NULL DEFAULT 0,
            montant_regle DECIMAL(10,2) NOT NULL DEFAULT 0,
            montant_rendu DECIMAL(10,2) DEFAULT 0,
            mode_paiement ENUM('especes', 'carte', 'cheque', 'virement') DEFAULT 'especes',
            statut ENUM('en_cours', 'validee', 'annulee') DEFAULT 'validee',
            FOREIGN KEY (client_id) REFERENCES clients(id),
            FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
        )
    ");
    
    // Table details_ventes
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS details_ventes (
            id INT PRIMARY KEY AUTO_INCREMENT,
            vente_id INT NOT NULL,
            produit_id INT NOT NULL,
            quantite INT NOT NULL,
            prix_unitaire DECIMAL(10,2) NOT NULL,
            sous_total DECIMAL(10,2) NOT NULL,
            FOREIGN KEY (vente_id) REFERENCES ventes(id) ON DELETE CASCADE,
            FOREIGN KEY (produit_id) REFERENCES produits(id)
        )
    ");
    
    // Table achats
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS achats (
            id INT PRIMARY KEY AUTO_INCREMENT,
            reference VARCHAR(50) UNIQUE NOT NULL,
            fournisseur_id INT NOT NULL,
            date_achat TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            date_livraison DATE NULL,
            total DECIMAL(10,2) NOT NULL DEFAULT 0,
            statut ENUM('commande', 'livree', 'facturee', 'payee') DEFAULT 'commande',
            utilisateur_id INT NOT NULL,
            FOREIGN KEY (fournisseur_id) REFERENCES fournisseurs(id),
            FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
        )
    ");
    
    // Table details_achats
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS details_achats (
            id INT PRIMARY KEY AUTO_INCREMENT,
            achat_id INT NOT NULL,
            produit_id INT NOT NULL,
            quantite INT NOT NULL,
            prix_achat DECIMAL(10,2) NOT NULL,
            sous_total DECIMAL(10,2) NOT NULL,
            FOREIGN KEY (achat_id) REFERENCES achats(id) ON DELETE CASCADE,
            FOREIGN KEY (produit_id) REFERENCES produits(id)
        )
    ");
    
    // Table mouvements_stock
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS mouvements_stock (
            id INT PRIMARY KEY AUTO_INCREMENT,
            produit_id INT NOT NULL,
            type_mouvement ENUM('entree', 'sortie', 'inventaire', 'ajustement') NOT NULL,
            quantite INT NOT NULL,
            quantite_avant INT NOT NULL,
            quantite_apres INT NOT NULL,
            reference VARCHAR(100),
            motif VARCHAR(200),
            utilisateur_id INT NOT NULL,
            date_mouvement TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (produit_id) REFERENCES produits(id),
            FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
        )
    ");
    



    // -- Table pour les dettes clients
    $pdo->exec("
CREATE TABLE IF NOT EXISTS dettes_clients (
    id INT PRIMARY KEY AUTO_INCREMENT,
    client_id INT NOT NULL,
    vente_id INT NULL,
    montant_initial DECIMAL(10,2) NOT NULL,
    montant_restant DECIMAL(10,2) NOT NULL,
    date_creation TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    date_echeance DATE NULL,
    statut ENUM('en_cours', 'partiellement_paye', 'paye', 'en_retard') DEFAULT 'en_cours',
    notes TEXT,
    FOREIGN KEY (client_id) REFERENCES clients(id),
    FOREIGN KEY (vente_id) REFERENCES ventes(id)
);

-- Table pour les paiements des dettes
CREATE TABLE IF NOT EXISTS paiements_dettes (
    id INT PRIMARY KEY AUTO_INCREMENT,
    dette_id INT NOT NULL,
    montant DECIMAL(10,2) NOT NULL,
    mode_paiement ENUM('especes', 'carte', 'cheque', 'virement') DEFAULT 'especes',
    date_paiement TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    notes TEXT,
    utilisateur_id INT NOT NULL,
    FOREIGN KEY (dette_id) REFERENCES dettes_clients(id) ON DELETE CASCADE,
    FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
);
    ");


    // Table caisses
    // $pdo->exec("
    //     CREATE TABLE IF NOT EXISTS caisses (
    //         id INT PRIMARY KEY AUTO_INCREMENT,
    //         reference VARCHAR(50) UNIQUE NOT NULL,
    //         utilisateur_id INT NOT NULL,
    //         date_ouverture TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    //         fonds_initial DECIMAL(10,2) NOT NULL DEFAULT 0,
    //         date_fermeture TIMESTAMP NULL,
    //         fonds_final DECIMAL(10,2) DEFAULT 0,
    //         total_ventes DECIMAL(10,2) DEFAULT 0,
    //         total_especes DECIMAL(10,2) DEFAULT 0,
    //         total_cartes DECIMAL(10,2) DEFAULT 0,
    //         total_cheques DECIMAL(10,2) DEFAULT 0,
    //         ecart DECIMAL(10,2) DEFAULT 0,
    //         statut ENUM('ouverte', 'fermee') DEFAULT 'ouverte',
    //         FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id)
    //     )
    // ");
    
    // Insertion des données de base
    
    // Utilisateur admin par défaut
    $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
    $pdo->exec("
        INSERT IGNORE INTO utilisateurs (username, nom, prenom, mot_de_passe, role) 
        VALUES ('admin', 'Administrateur', 'Système', '$adminPassword', 'admin')
    ");
    
    // Catégories par défaut
    $pdo->exec("
        INSERT IGNORE INTO categories (nom, description) VALUES 
        ('Alimentation', 'Produits alimentaires'),
        ('Boissons', 'Boissons diverses'),
        ('Hygiène', 'Produits d\\'hygiène corporelle'),
        ('Entretien', 'Produits d\\'entretien ménager'),
        ('Divers', 'Autres produits')
    ");
    
    // Fournisseur par défaut
    $pdo->exec("
        INSERT IGNORE INTO fournisseurs (nom, contact, telephone, email) VALUES 
        ('Fournisseur Général', 'Service Commercial', '0123456789', 'contact@fournisseur.com')
    ");
    
    echo "Base de données initialisée avec succès !<br>";
    echo "Compte administrateur créé :<br>";
    echo "Username: admin<br>";
    echo "Password: admin123<br>";
    
} catch (PDOException $e) {
    echo "Erreur lors de l'initialisation : " . $e->getMessage();
}
?>