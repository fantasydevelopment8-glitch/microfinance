<?php
// NORMES_PRUDENTIELLES.php - Calcul des ratios prudentiels R01 à R10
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
// R01 - LIMITATION DES RISQUES
// ============================================================

// A - Risques portés par l'institution
$risques_brut = 0;
$risques_deductions = 0;
$risques_net = 0;

// A12 - Comptes ordinaires débiteurs
$a12 = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(solde), 0) as total FROM comptes WHERE solde > 0 AND statut = 'actif'");
    $stmt->execute();
    $result = $stmt->fetch();
    $a12 = $result['total'];
    $risques_brut += $a12;
} catch (PDOException $e) { $a12 = 0; }

// A3A - Comptes de prêts
$a3a = 0;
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
    $a3a = $result['total'];
    $risques_brut += $a3a;
} catch (PDOException $e) { $a3a = 0; }

// B2D - Crédits à court terme
$b2d = $a3a;

// B30 - Crédits à moyen terme
$b30 = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(d.montant - COALESCE(e.rembourse, 0)), 0) as total
        FROM dossiers d
        LEFT JOIN (SELECT dossier_id, SUM(montant) as rembourse FROM echeances WHERE statut = 'payee' GROUP BY dossier_id) e 
        ON d.dossier_id = e.dossier_id
        WHERE d.statut IN ('actif', 'approuve') AND d.duree BETWEEN 13 AND 60
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $b30 = $result['total'];
    $risques_brut += $b30;
} catch (PDOException $e) { $b30 = 0; }

// B40 - Crédits à long terme
$b40 = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(d.montant - COALESCE(e.rembourse, 0)), 0) as total
        FROM dossiers d
        LEFT JOIN (SELECT dossier_id, SUM(montant) as rembourse FROM echeances WHERE statut = 'payee' GROUP BY dossier_id) e 
        ON d.dossier_id = e.dossier_id
        WHERE d.statut IN ('actif', 'approuve') AND d.duree > 60
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $b40 = $result['total'];
    $risques_brut += $b40;
} catch (PDOException $e) { $b40 = 0; }

// B70 - Crédits en souffrance
$b70 = 0;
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
    $b70 = $result['total'];
    $risques_brut += $b70;
} catch (PDOException $e) { $b70 = 0; }

// D1E - Titres de participation
$d1e = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit - e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '26%' AND e.date_ecriture <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $d1e = $result['total'];
    $risques_brut += $d1e;
} catch (PDOException $e) { $d1e = 0; }

// D1L - Titres d'investissement
$d1l = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_debit - e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '27%' AND e.date_ecriture <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $d1l = $result['total'];
    $risques_brut += $d1l;
} catch (PDOException $e) { $d1l = 0; }

// Déductions
$depots_garantie = 0;
$risques_net = $risques_brut - $depots_garantie;

// B - Ressources
$ressources_total = 0;

// F3A - Comptes d'emprunts
$f3a = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(montant), 0) as total FROM capital WHERE statut = 'valide' AND mode_paiement = 'BANQUE'");
    $stmt->execute();
    $result = $stmt->fetch();
    $f3a = $result['total'];
    $ressources_total += $f3a;
} catch (PDOException $e) { $f3a = 0; }

// G2A - Comptes d'épargne
$g2a = 0;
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
    $g2a = $result['total'];
    $ressources_total += $g2a;
} catch (PDOException $e) { $g2a = 0; }

// G10 - Comptes ordinaires créditeurs
$g10 = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(ABS(solde)), 0) as total FROM comptes WHERE solde < 0 AND statut = 'actif'");
    $stmt->execute();
    $result = $stmt->fetch();
    $g10 = $result['total'];
    $ressources_total += $g10;
} catch (PDOException $e) { $g10 = 0; }

// G15 - Dépôts à terme
$g15 = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(capital_initial), 0) as total FROM comptes_dat WHERE statut = 'en cours'");
    $stmt->execute();
    $result = $stmt->fetch();
    $g15 = $result['total'];
    $ressources_total += $g15;
} catch (PDOException $e) { $g15 = 0; }

// L01 - Fonds propres
$l01 = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte = '1' AND e.date_ecriture <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $l01 = $result['total'];
    $ressources_total += $l01;
} catch (PDOException $e) { $l01 = 0; }

