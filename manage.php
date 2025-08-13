<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
require 'db.php';

// --- TRAITEMENT AJAX pour camions ---
if (
    isset($_POST['action']) && $_POST['action'] === 'edit_truck'
    && isset($_POST['truck_id'], $_POST['driver_name'], $_POST['matricule'])
    && is_numeric($_POST['truck_id'])
) {
    $id = (int)$_POST['truck_id'];
    $driver = trim($_POST['driver_name']);
    $matricule = trim($_POST['matricule']);
    $sql = "UPDATE trucks SET driver_name = :driver, matricule = :matricule WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['driver' => $driver, 'matricule' => $matricule, 'id' => $id]);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'driver_name' => htmlspecialchars($driver),
        'matricule' => htmlspecialchars($matricule)
    ]);
    exit;
}
if (
    isset($_POST['action']) && $_POST['action'] === 'add_truck'
    && isset($_POST['driver_name'], $_POST['matricule'])
    && $_POST['driver_name'] && $_POST['matricule']
) {
    $driver = trim($_POST['driver_name']);
    $matricule = trim($_POST['matricule']);
    $stmt = $pdo->prepare("INSERT INTO trucks (driver_name, matricule) VALUES (?, ?)");
    $stmt->execute([$driver, $matricule]);
    $id = $pdo->lastInsertId();
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'id' => $id,
        'driver_name' => htmlspecialchars($driver),
        'matricule' => htmlspecialchars($matricule)
    ]);
    exit;
}

// --- TRAITEMENT AJAX pour rest credit ---
if (
    isset($_POST['action']) && $_POST['action'] === 'update_rest_credit'
    && isset($_POST['truck_id'], $_POST['amount'])
    && is_numeric($_POST['truck_id'])
) {
    $truck_id = (int)$_POST['truck_id'];
    $amount = (int)$_POST['amount'];
    $stmt = $pdo->prepare("SELECT id FROM rest_cred WHERE truck = ?");
    $stmt->execute([$truck_id]);
    if ($row = $stmt->fetch()) {
        $stmt2 = $pdo->prepare("UPDATE rest_cred SET amount = ? WHERE truck = ?");
        $stmt2->execute([$amount, $truck_id]);
    } else {
        $stmt2 = $pdo->prepare("INSERT INTO rest_cred (truck, amount) VALUES (?, ?)");
        $stmt2->execute([$truck_id, $amount]);
    }
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'amount' => $amount]);
    exit;
}

// --- TRAITEMENT AJAX pour users ---
if (
    isset($_POST['action']) && $_POST['action'] === 'edit_user'
    && isset($_POST['user_id'], $_POST['username'], $_POST['role'])
    && is_numeric($_POST['user_id'])
) {
    $user_id = (int)$_POST['user_id'];
    $username = trim($_POST['username']);
    $role = ($_POST['role'] === 'admin') ? 'admin' : 'user';
    $sql = "UPDATE users SET username = :username, role = :role WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(['username' => $username, 'role' => $role, 'id' => $user_id]);
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'username' => htmlspecialchars($username), 'role' => $role]);
    exit;
}
if (
    isset($_POST['action']) && $_POST['action'] === 'edit_password'
    && isset($_POST['user_id'], $_POST['password'])
    && is_numeric($_POST['user_id']) && $_POST['password']
) {
    $user_id = (int)$_POST['user_id'];
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
    $stmt->execute([$password, $user_id]);
    header('Content-Type: application/json');
    echo json_encode(['success' => true]);
    exit;
}
if (
    isset($_POST['action']) && $_POST['action'] === 'add_user'
    && isset($_POST['username'], $_POST['password'], $_POST['role'])
    && $_POST['username'] && $_POST['password']
) {
    $username = trim($_POST['username']);
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);
    $role = ($_POST['role'] === 'admin') ? 'admin' : 'user';
    $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
    $stmt->execute([$username, $password, $role]);
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'username' => htmlspecialchars($username), 'role' => $role]);
    exit;
}
if (
    isset($_POST['action']) && $_POST['action'] === 'delete_user'
    && isset($_POST['user_id']) && is_numeric($_POST['user_id'])
) {
    $user_id = (int)$_POST['user_id'];
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    header('Content-Type: application/json');
    echo json_encode(['success' => true]);
    exit;
}

