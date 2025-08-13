<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require 'db.php';
include 'navbar.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields = ['full_12kg', 'empty_12kg', 'foreign_bottles', 'full_3kg', 'empty_3kg'];
    $updates = [];
    $params = [];
    foreach ($fields as $field) {
        if (isset($_POST[$field]) && is_numeric($_POST[$field]) && $_POST[$field] >= 0) {
            $updates[] = "$field = ?";
            $params[] = (int)$_POST[$field];
        }
    }
    if ($updates) {
        $sql = "UPDATE warehouse_stock SET " . implode(",", $updates) . " WHERE id = 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }
    header("Location: depot.php?success=1");
    exit;
}

$stock = $pdo->query("SELECT * FROM warehouse_stock WHERE id = 1")->fetch();
$sum_3kg = $stock['full_3kg'] + $stock['empty_3kg'];
$sum_12kg_etr = $stock['full_12kg'] + $stock['empty_12kg'] + $stock['foreign_bottles'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dépôt</title>
    <style>
	html, body {
    margin: 0;
    padding: 0;
}
        body { font-family: Arial, sans-serif; background: #eaf3fb; }
        .main-wrap { max-width: 1050px; margin: 30px auto; }
        .section-title {
            font-size: 1.3em; color: #1976d2; border-left: 5px solid #1976d2;
            padding-left: 12px; margin-bottom: 14px; margin-top: 30px;
        }
        .stock-box {
            display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 30px;
        }
        .stat {
            flex: 1 1 200px;
            background: #f6fbff;
            padding: 18px 0 10px 0;
            border-left: 7px solid #1976d2;
            border-radius: 8px;
            text-align: center;
            box-shadow: 0 2px 8px #bbdefb;
            margin-bottom: 10px;
            position: relative;
        }
        .stat img {
            margin-bottom: 7px;
            object-fit: contain;
            display: block;
            margin-left: auto;
            margin-right: auto;
        }
        .stat img.big {
            width: 150px;
            height: 150px;
        }
        .stat img.small {
            width: 100px;
            height: 100px;
        }
        .stat input[type="number"] {
            font-size: 2.2em;
            color: #1976d2;
            width: 110px;
            text-align: center;
            border: none;
            background: transparent;
            border-bottom: 2px solid #1976d2;
            outline: none;
            transition: background 0.2s;
            font-weight: bold;
            letter-spacing: 2px;
            padding: 4px 0;
        }
        .stat input[type="number"]:focus {
            background: #e3f2fd;
        }
        .stat p { margin: 6px 0 0 0; color: #1976d2; font-weight: bold; }
        .stat.highlight {
            background: linear-gradient(90deg, #1976d2 70%, #42a5f5 100%);
            color: #fff;
            border-left: 7px solid #1565c0;
        }
        .stat.highlight input[type="number"] { color: #fff; border-bottom: 2px solid #fff; }
        .stat.highlight p { color: #fff; }
        .stat.highlight img { filter: drop-shadow(0 2px 4px #1565c0) brightness(1.2); }
        .update-btn {
            display: block;
            margin: 40px auto 0 auto;
            background: #1976d2;
            color: #fff;
            border: none;
            padding: 14px 40px;
            border-radius: 8px;
            font-size: 1.2em;
            font-weight: bold;
            cursor: pointer;
            box-shadow: 0 2px 8px #bbdefb;
            transition: background 0.2s;
        }
        .update-btn:hover { background: #1565c0; }
        .footer { text-align: center; color: #1976d2; margin: 60px 0 10px 0; font-size: 1em; }
        .success-msg {
            background: #c8e6c9;
            color: #256029;
            border: 1px solid #43a047;
            padding: 10px 20px;
            border-radius: 8px;
            max-width: 400px;
            margin: 20px auto 0 auto;
            text-align: center;
            font-weight: bold;
            font-size: 1.1em;
        }
        @media (max-width: 700px) {
            .stock-box { flex-direction: column; }
            .main-wrap { padding: 0 5px; }
            .stat input[type="number"] { width: 100%; font-size: 1.5em; }
        }
    </style>
    <script>
    function updateTotals() {
        var f12 = parseInt(document.getElementsByName('full_12kg')[0].value) || 0;
        var e12 = parseInt(document.getElementsByName('empty_12kg')[0].value) || 0;
        var fr = parseInt(document.getElementsByName('foreign_bottles')[0].value) || 0;
        document.getElementById('total_12kg').value = f12 + e12 + fr;

        var f3 = parseInt(document.getElementsByName('full_3kg')[0].value) || 0;
        var e3 = parseInt(document.getElementsByName('empty_3kg')[0].value) || 0;
        document.getElementById('total_3kg').value = f3 + e3;
    }
    </script>
</head>
<body>
<div class="main-wrap">
    <?php if (isset($_GET['success'])): ?>
        <div class="success-msg">Stock mis à jour avec succès !</div>
    <?php endif; ?>
    <form method="post" autocomplete="off">
        <div class="section-title">Stock 12KG + Étrangers</div>
        <div class="stock-box">
            <div class="stat">
                <img src="i/12f.png" class="big" alt="12KG Plein" title="12KG Plein">
                <input type="number" name="full_12kg" min="0" value="<?= $stock['full_12kg'] ?>" oninput="updateTotals()">
                <p>12KG Plein</p>
            </div>
            <div class="stat">
                <img src="i/12em.png" class="big" alt="12KG Vide" title="12KG Vide">
                <input type="number" name="empty_12kg" min="0" value="<?= $stock['empty_12kg'] ?>" oninput="updateTotals()">
                <p>12KG Vide</p>
            </div>
            <div class="stat">
                <img src="i/f12.png" class="big" alt="Étrangers" title="Étrangers">
                <input type="number" name="foreign_bottles" min="0" value="<?= $stock['foreign_bottles'] ?>" oninput="updateTotals()">
                <p>Étrangers</p>
            </div>
            <div class="stat highlight">
                <img src="i/12all.png" class="big" style="opacity:0.5;" alt="Total" title="Total">
                <input type="number" id="total_12kg" value="<?= $sum_12kg_etr ?>" disabled style="background:transparent;">
                <p>Total</p>
            </div>
        </div>
        <div class="section-title">Stock 3KG</div>
        <div class="stock-box">
            <div class="stat">
                <img src="i/3kf.png" class="small" alt="3KG Plein" title="3KG Plein">
                <input type="number" name="full_3kg" min="0" value="<?= $stock['full_3kg'] ?>" oninput="updateTotals()">
                <p>3KG Plein</p>
            </div>
            <div class="stat">
                <img src="i/3ke.png" class="small" alt="3KG Vide" title="3KG Vide">
                <input type="number" name="empty_3kg" min="0" value="<?= $stock['empty_3kg'] ?>" oninput="updateTotals()">
                <p>3KG Vide</p>
            </div>
            <div class="stat highlight">
                <img src="i/3all.png" class="small" style="opacity:0.5;" alt="Total 3KG" title="Total 3KG">
                <input type="number" id="total_3kg" value="<?= $sum_3kg ?>" disabled style="background:transparent;">
                <p>Total 3KG</p>
            </div>
        </div>
        <button type="submit" class="update-btn">Mettre à jour</button>
    </form>
</div>





<div class="footer">©️ <?= date('Y') ?> - Oumous Distribution</div>
<script>
updateTotals();
</script>
</body>
</html>
