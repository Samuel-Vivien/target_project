<?php

/**
 * Edit the quantity of the inventory record identified by GET id.
 *
 * POST updates only the quantity; the store and product stay fixed.
 *
 * Store managers can only edit inventory at their assigned store.
 * Division managers can edit inventory within their assigned district.
 */

require_once "../auth/auth.php";

$user = require_login();

$message = "";

// Determine the manager's authorized store or district.
[$allowedStore, $allowedDistrict] = manager_scope($user);


// Validate the inventory ID.
$inventoryId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if (!$inventoryId) {

    http_response_code(400);
    exit("Invalid or missing inventory ID.");

}


// Join display names while selecting the inventory record by its bound ID.
// Restrict the record to the manager's authorized stores.
$stmt = $conn->prepare(
    "SELECT
        inventory.store_id,
        inventory.inventory_id,
        inventory.quantity,
        stores.store_name,
        products.product_name

     FROM inventory

     JOIN stores
        ON inventory.store_id = stores.store_id

     JOIN products
        ON inventory.product_id = products.product_id

     WHERE inventory.inventory_id = ?

     AND (
         stores.store_id = ?
         OR stores.district_id = ?
     )"
);

$stmt->bind_param(
    "iii",
    $inventoryId,
    $allowedStore,
    $allowedDistrict
);

$stmt->execute();

$result = $stmt->get_result();

$inventory = $result->fetch_assoc();

$stmt->close();


// Reject missing or unauthorized inventory records.
if (!$inventory) {

    http_response_code(404);
    exit("Inventory record not found or access denied.");

}


// Additional store-level authorization.
require_store_access(
    $user,
    (int) $inventory["store_id"]
);


// Accept a replacement stock count for the selected inventory record.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Verify the security token before processing the update.
    verify_csrf();


    // Validate quantity as a non-negative integer.
    $quantity = filter_input(
        INPUT_POST,
        "quantity",
        FILTER_VALIDATE_INT,
        [
            "options" => [
                "min_range" => 0,
                "max_range" => 2147483647
            ]
        ]
    );


    // Zero stock is allowed, but invalid quantities are rejected.
    if ($quantity === false || $quantity === null) {

        $message = "Quantity must be a valid non-negative whole number.";

    } else {

        try {

            // Restrict the UPDATE itself to authorized stores.
            $stmt = $conn->prepare(
                "UPDATE inventory

                 JOIN stores
                    ON inventory.store_id = stores.store_id

                 SET inventory.quantity = ?

                 WHERE inventory.inventory_id = ?

                 AND (
                     stores.store_id = ?
                     OR stores.district_id = ?
                 )"
            );

            $stmt->bind_param(
                "iiii",
                $quantity,
                $inventoryId,
                $allowedStore,
                $allowedDistrict
            );

            if ($stmt->execute()) {

                $affectedRows = $stmt->affected_rows;

                $stmt->close();


                // Recheck the saved record and its authorization.
                $stmt = $conn->prepare(
                    "SELECT inventory.quantity
                     FROM inventory

                     JOIN stores
                        ON inventory.store_id = stores.store_id

                     WHERE inventory.inventory_id = ?

                     AND (
                         stores.store_id = ?
                         OR stores.district_id = ?
                     )"
                );

                $stmt->bind_param(
                    "iii",
                    $inventoryId,
                    $allowedStore,
                    $allowedDistrict
                );

                $stmt->execute();

                $updated = $stmt->get_result()->fetch_assoc();

                $stmt->close();


                if (!$updated) {

                    http_response_code(403);
                    exit("Inventory record unavailable or access denied.");

                }


                // Keep the form synchronized with the database.
                $inventory["quantity"] = $updated["quantity"];


                if ($affectedRows > 0) {

                    $message = "Inventory updated successfully!";

                } elseif ((int) $updated["quantity"] === $quantity) {

                    $message = "Inventory quantity is already up to date.";

                } else {

                    $message = "No inventory update was made.";

                }

            } else {

                $message = "Error updating inventory.";

                $stmt->close();

            }

        } catch (mysqli_sql_exception $error) {

            // Log technical details without exposing them to the user.
            error_log($error->getMessage());

            $message = "Error updating inventory.";

        }
    }
}

?>

<!DOCTYPE html>

<html>

<head>

    <meta charset="UTF-8">

    <title>Update Inventory</title>

</head>

<body>

<h1>Update Inventory</h1>


<p>

    <strong>Logged in as:</strong>

    <?php
    echo htmlspecialchars($user["username"]);
    ?>

</p>


<p>

    <strong>Role:</strong>

    <?php

    echo $user["role"] === "store_manager"
        ? "Store Manager"
        : "Division Manager";

    ?>

</p>


<?php

// Escape feedback before inserting it into the HTML response.
if (!empty($message)) {
    echo "<p>" . htmlspecialchars($message) . "</p>";
}

?>


<p>

    <strong>Store:</strong>

    <?php
    echo htmlspecialchars(
        $inventory["store_name"]
    );
    ?>

</p>


<p>

    <strong>Product:</strong>

    <?php
    echo htmlspecialchars(
        $inventory["product_name"]
    );
    ?>

</p>


<form method="POST">

    <!-- CSRF protection -->

    <input
        type="hidden"
        name="csrf_token"
        value="<?php echo htmlspecialchars(csrf_token()); ?>"
    >


    <label>
        Quantity:
    </label>

    <br>

    <input
        type="number"
        name="quantity"
        min="0"
        max="2147483647"
        step="1"
        value="<?php echo (int) $inventory["quantity"]; ?>"
        required
    >

    <br><br>

    <button type="submit">
        Update Inventory
    </button>

</form>


<br>

<a href="view.php">
    Back to Inventory
</a>

<br><br>

<a href="../index.php">
    Back to Dashboard
</a>

</body>

</html>