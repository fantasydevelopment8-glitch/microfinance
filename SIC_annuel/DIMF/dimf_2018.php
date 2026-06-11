<?php
// DIMF_2018.php - État de traitement de réévaluation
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

// Traitement du formulaire
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        // Création de la table si elle n'existe pas
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS reevaluations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                exercice INT NOT NULL,
                bien_libelle VARCHAR(255) NOT NULL,
                date_reevaluation DATE,
                nature_reevaluation VARCHAR(50),
                methode_reevaluation VARCHAR(50),
                valeur_avant DECIMAL(15,2) DEFAULT 0,
                valeur_apres DECIMAL(15,2) DEFAULT 0,
                ecart_reevaluation DECIMAL(15,2) DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        
        if ($_POST['action'] == 'add') {
            $stmt = $pdo->prepare("
                INSERT INTO reevaluations (
                    exercice, bien_libelle, date_reevaluation, nature_reevaluation,
                    methode_reevaluation, valeur_avant, valeur_apres, ecart_reevaluation
                ) VALUES (
                    :exercice, :bien_libelle, :date_reevaluation, :nature_reevaluation,
                    :methode_reevaluation, :valeur_avant, :valeur_apres, :ecart_reevaluation
                )
            ");
            
            $valeur_avant = (float)($_POST['valeur_avant'] ?? 0);
            $valeur_apres = (float)($_POST['valeur_apres'] ?? 0);
            $ecart = $valeur_apres - $valeur_avant;
            
            $stmt->execute([
                ':exercice' => $exercice,
                ':bien_libelle' => $_POST['bien_libelle'] ?? '',
                ':date_reevaluation' => $_POST['date_reevaluation'] ?? null,
                ':nature_reevaluation' => $_POST['nature_reevaluation'] ?? '',
                ':methode_reevaluation' => $_POST['methode_reevaluation'] ?? '',
                ':valeur_avant' => $valeur_avant,
                ':valeur_apres' => $valeur_apres,
                ':ecart_reevaluation' => $ecart
            ]);
            
            $message = "Réévaluation ajoutée avec succès !";
            $message_type = "success";
        } elseif ($_POST['action'] == 'delete' && isset($_POST['id'])) {
            $stmt = $pdo->prepare("DELETE FROM reevaluations WHERE id = :id AND exercice = :exercice");
            $stmt->execute([':id' => $_POST['id'], ':exercice' => $exercice]);
            $message = "Réévaluation supprimée avec succès !";
            $message_type = "success";
        } elseif ($_POST['action'] == 'update' && isset($_POST['id'])) {
            $stmt = $pdo->prepare("
                UPDATE reevaluations 
                SET bien_libelle = :bien_libelle,
                    date_reevaluation = :date_reevaluation,
                    nature_reevaluation = :nature_reevaluation,
                    methode_reevaluation = :methode_reevaluation,
                    valeur_avant = :valeur_avant,
                    valeur_apres = :valeur_apres,
                    ecart_reevaluation = :ecart_reevaluation
                WHERE id = :id AND exercice = :exercice
            ");
            
            $valeur_avant = (float)($_POST['valeur_avant'] ?? 0);
            $valeur_apres = (float)($_POST['valeur_apres'] ?? 0);
            $ecart = $valeur_apres - $valeur_avant;
            
            $stmt->execute([
                ':id' => $_POST['id'],
                ':exercice' => $exercice,
                ':bien_libelle' => $_POST['bien_libelle'] ?? '',
                ':date_reevaluation' => $_POST['date_reevaluation'] ?? null,
                ':nature_reevaluation' => $_POST['nature_reevaluation'] ?? '',
                ':methode_reevaluation' => $_POST['methode_reevaluation'] ?? '',
                ':valeur_avant' => $valeur_avant,
                ':valeur_apres' => $valeur_apres,
                ':ecart_reevaluation' => $ecart
            ]);
            
            $message = "Réévaluation modifiée avec succès !";
            $message_type = "success";
        }
    } catch (PDOException $e) {
        $message = "Erreur : " . $e->getMessage();
        $message_type = "error";
    }
}

// Récupération des réévaluations existantes
$reevaluations = [];
$total_valeur_avant = 0;
$total_valeur_apres = 0;
$total_ecart = 0;

try {
    $stmt = $pdo->prepare("
        SELECT * FROM reevaluations 
        WHERE exercice = :exercice
        ORDER BY date_reevaluation DESC
    ");
    $stmt->execute([':exercice' => $exercice]);
    $reevaluations = $stmt->fetchAll();
    
    foreach ($reevaluations as $reeval) {
        $total_valeur_avant += $reeval['valeur_avant'];
        $total_valeur_apres += $reeval['valeur_apres'];
        $total_ecart += $reeval['ecart_reevaluation'];
    }
} catch (PDOException $e) {
    $reevaluations = [];
}

// Récupération d'une réévaluation pour édition
$edit_reeval = null;
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM reevaluations WHERE id = :id AND exercice = :exercice");
        $stmt->execute([':id' => $_GET['edit'], ':exercice' => $exercice]);
        $edit_reeval = $stmt->fetch();
    } catch (PDOException $e) {
        $edit_reeval = null;
    }
}

