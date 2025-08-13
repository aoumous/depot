<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require 'db.php';

// Fonction de dump SQL (structure + données)
function exportDatabase($pdo, $dbName) {
    $sqlDump = "-- Sauvegarde de la base `$dbName`\n-- Généré le " . date('Y-m-d H:i:s') . "\n\n";
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $table) {
        // Structure
        $createStmt = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        $sqlDump .= "-- Structure de la table `$table`\n";
        $sqlDump .= $createStmt['Create Table'] . ";\n\n";
        // Données
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows) > 0) {
            $sqlDump .= "-- Données de la table `$table`\n";
            foreach ($rows as $row) {
                $cols = array_map(function($col) { return "`$col`"; }, array_keys($row));
                $vals = array_map(function($val) use ($pdo) {
                    if ($val === null) return "NULL";
                    return $pdo->quote($val);
                }, array_values($row));
                $sqlDump .= "INSERT INTO `$table` (" . implode(", ", $cols) . ") VALUES (" . implode(", ", $vals) . ");\n";
            }
            $sqlDump .= "\n";
        }
    }
    return $sqlDump;
}

// Si on demande le backup
if (isset($_GET['action']) && $_GET['action'] === 'backup') {
    $dbName = $pdo->query("SELECT DATABASE()")->fetchColumn();
    $dump = exportDatabase($pdo, $dbName);
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="'.$dbName.'_backup_'.date('Ymd_His').'.sql"');
    header('Pragma: no-cache');
    header('Expires: 0');
    echo $dump;
    exit;
}

include 'navbar.php';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <title>Gestion SQL - Sauvegarde Base</title>
    <style>
        .backup-section {
            max-width: 600px;
            margin: 40px auto;
            background: #fff;
            padding: 24px;
            border-radius: 10px;
            box-shadow: 0 2px 10px #0001;
            text-align: center;
        }
        .backup-section button {
            background: #2980b9;
            color: #fff;
            border: none;
            padding: 12px 28px;
            font-size: 1.1em;
            border-radius: 6px;
            cursor: pointer;
            transition: background 0.3s;
        }
        .backup-section button:hover {
            background: #3498db;
        }
    </style>
</head>
<body>
<div class="backup-section">
    <h2>Sauvegarde de la base de données</h2>
    <p>Clique sur le bouton pour télécharger une sauvegarde SQL complète (structure + données).</p>
    <form method="get" action="">
        <input type="hidden" name="action" value="backup" />
        <button type="submit">Télécharger la sauvegarde SQL</button>
    </form>
</div>
</body>
</html>
