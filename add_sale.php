<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require 'db.php';
include 'navbar.php';

$truck_id = $_GET['truck_id'] ?? null;
$date = $_GET['date'] ?? date('Y-m-d');

if (!$truck_id || !$date) {
    echo "Paramètres manquants.";
    exit;
}

$truck = $pdo->prepare("SELECT * FROM trucks WHERE id = ?");
$truck->execute([$truck_id]);
$truck = $truck->fetch();

$livreurs = $pdo->query("SELECT id, nom FROM livreurs ORDER BY id")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Ajouter Vente</title>
    <style>
        body { font-family: Arial, sans-serif; background: #eaf3fb; }
        .container-sale {
            max-width: 900px;
            margin: 40px auto;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 2px 12px #b3c6e7;
            padding: 35px 40px 40px 40px;
        }
        h2 { color: #1565c0; margin-bottom: 18px; }
        h3 { color: #1976d2; margin-top: 30px; }
        label { display: block; margin-top: 14px; color: #1976d2; font-weight: bold; }
        input[type="number"], input[type="text"], select {
            width: 100%;
            padding: 8px;
            margin-top: 4px;
            border: 1px solid #90caf9;
            border-radius: 5px;
            font-size: 1em;
            background: #f6fbff;
        }
        input[disabled], select[disabled] {
            background: #e3e3e3;
            color: #888;
        }
        .row-flex {
            display: flex;
            gap: 10px;
            margin-top: 10px;
            align-items: center;
        }
        .add-row, .add-livraison-btn, .add-avance-btn {
            margin-top: 10px;
            cursor: pointer;
            color: #1976d2;
            background: none;
            border: none;
            font-size: 1em;
            font-weight: bold;
            transition: color 0.2s;
        }
        .add-row:hover, .add-livraison-btn:hover, .add-avance-btn:hover { color: #0d47a1; text-decoration: underline; }
        .remove-row {
            color: #e53935;
            cursor: pointer;
            font-size: 1.3em;
            margin-left: 8px;
        }
        .remove-row:hover { color: #b71c1c; }
        hr { border: none; border-top: 1px solid #bbdefb; margin: 30px 0 20px 0; }
        .section-disabled { display: none !important; }
        button[type="submit"] {
            background: #1976d2;
            color: #fff;
            border: none;
            padding: 10px 32px;
            border-radius: 7px;
            font-size: 1.1em;
            font-weight: bold;
            margin-top: 30px;
            cursor: pointer;
            transition: background 0.2s;
            display: block;
        }
        button[type="submit"]:hover { background: #0d47a1; }
        .livraisons-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 10px;
        }
        .livraisons-header h3 { margin: 0; }
        .avance-section { display: none; margin-top: 10px; }
        .show { display: block !important; }
        .add-avance-btn { margin-bottom: 0; }
        .hide-when-not-normal { }
        .hide-save { margin-top: 20px !important; }
    </style>
</head>
<body>
<div class="container-sale">
    <h2>Ajouter Vente - Camion: <?= htmlspecialchars($truck['driver_name']) ?> (<?= htmlspecialchars($date) ?>)</h2>
    <form action="save_sale.php" method="post" id="saleForm" autocomplete="off">
        <input type="hidden" name="truck_id" value="<?= htmlspecialchars($truck_id) ?>">
        <input type="hidden" name="sale_date" value="<?= htmlspecialchars($date) ?>">

        <label for="day_state">Type de jour</label>
        <select name="day_state" id="day_state">
            <option value="normal">Normal</option>
            <option value="holiday">Jour Férié</option>
            <option value="absent">Absent</option>
            <option value="issue">Problème Camion</option>
        </select>

        <div id="form-sections" class="hide-when-not-normal">
            <h3>Données de Vente</h3>
            <label>Chargement Usine</label>
            <select id="usine_load_select" onchange="document.getElementById('usine_load_input').value=this.value">
                <option value="">Choisir...</option>
                <option value="210">210</option>
                <option value="420">420</option>
                <option value="630">630</option>
            </select>
            <input type="number" id="usine_load_input" name="usine_load" value="0" min="0" style="margin-top:6px;">

            <label>Chargement Dépôt</label>
            <input type="number" name="depot_load" value="0" min="0">

            <label>Ventes Net (12KG)</label>
            <input type="number" name="ventes_net_12kg" value="0" min="0">

            <label>Crédit</label>
            <input type="number" name="credit" value="0" min="0">

            <label>Consignation</label>
            <input type="number" name="consignation" value="0" min="0">

            <label>Retour Plein</label>
            <input type="number" name="returned_full" value="0" min="0">

            <label>Retour Endommagé</label>
            <input type="number" name="damaged" value="0" min="0">

            <label>Bouteilles Étrangères (retournées)</label>
            <input type="number" name="foreign_bottles" value="0" min="0">

            <label>Ventes 3KG</label>
            <input type="number" name="ventes_3kg" value="0" min="0">

            <hr>
            <div class="livraisons-header">
                <h3>Livraisons</h3>
                <button type="button" class="add-livraison-btn" onclick="addLivraison()">+ Ajouter Livraison</button>
            </div>
            <div id="livraisons"></div>

            <hr>
            <h3>Dépenses</h3>
            <div id="expenses">
                <div class="row-flex">
                    <input type="text" name="expense_labels[]" placeholder="Dépense">
                    <input type="number" name="expense_amounts[]" placeholder="Montant" value="0" min="0">
                    <span class="remove-row" onclick="this.parentElement.remove()" title="Supprimer">&times;</span>
                </div>
            </div>
            <button type="button" class="add-row" onclick="addExpense()">+ Ajouter Dépense</button>

            <hr>
            <button type="button" class="add-avance-btn" onclick="toggleAvance()">+ Ajouter Avance/Différence</button>
            <div id="avance-section" class="avance-section">
                <h3>Avance & Différence étrangères</h3>
                <label>Montant Avance</label>
                <input type="number" name="avance_amount" value="0" min="0">

                <label>Différence étrangères (en MAD)</label>
                <input type="number" step="0.01" name="difference_etrangeres" value="0.00" min="0">
            </div>
        </div>
        <button type="submit" id="saveBtn">Enregistrer</button>
    </form>
</div>
<script>
const livreurs = <?= json_encode($livreurs) ?>;

function addExpense() {
    const container = document.getElementById('expenses');
    const row = document.createElement('div');
    row.classList.add('row-flex');
    row.innerHTML = `
        <input type="text" name="expense_labels[]" placeholder="Dépense">
        <input type="number" name="expense_amounts[]" placeholder="Montant" value="0" min="0">
        <span class="remove-row" onclick="this.parentElement.remove()" title="Supprimer">&times;</span>
    `;
    container.appendChild(row);
}

function addLivraison() {
    const container = document.getElementById('livraisons');
    const row = document.createElement('div');
    row.classList.add('row-flex');
    let select = `<select name="livraison_livreurs[]"><option value="">-- Livreur --</option>`;
    livreurs.forEach(l => {
        select += `<option value="${l.id}">${l.nom.replace(/"/g, '&quot;')}</option>`;
    });
    select += `</select>`;
    row.innerHTML = `
        <input type="text" name="livraison_names[]" placeholder="Produit ou code">
        <input type="number" name="livraison_quantities[]" placeholder="Quantité" value="0" min="0">
        ${select}
        <span class="remove-row" onclick="this.parentElement.remove()" title="Supprimer">&times;</span>
    `;
    container.appendChild(row);
}

function toggleAvance() {
    document.getElementById('avance-section').classList.toggle('show');
}

document.getElementById('day_state').addEventListener('change', toggleFields);

function toggleFields() {
    const value = document.getElementById('day_state').value;
    const section = document.getElementById('form-sections');
    const saveBtn = document.getElementById('saveBtn');
    if (value !== 'normal') {
        section.classList.add('section-disabled');
        saveBtn.classList.add('hide-save');
    } else {
        section.classList.remove('section-disabled');
        saveBtn.classList.remove('hide-save');
    }
}

window.addEventListener('DOMContentLoaded', () => {
    toggleFields();
});
</script>
</body>
</html>
