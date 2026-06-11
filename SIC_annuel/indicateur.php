<?php
// INDICATEURS_FINANCIERS_ACTIVI.php - Indicateurs financiers d'activité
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
$exercice_prec = $exercice - 1;
$date_fin_prec = $exercice_prec . '-12-31';

// ============================================================
// I-1 - INDICATEURS DE QUALITÉ DU PORTEFEUILLE
// ============================================================

// Portefeuille total (encours brut des crédits)
$portefeuille_total = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(d.montant - COALESCE(e.rembourse, 0)), 0) as total
        FROM dossiers d
        LEFT JOIN (SELECT dossier_id, SUM(montant) as rembourse FROM echeances WHERE statut = 'payee' GROUP BY dossier_id) e 
        ON d.dossier_id = e.dossier_id
        WHERE d.statut IN ('actif', 'approuve')
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $portefeuille_total = $result['total'];
} catch (PDOException $e) { $portefeuille_total = 0; }

// Créances en souffrance
$encours_souffrance = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(d.montant - COALESCE(e.rembourse, 0)), 0) as total
        FROM dossiers d
        LEFT JOIN (SELECT dossier_id, SUM(montant) as rembourse FROM echeances WHERE statut = 'payee' GROUP BY dossier_id) e 
        ON d.dossier_id = e.dossier_id
        WHERE d.statut = 'impaye'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $encours_souffrance = $result['total'];
} catch (PDOException $e) { $encours_souffrance = 0; }

// Provisions constituées
$provisions_creances = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(montant), 0) as total FROM provisions WHERE statut = 'actif' AND type_provision = 'CREANCES'");
    $stmt->execute();
    $result = $stmt->fetch();
    $provisions_creances = $result['total'];
} catch (PDOException $e) { $provisions_creances = 0; }

// Taux de provision
$taux_provision = ($encours_souffrance > 0) ? $provisions_creances / $encours_souffrance : 0;

// Pertes sur créances
$pertes_creances = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '657%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $pertes_creances = $result['total'];
} catch (PDOException $e) { $pertes_creances = 0; }

$taux_perte = ($portefeuille_total > 0) ? $pertes_creances / $portefeuille_total : 0;

// ============================================================
// I-2 - INDICATEURS D'ACTIVITÉS
// ============================================================

// Montant moyen des crédits décaissés
$total_decaissements = 0;
$nb_decaissements = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as nb, COALESCE(SUM(montant), 0) as total
        FROM dossiers
        WHERE date_octroi BETWEEN :debut AND :fin
          AND statut IN ('actif', 'approuve')
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $nb_decaissements = $result['nb'];
    $total_decaissements = $result['total'];
} catch (PDOException $e) { $nb_decaissements = 0; $total_decaissements = 0; }

$montant_moyen_credit = ($nb_decaissements > 0) ? $total_decaissements / $nb_decaissements : 0;

// Montant moyen de l'épargne par épargnant
$total_epargne = 0;
$nb_epargnants = 0;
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
    $total_epargne = $result['total'];
    
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT c.client_id) as nb
        FROM comptes c
        INNER JOIN produits p ON c.produit_id = p.produit_id
        INNER JOIN produits_familles pf ON p.famille_id = pf.famille_id
        WHERE pf.categorie = 'Epargne' AND c.statut = 'actif' AND c.solde > 0
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $nb_epargnants = $result['nb'];
} catch (PDOException $e) { $total_epargne = 0; $nb_epargnants = 0; }

$montant_moyen_epargne = ($nb_epargnants > 0) ? $total_epargne / $nb_epargnants : 0;

// Encours moyen des crédits par emprunteur
$nb_emprunteurs = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT c.client_id) as nb
        FROM dossiers d
        INNER JOIN comptes cpt ON d.compte_id = cpt.compte_id
        INNER JOIN clients c ON cpt.client_id = c.client_id
        WHERE d.statut IN ('actif', 'approuve')
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $nb_emprunteurs = $result['nb'];
} catch (PDOException $e) { $nb_emprunteurs = 0; }

$encours_moyen_emprunteur = ($nb_emprunteurs > 0) ? $portefeuille_total / $nb_emprunteurs : 0;

// ============================================================
// I-3 - INDICATEURS D'EFFICACITÉ/PRODUCTIVITÉ
// ============================================================

// Productivité des agents de crédit
$nb_agents_credit = 0;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as nb FROM utilisateurs WHERE role IN ('Gestionnaire', 'Caisse') AND etat = 'actif'");
    $stmt->execute();
    $result = $stmt->fetch();
    $nb_agents_credit = $result['nb'];
} catch (PDOException $e) { $nb_agents_credit = 0; }

