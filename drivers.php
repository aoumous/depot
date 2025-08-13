<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require 'db.php';
include 'navbar.php';

// --- FILTRAGE & NAVIGATION ---
$now = new DateTime();
$defaultMonth = $now->format('Y-m');
$selectedView = $_GET['view'] ?? 'month'; // 'month' ou 'year'
$selectedMonth = isset($_GET['month']) && preg_match('/^\d{4}-\d{2}$/', $_GET['month'])
    ? $_GET['month'] : $defaultMonth;
$selectedYear = isset($_GET['year']) && preg_match('/^\d{4}$/', $_GET['year'])
    ? $_GET['year'] : $now->format('Y');

// Navigation mois précédent/suivant
if ($selectedView === 'month') {
    $dt = DateTime::createFromFormat('Y-m', $selectedMonth);
    $prevMonth = $dt->modify('-1 month')->format('Y-m');
    $dt = DateTime::createFromFormat('Y-m', $selectedMonth);
    $nextMonth = $dt->modify('+1 month')->format('Y-m');
}

// Gestion des dates de filtre et du titre
if ($selectedView === 'month') {
    $startDate = $selectedMonth . '-01';
    $endDate = date('Y-m-t', strtotime($startDate));
    $dt = DateTime::createFromFormat('Y-m-d', $startDate);
    $moisStr = ucfirst($dt->format('F'));
    $moisStr = [
        'January'=>'janvier','February'=>'février','March'=>'mars','April'=>'avril','May'=>'mai','June'=>'juin',
        'July'=>'juillet','August'=>'août','September'=>'septembre','October'=>'octobre','November'=>'novembre','December'=>'décembre'
    ][$moisStr] ?? $moisStr;
    $titrePeriode = "Activité de $moisStr " . $dt->format('Y');
} else {
    $startDate = $selectedYear . '-01-01';
    $endDate = $selectedYear . '-12-31';
    $titrePeriode = "Activité de l'année $selectedYear";
}

// --- TABLEAU ACTIVITÉ ---
$sql = "
    SELECT 
        t.driver_name,
        COALESCE(SUM(s.ventes_net_12kg), 0) AS ventes,
        COALESCE(SUM(s.credit), 0) AS credit,
        COALESCE(l.total_livraison, 0) AS livraisons,
        COALESCE(SUM(s.consignation), 0) AS consignation,
        COALESCE(SUM(s.ventes_net_12kg), 0) + COALESCE(SUM(s.credit), 0) + COALESCE(l.total_livraison, 0) AS total
    FROM trucks t
    LEFT JOIN sales s
        ON s.truck_id = t.id
        AND s.sale_date BETWEEN :start AND :end
    LEFT JOIN (
        SELECT 
            truck_id,
            SUM(quantity) AS total_livraison
        FROM livraisons
        WHERE date BETWEEN :start AND :end
        GROUP BY truck_id
    ) l ON t.id = l.truck_id
    GROUP BY t.id
    HAVING total > 0
    ORDER BY total DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute(['start' => $startDate, 'end' => $endDate]);
$results = $stmt->fetchAll();

// --- TABLEAU DÉPENSES PAR CHAUFFEUR ---
$sql_expenses = "
    SELECT 
        t.driver_name,
        SUM(e.amount) AS total_expenses,
        COUNT(e.id) AS nb_expenses
    FROM trucks t
    JOIN sales s ON s.truck_id = t.id
    JOIN expenses e ON e.sale_id = s.id
        AND e.date BETWEEN :start AND :end
    GROUP BY t.id
    HAVING total_expenses > 0
    ORDER BY total_expenses DESC
";
$stmt_expenses = $pdo->prepare($sql_expenses);
$stmt_expenses->execute(['start' => $startDate, 'end' => $endDate]);
$expenses_results = $stmt_expenses->fetchAll();

// --- RÉPARTITION DÉPENSES PAR CHAUFFEUR ---
$sql_expenses_details = "
    SELECT t.driver_name, UPPER(e.label) AS label, SUM(e.amount) as amount
    FROM trucks t
    JOIN sales s ON s.truck_id = t.id
    JOIN expenses e ON e.sale_id = s.id AND e.date BETWEEN :start AND :end
    GROUP BY t.driver_name, label
