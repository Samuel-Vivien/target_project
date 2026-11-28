<?php

/**
 * Delete the supplier identified by GET id and redirect back to the list.
 *
 * The edit page asks for confirmation first. Its price list goes with it
 * (removed explicitly in the same transaction). Suppliers referenced by shipments are protected by
 * a foreign key, so the delete fails and the list says why.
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

// The XAMPP foreign key restricts deletion; remove the price list explicitly.
$conn->begin_transaction();
try {
    $stmt = $conn->prepare("DELETE FROM supplier_products WHERE supplier_id = ?");
    $stmt->bind_param("i", $supplierId);
    $stmt->execute();
    $stmt->close();
    $stmt = $conn->prepare("DELETE FROM suppliers WHERE supplier_id = ?");
    $stmt->bind_param("i", $supplierId);
    $stmt->execute();
    $deleted = $stmt->affected_rows === 1;
    $stmt->close();
    $conn->commit();
} catch (mysqli_sql_exception $error) {
    $conn->rollback();
    $deleted = false;
}

header("Location: view.php?" . ($deleted ? "deleted=1" : "error=in_use"));
exit;
