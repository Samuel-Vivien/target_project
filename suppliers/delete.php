<?php

/**
 * Delete the supplier identified by GET id and redirect back to the list.
 *
 * The edit page asks for confirmation first. Its price list goes with it
 * (ON DELETE CASCADE). Suppliers referenced by shipments are protected by
 * a foreign key, so the delete fails and the list says why.
 */

require_once "../config/database.php";
require_once "../includes/layout.php";


if (!isset($_GET["id"])) {
    die("Supplier ID not provided.");
}

$supplierId = intval($_GET["id"]);

$stmt = $conn->prepare("DELETE FROM suppliers WHERE supplier_id = ?");
$stmt->bind_param("i", $supplierId);

$deleted = try_execute($stmt);

$stmt->close();

header("Location: view.php?" . ($deleted ? "deleted=1" : "error=in_use"));
exit;