";
$stmt_expenses_details = $pdo->prepare($sql_expenses_details);
$stmt_expenses_details->execute(['start' => $startDate, 'end' => $endDate]);
$expenses_details = [];
foreach ($stmt_expenses_details->fetchAll() as $row) {
    $driver = $row['driver_name'];
    $label = $row['label'] ?: 'AUTRE';
    $expenses_details[$driver][$label] = (float)$row['amount'];
}

// Années disponibles pour le sélecteur année
$currentYear = (int)date('Y');
$years = range($currentYear, $currentYear - 5);
?>

<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title><?= htmlspecialchars($titrePeriode) ?></title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <style>
    body {
      font-family: 'Segoe UI', Arial, sans-serif;
      background: #f7f9fb;
      margin: 0;
      padding: 0;
    }
    .container {
      max-width: 1050px;
      margin: 40px auto;
      background: #fff;
      border-radius: 10px;
      box-shadow: 0 4px 24px #0001;
      padding: 32px 24px 24px 24px;
    }
    h1, h2 {
      text-align: center;
      color: #2c3e50;
      margin-bottom: 12px;
    }
    h2 {
      margin-top: 40px;
      color: #b9770e;
    }
    .periode {
      text-align: center;
      color: #7f8c8d;
      font-size: 1.1em;
      margin-bottom: 25px;
    }
    form {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 14px;
      margin-bottom: 24px;
      flex-wrap: wrap;
    }
    label {
      font-weight: 500;
      color: #34495e;
    }
    select, input[type="month"], input[type="radio"] {
      border: 1px solid #ccc;
      border-radius: 5px;
      padding: 6px 10px;
      font-size: 1em;
      margin-right: 4px;
    }
    button, .nav-btn {
      background: #2980b9;
      color: #fff;
      border: none;
      border-radius: 5px;
      padding: 7px 18px;
      font-size: 1em;
      cursor: pointer;
      transition: background 0.2s;
      margin: 0 2px;
    }
    button:hover, .nav-btn:hover {
      background: #3498db;
    }
    .hidden { display: none; }
    .nav-months {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 10px;
      margin-bottom: 16px;
    }
    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 10px;
      background: #fcfcfc;
      border-radius: 8px;
      overflow: hidden;
      box-shadow: 0 2px 10px #0001;
    }
    th, td {
      padding: 12px 10px;
      text-align: center;
    }
    th {
      background: #2980b9;
      color: #fff;
      font-weight: 600;
      letter-spacing: 1px;
    }
    tr:nth-child(even) {
      background: #f2f6fa;
    }
    tr:hover {
      background: #eaf6ff;
    }
    td {
      color: #222;
    }
    .total {
      font-weight: bold;
      color: #16a085;
      background: #e8f8f5;
    }
    .consignation {
      font-weight: bold;
      color: #b9770e;
      background: #fef5e7;
    }
    .expenses {
      font-weight: bold;
      color: #c0392b;
      background: #fdedec;
      cursor: pointer;
      text-decoration: underline;
    }
    @media (max-width: 900px) {
      .container {
        padding: 10px;
      }
      th, td {
        padding: 8px 5px;
        font-size: 0.95em;
      }
    }
    @media (max-width: 600px) {
      table, thead, tbody, th, td, tr {
        display: block;
      }
      th {
        position: sticky;
        top: 0;
        background: #2980b9;
      }
      tr {
        margin-bottom: 15px;
      }
      td {
        border-bottom: 1px solid #eee;
        position: relative;
        padding-left: 50%;
        text-align: left;
      }
      .activity-table td:before {
        position: absolute;
        left: 10px;
        width: 48%;
        white-space: nowrap;
        font-weight: bold;
        color: #2980b9;
      }
      .activity-table td:nth-of-type(1):before { content: "Chauffeur"; }
      .activity-table td:nth-of-type(2):before { content: "Ventes 12kg"; }
      .activity-table td:nth-of-type(3):before { content: "Crédit"; }
      .activity-table td:nth-of-type(4):before { content: "Livraisons"; }
      .activity-table td:nth-of-type(5):before { content: "Total activité"; }
      .activity-table td:nth-of-type(6):before { content: "Consignation"; }
      .expenses-table td:before {
        position: absolute;
        left: 10px;
        width: 48%;
        white-space: nowrap;
        font-weight: bold;
        color: #2980b9;
      }
      .expenses-table td:nth-of-type(1):before { content: "Chauffeur"; }
      .expenses-table td:nth-of-type(2):before { content: "Nombre de dépenses"; }
      .expenses-table td:nth-of-type(3):before { content: "Montant total"; }
    }
  </style>
  <script>
    function toggleFilters() {
      const view = document.querySelector('input[name="view"]:checked').value;
      document.getElementById('filter-month').classList.toggle('hidden', view !== 'month');
      document.getElementById('filter-year').classList.toggle('hidden', view === 'month');
      document.getElementById('nav-months').classList.toggle('hidden', view !== 'month');
    }
    window.addEventListener('DOMContentLoaded', toggleFilters);
  </script>
