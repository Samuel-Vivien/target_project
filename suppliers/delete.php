<?php

/**
 * Delete the supplier identified by GET id and redirect back to the list.
 *
 * The edit page asks for confirmation first. Its price list is removed with
 * it in one transaction. target_mock_XAMPP.sql also cascades this delete;
 * removing it here keeps the page working on a database imported before
 * that cascade was added. Suppliers referenced by shipments are
 * protected by a foreign key, so the delete fails, everything is rolled
 * back, and the list says why.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    http_response_code(405);
    exit("Method not allowed.");
}



if (!isset($_POST["id"])) {
    die("Supplier ID not provided.");
}

$supplierId = input_id($_POST, "id");

$conn->begin_transaction();

$deleted = true;

foreach ([
    "DELETE FROM supplier_products WHERE supplier_id = ?",
    "DELETE FROM suppliers WHERE supplier_id = ?",
] as $sql) {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $supplierId);
    $deleted = try_execute($stmt);
    $stmt->close();

    if (!$deleted) {
        break;
    }
}

if ($deleted) {
    $conn->commit();
} else {
    $conn->rollback();
}

header("Location: view.php?" . ($deleted ? "deleted=1" : "error=in_use"));
exit;
