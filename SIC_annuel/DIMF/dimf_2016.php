<?php
// DIMF_2016.php - État d'affectation du résultat
// Déclaration SICS-BCEAO

session_start();

// Configuration BDD
$host = 'localhost';
$dbname = 'mandigo';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die("Erreur de connexion : " . $e->getMessage());
}

// Récupération des paramètres
$exercice = isset($_GET['exercice']) ? (int)$_GET['exercice'] : date('Y');
$trimestre = isset($_GET['trimestre']) ? (int)$_GET['trimestre'] : 4;
$mois = isset($_GET['mois']) ? (int)$_GET['mois'] : 12;
$date_fin_periode = $exercice . '-' . str_pad($mois, 2, '0', STR_PAD_LEFT) . '-01';
$date_fin_periode = date('Y-m-t', strtotime($date_fin_periode));
$date_debut_exercice = $exercice . '-01-01';
$date_fin_exercice = $exercice . '-12-31';

// Traitement du formulaire
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        // Création de la table si elle n'existe pas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS affectation_resultat (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                type_affectation VARCHAR(50) NOT NULL,
                montant DECIMAL(15,2) DEFAULT 0,
                description TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_exercice_type (exercice, type_affectation)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        if ($_POST['action'] == 'save') {
            // Supprimer les anciennes données pour l'exercice
            $stmtDel = $pdo->prepare("DELETE FROM affectation_resultat WHERE exercice = :exercice");
            $stmtDel->execute([':exercice' => $exercice]);
            
            // Insérer les nouvelles données
            $stmtIns = $pdo->prepare("
                INSERT INTO affectation_resultat (exercice, type_affectation, montant, description)
                VALUES (:exercice, :type_affectation, :montant, :description)
            ");
            
            // Résultat à affecter
            $resultat = (float)($_POST['resultat'] ?? 0);
            $report_anterieur = (float)($_POST['report_anterieur'] ?? 0);
            
            $stmtIns->execute([
                ':exercice' => $exercice,
                ':type_affectation' => 'RESULTAT_A_AFFECTER',
                ':montant' => $resultat,
                ':description' => 'Résultat de l\'exercice'
            ]);
            
            $stmtIns->execute([
                ':exercice' => $exercice,
                ':type_affectation' => 'REPORT_ANTERIEUR',
                ':montant' => $report_anterieur,
                ':description' => 'Report à nouveau antérieur'
            ]);
            
            // Affectations
            $affectations = [
                'RESERVE_GENERALE' => 'Réserve générale',
                'RESERVE_FACULTATIVE' => 'Réserve facultative',
                'AUTRES_RESERVES' => 'Autres réserves',
                'REPORT_NOUVEAU' => 'Report à nouveau bénéficiaire',
                'AUTRES_AFFECTATIONS' => 'Autres affectations'
            ];
            
            foreach ($affectations as $code => $libelle) {
                $montant = (float)($_POST[strtolower($code)] ?? 0);
                if ($montant > 0 || $code == 'REPORT_NOUVEAU') {
                    $stmtIns->execute([
                        ':exercice' => $exercice,
                        ':type_affectation' => $code,
                        ':montant' => $montant,
                        ':description' => $libelle
                    ]);
                }
            }
            
            // Affectations déficitaires
            $prelevement_reserves = (float)($_POST['prelevement_reserves'] ?? 0);
            $report_deficitaire = (float)($_POST['report_deficitaire'] ?? 0);
            
            if ($prelevement_reserves > 0) {
                $stmtIns->execute([
                    ':exercice' => $exercice,
                    ':type_affectation' => 'PRELEVEMENT_RESERVES',
                    ':montant' => $prelevement_reserves,
                    ':description' => 'Prélèvement sur les réserves'
                ]);
            }
            
            if ($report_deficitaire > 0) {
                $stmtIns->execute([
                    ':exercice' => $exercice,
                    ':type_affectation' => 'REPORT_DEFICITAIRE',
                    ':montant' => $report_deficitaire,
                    ':description' => 'Report à nouveau déficitaire'
                ]);
            }
            
            $message = "Affectation du résultat enregistrée avec succès !";
            $message_type = "success";
        }
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
        $message_type = "error";
    }
}

// ============================================================
// RÉCUPÉRATION DES DONNÉES COMPTABLES
// ============================================================

