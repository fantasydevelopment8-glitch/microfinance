<?php
// DIMF_2900.php - Bilan consolidé (Actif, Passif, Hors Bilan)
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

// ============================================================
// BILAN CONSOLIDÉ ACTIF
// ============================================================

// 010 - CAISSE
$caisse = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(solde_actuel), 0) as total
        FROM caisses
        WHERE statut = 'ouverte'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $caisse = $result['total'];
} catch (PDOException $e) {
    $caisse = 0;
}

// 014 - CRÉANCES SUR LES INSTITUTIONS FINANCIÈRES
$creances_inst_fin = 0;
// 015 - A vue
$creances_vue = 0;
// 016 - Banque centrale
$banque_centrale = 0;
// 017 - Trésor Public, CCP
$tresor_public = 0;
// 018 - Autres institutions financières
$autres_inst_fin = 0;
// 019 - A terme
$creances_terme = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(solde), 0) as total
        FROM comptes
        WHERE solde > 0 AND statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $creances_vue = $result['total'];
    $creances_inst_fin = $creances_vue;
} catch (PDOException $e) {
    $creances_vue = 0;
}

// 030 - CRÉANCES SUR LES MEMBRES OU BÉNÉFICIAIRES
$creances_membres = 0;
// 035 - Autres concours aux membres
$autres_concours = 0;
// 037 - Crédits ordinaires
$credits_ordinaires = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(d.montant - COALESCE(e.rembourse, 0)), 0) as total
        FROM dossiers d
        LEFT JOIN (
            SELECT dossier_id, SUM(montant) as rembourse
            FROM echeances
            WHERE statut = 'payee'
            GROUP BY dossier_id
        ) e ON d.dossier_id = e.dossier_id
        WHERE d.statut IN ('actif', 'approuve')
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $credits_ordinaires = $result['total'];
    $creances_membres = $credits_ordinaires;
} catch (PDOException $e) {
    $credits_ordinaires = 0;
}

// 051 - CRÉDIT-BAIL ET OPÉRATIONS ASSIMILÉES
$credit_bail = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant_achat - amortissement_total), 0) as total
        FROM immobilisations
        WHERE type_credit_bail IS NOT NULL AND statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $credit_bail = $result['total'];
} catch (PDOException $e) {
    $credit_bail = 0;
}

// 100 - TITRES DE PLACEMENT
$titres_placement = 0;

// 110 - IMMOBILISATIONS FINANCIÈRES
$immobilisations_financieres = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant_achat - amortissement_total), 0) as total
        FROM immobilisations
        WHERE type_immobilisation = 'Immobilisations financières' AND statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $immobilisations_financieres = $result['total'];
} catch (PDOException $e) {
    $immobilisations_financieres = 0;
}

// 120 - IMMOBILISATIONS FINANCIÈRES MISES EN ÉQUIVALENCE
$immobilisations_equivalence = 0;

// 140 - IMMOBILISATIONS INCORPORELLES
$immobilisations_incorporelles = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant_achat - amortissement_total), 0) as total
        FROM immobilisations
        WHERE type_immobilisation = 'Immobilisations incorporelles' AND statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $immobilisations_incorporelles = $result['total'];
} catch (PDOException $e) {
    $immobilisations_incorporelles = 0;
}

// 145 - IMMOBILISATIONS CORPORELLES
$immobilisations_corporelles = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant_achat - amortissement_total), 0) as total
        FROM immobilisations
        WHERE type_immobilisation = 'Immobilisations corporelles' AND statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $immobilisations_corporelles = $result['total'];
} catch (PDOException $e) {
    $immobilisations_corporelles = 0;
}

// 150 - ACTIONNAIRES, ASSOCIES OU MEMBRES
$actionnaires = 0;

// 155 - AUTRES ACTIFS
$autres_actifs = 0;

// 160 - COMPTES D'ORDRE ET DIVERS
$comptes_ordre_actif = 0;

// 165 - ÉCART D'ACQUISITION
$ecart_acquisition = 0;

