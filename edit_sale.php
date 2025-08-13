<?php

require 'db.php';
require 'navbar.php';
// Get sale ID
$sale_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if (!$sale_id) die("ID de vente manquant.");

// Fetch dropdowns
$livreurs = $pdo->query("SELECT * FROM livreurs")->fetchAll(PDO::FETCH_ASSOC);

// Fetch sale
$stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
$stmt->execute([$sale_id]);
$sale = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$sale) die("Vente introuvable.");

// Handle sale update
$success = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_sale'])) {
    $fields = [
        'day_state', 'usine_load', 'depot_load',
        'ventes_net_12kg', 'ventes_3kg', 'credit', 'consignation', 'returned_full',
        'damaged', 'foreign_bottles'
    ];
    $data = [];
    foreach ($fields as $f) { $data[$f] = $_POST[$f] ?? null; }
    $sql = "UPDATE sales SET
        day_state = ?, usine_load = ?, depot_load = ?,
        ventes_net_12kg = ?, ventes_3kg = ?, credit = ?, consignation = ?,
        returned_full = ?, damaged = ?, foreign_bottles = ?
        WHERE id = ?";
    $params = array_values($data);
    $params[] = $sale_id;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $success = "Vente mise à jour.";
    // Refresh sale data
    $stmt = $pdo->prepare("SELECT * FROM sales WHERE id = ?");
    $stmt->execute([$sale_id]);
    $sale = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Handle add/edit/delete for livraisons, expenses, avances
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add livraison
    if (isset($_POST['add_livraison'])) {
        $stmt = $pdo->prepare("INSERT INTO livraisons (sale_id, name, quantity, truck_id, date, livreur_id) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $sale_id,
            $_POST['name'],
            $_POST['quantity'],
            $sale['truck_id'],
            $sale['sale_date'],
            $_POST['livreur_id'] ?: null
        ]);
        $success = "Livraison ajoutée.";
    }
    // Edit livraison (only name, quantity, livreur)
    if (isset($_POST['edit_livraison'])) {
        $stmt = $pdo->prepare("UPDATE livraisons SET name=?, quantity=?, livreur_id=? WHERE id=? AND sale_id=?");
        $stmt->execute([
            $_POST['name'],
            $_POST['quantity'],
            $_POST['livreur_id'] ?: null,
            $_POST['livraison_id'],
            $sale_id
        ]);
        $success = "Livraison modifiée.";
    }
    // Delete livraison
    if (isset($_POST['delete_livraison'])) {
        $stmt = $pdo->prepare("DELETE FROM livraisons WHERE id = ? AND sale_id = ?");
        $stmt->execute([$_POST['livraison_id'], $sale_id]);
        $success = "Livraison supprimée.";
    }
    // Add expense
    if (isset($_POST['add_expense'])) {
        $stmt = $pdo->prepare("INSERT INTO expenses (sale_id, date, label, amount) VALUES (?, ?, ?, ?)");
        $stmt->execute([
            $sale_id,
            $sale['sale_date'],
            $_POST['label'],
            $_POST['amount']
        ]);
        $success = "Dépense ajoutée.";
    }
    // Edit expense
    if (isset($_POST['edit_expense'])) {
        $stmt = $pdo->prepare("UPDATE expenses SET label=?, amount=? WHERE id=? AND sale_id=?");
        $stmt->execute([
            $_POST['label'],
            $_POST['amount'],
            $_POST['expense_id'],
            $sale_id
        ]);
        $success = "Dépense modifiée.";
    }
    // Delete expense
    if (isset($_POST['delete_expense'])) {
        $stmt = $pdo->prepare("DELETE FROM expenses WHERE id = ? AND sale_id = ?");
        $stmt->execute([$_POST['expense_id'], $sale_id]);
        $success = "Dépense supprimée.";
    }
    // Add avance
    if (isset($_POST['add_avance'])) {
        $stmt = $pdo->prepare("INSERT INTO avances (sale_id, avance_amount, difference_etrangeres) VALUES (?, ?, ?)");
        $stmt->execute([
            $sale_id,
            $_POST['avance_amount'],
            $_POST['difference_etrangeres'] ?: 0
        ]);
        $success = "Avance ajoutée.";
    }
    // Edit avance
    if (isset($_POST['edit_avance'])) {
        $stmt = $pdo->prepare("UPDATE avances SET avance_amount=?, difference_etrangeres=? WHERE id=? AND sale_id=?");
        $stmt->execute([
            $_POST['avance_amount'],
            $_POST['difference_etrangeres'] ?: 0,
            $_POST['avance_id'],
            $sale_id
        ]);
        $success = "Avance modifiée.";
    }
    // Delete avance
    if (isset($_POST['delete_avance'])) {
        $stmt = $pdo->prepare("DELETE FROM avances WHERE id = ? AND sale_id = ?");
        $stmt->execute([$_POST['avance_id'], $sale_id]);
        $success = "Avance supprimée.";
    }
}

