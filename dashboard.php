<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require 'db.php';
include 'navbar.php';

$jours_fr = [
    'Monday'    => 'Lundi',
    'Tuesday'   => 'Mardi',
    'Wednesday' => 'Mercredi',
    'Thursday'  => 'Jeudi',
    'Friday'    => 'Vendredi',
    'Saturday'  => 'Samedi',
    'Sunday'    => 'Dimanche',
];

$mois_fr = [
    '01' => 'Janvier', '02' => 'Février', '03' => 'Mars',
    '04' => 'Avril',   '05' => 'Mai',     '06' => 'Juin',
    '07' => 'Juillet', '08' => 'Août',    '09' => 'Septembre',
    '10' => 'Octobre', '11' => 'Novembre', '12' => 'Décembre'
];

$today = date('Y-m-d');
$date_param = $_GET['date'] ?? $today;
$start_of_week = date('Y-m-d', strtotime('monday this week', strtotime($date_param)));
$end_of_week   = date('Y-m-d', strtotime('sunday this week', strtotime($date_param)));

$prev_week = date('Y-m-d', strtotime($start_of_week . ' -7 days'));
$next_week = date('Y-m-d', strtotime($start_of_week . ' +7 days'));
$can_advance = strtotime($next_week) <= strtotime($today);

$dates = [];
for ($i = 0; $i < 7; $i++) {
    $dates[] = date('Y-m-d', strtotime($start_of_week . "+$i days"));
}

