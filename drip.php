<?php
require 'db.php';
include 'navbar.php';

$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$truck_id = $_GET['truck_id'] ?? '';

$errors = [];
$sales_data = [];
$total_ventes = 0;
$total_credit = 0;

// Fetch all trucks for the dropdown
$trucks = $pdo->query("SELECT id, driver_name FROM trucks ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);

// Validate inputs and fetch data if submitted
if ($truck_id && $start_date && $end_date) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date)) {
        $errors[] = "Les dates doivent être au format AAAA-MM-JJ.";
    } elseif ($start_date > $end_date) {
        $errors[] = "La date de début doit être inférieure ou égale à la date de fin.";
    } else {
        $stmt = $pdo->prepare("
            SELECT sale_date, ventes_net_12kg, credit
            FROM sales
            WHERE truck_id = ?
              AND sale_date BETWEEN ? AND ?
            ORDER BY sale_date ASC
        ");
        $stmt->execute([$truck_id, $start_date, $end_date]);
        $sales_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Calculate totals
        foreach ($sales_data as $row) {
            $total_ventes += $row['ventes_net_12kg'] ?? 0;
            $total_credit += $row['credit'] ?? 0;
        }
    }
}

// Map driver IDs to names for display
$driver_names = [];
foreach ($trucks as $t) {
    $driver_names[$t['id']] = $t['driver_name'];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8" />
    <title>Rapport Ventes et Crédit du Chauffeur</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f8faff; margin: 20px; color: #212121; }
        .container { max-width: 900px; margin: auto; background: #fff; padding: 28px; border-radius: 15px; box-shadow: 0 0 12px #a0b4cc; }
        h1 { color: #1976d2; margin-bottom: 20px; letter-spacing: 2px; }
        form { margin-bottom: 24px; }
        label { margin-right: 10px; font-weight: bold; }
        select, input[type="date"] {
            padding: 6px 10px;
            margin-right: 20px;
            font-size: 1em;
            border: 1px solid #90caf9;
            border-radius: 6px;
        }
        button {
            background-color: #1976d2;
            color: white;
            border: none;
            padding: 8px 18px;
            border-radius: 6px;
            font-weight: bold;
            cursor: pointer;
            margin-bottom: 15px;
        }
        button:hover { background-color: #135ba1; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
            font-size: 14px;
        }
        th, td {
            border: 1px solid #454545;
            padding: 8px 12px;
            text-align: center;
            background: #fafafa;
        }
        th {
            background-color: #1976d2;
            color: #fff;
            font-weight: 700;
        }
        tfoot td {
            font-weight: bold;
            background-color: #e3f2fd;
        }
        .error { color: #c62828; margin-bottom: 20px; font-weight: bold; }
        /* Facture print styles */
        @media print {
            body {
                margin: 0; padding: 0;
                background: white;
                color: #000;
            }
            body * { visibility: hidden; }
            #printableArea, #printableArea * { visibility: visible; }
            #printableArea {
                position: absolute;
                left: 0; top: 0;
                width: 100%;
                padding: 40px;
                font-family: 'Arial', sans-serif;
            }
            #printButton { display: none; }
            #facture-header {
                text-align: center;
                margin-bottom: 30px;
                border-bottom: 2px solid #1976d2;
                padding-bottom: 10px;
            }
            #facture-header img {
                max-height: 60px;
                margin-bottom: 10px;
            }
            #facture-header h1 {
                margin: 0;
                font-size: 24px;
                font-weight: 700;
                color: #1976d2;
                letter-spacing: 2px;
            }
            #driver-info {
                margin-bottom: 30px;
                font-size: 14px;
                line-height: 1.5;
            }
            table {
                width: 100%;
                border-collapse: collapse;
                font-size: 13px;
            }
            th, td {
                border: 1px solid #000;
                padding: 8px 12px;
                text-align: center;
                background: white;
                color: #000;
            }
            th {
                background-color: #ddd;
                font-weight: bold;
            }
            tfoot td {
                font-weight: bold;
                background-color: #eee;
            }
            #facture-footer {
                position: fixed;
                bottom: 0;
                left: 0;
                width: 100%;
                font-size: 11px;
                text-align: center;
                border-top: 1px solid #aaa;
                padding: 6px 0;
                color: #444;
            }
            table {
                page-break-inside: auto;
            }
            tr {
                page-break-inside: avoid;
                page-break-after: auto;
            }
        }
    </style>
