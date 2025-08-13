<?php
if (!isset($_SESSION)) session_start();
?>
<!-- Navbar -->
<style>
html, body {
    margin: 0;
    padding: 0;
}
    .navbar {
        background: #1976d2;
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 0 24px;
        height: 62px;
        position: sticky;
        top: 0;
        z-index: 100;
        box-shadow: 0 2px 10px #1976d211;
    }
    .navbar-left {
        display: flex;
        align-items: center;
        gap: 18px;
    }
    .navbar-left img.logo {
        height: 48px;
        width: 48px;
        object-fit: contain;
        border-radius: 7px;
        background: #fff;
        margin-right: 8px;
        box-shadow: 0 1px 6px #e3f2fd;
    }
    .navbar-brand {
        font-weight: 700;
        font-size: 1.15em;
        letter-spacing: 1px;
        color: #fff;
        margin-right: 12px;
        white-space: nowrap;
    }
    .navbar-links {
        display: flex;
        align-items: center;
        gap: 10px;
    }
    .navbar a {
        color: #fff;
        text-decoration: none;
        font-weight: 500;
        padding: 6px 11px;
        border-radius: 4px;
        transition: background 0.15s, color 0.15s;
        font-size: 1em;
    }
    .navbar a.active, .navbar a:hover {
        background: #0ff2ff;
        color: #1976d2;
        text-decoration: none;
    }
    .navbar-user {
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .navbar .fa-user-circle {
        font-size: 1.25em;
        color: #fff;
    }
    /* Hamburger for mobile */
    .navbar-toggle {
        display: none;
        background: none;
        border: none;
        color: #fff;
        font-size: 1.7em;
        cursor: pointer;
        margin-left: 18px;
    }
    @media (max-width: 900px) {
        .navbar { flex-wrap: wrap; padding: 0 8px; }
        .navbar-left img.logo { height: 38px; width: 38px; }
        .navbar-brand { font-size: 1em; }
    }
    @media (max-width: 650px) {
        .navbar-links {
            display: none;
            flex-direction: column;
            background: #1976d2;
            position: absolute;
            top: 62px;
            left: 0;
            width: 100vw;
            padding: 12px 0 12px 0;
            box-shadow: 0 6px 16px #1976d222;
        }
        .navbar-links.show {
            display: flex;
        }
        .navbar-toggle {
            display: block;
        }
    }
    @media print {
        .navbar { display: none !important; }
    }
</style>
<link rel="icon" type="image/x-icon" href="i/icon.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

<div class="navbar">
    <div class="navbar-left">
        <img src="logo.png" class="logo" alt="Logo">
        <span class="navbar-brand">AIN HAROUDA GAZ</span>
        <button class="navbar-toggle" onclick="toggleNavbar()" aria-label="Menu">
            <i class="fa fa-bars"></i>
        </button>
        <nav class="navbar-links" id="navbar-links">
            <a href="dashboard.php"<?= basename($_SERVER['PHP_SELF']) == 'dashboard.php' ? ' class="active"' : '' ?>>Dashboard</a>
			<a href="livraisons.php"<?= basename($_SERVER['PHP_SELF']) == 'livraisons.php' ? ' class="active"' : '' ?>>Livraisons</a>
            <a href="payments.php"<?= basename($_SERVER['PHP_SELF']) == 'payments.php' ? ' class="active"' : '' ?>>Payments</a>	
            <a href="drivers.php"<?= basename($_SERVER['PHP_SELF']) == 'drivers.php' ? ' class="active"' : '' ?>>Chauffeurs</a>			
            <a href="stats_monthly.php"<?= basename($_SERVER['PHP_SELF']) == 'stats_monthly.php' ? ' class="active"' : '' ?>>Stats Mensuelles</a>
            <a href="depot.php"<?= basename($_SERVER['PHP_SELF']) == 'depot.php' ? ' class="active"' : '' ?>>Dépôt</a>
			<a href="manage.php"<?= basename($_SERVER['PHP_SELF']) == 'manage.php' ? ' class="active"' : '' ?>>Manager</a> 
			<a href="sql_manager.php"<?= basename($_SERVER['PHP_SELF']) == 'sql_manager.php' ? ' class="active"' : '' ?>>SQL</a> 	
           <a href="drip.php"<?= basename($_SERVER['PHP_SELF']) == 'drip.php' ? ' class="active"' : '' ?>>PAYMENTS</a> 	
			<!-- Add more links as needed -->
        </nav>
    </div>
    <div class="navbar-user">
        <?php if (isset($_SESSION['user_id'])): ?>
            <i class="fa fa-user-circle"></i>
            <a href="logout.php">Déconnexion</a>
        <?php else: ?>
            <a href="login.php">Connexion</a>
        <?php endif; ?>
    </div>
</div>
<script>
function toggleNavbar() {
    var links = document.getElementById('navbar-links');
    links.classList.toggle('show');
}
</script>
