<?php

/**
 * Suppliers & margins report: shipment spend by supplier, gross margin
 * per product (retail price against the lowest supplier cost), and each
 * supplier's price list.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";
require_once "../includes/charts.php";


// Shipment spend per supplier, split into received and still planned.
$spendRows = $conn->query(
    "SELECT
        suppliers.supplier_name,
        suppliers.active,
        COUNT(DISTINCT shipments.shipment_id) AS shipment_count,
        COALESCE(SUM((CASE WHEN shipments.received_date IS NOT NULL THEN shipment_items.quantity_received ELSE shipment_items.quantity_planned END) * shipment_items.unit_cost), 0) AS spend,
        COALESCE(SUM(CASE WHEN shipments.received_date IS NOT NULL
                          THEN shipment_items.quantity_received * shipment_items.unit_cost END), 0) AS received_spend,
        COALESCE(SUM(shipment_items.quantity_planned), 0) AS units
     FROM suppliers
     LEFT JOIN shipments ON shipments.supplier_id = suppliers.supplier_id AND " . store_scope_sql("shipments.store_id") . "
     LEFT JOIN shipment_items ON shipment_items.shipment_id = shipments.shipment_id
     GROUP BY suppliers.supplier_id, suppliers.supplier_name, suppliers.active
     ORDER BY spend DESC, suppliers.supplier_name"
)->fetch_all(MYSQLI_ASSOC);

$bySupplier = array_map(function ($row) {
    $count = (int) $row["shipment_count"];

    return [
        "label" => $row["supplier_name"] . ($row["active"] ? "" : " (inactive)"),
        "value" => $row["spend"],
        "note" => $count . ($count === 1 ? " shipment" : " shipments") . ", " . money($row["received_spend"]) . " received",
    ];
}, $spendRows);

$totalSpend = array_sum(array_column($spendRows, "spend"));
$receivedSpend = array_sum(array_column($spendRows, "received_spend"));


// Gross margin per product: (price - lowest supplier cost) / price.
$marginRows = $conn->query(
    "SELECT
        products.product_name,
        products.price,
        MIN(supplier_products.unit_cost) AS best_cost,
        COUNT(supplier_products.supplier_id) AS supplier_count
     FROM products
     JOIN supplier_products ON supplier_products.product_id = products.product_id
     GROUP BY products.product_id, products.product_name, products.price
     HAVING MIN(supplier_products.unit_cost) IS NOT NULL
     ORDER BY (products.price - MIN(supplier_products.unit_cost)) / NULLIF(products.price, 0) DESC"
)->fetch_all(MYSQLI_ASSOC);

$byMargin = array_map(fn ($row) => [
    "label" => $row["product_name"],
    "value" => $row["price"] > 0 ? ($row["price"] - $row["best_cost"]) / $row["price"] * 100 : 0,
    "note" => money($row["price"]) . " price, " . money($row["best_cost"]) . " cost",
], $marginRows);


// Products with no supplier at all cannot be restocked.
$unsupplied = $conn->query(
    "SELECT products.product_name
     FROM products
     LEFT JOIN supplier_products ON supplier_products.product_id = products.product_id
     WHERE supplier_products.supplier_id IS NULL
     ORDER BY products.product_name"
)->fetch_all(MYSQLI_ASSOC);


// Full price list, grouped by supplier.
$priceList = $conn->query(
    "SELECT
        suppliers.supplier_name,
        suppliers.active,
        products.product_name,
        supplier_products.unit_cost,
        products.price
     FROM supplier_products
     JOIN suppliers ON suppliers.supplier_id = supplier_products.supplier_id
     JOIN products ON products.product_id = supplier_products.product_id
     ORDER BY suppliers.supplier_name, products.product_name"
)->fetch_all(MYSQLI_ASSOC);


$percent = fn ($v) => number_format($v, 1) . "%";

render_header("Suppliers & margins report", "report-purchasing");

?>

<header class="page-head">
    <div>
        <h1>Suppliers &amp; margins</h1>
        <p class="page-head__sub">Supplier costs and margins. Shipment totals use your assigned stores and known costs; receipts use actual quantities.</p>
        <ul class="facts">
            <li><strong><?php echo money($totalSpend); ?></strong> shipped or planned</li>
            <li><strong><?php echo money($receivedSpend); ?></strong> received</li>
            <li><strong><?php echo count($marginRows); ?></strong> products with a supplier</li>
            <li><strong><?php echo count($unsupplied); ?></strong> without one</li>
        </ul>
    </div>
</header>

<div class="stack">

    <div class="grid-2">
        <?php echo bar_chart("Shipment spend by supplier", $bySupplier, "money", "Spend", "All shipments, planned and received"); ?>
        <?php echo bar_chart("Gross margin by product", $byMargin, $percent, "Margin", "Retail price against the lowest supplier cost"); ?>
    </div>

    <section class="panel">
        <div class="panel__head">
            <h2>Supplier price lists</h2>
            <p>Unit cost to us against the shelf price</p>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Supplier</th>
                        <th>Product</th>
                        <th class="num">Unit cost</th>
                        <th class="num">Retail price</th>
                        <th class="num">Margin per unit</th>
                        <th class="num">Margin</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($priceList as $row) {
                        $unitMargin = $row["unit_cost"] === null ? null : $row["price"] - $row["unit_cost"]; ?>
                        <tr>
                            <td>
                                <span class="cell-main"><?php echo e($row["supplier_name"]); ?></span>
                                <?php if (!$row["active"]) { ?><span class="cell-sub">Inactive</span><?php } ?>
                            </td>
                            <td><?php echo e($row["product_name"]); ?></td>
                            <td class="num"><?php echo money($row["unit_cost"]); ?></td>
                            <td class="num"><?php echo money($row["price"]); ?></td>
                            <td class="num"><?php echo money($unitMargin); ?></td>
                            <td class="num cell-main"><?php echo $unitMargin !== null && $row["price"] > 0 ? $percent($unitMargin / $row["price"] * 100) : "n/a"; ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($unsupplied) { ?>
        <section class="panel panel--attention">
            <div class="panel__head">
                <h2>Products with no supplier</h2>
                <p>These can't be added to a shipment until a supplier lists them</p>
            </div>
            <ul class="list">
                <?php foreach ($unsupplied as $row) { ?>
                    <li><span class="cell-main"><?php echo e($row["product_name"]); ?></span></li>
                <?php } ?>
            </ul>
        </section>
    <?php } ?>

</div>

<?php echo chart_script(); ?>

<?php render_footer(); ?>
