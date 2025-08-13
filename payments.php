<?php
require 'db.php';
include 'navbar.php';

// Get week/year or use current
$current_week = isset($_GET['week']) ? intval($_GET['week']) : intval(date('W'));
$current_year = isset($_GET['year']) ? intval($_GET['year']) : intval(date('Y'));

// Calculate week start/end
$dto = new DateTime();
$dto->setISODate($current_year, $current_week);
$week_start = $dto->format('Y-m-d');
$week_dates = [];
for ($i = 0; $i < 7; $i++) {
    $week_dates[] = date('Y-m-d', strtotime("$week_start +$i days"));
}
$week_end = end($week_dates);

// Previous/next week logic
$previous_week = ($current_week == 1) ? 52 : $current_week - 1;
$previous_year = ($current_week == 1) ? $current_year - 1 : $current_year;
$next_week = ($current_week == 52) ? 1 : $current_week + 1;
$next_year = ($current_week == 52) ? $current_year + 1 : $current_year;

// French day names, Monday=0
$french_days = ['lundi','mardi','mercredi','jeudi','vendredi','samedi','dimanche'];

// Fetch all trucks
$trucks = $pdo->query("SELECT id, driver_name, matricule FROM trucks ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

// Get 12kg buy price
$price_row = $pdo->query("SELECT price_buy_12kg FROM prices ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$buy_price = $price_row ? floatval($price_row['price_buy_12kg']) : 0;

// For each truck, get usine_load for each day and total
$truck_totals = [];
$grand_total = 0;
$grand_total_1 = 0; // For first table
$grand_total_2 = 0; // For second table
foreach ($trucks as $truck) {
    $loads = [];
    $truck_total_1 = 0;
    $truck_total_2 = 0;
    for ($i = 0; $i < 7; $i++) {
        $day = $week_dates[$i];
        $stmt = $pdo->prepare("SELECT SUM(usine_load) FROM sales WHERE truck_id=? AND sale_date=?");
        $stmt->execute([$truck['id'], $day]);
        $load = intval($stmt->fetchColumn());
        $loads[] = $load;
        if ($i <= 2) $truck_total_1 += $load; // Lundi-Mardi-Mercredi
        if ($i >= 3 && $i <= 5) $truck_total_2 += $load; // Jeudi-Vendredi-Samedi
    }
    $truck_total = $truck_total_1 + $truck_total_2;
    if ($truck_total > 0) {
        $truck_totals[] = [
            'truck' => $truck,
            'loads' => $loads,
            'total_1' => $truck_total_1,
            'total_2' => $truck_total_2,
            'total' => $truck_total
        ];
        $grand_total += $truck_total;
        $grand_total_1 += $truck_total_1;
        $grand_total_2 += $truck_total_2;
    }
}
$total_value = $grand_total * $buy_price;

// Compose week_year for this week
$week_year = intval($current_year . sprintf("%02d", $current_week));

// Handle cheque forms and editing for both parts
$edit_cheque_1 = $edit_cheque_2 = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['cheque_submit_1'])) {
        $cheque_number_1 = trim($_POST['cheque_number_1']);
        $cheque_date_1 = $_POST['cheque_date_1'];
        $payment_value_1 = $grand_total_1 * $buy_price;
        $stmt = $pdo->prepare("SELECT id FROM usine_payments WHERE week_year=? AND truck_id=0 AND cheque_part=1");
        $stmt->execute([$week_year]);
        $row = $stmt->fetch();
        if ($row) {
            $pdo->prepare("UPDATE usine_payments SET cheque_number=?, cheque_date=?, payment_value=? WHERE id=?")
                ->execute([$cheque_number_1, $cheque_date_1, $payment_value_1, $row['id']]);
        } else {
            $pdo->prepare("INSERT INTO usine_payments (week_year, week_start, week_end, truck_id, cheque_number, cheque_date, payment_value, cheque_part) VALUES (?, ?, ?, 0, ?, ?, ?, 1)")
                ->execute([$week_year, $week_start, $week_end, $cheque_number_1, $cheque_date_1, $payment_value_1]);
        }
    } elseif (isset($_POST['edit_cheque_1'])) {
        $edit_cheque_1 = true;
    }

    if (isset($_POST['cheque_submit_2'])) {
        $cheque_number_2 = trim($_POST['cheque_number_2']);
        $cheque_date_2 = $_POST['cheque_date_2'];
        $payment_value_2 = $grand_total_2 * $buy_price;
        $stmt = $pdo->prepare("SELECT id FROM usine_payments WHERE week_year=? AND truck_id=0 AND cheque_part=2");
        $stmt->execute([$week_year]);
        $row = $stmt->fetch();
        if ($row) {
            $pdo->prepare("UPDATE usine_payments SET cheque_number=?, cheque_date=?, payment_value=? WHERE id=?")
                ->execute([$cheque_number_2, $cheque_date_2, $payment_value_2, $row['id']]);
        } else {
            $pdo->prepare("INSERT INTO usine_payments (week_year, week_start, week_end, truck_id, cheque_number, cheque_date, payment_value, cheque_part) VALUES (?, ?, ?, 0, ?, ?, ?, 2)")
                ->execute([$week_year, $week_start, $week_end, $cheque_number_2, $cheque_date_2, $payment_value_2]);
        }
    } elseif (isset($_POST['edit_cheque_2'])) {
        $edit_cheque_2 = true;
    }
}

