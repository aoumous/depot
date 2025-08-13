<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require 'db.php';
include 'navbar.php';

$today = new DateTime();
$dayOfWeek = (int)$today->format('N');
$startOfWeek = clone $today;
$startOfWeek->modify('-' . ($dayOfWeek - 1) . ' days');
$endOfWeek = clone $startOfWeek;
$endOfWeek->modify('+6 days');

if (isset($_GET['week'])) {
    $startOfWeek = DateTime::createFromFormat('Y-m-d', $_GET['week']);
    $endOfWeek = clone $startOfWeek;
    $endOfWeek->modify('+6 days');
}

$start_date = $startOfWeek->format('Y-m-d');
$end_date = $endOfWeek->format('Y-m-d');

$prev_week = $startOfWeek->modify('-7 days')->format('Y-m-d');
$next_week = $startOfWeek->modify('+14 days')->format('Y-m-d');
$today_date = (new DateTime())->format('Y-m-d');
$show_next = $next_week <= $today_date;

$drivers = $pdo->query("SELECT id, driver_name FROM trucks ORDER BY id ASC")->fetchAll();

$total_T = 0;
$total_L = 0;
$total_C = 0;
$total_CG = 0;
$stats = [];

foreach ($drivers as $driver) {
    $driver_id = $driver['id'];

    $stat = $pdo->prepare("SELECT 
        SUM(ventes_net_12kg) AS total_ventes,
        SUM(credit) AS total_credit,
        SUM(consignation) AS total_consignation
    FROM sales
    WHERE truck_id = ? AND sale_date BETWEEN ? AND ?");
    $stat->execute([$driver_id, $start_date, $end_date]);
    $row = $stat->fetch();

    $liv = $pdo->prepare("SELECT SUM(quantity) as total_liv FROM livraisons WHERE truck_id = ? AND date BETWEEN ? AND ?");
    $liv->execute([$driver_id, $start_date, $end_date]);
    $liv_total = $liv->fetchColumn() ?? 0;

    $T = ($row['total_ventes'] ?? 0) + ($row['total_credit'] ?? 0);
    $total_T += $T;
    $total_L += $liv_total;
    $total_C += $row['total_credit'] ?? 0;
    $total_CG += $row['total_consignation'] ?? 0;

    $stats[] = [
        'driver_name' => $driver['driver_name'],
        'driver_id' => $driver_id,
        'ventes' => $row['total_ventes'] ?? 0,
        'credit' => $row['total_credit'] ?? 0,
        'consignation' => $row['total_consignation'] ?? 0,
        'livraisons' => $liv_total,
        'T' => $T
    ];
}

$monthly_totals = array_fill(1, 12, 0);
$current_year = (int)date('Y');
$sql = "SELECT MONTH(sale_date) as month, SUM(consignation) as total
        FROM sales
        WHERE YEAR(sale_date) = ?
        GROUP BY MONTH(sale_date)";
$stmt = $pdo->prepare($sql);
$stmt->execute([$current_year]);
foreach ($stmt->fetchAll() as $row) {
    $monthly_totals[(int)$row['month']] = $row['total'];
}

$month_labels = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Statistiques Hebdomadaires</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .week-nav {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 20px auto;
            width: 90%;
        }
        .stats-table {
            width: 90%;
            margin: 20px auto;
            border-collapse: collapse;
        }
        .stats-table th, .stats-table td {
            border: 1px solid #ccc;
            padding: 10px;
            text-align: center;
        }
        .stats-table th {
            background: #007bff;
            color: #fff;
        }
        .stats-table td:first-child {
            background: #f0f8ff;
            font-weight: bold;
        }
        @media print {
            .no-print, .navbar { display: none; }
            body { margin: 0; }
        }
        .logo-print {
            width: 150px;
            margin: 20px auto;
            display: block;
        }
        .month-title {
            width: 90%;
            margin: 40px auto 10px;
            font-size: 18px;
            font-weight: bold;
        }
    </style>
</head>
<body>

<?php $start_date_obj = new DateTime($start_date); $end_date_obj = new DateTime($end_date); ?>

<div class="week-nav no-print">
    <form method="get" style="display:flex; align-items: center; gap:10px;">
        <label for="week">Jour :</label>
        <input type="date" id="week" name="week" value="<?= $start_date ?>" onchange="this.form.submit()">
        <a href="stats.php"><button type="button">🏠</button></a>
        <a href="?week=<?= $prev_week ?>"><button type="button">←</button></a>
        <?php if ($show_next): ?>
            <a href="?week=<?= $next_week ?>"><button type="button">→</button></a>
        <?php endif; ?>
    </form>
    <label>Semaine de :</label>
    <strong><?= $start_date_obj->format('d/m') ?> - <?= $end_date_obj->format('d/m') ?></strong>
    <button onclick="window.print()" style="margin-left:auto;">Imprimer</button>
</div>

<table class="stats-table">
    <thead>
        <tr>
            <th>Chauffeur</th>
            <th>TOTAL VENTES</th>
            <th>Livraisons</th>
            <th>Crédit</th>
            <th>Consignation</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($stats as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['driver_name']) ?></td>
                <td><?= $row['T'] + $row['livraisons'] ; ?></td>
                <td><a href="livraisons.php?driver_id=<?= $row['driver_id'] ?>&week=<?= $start_date ?>"><?= $row['livraisons'] ?></a></td>
                <td><a href="credit.php?driver_id=<?= $row['driver_id'] ?>&week=<?= $start_date ?>"><?= $row['credit'] ?></a></td>
                <td><a href="consignation.php?driver_id=<?= $row['driver_id'] ?>&week=<?= $start_date ?>"><?= $row['consignation'] ?></a></td>
            </tr>
        <?php endforeach; ?>
        <tr style="font-weight:bold; background:#f9f9f9;">
            <td>Total</td>
            <td><?= $total_T + $total_L ; ?></td>
            <td><?= $total_L ?></td>
            <td><?= $total_C ?></td>
            <td><?= $total_CG ?></td>
        </tr>
    </tbody>
</table>

<div class="month-title">Statistiques mensuelles de consignation</div>
<table class="stats-table">
    <thead>
        <tr>
            <th>Mois</th>
            <?php foreach ($month_labels as $label): ?>
                <th><?= $label ?></th>
            <?php endforeach; ?>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>Total</td>
            <?php for ($m = 1; $m <= 12; $m++): ?>
                <td><?= $monthly_totals[$m] ?></td>
            <?php endfor; ?>
        </tr>
    </tbody>
</table>
</body>
</html>