</head>
<body>
<?php
$stmt = $pdo->query("SELECT id, driver_name FROM trucks ORDER BY id ASC");
?>
<div style="width:100%;overflow-x:auto;margin:30px 0;">
  <nav style="display:flex;gap:16px;justify-content:center;align-items:center;white-space:nowrap;padding:12px 0;">
    <?php while ($truck = $stmt->fetch(PDO::FETCH_ASSOC)): ?>
      <a href="rapport.php?truck=<?= $truck['id'] ?>"
         style="
            display:inline-block;
            font-size:1.18em;
            color:#fff;
            background:#2980b9;
            border-radius:25px;
            padding:9px 28px;
            margin:0 0 0 0;
            font-weight:600;
            text-decoration:none;
            box-shadow:0 2px 8px #2980b922;
            transition:background 0.2s, color 0.2s, transform 0.12s;
         "
         onmouseover="this.style.background='#27ae60';this.style.color='#fff';this.style.transform='scale(1.07)';"
         onmouseout="this.style.background='#2980b9';this.style.color='#fff';this.style.transform='';"
      >
        <?= htmlspecialchars($truck['driver_name']) ?>
      </a>
    <?php endwhile; ?>
  </nav>
</div>




<div class="container">
  <h1>Activité des chauffeurs</h1>
  <div class="periode"><?= htmlspecialchars($titrePeriode) ?></div>
  <form method="get" oninput="toggleFilters()">
    <label>
      <input type="radio" name="view" value="month" <?= $selectedView === 'month' ? 'checked' : '' ?> onclick="toggleFilters()"> Par mois
    </label>
    <span id="filter-month" class="<?= $selectedView !== 'month' ? 'hidden' : '' ?>">
      <input type="month" id="month" name="month"
             value="<?= htmlspecialchars($selectedMonth) ?>"
             min="<?= $years[array_key_last($years)] ?>-01" max="<?= $years[0] ?>-12"
             onchange="this.form.submit()">
    </span>
    <label>
      <input type="radio" name="view" value="year" <?= $selectedView === 'year' ? 'checked' : '' ?> onclick="toggleFilters()"> Par année
    </label>
    <span id="filter-year" class="<?= $selectedView === 'month' ? 'hidden' : '' ?>">
      <select name="year" id="year" onchange="this.form.submit()">
        <?php foreach ($years as $year): ?>
          <option value="<?= $year ?>" <?= $year == $selectedYear ? 'selected' : '' ?>><?= $year ?></option>
        <?php endforeach; ?>
      </select>
    </span>
    <button type="submit">Filtrer</button>
  </form>
  <?php if ($selectedView === 'month'): ?>
    <div class="nav-months" id="nav-months">
      <a class="nav-btn" href="?view=month&month=<?= $prevMonth ?>">&#8592; Mois précédent</a>
      <a class="nav-btn" href="?view=month&month=<?= $nextMonth ?>">Mois suivant &#8594;</a>
      <a class="nav-btn" href="?view=year&year=<?= substr($selectedMonth,0,4) ?>">Voir l'année</a>
    </div>
  <?php endif; ?>

  <!-- Tableau d'activité -->
  <table class="activity-table">
    <thead>
      <tr>
        <th>Chauffeur</th>
        <th>Ventes 12kg</th>
        <th>Crédit</th>
        <th>Livraisons</th>
        <th>Total activité</th>
        <th>Consignation</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($results)): ?>
        <tr><td colspan="6">Aucune donnée pour cette période.</td></tr>
      <?php else: ?>
        <?php foreach ($results as $row): ?>
          <tr>
            <td><?= htmlspecialchars($row['driver_name']) ?></td>
            <td><?= (int)$row['ventes'] ?></td>
            <td><?= (int)$row['credit'] ?></td>
            <td><?= (int)$row['livraisons'] ?></td>
            <td class="total"><?= (int)$row['total'] ?></td>
            <td class="consignation"><?= (int)$row['consignation'] ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <!-- Tableau des dépenses -->
  <h2>Dépenses par chauffeur</h2>
  <table class="expenses-table">
    <thead>
      <tr>
        <th>Chauffeur</th>
       
        <th>Montant total</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($expenses_results)): ?>
        <tr><td colspan="3">Aucune dépense pour cette période.</td></tr>
      <?php else: ?>
        <?php foreach ($expenses_results as $row): ?>
          <tr>
            <td><?= htmlspecialchars($row['driver_name']) ?></td>
           
            <td class="expenses"
                data-driver="<?= htmlspecialchars($row['driver_name']) ?>">
                <?= number_format($row['total_expenses'], 2, ',', ' ') ?> DH
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>

  <!-- Modal Camembert -->
  <div id="expenseChartModal" style="display:none; position:fixed; left:0; top:0; width:100vw; height:100vh; background:rgba(0,0,0,0.35); z-index:10000; align-items:center; justify-content:center;">
    <div style="background:#fff; border-radius:12px; padding:24px; min-width:340px; min-height:340px; box-shadow:0 8px 40px #0003; position:relative;">
      <span onclick="document.getElementById('expenseChartModal').style.display='none'" style="position:absolute;top:10px;right:18px;cursor:pointer;font-size:1.4em;font-weight:bold;color:#c0392b;">&times;</span>
      <h3 id="chartTitle" style="text-align:center; margin-bottom:18px;"></h3>
      <canvas id="expenseChart" width="320" height="320"></canvas>
    </div>
  </div>
