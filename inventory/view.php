<?php

/**
 * Display inventory records within the logged-in manager's
 * authorized store or district.
 */

require_once "../auth/auth.php";

$user = require_login();

// Determine the manager's authorized scope.
[$allowedStore, $allowedDistrict] =
    manager_scope($user);


// Retrieve inventory from authorized stores only.
$sql = "
    SELECT
        inventory.inventory_id,
        stores.store_name,
        products.product_name,
        products.price,
        inventory.quantity

    FROM inventory

    JOIN stores
        ON inventory.store_id = stores.store_id

    JOIN products
        ON inventory.product_id = products.product_id

    WHERE (
        stores.store_id = ?
        OR stores.district_id = ?
    )

    ORDER BY
        stores.store_name,
        products.product_name
";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "ii",
    $allowedStore,
    $allowedDistrict
);

$stmt->execute();

$result = $stmt->get_result();

?>

<!DOCTYPE html>
<html>

<head>

    <meta charset="UTF-8">

    <title>Inventory Management</title>

</head>

<body>

<h1>Inventory Management</h1>


<!-- Manager information -->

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


<p>

    <strong>Access Level:</strong>

    <?php

    echo $user["role"] === "store_manager"
        ? "Assigned Store"
        : "Assigned District";

    ?>

</p>


<hr>


<h2>Inventory Records</h2>


<table border="1" cellpadding="8" cellspacing="0">

    <tr>

        <th>Store</th>

        <th>Product</th>

        <th>Price</th>

        <th>Quantity</th>

        <th>Status</th>

        <th>Actions</th>

    </tr>


    <?php if ($result->num_rows > 0) { ?>


        <?php while ($row = $result->fetch_assoc()) { ?>


            <tr>

                <td>

                    <?php

                    echo htmlspecialchars(
                        $row["store_name"]
                    );

                    ?>

                </td>


                <td>

                    <?php

                    echo htmlspecialchars(
                        $row["product_name"]
                    );

                    ?>

                </td>


                <td>

                    $<?php

                    echo number_format(
                        $row["price"],
                        2
                    );

                    ?>

                </td>


                <td>

                    <?php
                    echo (int) $row["quantity"];
                    ?>

                </td>


                <td>

                    <?php

                    if ($row["quantity"] == 0) {

                        echo "Out of Stock";

                    } elseif ($row["quantity"] <= 5) {

                        echo "Low Stock";

                    } elseif ($row["quantity"] <= 15) {

                        echo "Medium Stock";

                    } else {

                        echo "In Stock";

                    }

                    ?>

                </td>


                <td>

                    <a href="edit.php?id=<?php echo (int) $row["inventory_id"]; ?>">
                        Update
                    </a>

                </td>

            </tr>


        <?php } ?>


    <?php } else { ?>


        <tr>

            <td colspan="6">

                No inventory records found
                within your assigned stores.

            </td>

        </tr>


    <?php } ?>


</table>


<br><br>


<a href="../index.php">
    Back to Dashboard
</a>


</body>

</html>

<?php

$stmt->close();

?>