// TOTAL ACTIF
$total_actif = $caisse + $creances_inst_fin + $creances_membres + $credit_bail + $titres_placement
             + $immobilisations_financieres + $immobilisations_equivalence + $immobilisations_incorporelles
             + $immobilisations_corporelles + $actionnaires + $autres_actifs + $comptes_ordre_actif
             + $ecart_acquisition;

// ============================================================
// BILAN CONSOLIDÉ PASSIF
// ============================================================

// 300 - DETTES À L'ÉGARD DES INSTITUTIONS FINANCIÈRES
$dettes_inst_fin = 0;
// 310 - A vue
$dettes_vue = 0;
// 311 - Trésor Public, CCP
$dettes_tresor = 0;
// 312 - Autres institutions financières
$dettes_autres_inst = 0;
// 320 - A terme
$dettes_terme = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(ABS(solde)), 0) as total
        FROM comptes
        WHERE solde < 0 AND statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $dettes_vue = $result['total'];
    $dettes_inst_fin = $dettes_vue;
} catch (PDOException $e) {
    $dettes_vue = 0;
}

// 330 - DETTES À L'ÉGARD DES MEMBRES OU BÉNÉFICIAIRES
$dettes_membres = 0;
// 331 - Comptes d'épargne à vue
$epargne_vue = 0;
// 332 - Comptes d'épargne à terme
$epargne_terme = 0;
// 334 - Autres dettes à vue
$autres_dettes_vue = 0;
// 335 - Autres dettes à terme
$autres_dettes_terme = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(c.solde), 0) as total
        FROM comptes c
        INNER JOIN produits p ON c.produit_id = p.produit_id
        INNER JOIN produits_familles pf ON p.famille_id = pf.famille_id
        WHERE pf.categorie = 'Epargne' AND c.statut = 'actif' AND c.solde > 0
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $epargne_vue = $result['total'];
    
    // Dépôts à terme
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(capital_initial), 0) as total
        FROM comptes_dat
        WHERE statut = 'en cours'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $epargne_terme = $result['total'];
    
    $dettes_membres = $epargne_vue + $epargne_terme;
} catch (PDOException $e) {
    $epargne_vue = 0;
    $epargne_terme = 0;
    $dettes_membres = 0;
}

// 345 - AUTRES PASSIFS
$autres_passifs = 0;

// 350 - COMPTES D'ORDRE ET DIVERS
$comptes_ordre_passif = 0;

// 355 - ÉCART D'ACQUISITION
$ecart_acquisition_passif = 0;

// 360 - PROVISIONS POUR RISQUES ET CHARGES
$provisions_risques = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant), 0) as total
        FROM provisions
        WHERE statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $provisions_risques = $result['total'];
} catch (PDOException $e) {
    $provisions_risques = 0;
}

// 362 - EMPRUNTS ET TITRES ÉMIS SUBORDONNÉS
$emprunts_subordonnes = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant), 0) as total
        FROM capital
        WHERE statut = 'valide' AND mode_paiement = 'BANQUE'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $emprunts_subordonnes = $result['total'];
} catch (PDOException $e) {
    $emprunts_subordonnes = 0;
}

// 365 - PROVISIONS RÉGLEMENTÉES
$provisions_reglementees = 0;

// 370 - SUBVENTIONS D'INVESTISSEMENT
$subventions_investissement = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant), 0) as total
        FROM capital
        WHERE statut = 'valide' AND libelle LIKE '%subvention%'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $subventions_investissement = $result['total'];
} catch (PDOException $e) {
    $subventions_investissement = 0;
}

// 375 - FONDS POUR RISQUES FINANCIERS GÉNÉRAUX
$fonds_risques_financiers = 0;

// 380 - CAPITAL
$capital = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant), 0) as total
        FROM capital
        WHERE statut = 'valide' AND mode_paiement IN ('BANQUE', 'CASH')
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $capital = $result['total'];
} catch (PDOException $e) {
    $capital = 0;
}

// 385 - PRIMES LIÉES AU CAPITAL
$primes_capital = 0;

