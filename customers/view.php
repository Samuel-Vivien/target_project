<?php

/**
 * List customers alphabetically by last name, then first name, with order totals.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

// Keep the directory ordered by surname, then given name.
$sql = "
    SELECT
        customers.customer_id,
        customers.first_name,
        customers.last_name,
        customers.email,
        customers.phone,
        customers.created_at,
        COUNT(DISTINCT orders.order_id) AS order_count,
        COALESCE(SUM(order_items.quantity * order_items.unit_price), 0) AS lifetime_spend
    FROM customers
    LEFT JOIN orders
        ON orders.customer_id = customers.customer_id
        AND " . store_scope_sql("orders.store_id") . "
    LEFT JOIN order_items
        ON order_items.order_id = orders.order_id
    GROUP BY
        customers.customer_id,
        customers.first_name,
        customers.last_name,
        customers.email,
        customers.phone,
        customers.created_at
    ORDER BY customers.last_name, customers.first_name
";

$result = $conn->query($sql);


render_header("Customers", "customers");

?>

<header class="page-head">
    <div>
        <h1>Customers</h1>
        <p class="page-head__sub"><?php echo $result->num_rows; ?> <?php echo $result->num_rows === 1 ? "customer" : "customers"; ?> on file.</p>
    </div>

    <div class="page-head__actions">
        <a class="btn" href="add.php">Add customer</a>
    </div>
</header>

<section class="panel">

    <?php if ($result->num_rows === 0) { ?>

        <div class="empty">
            <strong>No customers yet.</strong>
            <a href="add.php">Add a customer</a> before creating an order.
        </div>

    <?php } else { ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th class="tight">ID</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Customer since</th>
                        <th class="num">Orders</th>
                        <th class="num">Spend</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()) { ?>
                        <tr>
                            <td class="id tight">#<?php echo (int) $row["customer_id"]; ?></td>
                            <td class="cell-main"><?php echo e($row["first_name"] . " " . $row["last_name"]); ?></td>
                            <td><a href="mailto:<?php echo e($row["email"]); ?>"><?php echo e($row["email"]); ?></a></td>
                            <td><?php echo $row["phone"] ? e($row["phone"]) : '<span class="muted">None</span>'; ?></td>
                            <td><?php echo e(nice_date($row["created_at"])); ?></td>
                            <td class="num"><?php echo (int) $row["order_count"]; ?></td>
                            <td class="num"><?php echo money($row["lifetime_spend"]); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

    <?php } ?>

</section>

<?php render_footer(); ?>
