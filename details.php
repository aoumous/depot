<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require 'db.php';

$truck_id = $_GET['truck_id'] ?? null;
$date = $_GET['date'] ?? null;

if (!$truck_id || !$date) {
    echo "Paramètres manquants.";
    exit;
}

// Fetch prices
$prix_12kg = 47.5;
$prix_3kg = 20;
$prix_consignation = 50;
$prices = $pdo->query("SELECT * FROM prices LIMIT 1")->fetch();
if ($prices) {
    $prix_12kg = $prices['price_sell_12kg'];
    $prix_3kg = $prices['price_sell_3kg'];
    $prix_consignation = $prices['price_consignation'];
}

// Truck info
$truck = $pdo->prepare("SELECT * FROM trucks WHERE id = ?");
$truck->execute([$truck_id]);
$truck = $truck->fetch();

// Sale info
$sale = $pdo->prepare("SELECT * FROM sales WHERE truck_id = ? AND sale_date = ?");
$sale->execute([$truck_id, $date]);
$sale = $sale->fetch();

// Expenses
$expenses = [];
$total_expenses = 0;
if ($sale) {
    $stmt = $pdo->prepare("SELECT * FROM expenses WHERE sale_id = ?");
    $stmt->execute([$sale['id']]);
    $expenses = $stmt->fetchAll();
    foreach ($expenses as $e) {
        $total_expenses += $e['amount'];
    }
}

// Chargement
$total_chargement = $sale ? ($sale['usine_load'] + $sale['depot_load']) : 0;

