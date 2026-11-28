<?php

/**
 * List stores and their locations alphabetically by store name, with stock totals.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

// Retrieve locations in alphabetical order with a summary of what each one stocks.
$sql = "
    SELECT
        stores.store_id,
        stores.store_name,
        stores.city,
        stores.state,
        COUNT(inventory.inventory_id) AS product_count,
        COALESCE(SUM(inventory.quantity), 0) AS units,
        COALESCE(SUM(inventory.quantity <= 5), 0) AS restock_count,
        COALESCE(SUM(inventory.quantity * products.price), 0) AS retail_value
    FROM stores
    LEFT JOIN inventory
        ON inventory.store_id = stores.store_id
    LEFT JOIN products
        ON products.product_id = inventory.product_id
    WHERE " . store_scope_sql() . "
    GROUP BY
        stores.store_id,
        stores.store_name,
        stores.city,
        stores.state
    ORDER BY stores.store_name
";

$result = $conn->query($sql);


render_header("Stores", "stores");

?>

<header class="page-head">
    <div>
        <h1>Stores</h1>
        <p class="page-head__sub">Your assigned locations and what they have on their shelves.</p>
    </div>
</header>

<section class="panel">

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th class="tight">ID</th>
                    <th>Store</th>
                    <th>Location</th>
                    <th class="num">Products</th>
                    <th class="num">Units</th>
                    <th>Needs restock</th>
                    <th class="num">Retail value</th>
                    <th class="tight"><span class="visually-hidden">Actions</span></th>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()) { ?>
                    <tr>
                        <td class="id tight">#<?php echo (int) $row["store_id"]; ?></td>
                        <td class="cell-main"><?php echo e($row["store_name"]); ?></td>
                        <td><?php echo e($row["city"] . ", " . $row["state"]); ?></td>
                        <td class="num"><?php echo (int) $row["product_count"]; ?></td>
                        <td class="num"><?php echo number_format($row["units"]); ?></td>
                        <td>
                            <?php if ((int) $row["restock_count"] > 0) { ?>
                                <span class="pill pill--low"><?php echo (int) $row["restock_count"]; ?> <?php echo (int) $row["restock_count"] === 1 ? "product" : "products"; ?></span>
                            <?php } else { ?>
                                <span class="muted">None</span>
                            <?php } ?>
                        </td>
                        <td class="num"><?php echo money($row["retail_value"]); ?></td>
                        <td class="tight">
                            <a class="link-action" href="../inventory/view.php?store=<?php echo (int) $row["store_id"]; ?>">View stock</a>
                        </td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>

</section>

<?php render_footer(); ?>
