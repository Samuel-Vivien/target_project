<?php

/**
 * Display the management dashboard and navigation page.
 * Restrict store access based on the logged-in manager.
 */

require_once "auth/auth.php";

// Require the user to be logged in
$user = require_login();

// Determine the manager's assigned store or district
[$allowedStore, $allowedDistrict] = manager_scope($user);

// Retrieve stores that the manager is authorized to access
$stmt = $conn->prepare(
    "SELECT
        s.store_id,
        s.store_name,
        d.district_name

     FROM stores s

     JOIN districts d
        ON s.district_id = d.district_id

     WHERE s.store_id = ?
        OR s.district_id = ?

     ORDER BY s.store_name"
);

$stmt->bind_param(
    "ii",
    $allowedStore,
    $allowedDistrict
);

$stmt->execute();

$stores = $stmt->get_result();

?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Target Database System</title>
</head>

<body>

<h1>Target Database Management System</h1>

<!-- Manager Information -->

<h2>
    Welcome,
    <?php echo htmlspecialchars($user["username"]); ?>
</h2>

<p>
    <strong>Role:</strong>

    <?php

    if ($user["role"] === "store_manager") {

        echo "Store Manager";

    } elseif ($user["role"] === "division_manager") {

        echo "Division Manager";

    }

    ?>
</p>

<!-- Assigned Stores -->

<h3>Assigned Stores</h3>

<ul>

    <?php while ($store = $stores->fetch_assoc()) { ?>

        <li>

            <?php
            echo htmlspecialchars($store["store_name"]);
            ?>

            -

            <?php
            echo htmlspecialchars($store["district_name"]);
            ?>

        </li>

    <?php } ?>

</ul>

<hr>

<!-- Management Navigation -->

<h2>Management</h2>

<ul>

    <li>
        <a href="inventory/view.php">
            View Inventory
        </a>
    </li>

    <li>
        <a href="products/view.php">
            View Products
        </a>
    </li>

    <li>
        <a href="stores/view.php">
            View Stores
        </a>
    </li>

    <li>
        <a href="customers/view.php">
            View Customers
        </a>
    </li>

    <li>
        <a href="orders/view.php">
            View Orders
        </a>
    </li>

    <li>
        <a href="shipments/view.php">
            View Shipments
        </a>
    </li>

    <li>
        <a href="suppliers/view.php">
            View Suppliers
        </a>
    </li>

</ul>

<hr>

<!-- Logout -->

<form method="POST" action="auth/logout.php">

    <input
        type="hidden"
        name="csrf_token"
        value="<?php echo htmlspecialchars(csrf_token()); ?>"
    >

    <button type="submit">
        Logout
    </button>

</form>

</body>
</html>