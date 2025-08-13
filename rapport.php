<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require 'db.php';
include 'navbar.php';

// Récupération du camion
$truck_id = isset($_GET['truck']) ? (int)$_GET['truck'] : 0;
if ($truck_id <= 0) die("Camion non spécifié.");

$truck = $pdo->prepare("SELECT * FROM trucks WHERE id = ?");
$truck->execute([$truck_id]);
$truck = $truck->fetch(PDO::FETCH_ASSOC);
if (!$truck) die("Camion introuvable.");

// Filtrage du mois
$month = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month']) ? $_GET['month'] : date('Y-m');
$dt = DateTime::createFromFormat('Y-m', $month);
$prevMonth = $dt->modify('-1 month')->format('Y-m');
$dt = DateTime::createFromFormat('Y-m', $month);
$nextMonth = $dt->modify('+1 month')->format('Y-m');
$startDate = $month . '-01';
$endDate = date('Y-m-t', strtotime($startDate));

// Pagination
$perPage = 7;
$page = isset($_GET['page']) && ctype_digit($_GET['page']) && $_GET['page'] > 0 ? (int)$_GET['page'] : 1;
$daysInMonth = date('t', strtotime($startDate));
$totalRows = $daysInMonth;
$totalPages = ceil($totalRows / $perPage);
$offset = ($page - 1) * $perPage;

// Préparer les jours à afficher sur cette page
$days = [];
for ($i = 1 + $offset; $i <= min($offset + $perPage, $daysInMonth); $i++) {
    $date = sprintf('%s-%02d', $month, $i);
    $days[] = $date;
}

// Récupérer TOUTES les données du mois pour le calcul des totaux
$allDays = [];
for ($i = 1; $i <= $daysInMonth; $i++) {
    $date = sprintf('%s-%02d', $month, $i);
    $allDays[] = $date;
}