// Fetch cheque for each part
$stmt = $pdo->prepare("SELECT cheque_number, cheque_date, payment_value FROM usine_payments WHERE week_year=? AND truck_id=0 AND cheque_part=1");
$stmt->execute([$week_year]);
$cheque_info_1 = $stmt->fetch(PDO::FETCH_ASSOC);
$cheque_number_1 = $cheque_info_1['cheque_number'] ?? '';
$cheque_date_1 = $cheque_info_1['cheque_date'] ?? '';
$payment_value_1 = $cheque_info_1['payment_value'] ?? ($grand_total_1 * $buy_price);

$stmt = $pdo->prepare("SELECT cheque_number, cheque_date, payment_value FROM usine_payments WHERE week_year=? AND truck_id=0 AND cheque_part=2");
$stmt->execute([$week_year]);
$cheque_info_2 = $stmt->fetch(PDO::FETCH_ASSOC);
$cheque_number_2 = $cheque_info_2['cheque_number'] ?? '';
$cheque_date_2 = $cheque_info_2['cheque_date'] ?? '';
$payment_value_2 = $cheque_info_2['payment_value'] ?? ($grand_total_2 * $buy_price);

// MONTH CHEQUES SECTION
$month = isset($_GET['month']) ? intval($_GET['month']) : intval(date('m'));
$year_month = isset($_GET['year_month']) ? intval($_GET['year_month']) : intval(date('Y'));
$prev_month = $month == 1 ? 12 : $month - 1;
$prev_year = $month == 1 ? $year_month - 1 : $year_month;
$next_month = $month == 12 ? 1 : $month + 1;
$next_year = $month == 12 ? $year_month + 1 : $year_month;
$first_day = "$year_month-" . str_pad($month, 2, "0", STR_PAD_LEFT) . "-01";
$last_day = date("Y-m-t", strtotime($first_day));
$stmt = $pdo->prepare("SELECT * FROM usine_payments WHERE truck_id=0 AND ((week_start >= ? AND week_start <= ?) OR (week_end >= ? AND week_end <= ?)) ORDER BY week_start ASC, cheque_part ASC");
$stmt->execute([$first_day, $last_day, $first_day, $last_day]);
$cheques = $stmt->fetchAll(PDO::FETCH_ASSOC);
$french_months = [
    1=>'Janvier',2=>'Février',3=>'Mars',4=>'Avril',5=>'Mai',6=>'Juin',
    7=>'Juillet',8=>'Août',9=>'Septembre',10=>'Octobre',11=>'Novembre',12=>'Décembre'
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Chargement Usine Hebdomadaire</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body { background: linear-gradient(120deg, #e0eafc 0%, #cfdef3 100%); font-family: 'Segoe UI', Arial, sans-serif; margin: 0; }
        .container { max-width: 1100px; margin: 40px auto; background: #fff; border-radius: 18px; box-shadow: 0 4px 32px #0ff2ff22; padding: 36px 28px 30px 28px; }
        h2 { color: #1976d2; font-size: 1.4em; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; background: #f6fbff; margin-bottom: 18px; border-radius: 12px; overflow: hidden; }
        th, td { padding: 10px 7px; border-bottom: 1px solid #e0e7ef; text-align: center; }
        th { background: #e3f2fd; color: #1976d2; font-weight: 700; }
        tr:last-child td { border-bottom: none; }
        tr:hover { background: #e3f2fd; }
        .week-nav { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .week-nav button { background: #1976d2; color: #fff; border: none; border-radius: 6px; padding: 7px 18px; font-size: 1em; font-weight: bold; cursor: pointer; }
        .week-nav button:hover { background: #1256a3; }
        .total-row { background: #e3f2fd; font-weight: bold; color: #1976d2; }
        .value-box, .table-totals {
            background: #e3f2fd;
            border-radius: 10px;
            padding: 14px 22px;
            font-size: 1.1em;
            color: #1976d2;
            margin: 14px 0 10px 0;
            text-align: center;
            box-shadow: 0 2px 8px #cce4ff55;
        }
        .table-totals b { color: #1256a3; }
        .table-totals .value { color: #388e3c; font-weight: bold; }
        .action-btn { background: #388e3c; color: #fff; border: none; border-radius: 6px; padding: 7px 18px; font-size: 1em; font-weight: bold; cursor: pointer; }
        .action-btn:hover { background: #1976d2; }
        .edit-btn { background: #1976d2; color: #fff; border: none; border-radius: 6px; padding: 7px 18px; font-size: 1em; font-weight: bold; cursor: pointer; margin-left:10px;}
        .edit-btn:hover { background: #388e3c; }
        .cheques-table { background:#fff; margin-top:18px; border-radius:10px; box-shadow:0 2px 8px #cce4ff22; }
        @media (max-width: 900px) { .container { padding: 9px 2vw; } table, th, td { font-size: 0.93em; } }
        @media (max-width: 600px) {
            .container { padding: 8px 1vw; }
            .week-nav { flex-direction: column; gap: 8px; }
            table, th, td { font-size: 0.93em; }
        }
    </style>
</head>
<body>
<div class="container">
    <div class="week-nav">
        <form method="get" style="display:inline;">
            <input type="hidden" name="week" value="<?= $previous_week ?>">
            <input type="hidden" name="year" value="<?= $previous_year ?>">
            <button type="submit">← Semaine précédente</button>
        </form>
        <div>
            <strong>Semaine <?= $current_week ?> / <?= $current_year ?></strong>
            (<?= date('d/m', strtotime($week_start)) . ' - ' . date('d/m', strtotime($week_end)) ?>)
        </div>
        <form method="get" style="display:inline;">
            <input type="hidden" name="week" value="<?= $next_week ?>">
            <input type="hidden" name="year" value="<?= $next_year ?>">
            <button type="submit">Semaine suivante →</button>
        </form>
    </div>
    <h2>Chargement Usine Hebdomadaire</h2>
    <!-- Table 1: Lundi, Mardi, Mercredi -->
    <table>
        <thead>
        <tr>
            <th>Camion</th>
            <?php for ($i = 0; $i <= 2; $i++): ?>
                <th>
                    <?= ucfirst($french_days[$i]) ?>
                    <br>
                    <span style="font-size:0.95em"><?= date('d/m', strtotime($week_dates[$i])) ?></span>
                </th>
            <?php endfor; ?>
            <th>Total</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($truck_totals as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['truck']['driver_name'] . ' (' . $row['truck']['matricule'] . ')') ?></td>
                <?php for ($i = 0; $i <= 2; $i++): ?>
                    <td><?= $row['loads'][$i] ?></td>
                <?php endfor; ?>
                <td style="font-weight:bold;"><?= $row['total_1'] ?></td>
            </tr>
        <?php endforeach; ?>
        <tr class="total-row">
            <td>TOTAL</td>
            <?php
            for ($i = 0; $i <= 2; $i++) {
                $day_total = 0;
                foreach ($truck_totals as $row) $day_total += $row['loads'][$i];
                echo "<td>$day_total</td>";
            }
            ?>
            <td><?= $grand_total_1 ?></td>
        </tr>
        </tbody>
    </table>
    <div class="table-totals">
        <b>TOTAL LOADS =</b> <?= $grand_total_1 ?> / 210 = <b><?= $grand_total_1 / 210 ; ?></b><br>
        <b>VALUE =</b> <?= number_format($grand_total_1, 0, ',', ' ') ?> x <?= number_format($buy_price, 2, ',', ' ') ?> DH =
        <span class="value"><?= number_format($grand_total_1 * $buy_price, 2, ',', ' ') ?> DH</span>
        <div style="margin-top:16px;">
            <?php if ($cheque_number_1 && !$edit_cheque_1): ?>
                <span style="display:inline-block;padding:7px 18px;border-radius:7px;background:#e3f2fd;color:#1976d2;font-weight:bold;">
                    N° Chèque : <?= htmlspecialchars($cheque_number_1 ?? '') ?> |
                    Date : <?= htmlspecialchars($cheque_date_1 ?? '') ?> |
                    Montant : <?= number_format($payment_value_1, 2, ',', ' ') ?> DH
                </span>
                <form method="post" style="display:inline;">
                    <button type="submit" name="edit_cheque_1" class="edit-btn">Editer</button>
                </form>
            <?php else: ?>
                <form method="post" style="display:inline-block; margin-top:8px;">
                    <input type="text" name="cheque_number_1" placeholder="N° chèque" style="padding:7px;border-radius:6px;border:1px solid #cce4ff;" value="<?= htmlspecialchars($cheque_number_1 ?? '') ?>" required>
                    <input type="date" name="cheque_date_1" style="padding:7px;border-radius:6px;border:1px solid #cce4ff;" value="<?= htmlspecialchars($cheque_date_1 ?? '') ?>" required>
                    <button type="submit" name="cheque_submit_1" class="action-btn" style="margin-left:6px;">Enregistrer</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <!-- Table 2: Jeudi, Vendredi, Samedi -->
    <table>
        <thead>
        <tr>
            <th>Camion</th>
            <?php for ($i = 3; $i <= 5; $i++): ?>
                <th>
                    <?= ucfirst($french_days[$i]) ?>
                    <br>
                    <span style="font-size:0.95em"><?= date('d/m', strtotime($week_dates[$i])) ?></span>
                </th>
            <?php endfor; ?>
            <th>Total</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($truck_totals as $row): ?>
            <tr>
                <td><?= htmlspecialchars($row['truck']['driver_name'] . ' (' . $row['truck']['matricule'] . ')') ?></td>
                <?php for ($i = 3; $i <= 5; $i++): ?>
                    <td><?= $row['loads'][$i] ?></td>
                <?php endfor; ?>
                <td style="font-weight:bold;"><?= $row['total_2'] ?></td>
            </tr>
        <?php endforeach; ?>
        <tr class="total-row">
            <td>TOTAL</td>
            <?php
            for ($i = 3; $i <= 5; $i++) {
                $day_total = 0;
                foreach ($truck_totals as $row) $day_total += $row['loads'][$i];
                echo "<td>$day_total</td>";
            }
            ?>
            <td><?= $grand_total_2 ?></td>
        </tr>
        </tbody>
    </table>
    <div class="table-totals">
        <b>TOTAL LOADS =</b> <?= $grand_total_2 ?> / 210 = <b><?= $grand_total_2 / 210 ; ?></b><br>
        <b>VALUE =</b> <?= number_format($grand_total_2, 0, ',', ' ') ?> x <?= number_format($buy_price, 2, ',', ' ') ?> DH =
        <span class="value"><?= number_format($grand_total_2 * $buy_price, 2, ',', ' ') ?> DH</span>
        <div style="margin-top:16px;">
            <?php if ($cheque_number_2 && !$edit_cheque_2): ?>
                <span style="display:inline-block;padding:7px 18px;border-radius:7px;background:#e3f2fd;color:#1976d2;font-weight:bold;">
                    N° Chèque : <?= htmlspecialchars($cheque_number_2 ?? '') ?> |
                    Date : <?= htmlspecialchars($cheque_date_2 ?? '') ?> |
                    Montant : <?= number_format($payment_value_2, 2, ',', ' ') ?> DH
                </span>
                <form method="post" style="display:inline;">
                    <button type="submit" name="edit_cheque_2" class="edit-btn">Editer</button>
                </form>
            <?php else: ?>
                <form method="post" style="display:inline-block; margin-top:8px;">
                    <input type="text" name="cheque_number_2" placeholder="N° chèque" style="padding:7px;border-radius:6px;border:1px solid #cce4ff;" value="<?= htmlspecialchars($cheque_number_2 ?? '') ?>" required>
                    <input type="date" name="cheque_date_2" style="padding:7px;border-radius:6px;border:1px solid #cce4ff;" value="<?= htmlspecialchars($cheque_date_2 ?? '') ?>" required>
                    <button type="submit" name="cheque_submit_2" class="action-btn" style="margin-left:6px;">Enregistrer</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
    <div class="value-box">
        <b>VALEUR TOTALE SEMAINE (achat 12KG):</b>
        <?= number_format($grand_total, 0, ',', ' ') ?> x <?= number_format($buy_price, 2, ',', ' ') ?> DH =
        <span style="font-size:1.2em; color:#388e3c"><?= number_format($total_value, 2, ',', ' ') ?> DH</span>
    </div>
    <!-- MONTH CHEQUES SECTION -->
    <div class="value-box" style="margin-top:40px;">
        <form method="get" style="display:inline;">
            <input type="hidden" name="month" value="<?= $prev_month ?>">
            <input type="hidden" name="year_month" value="<?= $prev_year ?>">
            <button type="submit" class="action-btn" style="background:#1976d2;">← Mois précédent</button>
        </form>
        <b style="font-size:1.2em;">Chèques Paiements Usine - <?= $french_months[$month] ?> <?= $year_month ?></b>
        <form method="get" style="display:inline;">
            <input type="hidden" name="month" value="<?= $next_month ?>">
            <input type="hidden" name="year_month" value="<?= $next_year ?>">
            <button type="submit" class="action-btn" style="background:#1976d2;">Mois suivant →</button>
        </form>
        <table class="cheques-table">
            <thead>
                <tr>
                    <th>Semaine</th>
                    <th>Période</th>
                    <th>Chèque Partie</th>
                    <th>N° Chèque</th>
                    <th>Date Chèque</th>
                    <th>Montant</th>
                </tr>
            </thead>
            <tbody>
            <?php if (count($cheques) == 0): ?>
                <tr><td colspan="6" style="color:#c62828;">Aucun chèque pour ce mois.</td></tr>
            <?php else: foreach ($cheques as $c): ?>
                <tr>
                    <td><?= intval(substr($c['week_year'] ?? '', -2)) ?> / <?= substr($c['week_year'] ?? '', 0, 4) ?></td>
                    <td><?= htmlspecialchars($c['week_start'] ?? '') ?> - <?= htmlspecialchars($c['week_end'] ?? '') ?></td>
                    <td><?= ($c['cheque_part'] ?? '') == 1 ? 'Lundi-Mardi-Mercredi' : (($c['cheque_part'] ?? '') == 2 ? 'Jeudi-Vendredi-Samedi' : ($c['cheque_part'] ?? '')) ?></td>
                    <td><?= htmlspecialchars($c['cheque_number'] ?? '') ?></td>
                    <td><?= htmlspecialchars($c['cheque_date'] ?? '') ?></td>
                    <td><?= number_format($c['payment_value'] ?? 0, 2, ',', ' ') ?> DH</td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
