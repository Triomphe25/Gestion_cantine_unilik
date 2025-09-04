<?php
// Vérifier si les fonctions existent déjà avant de les déclarer

if (!function_exists('formatPrice')) {
    /**
     * Formate un prix avec le symbole euro
     * @param float $price Le prix à formater
     * @return string Le prix formaté
     */
    function formatPrice($price) {
        if ($price === null) {
            return '0,00 $';
        }
        return number_format($price, 2, ',', ' ') . ' $';
    }
}

if (!function_exists('formatDate')) {
    /**
     * Formate une date selon le format français
     * @param string $date La date à formater
     * @param string $format Le format de sortie
     * @return string La date formatée
     */
    function formatDate($date, $format = 'd/m/Y') {
        if (empty($date) || $date == '0000-00-00') {
            return 'N/A';
        }
        
        $timestamp = strtotime($date);
        if ($timestamp === false) {
            return $date;
        }
        
        return date($format, $timestamp);
    }
}

if (!function_exists('formatDateTime')) {
    /**
     * Formate une date et heure selon le format français
     * @param string $dateTime La date/heure à formater
     * @param string $format Le format de sortie
     * @return string La date/heure formatée
     */
    function formatDateTime($dateTime, $format = 'd/m/Y H:i') {
        if (empty($dateTime) || $dateTime == '0000-00-00 00:00:00') {
            return 'N/A';
        }
        
        $timestamp = strtotime($dateTime);
        if ($timestamp === false) {
            return $dateTime;
        }
        
        return date($format, $timestamp);
    }
}

if (!function_exists('sanitizeInput')) {
    /**
     * Nettoie une entrée utilisateur
     * @param string $input L'entrée à nettoyer
     * @return string L'entrée nettoyée
     */
    function sanitizeInput($input) {
        return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('generateReference')) {
    /**
     * Génère une référence unique
     * @param string $prefix Préfixe de la référence
     * @return string Référence générée
     */
    function generateReference($prefix = 'REF') {
        return $prefix . '-' . date('Ymd') . '-' . substr(uniqid(), -6);
    }
}

if (!function_exists('showAlert')) {
    /**
     * Affiche une alerte stylisée
     * @param string $message Le message à afficher
     * @param string $type Le type d'alerte (success, error, warning, info)
     * @return string Le code HTML de l'alerte
     */
    function showAlert($message, $type = 'info') {
        $class = 'alert alert-' . $type;
        $icon = '';
        
        switch ($type) {
            case 'success':
                $icon = 'fa-check-circle';
                break;
            case 'error':
                $class = 'alert alert-danger';
                $icon = 'fa-exclamation-circle';
                break;
            case 'warning':
                $icon = 'fa-exclamation-triangle';
                break;
            case 'info':
                $icon = 'fa-info-circle';
                break;
        }
        
        return '
            <div class="' . $class . ' alert-dismissible fade show" role="alert">
                <i class="fas ' . $icon . ' mr-2"></i>
                ' . htmlspecialchars($message) . '
                <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        ';
    }
}

if (!function_exists('calculateTVA')) {
    /**
     * Calcule la TVA à partir d'un montant HT
     * @param float $montantHT Montant hors taxes
     * @param float $tauxTVA Taux de TVA (défaut: 20%)
     * @return float Montant de la TVA
     */
    function calculateTVA($montantHT, $tauxTVA = 20) {
        return $montantHT * ($tauxTVA / 100);
    }
}

if (!function_exists('calculateTTC')) {
    /**
     * Calcule le montant TTC à partir d'un montant HT
     * @param float $montantHT Montant hors taxes
     * @param float $tauxTVA Taux de TVA (défaut: 20%)
     * @return float Montant TTC
     */
    function calculateTTC($montantHT, $tauxTVA = 20) {
        return $montantHT + calculateTVA($montantHT, $tauxTVA);
    }
}

if (!function_exists('getDBConnection')) {
    /**
     * Établit une connexion à la base de données
     * @return PDO|null L'objet PDO ou null en cas d'erreur
     */
    function getDBConnection() {
        static $db = null;
        
        if ($db === null) {
            try {
                $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8";
                $db = new PDO($dsn, DB_USER, DB_PASS);
                $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                error_log("Erreur de connexion DB: " . $e->getMessage());
                return null;
            }
        }
        
        return $db;
    }
}

if (!function_exists('fetchAll')) {
    /**
     * Exécute une requête SELECT et retourne tous les résultats
     * @param string $query La requête SQL
     * @param array $params Les paramètres de la requête
     * @return array Les résultats de la requête
     */
    function fetchAll($query, $params = []) {
        $db = getDBConnection();
        if (!$db) return [];
        
        try {
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            return $stmt->fetchAll();
        } catch (PDOException $e) {
            error_log("Erreur fetchAll: " . $e->getMessage() . " Query: " . $query);
            return [];
        }
    }
}

if (!function_exists('fetchOne')) {
    /**
     * Exécute une requête SELECT et retourne le premier résultat
     * @param string $query La requête SQL
     * @param array $params Les paramètres de la requête
     * @return array|null Le résultat ou null si non trouvé
     */
    function fetchOne($query, $params = []) {
        $db = getDBConnection();
        if (!$db) return null;
        
        try {
            $stmt = $db->prepare($query);
            $stmt->execute($params);
            return $stmt->fetch() ?: null;
        } catch (PDOException $e) {
            error_log("Erreur fetchOne: " . $e->getMessage() . " Query: " . $query);
            return null;
        }
    }
}

if (!function_exists('executeQuery')) {
    /**
     * Exécute une requête INSERT, UPDATE ou DELETE
     * @param string $query La requête SQL
     * @param array $params Les paramètres de la requête
     * @return bool True en cas de succès, false sinon
     */
    function executeQuery($query, $params = []) {
        $db = getDBConnection();
        if (!$db) return false;
        
        try {
            $stmt = $db->prepare($query);
            return $stmt->execute($params);
        } catch (PDOException $e) {
            error_log("Erreur executeQuery: " . $e->getMessage() . " Query: " . $query);
            return false;
        }
    }
}

if (!function_exists('getLastInsertId')) {
    /**
     * Retourne le dernier ID inséré
     * @return int|string Le dernier ID inséré
     */
    function getLastInsertId() {
        $db = getDBConnection();
        if (!$db) return 0;
        
        return $db->lastInsertId();
    }
}

if (!function_exists('isLoggedIn')) {
    /**
     * Vérifie si l'utilisateur est connecté
     * @return bool True si connecté, false sinon
     */
    function isLoggedIn() {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }
}

if (!function_exists('hasRole')) {
    /**
     * Vérifie si l'utilisateur a un rôle spécifique
     * @param string $role Le rôle à vérifier
     * @return bool True si l'utilisateur a le rôle, false sinon
     */
    function hasRole($role) {
        return isset($_SESSION['user_role']) && $_SESSION['user_role'] === $role;
    }
}

if (!function_exists('getCurrentUserId')) {
    /**
     * Retourne l'ID de l'utilisateur connecté
     * @return int|null L'ID de l'utilisateur ou null si non connecté
     */
    function getCurrentUserId() {
        return $_SESSION['user_id'] ?? null;
    }
}

if (!function_exists('getCurrentUserName')) {
    /**
     * Retourne le nom complet de l'utilisateur connecté
     * @return string Le nom complet ou 'Invité'
     */
    function getCurrentUserName() {
        if (isset($_SESSION['user_nom']) && isset($_SESSION['user_prenom'])) {
            return $_SESSION['user_prenom'] . ' ' . $_SESSION['user_nom'];
        }
        return 'Invité';
    }
}
?>