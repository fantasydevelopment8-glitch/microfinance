<?php
// DIMF_2980.php - Compte de résultat consolidé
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

// ============================================================
// CALCUL DES CHARGES CONSOLIDÉES
// ============================================================

// 600 - INTÉRÊTS ET CHARGES ASSIMILÉES
$interets_charges = 0;
// 601 - Intérêts sur dettes envers institutions financières
$interets_inst_fin = 0;
// 602 - Intérêts sur dettes envers membres
$interets_membres = 0;
// 605 - Autres intérêts et charges assimilées
$autres_interets_charges = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '66%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $interets_charges = $result['total'];
    $interets_inst_fin = $interets_charges;
} catch (PDOException $e) {
    $interets_charges = 0;
}

// 607 - CHARGES SUR CRÉDIT-BAIL
$charges_credit_bail = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '668%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $charges_credit_bail = $result['total'];
} catch (PDOException $e) {
    $charges_credit_bail = 0;
}

// 608 - COMMISSIONS
$commissions_charges = 0;

// 609 - CHARGES SUR OPÉRATIONS FINANCIÈRES
$charges_operations_financieres = 0;
// 610 - Charges sur titres de placement
$charges_titres_placement = 0;
// 611 - Charges sur opérations de change
$charges_change = 0;
// 612 - Charges sur opérations hors bilan
$charges_hors_bilan = 0;
// 613 - Charges sur emprunts subordonnés
$charges_emprunts_subord = 0;

// 615 - CHARGES DIVERSES D'EXPLOITATION FINANCIÈRE
$charges_diverses_financieres = 0;

// 620 - ACHATS DE MARCHANDISES
$achats_marchandises = 0;

// 630 - FRAIS GÉNÉRAUX D'EXPLOITATION
$frais_generaux = 0;
// 631 - Frais du personnel
$frais_personnel = 0;
// 632 - Autres frais généraux
$autres_frais_generaux = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '62%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $frais_personnel = $result['total'];
    
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE (pc.numero_compte LIKE '63%' OR pc.numero_compte LIKE '64%') 
          AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $autres_frais_generaux = $result['total'];
    
    $frais_generaux = $frais_personnel + $autres_frais_generaux;
} catch (PDOException $e) {
    $frais_personnel = 0;
    $autres_frais_generaux = 0;
    $frais_generaux = 0;
}

// 640 - DOTATIONS AUX AMORTISSEMENTS ET PROVISIONS
$dotations_amortissements = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '681%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $dotations_amortissements = $result['total'];
} catch (PDOException $e) {
    $dotations_amortissements = 0;
}

// 645 - SOLDE EN PERTE DES CORRECTIONS DE VALEURS
$solde_perte_corrections = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '687%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $solde_perte_corrections = $result['total'];
} catch (PDOException $e) {
    $solde_perte_corrections = 0;
}

// 655 - CHARGES EXCEPTIONNELLES
$charges_exceptionnelles = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '67%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $charges_exceptionnelles = $result['total'];
} catch (PDOException $e) {
    $charges_exceptionnelles = 0;
}

// 660 - PERTES SUR EXERCICES ANTÉRIEURS
$pertes_anterieures = 0;

// 670 - IMPOT SUR LES EXCÉDENTS
$impot_excedents = 0;

// TOTAL CHARGES
$total_charges = $interets_charges + $charges_credit_bail + $commissions_charges 
               + $charges_operations_financieres + $charges_diverses_financieres 
               + $achats_marchandises + $frais_generaux + $dotations_amortissements 
               + $solde_perte_corrections + $charges_exceptionnelles + $pertes_anterieures 
               + $impot_excedents;

// ============================================================
// CALCUL DES PRODUITS CONSOLIDÉS
// ============================================================