// Ventes
$stmt = $pdo->prepare("
    SELECT sale_date, ventes_net_12kg, credit, consignation
    FROM sales
    WHERE truck_id = :truck_id AND sale_date BETWEEN :start AND :end
");
$stmt->execute(['truck_id' => $truck_id, 'start' => $startDate, 'end' => $endDate]);
$sales = [];
foreach ($stmt as $row) {
    $sales[$row['sale_date']] = [
        'ventes_net_12kg' => (int)$row['ventes_net_12kg'],
        'credit' => (int)$row['credit'],
        'consignation' => (int)$row['consignation']
    ];
}

// Livraisons
$stmt = $pdo->prepare("
    SELECT date, SUM(quantity) as qte
    FROM livraisons
    WHERE truck_id = :truck_id AND date BETWEEN :start AND :end
    GROUP BY date
");
$stmt->execute(['truck_id' => $truck_id, 'start' => $startDate, 'end' => $endDate]);
$livraisons = [];
foreach ($stmt as $row) {
    $livraisons[$row['date']] = (int)$row['qte'];
}

// Dépenses
$stmt = $pdo->prepare("
    SELECT e.date, SUM(e.amount) as total
    FROM expenses e
    JOIN sales s ON e.sale_id = s.id
    WHERE s.truck_id = :truck_id AND e.date BETWEEN :start AND :end
    GROUP BY e.date
");
$stmt->execute(['truck_id' => $truck_id, 'start' => $startDate, 'end' => $endDate]);
$expenses = [];
foreach ($stmt as $row) {
    $expenses[$row['date']] = (float)$row['total'];
}

// Calcul des totaux pour tout le mois
$total_ventes = $total_credit = $total_consign = $total_livraisons = $total_depenses = 0;
foreach ($allDays as $date) {
    $total_ventes += isset($sales[$date]) ? $sales[$date]['ventes_net_12kg'] : 0;
    $total_credit += isset($sales[$date]) ? $sales[$date]['credit'] : 0;
    $total_consign += isset($sales[$date]) ? $sales[$date]['consignation'] : 0;
    $total_livraisons += isset($livraisons[$date]) ? $livraisons[$date] : 0;
    $total_depenses += isset($expenses[$date]) ? $expenses[$date] : 0;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <title>Rapport camion - <?= htmlspecialchars($truck['driver_name']) ?></title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f7f9fb;
            margin: 0;
            padding: 0;
        }
        .rapport-container {
            max-width: 950px;
            margin: 40px auto 0 auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 4px 24px #0001;
            padding: 32px 24px 24px 24px;
        }
        h1 {
            text-align: center;
            color: #2c3e50;
            margin-bottom: 18px;
            font-size: 2em;
        }
        .nav-months {
            text-align:left;
            margin-bottom: 18px;
        }
        .nav-months a {
            display: inline-block;
            background: #2980b9;
            color: #fff;
            padding: 8px 22px;
            border-radius: 6px;
            margin-right: 10px;
            text-decoration: none;
            font-weight: bold;
            box-shadow: 0 2px 8px #2980b955;
            transition: background 0.2s;
        }
        .nav-months a:hover { background: #3498db; }
        .print-btn {
            float: right;
            background: #27ae60;
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 8px 22px;
            font-size: 1em;
            font-weight: bold;
            cursor: pointer;
            margin-bottom: 18px;
            box-shadow: 0 2px 8px #27ae6055;
            transition: background 0.2s;
        }
        .print-btn:hover { background: #16a085; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 0;
            background: #fff;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: 0 2px 10px #0001;
        }
        th, td {
            border: 1px solid #e0e0e0;
            padding: 10px 8px;
            text-align: center;
        }
        th {
            background: #2980b9;
            color: white;
            font-weight: 600;
            letter-spacing: 1px;
        }
        tr:nth-child(even) { background: #f2f6fa; }
        tr:hover { background: #eaf6ff; }
        tfoot td {
            background: #fbeec1;
            color: #b9770e;
            font-weight: bold;
            font-size: 1.08em;
        }
        .pagination {
            text-align:center;
            margin: 28px 0 0 0;
        }
        .pagination a, .pagination span {
            display: inline-block;
            margin: 0 3px;
            padding: 7px 15px;
            border-radius: 5px;
            background: #eee;
            color: #2980b9;
            text-decoration: none;
            font-weight: bold;
            border: 1px solid #2980b9;
            transition: background 0.2s, color 0.2s;
        }
        .pagination .active {
            background: #2980b9;
            color: #fff;
        }
        .pagination a:hover { background: #3498db; color: #fff; }
        @media (max-width: 700px) {
            .rapport-container { padding: 12px 2vw; }
            table, th, td { font-size: 0.95em; }
            h1 { font-size: 1.2em; }
            .nav-months a, .print-btn { padding: 7px 10px; font-size: 0.95em; }
        }
        @media print {
            body { background: #fff; }
            .rapport-container { box-shadow: none; }
            .nav-months, .pagination, .print-btn { display: none !important; }
            th, td, tfoot td { color: #222 !important; background: #fff !important; }
        }
    </style>
</head>
<body>
<div class="rapport-container">
    <h1>
        Rapport du mois <?= htmlspecialchars($month) ?><br>
        <span style="font-size:0.8em; color:#888;">
            Camion : <?= htmlspecialchars($truck['driver_name']) ?> (<?= htmlspecialchars($truck['matricule']) ?>)
        </span>
    </h1>

    <div class="nav-months">
        <a href="?truck=<?= $truck_id ?>&month=<?= $prevMonth ?>">&#8592; Mois précédent</a>
        <a href="?truck=<?= $truck_id ?>&month=<?= $nextMonth ?>">Mois suivant &#8594;</a>
        <button class="print-btn" onclick="printFullTable()">Imprimer le tableau complet</button>
    </div>

    <div id="rapport-table-wrap">
    <table id="rapport-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Ventes 12kg</th>
                <th>Crédit</th>
                <th>Consignation</th>
                <th>Livraisons</th>
                <th>Dépenses</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($days as $date): ?>
            <tr>
                <td><?= $date ?></td>
                <td><?= isset($sales[$date]) ? $sales[$date]['ventes_net_12kg'] : 0 ?></td>
                <td><?= isset($sales[$date]) ? $sales[$date]['credit'] : 0 ?></td>
                <td><?= isset($sales[$date]) ? $sales[$date]['consignation'] : 0 ?></td>
                <td><?= isset($livraisons[$date]) ? $livraisons[$date] : 0 ?></td>
                <td><?= isset($expenses[$date]) ? number_format($expenses[$date], 2, ',', ' ') : 0 ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td>Total mois</td>
                <td><?= number_format($total_ventes, 0, ',', ' ') ?></td>
                <td><?= number_format($total_credit, 0, ',', ' ') ?></td>
                <td><?= number_format($total_consign, 0, ',', ' ') ?></td>
                <td><?= number_format($total_livraisons, 0, ',', ' ') ?></td>
                <td><?= number_format($total_depenses, 2, ',', ' ') ?></td>
            </tr>
        </tfoot>
    </table>
    </div>

    <div class="pagination">
        <?php if ($page > 1): ?>
            <a href="?truck=<?= $truck_id ?>&month=<?= $month ?>&page=<?= $page-1 ?>">&laquo; Précédent</a>
        <?php endif; ?>
        <?php for ($p=1; $p<=$totalPages; $p++): ?>
            <?php if ($p == $page): ?>
                <span class="active"><?= $p ?></span>
            <?php else: ?>
                <a href="?truck=<?= $truck_id ?>&month=<?= $month ?>&page=<?= $p ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
        <?php if ($page < $totalPages): ?>
            <a href="?truck=<?= $truck_id ?>&month=<?= $month ?>&page=<?= $page+1 ?>">Suivant &raquo;</a>
        <?php endif; ?>
    </div>
</div>
<script>
function printFullTable() {
    // On récupère toutes les données du mois pour l'impression
    // On génère le tableau complet côté JS pour l'impression
    var allRows = <?php
        $rows = '';
        foreach ($allDays as $date) {
            $rows .= '<tr>';
            $rows .= '<td>'.$date.'</td>';
            $rows .= '<td>'.(isset($sales[$date]) ? $sales[$date]['ventes_net_12kg'] : 0).'</td>';
            $rows .= '<td>'.(isset($sales[$date]) ? $sales[$date]['credit'] : 0).'</td>';
            $rows .= '<td>'.(isset($sales[$date]) ? $sales[$date]['consignation'] : 0).'</td>';
            $rows .= '<td>'.(isset($livraisons[$date]) ? $livraisons[$date] : 0).'</td>';
            $rows .= '<td>'.(isset($expenses[$date]) ? number_format($expenses[$date], 2, ',', ' ') : 0).'</td>';
            $rows .= '</tr>';
        }
        echo json_encode($rows);
    ?>;
    var tfoot = <?php
        $tfoot = '<tr>';
        $tfoot .= '<td>Total mois</td>';
        $tfoot .= '<td>'.number_format($total_ventes, 0, ',', ' ').'</td>';
        $tfoot .= '<td>'.number_format($total_credit, 0, ',', ' ').'</td>';
        $tfoot .= '<td>'.number_format($total_consign, 0, ',', ' ').'</td>';
        $tfoot .= '<td>'.number_format($total_livraisons, 0, ',', ' ').'</td>';
        $tfoot .= '<td>'.number_format($total_depenses, 2, ',', ' ').'</td>';
        $tfoot .= '</tr>';
        echo json_encode($tfoot);
    ?>;
    var head = document.querySelector('#rapport-table thead').outerHTML;
    var printWindow = window.open('', '', 'width=1000,height=700');
    printWindow.document.write('<html><head><title>Impression rapport</title>');
    printWindow.document.write('<style>body{font-family:Arial,sans-serif;}table{width:100%;border-collapse:collapse;}th,td{border:1px solid #ccc;padding:8px;text-align:center;}th{background:#2980b9;color:#fff;}tfoot td{background:#fbeec1;color:#b9770e;font-weight:bold;}tr:nth-child(even){background:#f2f6fa;}tr:hover{background:#eaf6ff;}</style>');
    printWindow.document.write('</head><body>');
    printWindow.document.write('<h2>Rapport du mois <?= htmlspecialchars($month) ?> - Camion <?= htmlspecialchars($truck['driver_name']) ?> (<?= htmlspecialchars($truck['matricule']) ?>)</h2>');
    printWindow.document.write('<table>'+head+'<tbody>'+allRows+'</tbody><tfoot>'+tfoot+'</tfoot></table>');
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
}
</script>
</body>
</html>