include 'navbar.php';

// Récupération camions
$sql = "SELECT * FROM trucks ORDER BY id ASC";
$stmt = $pdo->query($sql);
$trucks = $stmt->fetchAll();

// Récupère les crédits restants
$rest_cred = [];
$stmt2 = $pdo->query("SELECT truck, amount FROM rest_cred");
foreach ($stmt2 as $row) {
    $rest_cred[$row['truck']] = $row['amount'];
}

// Récupère les utilisateurs
$stmt3 = $pdo->query("SELECT * FROM users ORDER BY id ASC");
$users = $stmt3->fetchAll();
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Camions & Chauffeurs (édition, crédit, logins)</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            font-family: 'Segoe UI', Arial, sans-serif;
            background: #f7f9fb;
            margin: 0;
            padding: 0;
        }
        .container {
            max-width: 1100px;
            margin: 40px auto;
            padding: 0 16px;
        }
        h1, h2 {
            text-align: center;
            color: #2c3e50;
            margin-bottom: 32px;
            letter-spacing: 2px;
        }
        h2 {
            margin-top: 40px;
            color: #b9770e;
        }
        .cards {
            display: flex;
            flex-wrap: wrap;
            gap: 32px;
            justify-content: center;
        }
        .truck-card {
            background: #fff;
            border-radius: 16px;
            box-shadow: 0 4px 24px #0001;
            padding: 32px 28px 28px 28px;
            min-width: 260px;
            max-width: 340px;
            flex: 1 1 280px;
            transition: transform 0.15s, box-shadow 0.15s;
            position: relative;
        }
        .truck-card:hover {
            transform: translateY(-6px) scale(1.03);
            box-shadow: 0 8px 40px #0002;
        }
        .truck-icon {
            width: 52px;
            height: 52px;
            display: block;
            margin: 0 auto 14px auto;
        }
        .driver, .matricule {
            font-size: 1.15em;
            text-align: center;
            margin-bottom: 8px;
            padding: 4px 0;
            border-radius: 6px;
            transition: background 0.2s;
        }
        .driver {
            font-weight: bold;
            color: #2980b9;
        }
        .matricule {
            font-size: 1.05em;
            color: #7f8c8d;
            margin-bottom: 18px;
            letter-spacing: 1px;
        }
        .truck-id {
            position: absolute;
            top: 18px;
            right: 22px;
            background: #2980b9;
            color: #fff;
            padding: 2px 10px;
            border-radius: 8px;
            font-size: 0.95em;
            font-weight: bold;
            letter-spacing: 1px;
        }
        .edit-btn, .save-btn, .cancel-btn, .add-btn {
            display: inline-block;
            margin: 0 4px;
            padding: 6px 18px;
            border: none;
            border-radius: 6px;
            background: #16a085;
            color: #fff;
            font-size: 0.98em;
            cursor: pointer;
            transition: background 0.2s;
        }
        .edit-btn { background: #2980b9; }
        .edit-btn:hover { background: #3498db; }
        .save-btn { background: #16a085; }
        .save-btn:hover { background: #27ae60; }
        .cancel-btn { background: #c0392b; }
        .cancel-btn:hover { background: #e74c3c; }
        .add-btn { background: #27ae60; }
        .add-btn:hover { background: #16a085; }
        .edit-input {
            width: 90%;
            font-size: 1em;
            padding: 4px 7px;
            border: 1px solid #3498db;
            border-radius: 5px;
            margin: 0 auto 8px auto;
            display: block;
            background: #f7f9fb;
            text-align: center;
        }
        .msg-success {
            color: #16a085;
            text-align: center;
            font-size: 0.95em;
            margin-top: 6px;
        }
        .msg-error {
            color: #c0392b;
            text-align: center;
            font-size: 0.95em;
            margin-top: 6px;
        }
        /* Tableau crédit restant */
        table.rest-table {
            width: 100%;
            max-width: 600px;
            margin: 0 auto 40px auto;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 10px #0001;
            border-collapse: collapse;
        }
        table.rest-table th, table.rest-table td {
            padding: 12px 8px;
            text-align: center;
        }
        table.rest-table th {
            background: #2980b9;
            color: #fff;
            font-weight: 600;
            letter-spacing: 1px;
        }
        table.rest-table tr:nth-child(even) {
            background: #f2f6fa;
        }
        table.rest-table tr:hover {
            background: #eaf6ff;
        }
        .rest-amount {
            font-weight: bold;
            color: #b9770e;
        }
        /* Logins */
        .login-table {
            width: 100%;
            max-width: 650px;
            margin: 0 auto 40px auto;
            background: #fff;
            border-radius: 10px;
            box-shadow: 0 2px 10px #0001;
            border-collapse: collapse;
        }
        .login-table th, .login-table td {
            padding: 12px 8px;
            text-align: center;
        }
        .login-table th {
            background: #2980b9;
            color: #fff;
            font-weight: 600;
            letter-spacing: 1px;
        }
        .login-table tr:nth-child(even) {
            background: #f2f6fa;
        }
        .login-table tr:hover {
            background: #eaf6ff;
        }
        .login-edit-btn, .login-save-btn, .login-cancel-btn, .login-delete-btn, .login-pwd-btn {
            display: inline-block;
            margin: 0 4px;
            padding: 5px 13px;
            border: none;
            border-radius: 6px;
            background: #16a085;
            color: #fff;
            font-size: 0.96em;
            cursor: pointer;
            transition: background 0.2s;
        }
        .login-edit-btn { background: #2980b9; }
        .login-edit-btn:hover { background: #3498db; }
        .login-save-btn { background: #16a085; }
        .login-save-btn:hover { background: #27ae60; }
        .login-cancel-btn { background: #c0392b; }
        .login-cancel-btn:hover { background: #e74c3c; }
        .login-delete-btn { background: #c0392b; }
        .login-delete-btn:hover { background: #e74c3c; }
        .login-pwd-btn { background: #b9770e; }
        .login-pwd-btn:hover { background: #f39c12; }
        .login-input {
            width: 90%;
            font-size: 1em;
            padding: 4px 7px;
            border: 1px solid #3498db;
            border-radius: 5px;
            background: #f7f9fb;
            text-align: center;
        }
        .add-login-form, .add-truck-form {
            text-align: center;
            margin-bottom: 20px;
        }
        .add-login-form input, .add-login-form select,
        .add-truck-form input {
            margin: 0 4px 0 0;
            padding: 6px 10px;
            border: 1px solid #ccc;
            border-radius: 5px;
            font-size: 1em;
        }
        .add-login-form button, .add-truck-form button {
            background: #16a085;
            color: #fff;
            border: none;
            border-radius: 5px;
            padding: 7px 18px;
            font-size: 1em;
            cursor: pointer;
            transition: background 0.2s;
        }
        .add-login-form button:hover, .add-truck-form button:hover { background: #27ae60; }
        @media (max-width: 800px) {
            .cards { gap: 18px; }
            .truck-card { min-width: 210px; padding: 20px 10px 18px 10px; }
        }
        @media (max-width: 600px) {
            .cards { flex-direction: column; align-items: center; }
            .truck-card { width: 95%; }
            table.rest-table, .login-table { font-size: 0.95em; }
        }
    </style>
</head>
<body>
<div class="container">
    <h1>Camions & Chauffeurs <span style="font-size:0.7em;color:#7f8c8d;">(édition, ajout, PAS de suppression)</span></h1>

    <form class="add-truck-form" id="add-truck-form" autocomplete="off">
        <input type="text" name="driver_name" placeholder="Nom du chauffeur" required>
        <input type="text" name="matricule" placeholder="Matricule" required>
        <button type="submit" class="add-btn">Ajouter un camion</button>
        <span id="add-truck-msg"></span>
    </form>

    <div class="cards" id="trucks-cards">
        <?php foreach ($trucks as $truck): ?>
            <div class="truck-card" data-id="<?= $truck['id'] ?>">
                <span class="truck-id">#<?= $truck['id'] ?></span>
                <svg class="truck-icon" viewBox="0 0 64 64" fill="none">
                    <rect x="8" y="24" width="32" height="20" rx="4" fill="#2980b9"/>
                    <rect x="40" y="32" width="16" height="12" rx="3" fill="#16a085"/>
                    <circle cx="16" cy="50" r="5" fill="#34495e"/>
                    <circle cx="48" cy="50" r="5" fill="#34495e"/>
                    <rect x="12" y="28" width="20" height="8" rx="2" fill="#fff" opacity="0.5"/>
                </svg>
                <div class="driver" data-field="driver_name"><?= htmlspecialchars($truck['driver_name']) ?></div>
                <div class="matricule" data-field="matricule"><?= htmlspecialchars($truck['matricule']) ?></div>
                <div class="edit-zone" style="text-align:center;">
                    <button class="edit-btn">Modifier</button>
                </div>
                <div class="msg"></div>
            </div>
        <?php endforeach; ?>
    </div>

    <h2>Crédit restant par camion</h2>
    <table class="rest-table" id="rest-table">
        <thead>
            <tr>
                <th>Chauffeur</th>
                <th>Crédit restant (DH)</th>
                <th>Action</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($trucks as $truck): 
                $amount = isset($rest_cred[$truck['id']]) ? $rest_cred[$truck['id']] : 0;
            ?>
            <tr data-truck="<?= $truck['id'] ?>">
                <td><?= htmlspecialchars($truck['driver_name']) ?></td>
                <td class="rest-amount"><?= (int)$amount ?></td>
                <td>
                    <button class="edit-rest-btn" style="background:#16a085;color:#fff;border:none;border-radius:5px;padding:4px 12px;cursor:pointer;">Modifier</button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <h2>Gestion des utilisateurs (logins)</h2>
    <form class="add-login-form" id="add-login-form" autocomplete="off">
        <input type="text" name="username" placeholder="Nom d'utilisateur" required>
        <input type="password" name="password" placeholder="Mot de passe" required>
        <select name="role">
            <option value="user">Utilisateur</option>
            <option value="admin">Admin</option>
        </select>
        <button type="submit">Ajouter</button>
        <span id="add-login-msg"></span>
    </form>
    <table class="login-table" id="login-table">
        <thead>
            <tr>
                <th>Nom d'utilisateur</th>
                <th>Rôle</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody id="users-tbody">
            <?php foreach ($users as $user): ?>
            <tr data-user="<?= $user['id'] ?>">
                <td class="user-username"><?= htmlspecialchars($user['username']) ?></td>
                <td class="user-role"><?= htmlspecialchars($user['role']) ?></td>
                <td>
                    <button class="login-edit-btn">Modifier</button>
                    <button class="login-pwd-btn">Mot de passe</button>
                    <button class="login-delete-btn">Supprimer</button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<script>
// Edition camions
document.querySelectorAll('.truck-card').forEach(function(card) {
    setupTruckCard(card);
});
function setupTruckCard(card) {
    const editBtn = card.querySelector('.edit-btn');
    const driverDiv = card.querySelector('.driver');
    const matriculeDiv = card.querySelector('.matricule');
    const msgDiv = card.querySelector('.msg');
    const editZone = card.querySelector('.edit-zone');
    let origDriver, origMatricule;

    editBtn.onclick = function() {
        origDriver = driverDiv.textContent;
        origMatricule = matriculeDiv.textContent;
        driverDiv.innerHTML = '<input class="edit-input" type="text" value="'+origDriver+'">';
        matriculeDiv.innerHTML = '<input class="edit-input" type="text" value="'+origMatricule+'">';
        editZone.innerHTML = '<button class="save-btn">Enregistrer</button><button class="cancel-btn">Annuler</button>';
        driverDiv.querySelector('input').focus();
        editZone.querySelector('.save-btn').onclick = function() {
            const newDriver = driverDiv.querySelector('input').value.trim();
            const newMatricule = matriculeDiv.querySelector('input').value.trim();
            if (!newDriver || !newMatricule) {
                msgDiv.innerHTML = '<span class="msg-error">Champs obligatoires !</span>';
                return;
            }
            const xhr = new XMLHttpRequest();
            xhr.open('POST', '');
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                if (xhr.status === 200) {
                    try {
                        const res = JSON.parse(xhr.responseText);
                        if (res.success) {
                            driverDiv.textContent = res.driver_name;
                            matriculeDiv.textContent = res.matricule;
                            editZone.innerHTML = '<button class="edit-btn">Modifier</button>';
                            msgDiv.innerHTML = '<span class="msg-success">Modifié !</span>';
                            setTimeout(() => msgDiv.innerHTML = '', 1500);
                            setupTruckCard(card);
                        } else {
                            throw new Error();
                        }
                    } catch(e) {
                        msgDiv.innerHTML = '<span class="msg-error">Erreur serveur.</span>';
                    }
                } else {
                    msgDiv.innerHTML = '<span class="msg-error">Erreur réseau.</span>';
                }
            };
            xhr.send('action=edit_truck&truck_id='+encodeURIComponent(card.getAttribute('data-id'))+
                     '&driver_name='+encodeURIComponent(newDriver)+
                     '&matricule='+encodeURIComponent(newMatricule));
        };
        editZone.querySelector('.cancel-btn').onclick = function() {
            driverDiv.textContent = origDriver;
            matriculeDiv.textContent = origMatricule;
            editZone.innerHTML = '<button class="edit-btn">Modifier</button>';
            msgDiv.innerHTML = '';
            setupTruckCard(card);
        };
    };
}
// Ajout camion
document.getElementById('add-truck-form').onsubmit = function(e) {
    e.preventDefault();
    var form = this;
    var driver_name = form.driver_name.value.trim();
    var matricule = form.matricule.value.trim();
    if (!driver_name || !matricule) {
        document.getElementById('add-truck-msg').textContent = "Champs obligatoires";
        return false;
    }
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '');
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                var res = JSON.parse(xhr.responseText);
                if (res.success) {
                    // Ajout carte camion
                    var div = document.createElement('div');
                    div.className = 'truck-card';
                    div.setAttribute('data-id', res.id);
                    div.innerHTML = `
                        <span class="truck-id">#${res.id}</span>
                        <svg class="truck-icon" viewBox="0 0 64 64" fill="none">
                            <rect x="8" y="24" width="32" height="20" rx="4" fill="#2980b9"/>
                            <rect x="40" y="32" width="16" height="12" rx="3" fill="#16a085"/>
                            <circle cx="16" cy="50" r="5" fill="#34495e"/>
                            <circle cx="48" cy="50" r="5" fill="#34495e"/>
                            <rect x="12" y="28" width="20" height="8" rx="2" fill="#fff" opacity="0.5"/>
                        </svg>
                        <div class="driver" data-field="driver_name">${res.driver_name}</div>
                        <div class="matricule" data-field="matricule">${res.matricule}</div>
                        <div class="edit-zone" style="text-align:center;">
                            <button class="edit-btn">Modifier</button>
                        </div>
                        <div class="msg"></div>
                    `;
                    document.getElementById('trucks-cards').appendChild(div);
                    setupTruckCard(div);
                    // Ajout à la table crédit
                    var tr = document.createElement('tr');
                    tr.setAttribute('data-truck', res.id);
                    tr.innerHTML = `<td>${res.driver_name}</td><td class="rest-amount">0</td><td><button class="edit-rest-btn" style="background:#16a085;color:#fff;border:none;border-radius:5px;padding:4px 12px;cursor:pointer;">Modifier</button></td>`;
                    document.getElementById('rest-table').querySelector('tbody').appendChild(tr);
                    setupRestCreditRow(tr);
                    form.driver_name.value = '';
                    form.matricule.value = '';
                    document.getElementById('add-truck-msg').textContent = "Ajouté !";
                    setTimeout(()=>document.getElementById('add-truck-msg').textContent='',1500);
                } else {
                    document.getElementById('add-truck-msg').textContent = "Erreur serveur";
                }
            } catch(e) {
                document.getElementById('add-truck-msg').textContent = "Erreur serveur";
            }
        } else {
            document.getElementById('add-truck-msg').textContent = "Erreur réseau";
        }
    };
    xhr.send('action=add_truck&driver_name='+encodeURIComponent(driver_name)+'&matricule='+encodeURIComponent(matricule));
};

// Edition rest credit
document.querySelectorAll('.rest-table tr[data-truck]').forEach(setupRestCreditRow);
function setupRestCreditRow(tr) {
    var btn = tr.querySelector('.edit-rest-btn');
    if (!btn) return;
    btn.onclick = function() {
        var tdAmount = tr.querySelector('.rest-amount');
        var oldVal = tdAmount.textContent.trim();
        tdAmount.innerHTML = '<input type="number" min="0" style="width:80px;padding:3px 6px;" value="'+oldVal+'">';
        btn.style.display = 'none';
        var saveBtn = document.createElement('button');
        saveBtn.textContent = 'Enregistrer';
        saveBtn.style = 'background:#2980b9;color:#fff;border:none;border-radius:5px;padding:4px 12px;cursor:pointer;margin-left:6px;';
        btn.parentNode.appendChild(saveBtn);
        var cancelBtn = document.createElement('button');
        cancelBtn.textContent = 'Annuler';
        cancelBtn.style = 'background:#c0392b;color:#fff;border:none;border-radius:5px;padding:4px 12px;cursor:pointer;margin-left:6px;';
        btn.parentNode.appendChild(cancelBtn);

        saveBtn.onclick = function() {
            var newVal = tdAmount.querySelector('input').value;
            var truckId = tr.getAttribute('data-truck');
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '');
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                if (xhr.status === 200) {
                    try {
                        var res = JSON.parse(xhr.responseText);
                        if (res.success) {
                            tdAmount.textContent = res.amount;
                        } else {
                            tdAmount.textContent = oldVal;
                            alert("Erreur serveur.");
                        }
                    } catch(e) {
                        tdAmount.textContent = oldVal;
                        alert("Erreur serveur.");
                    }
                } else {
                    tdAmount.textContent = oldVal;
                    alert("Erreur réseau.");
                }
                saveBtn.remove();
                cancelBtn.remove();
                btn.style.display = '';
            };
            xhr.send('action=update_rest_credit&truck_id='+encodeURIComponent(truckId)+'&amount='+encodeURIComponent(newVal));
        };
        cancelBtn.onclick = function() {
            tdAmount.textContent = oldVal;
            saveBtn.remove();
            cancelBtn.remove();
            btn.style.display = '';
        };
    };
}

// Gestion logins (identique à la version précédente)
document.querySelectorAll('.login-edit-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var tr = btn.closest('tr');
        var tdUsername = tr.querySelector('.user-username');
        var tdRole = tr.querySelector('.user-role');
        var origUsername = tdUsername.textContent;
        var origRole = tdRole.textContent;
        tdUsername.innerHTML = '<input class="login-input" type="text" value="'+origUsername+'">';
        tdRole.innerHTML = '<select class="login-input"><option value="user">Utilisateur</option><option value="admin">Admin</option></select>';
        tdRole.querySelector('select').value = origRole;
        btn.style.display = 'none';
        var saveBtn = document.createElement('button');
        saveBtn.textContent = 'Enregistrer';
        saveBtn.className = 'login-save-btn';
        btn.parentNode.appendChild(saveBtn);
        var cancelBtn = document.createElement('button');
        cancelBtn.textContent = 'Annuler';
        cancelBtn.className = 'login-cancel-btn';
        btn.parentNode.appendChild(cancelBtn);

        saveBtn.onclick = function() {
            var newUsername = tdUsername.querySelector('input').value.trim();
            var newRole = tdRole.querySelector('select').value;
            if (!newUsername) {
                alert('Nom obligatoire');
                return;
            }
            var xhr = new XMLHttpRequest();
            xhr.open('POST', '');
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onload = function() {
                if (xhr.status === 200) {
                    try {
                        var res = JSON.parse(xhr.responseText);
                        if (res.success) {
                            tdUsername.textContent = res.username;
                            tdRole.textContent = res.role;
                        } else {
                            tdUsername.textContent = origUsername;
                            tdRole.textContent = origRole;
                            alert("Erreur serveur.");
                        }
                    } catch(e) {
                        tdUsername.textContent = origUsername;
                        tdRole.textContent = origRole;
                        alert("Erreur serveur.");
                    }
                } else {
                    tdUsername.textContent = origUsername;
                    tdRole.textContent = origRole;
                    alert("Erreur réseau.");
                }
                saveBtn.remove();
                cancelBtn.remove();
                btn.style.display = '';
            };
            xhr.send('action=edit_user&user_id='+encodeURIComponent(tr.getAttribute('data-user'))+'&username='+encodeURIComponent(newUsername)+'&role='+encodeURIComponent(newRole));
        };
        cancelBtn.onclick = function() {
            tdUsername.textContent = origUsername;
            tdRole.textContent = origRole;
            saveBtn.remove();
            cancelBtn.remove();
            btn.style.display = '';
        };
    });
});
document.querySelectorAll('.login-delete-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        if (!confirm('Supprimer cet utilisateur ?')) return;
        var tr = btn.closest('tr');
        var xhr = new XMLHttpRequest();
        xhr.open('POST', '');
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
            if (xhr.status === 200) {
                tr.remove();
            } else {
                alert("Erreur serveur.");
            }
        };
        xhr.send('action=delete_user&user_id='+encodeURIComponent(tr.getAttribute('data-user')));
    });
});
document.querySelectorAll('.login-pwd-btn').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var tr = btn.closest('tr');
        var userId = tr.getAttribute('data-user');
        var newPwd = prompt("Nouveau mot de passe :");
        if (!newPwd) return;
        var xhr = new XMLHttpRequest();
        xhr.open('POST', '');
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.onload = function() {
            if (xhr.status === 200) {
                alert("Mot de passe modifié !");
            } else {
                alert("Erreur serveur.");
            }
        };
        xhr.send('action=edit_password&user_id='+encodeURIComponent(userId)+'&password='+encodeURIComponent(newPwd));
    });
});
document.getElementById('add-login-form').onsubmit = function(e) {
    e.preventDefault();
    var form = this;
    var username = form.username.value.trim();
    var password = form.password.value;
    var role = form.role.value;
    if (!username || !password) {
        document.getElementById('add-login-msg').textContent = "Champs obligatoires";
        return false;
    }
    var xhr = new XMLHttpRequest();
    xhr.open('POST', '');
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        if (xhr.status === 200) {
            try {
                var res = JSON.parse(xhr.responseText);
                if (res.success) {
                    var tr = document.createElement('tr');
                    tr.setAttribute('data-user', 'nouveau');
                    tr.innerHTML = '<td class="user-username">'+res.username+'</td><td class="user-role">'+res.role+'</td><td><button class="login-edit-btn">Modifier</button><button class="login-pwd-btn">Mot de passe</button><button class="login-delete-btn">Supprimer</button></td>';
                    document.getElementById('users-tbody').appendChild(tr);
                    form.username.value = '';
                    form.password.value = '';
                    document.getElementById('add-login-msg').textContent = "Ajouté !";
                    setTimeout(()=>document.getElementById('add-login-msg').textContent='',1500);
                    // Réactive les boutons
                    tr.querySelector('.login-edit-btn').onclick = document.querySelector('.login-edit-btn').onclick;
                    tr.querySelector('.login-delete-btn').onclick = document.querySelector('.login-delete-btn').onclick;
                    tr.querySelector('.login-pwd-btn').onclick = document.querySelector('.login-pwd-btn').onclick;
                } else {
                    document.getElementById('add-login-msg').textContent = "Erreur serveur";
                }
            } catch(e) {
                document.getElementById('add-login-msg').textContent = "Erreur serveur";
            }
        } else {
            document.getElementById('add-login-msg').textContent = "Erreur réseau";
        }
    };
    xhr.send('action=add_user&username='+encodeURIComponent(username)+'&password='+encodeURIComponent(password)+'&role='+encodeURIComponent(role));
};
</script>
</body>
</html>
