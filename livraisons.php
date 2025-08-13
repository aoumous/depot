<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

include 'db.php';
include 'navbar.php';

$livreurs = $pdo->query("SELECT id, nom FROM livreurs ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

$today = date('Y-m-d');
$mode = $_GET['mode'] ?? 'week';

switch ($mode) {
    case 'month':
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');
        $start = "$year-$month-01";
        $end = date('Y-m-t', strtotime($start));
        $label = date('F Y', strtotime($start));
        $prev = date('Y-m', strtotime("$start -1 month"));
        $next = date('Y-m', strtotime("$start +1 month"));
        break;
    case 'year':
        $year = $_GET['year'] ?? date('Y');
        $start = "$year-01-01";
        $end = "$year-12-31";
        $label = "Année $year";
        $prev = $year - 1;
        $next = $year + 1;
        break;
    default:
        $selected_date = $_GET['date'] ?? $today;
        $start = date('Y-m-d', strtotime('monday this week', strtotime($selected_date)));
        $end   = date('Y-m-d', strtotime('sunday this week', strtotime($selected_date)));
        $label = "Semaine du " . date('d/m', strtotime($start)) . " - " . date('d/m/Y', strtotime($end));
        $prev = date('Y-m-d', strtotime($start . ' -7 days'));
        $next = date('Y-m-d', strtotime($start . ' +7 days'));
}

$livraisonsData = [];
$livreurCounts = [];
$stmt = $pdo->prepare("
    SELECT 
        l.livreur_id,
        s.sale_date,
        l.name AS client_name,
        l.quantity,
        t.driver_name
    FROM livraisons l
    INNER JOIN sales s ON l.sale_id = s.id
    LEFT JOIN trucks t ON s.truck_id = t.id
    WHERE s.sale_date BETWEEN ? AND ? 
    ORDER BY l.livreur_id ASC, s.sale_date ASC
");
$stmt->execute([$start, $end]);

while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $lid = $row['livreur_id'];
    $livraisonsData[$lid][] = [
        'sale_date' => $row['sale_date'],
        'client_name' => $row['client_name'],
        'quantity' => (int)$row['quantity'],
        'truck' => $row['driver_name']
    ];
    $livreurCounts[$lid] = ($livreurCounts[$lid] ?? 0) + 1;
}

?><!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Livraisons Livreurs</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f4f7fb; margin: 0; }
        .container { max-width: 1000px; margin: 30px auto; background: white; border-radius: 16px; box-shadow: 0 4px 24px rgba(0,0,0,0.06); padding: 35px; position: relative; }
        .print-btn { position: absolute; top: 20px; right: 20px; background: #1976d2; color: white; border: none; padding: 10px 20px; border-radius: 8px; cursor: pointer; font-size: 1em; }
        .livreur-name { cursor: pointer; color: #1976d2; background: #e8f0fe; border-radius: 8px; padding: 10px 18px; margin: 8px; display: inline-block; font-weight: 600; transition: 0.3s; box-shadow: 0 2px 4px rgba(0,0,0,0.05); }
        .livreur-name:hover { background: #1976d2; color: white; }
        .sales-tab { display: none; background: #f9fcff; border: 1.5px solid #1976d2; border-radius: 12px; padding: 20px; margin-top: 25px; animation: fadeIn 0.3s; }
        .sales-tab.active { display: block; }
        .close-btn { float: right; background: #d32f2f; color: white; border: none; padding: 4px 14px; border-radius: 6px; cursor: pointer; }
        .sales-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .sales-table th, .sales-table td { border: 1px solid #90caf9; padding: 10px; text-align: center; font-size: 0.97em; }
        .sales-table th { background: #1976d2; color: white; }
        .sales-table tr.total-row { font-weight: bold; background: #dfefff; }
        .nav-tabs { text-align: center; margin-bottom: 25px; }
        .tab-btn { margin: 0 10px; padding: 10px 20px; background: #1976d2; color: white; border: none; border-radius: 6px; font-size: 1em; cursor: pointer; }
        .tab-btn:hover { background: #145a9e; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px);} to { opacity: 1; transform: translateY(0);} }
        @media print {
            .navbar, .print-btn, .close-btn, .tab-btn, .nav-tabs, .livreur-name, a { display: none !important; }
            .container { box-shadow: none; border: none; }
        }
    </style>
</head>
<body>
<div class="container">
    <button class="print-btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Imprimer</button>
    <h2 style="color:#1565c0; margin-bottom: 20px;">📦 Livraisons :</h2>

    <div class="nav-tabs">
        <button class="tab-btn" onclick="switchView('week')">Semaine</button>
        <button class="tab-btn" onclick="switchView('month')">Mois</button>
        <button class="tab-btn" onclick="switchView('year')">Année</button>
    </div>

    <div style="text-align:center; margin-bottom: 20px;">
        <h3><?= $label ?></h3>
        <?php if ($mode === 'week'): ?>
            <a href="?mode=week&date=<?= $prev ?>">◀️</a>
            <a href="?mode=week&date=<?= $next ?>">▶️</a>
        <?php elseif ($mode === 'month'): ?>
            <a href="?mode=month&month=<?= substr($prev,5,2) ?>&year=<?= substr($prev,0,4) ?>">◀️</a>
            <a href="?mode=month&month=<?= substr($next,5,2) ?>&year=<?= substr($next,0,4) ?>">▶️</a>
        <?php elseif ($mode === 'year'): ?>
            <a href="?mode=year&year=<?= $prev ?>">◀️</a>
            <a href="?mode=year&year=<?= $next ?>">▶️</a>
        <?php endif; ?>
    </div>

    <div class="livreur-list">
        <?php foreach ($livreurs as $livreur): 
            $count = $livreurCounts[$livreur['id']] ?? 0;
        ?>
            <span class="livreur-name" data-id="<?= $livreur['id'] ?>">
                <?= htmlspecialchars($livreur['nom']) ?> (<?= $count ?>)
            </span>
        <?php endforeach; ?>
    </div>

    <div id="salesTab" class="sales-tab"></div>
</div>
<script>
const livraisonsData = <?= json_encode($livraisonsData); ?>;
const livreurNames = <?= json_encode(array_column($livreurs, 'nom', 'id')); ?>;

const ITEMS_PER_PAGE = 15;
let currentPage = 1;
let currentData = [];
let livreurNom = '';

function formatDate(dateStr) {
    const d = new Date(dateStr);
    return d.toLocaleDateString('fr-FR');
}

function showPage(page) {
    const tab = document.getElementById('salesTab');
    currentPage = page;
    const start = (page - 1) * ITEMS_PER_PAGE;
    const paginated = currentData.slice(start, start + ITEMS_PER_PAGE);
    let html = `<button class='close-btn' onclick='closeTab()'>Fermer</button>`;
    html += `<h3 style='color:#1976d2;'>Livraisons de ${livreurNom}</h3>`;

    if (!paginated.length) {
        html += `<p>Aucune livraison trouvée.</p>`;
    } else {
        const totalQty = currentData.reduce((sum, r) => sum + parseInt(r.quantity), 0);
        html += `<table class='sales-table'>`;
        html += `<thead><tr><th>Date</th><th>Client</th><th>Quantité</th><th>Chauffeur</th></tr></thead><tbody>`;
        paginated.forEach(row => {
            html += `<tr><td>${formatDate(row.sale_date)}</td><td>${row.client_name}</td><td>${row.quantity}</td><td>${row.truck}</td></tr>`;
        });
        html += `</tbody><tfoot><tr class='total-row'><td colspan='2'>Total</td><td colspan='2'>${totalQty}</td></tr></tfoot></table>`;

        const pageCount = Math.ceil(currentData.length / ITEMS_PER_PAGE);
        if (pageCount > 1) {
            html += `<div style='margin-top:15px;text-align:center;'>`;
            for (let i = 1; i <= pageCount; i++) {
                html += `<button onclick='showPage(${i})' style='margin:2px;padding:6px 12px;${i === page ? "background:#1976d2;color:white;" : ""}'>${i}</button>`;
            }
            html += `</div>`;
        }
    }
    tab.innerHTML = html;
    tab.classList.add('active');
    tab.scrollIntoView({behavior: 'smooth'});
}

document.querySelectorAll('.livreur-name').forEach(el => {
    el.addEventListener('click', function () {
        const id = this.getAttribute('data-id');
        livreurNom = livreurNames[id];
        currentData = livraisonsData[id] || [];
        showPage(1);
    });
});

function closeTab() {
    document.getElementById('salesTab').classList.remove('active');
}

function switchView(mode) {
    const url = new URL(window.location.href);
    url.searchParams.set('mode', mode);
    if (mode === 'week') {
        url.searchParams.set('date', '<?= $today ?>');
    } else if (mode === 'month') {
        url.searchParams.set('year', '<?= date('Y') ?>');
        url.searchParams.set('month', '<?= date('m') ?>');
    } else {
        url.searchParams.set('year', '<?= date('Y') ?>');
    }
    window.location.href = url.toString();
}
</script>
</body>
</html>
