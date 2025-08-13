<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
include 'db.php';
include 'navbar.php';

// Handle price update
if (isset($_POST['update_prices'])) {
    $fields = [
        'price_buy_12kg', 'price_sell_12kg',
        'price_buy_3kg', 'price_sell_3kg',
        'price_consignation', 'cons_price_buy'
    ];
    $updates = [];
    $params = [];
    foreach ($fields as $field) {
        if (isset($_POST[$field]) && $_POST[$field] !== "" && is_numeric($_POST[$field])) {
            $updates[] = "$field = ?";
            $params[] = $_POST[$field];
        }
    }
    if ($updates) {
        $sql = "UPDATE prices SET " . implode(",", $updates) . " WHERE id = 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
    }
    header("Location: ".$_SERVER['PHP_SELF']."?year=".urlencode($_GET['year']??date('Y'))."&prices=1");
    exit;
}

// Fetch prices
$prices = $pdo->query("SELECT * FROM prices WHERE id=1")->fetch();
$prix_vente_12kg = floatval($prices['price_sell_12kg'] ?? 0);
$prix_achat_12kg = floatval($prices['price_buy_12kg'] ?? 0);
$prix_vente_3kg  = floatval($prices['price_sell_3kg'] ?? 0);
$prix_achat_3kg  = floatval($prices['price_buy_3kg'] ?? 0);
$prix_consi      = floatval($prices['price_consignation'] ?? 0);
$prix_consi_achat = floatval($prices['cons_price_buy'] ?? 0);

$year = isset($_GET['year']) ? intval($_GET['year']) : date('Y');
$prevYear = $year - 1;

$months = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"];
$monthlyData = [];
$monthlyPrevData = [];

$totalVentes_liv1 = 0;
$totalVentes_all = 0;
$totalVentes3kg = 0;
$totalConsignes = 0;
$totalExpenses = 0;
$totalProfit = 0;

// Livraisons 12KG autres livreurs (for info section)
$stmt = $pdo->prepare("SELECT IFNULL(SUM(quantity),0) FROM livraisons WHERE date BETWEEN ? AND ? AND name='12KG' AND (livreur_id IS NULL OR livreur_id != 1)");
$stmt->execute(["$year-01-01", "$year-12-31"]);
$rest_livraisons_12kg = intval($stmt->fetchColumn());
$rest_livraisons_worth = $rest_livraisons_12kg * $prix_vente_12kg;

// For the graph: ventes (12kg+credit+all livraisons 12kg) for current year
$ventes_graph_current = [];
// For the graph: ventes (12kg+credit+all livraisons 12kg) for previous year
$ventes_graph_prev = [];

