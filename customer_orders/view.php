<?php

/**
 * List orders with customer and store names, newest first.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

// Resolve customer/store names and summarize line items for each order.
$sql = "
    SELECT
        orders.order_id,

        customers.first_name,
        customers.last_name,

        stores.store_name,

        orders.order_date,
        orders.status,

        -- Order total is derived from its line items (not stored).
        COALESCE(SUM(order_items.quantity * order_items.unit_price), 0) AS total_amount,

        COALESCE(SUM(order_items.quantity), 0) AS units,
        GROUP_CONCAT(products.product_name ORDER BY products.product_name SEPARATOR ', ') AS items

    FROM orders

    JOIN customers
        ON orders.customer_id =
           customers.customer_id

    JOIN stores
        ON orders.store_id =
           stores.store_id

    LEFT JOIN order_items
        ON order_items.order_id = orders.order_id

    LEFT JOIN products
        ON products.product_id = order_items.product_id

    WHERE " . store_scope_sql() . "
    GROUP BY
        orders.order_id,
        customers.first_name,
        customers.last_name,
        stores.store_name,
        orders.order_date,
        orders.status

    ORDER BY
        orders.order_date DESC
";

$result = $conn->query($sql);


render_header("Orders", "orders");

?>

<header class="page-head">
    <div>
        <h1>Orders</h1>
        <p class="page-head__sub">Newest first. Each order takes its units out of the store's inventory.</p>
    </div>

    <div class="page-head__actions">
        <a class="btn" href="create.php">Create order</a>
    </div>
</header>

<section class="panel">

    <?php if ($result->num_rows === 0) { ?>

        <div class="empty">
            <strong>No orders yet.</strong>
            <a href="create.php">Create the first order</a>.
        </div>

    <?php } else { ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th class="tight">Order</th>
                        <th>Customer</th>
                        <th>Items</th>
                        <th>Store</th>
                        <th>Placed</th>
                        <th>Status</th>
                        <th class="num">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()) { ?>
                        <tr>
                            <td class="id tight">#<?php echo (int) $row["order_id"]; ?></td>
                            <td class="cell-main"><?php echo e($row["first_name"] . " " . $row["last_name"]); ?></td>
                            <td>
                                <?php echo e($row["items"]); ?>
                                <span class="cell-sub"><?php echo (int) $row["units"]; ?> <?php echo (int) $row["units"] === 1 ? "unit" : "units"; ?></span>
                            </td>
                            <td><?php echo e($row["store_name"]); ?></td>
                            <td><?php echo e(nice_date($row["order_date"], true)); ?></td>
                            <td><span class="pill pill--received"><?php echo e($row["status"]); ?></span></td>
                            <td class="num cell-main"><?php echo money($row["total_amount"]); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

    <?php } ?>

</section>

<?php render_footer(); ?>