</head>
<body>
<div class="container">
    <h1>Rapport Ventes et Crédit du Chauffeur</h1>

    <form method="get" action="">
        <label for="truck_id">Chauffeur :</label>
        <select name="truck_id" id="truck_id" required>
            <option value="">-- Sélectionnez un chauffeur --</option>
            <?php foreach ($trucks as $truck): ?>
                <option value="<?= htmlspecialchars($truck['id']) ?>" <?= ($truck_id == $truck['id']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($truck['driver_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <label for="start_date">Du :</label>
        <input type="date" name="start_date" id="start_date" value="<?= htmlspecialchars($start_date) ?>" required>

        <label for="end_date">Au :</label>
        <input type="date" name="end_date" id="end_date" value="<?= htmlspecialchars($end_date) ?>" required>

        <button type="submit">Afficher</button>
    </form>

    <?php if ($errors): ?>
        <div class="error"><?= implode('<br>', $errors) ?></div>
    <?php endif; ?>

    <?php if ($truck_id && !$errors): ?>
        <?php if (count($sales_data) === 0): ?>
            <p><em>Aucune vente trouvée pour cette période.</em></p>
        <?php else: ?>
            <button id="printButton" onclick="window.print()">Imprimer</button>

            <div id="printableArea">
                <div id="facture-header">
                    <!-- Replace src with actual logo path or comment out if none -->
                    <!-- <img src="path_to_logo.png" alt="Company Logo" /> -->
                    <h1>Rapport DE VENTES ET CRÉDITS</h1>
                    <div>AIN HAROUDA GAZ</div>
                </div>

                <div id="driver-info">
                    <strong>Chauffeur :</strong> <?= htmlspecialchars($driver_names[$truck_id] ?? 'Inconnu') ?><br/>
                    <strong>Période :</strong> <?= htmlspecialchars($start_date) ?> au <?= htmlspecialchars($end_date) ?>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Ventes Nettes (12KG)</th>
                            <th>Crédit</th>
                            <th>Total (Ventes + Crédit)</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $grand_total_combined = 0;
                    foreach ($sales_data as $row):
                        $ventes = $row['ventes_net_12kg'] ?? 0;
                        $credit = $row['credit'] ?? 0;
                        $combined = $ventes + $credit;
                        $grand_total_combined += $combined;
                    ?>
                        <tr>
                            <td><?= htmlspecialchars($row['sale_date']) ?></td>
                            <td><?= number_format($ventes) ?></td>
                            <td><?= number_format($credit) ?></td>
                            <td><?= number_format($combined) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total</td>
                            <td><?= number_format($total_ventes) ?></td>
                            <td><?= number_format($total_credit) ?></td>
                            <td><?= number_format($grand_total_combined) ?></td>
                        </tr>
                    </tfoot>
                </table>

                <div id="facture-footer">
                    <br><br><br><br>
                     <span class="pageNumber"></span>
                </div>
            </div>

            <script>
            // Optional - basic page numbering for some browsers
            window.onload = function() {
              if (window.matchMedia) {
                window.matchMedia('print').addListener(function(mql) {
                  if(!mql.matches) {
                    let pages = document.querySelectorAll('.pageNumber');
                    for(let i=0; i < pages.length; i++) {
                      pages[i].textContent = i+1;
                    }
                  }
                });
              }
            }
            </script>
        <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