$ratio_r01 = ($ressources_total > 0) ? $risques_net / $ressources_total : 0;
$r01_conforme = ($ratio_r01 >= 0 && $ratio_r01 <= 2);

// ============================================================
// R02 - COUVERTURE DES EMPLOIS MLT PAR RESSOURCES STABLES
// ============================================================

// A - Ressources stables
$ressources_stables = $l01 + $f3a;

// B - Emplois MLT
$emplois_mlt = $b30 + $b40;
$ratio_r02 = ($emplois_mlt > 0) ? $ressources_stables / $emplois_mlt : 0;
$r02_conforme = ($ratio_r02 >= 1);

// ============================================================
// R03 - LIMITATION DES PRETS AUX DIRIGEANTS
// ============================================================

// A - Prêts aux dirigeants
$prets_dirigeants = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(d.montant - COALESCE(e.rembourse, 0)), 0) as total
        FROM dossiers d
        LEFT JOIN (SELECT dossier_id, SUM(montant) as rembourse FROM echeances WHERE statut = 'payee' GROUP BY dossier_id) e 
        ON d.dossier_id = e.dossier_id
        INNER JOIN utilisateurs u ON d.utilisateur_id = u.utilisateur_id
        WHERE u.role IN ('Superviseur', 'Administrateur', 'Responsable', 'Directeur')
          AND d.statut IN ('actif', 'approuve')
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $prets_dirigeants = $result['total'];
} catch (PDOException $e) { $prets_dirigeants = 0; }

// B - Fonds propres (déduction des immobilisations incorporelles)
$immobilisations_incorp = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant_achat - amortissement_total), 0) as total
        FROM immobilisations
        WHERE type_immobilisation = 'Immobilisations incorporelles' AND statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $immobilisations_incorp = $result['total'];
} catch (PDOException $e) { $immobilisations_incorp = 0; }

$fonds_propres_net = $l01 - $immobilisations_incorp;
$ratio_r03 = ($fonds_propres_net > 0) ? $prets_dirigeants / $fonds_propres_net : 0;
$r03_conforme = ($ratio_r03 <= 0.10);

// ============================================================
// R04 - LIMITATION DES RISQUES SUR UNE SEULE SIGNATURE
// ============================================================

// A - Plus gros emprunteur
$plus_gros_emprunteur = 0;
try {
    $stmt = $pdo->prepare("
        SELECT c.client_id, SUM(encours) as total_encours
        FROM (
            SELECT d.compte_id, COALESCE(d.montant - COALESCE(e.rembourse, 0), d.montant) as encours
            FROM dossiers d
            LEFT JOIN (SELECT dossier_id, SUM(montant) as rembourse FROM echeances WHERE statut = 'payee' GROUP BY dossier_id) e 
            ON d.dossier_id = e.dossier_id
            WHERE d.statut IN ('actif', 'approuve')
        ) as encours_par_dossier
        INNER JOIN comptes cpt ON encours_par_dossier.compte_id = cpt.compte_id
        INNER JOIN clients c ON cpt.client_id = c.client_id
        GROUP BY c.client_id
        ORDER BY total_encours DESC
        LIMIT 1
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $plus_gros_emprunteur = $result['total_encours'];
} catch (PDOException $e) { $plus_gros_emprunteur = 0; }

$ratio_r04 = ($fonds_propres_net > 0) ? $plus_gros_emprunteur / $fonds_propres_net : 0;
$r04_conforme = ($ratio_r04 <= 0.10);

// ============================================================
// R05 - NORME DE LIQUIDITE
// ============================================================

// A - Valeurs réalisables et disponibles
$disponibilites = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(solde_actuel), 0) as total FROM caisses WHERE statut = 'ouverte'");
    $stmt->execute();
    $result = $stmt->fetch();
    $disponibilites = $result['total'];
} catch (PDOException $e) { $disponibilites = 0; }

$valeurs_realisables = $disponibilites + $a12 + $b2d;

// B - Passif exigible
$passif_exigible = $g10 + $g15;
$ratio_r05 = ($passif_exigible > 0) ? $valeurs_realisables / $passif_exigible : 0;
$r05_conforme = ($ratio_r05 >= 1);