$productivite_agents = ($nb_agents_credit > 0) ? $nb_emprunteurs / $nb_agents_credit : 0;

// Productivité du personnel
$nb_employes = 0;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as nb FROM utilisateurs WHERE role != 'Client' AND etat = 'actif'");
    $stmt->execute();
    $result = $stmt->fetch();
    $nb_employes = $result['nb'];
} catch (PDOException $e) { $nb_employes = 0; }

$productivite_personnel = ($nb_employes > 0) ? ($nb_emprunteurs + $nb_epargnants) / $nb_employes : 0;

// Charges d'exploitation
$charges_exploitation = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte = '6' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $charges_exploitation = $result['total'];
} catch (PDOException $e) { $charges_exploitation = 0; }

// Portefeuille moyen (N + N-1)/2
$portefeuille_prec = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(d.montant - COALESCE(e.rembourse, 0)), 0) as total
        FROM dossiers d
        LEFT JOIN (SELECT dossier_id, SUM(montant) as rembourse FROM echeances WHERE statut = 'payee' AND date_echeance <= :date_fin GROUP BY dossier_id) e 
        ON d.dossier_id = e.dossier_id
        WHERE d.statut IN ('actif', 'approuve') AND d.date_octroi <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_prec]);
    $result = $stmt->fetch();
    $portefeuille_prec = $result['total'];
} catch (PDOException $e) { $portefeuille_prec = 0; }

$portefeuille_moyen = ($portefeuille_total + $portefeuille_prec) / 2;
$ratio_charges_portefeuille = ($portefeuille_moyen > 0) ? $charges_exploitation / $portefeuille_moyen : 0;

// Frais généraux
$frais_generaux = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE (pc.numero_compte LIKE '62%' OR pc.numero_compte LIKE '63%' OR pc.numero_compte LIKE '64%') 
          AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $frais_generaux = $result['total'];
} catch (PDOException $e) { $frais_generaux = 0; }

$ratio_frais_generaux = ($portefeuille_moyen > 0) ? $frais_generaux / $portefeuille_moyen : 0;

// Charges de personnel
$charges_personnel = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '62%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $charges_personnel = $result['total'];
} catch (PDOException $e) { $charges_personnel = 0; }

$ratio_charges_personnel = ($portefeuille_moyen > 0) ? $charges_personnel / $portefeuille_moyen : 0;

// ============================================================
// I-4 - INDICATEURS DE RENTABILITÉ
// ============================================================

// Résultat d'exploitation hors subvention
$produits_exploitation = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte = '7' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $produits_exploitation = $result['total'];
} catch (PDOException $e) { $produits_exploitation = 0; }

$resultat_exploitation = $produits_exploitation - $charges_exploitation;

// Fonds propres moyens
$fonds_propres = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte = '1' AND e.date_ecriture <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $fonds_propres = $result['total'];
} catch (PDOException $e) { $fonds_propres = 0; }

$fonds_propres_prec = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte = '1' AND e.date_ecriture <= :date_fin_prec
    ");
    $stmt->execute([':date_fin_prec' => $date_fin_prec]);
    $result = $stmt->fetch();
    $fonds_propres_prec = $result['total'];
} catch (PDOException $e) { $fonds_propres_prec = 0; }

$fonds_propres_moyens = ($fonds_propres + $fonds_propres_prec) / 2;
$roe = ($fonds_propres_moyens > 0) ? $resultat_exploitation / $fonds_propres_moyens : 0;

// Actif total moyen
$total_actif = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant_debit - montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte = '2' AND e.date_ecriture <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $total_actif = abs($result['total']);
} catch (PDOException $e) { $total_actif = 0; }

$roa = ($total_actif > 0) ? $resultat_exploitation / $total_actif : 0;

// Autosuffisance opérationnelle
$autosuffisance = ($charges_exploitation > 0) ? $produits_exploitation / $charges_exploitation : 0;

// Marge bénéficiaire
$marge_beneficiaire = ($produits_exploitation > 0) ? $resultat_exploitation / $produits_exploitation : 0;

// Coefficient d'exploitation
$produits_financiers_net = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE (pc.numero_compte LIKE '70%' OR pc.numero_compte LIKE '76%') 
          AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $produits_financiers_net = $result['total'];
} catch (PDOException $e) { $produits_financiers_net = 0; }