// 390 - RESERVES CONSOLIDÉES
$reserves_consolidees = 0;
// 391 - Part du groupe
$part_groupe = 0;
// 392 - Part des intérêts minoritaires
$interets_minoritaires = 0;

// 400 - REPORT À NOUVEAU
$report_nouveau = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as solde
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '11%'
          AND e.date_ecriture <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $report_nouveau = $result['solde'];
} catch (PDOException $e) {
    $report_nouveau = 0;
}

// 420 - EXCÉDENT OU DÉFICIT DE L'EXERCICE
$resultat_exercice = 0;
// 421 - Part du groupe
$resultat_groupe = 0;
// 422 - Part des intérêts minoritaires
$resultat_minoritaires = 0;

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
        ':date_debut' => $exercice . '-01-01',
        ':date_fin' => $date_fin_periode
    ]);
    $result = $stmt->fetch();
    $resultat_exercice = $result['produits'] - $result['charges'];
} catch (PDOException $e) {
    $resultat_exercice = 0;
}

// TOTAL PASSIF
$total_passif = $dettes_inst_fin + $dettes_membres + $autres_passifs + $comptes_ordre_passif
              + $ecart_acquisition_passif + $provisions_risques + $emprunts_subordonnes
              + $provisions_reglementees + $subventions_investissement + $fonds_risques_financiers
              + $capital + $primes_capital + $reserves_consolidees + $report_nouveau + $resultat_exercice;

// ============================================================
// BILAN CONSOLIDÉ HORS BILAN
// ============================================================

// ENGAGEMENTS DONNÉS
$engagements_donnes = 0;
// ENGAGEMENTS DE FINANCEMENT - En faveur des institutions financières
$engagements_financement_inst = 0;
// ENGAGEMENTS DE FINANCEMENT - En faveur des membres
$engagements_financement_membres = 0;
// ENGAGEMENTS DE GARANTIE - D'ordre des institutions financières
$engagements_garantie_inst = 0;
// ENGAGEMENTS DE GARANTIE - D'ordre des membres
$engagements_garantie_membres = 0;
// ENGAGEMENTS SUR TITRES
$engagements_titres = 0;

try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(g.valeur_nette), 0) as total
        FROM garanties g
        WHERE g.statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $engagements_garantie_membres = $result['total'];
    $engagements_donnes = $engagements_garantie_membres;
} catch (PDOException $e) {
    $engagements_garantie_membres = 0;
}

// ENGAGEMENTS REÇUS
$engagements_recus = 0;
// ENGAGEMENTS DE FINANCEMENT - Reçus des institutions financières
$engagements_recus_inst = 0;
// ENGAGEMENTS DE FINANCEMENT - Reçus des membres
$engagements_recus_membres = 0;
// ENGAGEMENTS DE GARANTIE - Reçus des institutions financières
$engagements_garantie_recus_inst = 0;
// ENGAGEMENTS DE GARANTIE - Reçus des membres
$engagements_garantie_recus_membres = 0;

// TOTAL HORS BILAN
$total_hors_bilan = $engagements_donnes + $engagements_recus;