// Livraisons
$livraisons = [];
$total_livraison = 0;
if ($sale) {
    $stmt = $pdo->prepare("SELECT l.*, lv.nom as livreur_nom FROM livraisons l 
                           LEFT JOIN livreurs lv ON l.livreur_id = lv.id 
                           WHERE l.sale_id = ?");
    $stmt->execute([$sale['id']]);
    $livraisons = $stmt->fetchAll();
    foreach ($livraisons as $l) {
        $total_livraison += $l['quantity'];
    }
}

// Avance & Différence étrangères
$avance_amount = null;
$diff_etrangere = null;
$benefice = null;
if ($sale) {
    $stmt = $pdo->prepare("SELECT * FROM avances WHERE sale_id = ?");
    $stmt->execute([$sale['id']]);
    $avance_data = $stmt->fetch();
    if ($avance_data) {
        $avance_amount = $avance_data['avance_amount'];
        $diff_etrangere = $avance_data['difference_etrangeres'];
    }

    $benefice = (
        ($sale['ventes_net_12kg'] * $prix_12kg)
        + ($sale['ventes_3kg'] * $prix_3kg)
        + ($sale['consignation'] * $prix_consignation)
        + ($diff_etrangere ?? 0)
        - $total_expenses
        - ($avance_amount ?? 0)
    );
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Détails du camion</title>
    <style>
        @media print {
            body { background: #fff; }
            .print-btn, .navbar { display: none !important; }
            .invoice-box { box-shadow: none; }
            html, body { width: 210mm; height: 297mm; }
            .invoice-box { max-width: 100%; width: 100%; padding: 0 10mm; }
        }
        body { font-family: Arial, sans-serif; background: #eaf3fb; }
        .invoice-box {
            max-width: 900px; margin: 40px auto; padding: 32px 40px 40px 40px;
            background: #fff; box-shadow: 0 2px 12px #b3c6e7;
            border-radius: 12px; position: relative;
        }
        .header-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 28px;
        }
        .logo { height: 100px; }
        .print-btn {
            background: #1976d2;
            color: #fff;
            border: none;
            border-radius: 6px;
            font-weight: bold;
            font-size: 1em;
            padding: 10px 22px;
            cursor: pointer;
            transition: background 0.2s;
            margin-left: 20px;
        }
        .print-btn:hover { background: #0d47a1; }
        .title { font-size: 26px; font-weight: bold; color: #1565c0; margin-bottom: 12px; }
        .subtitle { font-size: 18px; color: #1976d2; margin-bottom: 8px; }
        .summary-table th, .summary-table td { padding: 8px 10px; }
        table { width: 100%; margin-bottom: 20px; border-collapse: collapse; background: #f6fbff; }
        th, td { padding: 8px; text-align: left; border: 1px solid #bbdefb; }
        th { background: #1976d2; color: #fff; }
        .total { font-weight: bold; color: #1565c0; }
        .text-right { text-align: right; }
        .right-section { text-align: right; margin-top: 30px; }
        .section-title { color: #1976d2; font-size: 20px; margin-top: 30px; }
        .facture-info { color: #555; margin-bottom: 18px; }
        .no-data { color: #999; font-style: italic; }
    </style>
</head>
<body>
<?php include 'navbar.php'; ?>
<div class="invoice-box">
    <div class="header-bar">
        <img src="logo.png" alt="Logo" class="logo">
        <button class="print-btn" onclick="window.print()">🖨️ Imprimer</button>
    </div>
    <div class="title">Facture du camion : <?= htmlspecialchars($truck['driver_name'] ?? '') ?></div>
    <div class="facture-info">
        <strong>Date :</strong> <?= htmlspecialchars($date) ?>
    </div>

    <div class="section-title">Résumé de la vente</div>
	<BR><BR>
    <?php if ($sale): ?>
    <table class="summary-table">
        <?php
        // Only show if value is not empty and not zero
        function show_row($label, $value) {
            if (!is_null($value) && $value !== "" && $value != 0) {
                echo "<tr><th>{$label}</th><td>" . htmlspecialchars($value) . "</td></tr>";
            }
        }
        show_row("Chargement Usine", $sale['usine_load']);
        show_row("Chargement Dépôt", $sale['depot_load']);
        show_row("<br>►Total Chargement", $total_chargement);
        show_row("Ventes 12KG (hors crédit)", $sale['ventes_net_12kg']);
        show_row("Ventes 3KG", $sale['ventes_3kg']);
        show_row("Crédit", $sale['credit']);
        show_row("Consignation", $sale['consignation']);
        show_row("Retour Plein", $sale['returned_full']);
        show_row("Retour Endommagé", $sale['damaged']);
        show_row("Bouteilles Étrangères", $sale['foreign_bottles'] ?? 0);
        ?>
    </table>
    <?php else: ?>
        <p class="no-data">Aucune vente enregistrée pour ce jour.</p>
    <?php endif; ?>

    <div class="section-title">Livraisons</div>
    <?php if (count($livraisons) > 0): ?>
    <table>
        <thead><tr><th>Client</th><th>Produit</th><th>Quantité</th></tr></thead>
        <tbody>
        <?php foreach ($livraisons as $l): ?>
            <tr>
                <td><?= htmlspecialchars($l['livreur_nom']) ?></td>
                <td><?= htmlspecialchars($l['name']) ?></td>
                <td><?= (int)$l['quantity'] ?></td>
            </tr>
        <?php endforeach; ?>
        <tr><td class="total">Total</td><td></td><td class="total"><?= (int)$total_livraison ?></td></tr>
        </tbody>
    </table>
    <?php else: ?>
        <p class="no-data">Aucune livraison enregistrée pour cette vente.</p>
    <?php endif; ?>

    <div class="section-title">Dépenses</div>
    <?php if (count($expenses) > 0): ?>
    <table>
        <thead><tr><th>Description</th><th class="text-right">Montant</th></tr></thead>
        <tbody>
        <?php foreach ($expenses as $e): ?>
            <tr>
                <td><?= htmlspecialchars($e['label']) ?></td>
                <td class="text-right"><?= number_format($e['amount'], 2) ?> MAD</td>
            </tr>
        <?php endforeach; ?>
        <tr><td class="total">Total</td><td class="text-right total"><?= number_format($total_expenses, 2) ?> MAD</td></tr>
        </tbody>
    </table>
    <?php else: ?>
        <p class="no-data">Aucune dépense enregistrée pour ce jour.</p>
    <?php endif; ?>

    <div class="section-title">Avance & Différence étrangères</div>
    <?php if (($avance_amount ?? 0) > 0 || ($diff_etrangere ?? 0) > 0): ?>
    <table>
        <thead><tr><th>Type</th><th class="text-right">Montant</th></tr></thead>
        <tbody>
            <?php if (($avance_amount ?? 0) > 0): ?>
            <tr><td>Avance</td><td class="text-right"><?= number_format($avance_amount, 2) ?> MAD</td></tr>
            <?php endif; ?>
            <?php if (($diff_etrangere ?? 0) > 0): ?>
            <tr><td>Diff. étrangères</td><td class="text-right"><?= number_format($diff_etrangere, 2) ?> MAD</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <?php else: ?>
        <p class="no-data">Aucune avance ou différence enregistrée pour ce jour.</p>
    <?php endif; ?>

    <div class="right-section">
        <div class="section-title">Bénéfice net</div>
        <p class="total" style="font-size: 22px; color: green;">
            <?= number_format($benefice ?? 0, 2) ?> MAD
        </p>
    </div>
</div>
</body>
</html>
