<?php

/**
 * Delete the product identified by GET id and redirect back to the list.
 *
 * This endpoint performs the deletion when requested; the list page asks
 * for confirmation first. Products on past orders or shipments are
 * protected by foreign keys, so the delete fails and the list says why.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Allow: POST");
    http_response_code(405);
    exit("Method not allowed.");
}



// Require an ID parameter before attempting the delete.
if (!isset($_POST["id"])) {

    die("Product ID not provided.");

}


$productId = input_id($_POST, "id");


// Bind the requested ID so it is treated as data in the DELETE statement.
$stmt = $conn->prepare(
    "DELETE FROM products
     WHERE product_id = ?"
);

$stmt->bind_param(
    "i",
    $productId
);


$deleted = try_execute($stmt);

$stmt->close();


// Redirect before any response body is emitted and stop further processing.
header(
    "Location: view.php?" . ($deleted ? "deleted=1" : "error=in_use")
);

exit;
