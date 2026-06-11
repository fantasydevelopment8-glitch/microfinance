<?php
// DIMF_2014.php - Ressources affectées et crédits consentis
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

// Traitement du formulaire
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        // Création de la table si elle n'existe pas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS ressources_affectees (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                libelle VARCHAR(200) NOT NULL,
                court_terme DECIMAL(15,2) DEFAULT 0,
                moyen_terme DECIMAL(15,2) DEFAULT 0,
                long_terme DECIMAL(15,2) DEFAULT 0,
                total DECIMAL(15,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS credits_ressources_affectees (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                type_credit VARCHAR(50) NOT NULL,
                montant DECIMAL(15,2) DEFAULT 0,
                en_souffrance DECIMAL(15,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        if ($_POST['action'] == 'save_ressources') {
            // Supprimer les anciennes données pour l'exercice
            $stmtDel = $pdo->prepare("DELETE FROM ressources_affectees WHERE exercice = :exercice");
            $stmtDel->execute([':exercice' => $exercice]);
            
            // Insérer les nouvelles ressources
            $stmtIns = $pdo->prepare("
                INSERT INTO ressources_affectees (exercice, libelle, court_terme, moyen_terme, long_terme, total)
                VALUES (:exercice, :libelle, :court_terme, :moyen_terme, :long_terme, :total)
            ");
            
            $ressources = $_POST['ressources'] ?? [];
            foreach ($ressources as $libelle => $values) {
                $court = (float)($values['court_terme'] ?? 0);
                $moyen = (float)($values['moyen_terme'] ?? 0);
                $long = (float)($values['long_terme'] ?? 0);
                $total = $court + $moyen + $long;
                
                if ($court > 0 || $moyen > 0 || $long > 0) {
                    $stmtIns->execute([
                        ':exercice' => $exercice,
                        ':libelle' => $libelle,
                        ':court_terme' => $court,
                        ':moyen_terme' => $moyen,
                        ':long_terme' => $long,
                        ':total' => $total
                    ]);
                }
            }
            
            $message = "Ressources affectées enregistrées avec succès !";
            $message_type = "success";
        } elseif ($_POST['action'] == 'save_credits') {
            // Supprimer les anciennes données pour l'exercice
            $stmtDel = $pdo->prepare("DELETE FROM credits_ressources_affectees WHERE exercice = :exercice");
            $stmtDel->execute([':exercice' => $exercice]);
            
            // Insérer les crédits consentis
            $stmtIns = $pdo->prepare("
                INSERT INTO credits_ressources_affectees (exercice, type_credit, montant, en_souffrance)
                VALUES (:exercice, :type_credit, :montant, :en_souffrance)
            ");
            
            $credits_total = (float)($_POST['credits_total'] ?? 0);
            $credits_souffrance = (float)($_POST['credits_souffrance'] ?? 0);
            
            $stmtIns->execute([
                ':exercice' => $exercice,
                ':type_credit' => 'TOTAL',
                ':montant' => $credits_total,
                ':en_souffrance' => $credits_souffrance
            ]);
            
            $message = "Crédits consentis enregistrés avec succès !";
            $message_type = "success";
        }
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
        $message_type = "error";
    }
}

// Récupération des données existantes
$ressources_data = [];
try {
    $stmt = $pdo->prepare("
        SELECT * FROM ressources_affectees 
        WHERE exercice = :exercice
        ORDER BY id
    ");
    $stmt->execute([':exercice' => $exercice]);
    $ressources_data = $stmt->fetchAll();
} catch (PDOException $e) {
    $ressources_data = [];
}

$credits_data = [];
try {
    $stmt = $pdo->prepare("
        SELECT * FROM credits_ressources_affectees 
        WHERE exercice = :exercice AND type_credit = 'TOTAL'
    ");
    $stmt->execute([':exercice' => $exercice]);
    $credits_data = $stmt->fetch();
} catch (PDOException $e) {
    $credits_data = [];
}

// Calcul des totaux à partir des données existantes
$total_ressources = 0;
$total_credits = $credits_data['montant'] ?? 0;
$credits_souffrance = $credits_data['en_souffrance'] ?? 0;

foreach ($ressources_data as $ressource) {
    $total_ressources += $ressource['total'];
}

// Si aucune donnée n'existe, initialiser avec des valeurs par défaut
$default_ressources = [
    'RESSOURCES AFFECTEES' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 1' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 2' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 3' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 4' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 5' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 6' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 7' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 8' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 9' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0],
    'Ligne 10' => ['court_terme' => 0, 'moyen_terme' => 0, 'long_terme' => 0]
];

foreach ($ressources_data as $ressource) {
    $default_ressources[$ressource['libelle']] = [
        'court_terme' => $ressource['court_terme'],
        'moyen_terme' => $ressource['moyen_terme'],
        'long_terme' => $ressource['long_terme']
    ];
}

// Récupération des emprunts réels depuis la base
$emprunts_reels = 0;
try {
    $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(montant), 0) as total
        FROM capital
        WHERE statut = 'valide' AND mode_paiement = 'BANQUE'
          AND date_creation <= :date_fin
    ");
    $stmt->execute([':date_fin' => $date_fin_periode]);
    $result = $stmt->fetch();
    $emprunts_reels = $result['total'];
} catch (PDOException $e) {
    $emprunts_reels = 0;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DIMF_2014 - Ressources affectées et crédits consentis</title>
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
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.9rem;
            text-align: right;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .ressources-table input {
            min-width: 120px;
        }
        
        .calculated-value {
            background: #e8f5e9;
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
            
            .ressources-table input {
                min-width: 80px;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>DIMF_2014 - RESSOURCES AFFECTÉES ET CRÉDITS CONSENTIS</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">SICS-BCEAO - Fonds spéciaux et lignes de crédit</div>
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
        <strong>ⓘ Note :</strong> Ce tableau présente les ressources affectées (lignes de crédit, fonds spéciaux, subventions dédiées) 
        et les crédits consentis sur ces ressources, ainsi que les créances en souffrance correspondantes.
    </div>
    
    <!-- Ressources affectées -->
    <form method="post" action="">
        <input type="hidden" name="action" value="save_ressources">
        
        <div class="section-card">
            <div class="section-title">💰 RESSOURCES AFFECTÉES</div>
            <div style="overflow-x: auto;">
                <table class="ressources-table">
                    <thead>
                        <tr>
                            <th>LIBELLÉS</th>
                            <th class="text-right">COURT TERME (FCFA)</th>
                            <th class="text-right">MOYEN TERME (FCFA)</th>
                            <th class="text-right">LONG TERME (FCFA)</th>
                            <th class="text-right">TOTAL (FCFA)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $i = 0;
                        foreach ($default_ressources as $libelle => $values): 
                            $total_ligne = $values['court_terme'] + $values['moyen_terme'] + $values['long_terme'];
                        ?>
                            <tr>
                                <td>
                                    <?php if ($i == 0): ?>
                                        <strong><?= htmlspecialchars($libelle) ?></strong>
                                        <input type="hidden" name="ressources[<?= htmlspecialchars($libelle) ?>][court_terme]" value="0">
                                        <input type="hidden" name="ressources[<?= htmlspecialchars($libelle) ?>][moyen_terme]" value="0">
                                        <input type="hidden" name="ressources[<?= htmlspecialchars($libelle) ?>][long_terme]" value="0">
                                    <?php else: ?>
                                        <input type="text" name="ressources[<?= htmlspecialchars($libelle) ?>][libelle]" value="<?= htmlspecialchars($libelle) ?>" style="width:100%; text-align:left;">
                                    <?php endif; ?>
                                </td>
                                <td class="text-right">
                                    <input type="number" name="ressources[<?= htmlspecialchars($libelle) ?>][court_terme]" step="1" 
                                           value="<?= number_format($values['court_terme'], 0, '', '') ?>">
                                </td>
                                <td class="text-right">
                                    <input type="number" name="ressources[<?= htmlspecialchars($libelle) ?>][moyen_terme]" step="1"
                                           value="<?= number_format($values['moyen_terme'], 0, '', '') ?>">
                                </td>
                                <td class="text-right">
                                    <input type="number" name="ressources[<?= htmlspecialchars($libelle) ?>][long_terme]" step="1"
                                           value="<?= number_format($values['long_terme'], 0, '', '') ?>">
                                </td>
                                <td class="text-right calculated-value"><?= number_format($total_ligne, 0, ',', ' ') ?></td>
                            </tr>
                        <?php 
                            $i++;
                        endforeach; 
                        ?>
                        <tr class="total-row">
                            <td><strong>TOTAL RESSOURCES AFFECTÉES</strong></td>
                            <td class="text-right" id="total_court">-</td>
                            <td class="text-right" id="total_moyen">-</td>
                            <td class="text-right" id="total_long">-</td>
                            <td class="text-right" id="total_ressources">-</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="form-actions" style="padding: 20px; text-align: center; border-top: 1px solid #eee;">
                <button type="submit" class="btn btn-success">💾 Enregistrer les ressources affectées</button>
            </div>
        </div>
    </form>
    
    <!-- Crédits consentis sur ressources affectées -->
    <form method="post" action="">
        <input type="hidden" name="action" value="save_credits">
        
        <div class="section-card">
            <div class="section-title">📋 CRÉDITS CONSENTIS SUR RESSOURCES AFFECTÉES</div>
            <div style="padding: 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Montant total des crédits consentis (FCFA)</label>
                        <input type="number" name="credits_total" step="1" 
                               value="<?= number_format($total_credits, 0, '', '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Dont crédits en souffrance (FCFA)</label>
                        <input type="number" name="credits_souffrance" step="1"
                               value="<?= number_format($credits_souffrance, 0, '', '') ?>">
                    </div>
                </div>
            </div>
            <div class="form-actions" style="padding: 20px; text-align: center; border-top: 1px solid #eee;">
                <button type="submit" class="btn btn-success">💾 Enregistrer les crédits consentis</button>
            </div>
        </div>
    </form>
    
    <!-- Emprunts réels -->
    <div class="section-card">
        <div class="section-title">🏦 EMPRUNTS RÉELS (HORS RESSOURCES AFFECTÉES)</div>
        <div class="info-box">
            <strong>Emprunts bancaires / institutionnels :</strong> <?= number_format($emprunts_reels, 0, ',', ' ') ?> FCFA
        </div>
    </div>
    
    <!-- Synthèse -->
    <div class="section-card">
        <div class="section-title">📊 SYNTHÈSE</div>
        <div class="info-box">
            <strong>Total ressources affectées :</strong> <?= number_format($total_ressources, 0, ',', ' ') ?> FCFA<br>
            <strong>Crédits consentis :</strong> <?= number_format($total_credits, 0, ',', ' ') ?> FCFA<br>
            <strong>Taux d'utilisation :</strong> 
            <?= ($total_ressources > 0) ? number_format(($total_credits / $total_ressources) * 100, 2) : '0' ?>%<br>
            <strong>Crédits en souffrance :</strong> <?= number_format($credits_souffrance, 0, ',', ' ') ?> FCFA<br>
            <strong>Taux de souffrance :</strong> 
            <?= ($total_credits > 0) ? number_format(($credits_souffrance / $total_credits) * 100, 2) : '0' ?>%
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
        window.location.href = 'DIMF_2014.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
    
    // Calculer les totaux des ressources affectées
    function calculerTotaux() {
        let totalCourt = 0, totalMoyen = 0, totalLong = 0, totalGlobal = 0;
        
        const lignes = document.querySelectorAll('.ressources-table tbody tr');
        lignes.forEach(function(row) {
            if (row.classList.contains('total-row')) return;
            
            const court = parseFloat(row.querySelector('input[name$="[court_terme]"]')?.value || 0);
            const moyen = parseFloat(row.querySelector('input[name$="[moyen_terme]"]')?.value || 0);
            const long = parseFloat(row.querySelector('input[name$="[long_terme]"]')?.value || 0);
            
            totalCourt += court;
            totalMoyen += moyen;
            totalLong += long;
            totalGlobal += court + moyen + long;
        });
        
        document.getElementById('total_court').innerText = totalCourt.toLocaleString('fr-FR');
        document.getElementById('total_moyen').innerText = totalMoyen.toLocaleString('fr-FR');
        document.getElementById('total_long').innerText = totalLong.toLocaleString('fr-FR');
        document.getElementById('total_ressources').innerText = totalGlobal.toLocaleString('fr-FR');
    }
    
    // Écouter les changements sur les inputs
    document.addEventListener('DOMContentLoaded', function() {
        const inputs = document.querySelectorAll('.ressources-table input[type="number"]');
        inputs.forEach(input => {
            input.addEventListener('change', calculerTotaux);
            input.addEventListener('keyup', calculerTotaux);
        });
        calculerTotaux();
    });
</script>
</body>
</html>