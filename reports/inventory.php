<?php

/**
 * Inventory health report: stock bands per store, retail value by category,
 * and a restock plan that counts shipments already on the way.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";
require_once "../includes/charts.php";


// Count each store's products in every stock band.
$bandRows = $conn->query(
    "SELECT
        stores.store_name,
        COALESCE(SUM(inventory.quantity = 0), 0) AS out_count,
        COALESCE(SUM(inventory.quantity BETWEEN 1 AND 5), 0) AS low_count,
        COALESCE(SUM(inventory.quantity BETWEEN 6 AND 15), 0) AS medium_count,
        COALESCE(SUM(inventory.quantity > 15), 0) AS ok_count
     FROM stores
     LEFT JOIN inventory ON inventory.store_id = stores.store_id
     WHERE " . store_scope_sql() . "
     GROUP BY stores.store_id, stores.store_name
     ORDER BY stores.store_name"
)->fetch_all(MYSQLI_ASSOC);

$byStore = array_map(fn ($row) => [
    "label" => $row["store_name"],
    "parts" => [
        "out" => (int) $row["out_count"],
        "low" => (int) $row["low_count"],
        "medium" => (int) $row["medium_count"],
        "ok" => (int) $row["ok_count"],
    ],
], $bandRows);


// Retail value of stock on hand, by category.
$byCategory = [];

$result = $conn->query(
    "SELECT
        categories.category_name AS label,
        COALESCE(SUM(inventory.quantity * products.price), 0) AS value,
        COALESCE(SUM(inventory.quantity), 0) AS units
     FROM categories
     LEFT JOIN products ON products.category_id = categories.category_id
     LEFT JOIN inventory ON inventory.product_id = products.product_id AND " . store_scope_sql("inventory.store_id") . "
     GROUP BY categories.category_id, categories.category_name
     ORDER BY value DESC"
);

while ($row = $result->fetch_assoc()) {
    $byCategory[] = [
        "label" => $row["label"],
        "value" => $row["value"],
        "note" => number_format($row["units"]) . " units",
    ];
}


// Totals for the header.
$totals = $conn->query(
    "SELECT
        COUNT(*) AS rows_tracked,
        COALESCE(SUM(inventory.quantity), 0) AS units,
        COALESCE(SUM(inventory.quantity * products.price), 0) AS retail_value,
        COALESCE(SUM(inventory.quantity <= 5), 0) AS restock_rows
     FROM inventory
     JOIN products ON products.product_id = inventory.product_id
     WHERE " . store_scope_sql("inventory.store_id") . ""
)->fetch_assoc();


// Restock plan: every row at 5 units or fewer, what is already inbound,
// the projected count once those shipments arrive, and the cheapest supplier.
$restock = $conn->query(
    "SELECT
        products.product_name,
        stores.store_name,
        inventory.quantity,
        COALESCE(incoming.units, 0) AS incoming_units,
        inventory.quantity + COALESCE(incoming.units, 0) AS projected,
        best.supplier_name,
        best.unit_cost
     FROM inventory
     JOIN products ON products.product_id = inventory.product_id
     JOIN stores ON stores.store_id = inventory.store_id
     LEFT JOIN (
        SELECT shipments.store_id, shipment_items.product_id, SUM(shipment_items.quantity_planned) AS units
        FROM shipments
        JOIN shipment_items ON shipment_items.shipment_id = shipments.shipment_id
        WHERE shipments.received_date IS NULL
        GROUP BY shipments.store_id, shipment_items.product_id
     ) AS incoming
        ON incoming.store_id = inventory.store_id
       AND incoming.product_id = inventory.product_id
     LEFT JOIN (
        SELECT supplier_products.product_id, suppliers.supplier_name, supplier_products.unit_cost
        FROM supplier_products
        JOIN suppliers ON suppliers.supplier_id = supplier_products.supplier_id
        WHERE suppliers.active = 1
          AND supplier_products.unit_cost = (
              SELECT MIN(sp2.unit_cost)
              FROM supplier_products AS sp2
              JOIN suppliers AS s2 ON s2.supplier_id = sp2.supplier_id
              WHERE sp2.product_id = supplier_products.product_id
                AND s2.active = 1
          )
     ) AS best
        ON best.product_id = inventory.product_id
     WHERE inventory.quantity <= 5 AND " . store_scope_sql() . "
     ORDER BY projected, inventory.quantity, products.product_name"
)->fetch_all(MYSQLI_ASSOC);


// Products none of the assigned stores carry (every store, for an admin).
$unstocked = $conn->query(
    "SELECT products.product_name, categories.category_name
     FROM products
     JOIN categories ON categories.category_id = products.category_id
     LEFT JOIN inventory ON inventory.product_id = products.product_id AND " . store_scope_sql("inventory.store_id") . "
     WHERE inventory.inventory_id IS NULL
     ORDER BY products.product_name"
)->fetch_all(MYSQLI_ASSOC);


render_header("Inventory health report", "report-inventory");

?>

<header class="page-head">
    <div>
        <h1>Inventory health</h1>
        <p class="page-head__sub">Stock as of <?php echo e(date("M j, Y")); ?>.</p>
        <ul class="facts">
            <li><strong><?php echo number_format($totals["units"]); ?></strong> units on hand</li>
            <li><strong><?php echo money($totals["retail_value"]); ?></strong> at retail</li>
            <li><strong><?php echo (int) $totals["rows_tracked"]; ?></strong> store products tracked</li>
            <li><strong><?php echo (int) $totals["restock_rows"]; ?></strong> need restock</li>
        </ul>
    </div>
</header>

<div class="stack">

    <div class="grid-2">
        <?php echo band_chart("Stock levels by store", $byStore, "How many of each store's products fall in each band"); ?>
        <?php echo bar_chart("Retail value on hand by category", $byCategory, "money", "Retail value"); ?>
    </div>

    <section class="panel panel--attention">
        <div class="panel__head">
            <h2>Restock plan</h2>
            <p>Rows at 5 units or fewer, after counting shipments on the way</p>
        </div>

        <?php if (!$restock) { ?>
            <div class="empty">
                <strong>Nothing needs restocking.</strong>
                Every assigned store has more than 5 units of each product it carries.
            </div>
        <?php } else { ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="num">On hand</th>
                            <th class="num">Inbound</th>
                            <th>After shipments</th>
                            <th>Cheapest active supplier</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($restock as $row) {
                            $projected = (int) $row["projected"]; ?>
                            <tr>
                                <td>
                                    <span class="cell-main"><?php echo e($row["product_name"]); ?></span>
                                    <span class="cell-sub"><?php echo e($row["store_name"]); ?></span>
                                </td>
                                <td class="num"><?php echo (int) $row["quantity"]; ?></td>
                                <td class="num"><?php echo (int) $row["incoming_units"] ?: '<span class="muted">0</span>'; ?></td>
                                <td>
                                    <span class="qty">
                                        <span class="qty__num"><?php echo $projected; ?></span>
                                        <?php echo stock_pill($projected); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ($row["supplier_name"]) { ?>
                                        <?php echo e($row["supplier_name"]); ?>
                                        <span class="cell-sub"><?php echo money($row["unit_cost"]); ?> per unit</span>
                                    <?php } else { ?>
                                        <span class="muted">No active supplier</span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </section>

    <section class="panel">
        <div class="panel__head">
            <?php if ($allowAll === 1) { ?>
                <h2>Products no store carries</h2>
                <p>In the catalog but not stocked anywhere</p>
            <?php } else { ?>
                <h2>Products your stores don't carry</h2>
                <p>In the catalog but not stocked at your assigned stores</p>
            <?php } ?>
        </div>

        <?php if (!$unstocked) { ?>
            <p class="empty"><?php echo $allowAll === 1 ? "Every product is stocked at one or more stores." : "Every product is stocked at one or more of your stores."; ?></p>
        <?php } else { ?>
            <ul class="list">
                <?php foreach ($unstocked as $row) { ?>
                    <li>
                        <span class="cell-main"><?php echo e($row["product_name"]); ?></span>
                        <span class="muted"><?php echo e($row["category_name"]); ?></span>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>
    </section>

</div>

<?php echo chart_script(); ?>

<?php render_footer(); ?>