// 700 - INTÉRÊTS ET PRODUITS ASSIMILÉS
$interets_produits = 0;
// 701 - Intérêts sur créances envers institutions financières
$interets_creances_inst = 0;
// 702 - Intérêts sur créances envers membres
$interets_creances_membres = 0;
// 704 - Intérêts sur titres d'investissement
$interets_titres_invest = 0;
// 705 - Autres intérêts et produits assimilés
$autres_interets_produits = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '76%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $interets_produits = $result['total'];
    $interets_creances_membres = $interets_produits;
} catch (PDOException $e) {
    $interets_produits = 0;
}

// 707 - PRODUITS SUR CRÉDIT-BAIL
$produits_credit_bail = 0;

// 708 - COMMISSIONS
$commissions_produits = 0;

// 709 - PRODUITS SUR OPÉRATIONS FINANCIÈRES
$produits_operations_financieres = 0;
// 710 - Produits sur titres de placement
$produits_titres_placement = 0;
// 711 - Dividendes
$dividendes = 0;
// 712 - Produits sur opérations de change
$produits_change = 0;
// 713 - Produits sur opérations hors bilan
$produits_hors_bilan = 0;
// 714 - Produits sur prêts subordonnés
$produits_prets_subord = 0;

// 715 - PRODUITS DIVERS D'EXPLOITATION FINANCIÈRE
$produits_divers_financiers = 0;

// 720 - MARGES COMMERCIALES
$marges_commerciales = 0;

// 730 - PRODUITS GÉNÉRAUX D'EXPLOITATION
$produits_generaux = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '78%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $produits_generaux = $result['total'];
} catch (PDOException $e) {
    $produits_generaux = 0;
}

// 740 - REPRISES D'AMORTISSEMENTS ET PROVISIONS
$reprises_amortissements = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '781%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $reprises_amortissements = $result['total'];
} catch (PDOException $e) {
    $reprises_amortissements = 0;
}

// 745 - SOLDE EN BÉNÉFICE DES CORRECTIONS DE VALEURS
$solde_benefice_corrections = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '787%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $solde_benefice_corrections = $result['total'];
} catch (PDOException $e) {
    $solde_benefice_corrections = 0;
}

// 755 - PRODUITS EXCEPTIONNELS
$produits_exceptionnels = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '77%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $produits_exceptionnels = $result['total'];
} catch (PDOException $e) {
    $produits_exceptionnels = 0;
}

// 760 - PROFITS SUR EXERCICES ANTÉRIEURS
$profits_anterieures = 0;

// TOTAL PRODUITS
$total_produits = $interets_produits + $produits_credit_bail + $commissions_produits 
                + $produits_operations_financieres + $produits_divers_financiers 
                + $marges_commerciales + $produits_generaux + $reprises_amortissements 
                + $solde_benefice_corrections + $produits_exceptionnels + $profits_anterieures;

