<?php
// DIMF_2015.php - État des valeurs immobilisées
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
// RÉCUPÉRATION DES DONNÉES D'IMMOBILISATIONS
// ============================================================

// Structure des catégories d'immobilisations
$categories = [
    'D1A' => [
        'libelle' => 'Immobilisations financières',
        'code_debut' => '26',
        'code_fin' => '27'
    ],
    'D1E' => [
        'libelle' => 'Titres de participation',
        'code_debut' => '261',
        'code_fin' => '261'
    ],
    'D1L' => [
        'libelle' => 'Titres d\'investissement',
        'code_debut' => '271',
        'code_fin' => '271'
    ],
    'D1S' => [
        'libelle' => 'Dépôts et cautionnements',
        'code_debut' => '274',
        'code_fin' => '274'
    ],
    'D23' => [
        'libelle' => 'Immobilisations en cours',
        'code_debut' => '23',
        'code_fin' => '23'
    ],
    'D24' => [
        'libelle' => 'Immobilisations incorporelles en cours',
        'code_debut' => '231',
        'code_fin' => '231'
    ],
    'D25' => [
        'libelle' => 'Immobilisations corporelles en cours',
        'code_debut' => '232',
        'code_fin' => '232'
    ],
    'D30' => [
        'libelle' => 'Immobilisations d\'exploitation',
        'code_debut' => '21',
        'code_fin' => '22'
    ],
    'D31' => [
        'libelle' => 'Immobilisations incorporelles d\'exploitation',
        'code_debut' => '201',
        'code_fin' => '208'
    ],
    'D36' => [
        'libelle' => 'Immobilisations corporelles d\'exploitation',
        'code_debut' => '21',
        'code_fin' => '22'
    ],
    'D40' => [
        'libelle' => 'Immobilisations hors exploitation',
        'code_debut' => '29',
        'code_fin' => '29'
    ],
    'D41' => [
        'libelle' => 'Immobilisations incorporelles hors exploitation',
        'code_debut' => '291',
        'code_fin' => '291'
    ],
    'D45' => [
        'libelle' => 'Immobilisations corporelles hors exploitation',
        'code_debut' => '292',
        'code_fin' => '292'
    ]
];

$immobilisations_data = [];
$total_brut = 0;
$total_amort = 0;
$total_net = 0;

// Récupération des immobilisations depuis la table immobilisations
try {
    // Vérifier si la table immobilisations existe
    $stmt = $pdo->query("SHOW TABLES LIKE 'immobilisations'");
    if ($stmt->rowCount() > 0) {
        $stmt = $pdo->prepare("
            SELECT 
                type_immobilisation,
                libelle,
                montant_achat as brut,
                amortissement_total as amort,
                (montant_achat - amortissement_total) as net
            FROM immobilisations
            WHERE statut = 'actif' AND date_achat <= :date_fin
        ");
        $stmt->execute([':date_fin' => $date_fin_periode]);
        $immos = $stmt->fetchAll();
        
        // Regrouper par type
        foreach ($immos as $immo) {
            $type = $immo['type_immobilisation'];
            if (!isset($immobilisations_data[$type])) {
                $immobilisations_data[$type] = [
                    'brut' => 0,
                    'amort' => 0,
                    'net' => 0,
                    'details' => []
                ];
            }
            $immobilisations_data[$type]['brut'] += $immo['brut'];
            $immobilisations_data[$type]['amort'] += $immo['amort'];
            $immobilisations_data[$type]['net'] += $immo['net'];
            $immobilisations_data[$type]['details'][] = $immo;
        }
    }
} catch (PDOException $e) {
    // Table n'existe pas
}

// Récupération depuis les écritures comptables (fallback)
if (empty($immobilisations_data)) {
    try {
        foreach ($categories as $code => $cat) {
            $brut = 0;
            $amort = 0;
            
            // Montant brut (débit des comptes d'immobilisations)
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(e.montant_debit - e.montant_credit), 0) as total
                FROM ecritures_comptables e
                INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
                WHERE pc.numero_compte LIKE :code_debut
                  AND e.date_ecriture <= :date_fin
            ");
            $stmt->execute([
                ':code_debut' => $cat['code_debut'] . '%',
                ':date_fin' => $date_fin_periode
            ]);
            $result = $stmt->fetch();
            $brut = abs($result['total']);
            
            // Amortissements (crédit des comptes d'amortissements)
            $code_amort = substr($cat['code_debut'], 0, 1) == '2' ? '28' : '29';
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(e.montant_credit - e.montant_debit), 0) as total
                FROM ecritures_comptables e
                INNER JOIN plan_comptables pc ON e.compte_general = pc.numero_compte
                WHERE pc.numero_compte LIKE :code_amort
                  AND e.date_ecriture <= :date_fin
            ");
            $stmt->execute([
                ':code_amort' => $code_amort . '%',
                ':date_fin' => $date_fin_periode
            ]);
            $result = $stmt->fetch();
            $amort = abs($result['total']);
            
            $net = $brut - $amort;
            
            $immobilisations_data[$code] = [
                'brut' => $brut,
                'amort' => $amort,
                'net' => $net,
                'libelle' => $cat['libelle']
            ];
            
            $total_brut += $brut;
            $total_amort += $amort;
            $total_net += $net;
        }
    } catch (PDOException $e) {
        // Erreur de récupération
    }
} else {
    // Calcul des totaux à partir des données
    foreach ($immobilisations_data as $data) {
        $total_brut += $data['brut'];
        $total_amort += $data['amort'];
        $total_net += $data['net'];
    }
}