// Fetch related data
$livraisons = $pdo->prepare("SELECT * FROM livraisons WHERE sale_id = ? ORDER BY id");
$livraisons->execute([$sale_id]);
$livraisons = $livraisons->fetchAll(PDO::FETCH_ASSOC);

$expenses = $pdo->prepare("SELECT * FROM expenses WHERE sale_id = ? ORDER BY id");
$expenses->execute([$sale_id]);
$expenses = $expenses->fetchAll(PDO::FETCH_ASSOC);

$avances = $pdo->prepare("SELECT * FROM avances WHERE sale_id = ? ORDER BY id");
$avances->execute([$sale_id]);
$avances = $avances->fetchAll(PDO::FETCH_ASSOC);

// Get truck label for display
$truck_label = '';
if ($sale['truck_id']) {
    $truck_stmt = $pdo->prepare("SELECT driver_name, matricule FROM trucks WHERE id=?");
    $truck_stmt->execute([$sale['truck_id']]);
    $truck = $truck_stmt->fetch(PDO::FETCH_ASSOC);
    if ($truck) $truck_label = $truck['driver_name'].' ('.$truck['matricule'].')';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Éditer la vente #<?= $sale_id ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body { background: linear-gradient(120deg, #e0eafc 0%, #cfdef3 100%); font-family: 'Segoe UI', Arial, sans-serif; margin: 0; }
        .container { max-width: 900px; margin: 40px auto; background: #fff; border-radius: 18px; box-shadow: 0 4px 32px #0ff2ff22; padding: 36px 28px 30px 28px; }
        h2 { color: #1976d2; font-size: 1.3em; margin-top: 0; }
        .success-msg { background: #c8e6c9; color: #256029; border: 1px solid #43a047; border-radius: 8px; text-align: center; padding: 10px 0; margin-bottom: 18px; font-weight: 600; font-size: 1em; }
        form { margin-bottom: 24px; }
        .form-group { margin-bottom: 18px; width: 100%; }
        label { display: block; font-size: 1em; color: #333; margin-bottom: 6px; font-weight: 500; }
        input[type="text"], input[type="number"], input[type="date"], select {
            width: 100%; box-sizing: border-box; padding: 11px 10px; border: 1.5px solid #cce4ff;
            border-radius: 7px; font-size: 1.08em; background: #f6fbff; color: #222; outline: none; transition: border 0.2s, background 0.2s;
        }
        input:focus, select:focus { border: 1.5px solid #1976d2; background: #fff; }
        .form-row { display: flex; gap: 10px; }
        .form-row .form-group { flex: 1; }
        .readonly-field { background: #e9ecef; color: #666; border-radius: 7px; padding: 11px 10px; border: 1.5px solid #e0e7ef; margin-bottom: 12px; font-size: 1.08em; }
        button[type="submit"], .action-btn {
            background: linear-gradient(90deg, #1976d2 0%, #00c6fb 100%);
            color: #fff; border: none; border-radius: 7px;
            padding: 9px 18px; font-size: 1em; font-weight: bold; cursor: pointer; transition: background 0.18s;
        }
        button[type="submit"]:hover, .action-btn:hover { background: linear-gradient(90deg, #1256a3 0%, #009fc2 100%); }
        table { width: 100%; border-collapse: collapse; background: #f6fbff; margin-bottom: 18px; }
        th, td { padding: 10px 7px; border-bottom: 1px solid #e0e7ef; text-align: center; }
        th { background: #e3f2fd; color: #1976d2; font-weight: 700; }
        tr:last-child td { border-bottom: none; }
        tr:hover { background: #e3f2fd; }
        .action-btn { background: #ff2f2f; color: #fff; border: none; border-radius: 6px; padding: 4px 14px; cursor: pointer; font-size: 1em; }
        .action-btn:hover { background: #b71c1c; }
        .section-card { background: #f6fbff; border-radius: 14px; box-shadow: 0 1px 8px #e3f2fd; padding: 22px 18px 14px 18px; margin-bottom: 32px; }
        @media (max-width: 900px) { .container { padding: 9px 2vw; } table, th, td { font-size: 0.93em; } }
        @media (max-width: 600px) {
            .container { padding: 8px 1vw; }
            .section-card { padding: 10px 4vw 8px 4vw; }
            .form-row { flex-direction: column; gap: 2px; }
        }
    </style>
</head>
<body>
<div class="container">
    <h2>Éditer la vente #<?= $sale_id ?></h2>
    <div class="readonly-field">
        <strong>Date :</strong> <?= htmlspecialchars($sale['sale_date'] ?? '') ?>
    </div>
    <?php if ($truck_label): ?>
        <div class="readonly-field">
            <strong>Camion :</strong> <?= htmlspecialchars($truck_label) ?>
        </div>
    <?php endif; ?>
    <?php if ($success): ?><div class="success-msg"><?= htmlspecialchars($success) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
        <input type="hidden" name="update_sale" value="1">
        <div class="form-group">
            <label for="day_state">État du jour</label>
            <select name="day_state" id="day_state" required>
                <?php foreach (['normal'=>'Normal','holiday'=>'Férié','absent'=>'Absent','issue'=>'Problème'] as $val=>$label): ?>
                    <option value="<?= $val ?>" <?= ($sale['day_state']==$val?'selected':'') ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="usine_load">Chargement usine</label>
                <input type="number" name="usine_load" id="usine_load" value="<?= htmlspecialchars($sale['usine_load'] ?? '') ?>" min="0">
            </div>
            <div class="form-group">
                <label for="depot_load">Chargement dépôt</label>
                <input type="number" name="depot_load" id="depot_load" value="<?= htmlspecialchars($sale['depot_load'] ?? '') ?>" min="0">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="ventes_net_12kg">Ventes 12kg</label>
                <input type="number" name="ventes_net_12kg" id="ventes_net_12kg" value="<?= htmlspecialchars($sale['ventes_net_12kg'] ?? '') ?>" min="0">
            </div>
            <div class="form-group">
                <label for="ventes_3kg">Ventes 3kg</label>
                <input type="number" name="ventes_3kg" id="ventes_3kg" value="<?= htmlspecialchars($sale['ventes_3kg'] ?? '') ?>" min="0">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="credit">Crédit</label>
                <input type="number" name="credit" id="credit" value="<?= htmlspecialchars($sale['credit'] ?? '') ?>" min="0">
            </div>
            <div class="form-group">
                <label for="consignation">Consignation</label>
                <input type="number" name="consignation" id="consignation" value="<?= htmlspecialchars($sale['consignation'] ?? '') ?>" min="0">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label for="returned_full">Retours pleins</label>
                <input type="number" name="returned_full" id="returned_full" value="<?= htmlspecialchars($sale['returned_full'] ?? '') ?>" min="0">
            </div>
            <div class="form-group">
                <label for="damaged">Endommagées</label>
                <input type="number" name="damaged" id="damaged" value="<?= htmlspecialchars($sale['damaged'] ?? '') ?>" min="0">
            </div>
            <div class="form-group">
                <label for="foreign_bottles">Bouteilles étrangères</label>
                <input type="number" name="foreign_bottles" id="foreign_bottles" value="<?= htmlspecialchars($sale['foreign_bottles'] ?? '') ?>" min="0">
            </div>
        </div>
        <button type="submit">Enregistrer la vente</button>
    </form>

    <!-- LIVRAISONS -->
    <div class="section-card">
        <h2>Livraisons liées</h2>
        <!-- Add Livraison -->
        <form method="post" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
            <input type="hidden" name="add_livraison" value="1">
            <label>Produit
                <input type="text" name="name" required>
            </label>
            <label>Qté <input type="number" name="quantity" min="0" required></label>
            <label>Livreur
                <select name="livreur_id">
                    <option value="">--</option>
                    <?php foreach($livreurs as $l): ?>
                        <option value="<?= $l['id'] ?>"><?= htmlspecialchars($l['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit">Ajouter</button>
        </form>
        <table>
            <thead>
                <tr>
                    <th>Produit</th><th>Qté</th><th>Livreur</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach($livraisons as $row): ?>
                <tr>
                    <form method="post" style="display:inline">
                        <td><input type="text" name="name" value="<?= htmlspecialchars($row['name'] ?? '') ?>" required></td>
                        <td><input type="number" name="quantity" value="<?= htmlspecialchars($row['quantity'] ?? '') ?>" min="0" required></td>
                        <td>
                            <select name="livreur_id">
                                <option value="">--</option>
                                <?php foreach($livreurs as $l): ?>
                                    <option value="<?= $l['id'] ?>" <?= ($row['livreur_id']==$l['id']?'selected':'') ?>>
                                        <?= htmlspecialchars($l['nom']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <input type="hidden" name="livraison_id" value="<?= $row['id'] ?>">
                            <button type="submit" name="edit_livraison" class="action-btn" style="background:#1976d2;">Modifier</button>
                            <button type="submit" name="delete_livraison" class="action-btn" onclick="return confirm('Supprimer cette livraison ?')">Supprimer</button>
                        </td>
                    </form>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- DEPENSES -->
    <div class="section-card">
        <h2>Dépenses liées</h2>
        <form method="post" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
            <input type="hidden" name="add_expense" value="1">
            <label>Libellé <input type="text" name="label" required></label>
            <label>Montant <input type="number" name="amount" step="0.01" min="0" required></label>
            <button type="submit">Ajouter</button>
        </form>
        <table>
            <thead>
                <tr>
                    <th>Libellé</th><th>Montant</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach($expenses as $row): ?>
                <tr>
                    <form method="post" style="display:inline">
                        <td><input type="text" name="label" value="<?= htmlspecialchars($row['label'] ?? '') ?>" required></td>
                        <td><input type="number" name="amount" value="<?= htmlspecialchars($row['amount'] ?? '') ?>" step="0.01" min="0" required></td>
                        <td>
                            <input type="hidden" name="expense_id" value="<?= $row['id'] ?>">
                            <button type="submit" name="edit_expense" class="action-btn" style="background:#1976d2;">Modifier</button>
                            <button type="submit" name="delete_expense" class="action-btn" onclick="return confirm('Supprimer cette dépense ?')">Supprimer</button>
                        </td>
                    </form>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <!-- AVANCES -->
    <div class="section-card">
        <h2>Avances liées</h2>
        <form method="post" style="margin-bottom:14px;display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
            <input type="hidden" name="add_avance" value="1">
            <label>Montant avance <input type="number" name="avance_amount" step="0.01" min="0" required></label>
            <label>Diff. étrangères <input type="number" name="difference_etrangeres" step="0.01" min="0"></label>
            <button type="submit">Ajouter</button>
        </form>
        <table>
            <thead>
                <tr>
                    <th>Montant</th><th>Diff. étrangères</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach($avances as $row): ?>
                <tr>
                    <form method="post" style="display:inline">
                        <td><input type="number" name="avance_amount" value="<?= htmlspecialchars($row['avance_amount'] ?? '') ?>" step="0.01" min="0" required></td>
                        <td><input type="number" name="difference_etrangeres" value="<?= htmlspecialchars($row['difference_etrangeres'] ?? '') ?>" step="0.01" min="0"></td>
                        <td>
                            <input type="hidden" name="avance_id" value="<?= $row['id'] ?>">
                            <button type="submit" name="edit_avance" class="action-btn" style="background:#1976d2;">Modifier</button>
                            <button type="submit" name="delete_avance" class="action-btn" onclick="return confirm('Supprimer cette avance ?')">Supprimer</button>
                        </td>
                    </form>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</body>
</html>