// Vérification de l'équilibre
$equilibre_ok = ($total_actif == $total_passif);
$difference = $total_actif - $total_passif;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DIMF_2900 - Bilan consolidé</title>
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
        
        .equilibre-ok {
            color: #2e7d32;
        }
        
        .equilibre-ko {
            color: #c62828;
        }
        
        .three-columns {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .three-columns > div {
            flex: 1;
            min-width: 350px;
        }
        
        @media (max-width: 768px) {
            .filters {
                flex-direction: column;
                align-items: stretch;
            }
            
            .three-columns {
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
        <h1>DIMF_2900 - BILAN CONSOLIDÉ</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">SICS-BCEAO - États consolidés</div>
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
        <strong>ⓘ Note :</strong> Le bilan consolidé présente la situation financière du groupe (institution + ses filiales).
        L'équilibre Actif = Passif doit être vérifié.
    </div>
    
    <div class="three-columns">
        <!-- BILAN ACTIF -->
        <div class="section-card">
            <div class="section-title">📊 BILAN CONSOLIDÉ ACTIF</div>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr><th>CODE POSTE</th><th>ACTIF</th><th class="text-right">Montant (FCFA)</th></tr>
                    </thead>
                    <tbody>
                        <tr><td>010</td><td>CAISSE</td><td class="text-right"><?= number_format($caisse, 0, ',', ' ') ?></td></tr>
                        <tr class="subtotal-row"><td>014</td><td colspan="2">CRÉANCES SUR LES INSTITUTIONS FINANCIÈRES</td></tr>
                        <tr><td>015</td><td class="indent">A vue</td><td class="text-right"><?= number_format($creances_vue, 0, ',', ' ') ?></td></tr>
                        <tr><td>016</td><td class="indent">Banque centrale</td><td class="text-right"><?= number_format($banque_centrale, 0, ',', ' ') ?></td></tr>
                        <tr><td>017</td><td class="indent">Trésor Public, CCP</td><td class="text-right"><?= number_format($tresor_public, 0, ',', ' ') ?></td></tr>
                        <tr><td>018</td><td class="indent">Autres institutions financières</td><td class="text-right"><?= number_format($autres_inst_fin, 0, ',', ' ') ?></td></tr>
                        <tr><td>019</td><td class="indent">A terme</td><td class="text-right"><?= number_format($creances_terme, 0, ',', ' ') ?></td></tr>
                        <tr class="subtotal-row"><td>030</td><td colspan="2">CRÉANCES SUR LES MEMBRES OU BÉNÉFICIAIRES</td></tr>
                        <tr><td>037</td><td class="indent">Crédits ordinaires</td><td class="text-right"><?= number_format($credits_ordinaires, 0, ',', ' ') ?></td></tr>
                        <tr><td>051</td><td>CRÉDIT-BAIL ET OPÉRATIONS ASSIMILÉES</td><td class="text-right"><?= number_format($credit_bail, 0, ',', ' ') ?></td></tr>
                        <tr><td>110</td><td>IMMOBILISATIONS FINANCIÈRES</td><td class="text-right"><?= number_format($immobilisations_financieres, 0, ',', ' ') ?></td></tr>
                        <tr><td>140</td><td>IMMOBILISATIONS INCORPORELLES</td><td class="text-right"><?= number_format($immobilisations_incorporelles, 0, ',', ' ') ?></td></tr>
                        <tr><td>145</td><td>IMMOBILISATIONS CORPORELLES</td><td class="text-right"><?= number_format($immobilisations_corporelles, 0, ',', ' ') ?></td></tr>
                        <tr class="total-row"><td>250</td><td><strong>TOTAL ACTIF</strong></td><td class="text-right"><strong><?= number_format($total_actif, 0, ',', ' ') ?></strong></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- BILAN PASSIF -->
        <div class="section-card">
            <div class="section-title">💰 BILAN CONSOLIDÉ PASSIF</div>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr><th>CODE POSTE</th><th>PASSIF</th><th class="text-right">Montant (FCFA)</th></tr>
                    </thead>
                    <tbody>
                        <tr class="subtotal-row"><td>300</td><td colspan="2">DETTES À L'ÉGARD DES INSTITUTIONS FINANCIÈRES</td></tr>
                        <tr><td>310</td><td class="indent">A vue</td><td class="text-right"><?= number_format($dettes_vue, 0, ',', ' ') ?></td></tr>
                        <tr><td>320</td><td class="indent">A terme</td><td class="text-right"><?= number_format($dettes_terme, 0, ',', ' ') ?></td></tr>
                        <tr class="subtotal-row"><td>330</td><td colspan="2">DETTES À L'ÉGARD DES MEMBRES OU BÉNÉFICIAIRES</td></tr>
                        <tr><td>331</td><td class="indent">Comptes d'épargne à vue</td><td class="text-right"><?= number_format($epargne_vue, 0, ',', ' ') ?></td></tr>
                        <tr><td>332</td><td class="indent">Comptes d'épargne à terme</td><td class="text-right"><?= number_format($epargne_terme, 0, ',', ' ') ?></td></tr>
                        <tr><td>360</td><td>PROVISIONS POUR RISQUES ET CHARGES</td><td class="text-right"><?= number_format($provisions_risques, 0, ',', ' ') ?></td></tr>
                        <tr><td>362</td><td>EMPRUNTS ET TITRES ÉMIS SUBORDONNÉS</td><td class="text-right"><?= number_format($emprunts_subordonnes, 0, ',', ' ') ?></td></tr>
                        <tr><td>370</td><td>SUBVENTIONS D'INVESTISSEMENT</td><td class="text-right"><?= number_format($subventions_investissement, 0, ',', ' ') ?></td></tr>
                        <tr><td>380</td><td>CAPITAL</td><td class="text-right"><?= number_format($capital, 0, ',', ' ') ?></td></tr>
                        <tr><td>400</td><td>REPORT À NOUVEAU</td><td class="text-right"><?= number_format($report_nouveau, 0, ',', ' ') ?></td></tr>
                        <tr><td>420</td><td>EXCÉDENT OU DÉFICIT DE L'EXERCICE</td><td class="text-right"><?= number_format($resultat_exercice, 0, ',', ' ') ?></td></tr>
                        <tr class="total-row"><td>450</td><td><strong>TOTAL PASSIF</strong></td><td class="text-right"><strong><?= number_format($total_passif, 0, ',', ' ') ?></strong></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        
        <!-- HORS BILAN -->
        <div class="section-card">
            <div class="section-title">📋 HORS BILAN CONSOLIDÉ</div>
            <div style="overflow-x: auto;">
                <table>
                    <thead>
                        <tr><th>CODE POSTE</th><th>HORS BILAN</th><th class="text-right">Montant (FCFA)</th></tr>
                    </thead>
                    <tbody>
                        <tr class="subtotal-row"><td colspan="2">ENGAGEMENTS DONNÉS</td><td class="text-right"><?= number_format($engagements_donnes, 0, ',', ' ') ?></td></tr>
                        <tr><td>465</td><td class="indent">En faveur des institutions financières</td><td class="text-right"><?= number_format($engagements_financement_inst, 0, ',', ' ') ?></td></tr>
                        <tr><td>470</td><td class="indent">En faveur des membres, bénéficiaires ou clients</td><td class="text-right"><?= number_format($engagements_financement_membres, 0, ',', ' ') ?></td></tr>
                        <tr><td colspan="2" class="indent">Engagements de garantie - D'ordre des membres</td><td class="text-right"><?= number_format($engagements_garantie_membres, 0, ',', ' ') ?></td></tr>
                        <tr class="subtotal-row"><td colspan="2">ENGAGEMENTS REÇUS</td><td class="text-right"><?= number_format($engagements_recus, 0, ',', ' ') ?></td></tr>
                        <tr class="total-row"><td colspan="2"><strong>TOTAL HORS BILAN</strong></td><td class="text-right"><strong><?= number_format($total_hors_bilan, 0, ',', ' ') ?></strong></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    
    <!-- Vérification équilibre -->
    <div class="section-card">
        <div class="section-title">✅ VÉRIFICATION DE L'ÉQUILIBRE</div>
        <div class="info-box">
            <strong>Total Actif :</strong> <?= number_format($total_actif, 0, ',', ' ') ?> FCFA<br>
            <strong>Total Passif :</strong> <?= number_format($total_passif, 0, ',', ' ') ?> FCFA<br>
            <?php if($equilibre_ok): ?>
                <span class="equilibre-ok">✓ ÉQUILIBRE - Le total actif est égal au total passif.</span>
            <?php else: ?>
                <span class="equilibre-ko">✗ DÉSÉQUILIBRE - Écart de <?= number_format(abs($difference), 0, ',', ' ') ?> FCFA.</span>
            <?php endif; ?>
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
        window.location.href = 'DIMF_2900.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
</script>
</body>
</html>