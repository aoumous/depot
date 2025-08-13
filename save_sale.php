<?php
require 'db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $pdo->beginTransaction();

        // Insert the sale
        $sale_sql = "INSERT INTO sales
            (day_state, truck_id, sale_date, usine_load, depot_load, ventes_net_12kg, ventes_3kg, credit, consignation, returned_full, damaged, foreign_bottles)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $sale_data = [
            $_POST['day_state'],
            $_POST['truck_id'],
            $_POST['sale_date'],
            $_POST['usine_load'],
            $_POST['depot_load'],
            $_POST['ventes_net_12kg'],
            $_POST['ventes_3kg'],
            $_POST['credit'],
            $_POST['consignation'],
            $_POST['returned_full'],
            $_POST['damaged'],
            $_POST['foreign_bottles']
        ];
        $stmt = $pdo->prepare($sale_sql);
        $stmt->execute($sale_data);
        $sale_id = $pdo->lastInsertId();

        // Insert all livraisons with all fields
        if (
            !empty($_POST['livraison_names']) && is_array($_POST['livraison_names'])
            && !empty($_POST['livraison_quantities']) && is_array($_POST['livraison_quantities'])
            && !empty($_POST['livraison_truck_ids']) && is_array($_POST['livraison_truck_ids'])
            && !empty($_POST['livraison_dates']) && is_array($_POST['livraison_dates'])
            && !empty($_POST['livraison_livreurs']) && is_array($_POST['livraison_livreurs'])
        ) {
            $stmtLiv = $pdo->prepare("INSERT INTO livraisons (sale_id, name, quantity, truck_id, date, livreur_id) VALUES (?, ?, ?, ?, ?, ?)");
            $count = count($_POST['livraison_names']);
            for ($i = 0; $i < $count; $i++) {
                $name = $_POST['livraison_names'][$i] ?? null;
                $quantity = $_POST['livraison_quantities'][$i] ?? null;
                $truck_id = $_POST['livraison_truck_ids'][$i] ?? null;
                $date = $_POST['livraison_dates'][$i] ?? null;
                $livreur_id = $_POST['livraison_livreurs'][$i] ?? null;
                if (empty($name) || empty($quantity)) continue;
                $stmtLiv->execute([
                    $sale_id,
                    $name,
                    $quantity,
                    $truck_id,
                    $date,
                    $livreur_id
                ]);
            }
        }

        // Insert related expenses if present
        if (!empty($_POST['expense_labels']) && is_array($_POST['expense_labels'])) {
            $stmtExp = $pdo->prepare("INSERT INTO expenses (sale_id, date, label, amount) VALUES (?, ?, ?, ?)");
            foreach ($_POST['expense_labels'] as $i => $label) {
                if (empty($label)) continue;
                $amount = $_POST['expense_amounts'][$i] ?? null;
                if ($amount === null || $amount === '') continue;
                $stmtExp->execute([
                    $sale_id,
                    $_POST['sale_date'],
                    $label,
                    $amount
                ]);
            }
        }

        // Insert avance if present
        if (isset($_POST['avance_amount']) && $_POST['avance_amount'] !== '') {
            $avance_amount = $_POST['avance_amount'];
            $difference_etrangeres = $_POST['difference_etrangeres'] ?? 0;
            $stmtAv = $pdo->prepare("INSERT INTO avances (sale_id, avance_amount, difference_etrangeres) VALUES (?, ?, ?)");
            $stmtAv->execute([
                $sale_id,
                $avance_amount,
                $difference_etrangeres
            ]);
        }

        $pdo->commit();

        // Redirect to details page
        header("Location: details.php?truck_id=" . urlencode($_POST['truck_id']) . "&date=" . urlencode($_POST['sale_date']));
        exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        echo "Erreur lors de l'enregistrement : " . $e->getMessage();
    }
}
?>