// ============================================================
// R06 - LIMITATION DES OPERATIONS HORS ACTIVITES PRINCIPALES
// ============================================================

$autres_activites = 0; // À saisir manuellement
$ratio_r06 = ($risques_net > 0) ? $autres_activites / $risques_net : 0;
$r06_conforme = ($ratio_r06 <= 0.05);

// ============================================================
// R07 - CONSTITUTION DE LA RESERVE GENERALE
// ============================================================

$resultat_exercice = 0;
try {
    $stmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN pc.classe_compte = '7' THEN e.montant_credit - e.montant_debit ELSE 0 END), 0) as produits,
            COALESCE(SUM(CASE WHEN pc.classe_compte = '6' THEN e.montant_debit - e.montant_credit ELSE 0 END), 0) as charges
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.classe_compte IN ('6', '7') AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $resultat_exercice = $result['produits'] - $result['charges'];
} catch (PDOException $e) { $resultat_exercice = 0; }

$dotation_reserve = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(e.montant_credit), 0) as total
        FROM ecritures_comptables e
        INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
        WHERE pc.numero_compte LIKE '106%' AND e.date_ecriture BETWEEN :debut AND :fin
    ");
    $stmt->execute([':debut' => $date_debut_exercice, ':fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $dotation_reserve = $result['total'];
} catch (PDOException $e) { $dotation_reserve = 0; }

$ratio_r07 = ($resultat_exercice > 0) ? $dotation_reserve / $resultat_exercice : 0;
$r07_conforme = ($ratio_r07 >= 0.15);

// ============================================================
// R08 - NORME DE CAPITALISATION
// ============================================================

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
    $total_actif = $result['total'];
} catch (PDOException $e) { $total_actif = 0; }

$ratio_r08 = ($total_actif > 0) ? $fonds_propres_net / $total_actif : 0;
$r08_conforme = ($ratio_r08 >= 0.15);

// ============================================================
// R09 - LIMITATION DES PRISES DE PARTICIPATION
// ============================================================

$ratio_r09 = ($fonds_propres_net > 0) ? $d1e / $fonds_propres_net : 0;
$r09_conforme = ($ratio_r09 <= 0.25);

// ============================================================
// R10 - FINANCEMENT DES IMMOBILISATIONS ET PARTICIPATIONS
// ============================================================

$immobilisations_totales = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant_achat - amortissement_total), 0) as total
        FROM immobilisations
        WHERE statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $immobilisations_totales = $result['total'];
} catch (PDOException $e) { $immobilisations_totales = 0; }