$trucks = $pdo->query("SELECT * FROM trucks ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch all livreurs for lookup
$livreurs_lookup = [];
foreach ($pdo->query("SELECT id, nom FROM livreurs") as $liv) {
    $livreurs_lookup[$liv['id']] = $liv['nom'];
}

// Prepare details for modal
$dashboardDetails = [];
foreach ($trucks as $truck) {
    $dashboardDetails[$truck['id']] = [
        'ventes' => [],
        'livraisons' => [],
        'credit' => [],
        'consignation' => []
    ];
    foreach ($dates as $d) {
        $stmt = $pdo->prepare("SELECT * FROM sales WHERE truck_id=? AND sale_date=? AND day_state='normal'");
        $stmt->execute([$truck['id'], $d]);
        $sale = $stmt->fetch(PDO::FETCH_ASSOC);

        $dashboardDetails[$truck['id']]['ventes'][] = [
            'date' => $d,
            'value' => $sale ? (int)$sale['ventes_net_12kg'] : 0
        ];
        $dashboardDetails[$truck['id']]['credit'][] = [
            'date' => $d,
            'value' => $sale ? (int)$sale['credit'] : 0
        ];
        $dashboardDetails[$truck['id']]['consignation'][] = [
            'date' => $d,
            'value' => $sale ? (int)$sale['consignation'] : 0
        ];
        // Livraisons: fetch all for this sale
        $livraisons = [];
        if ($sale && $sale['id']) {
            $liv_stmt = $pdo->prepare("SELECT l.*, lv.nom as livreur_nom FROM livraisons l LEFT JOIN livreurs lv ON l.livreur_id=lv.id WHERE l.sale_id=?");
            $liv_stmt->execute([$sale['id']]);
            foreach ($liv_stmt as $liv) {
                $livraisons[] = [
                    'date' => $d,
                    'value' => (int)$liv['quantity'],
                    'client' => $liv['livreur_nom'] ?: '',
                    'produit' => $liv['name'] ?: ''
                ];
            }
        }
        $dashboardDetails[$truck['id']]['livraisons'][] = $livraisons;
    }
}

// Weekly summary
$week_number = date('W', strtotime($start_of_week));
$start_day = date('d', strtotime($start_of_week));
$start_month = date('m', strtotime($start_of_week));
$end_day = date('d', strtotime($end_of_week));
$end_month = date('m', strtotime($end_of_week));
$year = date('Y', strtotime($start_of_week));
$date_range = "$start_day";
if ($start_month != $end_month) {
    $date_range .= " " . $mois_fr[$start_month] . " - $end_day " . $mois_fr[$end_month];
} else {
    $date_range .= " - $end_day " . $mois_fr[$start_month];
}
$date_range .= " $year";

// Per-truck and grand totals
$truck_stats = [];
$total_ventes = $total_livraisons = $total_credit = $total_consignation = 0;
foreach ($trucks as $truck) {
    // Sales
    $stmt = $pdo->prepare("
        SELECT 
            SUM(CASE WHEN day_state = 'normal' THEN ventes_net_12kg ELSE 0 END) AS total_ventes,
            SUM(CASE WHEN day_state = 'normal' THEN credit ELSE 0 END) AS total_credit,
            SUM(CASE WHEN day_state = 'normal' THEN consignation ELSE 0 END) AS total_consignation
        FROM sales
        WHERE truck_id = ? AND sale_date BETWEEN ? AND ?
    ");
    $stmt->execute([$truck['id'], $start_of_week, $end_of_week]);
    $weekly_data = $stmt->fetch(PDO::FETCH_ASSOC);

    // Livraisons
    $deliveryStmt = $pdo->prepare("
        SELECT SUM(l.quantity) AS total_livraisons
        FROM livraisons l
        INNER JOIN sales s ON l.sale_id = s.id
        WHERE s.truck_id = ? AND s.sale_date BETWEEN ? AND ?
    ");
    $deliveryStmt->execute([$truck['id'], $start_of_week, $end_of_week]);
    $delivery_data = $deliveryStmt->fetch(PDO::FETCH_ASSOC);

    $ventes = (int)($weekly_data['total_ventes'] ?? 0);
    $livraisons = (int)($delivery_data['total_livraisons'] ?? 0);
    $credit = (int)($weekly_data['total_credit'] ?? 0);
    $consignation = (int)($weekly_data['total_consignation'] ?? 0);

    $truck_stats[] = [
        'id' => $truck['id'],
        'name' => $truck['driver_name'],
        'ventes' => $ventes,
        'livraisons' => $livraisons,
        'credit' => $credit,
        'consignation' => $consignation,
        'total_sum' => $ventes + $credit + $livraisons
    ];

    $total_ventes += $ventes;
    $total_livraisons += $livraisons;
    $total_credit += $credit;
    $total_consignation += $consignation;
}

function getSale($pdo, $date, $truck_id) {
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE sale_date = ? AND truck_id = ?");
    $stmt->execute([$date, $truck_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}
function getStatusBgColor($status) {
    return match ($status) {
        'holiday' => 'var(--holiday-bg)',
        'absent' => 'var(--absent-bg)',
        'issue' => 'var(--issue-bg)',
        default => ''
    };
}
function getStatusIcon($status) {
    return match ($status) {
        'holiday' => '📅',
        'absent' => '🚫',
        'issue' => '⚠️',
        default => ''
    };
}
function getStatusText($status) {
    return match ($status) {
        'holiday' => 'Jour férié',
        'absent' => 'Chauffeur absent',
        'issue' => 'Problème camion',
        default => 'Statut inconnu'
    };
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Dashboard</title>
    <style>
	html, body {
    margin: 0;
    padding: 0;
}
        :root {
            --primary: #1976d2;
            --primary-dark: #1565c0;
            --primary-light: #bbdefb;
            --primary-very-light: #e3f2fd;
            --text-dark: #333;
            --text-light: #666;
            --holiday-bg: #ffebee;
            --holiday-text: #c62828;
            --absent-bg: #fff8e1;
            --absent-text: #f57f17;
            --issue-bg: #e1f5fe;
            --issue-text: #0277bd;
            --highlight-day: #e3f2fd;
            --border-color: #90caf9;
            --hover-bg: #f5f9ff;
        }
        body { font-family: Arial, sans-serif; background: #eaf3fb; color: #333; }
        .dashboard-container { max-width: 1200px; margin: 20px auto; padding: 0 15px;}
        .dashboard-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; background: white; padding: 15px 20px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);}
        .week-title { font-size: 1.5rem; color: #1565c0; font-weight: bold;}
        .week-subtitle { color: #666; font-size: 0.9rem;}
        .calendar-controls { display: flex; align-items: center; gap: 10px;}
        .calendar-controls a { text-decoration: none; color: #1976d2; padding: 8px 12px; border-radius: 5px; transition: background 0.2s;}
        .calendar-controls a:hover { background: #e3f2fd;}
        .calendar-controls a.disabled { color: #666; cursor: not-allowed; opacity: 0.5;}
        .calendar-controls .home-btn { font-size: 1.2rem; padding: 6px 10px; background: #e3f2fd; border-radius: 50%;}
        .calendar-controls input[type="date"] { padding: 8px; border: 1px solid #90caf9; border-radius: 5px; color: #1565c0;}
        .weekly-summary { background: white; border-radius: 10px; padding: 15px 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 20px;}
        .weekly-summary h2 { color: #1565c0; margin-top: 0; margin-bottom: 15px; font-size: 1.3rem;}
        .summary-table { width: 100%; border-collapse: collapse;}
        .summary-table th, .summary-table td { padding: 10px; text-align: center; border: 1px solid #90caf9;}
        .summary-table th { background: #bbdefb; color: #1565c0;}
        .summary-table tr:hover { background: #e3f2fd;}
        .footer { text-align: center; padding: 15px; color: #666; font-size: 0.9rem;}
        .dashboard-table { background: white; border-radius: 10px; overflow: hidden; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin-bottom: 20px;}
        table { width: 100%; border-collapse: collapse;}
        th, td { padding: 12px; border: 1px solid #90caf9;}
        th { background: #1976d2; color: white; font-weight: bold; text-align: left;}
        td.left-align { text-align: left; cursor: pointer;}
        td.left-align:hover { background: #f5f9ff;}
        .highlight-day { background-color: #e3f2fd !important;}
        .date-cell { font-weight: bold; color: #1565c0;}
        .date-cell .day-name { font-size: 1.1rem;}
        .date-cell .date-number { font-size: 0.9rem; color: #666;}
        .cell-content { display: flex; flex-direction: column; justify-content: space-between; min-height: 80px;}
        .cell-data { margin-bottom: 10px;}
        .cell-data div { margin: 3px 0;}
        .cell-icons { display: flex; justify-content: flex-end; gap: 8px;}
        .cell-icons a { text-decoration: none; color: #666; padding: 4px 8px; border-radius: 4px; transition: background 0.2s;}
        .cell-icons a:hover { background: #e3f2fd;}
        .status-text { font-weight: bold; padding: 5px 8px; border-radius: 4px; display: inline-block;}
        .status-holiday { color: #c62828; background: #ffebee;}
        .status-absent { color: #f57f17; background: #fff8e1;}
        .status-issue { color: #0277bd; background: #e1f5fe;}
        .add-button { background: #1976d2; color: white; border: none; width: 30px; height: 30px; border-radius: 50%; font-size: 1.2rem; cursor: pointer; display: flex; align-items: center; justify-content: center; margin: 0 auto; transition: background 0.2s;}
        .add-button:hover { background: #1565c0;}
        .add-button.disabled { background: #ccc; cursor: not-allowed;}
        /* Modal */
        .modal-bg {
            display: none; position: fixed; top:0; left:0; width:100vw; height:100vh;
            background: rgba(0,0,0,0.5); z-index: 1000; justify-content: center; align-items: center;
        }
        .modal-bg.active { display: flex; }
        .modal-content {
            background: #fff; border-radius: 10px; padding: 30px 35px 25px 35px; min-width: 320px; max-width: 90vw;
            box-shadow: 0 2px 16px #1976d2;
            animation: fadeIn 0.2s;
        }
        @keyframes fadeIn { from{opacity:0;transform:translateY(30px);} to{opacity:1;transform:translateY(0);} }
        .modal-content h3 { margin-top: 0; color: #1976d2; }
        .close-modal {
            float: right; font-size: 1.5em; color: #1976d2; cursor: pointer; margin-left: 10px;
        }
        .modal-table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .modal-table th, .modal-table td { border: 1px solid #90caf9; padding: 7px 10px; text-align: center; }
        .modal-table th { background: #1976d2; color: #fff; }
    </style>
</head>
<body>
<div class="dashboard-container">
    <div class="dashboard-header">
        <div>
            <div class="week-title">Semaine <?= $week_number ?></div>
            <div class="week-subtitle"><?= $date_range ?></div>
        </div>
        <div class="calendar-controls">
		
		<div style="margin-left: auto;">
    <button onclick="window.print()" style="
        background: #1565c0;
        color: white;
        border: none;
        padding: 10px 16px;
        border-radius: 5px;
        font-size: 14px;
        cursor: pointer;
        box-shadow: 0 2px 6px rgba(0,0,0,0.2);
    ">🖨️ Imprimer</button>
</div>

		
		
            <a href="?date=<?= $today ?>" class="home-btn" title="Aujourd'hui">🏠</a>
            <a href="?date=<?= $prev_week ?>">← Semaine précédente</a>
            <?php if ($can_advance): ?>
                <a href="?date=<?= $next_week ?>">Semaine suivante →</a>
            <?php else: ?>
                <a class="disabled">Semaine suivante →</a>
            <?php endif; ?>
            <input type="date" name="date" id="date" value="<?= $date_param ?>" onchange="window.location.href='?date='+this.value;">
        </div>
    </div>
	
	
<style>
.rest-credit-bar {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 10px;
}
.rest-credit-case {
    background: #b3e0ff; /* Baby blue */
    color: #185a9d;
    padding: 16px 28px;
    border-radius: 14px;
    box-shadow: 0 2px 6px rgba(24,90,157,0.11);
    font-size: 1.15em;
    font-weight: 500;
    display: flex;
    align-items: center;
    min-width: 160px;
    transition: transform 0.15s;
}
.rest-credit-case:hover {
    transform: scale(1.04);
    box-shadow: 0 4px 12px rgba(24,90,157,0.18);
}
.rest-credit-driver {
    font-weight: bold;
    margin-right: 12px;
    letter-spacing: 0.5px;
}
.rest-credit-amount {
    background: #fff;
    color: #185a9d;
    border-radius: 8px;
    padding: 3px 16px;
    font-weight: bold;
    font-size: 1.08em;
    margin-left: auto;
}
</style>

<div class="weekly-summary">
    <h2>Rest credit :</h2>
    <div class="rest-credit-bar">
    <?php
    // Database connection assumed as $pdo
    $sql = "SELECT t.driver_name, r.amount
            FROM trucks t
            JOIN rest_cred r ON r.truck = t.id
            WHERE r.amount > 0
            ORDER BY t.driver_name";
    $stmt = $pdo->query($sql);
    $hasResults = false;
    foreach ($stmt as $row) {
        $hasResults = true;
        echo '<div class="rest-credit-case">
                <span class="rest-credit-driver">'.htmlspecialchars($row['driver_name']).'</span>
                <span class="rest-credit-amount">'.htmlspecialchars($row['amount']).'</span>
              </div>';
    }
    if (!$hasResults) {
        echo '<div style="color:#888;padding:12px;">Aucun crédit en attente.</div>';
    }
    ?>
    </div>
</div>

	
	
	
    <div class="weekly-summary">
        <h2>Résumé de la semaine</h2>
        <table class="summary-table">
            <thead>
                <tr>
                    <th>CHAUFFEUR</th>
                    <th>TOTAL VENTES</th>
                    <th>LIVRAISONS</th>
                    <th>CRÉDIT</th>
                    <th>CONSIGNATION</th>
                    <th>TOTAL (Ventes+Crédit+Livraisons)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($truck_stats as $stat): ?>
                <tr>
                    <td><?= htmlspecialchars($stat['name']) ?></td>
                    <td>
                      <a href="javascript:void(0);" onclick="showDetails(<?= $stat['id'] ?>, 'ventes', '<?= htmlspecialchars($stat['name']) ?>')">
                        <?= $stat['ventes'] ?>
                      </a>
                    </td>
                    <td>
                      <a href="javascript:void(0);" onclick="showDetails(<?= $stat['id'] ?>, 'livraisons', '<?= htmlspecialchars($stat['name']) ?>')">
                        <?= $stat['livraisons'] ?>
                      </a>
                    </td>
                    <td>
                      <a href="javascript:void(0);" onclick="showDetails(<?= $stat['id'] ?>, 'credit', '<?= htmlspecialchars($stat['name']) ?>')">
                        <?= $stat['credit'] ?>
                      </a>
                    </td>
                    <td>
                      <a href="javascript:void(0);" onclick="showDetails(<?= $stat['id'] ?>, 'consignation', '<?= htmlspecialchars($stat['name']) ?>')">
                        <?= $stat['consignation'] ?>
                      </a>
                    </td>
                    <td style="font-weight:bold;"><?= $stat['total_sum'] ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr style="background:#e3f2fd;font-weight:bold;">
                    <td>Total</td>
                    <td><?= $total_ventes ?></td>
                    <td><?= $total_livraisons ?></td>
                    <td><?= $total_credit ?></td>
                    <td><?= $total_consignation ?></td>
                    <td><?= $total_ventes + $total_credit + $total_livraisons ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="dashboard-table">
        <table>
            <thead>
                <tr>
                    <th class="left-align">Jour</th>
                    <?php foreach ($trucks as $truck): ?>
                        <th class="left-align"><?= htmlspecialchars($truck['driver_name']) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($dates as $d): ?>
                    <?php $highlight = ($d == $today || $d == $date_param) ? 'highlight-day' : ''; ?>
                    <tr class="<?= $highlight ?>">
                        <td class="left-align date-cell">
                            <div class="day-name"><?= $jours_fr[date('l', strtotime($d))] ?></div>
                            <div class="date-number"><?= date('d/m/Y', strtotime($d)) ?></div>
                        </td>
                        <?php foreach ($trucks as $truck): ?>
                            <?php $sale = getSale($pdo, $d, $truck['id']); ?>
                            <td class="left-align"
                                style="<?= $sale && $sale['day_state'] !== 'normal' ? 'background:' . getStatusBgColor($sale['day_state']) : '' ?>"
                                <?= ($sale && $sale['day_state'] !== 'normal') ? '' : "onclick=\"window.location.href='details.php?truck_id={$truck['id']}&date={$d}'\"" ?>>
                                <div class="cell-content">
                                    <?php if ($sale): ?>
                                        <div class="cell-data">
                                            <?php if ($sale['day_state'] !== 'normal'): ?>
                                                <div class="status-text status-<?= $sale['day_state'] ?>">
                                                    <?= getStatusIcon($sale['day_state']) ?> <?= getStatusText($sale['day_state']) ?>
                                                </div>
                                            <?php else: ?>
                                                <?php if ($sale['ventes_net_12kg'] > 0): ?>
                                                    <div><strong>Ventes:</strong> <?= (int)$sale['ventes_net_12kg'] ?></div>
                                                <?php endif; ?>
                                                <?php if ($sale['credit'] > 0): ?>
                                                    <div><strong>Crédit:</strong> <?= (int)$sale['credit'] ?></div>
                                                <?php endif; ?>
                                                <?php if (($sale['consignation'] ?? 0) > 0): ?>
                                                    <div><strong>Consig:</strong> <?= (int)($sale['consignation'] ?? 0) ?></div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="cell-icons">
                                            <a href="details.php?truck_id=<?= $truck['id'] ?>&date=<?= $d ?>" onclick="event.stopPropagation();" title="Voir détails">👁️</a>
                                            <a href="edit_sale.php?id=<?= $sale['id'] ?>&truck_id=<?= $truck['id'] ?>&date=<?= $d ?>" onclick="event.stopPropagation();" title="Modifier">✏️</a>
                                            <a href="delete_sale.php?id=<?= $sale['id'] ?>&truck_id=<?= $truck['id'] ?>&date=<?= $d ?>" onclick="event.stopPropagation();return confirm('Êtes-vous sûr de vouloir supprimer cette vente?');" title="Supprimer">🗑️</a>
                                        </div>
                                    <?php elseif ($d <= $today): ?>
                                        <div style="display: flex; justify-content: center; align-items: center; height: 100%;">
                                            <a href="add_sale.php?truck_id=<?= $truck['id'] ?>&date=<?= $d ?>" onclick="event.stopPropagation();" title="Ajouter vente">
                                                <button class="add-button">+</button>
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <div style="display: flex; justify-content: center; align-items: center; height: 100%;">
                                            <button class="add-button disabled" disabled>+</button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<!-- Modal for details -->
<div id="modal-bg" class="modal-bg" onclick="closeModal(event)">
    <div class="modal-content" onclick="event.stopPropagation();">
        <span class="close-modal" onclick="closeModal(event)">&times;</span>
        <div id="modal-body"></div>
    </div>
</div>
<script>
window.dashboardDetails = <?= json_encode($dashboardDetails) ?>;
function showDetails(truckId, metric, truckName) {
    const details = window.dashboardDetails[truckId][metric];
    let metricLabel = {
        'ventes': 'Ventes',
        'livraisons': 'Livraisons',
        'credit': 'Crédit',
        'consignation': 'Consignation'
    }[metric] || metric;
    let html = `<h3>Détail ${metricLabel}<br><small style="font-weight:normal;">${truckName}</small></h3>`;
    if (metric === 'livraisons') {
        html += `<table class="modal-table"><tr><th>Date</th><th>Client</th><th>Produit</th><th>Quantité</th></tr>`;
        let total = 0;
        details.forEach(dayLivs => {
            dayLivs.forEach(liv => {
                if (parseInt(liv.value) !== 0) {
                    html += `<tr><td>${liv.date}</td><td>${liv.client}</td><td>${liv.produit}</td><td>${liv.value}</td></tr>`;
                    total += parseFloat(liv.value);
                }
            });
        });
        html += `<tr style="font-weight:bold;background:#e3f2fd;"><td colspan="3">Total</td><td>${total}</td></tr>`;
        html += `</table>`;
    } else {
        html += `<table class="modal-table"><tr><th>Date</th><th>Quantité</th></tr>`;
        let total = 0;
        details.forEach(row => {
            if (parseInt(row.value) !== 0) {
                html += `<tr><td>${row.date}</td><td>${row.value}</td></tr>`;
            }
            total += parseFloat(row.value);
        });
        html += `<tr style="font-weight:bold;background:#e3f2fd;"><td>Total</td><td>${total}</td></tr>`;
        html += `</table>`;
    }
    document.getElementById('modal-body').innerHTML = html;
    document.getElementById('modal-bg').classList.add('active');
}
function closeModal(e) {
    document.getElementById('modal-bg').classList.remove('active');
}
</script>
<div class="footer">©️ <?= date('Y') ?> - Oumous Distribution</div>
</body>
</html>