// Récupération des immobilisations acquises par réalisation de garantie
$immobilisations_garantie = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(valeur_nette), 0) as total
        FROM garanties
        WHERE code_type_garantie = '04' AND statut = 'realise'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $immobilisations_garantie = $result['total'];
} catch (PDOException $e) {
    $immobilisations_garantie = 0;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DIMF_2015 - État des valeurs immobilisées</title>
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
        
        .indent {
            padding-left: 30px;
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
        <h1>DIMF_2015 - ÉTAT DES VALEURS IMMOBILISÉES</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">SICS-BCEAO - Immobilisations</div>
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
        <strong>ⓘ Note :</strong> Cet état présente l'ensemble des immobilisations de l'institution,
        avec leur valeur brute, les amortissements et provisions constitués, et la valeur nette comptable.
    </div>
    
    <!-- Tableau principal -->
    <div class="section-card">
        <div class="section-title">🏗️ VALEURS IMMOBILISÉES</div>
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>CODE</th>
                        <th>LIBELLÉS</th>
                        <th class="text-right">Montant brut (FCFA)</th>
                        <th class="text-right">Amortissements/Provisions (FCFA)</th>
                        <th class="text-right">Montants nets (FCFA)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $total_brut_calc = 0;
                    $total_amort_calc = 0;
                    $total_net_calc = 0;
                    
                    foreach ($categories as $code => $cat):
                        $data = $immobilisations_data[$code] ?? ['brut' => 0, 'amort' => 0, 'net' => 0, 'libelle' => $cat['libelle']];
                        $total_brut_calc += $data['brut'];
                        $total_amort_calc += $data['amort'];
                        $total_net_calc += $data['net'];
                    ?>
                        <tr>
                            <td><?= $code ?></td>
                            <td<?= (in_array($code, ['D1A', 'D30', 'D40'])) ? ' class="indent"' : '' ?>>
                                <?= htmlspecialchars($data['libelle']) ?>
                            </td>
                            <td class="text-right"><?= number_format($data['brut'], 0, ',', ' ') ?></td>
                            <td class="text-right"><?= number_format($data['amort'], 0, ',', ' ') ?></td>
                            <td class="text-right"><?= number_format($data['net'], 0, ',', ' ') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    
                    <!-- Immobilisations acquises par réalisation de garantie -->
                    <tr>
                        <td>Z03</td>
                        <td class="indent">Immobilisations acquises par réalisation de garantie</td>
                        <td class="text-right"><?= number_format($immobilisations_garantie, 0, ',', ' ') ?></td>
                        <td class="text-right">0</td>
                        <td class="text-right"><?= number_format($immobilisations_garantie, 0, ',', ' ') ?></td>
                    </tr>
                    
                    <tr class="total-row">
                        <td colspan="2"><strong>TOTAL</strong></td>
                        <td class="text-right"><strong><?= number_format($total_brut_calc + $immobilisations_garantie, 0, ',', ' ') ?></strong></td>
                        <td class="text-right"><strong><?= number_format($total_amort_calc, 0, ',', ' ') ?></strong></td>
                        <td class="text-right"><strong><?= number_format($total_net_calc + $immobilisations_garantie, 0, ',', ' ') ?></strong></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
    
    <!-- Détail des immobilisations -->
    <?php if(!empty($immobilisations_data)): ?>
    <div class="section-card">
        <div class="section-title">📋 DÉTAIL DES IMMOBILISATIONS</div>
        <div style="overflow-x: auto;">
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Libellé</th>
                        <th class="text-right">Valeur brute (FCFA)</th>
                        <th class="text-right">Amortissements (FCFA)</th>
                        <th class="text-right">Valeur nette (FCFA)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($immobilisations_data as $type => $data): ?>
                        <?php if (isset($data['details'])): ?>
                            <tr class="subtotal-row">
                                <td colspan="5"><strong><?= htmlspecialchars($type) ?></strong></td>
                            </tr>
                            <?php foreach ($data['details'] as $detail): ?>
                                <tr>
                                    <td></td>
                                    <td><?= htmlspecialchars($detail['libelle']) ?></td>
                                    <td class="text-right"><?= number_format($detail['brut'], 0, ',', ' ') ?></td>
                                    <td class="text-right"><?= number_format($detail['amort'], 0, ',', ' ') ?></td>
                                    <td class="text-right"><?= number_format($detail['net'], 0, ',', ' ') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <tr>
                                <td colspan="2"><strong>Sous-total <?= htmlspecialchars($type) ?></strong></td>
                                <td class="text-right"><strong><?= number_format($data['brut'], 0, ',', ' ') ?></strong></td>
                                <td class="text-right"><strong><?= number_format($data['amort'], 0, ',', ' ') ?></strong></td>
                                <td class="text-right"><strong><?= number_format($data['net'], 0, ',', ' ') ?></strong></td>
                            </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Amortissements de l'exercice -->
    <div class="section-card">
        <div class="section-title">📉 AMORTISSEMENTS DE L'EXERCICE</div>
        <?php
        $amortissements_exercice = 0;
        try {
            $stmt = $pdo->prepare("
                SELECT COALESCE(SUM(dotation_mois), 0) as total
                FROM amortissements
                WHERE exercice = :exercice
            ");
            $stmt->execute([':exercice' => $exercice]);
            $result = $stmt->fetch();
            $amortissements_exercice = $result['total'];
        } catch (PDOException $e) {
            $amortissements_exercice = 0;
        }
        ?>
        <div class="info-box">
            <strong>Dotations aux amortissements de l'exercice :</strong> <?= number_format($amortissements_exercice, 0, ',', ' ') ?> FCFA<br>
            <strong>Taux d'amortissement global :</strong> 
            <?= ($total_brut_calc > 0) ? number_format(($total_amort_calc / $total_brut_calc) * 100, 2) : '0' ?>%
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
        window.location.href = 'DIMF_2015.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
</script>
</body>
</html>