<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
require 'db.php';

$sale_id = $_GET['id'] ?? null;
$truck_id = $_GET['truck_id'] ?? null;
$sale_date = $_GET['date'] ?? null;

if (!$sale_id || !$truck_id || !$sale_date) {
    echo "Paramètres manquants.";
    exit;
}



// حذف جميع البيانات المرتبطة
$pdo->prepare("DELETE FROM expenses WHERE sale_id = ?")->execute([$sale_id]);
$pdo->prepare("DELETE FROM livraisons WHERE sale_id = ?")->execute([$sale_id]);
$pdo->prepare("DELETE FROM avances WHERE sale_id = ?")->execute([$sale_id]);
$pdo->prepare("DELETE FROM consig_sell WHERE truck_id = ?")->execute([$truck_id]);
$pdo->prepare("DELETE FROM sales WHERE id = ?")->execute([$sale_id]);
$pdo->prepare("DELETE FROM credit_payments WHERE driver_id = ?")->execute([$truck_id]);
header("Location: dashboard.php");
exit;
?>