for ($m = 1; $m <= 12; $m++) {
    $start = "$year-" . str_pad($m, 2, '0', STR_PAD_LEFT) . "-01";
    $end = date("Y-m-t", strtotime($start));

    // Get ventes_12kg, credit, ventes_3kg, consignation
    $stmt = $pdo->prepare("SELECT 
        IFNULL(SUM(ventes_net_12kg), 0) AS ventes_12kg,
        IFNULL(SUM(credit), 0) AS credit,
        IFNULL(SUM(ventes_3kg), 0) AS ventes_3kg,
        IFNULL(SUM(consignation), 0) AS consignations
        FROM sales WHERE sale_date BETWEEN ? AND ?");
    $stmt->execute([$start, $end]);
    $row = $stmt->fetch();
    $ventes_12kg = intval($row['ventes_12kg']);
    $credit = intval($row['credit']);
    $ventes_3kg = intval($row['ventes_3kg']);
    $consignations = intval($row['consignations']);

    // All livraisons for 12KG (all livreurs, for table/graph)
    $stmt = $pdo->prepare("SELECT IFNULL(SUM(quantity), 0) FROM livraisons WHERE date BETWEEN ? AND ? ");
    $stmt->execute([$start, $end]);
    $livraisons_12kg_all = intval($stmt->fetchColumn());

    // Only livraisons for livreur_id=1 and name='12KG' (for KPIs, profit)
    $stmt = $pdo->prepare("SELECT IFNULL(SUM(quantity), 0) FROM livraisons WHERE date BETWEEN ? AND ? AND livreur_id=1");
    $stmt->execute([$start, $end]);
    $livraisons_12kg_liv1 = intval($stmt->fetchColumn());

    // Expenses
    $stmt = $pdo->prepare("SELECT IFNULL(SUM(amount),0) FROM expenses WHERE date BETWEEN ? AND ?");
    $stmt->execute([$start, $end]);
    $expenses = floatval($stmt->fetchColumn());

    // PROFIT FORMULA (margin only)
    $profit =
        ($ventes_12kg + $credit + $livraisons_12kg_liv1) * ($prix_vente_12kg - $prix_achat_12kg)
        + ($ventes_3kg * ($prix_vente_3kg - $prix_achat_3kg))
        + ($consignations * ($prix_consi - $prix_consi_achat))
        - $expenses;

    $monthlyData[] = [
        'month' => $months[$m - 1],
        'ventes_all' => $ventes_12kg + $credit + $livraisons_12kg_all, // for table/graph
        'ventes_liv1' => $ventes_12kg + $credit + $livraisons_12kg_liv1, // for KPIs
        'ventes_3kg' => $ventes_3kg,
        'consignations' => $consignations,
        'expenses' => $expenses,
        'profit' => $profit
    ];

    $totalVentes_liv1 += $ventes_12kg + $credit + $livraisons_12kg_liv1;
    $totalVentes_all += $ventes_12kg + $credit + $livraisons_12kg_all;
    $totalVentes3kg += $ventes_3kg;
    $totalConsignes += $consignations;
    $totalExpenses += $expenses;
    $totalProfit += $profit;

    // For graph: ventes (12kg+credit+all livraisons 12kg) for current year
    $ventes_graph_current[] = $ventes_12kg + $credit + $livraisons_12kg_all;

    // Previous year ventes (all livreurs, for graph/table)
    $startPrev = "$prevYear-" . str_pad($m, 2, '0', STR_PAD_LEFT) . "-01";
    $endPrev = date("Y-m-t", strtotime($startPrev));
    $stmt = $pdo->prepare("SELECT IFNULL(SUM(ventes_net_12kg), 0) AS ventes_12kg, IFNULL(SUM(credit), 0) AS credit FROM sales WHERE sale_date BETWEEN ? AND ?");
    $stmt->execute([$startPrev, $endPrev]);
    $row = $stmt->fetch();
    $ventes_12kg_prev = intval($row['ventes_12kg']);
    $credit_prev = intval($row['credit']);
    $stmt = $pdo->prepare("SELECT IFNULL(SUM(quantity), 0) FROM livraisons WHERE date BETWEEN ? AND ? AND name='12KG'");
    $stmt->execute([$startPrev, $endPrev]);
    $livraisons_12kg_prev = intval($stmt->fetchColumn());
    $ventes_graph_prev[] = $ventes_12kg_prev + $credit_prev + $livraisons_12kg_prev;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>Dashboard Annuel - <?= $year ?></title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
  <style>
    body { font-family: Arial; background: #f0f2f5; margin: 0; }
    .container {
      background: white; max-width: 1200px; margin: 20px auto; padding: 28px 25px 40px 25px;
      border-radius: 12px; box-shadow: 0 2px 16px rgba(25,118,210,0.12);
    }
    .top-bar {
      display: flex; align-items: center; justify-content: flex-start;
      gap: 18px; margin-bottom: 18px;
    }
    .year-nav-btn {
      background: #1976d2; color: white; border: none; border-radius: 50%; width: 44px; height: 44px;
      font-size: 1.5em; display: flex; align-items: center; justify-content: center; cursor: pointer;
      box-shadow: 0 2px 8px #bbdefb; transition: background 0.2s;
    }
    .year-nav-btn:hover { background: #1565c0; }
    .year-current {
      font-size: 2em; color: #1976d2; font-weight: bold; padding: 0 18px;
      border-bottom: 5px solid #1976d2; border-radius: 4px;
      letter-spacing: 2px; background: #e3f2fd;
      margin-right: 18px;
    }
    .print-btn {
      background: #1976d2; color: #fff; border: none; border-radius: 8px;
      padding: 10px 22px; font-size: 1.1em; margin-left: 15px; cursor: pointer;
      box-shadow: 0 2px 8px #bbdefb; transition: background 0.2s;
      display: flex; align-items: center; gap: 8px;
    }
    .print-btn:hover { background: #1565c0; }
    .kpis { display: flex; flex-wrap: wrap; gap: 18px; margin-bottom: 25px; }
    .kpi {
      flex: 1 1 200px; background: #e3f2fd; color: #1976d2; border-radius: 10px;
      text-align: center; padding: 18px 10px 12px 10px; box-shadow: 0 2px 8px #bbdefb;
      font-size: 1.1em; min-width: 180px;
    }
    .kpi .kpi-label { font-size: 1em; color: #1565c0; margin-bottom: 5px; }
    .kpi .kpi-value { font-size: 2em; font-weight: bold; color: #1976d2; }
    .kpi.positive { background: #c8e6c9; color: #256029; }
    .kpi.negative { background: #ffcdd2; color: #b71c1c; }
    .livraison-info {
      margin: 15px 0 30px 0; color: #1976d2; font-size: 1.13em; background: #e3f2fd; border-left: 5px solid #1976d2; padding: 10px 18px; border-radius: 8px; max-width: 440px;
    }
    table { width: 100%; border-collapse: collapse; margin-top: 30px; }
    th, td { padding: 12px; border: 1px solid #90caf9; text-align: center; }
    th { background: #1976d2; color: white; font-size: 1.07em; }
    tr:nth-child(even) { background: #f6fbff; }
    tr:hover { background: #e3f2fd; }
    .modal {
      display: none; position: fixed; top: 10%; left: 50%; transform: translateX(-50%);
      background: white; padding: 26px 30px 18px 30px; border: 1.5px solid #90caf9; box-shadow: 0 0 15px #1976d2;
      z-index: 9999; width: 700px; border-radius: 10px;
    }
    .modal table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .modal th, .modal td { padding: 8px; border: 1px solid #90caf9; text-align: center; }
    .modal h3 { margin-top: 0; }
    .close-btn { background: #d32f2f; color: white; padding: 4px 14px; border: none; cursor: pointer; float: right; border-radius: 5px; }
    .trend-up { color: #388e3c; font-weight: bold; }
    .trend-down { color: #d32f2f; font-weight: bold; }
    .trend-flat { color: #888; font-weight: bold; }
    .cell-link { color: #1976d2; text-decoration: underline; cursor: pointer; font-weight:bold;}
    .export-btn {
      background: #1976d2; color: #fff; border: none; border-radius: 6px; padding: 8px 20px; font-size: 1em;
      margin: 8px 10px 0 0; cursor: pointer; transition: background 0.2s;
    }
    .export-btn:hover { background: #1565c0; }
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
    .prices-form {
      background:#f6fbff;max-width:600px;margin:40px auto 40px auto;padding:25px 30px 18px 30px;border-radius:10px;box-shadow:0 2px 8px #bbdefb;
    }
    @media (max-width: 900px) {
      .container { padding: 10px 2vw; }
      .modal { width: 98vw; left: 1vw; transform: none; }
      .kpis { flex-direction: column; }
      .top-bar { gap: 10px; }
    }
    @media (max-width: 600px) {
      table, th, td { font-size: 0.93em; }
      .modal { font-size: 0.93em; }
      .year-nav-btn { width: 36px; height: 36px; font-size: 1.3em; }
      .year-current { font-size: 1.2em; padding: 0 6px; }
      .print-btn { font-size: 1em; padding: 7px 10px; }
    }
  </style>
</head>
<body>
<div class="container">
  <div class="top-bar">
    <a href="?year=<?= $year - 1 ?>" class="year-nav-btn" title="Année précédente"><i class="fa-solid fa-chevron-left"></i></a>
    <span class="year-current"><?= $year ?></span>
    <?php if ($year < date('Y')): ?>
      <a href="?year=<?= $year + 1 ?>" class="year-nav-btn" title="Année suivante"><i class="fa-solid fa-chevron-right"></i></a>
    <?php endif; ?>
    <button class="print-btn" onclick="window.print()" title="Imprimer"><i class="fa-solid fa-print"></i> Imprimer</button>
    <button class="export-btn" onclick="exportTableToCSV('stats-<?= $year ?>.csv')" title="Exporter CSV"><i class="fa-solid fa-file-csv"></i> Exporter CSV</button>
  </div>



  <div class="kpis">
    <div class="kpi"><div class="kpi-label">Total Ventes <br>(+ Said allogaz)</div><div class="kpi-value"><?= $totalVentes_liv1 ?></div></div>
    <div class="kpi"><div class="kpi-label">Total Ventes 3kg</div><div class="kpi-value"><?= $totalVentes3kg ?></div></div>
    <div class="kpi"><div class="kpi-label">Consignations</div><div class="kpi-value"><?= $totalConsignes ?></div></div>
    <div class="kpi"><div class="kpi-label">Dépenses</div><div class="kpi-value"><?= number_format($totalExpenses,2) ?></div></div>
    <div class="kpi <?= $totalProfit >= 0 ? 'positive' : 'negative' ?>"><div class="kpi-label">Bénéfice</div><div class="kpi-value"><?= number_format($totalProfit,2) ?></div></div>
  </div>

  <div class="livraison-info">
    <strong>Livraisons 12KG autres livreurs&nbsp;:</strong>
    <?= $rest_livraisons_12kg ?> bouteilles<br>
    <strong><br>Valeur à prix vente 12KG&nbsp;:</strong>
    <?= number_format($rest_livraisons_worth,2) ?> DH
  </div>

  <table id="statsTable">
    <thead>
      <tr>
        <th>Mois</th>
        <th>Ventes </th>
        <th>Ventes 3kg</th>
        <th>Consignations</th>
        <th>Dépenses</th>
        <th>Bénéfice</th>
        <th>Écart vs Mois Préc.</th>
      </tr>
    </thead>
    <tbody>
      <?php foreach ($monthlyData as $i => $data):
        $current = $data['profit'];
        $prev = $i > 0 ? $monthlyData[$i - 1]['profit'] : 0;
        $diff = $prev == 0 ? 0 : round((($current - $prev) / $prev) * 100);
        $icon = $diff > 0 ? "<span class='trend-up' title='Hausse'>↑</span>" : ($diff < 0 ? "<span class='trend-down' title='Baisse'>↓</span>" : "<span class='trend-flat' title='Stable'>→</span>");
        $profitClass = $data['profit'] >= 0 ? 'positive' : 'negative';
      ?>
        <tr>
          <td><?= $data['month'] ?></td>
          <td><?= $data['ventes_all'] ?></td>
          <td><?= $data['ventes_3kg'] ?></td>
          <td><?= $data['consignations'] ?></td>
          <td><?= number_format($data['expenses'],2) ?></td>
          <td class="<?= $profitClass ?>"><?= number_format($data['profit'],2) ?></td>
          <td><?= $icon . " " . abs($diff) . "%" ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot>
      <tr style="background:#e3f2fd; font-weight:bold;">
        <td>Total Annuel</td>
        <td><?= $totalVentes_all ?></td>
        <td><?= $totalVentes3kg ?></td>
        <td><?= $totalConsignes ?></td>
        <td><?= number_format($totalExpenses,2) ?></td>
        <td><?= number_format($totalProfit,2) ?></td>
        <td></td>
      </tr>
    </tfoot>
  </table>

  <canvas id="chart" height="110" style="margin-top: 40px;"></canvas>
</div>

<!-- Prices update section -->
<div class="section-title" style="margin-top: 50px; color:#1976d2; font-size:1.3em; border-left: 5px solid #1976d2; padding-left: 12px;">Modifier les prix</div>
<form method="post" autocomplete="off" class="prices-form">
    <table style="width:100%;border-collapse:collapse;">
        <tr>
            <td style="padding:8px 0;font-weight:bold;color:#1976d2;">Achat 12KG</td>
            <td><input type="number" step="0.01" min="0" name="price_buy_12kg" value="<?= htmlspecialchars($prices['price_buy_12kg'] ?? '') ?>" style="font-size:1.1em;width:90px;text-align:center;"></td>
            <td style="padding-left:10px;">DH</td>
        </tr>
        <tr>
            <td style="padding:8px 0;font-weight:bold;color:#1976d2;">Vente 12KG</td>
            <td><input type="number" step="0.01" min="0" name="price_sell_12kg" value="<?= htmlspecialchars($prices['price_sell_12kg'] ?? '') ?>" style="font-size:1.1em;width:90px;text-align:center;"></td>
            <td style="padding-left:10px;">DH</td>
        </tr>
        <tr>
            <td style="padding:8px 0;font-weight:bold;color:#1976d2;">Achat 3KG</td>
            <td><input type="number" step="0.01" min="0" name="price_buy_3kg" value="<?= htmlspecialchars($prices['price_buy_3kg'] ?? '') ?>" style="font-size:1.1em;width:90px;text-align:center;"></td>
            <td style="padding-left:10px;">DH</td>
        </tr>
        <tr>
            <td style="padding:8px 0;font-weight:bold;color:#1976d2;">Vente 3KG</td>
            <td><input type="number" step="0.01" min="0" name="price_sell_3kg" value="<?= htmlspecialchars($prices['price_sell_3kg'] ?? '') ?>" style="font-size:1.1em;width:90px;text-align:center;"></td>
            <td style="padding-left:10px;">DH</td>
        </tr>
        <tr>
            <td style="padding:8px 0;font-weight:bold;color:#1976d2;">Prix Consignation</td>
            <td><input type="number" step="0.01" min="0" name="price_consignation" value="<?= htmlspecialchars($prices['price_consignation'] ?? '') ?>" style="font-size:1.1em;width:90px;text-align:center;"></td>
            <td style="padding-left:10px;">DH</td>
        </tr>
        <tr>
            <td style="padding:8px 0;font-weight:bold;color:#1976d2;">Prix Achat Consignation</td>
            <td><input type="number" step="0.01" min="0" name="cons_price_buy" value="<?= htmlspecialchars($prices['cons_price_buy'] ?? '') ?>" style="font-size:1.1em;width:90px;text-align:center;"></td>
            <td style="padding-left:10px;">DH</td>
        </tr>
    </table>
    <button type="submit" name="update_prices" class="export-btn" style="margin-top:20px;">Mettre à jour les prix</button>
    <?php if (isset($_GET['prices'])): ?>
        <div class="success-msg" style="margin-top:10px;">Prix mis à jour avec succès !</div>
    <?php endif; ?>
</form>

<div class="footer">©️ <?= date('Y') ?> - Oumous Distribution</div>

<script>
const ctx = document.getElementById('chart').getContext('2d');
const chart = new Chart(ctx, {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_column($monthlyData, 'month')) ?>,
    datasets: [
      {
        label: 'Ventes <?= $year ?>',
        data: <?= json_encode($ventes_graph_current) ?>,
        backgroundColor: 'rgba(54, 162, 235, 0.8)'
      },
      {
        label: 'Ventes  <?= $prevYear ?>',
        data: <?= json_encode($ventes_graph_prev) ?>,
        backgroundColor: 'rgba(255, 206, 86, 0.8)'
      }
    ]
  },
  options: {
    responsive: true,
    plugins: {
      tooltip: {
        callbacks: {
          label: function(context) {
            return context.dataset.label + ': ' + context.parsed.y;
          }
        }
      }
    },
    scales: {
      y: { beginAtZero: true }
    }
  }
});

// Export to CSV
function exportTableToCSV(filename) {
    var csv = [];
    var rows = document.querySelectorAll("#statsTable tr");
    for (var i = 0; i < rows.length; i++) {
        var row = [], cols = rows[i].querySelectorAll("td, th");
        for (var j = 0; j < cols.length; j++)
            row.push('"' + cols[j].innerText.replace(/"/g, '""') + '"');
        csv.push(row.join(","));
    }
    var csvFile = new Blob([csv.join("\n")], {type: "text/csv"});
    var downloadLink = document.createElement("a");
    downloadLink.download = filename;
    downloadLink.href = window.URL.createObjectURL(csvFile);
    downloadLink.style.display = "none";
    document.body.appendChild(downloadLink);
    downloadLink.click();
}
</script>
</body>
</html>