// Calcul du résultat de l'exercice
$resultat_exercice = 0;
try {
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN pc.classe_compte = '7' THEN e.montant_credit - e.montant_debit ELSE 0 END), 0) as produits,
            COALESCE(SUM(CASE WHEN pc.classe_compte = '6' THEN e.montant_debit - e.montant_credit ELSE 0 END), 0) as charges
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte IN ('6', '7')
          AND e.date_ecriture BETWEEN :date_debut AND :date_fin
    ");
    $stmt->execute([
        ':date_debut' => $date_debut_exercice,
        ':date_fin' => $date_fin_periode
    ]);
    $result = $stmt->fetch();
    $resultat_exercice = $result['produits'] - $result['charges'];
} catch (PDOException $e) {
    $resultat_exercice = 0;
}

// Récupération du report à nouveau antérieur
$report_anterieur = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as solde
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '11%'
          AND e.date_ecriture < :date_debut
    ");
    $stmt->execute([':date_debut' => $date_debut_exercice]);
    $result = $stmt->fetch();
    $report_anterieur = $result['solde'];
} catch (PDOException $e) {
    $report_anterieur = 0;
}

// Récupération des données existantes
$affectations_data = [];
try {
    $stmt = $pdo->prepare("
        SELECT * FROM affectation_resultat 
        WHERE exercice = :exercice
    ");
    $stmt->execute([':exercice' => $exercice]);
    $results = $stmt->fetchAll();
    
    foreach ($results as $row) {
        $affectations_data[$row['type_affectation']] = $row['montant'];
    }
} catch (PDOException $e) {
    $affectations_data = [];
}

// Récupération de la réserve générale existante
$reserve_generale = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as solde
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '106%'
          AND e.date_ecriture <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $reserve_generale = $result['solde'];
} catch (PDOException $e) {
    $reserve_generale = 0;
}

// Valeurs par défaut
$default_values = [
    'resultat' => $resultat_exercice,
    'report_anterieur' => $report_anterieur,
    'reserve_generale' => $affectations_data['RESERVE_GENERALE'] ?? 0,
    'reserve_facultative' => $affectations_data['RESERVE_FACULTATIVE'] ?? 0,
    'autres_reserves' => $affectations_data['AUTRES_RESERVES'] ?? 0,
    'report_nouveau' => $affectations_data['REPORT_NOUVEAU'] ?? 0,
    'autres_affectations' => $affectations_data['AUTRES_AFFECTATIONS'] ?? 0,
    'prelevement_reserves' => $affectations_data['PRELEVEMENT_RESERVES'] ?? 0,
    'report_deficitaire' => $affectations_data['REPORT_DEFICITAIRE'] ?? 0
];

// Calcul du résultat à affecter
$resultat_a_affecter = $default_values['resultat'] + $default_values['report_anterieur'];

// Calcul du total des affectations
$total_affectations = $default_values['reserve_generale'] + $default_values['reserve_facultative'] 
                    + $default_values['autres_reserves'] + $default_values['report_nouveau'] 
                    + $default_values['autres_affectations'];

