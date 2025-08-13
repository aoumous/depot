<?php
session_start();
require 'db.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        header("Location: dashboard.php");
        exit;
    } else {
        $error = "Nom d'utilisateur ou mot de passe incorrect.";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Connexion</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <!-- FontAwesome for eye icon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        body {
            background: #f5f7fa;
            font-family: 'Inter', 'Segoe UI', Arial, sans-serif;
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .login-card {
            background: #fff;
            border-radius: 18px;
            box-shadow: 0 4px 32px #0ff2ff22, 0 1.5px 18px #3a8dde11;
            padding: 38px 32px 32px 32px;
            max-width: 370px;
            width: 95vw;
            margin: 32px auto;
            border: 1.5px solid #e3f2fd;
            position: relative;
        }
        .login-logo {
            display: flex;
            justify-content: center;
            margin-bottom: 18px;
        }
        .login-logo img {
            width: 92px;
            height: 92px;
            object-fit: contain;
            border-radius: 16px;
            box-shadow: 0 2px 8px #e0e7ef;
            background: #f7f9fb;
        }
        .login-card h2 {
            text-align: center;
            color: #222;
            font-size: 1.5em;
            margin-bottom: 30px;
            font-weight: 700;
            letter-spacing: 1px;
        }
        .login-card .error {
            background: #ffeaea;
            color: #b71c1c;
            border: 1px solid #f44336;
            border-radius: 6px;
            text-align: center;
            padding: 10px 0;
            margin-bottom: 18px;
            font-weight: 600;
            font-size: 1em;
        }
        .form-group {
            position: relative;
            margin-bottom: 22px;
            width: 100%;
        }
        .form-input {
            width: 100%;
            box-sizing: border-box;
            padding: 15px 42px 15px 12px;
            border: 1.5px solid #cce4ff;
            border-radius: 7px;
            font-size: 1.08em;
            background: #f6fbff;
            color: #222;
            outline: none;
            transition: border 0.2s, background 0.2s;
        }
        .form-input:focus {
            border: 1.5px solid #1976d2;
            background: #fff;
        }
        .form-label {
            position: absolute;
            left: 14px;
            top: 16px;
            color: #888;
            font-size: 1em;
            pointer-events: none;
            background: transparent;
            transition: 0.18s cubic-bezier(.4,0,.2,1);
            padding: 0 4px;
        }
        .form-input:focus + .form-label,
        .form-input:not(:placeholder-shown) + .form-label {
            top: -10px;
            left: 10px;
            background: #fff;
            color: #1976d2;
            font-size: 0.93em;
            font-weight: 500;
            padding: 0 4px;
        }
        .toggle-password {
            position: absolute;
            right: 10px;
            top: 12px;
            background: none;
            border: none;
            color: #1976d2;
            font-size: 1.14em;
            cursor: pointer;
            padding: 0;
            height: 34px;
            width: 34px;
        }
        .login-card button[type="submit"] {
            width: 100%;
            padding: 13px 0;
            background: linear-gradient(90deg, #1976d2 0%, #0ff2ff 100%);
            color: #fff;
            border: none;
            border-radius: 7px;
            font-size: 1.13em;
            font-weight: bold;
            margin-top: 8px;
            cursor: pointer;
            transition: background 0.18s, color 0.18s;
            box-shadow: 0 2px 8px #1976d222;
        }
        .login-card button[type="submit"]:hover {
            background: #1976d2;
            color: #fff;
        }
        @media (max-width: 500px) {
            .login-card { padding: 16px 2vw 12px 2vw; }
            .login-card h2 { font-size: 1.1em; }
            .login-logo img { width: 64px; height: 64px; }
        }
    </style>
</head>
<body>
<div class="login-card">
    <div class="login-logo">
        <!-- Replace src with your real logo path -->
        <img src="logo.png" alt="Logo">
    </div>
    <h2>Connexion</h2>
    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
    <form method="POST" autocomplete="off">
        <div class="form-group">
            <input type="text" name="username" id="username" class="form-input" placeholder=" " required autocomplete="username">
            <label for="username" class="form-label">Nom d'utilisateur</label>
        </div>
        <div class="form-group">
            <input type="password" name="password" id="password" class="form-input" placeholder=" " required autocomplete="current-password">
            <label for="password" class="form-label">Mot de passe</label>
            <button class="toggle-password" type="button" tabindex="-1" onclick="togglePassword()" aria-label="Afficher le mot de passe">
                <i class="fa-solid fa-eye" id="eye-icon"></i>
            </button>
        </div>
        <button type="submit">Se connecter</button>
    </form>
</div>
<script>
function togglePassword() {
    const pwd = document.getElementById('password');
    const eye = document.getElementById('eye-icon');
    if (pwd.type === "password") {
        pwd.type = "text";
        eye.classList.remove('fa-eye');
        eye.classList.add('fa-eye-slash');
    } else {
        pwd.type = "password";
        eye.classList.remove('fa-eye-slash');
        eye.classList.add('fa-eye');
    }
}
</script>
</body>
</html>
