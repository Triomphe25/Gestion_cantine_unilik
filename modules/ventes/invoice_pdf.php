<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/database.php';
require_once '../../includes/functions.php';

requireLogin();

// Vérifier que l'ID de la vente est présent
if (!isset($_GET['id']) || empty($_GET['id'])) {
    die('ID de vente manquant');
}

$vente_id = intval($_GET['id']);

// Récupérer les informations de la vente
$vente = fetchOne("
    SELECT v.*, c.nom as client_nom, c.prenom as client_prenom, 
           c.adresse as client_adresse, c.telephone as client_telephone, c.email as client_email,
           u.nom as vendeur_nom, u.prenom as vendeur_prenom
    FROM ventes v 
    LEFT JOIN clients c ON v.client_id = c.id 
    LEFT JOIN utilisateurs u ON v.utilisateur_id = u.id
    WHERE v.id = ?
", [$vente_id]);

// Vérifier que la vente existe
if (!$vente) {
    die('Vente non trouvée');
}

// Récupérer les détails de la vente
$details = fetchAll("
    SELECT dv.*, p.nom as produit_nom, p.reference as produit_reference
    FROM details_ventes dv
    LEFT JOIN produits p ON dv.produit_id = p.id
    WHERE dv.vente_id = ?
    ORDER BY dv.id
", [$vente_id]);

// Générer le PDF directement sans TCPDF
generatePDFInvoice($vente, $details);

/**
 * Génère un PDF de facture sans bibliothèque externe
 */
function generatePDFInvoice($vente, $details) {
    // Créer le contenu HTML
    $html = generateInvoiceHTML($vente, $details);
    
    // Forcer le téléchargement comme PDF
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="facture-' . $vente['reference'] . '.pdf"');
    
    // Utiliser une commande système pour convertir HTML en PDF
    $pdf = convertHTMLToPDF($html);
    
    if ($pdf) {
        echo $pdf;
    } else {
        // Fallback: afficher en HTML si la conversion échoue
        header('Content-Type: text/html; charset=utf-8');
        echo $html;
    }
    exit;
}

/**
 * Convertit HTML en PDF en utilisant des outils système
 */
function convertHTMLToPDF($html) {
    // Nettoyer le HTML
    $html = preg_replace('/>\s+</', '><', $html);
    $html = str_replace(["\r", "\n"], '', $html);
    
    // Essayer différents outils de conversion
    $tools = [
        'wkhtmltopdf' => 'wkhtmltopdf --quiet - -',
        'weasyprint' => 'weasyprint - -',
        'htmldoc' => 'htmldoc --quiet --webpage -t pdf14 -',
    ];
    
    foreach ($tools as $tool => $command) {
        if (isCommandAvailable($tool)) {
            return convertWithCommand($html, $command);
        }
    }
    
    return false;
}

/**
 * Vérifie si une commande système est disponible
 */
function isCommandAvailable($command) {
    $test = strpos($command, ' ') !== false ? explode(' ', $command)[0] : $command;
    exec("which $test 2>/dev/null", $output, $returnCode);
    return $returnCode === 0;
}

/**
 * Convertit HTML en PDF using system command
 */
function convertWithCommand($html, $command) {
    $descriptorspec = [
        0 => ['pipe', 'r'], // stdin
        1 => ['pipe', 'w'], // stdout
        2 => ['pipe', 'w']  // stderr
    ];
    
    $process = proc_open($command, $descriptorspec, $pipes);
    
    if (is_resource($process)) {
        fwrite($pipes[0], $html);
        fclose($pipes[0]);
        
        $pdf = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        
        proc_close($process);
        
        return $pdf;
    }
    
    return false;
}

/**
 * Génère le HTML de la facture
 */
function generateInvoiceHTML($vente, $details) {
    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="fr">
    <head>
        <meta charset="UTF-8">
        <title>Facture <?= htmlspecialchars($vente['reference']) ?></title>
        <style>
            /* Reset CSS pour impression */
            * { margin: 0; padding: 0; box-sizing: border-box; }
            body { 
                font-family: 'DejaVu Sans', Arial, sans-serif; 
                font-size: 12px; 
                line-height: 1.4;
                color: #000;
                margin: 0;
                padding: 15mm;
            }
            
            /* Styles spécifiques pour PDF */
            .invoice-container { 
                max-width: 180mm; 
                margin: 0 auto; 
            }
            
            .header { 
                border-bottom: 1px solid #333; 
                margin-bottom: 15px; 
                padding-bottom: 10px; 
            }
            
            .company-info { 
                font-size: 10px; 
                color: #666; 
                margin-bottom: 5px;
            }
            
            .invoice-title { 
                font-size: 16px; 
                font-weight: bold; 
                text-align: center; 
                margin: 10px 0; 
                text-transform: uppercase;
            }
            
            .client-info { 
                background-color: #f9f9f9; 
                padding: 10px; 
                border: 1px solid #ddd;
                margin-bottom: 15px; 
                font-size: 11px;
            }
            
            table { 
                width: 100%; 
                border-collapse: collapse; 
                margin: 10px 0; 
                font-size: 11px;
            }
            
            th, td { 
                padding: 6px; 
                text-align: left; 
                border: 1px solid #ddd; 
            }
            
            th { 
                background-color: #333; 
                color: white; 
                font-weight: bold;
                font-size: 10px;
            }
            
            .total-row { 
                font-weight: bold; 
                background-color: #f0f0f0; 
            }
            
            .text-right { 
                text-align: right; 
            }
            
            .text-center { 
                text-align: center; 
            }
            
            .text-left { 
                text-align: left; 
            }
            
            .footer { 
                margin-top: 20px; 
                padding-top: 10px; 
                border-top: 1px solid #ddd; 
                font-size: 9px; 
                color: #666; 
                text-align: center; 
            }
            
            .page-break {
                page-break-before: always;
            }
            
            /* Styles pour l'en-tête */
            .logo { 
                float: left; 
                width: 50mm; 
                margin-right: 10mm; 
            }
            
            .invoice-info { 
                float: right; 
                text-align: right; 
                width: 60mm; 
            }
            
            .clear { 
                clear: both; 
            }
            
            /* Responsive pour PDF */
            @media print {
                body { 
                    margin: 0; 
                    padding: 15mm; 
                }
                .no-print { 
                    display: none; 
                }
                .invoice-container { 
                    width: 100%; 
                    max-width: none; 
                }
            }
        </style>
    </head>
    <body>
        <div class="invoice-container">
            <!-- En-tête -->
            <div class="header">
                <div class="logo">
                    <h1 style="font-size: 14px; margin-bottom: 5px;">GESTION CANTINE UNILUK</h1>
                    <div class="company-info">
                        123 Rue du Commerce<br>
                        75000 Paris<br>
                        Tél: +33 1 23 45 67 89<br>
                        Email: contact@boutique.fr<br>
                        SIRET: 123 456 789 00012
                    </div>
                </div>
                
                <div class="invoice-info">
                    <h2 style="font-size: 14px; margin-bottom: 5px;">FACTURE</h2>
                    <div style="font-size: 11px;">
                        <strong>N°: <?= htmlspecialchars($vente['reference']) ?></strong><br>
                        Date: <?= formatDate($vente['date_vente']) ?><br>
                        Réf. Client: <?= $vente['client_id'] ? 'CLT' . str_pad($vente['client_id'], 5, '0', STR_PAD_LEFT) : 'ANONYME' ?>
                    </div>
                </div>
                <div class="clear"></div>
            </div>

            <!-- Informations client -->
            <div class="client-info">
                <table style="border: none; margin: 0;">
                    <tr>
                        <td style="border: none; padding: 0; width: 50%;">
                            <strong>CLIENT</strong><br>
                            <?php if ($vente['client_id']): ?>
                                <strong><?= htmlspecialchars($vente['client_nom'] . ' ' . $vente['client_prenom']) ?></strong><br>
                                <?php if ($vente['client_adresse']): ?>
                                    <?= htmlspecialchars($vente['client_adresse']) ?><br>
                                <?php endif; ?>
                                Tél: <?= htmlspecialchars($vente['client_telephone']) ?><br>
                                Email: <?= htmlspecialchars($vente['client_email']) ?>
                            <?php else: ?>
                                <strong>CLIENT ANONYME</strong>
                            <?php endif; ?>
                        </td>
                        <td style="border: none; padding: 0; text-align: right;">
                            <strong>INFORMATIONS PAIEMENT</strong><br>
                            Mode: <?= getModePaiementText($vente['mode_paiement']) ?><br>
                            Statut: <?= getStatutText($vente['statut']) ?><br>
                            Vendeur: <?= htmlspecialchars($vente['vendeur_nom'] . ' ' . $vente['vendeur_prenom']) ?><br>
                            Date: <?= date('d/m/Y H:i', strtotime($vente['date_vente'])) ?>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Détails de la facture -->
            <h3 style="font-size: 12px; margin: 15px 0 10px 0;">DÉTAILS DE LA FACTURE</h3>
            <table>
                <tr>
                    <th width="35%">Produit</th>
                    <th width="15%">Référence</th>
                    <th width="10%">Qté</th>
                    <th width="20%">Prix unitaire</th>
                    <th width="20%">Total</th>
                </tr>
                <?php foreach ($details as $detail): ?>
                <tr>
                    <td><?= htmlspecialchars($detail['produit_nom']) ?></td>
                    <td><?= htmlspecialchars($detail['produit_reference']) ?></td>
                    <td class="text-center"><?= $detail['quantite'] ?></td>
                    <td class="text-right"><?= formatPrice($detail['prix_unitaire']) ?></td>
                    <td class="text-right"><?= formatPrice($detail['sous_total']) ?></td>
                </tr>
                <?php endforeach; ?>
                
                <!-- Totaux -->
                <tr class="total-row">
                    <td colspan="4" class="text-right">Sous-total HT:</td>
                    <td class="text-right"><?= formatPrice($vente['total_ht']) ?></td>
                </tr>
                <tr class="total-row">
                    <td colspan="4" class="text-right">TVA (20%):</td>
                    <td class="text-right"><?= formatPrice($vente['total_tva']) ?></td>
                </tr>
                <tr class="total-row">
                    <td colspan="4" class="text-right"><strong>TOTAL TTC:</strong></td>
                    <td class="text-right"><strong><?= formatPrice($vente['total_ttc']) ?></strong></td>
                </tr>
                <tr class="total-row">
                    <td colspan="4" class="text-right">Montant réglé:</td>
                    <td class="text-right"><?= formatPrice($vente['montant_regle']) ?></td>
                </tr>
                <?php if ($vente['montant_rendu'] > 0): ?>
                <tr class="total-row">
                    <td colspan="4" class="text-right">Monnaie rendue:</td>
                    <td class="text-right"><?= formatPrice($vente['montant_rendu']) ?></td>
                </tr>
                <?php endif; ?>
            </table>

            <!-- Mentions légales -->
            <div class="footer">
                <p>Facture générée le <?= date('d/m/Y à H:i') ?> | GESTION CANTINE UNILUK v1.0</p>
                <p>Cette facture est établie en conformité avec les articles 289 et 290 du CGI</p>
                <p>TVA non applicable, article 293 B du CGI</p>
            </div>
        </div>
    </body>
    </html>
    <?php
    return ob_get_clean();
}

// Fonctions utilitaires
function getModePaiementText($mode) {
    $modes = [
        'especes' => 'Espèces',
        'carte' => 'Carte bancaire',
        'cheque' => 'Chèque',
        'virement' => 'Virement'
    ];
    return $modes[$mode] ?? $mode;
}

function getStatutText($statut) {
    $statuts = [
        'en_cours' => 'En cours',
        'validee' => 'Validée',
        'annulee' => 'Annulée'
    ];
    return $statuts[$statut] ?? $statut;
}

function formatPrice($price) {
    return number_format($price, 2, ',', ' ') . ' €';
}

function formatDate($date) {
    return date('d/m/Y', strtotime($date));
}
?>