$coefficient_exploitation = ($produits_financiers_net > 0) ? $frais_generaux / $produits_financiers_net : 0;

// ============================================================
// I-5 - INDICATEURS DE GESTION DU BILAN
// ============================================================

// Taux de rendement des actifs
$interets_commissions = $produits_financiers_net;
$taux_rendement = ($portefeuille_moyen > 0) ? $interets_commissions / $portefeuille_moyen : 0;

// Ratio de liquidité de l'actif
$disponibilites = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(solde_actuel), 0) as total FROM caisses WHERE statut = 'ouverte'");
    $stmt->execute();
    $result = $stmt->fetch();
    $disponibilites = $result['total'];
} catch (PDOException $e) { $disponibilites = 0; }

$ratio_liquidite = ($total_actif > 0) ? $disponibilites / $total_actif : 0;

// Ratio de capitalisation
$ratio_capitalisation = ($total_actif > 0) ? $fonds_propres / $total_actif : 0;

// Normes
$normes = [
    'par_30' => ['min' => 0, 'max' => 0.05, 'libelle' => 'Portefeuille à risque 30 jours'],
    'par_90' => ['min' => 0, 'max' => 0.03, 'libelle' => 'Portefeuille à risque 90 jours'],
    'par_180' => ['min' => 0, 'max' => 0.02, 'libelle' => 'Portefeuille à risque 180 jours'],
    'taux_provision' => ['min' => 0.40, 'max' => null, 'libelle' => 'Taux de provisions pour créances en souffrance'],
    'taux_perte' => ['min' => 0, 'max' => 0.02, 'libelle' => 'Taux de perte sur créances'],
    'productivite_agents' => ['min' => 130, 'max' => null, 'libelle' => 'Productivité des agents de crédits'],
    'productivite_personnel' => ['min' => 115, 'max' => null, 'libelle' => 'Productivité du personnel'],
    'charges_portefeuille' => ['min' => 0, 'max' => 0.35, 'libelle' => 'Charges d\'exploitation / Portefeuille'],
    'frais_generaux' => ['min' => 0, 'max' => 0.20, 'libelle' => 'Ratio des frais généraux'],
    'charges_personnel' => ['min' => 0, 'max' => 0.10, 'libelle' => 'Ratio des charges de personnel'],
    'roe' => ['min' => 0.15, 'max' => null, 'libelle' => 'Rentabilité des fonds propres (ROE)'],
    'roa' => ['min' => 0.03, 'max' => null, 'libelle' => 'Rendement sur actif (ROA)'],
    'autosuffisance' => ['min' => 1.30, 'max' => null, 'libelle' => 'Autosuffisance opérationnelle'],
    'marge' => ['min' => 0.20, 'max' => null, 'libelle' => 'Marge bénéficiaire'],
    'coefficient' => ['min' => 0, 'max' => 0.60, 'libelle' => 'Coefficient d\'exploitation'],
    'taux_rendement' => ['min' => 0.15, 'max' => null, 'libelle' => 'Taux de rendement des actifs'],
    'ratio_liquidite' => ['min' => 0.05, 'max' => null, 'libelle' => 'Ratio de liquidité de l\'actif'],
    'ratio_capitalisation' => ['min' => 0.15, 'max' => null, 'libelle' => 'Ratio de capitalisation']
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>INDICATEURS_FINANCIERS_ACTIVI - Indicateurs financiers</title>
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
            max-width: 1300px;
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
        
        .conforme {
            color: #2e7d32;
            font-weight: bold;
        }
        
        .non-conforme {
            color: #c62828;
            font-weight: bold;
        }
        
        .indicator-value {
            font-size: 1.1rem;
            font-weight: bold;
        }
        
        .grid-2 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
            padding: 20px;
        }
        
        .indicator-card {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            border-left: 4px solid #1a3a5c;
        }
        
        @media (max-width: 768px) {
            .filters {
                flex-direction: column;
                align-items: stretch;
            }
            
            .grid-2 {
                grid-template-columns: 1fr;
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
        <h1>INDICATEURS FINANCIERS D'ACTIVITÉ</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">Indicateurs de performance - Article 44</div>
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
    
    <!-- I-1 - Qualité du portefeuille -->
    <div class="section-card">
        <div class="section-title">📊 I-1 - Indicateurs de qualité du portefeuille</div>
        <div class="grid-2">
            <div class="indicator-card">
                <div><strong>PAR 30</strong></div>
                <div class="indicator-value <?= ($encours_souffrance / max($portefeuille_total,1)) <= 0.05 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format(($encours_souffrance / max($portefeuille_total,1)) * 100, 2) ?>%
                </div>
                <div>Norme : ≤ 5%</div>
                <div>Encours souffrance : <?= number_format($encours_souffrance, 0, ',', ' ') ?> FCFA</div>
            </div>
            <div class="indicator-card">
                <div><strong>Taux de provisions pour créances en souffrance</strong></div>
                <div class="indicator-value <?= $taux_provision >= 0.40 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($taux_provision * 100, 2) ?>%
                </div>
                <div>Norme : ≥ 40%</div>
                <div>Provisions : <?= number_format($provisions_creances, 0, ',', ' ') ?> FCFA</div>
            </div>
            <div class="indicator-card">
                <div><strong>Taux de perte sur créances</strong></div>
                <div class="indicator-value <?= $taux_perte <= 0.02 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($taux_perte * 100, 2) ?>%
                </div>
                <div>Norme : ≤ 2%</div>
                <div>Pertes : <?= number_format($pertes_creances, 0, ',', ' ') ?> FCFA</div>
            </div>
        </div>
    </div>
    
    <!-- I-2 - Indicateurs d'activités -->
    <div class="section-card">
        <div class="section-title">📈 I-2 - Indicateurs d'activités</div>
        <div class="grid-2">
            <div class="indicator-card">
                <div><strong>Montant moyen des crédits décaissés</strong></div>
                <div class="indicator-value"><?= number_format($montant_moyen_credit, 0, ',', ' ') ?> FCFA</div>
                <div>Total décaissé : <?= number_format($total_decaissements, 0, ',', ' ') ?> FCFA</div>
                <div>Nombre de crédits : <?= number_format($nb_decaissements) ?></div>
            </div>
            <div class="indicator-card">
                <div><strong>Montant moyen de l'épargne par épargnant</strong></div>
                <div class="indicator-value"><?= number_format($montant_moyen_epargne, 0, ',', ' ') ?> FCFA</div>
                <div>Total épargne : <?= number_format($total_epargne, 0, ',', ' ') ?> FCFA</div>
                <div>Nombre d'épargnants : <?= number_format($nb_epargnants) ?></div>
            </div>
            <div class="indicator-card">
                <div><strong>Encours moyen des crédits par emprunteur</strong></div>
                <div class="indicator-value"><?= number_format($encours_moyen_emprunteur, 0, ',', ' ') ?> FCFA</div>
                <div>Encours total : <?= number_format($portefeuille_total, 0, ',', ' ') ?> FCFA</div>
                <div>Emprunteurs actifs : <?= number_format($nb_emprunteurs) ?></div>
            </div>
        </div>
    </div>
    
    <!-- I-3 - Indicateurs d'efficacité -->
    <div class="section-card">
        <div class="section-title">⚡ I-3 - Indicateurs d'efficacité/productivité</div>
        <div class="grid-2">
            <div class="indicator-card">
                <div><strong>Productivité des agents de crédits</strong></div>
                <div class="indicator-value <?= $productivite_agents >= 130 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($productivite_agents, 0) ?> emprunteurs/agent
                </div>
                <div>Norme : ≥ 130</div>
                <div>Agents de crédit : <?= $nb_agents_credit ?></div>
            </div>
            <div class="indicator-card">
                <div><strong>Productivité du personnel</strong></div>
                <div class="indicator-value <?= $productivite_personnel >= 115 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($productivite_personnel, 0) ?> clients/employé
                </div>
                <div>Norme : ≥ 115</div>
                <div>Effectif personnel : <?= $nb_employes ?></div>
            </div>
            <div class="indicator-card">
                <div><strong>Charges d'exploitation / Portefeuille crédit</strong></div>
                <div class="indicator-value <?= $ratio_charges_portefeuille <= 0.35 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($ratio_charges_portefeuille * 100, 2) ?>%
                </div>
                <div>Norme : ≤ 35%</div>
            </div>
            <div class="indicator-card">
                <div><strong>Ratio des frais généraux</strong></div>
                <div class="indicator-value <?= $ratio_frais_generaux <= 0.20 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($ratio_frais_generaux * 100, 2) ?>%
                </div>
                <div>Norme : ≤ 20%</div>
            </div>
            <div class="indicator-card">
                <div><strong>Ratio des charges de personnel</strong></div>
                <div class="indicator-value <?= $ratio_charges_personnel <= 0.10 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($ratio_charges_personnel * 100, 2) ?>%
                </div>
                <div>Norme : ≤ 10%</div>
            </div>
        </div>
    </div>
    
    <!-- I-4 - Indicateurs de rentabilité -->
    <div class="section-card">
        <div class="section-title">💰 I-4 - Indicateurs de rentabilité</div>
        <div class="grid-2">
            <div class="indicator-card">
                <div><strong>Rentabilité des fonds propres (ROE)</strong></div>
                <div class="indicator-value <?= $roe >= 0.15 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($roe * 100, 2) ?>%
                </div>
                <div>Norme : ≥ 15%</div>
            </div>
            <div class="indicator-card">
                <div><strong>Rendement sur actif (ROA)</strong></div>
                <div class="indicator-value <?= $roa >= 0.03 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($roa * 100, 2) ?>%
                </div>
                <div>Norme : ≥ 3%</div>
            </div>
            <div class="indicator-card">
                <div><strong>Autosuffisance opérationnelle</strong></div>
                <div class="indicator-value <?= $autosuffisance >= 1.30 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($autosuffisance, 2) ?>
                </div>
                <div>Norme : ≥ 1.30</div>
            </div>
            <div class="indicator-card">
                <div><strong>Marge bénéficiaire</strong></div>
                <div class="indicator-value <?= $marge_beneficiaire >= 0.20 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($marge_beneficiaire * 100, 2) ?>%
                </div>
                <div>Norme : ≥ 20%</div>
            </div>
            <div class="indicator-card">
                <div><strong>Coefficient d'exploitation</strong></div>
                <div class="indicator-value <?= $coefficient_exploitation <= 0.60 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($coefficient_exploitation * 100, 2) ?>%
                </div>
                <div>Norme : ≤ 60%</div>
            </div>
        </div>
    </div>
    
    <!-- I-5 - Indicateurs de gestion du bilan -->
    <div class="section-card">
        <div class="section-title">📋 I-5 - Indicateurs de gestion du bilan</div>
        <div class="grid-2">
            <div class="indicator-card">
                <div><strong>Taux de rendement des actifs</strong></div>
                <div class="indicator-value <?= $taux_rendement >= 0.15 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($taux_rendement * 100, 2) ?>%
                </div>
                <div>Norme : ≥ 15%</div>
            </div>
            <div class="indicator-card">
                <div><strong>Ratio de liquidité de l'actif</strong></div>
                <div class="indicator-value <?= $ratio_liquidite >= 0.05 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($ratio_liquidite * 100, 2) ?>%
                </div>
                <div>Norme : ≥ 5%</div>
                <div>Disponibilités : <?= number_format($disponibilites, 0, ',', ' ') ?> FCFA</div>
            </div>
            <div class="indicator-card">
                <div><strong>Ratio de capitalisation</strong></div>
                <div class="indicator-value <?= $ratio_capitalisation >= 0.15 ? 'conforme' : 'non-conforme' ?>">
                    <?= number_format($ratio_capitalisation * 100, 2) ?>%
                </div>
                <div>Norme : ≥ 15%</div>
                <div>Fonds propres : <?= number_format($fonds_propres, 0, ',', ' ') ?> FCFA</div>
            </div>
        </div>
    </div>
    
    <!-- Récapitulatif -->
    <div class="section-card">
        <div class="section-title">📊 RÉCAPITULATIF DES INDICATEURS CLÉS</div>
        <div class="info-box">
            <strong>Portefeuille de crédits :</strong> <?= number_format($portefeuille_total, 0, ',', ' ') ?> FCFA<br>
            <strong>Encours en souffrance :</strong> <?= number_format($encours_souffrance, 0, ',', ' ') ?> FCFA (<?= number_format(($encours_souffrance / max($portefeuille_total,1)) * 100, 2) ?>%)<br>
            <strong>Fonds propres :</strong> <?= number_format($fonds_propres, 0, ',', ' ') ?> FCFA<br>
            <strong>Résultat d'exploitation :</strong> <?= number_format($resultat_exploitation, 0, ',', ' ') ?> FCFA<br>
            <strong>ROE :</strong> <?= number_format($roe * 100, 2) ?>% &nbsp;|&nbsp;
            <strong>ROA :</strong> <?= number_format($roa * 100, 2) ?>% &nbsp;|&nbsp;
            <strong>Autosuffisance :</strong> <?= number_format($autosuffisance, 2) ?>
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
        window.location.href = 'INDICATEURS_FINANCIERS_ACTIVI.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
</script>
</body>
</html>