// Types de réévaluation
$natures_reevaluation = [
    'LIBRE' => 'Réévaluation libre',
    'LEGALE' => 'Réévaluation légale'
];

$methodes_reevaluation = [
    'INDICIAIRE' => 'Méthode indiciaire',
    'COUTS_ACTUELS' => 'Méthode des coûts actuels'
];

// Récupération des immobilisations pour suggestion
$immobilisations = [];
try {
    $stmt = $pdo->prepare("
        SELECT libelle, montant_achat FROM immobilisations 
        WHERE statut = 'actif'
        ORDER BY libelle
        LIMIT 50
    ");
    $stmt->execute();
    $immobilisations = $stmt->fetchAll();
} catch (PDOException $e) {
    $immobilisations = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>DIMF_2018 - État de traitement de réévaluation</title>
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
        
        .btn-danger {
            background: #c62828;
            color: white;
        }
        
        .btn-danger:hover {
            background: #b71c1c;
        }
        
        .btn-warning {
            background: #ff9800;
            color: white;
        }
        
        .btn-warning:hover {
            background: #f57c00;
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
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 8px;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.9rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
        }
        
        .positive-ecart {
            color: #2e7d32;
        }
        
        .negative-ecart {
            color: #c62828;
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
            
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="header">
        <h1>DIMF_2018 - ÉTAT DE TRAITEMENT DE RÉÉVALUATION</h1>
        <div class="subtitle">
            République de Côte d'Ivoire / Ministère de l'Economie et des Finances<br>
            Direction Générale du Trésor et de la Comptabilité Publique (DGTCP)<br>
            Direction des Systèmes Financiers Décentralisés (DSFD)
        </div>
        <div class="badge">SICS-BCEAO - Réévaluation des immobilisations</div>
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
        <strong>ⓘ Note :</strong> Cet état présente les biens réévalués par l'institution, avec les méthodes utilisées et les écarts constatés.
        Les écarts de réévaluation sont portés au compte 107 "Écarts de réévaluation des immobilisations".
    </div>
    
    <!-- Formulaire d'ajout / modification -->
    <div class="section-card">
        <div class="section-title">
            <?= $edit_reeval ? '✏️ MODIFIER UNE RÉÉVALUATION' : '➕ AJOUTER UNE RÉÉVALUATION' ?>
        </div>
        <div style="padding: 20px;">
            <form method="post" action="">
                <input type="hidden" name="action" value="<?= $edit_reeval ? 'update' : 'add' ?>">
                <?php if($edit_reeval): ?>
                    <input type="hidden" name="id" value="<?= $edit_reeval['id'] ?>">
                <?php endif; ?>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Bien réévalué *</label>
                        <input type="text" name="bien_libelle" required 
                               value="<?= $edit_reeval ? htmlspecialchars($edit_reeval['bien_libelle']) : '' ?>"
                               placeholder="Ex: Immeuble commercial, Terrain, Véhicule..." list="immobilisations-list">
                        <datalist id="immobilisations-list">
                            <?php foreach($immobilisations as $immo): ?>
                                <option value="<?= htmlspecialchars($immo['libelle']) ?>">
                            <?php endforeach; ?>
                        </datalist>
                    </div>
                    <div class="form-group">
                        <label>Date de réévaluation</label>
                        <input type="date" name="date_reevaluation" 
                               value="<?= $edit_reeval && $edit_reeval['date_reevaluation'] ? date('Y-m-d', strtotime($edit_reeval['date_reevaluation'])) : '' ?>">
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Nature de réévaluation</label>
                        <select name="nature_reevaluation">
                            <option value="">-- Sélectionner --</option>
                            <?php foreach($natures_reevaluation as $key => $value): ?>
                                <option value="<?= $key ?>" <?= ($edit_reeval && $edit_reeval['nature_reevaluation'] == $key) ? 'selected' : '' ?>>
                                    <?= $value ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Méthode de réévaluation</label>
                        <select name="methode_reevaluation">
                            <option value="">-- Sélectionner --</option>
                            <?php foreach($methodes_reevaluation as $key => $value): ?>
                                <option value="<?= $key ?>" <?= ($edit_reeval && $edit_reeval['methode_reevaluation'] == $key) ? 'selected' : '' ?>>
                                    <?= $value ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Valeur avant réévaluation (VNC) - FCFA</label>
                        <input type="number" name="valeur_avant" step="1" 
                               value="<?= $edit_reeval ? number_format($edit_reeval['valeur_avant'], 0, '', '') : '0' ?>">
                    </div>
                    <div class="form-group">
                        <label>Valeur réévaluée - FCFA</label>
                        <input type="number" name="valeur_apres" step="1" 
                               value="<?= $edit_reeval ? number_format($edit_reeval['valeur_apres'], 0, '', '') : '0' ?>">
                    </div>
                </div>
                
                <div style="margin-top: 20px; text-align: right;">
                    <?php if($edit_reeval): ?>
                        <a href="DIMF_2018.php?exercice=<?= $exercice ?>&trimestre=<?= $trimestre ?>&mois=<?= $mois ?>" class="btn btn-warning">Annuler</a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-success">
                        <?= $edit_reeval ? 'Mettre à jour' : 'Ajouter la réévaluation' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Liste des réévaluations -->
    <div class="section-card">
        <div class="section-title">📋 LISTE DES RÉÉVALUATIONS</div>
        <div style="overflow-x: auto;">
            <?php if(empty($reevaluations)): ?>
                <div class="info-box">Aucune réévaluation enregistrée pour l'exercice <?= $exercice ?>.</div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Bien réévalué</th>
                            <th>Date</th>
                            <th>Nature</th>
                            <th>Méthode</th>
                            <th class="text-right">Valeur avant (FCFA)</th>
                            <th class="text-right">Valeur réévaluée (FCFA)</th>
                            <th class="text-right">Écart de réévaluation (FCFA)</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($reevaluations as $reeval): 
                            $ecart = $reeval['ecart_reevaluation'];
                            $ecart_class = $ecart >= 0 ? 'positive-ecart' : 'negative-ecart';
                        ?>
                            <tr>
                                <td><?= htmlspecialchars($reeval['bien_libelle']) ?></td>
                                <td><?= $reeval['date_reevaluation'] ? date('d/m/Y', strtotime($reeval['date_reevaluation'])) : '-' ?></td>
                                <td><?= $natures_reevaluation[$reeval['nature_reevaluation']] ?? $reeval['nature_reevaluation'] ?? '-' ?></td>
                                <td><?= $methodes_reevaluation[$reeval['methode_reevaluation']] ?? $reeval['methode_reevaluation'] ?? '-' ?></td>
                                <td class="text-right"><?= number_format($reeval['valeur_avant'], 0, ',', ' ') ?></td>
                                <td class="text-right"><?= number_format($reeval['valeur_apres'], 0, ',', ' ') ?></td>
                                <td class="text-right <?= $ecart_class ?>"><?= number_format($ecart, 0, ',', ' ') ?></td>
                                <td class="action-buttons">
                                    <a href="?exercice=<?= $exercice ?>&trimestre=<?= $trimestre ?>&mois=<?= $mois ?>&edit=<?= $reeval['id'] ?>" 
                                       class="btn btn-warning" style="padding: 4px 10px; font-size: 0.75rem;">✏️</a>
                                    <form method="post" style="display: inline-block;" onsubmit="return confirm('Supprimer cette réévaluation ?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $reeval['id'] ?>">
                                        <button type="submit" class="btn btn-danger" style="padding: 4px 10px; font-size: 0.75rem;">🗑️</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="total-row">
                            <td colspan="4"><strong>TOTAL</strong></td>
                            <td class="text-right"><strong><?= number_format($total_valeur_avant, 0, ',', ' ') ?></strong></td>
                            <td class="text-right"><strong><?= number_format($total_valeur_apres, 0, ',', ' ') ?></strong></td>
                            <td class="text-right"><strong><?= number_format($total_ecart, 0, ',', ' ') ?></strong></td>
                            <td></td>
                        </tr>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Récapitulatif des écarts -->
    <div class="section-card">
        <div class="section-title">📊 RÉCAPITULATIF DES ÉCARTS DE RÉÉVALUATION</div>
        <div class="info-box">
            <strong>Écart total positif (plus-value) :</strong> 
            <?php $total_plus_value = $total_ecart > 0 ? $total_ecart : 0; ?>
            <?= number_format($total_plus_value, 0, ',', ' ') ?> FCFA<br>
            <strong>Écart total négatif (moins-value) :</strong> 
            <?php $total_moins_value = $total_ecart < 0 ? abs($total_ecart) : 0; ?>
            <?= number_format($total_moins_value, 0, ',', ' ') ?> FCFA<br>
            <strong>Écart net :</strong> <?= number_format($total_ecart, 0, ',', ' ') ?> FCFA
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
        window.location.href = 'DIMF_2018.php?exercice=' + exercice + '&trimestre=' + trimestre + '&mois=' + mois;
    }
    
    function exporterPDF() {
        window.print();
    }
</script>
</body>
</html>