$actifs_immobilises = $immobilisations_totales + $d1e;
$ratio_r10 = ($fonds_propres_net > 0) ? $actifs_immobilises / $fonds_propres_net : 0;
$r10_conforme = ($ratio_r10 <= 1);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NORMES_PRUDENTIELLES - Ratios prudentiels R01 à R10</title>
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
        
        .text-center {
            text-align: center;
        }
        
        .total-row {
            background: #e8f5e9;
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
        
        .conforme {
            color: #2e7d32;
            font-weight: bold;
        }
        
        .non-conforme {
            color: #c62828;
            font-weight: bold;
        }
        
        .ratio-cell {
            font-size: 1.1rem;
            font-weight: bold;
        }
        
        @media (max-width: 768px) {
            .filters {
                flex-direction: column;
                align-items: stretch;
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
        <h1>NORMES PRUDENTIELLES - ARTICLE 44</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">État de détermination des ratios prudentiels</div>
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
    
    <!-- Tableau des ratios -->
    <div class="section-card">
        <div class="section-title">📊 RATIOS PRUDENTIELS</div>
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Libellé</th>
                        <th class="text-right">Valeur calculée</th>
                        <th class="text-right">Norme minimale</th>
                        <th class="text-right">Norme maximale</th>
                        <th>Conformité</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><strong>R01</strong></td>
                        <td>Limitation des risques auxquels est exposée une institution (Risques nets / Ressources)</td>
                        <td class="text-right ratio-cell <?= $r01_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r01 * 100, 2) ?>%</td>
                        <td class="text-right">0%</td>
                        <td class="text-right">200%</td>
                        <td class="<?= $r01_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r01_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R02</strong></td>
                        <td>Couverture des emplois MLT par des ressources stables (Ressources stables / Emplois MLT)</td>
                        <td class="text-right ratio-cell <?= $r02_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r02, 2) ?></td>
                        <td class="text-right">1.00</td>
                        <td class="text-right">-</td>
                        <td class="<?= $r02_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r02_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R03</strong></td>
                        <td>Limitation des prêts aux dirigeants (Prêts dirigeants / Fonds propres)</td>
                        <td class="text-right ratio-cell <?= $r03_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r03 * 100, 2) ?>%</td>
                        <td class="text-right">0%</td>
                        <td class="text-right">10%</td>
                        <td class="<?= $r03_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r03_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R04</strong></td>
                        <td>Limitation des risques sur une seule signature (Plus gros risque / Fonds propres)</td>
                        <td class="text-right ratio-cell <?= $r04_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r04 * 100, 2) ?>%</td>
                        <td class="text-right">0%</td>
                        <td class="text-right">10%</td>
                        <td class="<?= $r04_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r04_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R05</strong></td>
                        <td>Norme de liquidité (Valeurs réalisables / Passif exigible)</td>
                        <td class="text-right ratio-cell <?= $r05_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r05, 2) ?></td>
                        <td class="text-right">1.00</td>
                        <td class="text-right">-</td>
                        <td class="<?= $r05_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r05_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R06</strong></td>
                        <td>Limitation des opérations hors épargne/crédit (Autres activités / Risques nets)</td>
                        <td class="text-right ratio-cell <?= $r06_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r06 * 100, 2) ?>%</td>
                        <td class="text-right">0%</td>
                        <td class="text-right">5%</td>
                        <td class="<?= $r06_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r06_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R07</strong></td>
                        <td>Constitution de la réserve générale (Dotation / Résultat bénéficiaire)</td>
                        <td class="text-right ratio-cell <?= $r07_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r07 * 100, 2) ?>%</td>
                        <td class="text-right">15%</td>
                        <td class="text-right">-</td>
                        <td class="<?= $r07_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r07_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R08</strong></td>
                        <td>Norme de capitalisation (Fonds propres / Total actif)</td>
                        <td class="text-right ratio-cell <?= $r08_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r08 * 100, 2) ?>%</td>
                        <td class="text-right">15%</td>
                        <td class="text-right">-</td>
                        <td class="<?= $r08_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r08_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R09</strong></td>
                        <td>Limitation des prises de participation (Titres de participation / Fonds propres)</td>
                        <td class="text-right ratio-cell <?= $r09_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r09 * 100, 2) ?>%</td>
                        <td class="text-right">0%</td>
                        <td class="text-right">25%</td>
                        <td class="<?= $r09_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r09_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                    <tr>
                        <td><strong>R10</strong></td>
                        <td>Financement des immobilisations (Immobilisations nettes / Fonds propres)</td>
                        <td class="text-right ratio-cell <?= $r10_conforme ? 'conforme' : 'non-conforme' ?>"><?= number_format($ratio_r10 * 100, 2) ?>%</td>
                        <td class="text-right">0%</td>
                        <td class="text-right">100%</td>
                        <td class="<?= $r10_conforme ? 'conforme' : 'non-conforme' ?>"><?= $r10_conforme ? '✓ CONFORME' : '✗ NON CONFORME' ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Détail des calculs -->
    <div class="section-card">
        <div class="section-title">📋 DÉTAIL DES CALCULS</div>
        <div class="info-box">
            <strong>Fonds propres nets :</strong> <?= number_format($fonds_propres_net, 0, ',', ' ') ?> FCFA<br>
            <strong>Total actif :</strong> <?= number_format($total_actif, 0, ',', ' ') ?> FCFA<br>
            <strong>Risques nets :</strong> <?= number_format($risques_net, 0, ',', ' ') ?> FCFA<br>
            <strong>Ressources totales :</strong> <?= number_format($ressources_total, 0, ',', ' ') ?> FCFA<br>
            <strong>Prêts aux dirigeants :</strong> <?= number_format($prets_dirigeants, 0, ',', ' ') ?> FCFA<br>
            <strong>Immobilisations nettes :</strong> <?= number_format($immobilisations_totales, 0, ',', ' ') ?> FCFA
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
        window.location.href = 'NORMES_PRUDENTIELLES.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
</script>
</body>
</html>