// Vérification de l'équilibre
$difference = $resultat_a_affecter - $total_affectations;
$equilibre_ok = ($difference == 0);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DIMF_2016 - État d'affectation du résultat</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f0f2f5;
            padding: 20px;
        }
        
        .container {
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .header {
            background: linear-gradient(135deg, #1a3a5c, #0d2137);
            color: white;
            padding: 25px 30px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        
        .header h1 {
            font-size: 1.8rem;
            margin-bottom: 8px;
        }
        
        .header .subtitle {
            opacity: 0.9;
            font-size: 0.95rem;
        }
        
        .badge {
            display: inline-block;
            background: #ffc107;
            color: #1a3a5c;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            margin-top: 10px;
        }
        
        .filters {
            background: white;
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            display: flex;
            gap: 15px;
            align-items: flex-end;
            flex-wrap: wrap;
        }
        
        .filter-group {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .filter-group label {
            font-size: 0.8rem;
            font-weight: 600;
            color: #555;
        }
        
        .filter-group select, .filter-group input {
            padding: 8px 15px;
            border: 1px solid #ddd;
            border-radius: 8px;
            font-size: 0.9rem;
        }
        
        .btn {
            padding: 8px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: #1a3a5c;
            color: white;
        }
        
        .btn-primary:hover {
            background: #0d2137;
        }
        
        .btn-success {
            background: #2e7d32;
            color: white;
        }
        
        .btn-success:hover {
            background: #1b5e20;
        }
        
        .section-card {
            background: white;
            border-radius: 12px;
            margin-bottom: 25px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        .section-title {
            padding: 15px 20px;
            background: #f8f9fa;
            border-bottom: 2px solid #1a3a5c;
            font-size: 1.1rem;
            font-weight: bold;
            color: #1a3a5c;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }
        
        th {
            background: #f8f9fa;
            font-weight: 600;
            color: #555;
            font-size: 0.85rem;
        }
        
        .text-right {
            text-align: right;
        }
        
        .text-center {
            text-align: center;
        }
        
        .total-row {
            background: #e8f5e9;
            font-weight: bold;
        }
        
        .warning-row {
            background: #fff3e0;
        }
        
        .footer {
            text-align: center;
            padding: 20px;
            color: #777;
            font-size: 0.8rem;
        }
        
        .info-box {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
            padding: 15px;
            margin: 15px;
            border-radius: 8px;
            font-size: 0.9rem;
        }
        
        .alert {
            padding: 15px;
            border-radius: 8px;
            margin: 0 15px 15px 15px;
        }
        
        .alert-success {
            background: #e8f5e9;
            color: #2e7d32;
            border-left: 4px solid #2e7d32;
        }
        
        .alert-error {
            background: #ffebee;
            color: #c62828;
            border-left: 4px solid #c62828;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 5px;
            color: #555;
            font-size: 0.85rem;
        }
        
        .form-group input {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.9rem;
            text-align: right;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .calculated-value {
            background: #e8f5e9;
            font-weight: bold;
        }
        
        .equilibre-ok {
            color: #2e7d32;
        }
        
        .equilibre-ko {
            color: #c62828;
        }
        
        @media (max-width: 768px) {
            .filters {
                flex-direction: column;
                align-items: stretch;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>DIMF_2016 - ÉTAT D'AFFECTATION DU RÉSULTAT</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">SICS-BCEAO - Affectation des résultats</div>
    </div>
    
    <div class="filters">
        <div class="filter-group">
            <label>Exercice</label>
            <select name="exercice" id="exercice">
                <?php for($y = 2020; $y <= date('Y')+1; $y++): ?>
                    <option value="<?= $y ?>" <?= $y == $exercice ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="filter-group">
            <label>Trimestre</label>
            <select name="trimestre" id="trimestre">
                <option value="1" <?= $trimestre == 1 ? 'selected' : '' ?>>1er Trimestre</option>
                <option value="2" <?= $trimestre == 2 ? 'selected' : '' ?>>2ème Trimestre</option>
                <option value="3" <?= $trimestre == 3 ? 'selected' : '' ?>>3ème Trimestre</option>
                <option value="4" <?= $trimestre == 4 ? 'selected' : '' ?>>4ème Trimestre</option>
            </select>
        </div>
        <div class="filter-group">
            <label>Mois</label>
            <select name="mois" id="mois">
                <?php for($m = 1; $m <= 12; $m++): ?>
                    <option value="<?= $m ?>" <?= $m == $mois ? 'selected' : '' ?>>
                        <?= str_pad($m, 2, '0', STR_PAD_LEFT) ?> - <?= date('F', mktime(0,0,0,$m,1)) ?>
                    </option>
                <?php endfor; ?>
            </select>
        </div>
        <div class="filter-group">
            <button class="btn btn-primary" onclick="appliquerFiltres()">Appliquer</button>
        </div>
        <div class="filter-group">
            <button class="btn" onclick="exporterPDF()" style="background:#f5f5f5;">📄 Exporter PDF</button>
        </div>
    </div>
    
    <?php if($message): ?>
        <div class="alert alert-<?= $message_type ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>
    
    <div class="info-box">
        <strong>ⓘ Note :</strong> Conformément à la réglementation, les SFD doivent affecter au minimum 15% du bénéfice à la réserve générale.
        <br>Réserve générale actuelle : <strong><?= number_format($reserve_generale, 0, ',', ' ') ?> FCFA</strong>
    </div>
    
    <form method="post" action="">
        <input type="hidden" name="action" value="save">
        
        <!-- Détermination du résultat à affecter -->
        <div class="section-card">
            <div class="section-title">📊 DÉTERMINATION DU RÉSULTAT À AFFECTER</div>
            <div style="padding: 20px;">
                <table>
                    <tbody>
                        <tr>
                            <td style="width: 70%;"><strong>L80 - Résultat de l'exercice</strong> (bénéfice ou déficit) <br>
                                <small>Calculé automatiquement à partir des produits et charges</small>
                            </td>
                            <td class="text-right">
                                <input type="number" name="resultat" step="1" id="resultat"
                                       value="<?= number_format($default_values['resultat'], 0, '', '') ?>"
                                       style="background:#e8f5e9; font-weight:bold;">
                            </td>
                        </tr>
                        <tr>
                            <td><strong>L70 - Report à nouveau antérieur</strong> (bénéfice ou déficit) <br>
                                <small>Solde des comptes de report à nouveau</small>
                            </td>
                            <td class="text-right">
                                <input type="number" name="report_anterieur" step="1" id="report_anterieur"
                                       value="<?= number_format($default_values['report_anterieur'], 0, '', '') ?>"
                                       style="background:#e8f5e9; font-weight:bold;">
                            </td>
                        </tr>
                        <tr class="total-row">
                            <td><strong>RÉSULTAT À AFFECTER</strong> (L80 + L70)</td>
                            <td class="text-right" id="resultat_a_affecter"><?= number_format($resultat_a_affecter, 0, ',', ' ') ?> FCFA</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Affectation du résultat bénéficiaire -->
        <div class="section-card">
            <div class="section-title">💰 AFFECTATION DU RÉSULTAT BÉNÉFICIAIRE</div>
            <div style="padding: 20px;">
                <table>
                    <tbody>
                        <tr>
                            <td><strong>772 - Réserve générale</strong> (minimum 15% du bénéfice)</td>
                            <td class="text-right">
                                <input type="number" name="reserve_generale" step="1" id="reserve_generale"
                                       value="<?= number_format($default_values['reserve_generale'], 0, '', '') ?>"
                                       onchange="verifierEquilibre()">
                            </td>
                         </tr>
                         <tr>
                             <td><strong>773 - Réserve facultative</strong></td>
                             <td class="text-right">
                                 <input type="number" name="reserve_facultative" step="1" id="reserve_facultative"
                                        value="<?= number_format($default_values['reserve_facultative'], 0, '', '') ?>"
                                        onchange="verifierEquilibre()">
                             </td>
                         </tr>
                         <tr>
                             <td><strong>774 - Autres réserves</strong></td>
                             <td class="text-right">
                                 <input type="number" name="autres_reserves" step="1" id="autres_reserves"
                                        value="<?= number_format($default_values['autres_reserves'], 0, '', '') ?>"
                                        onchange="verifierEquilibre()">
                             </td>
                         </tr>
                         <tr>
                             <td><strong>776 - Report à nouveau bénéficiaire</strong></td>
                             <td class="text-right">
                                 <input type="number" name="report_nouveau" step="1" id="report_nouveau"
                                        value="<?= number_format($default_values['report_nouveau'], 0, '', '') ?>"
                                        onchange="verifierEquilibre()">
                             </td>
                         </tr>
                         <tr>
                             <td><strong>777 - Autres affectations</strong></td>
                             <td class="text-right">
                                 <input type="number" name="autres_affectations" step="1" id="autres_affectations"
                                        value="<?= number_format($default_values['autres_affectations'], 0, '', '') ?>"
                                        onchange="verifierEquilibre()">
                             </td>
                         </tr>
                         <tr class="total-row">
                             <td><strong>TOTAL AFFECTATIONS</strong></td>
                             <td class="text-right" id="total_affectations"><?= number_format($total_affectations, 0, ',', ' ') ?> FCFA</td>
                         </tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Affectation du résultat déficitaire -->
        <div class="section-card">
            <div class="section-title">📉 AFFECTATION DU RÉSULTAT DÉFICITAIRE</div>
            <div style="padding: 20px;">
                <table>
                    <tbody>
                        <tr>
                            <td><strong>776 - Report à nouveau déficitaire</strong></td>
                            <td class="text-right">
                                <input type="number" name="report_deficitaire" step="1" id="report_deficitaire"
                                       value="<?= number_format($default_values['report_deficitaire'], 0, '', '') ?>"
                                       onchange="verifierEquilibre()">
                             </td>
                         </tr>
                         <tr>
                             <td><strong>778 - Prélèvement sur les réserves</strong></td>
                             <td class="text-right">
                                 <input type="number" name="prelevement_reserves" step="1" id="prelevement_reserves"
                                        value="<?= number_format($default_values['prelevement_reserves'], 0, '', '') ?>"
                                        onchange="verifierEquilibre()">
                             </td>
                         </tr>
                         <tr>
                             <td><strong>779 - Autres affectations (déficit)</strong></td>
                             <td class="text-right">
                                 <input type="number" name="autres_affectations_deficit" step="1" id="autres_affectations_deficit"
                                        value="0" onchange="verifierEquilibre()">
                             </td>
                         </tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- Vérification et sauvegarde -->
        <div class="section-card">
            <div class="section-title">✅ VÉRIFICATION ET SAUVEGARDE</div>
            <div class="info-box" id="verification-box">
                <span id="verification-message">Vérification de l'équilibre...</span>
            </div>
            <div class="form-actions" style="padding: 20px; text-align: center; border-top: 1px solid #eee;">
                <button type="submit" class="btn btn-success" id="btn-submit">💾 Enregistrer l'affectation</button>
            </div>
        </div>
    </form>
    
    <div class="footer">
        Document généré le <?= date('d/m/Y à H:i:s') ?> - Données extraites de la base Mandigo<br>
        Période : <?= $exercice ?> - <?= $trimestre ?>ème trimestre (arrêté au <?= date('d/m/Y', strtotime($date_fin_periode)) ?>)
    </div>
</div>

<script>
    function verifierEquilibre() {
        // Récupération des valeurs
        let resultat = parseFloat(document.getElementById('resultat').value) || 0;
        let reportAnterieur = parseFloat(document.getElementById('report_anterieur').value) || 0;
        let reserveGenerale = parseFloat(document.getElementById('reserve_generale').value) || 0;
        let reserveFacultative = parseFloat(document.getElementById('reserve_facultative').value) || 0;
        let autresReserves = parseFloat(document.getElementById('autres_reserves').value) || 0;
        let reportNouveau = parseFloat(document.getElementById('report_nouveau').value) || 0;
        let autresAffectations = parseFloat(document.getElementById('autres_affectations').value) || 0;
        let reportDeficitaire = parseFloat(document.getElementById('report_deficitaire').value) || 0;
        let prelevementReserves = parseFloat(document.getElementById('prelevement_reserves').value) || 0;
        let autresAffectationsDeficit = parseFloat(document.getElementById('autres_affectations_deficit').value) || 0;
        
        // Calcul du résultat à affecter
        let resultatAAffecter = resultat + reportAnterieur;
        document.getElementById('resultat_a_affecter').innerText = resultatAAffecter.toLocaleString('fr-FR') + ' FCFA';
        
        // Calcul du total des affectations
        let totalAffectations = reserveGenerale + reserveFacultative + autresReserves + reportNouveau + autresAffectations;
        let totalDeficit = reportDeficitaire + prelevementReserves + autresAffectationsDeficit;
        
        let total = (resultatAAffecter >= 0) ? totalAffectations : totalDeficit;
        document.getElementById('total_affectations').innerText = total.toLocaleString('fr-FR') + ' FCFA';
        
        // Vérification
        let difference = resultatAAffecter - total;
        let verificationBox = document.getElementById('verification-box');
        let submitBtn = document.getElementById('btn-submit');
        
        if (Math.abs(difference) < 1) {
            verificationBox.innerHTML = '<span style="color: #2e7d32;">✓ ÉQUILIBRE - Le résultat à affecter correspond au total des affectations.</span>';
            verificationBox.className = 'info-box';
            submitBtn.disabled = false;
        } else {
            verificationBox.innerHTML = '<span style="color: #c62828;">✗ DÉSÉQUILIBRE - Écart de ' + Math.abs(difference).toLocaleString('fr-FR') + ' FCFA. Veuillez ajuster les montants.</span>';
            verificationBox.className = 'alert alert-error';
            submitBtn.disabled = true;
        }
        
        // Calcul du minimum requis pour la réserve générale (15%)
        if (resultatAAffecter > 0) {
            let minReserve = resultatAAffecter * 0.15;
            if (reserveGenerale < minReserve) {
                verificationBox.innerHTML += '<br><span style="color: #ef6c00;">⚠️ La dotation à la réserve générale (' + reserveGenerale.toLocaleString('fr-FR') + ' FCFA) est inférieure au minimum requis de ' + minReserve.toLocaleString('fr-FR') + ' FCFA (15%).</span>';
            }
        }
    }
    
    function appliquerFiltres() {
        let exercice = document.getElementById('exercice').value;
        let trimestre = document.getElementById('trimestre').value;
        let mois = document.getElementById('mois').value;
        window.location.href = 'DIMF_2016.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
    
    // Initialisation
    document.addEventListener('DOMContentLoaded', function() {
        verifierEquilibre();
        
        // Ajouter les écouteurs d'événements
        const inputs = ['resultat', 'report_anterieur', 'reserve_generale', 'reserve_facultative', 
                        'autres_reserves', 'report_nouveau', 'autres_affectations', 'report_deficitaire', 
                        'prelevement_reserves', 'autres_affectations_deficit'];
        inputs.forEach(id => {
            const input = document.getElementById(id);
            if (input) {
                input.addEventListener('input', verifierEquilibre);
            }
        });
    });
</script>
</body>
</html>