// RÉSULTAT DE L'EXERCICE
$resultat_exercice = $total_produits - $total_charges;
$resultat_type = ($resultat_exercice >= 0) ? "EXCEDENT" : "DEFICIT";
$marge_nette = ($total_produits > 0) ? ($resultat_exercice / $total_produits) * 100 : 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DIMF_2980 - Compte de résultat consolidé</title>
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
            max-width: 1400px;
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
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .text-right {
            text-align: right;
        }
        
        .total-row {
            background: #e8f5e9;
            font-weight: bold;
        }
        
        .subtotal-row {
            background: #f0f7ff;
            font-weight: bold;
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
        
        .result-box {
            background: #e8f5e9;
            border-left: 4px solid #2e7d32;
            padding: 15px;
            margin: 15px;
            border-radius: 8px;
            text-align: center;
        }
        
        .excedent {
            color: #2e7d32;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .deficit {
            color: #c62828;
            font-size: 1.5rem;
            font-weight: bold;
        }
        
        .two-columns {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .two-columns > div {
            flex: 1;
            min-width: 400px;
        }
        
        @media (max-width: 768px) {
            .filters {
                flex-direction: column;
                align-items: stretch;
            }
            
            .two-columns {
                flex-direction: column;
            }
            
            table {
                font-size: 0.7rem;
            }
            
            th, td {
                padding: 6px 8px;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>DIMF_2980 - COMPTE DE RÉSULTAT CONSOLIDÉ</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">SICS-BCEAO - Résultats consolidés</div>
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
    
    <div class="info-box">
        <strong>ⓘ Note :</strong> Le compte de résultat consolidé présente la performance financière du groupe (institution + ses filiales) sur la période.
    </div>
    
    <div class="two-columns">
        <!-- CHARGES -->
        <div class="section-card">
            <div class="section-title">📉 CHARGES CONSOLIDÉES</div>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr><th>CODE POSTE</th><th>LIBELLÉ</th><th class="text-right">Montant (FCFA)</th></tr>
                    </thead>
                    <tbody>
                        <tr class="subtotal-row"><td colspan="2">CHARGES FINANCIÈRES</td><td class="text-right"><?= number_format($interets_charges + $charges_credit_bail + $commissions_charges + $charges_operations_financieres, 0, ',', ' ') ?></td></tr>
                        <tr><td>600</td><td>Intérêts et charges assimilées</td><td class="text-right"><?= number_format($interets_charges, 0, ',', ' ') ?></td></tr>
                        <tr><td>607</td><td>Charges sur crédit-bail</td><td class="text-right"><?= number_format($charges_credit_bail, 0, ',', ' ') ?></td></tr>
                        <tr><td>608</td><td>Commissions</td><td class="text-right"><?= number_format($commissions_charges, 0, ',', ' ') ?></td></tr>
                        <tr><td>609</td><td>Charges sur opérations financières</td><td class="text-right"><?= number_format($charges_operations_financieres, 0, ',', ' ') ?></td></tr>
                        
                        <tr class="subtotal-row"><td colspan="2">CHARGES D'EXPLOITATION</td><td class="text-right"><?= number_format($frais_generaux + $dotations_amortissements, 0, ',', ' ') ?></td></tr>
                        <tr><td>630</td><td>Frais généraux d'exploitation</td><td class="text-right"><?= number_format($frais_generaux, 0, ',', ' ') ?></td></tr>
                        <tr><td>631</td><td class="indent">- Frais du personnel</td><td class="text-right"><?= number_format($frais_personnel, 0, ',', ' ') ?></td></tr>
                        <tr><td>632</td><td class="indent">- Autres frais généraux</td><td class="text-right"><?= number_format($autres_frais_generaux, 0, ',', ' ') ?></td></tr>
                        <tr><td>640</td><td>Dotations aux amortissements</td><td class="text-right"><?= number_format($dotations_amortissements, 0, ',', ' ') ?></td></tr>
                        
                        <tr class="subtotal-row"><td colspan="2">AUTRES CHARGES</td><td class="text-right"><?= number_format($solde_perte_corrections + $charges_exceptionnelles + $pertes_anterieures + $impot_excedents, 0, ',', ' ') ?></td></tr>
                        <tr><td>645</td><td>Solde en perte des corrections de valeurs</td><td class="text-right"><?= number_format($solde_perte_corrections, 0, ',', ' ') ?></td></tr>
                        <tr><td>655</td><td>Charges exceptionnelles</td><td class="text-right"><?= number_format($charges_exceptionnelles, 0, ',', ' ') ?></td></tr>
                        <tr><td>660</td><td>Pertes sur exercices antérieurs</td><td class="text-right"><?= number_format($pertes_anterieures, 0, ',', ' ') ?></td></tr>
                        <tr><td>670</td><td>Impôt sur les excédents</td><td class="text-right"><?= number_format($impot_excedents, 0, ',', ' ') ?></td></tr>
                        
                        <tr class="total-row"><td colspan="2"><strong>TOTAL CHARGES</strong></td><td class="text-right"><strong><?= number_format($total_charges, 0, ',', ' ') ?></strong></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- PRODUITS -->
        <div class="section-card">
            <div class="section-title">📈 PRODUITS CONSOLIDÉS</div>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr><th>CODE POSTE</th><th>LIBELLÉ</th><th class="text-right">Montant (FCFA)</th></tr>
                    </thead>
                    <tbody>
                        <tr class="subtotal-row"><td colspan="2">PRODUITS FINANCIERS</td><td class="text-right"><?= number_format($interets_produits + $produits_credit_bail + $commissions_produits + $produits_operations_financieres, 0, ',', ' ') ?></td></tr>
                        <tr><td>700</td><td>Intérêts et produits assimilés</td><td class="text-right"><?= number_format($interets_produits, 0, ',', ' ') ?></td></tr>
                        <tr><td>707</td><td>Produits sur crédit-bail</td><td class="text-right"><?= number_format($produits_credit_bail, 0, ',', ' ') ?></td></tr>
                        <tr><td>708</td><td>Commissions</td><td class="text-right"><?= number_format($commissions_produits, 0, ',', ' ') ?></td></tr>
                        <tr><td>709</td><td>Produits sur opérations financières</td><td class="text-right"><?= number_format($produits_operations_financieres, 0, ',', ' ') ?></td></tr>
                        
                        <tr class="subtotal-row"><td colspan="2">AUTRES PRODUITS</td><td class="text-right"><?= number_format($produits_generaux + $reprises_amortissements + $solde_benefice_corrections + $produits_exceptionnels + $profits_anterieures, 0, ',', ' ') ?></td></tr>
                        <tr><td>730</td><td>Produits généraux d'exploitation</td><td class="text-right"><?= number_format($produits_generaux, 0, ',', ' ') ?></td></tr>
                        <tr><td>740</td><td>Reprises d'amortissements et provisions</td><td class="text-right"><?= number_format($reprises_amortissements, 0, ',', ' ') ?></td></tr>
                        <tr><td>745</td><td>Solde en bénéfice des corrections de valeurs</td><td class="text-right"><?= number_format($solde_benefice_corrections, 0, ',', ' ') ?></td></tr>
                        <tr><td>755</td><td>Produits exceptionnels</td><td class="text-right"><?= number_format($produits_exceptionnels, 0, ',', ' ') ?></td></tr>
                        <tr><td>760</td><td>Profits sur exercices antérieurs</td><td class="text-right"><?= number_format($profits_anterieures, 0, ',', ' ') ?></td></tr>
                        
                        <tr class="total-row"><td colspan="2"><strong>TOTAL PRODUITS</strong></td><td class="text-right"><strong><?= number_format($total_produits, 0, ',', ' ') ?></strong></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Résultat de l'exercice -->
    <div class="section-card">
        <div class="section-title">📊 RÉSULTAT DE L'EXERCICE</div>
        <div class="result-box">
            <strong>Résultat = Total Produits - Total Charges</strong><br><br>
            <span class="<?= $resultat_type == 'EXCEDENT' ? 'excedent' : 'deficit' ?>">
                <?= number_format(abs($resultat_exercice), 0, ',', ' ') ?> FCFA
            </span><br>
            <span style="font-size: 0.9rem;">
                L'exercice <?= $exercice ?> se solde par un <strong><?= $resultat_type ?></strong> de 
                <?= number_format(abs($resultat_exercice), 0, ',', ' ') ?> FCFA
            </span>
            <br><br>
            <strong>Marge nette :</strong> <?= number_format($marge_nette, 2) ?>%
        </div>
    </div>
    
    <div class="footer">
        Document généré le <?= date('d/m/Y à H:i:s') ?> - Données extraites de la base Mandigo<br>
        Période : <?= $exercice ?> - <?= $trimestre ?>ème trimestre (arrêté au <?= date('d/m/Y', strtotime($date_fin_periode)) ?>)
    </div>
</div>

<script>
    function appliquerFiltres() {
        let exercice = document.getElementById('exercice').value;
        let trimestre = document.getElementById('trimestre').value;
        let mois = document.getElementById('mois').value;
        window.location.href = 'DIMF_2980.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
</script>
</body>
</html>