<?php
define('ROOT_PATH', dirname(__DIR__));
// Vérifier l'état de la session avant toute configuration
if (session_status() !== PHP_SESSION_ACTIVE) {
    // Configuration des sessions - Doit être fait avant session_start()
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', 0); // Mettre à 1 en production avec HTTPS
    
    // Démarrer la session après configuration
    session_start();
}

// Configuration de la base de données
define('DB_HOST', 'localhost');
define('DB_NAME', 'boutique_db');
define('DB_USER', 'root');
define('DB_PASS', '0804');

// Configuration de l'application
define('APP_NAME', 'Gestion de Boutique');
define('APP_VERSION', '1.0.0');

// Fuseau horaire
date_default_timezone_set('Europe/Paris');

// Configuration des erreurs
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Fonction utilitaire pour la connexion à la base de données
function getDBConnection() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8",
            DB_USER, 
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        return $pdo;
    } catch (PDOException $e) {
        die("Erreur de connexion à la base de données: " . $e->getMessage());
    }
}

// Fonction pour sécuriser les sorties
function sanitizeOutput($data) {
    return htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
}

// Fonction pour rediriger vers une page
function redirect($url) {
    header("Location: " . $url);
    exit();
}

// Vérifier si l'utilisateur est connecté (exemple)
function isUserLoggedIn() {
    return isset($_SESSION['user_id']);
}

// Gestion des