</div>

<!-- Chart.js CDN -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const expensesDetails = <?= json_encode($expenses_details) ?>;
let chartInstance = null;

document.querySelectorAll('.expenses-table .expenses').forEach(cell => {
    cell.addEventListener('click', function() {
        const driver = this.getAttribute('data-driver');
        const data = expensesDetails[driver] || {};
        const labels = Object.keys(data);
        const values = Object.values(data);

        // Couleurs dynamiques
        const colors = [
            '#2980b9','#c0392b','#27ae60','#f1c40f','#8e44ad','#e67e22','#16a085','#d35400','#34495e','#7f8c8d'
        ];

        // Affiche le modal
        document.getElementById('expenseChartModal').style.display = 'flex';
        document.getElementById('chartTitle').innerText = 'Répartition des dépenses : ' + driver;

        // Détruit l'ancien graphique si existant
        if(chartInstance) chartInstance.destroy();

        // Crée le graphique
        const ctx = document.getElementById('expenseChart').getContext('2d');
        chartInstance = new Chart(ctx, {
            type: 'pie',
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    backgroundColor: colors.slice(0, labels.length),
                }]
            },
            options: {
                responsive: false,
                plugins: {
                    legend: { position: 'bottom' }
                }
            }
        });
    });
});

// Fermer le modal si on clique en dehors du graphique
document.getElementById('expenseChartModal').addEventListener('click', function(e) {
    if (e.target === this) this.style.display = 'none';
});
</script>
</body>
</html>
