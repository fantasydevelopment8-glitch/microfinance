<?php
// ANNEX_RAPP_AN.php - Annexe au rapport annuel
// Instruction n°018-12-2010 du 29 décembre 2010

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
        // Création des tables si elles n'existent pas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS annexe_membres (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                indicateur VARCHAR(20) NOT NULL,
                valeur_effectif INT DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_exercice_indicateur (exercice, indicateur)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS annexe_personnel (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                indicateur VARCHAR(20) NOT NULL,
                valeur_effectif INT DEFAULT 0,
                valeur_montant DECIMAL(15,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_exercice_indicateur (exercice, indicateur)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS annexe_credits (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                indicateur VARCHAR(20) NOT NULL,
                valeur_effectif INT DEFAULT 0,
                valeur_montant DECIMAL(15,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_exercice_indicateur (exercice, indicateur)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS annexe_depots (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                indicateur VARCHAR(20) NOT NULL,
                valeur_montant DECIMAL(15,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uk_exercice_indicateur (exercice, indicateur)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        if ($_POST['action'] == 'save') {
            // Sauvegarde des données membres
            $stmtMembres = $pdo->prepare("
                INSERT INTO annexe_membres (exercice, indicateur, valeur_effectif)
                VALUES (:exercice, :indicateur, :valeur)
                ON DUPLICATE KEY UPDATE valeur_effectif = VALUES(valeur_effectif)
            ");
            
            $indicateurs_membres = [
                'Y01101', 'Y01102', 'Y01103', 'Y01104', 'Y01105',
                'Y01106', 'Y01107', 'Y01108', 'Y01109'
            ];
            
            foreach ($indicateurs_membres as $indic) {
                $valeur = (int)($_POST[$indic] ?? 0);
                $stmtMembres->execute([
                    ':exercice' => $exercice,
                    ':indicateur' => $indic,
                    ':valeur' => $valeur
                ]);
            }
            
            // Sauvegarde des données personnel
            $stmtPersonnel = $pdo->prepare("
                INSERT INTO annexe_personnel (exercice, indicateur, valeur_effectif)
                VALUES (:exercice, :indicateur, :valeur)
                ON DUPLICATE KEY UPDATE valeur_effectif = VALUES(valeur_effectif)
            ");
            
            $indicateurs_personnel = [
                'Y01201', 'Y01202', 'Y01203', 'Y01204', 'Y01205',
                'Y01206', 'Y01207', 'Y01208', 'Y01209', 'Y01210', 'Y01211', 'Y01212'
            ];
            
            foreach ($indicateurs_personnel as $indic) {
                $valeur = (int)($_POST[$indic] ?? 0);
                $stmtPersonnel->execute([
                    ':exercice' => $exercice,
                    ':indicateur' => $indic,
                    ':valeur' => $valeur
                ]);
            }
            
            // Sauvegarde des données dépôts
            $stmtDepots = $pdo->prepare("
                INSERT INTO annexe_depots (exercice, indicateur, valeur_montant)
                VALUES (:exercice, :indicateur, :valeur)
                ON DUPLICATE KEY UPDATE valeur_montant = VALUES(valeur_montant)
            ");
            
            $indicateurs_depots = ['Y03101', 'Y03102', 'Y03103', 'Y03104', 'Y03105', 'Y03201', 'Y03202', 'Y03203'];
            
            foreach ($indicateurs_depots as $indic) {
                $valeur = (float)($_POST[$indic] ?? 0);
                $stmtDepots->execute([
                    ':exercice' => $exercice,
                    ':indicateur' => $indic,
                    ':valeur' => $valeur
                ]);
            }
            
            // Sauvegarde des données crédits
            $stmtCredits = $pdo->prepare("
                INSERT INTO annexe_credits (exercice, indicateur, valeur_montant, valeur_effectif)
                VALUES (:exercice, :indicateur, :valeur_montant, :valeur_effectif)
                ON DUPLICATE KEY UPDATE 
                    valeur_montant = VALUES(valeur_montant),
                    valeur_effectif = VALUES(valeur_effectif)
            ");
            
            $indicateurs_credits_montant = ['Y04101', 'Y04102', 'Y04103', 'Y04104', 'Y04105', 'Y04401', 'Y04402', 'Y04403', 'Y04404', 'Y04405'];
            foreach ($indicateurs_credits_montant as $indic) {
                $valeur = (float)($_POST[$indic] ?? 0);
                $stmtCredits->execute([
                    ':exercice' => $exercice,
                    ':indicateur' => $indic,
                    ':valeur_montant' => $valeur,
                    ':valeur_effectif' => 0
                ]);
            }
            
            $indicateurs_credits_effectif = ['Y04201', 'Y04202', 'Y04203', 'Y04204', 'Y04205', 'Y04501', 'Y04502', 'Y04503', 'Y04504', 'Y04505'];
            foreach ($indicateurs_credits_effectif as $indic) {
                $valeur = (int)($_POST[$indic] ?? 0);
                $stmtCredits->execute([
                    ':exercice' => $exercice,
                    ':indicateur' => $indic,
                    ':valeur_montant' => 0,
                    ':valeur_effectif' => $valeur
                ]);
            }
            
            $message = "Annexe enregistrée avec succès !";
            $message_type = "success";
        }
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
        $message_type = "error";
    }
}

// Récupération des données existantes
$membres_data = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM annexe_membres WHERE exercice = :exercice");
    $stmt->execute([':exercice' => $exercice]);
    $results = $stmt->fetchAll();
    foreach ($results as $row) {
        $membres_data[$row['indicateur']] = $row['valeur_effectif'];
    }
} catch (PDOException $e) { }

$personnel_data = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM annexe_personnel WHERE exercice = :exercice");
    $stmt->execute([':exercice' => $exercice]);
    $results = $stmt->fetchAll();
    foreach ($results as $row) {
        $personnel_data[$row['indicateur']] = $row['valeur_effectif'];
    }
} catch (PDOException $e) { }

$depots_data = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM annexe_depots WHERE exercice = :exercice");
    $stmt->execute([':exercice' => $exercice]);
    $results = $stmt->fetchAll();
    foreach ($results as $row) {
        $depots_data[$row['indicateur']] = $row['valeur_montant'];
    }
} catch (PDOException $e) { }

$credits_data = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM annexe_credits WHERE exercice = :exercice");
    $stmt->execute([':exercice' => $exercice]);
    $results = $stmt->fetchAll();
    foreach ($results as $row) {
        if ($row['valeur_montant'] > 0) {
            $credits_data[$row['indicateur']] = $row['valeur_montant'];
        } else {
            $credits_data[$row['indicateur']] = $row['valeur_effectif'];
        }
    }
} catch (PDOException $e) { }

// Données calculées automatiquement
$total_clients = 0;
$hommes = 0;
$femmes = 0;

try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM clients WHERE statut = 'actif'");
    $stmt->execute();
    $result = $stmt->fetch();
    $total_clients = $result['total'];
    
    $stmt = $pdo->prepare("
        SELECT 
            SUM(CASE WHEN genre = 'Masculin' THEN 1 ELSE 0 END) as hommes,
            SUM(CASE WHEN genre = 'Feminin' THEN 1 ELSE 0 END) as femmes
        FROM clients WHERE statut = 'actif'
    ");
    $stmt->execute();
    $result = $stmt->fetch();
    $hommes = $result['hommes'];
    $femmes = $result['femmes'];
} catch (PDOException $e) { }

$total_personnel = 0;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM utilisateurs WHERE role != 'Client' AND etat = 'actif'");
    $stmt->execute();
    $result = $stmt->fetch();
    $total_personnel = $result['total'];
} catch (PDOException $e) { }

$total_encours_credits = 0;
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
    $total_encours_credits = $result['total'];
} catch (PDOException $e) { }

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
} catch (PDOException $e) { }

$total_epargne = 0;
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
} catch (PDOException $e) { }
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ANNEX_RAPP_AN - Annexe au rapport annuel</title>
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
        }
        
        .calculated-value {
            background: #e8f5e9;
            font-weight: bold;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            padding: 20px;
        }
        
        .form-actions {
            padding: 20px;
            text-align: center;
            border-top: 1px solid #eee;
        }
        
        @media (max-width: 768px) {
            .filters {
                flex-direction: column;
                align-items: stretch;
            }
            
            .form-row {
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
        <h1>ANNEXE AU RAPPORT ANNUEL</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">Instruction n°018-12-2010 du 29 décembre 2010</div>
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
        <strong>ⓘ Note :</strong> Conformément à l'Instruction n°018-12-2010 du 29 décembre 2010, les SFD doivent fournir les informations complémentaires suivantes.
        Les champs surlignés en vert sont calculés automatiquement.
    </div>
    
    <form method="post" action="">
        <input type="hidden" name="action" value="save">
        
        <!-- Tableau n°1.1 - Nombre de membres -->
        <div class="section-card">
            <div class="section-title">👥 Tableau n°1.1 - Nombre de membres, bénéficiaires ou clients (en unités)</div>
            <div style="padding: 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Y01101 - Nombre total de membres bénéficiaires ou clients</label>
                        <input type="number" name="Y01101" value="<?= $membres_data['Y01101'] ?? $total_clients ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                    <div class="form-group">
                        <label>Y01102 - Nombre de personnes physiques non-membres d'un groupement</label>
                        <input type="number" name="Y01102" value="<?= $membres_data['Y01102'] ?? 0 ?>">
                    </div>
                    <div class="form-group">
                        <label>Y01103 - Hommes</label>
                        <input type="number" name="Y01103" value="<?= $membres_data['Y01103'] ?? $hommes ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                    <div class="form-group">
                        <label>Y01104 - Femmes</label>
                        <input type="number" name="Y01104" value="<?= $membres_data['Y01104'] ?? $femmes ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                    <div class="form-group">
                        <label>Y01105 - Nombre de personnes morales</label>
                        <input type="number" name="Y01105" value="<?= $membres_data['Y01105'] ?? 0 ?>">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tableau n°1.2 - Effectif du personnel -->
        <div class="section-card">
            <div class="section-title">👔 Tableau n°1.2 - Effectif des dirigeants et du personnel employé (en unités)</div>
            <div style="padding: 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Y01205 - Effectifs total des employés</label>
                        <input type="number" name="Y01205" value="<?= $personnel_data['Y01205'] ?? $total_personnel ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                    <div class="form-group">
                        <label>Y01206 - Dirigeants</label>
                        <input type="number" name="Y01206" value="<?= $personnel_data['Y01206'] ?? 0 ?>">
                    </div>
                    <div class="form-group">
                        <label>Y01210 - Agents permanents</label>
                        <input type="number" name="Y01210" value="<?= $personnel_data['Y01210'] ?? 0 ?>">
                    </div>
                    <div class="form-group">
                        <label>Y01211 - Agents contractuels</label>
                        <input type="number" name="Y01211" value="<?= $personnel_data['Y01211'] ?? 0 ?>">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tableau n°3.1 - Montant des dépôts -->
        <div class="section-card">
            <div class="section-title">💰 Tableau n°3.1 - Evolution du montant des dépôts (en FCFA)</div>
            <div style="padding: 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Y03101 - Montant total des dépôts des membres</label>
                        <input type="number" name="Y03101" value="<?= $depots_data['Y03101'] ?? $total_epargne ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                    <div class="form-group">
                        <label>Y03103 - Montant des dépôts des hommes</label>
                        <input type="number" name="Y03103" value="<?= $depots_data['Y03103'] ?? 0 ?>">
                    </div>
                    <div class="form-group">
                        <label>Y03104 - Montant des dépôts des femmes</label>
                        <input type="number" name="Y03104" value="<?= $depots_data['Y03104'] ?? 0 ?>">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tableau n°4.1 - Montant des prêts accordés -->
        <div class="section-card">
            <div class="section-title">📋 Tableau n°4.1 - Evolution du montant annuel des prêts accordés (en FCFA)</div>
            <div style="padding: 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Y04101 - Montant des prêts accordés</label>
                        <input type="number" name="Y04101" value="<?= $credits_data['Y04101'] ?? $total_decaissements ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                    <div class="form-group">
                        <label>Y04103 - Montant des prêts accordés aux hommes</label>
                        <input type="number" name="Y04103" value="<?= $credits_data['Y04103'] ?? 0 ?>">
                    </div>
                    <div class="form-group">
                        <label>Y04104 - Montant des prêts accordés aux femmes</label>
                        <input type="number" name="Y04104" value="<?= $credits_data['Y04104'] ?? 0 ?>">
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tableau n°4.2 - Nombre de prêts accordés -->
        <div class="section-card">
            <div class="section-title">📊 Tableau n°4.2 - Evolution du nombre de prêts accordés dans l'année (en unité)</div>
            <div style="padding: 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Y04201 - Nombre total des prêts accordés</label>
                        <input type="number" name="Y04201" value="<?= $credits_data['Y04201'] ?? $nb_decaissements ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                    <div class="form-group">
                        <label>Y04203 - Nombre de prêts accordés aux hommes</label>
                        <input type="number" name="Y04203" value="<?= $credits_data['Y04203'] ?? 0 ?>">
                    </div>
                    <div class="form-group">
                        <label>Y04204 - Nombre de prêts accordés aux femmes</label>
                        <input type="number" name="Y04204" value="<?= $credits_data['Y04204'] ?? 0 ?>">
                    </div>
                    <div class="form-group">
                        <label>Y04206 - Montant moyen des prêts accordés</label>
                        <input type="number" name="Y04206" value="<?= ($nb_decaissements > 0) ? $total_decaissements / $nb_decaissements : 0 ?>" class="calculated-value" readonly>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Tableau n°4.4 - Encours de crédits -->
        <div class="section-card">
            <div class="section-title">📈 Tableau n°4.4 - Encours de crédits au 31 décembre (en FCFA)</div>
            <div style="padding: 20px;">
                <div class="form-row">
                    <div class="form-group">
                        <label>Y04401 - Encours total de crédits</label>
                        <input type="number" name="Y04401" value="<?= $credits_data['Y04401'] ?? $total_encours_credits ?>" class="calculated-value">
                        <small style="color:#2e7d32;">✓ Calculé automatiquement</small>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="form-actions">
            <button type="submit" class="btn btn-success">💾 Enregistrer l'annexe</button>
        </div>
    </form>
    
    <div class="footer">
        Document généré le <?= date('d/m/Y à H:i:s') ?> - Données extraites de la base Mandigo<br>
        Période : <?= $exercice ?> - <?= $trimestre ?>ème trimestre
    </div>
</div>

<script>
    function appliquerFiltres() {
        let exercice = document.getElementById('exercice').value;
        let trimestre = document.getElementById('trimestre').value;
        let mois = document.getElementById('mois').value;
        window.location.href = 'ANNEX_RAPP_AN.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
</script>
</body>
</html>