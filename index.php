<?php

/**
 * Dashboard: stock health per store, items that need restocking,
 * inbound shipments, and the latest orders.
 */

require_once "includes/bootstrap.php";
require_once "includes/layout.php";


// Headline numbers for the page header.
$totals = $conn->query(
    "SELECT
        (SELECT COUNT(*) FROM stores WHERE " . store_scope_sql() . ") AS store_count,
        (SELECT COUNT(*) FROM products) AS product_count,
        COALESCE(SUM(inventory.quantity), 0) AS units,
        COALESCE(SUM(inventory.quantity * products.price), 0) AS retail_value,
        COALESCE(SUM(inventory.quantity <= 5), 0) AS restock_count,
        (SELECT COUNT(*) FROM shipments WHERE received_date IS NULL AND " . store_scope_sql("shipments.store_id") . ") AS inbound_count
     FROM inventory
     JOIN products ON inventory.product_id = products.product_id
     WHERE " . store_scope_sql("inventory.store_id") . ""
)->fetch_assoc();


// Every store with each of its inventory rows, lowest stock first.
// LEFT JOIN keeps stores that have no inventory yet.
$healthResult = $conn->query(
    "SELECT
        stores.store_id,
        stores.store_name,
        stores.city,
        stores.state,
        inventory.quantity,
        products.product_name,
        products.price
     FROM stores
     LEFT JOIN inventory ON inventory.store_id = stores.store_id
     LEFT JOIN products ON inventory.product_id = products.product_id
     WHERE " . store_scope_sql() . "
     ORDER BY stores.store_name, inventory.quantity, products.product_name"
);

$storeHealth = [];

while ($row = $healthResult->fetch_assoc()) {

    $id = $row["store_id"];

    if (!isset($storeHealth[$id])) {
        $storeHealth[$id] = [
            "name" => $row["store_name"],
            "place" => $row["city"] . ", " . $row["state"],
            "bins" => [],
            "units" => 0,
            "value" => 0.0,
            "attention" => 0,
        ];
    }

    if ($row["quantity"] !== null) {
        $qty = (int) $row["quantity"];

        [$band, $bandLabel] = stock_band($qty);

        $storeHealth[$id]["bins"][] = [
            "band" => $band,
            "label" => $bandLabel,
            "name" => $row["product_name"],
            "qty" => $qty,
        ];
        $storeHealth[$id]["units"] += $qty;
        $storeHealth[$id]["value"] += $qty * (float) $row["price"];

        if ($qty <= 5) {
            $storeHealth[$id]["attention"]++;
        }
    }
}


// Rows at 5 units or fewer, with any planned shipment already headed there.
$restock = $conn->query(
    "SELECT
        inventory.inventory_id,
        inventory.quantity,
        products.product_name,
        stores.store_name,
        incoming.units AS incoming_units,
        incoming.next_date
     FROM inventory
     JOIN products ON inventory.product_id = products.product_id
     JOIN stores ON inventory.store_id = stores.store_id
     LEFT JOIN (
        SELECT
            shipments.store_id,
            shipment_items.product_id,
            SUM(shipment_items.quantity_planned) AS units,
            MIN(shipments.planned_date) AS next_date
        FROM shipments
        JOIN shipment_items ON shipment_items.shipment_id = shipments.shipment_id
        WHERE shipments.received_date IS NULL AND " . store_scope_sql("shipments.store_id") . "
        GROUP BY shipments.store_id, shipment_items.product_id
     ) AS incoming
        ON incoming.store_id = inventory.store_id
       AND incoming.product_id = inventory.product_id
     WHERE inventory.quantity <= 5 AND " . store_scope_sql() . "
     ORDER BY inventory.quantity, products.product_name"
);


// Shipments that have not been received, soonest first.
$inbound = $conn->query(
    "SELECT
        shipments.shipment_id,
        shipments.planned_date,
        suppliers.supplier_name,
        stores.store_name,
        COALESCE(SUM(shipment_items.quantity_planned), 0) AS units
     FROM shipments
     JOIN suppliers ON shipments.supplier_id = suppliers.supplier_id
     JOIN stores ON shipments.store_id = stores.store_id
     LEFT JOIN shipment_items ON shipment_items.shipment_id = shipments.shipment_id
     WHERE shipments.received_date IS NULL AND " . store_scope_sql("shipments.store_id") . "
     GROUP BY shipments.shipment_id, shipments.planned_date, suppliers.supplier_name, stores.store_name
     ORDER BY shipments.planned_date
     LIMIT 6"
);


$orders = $conn->query(
    "SELECT
        orders.order_id,
        orders.order_date,
        (SELECT COALESCE(SUM(order_items.quantity * order_items.unit_price), 0)
           FROM order_items
          WHERE order_items.order_id = orders.order_id) AS total_amount,
        customers.first_name,
        customers.last_name,
        stores.store_name
     FROM orders
     JOIN customers ON orders.customer_id = customers.customer_id
     JOIN stores ON orders.store_id = stores.store_id
     WHERE " . store_scope_sql() . "
     ORDER BY orders.order_date DESC
     LIMIT 5"
);


/** Describe how far away a date is, e.g. "in 4 days" or "2 days late". */
function days_until(?string $date): string
{
    if ($date === null || $date === "") {
        return "Not scheduled";
    }

    $today = new DateTimeImmutable("today");
    $target = new DateTimeImmutable($date);
    $days = (int) $today->diff($target)->format("%r%a");

    if ($days === 0) {
        return "Today";
    }

    if ($days === 1) {
        return "Tomorrow";
    }

    if ($days < 0) {
        return abs($days) . ($days === -1 ? " day late" : " days late");
    }

    return "In " . $days . " days";
}


render_header("Dashboard", "dashboard");

?>

<header class="page-head">
    <div>
        <h1>Store operations</h1>
        <ul class="facts">
            <li><strong><?php echo number_format($totals["units"]); ?></strong> units on hand</li>
            <li><strong><?php echo money($totals["retail_value"]); ?></strong> at retail</li>
            <li><strong><?php echo (int) $totals["restock_count"]; ?></strong> <?php echo (int) $totals["restock_count"] === 1 ? "item needs" : "items need"; ?> restock</li>
            <li><strong><?php echo (int) $totals["inbound_count"]; ?></strong> shipments inbound</li>
        </ul>
    </div>

    <div class="page-head__actions">
        <a class="btn btn--ghost" href="shipments/create.php">Plan shipment</a>
        <a class="btn" href="customer_orders/create.php">Create order</a>
    </div>
</header>


<div class="stack">

    <section class="panel" aria-labelledby="health-title">

        <div class="panel__head">
            <h2 id="health-title">Stock health by store</h2>
            <ul class="gauge-key">
                <li><span class="swatch swatch--out"></span>Out</li>
                <li><span class="swatch swatch--low"></span>Low (1 to 5)</li>
                <li><span class="swatch swatch--medium"></span>Medium (6 to 15)</li>
                <li><span class="swatch swatch--ok"></span>In stock (16+)</li>
            </ul>
        </div>

        <ul class="store-health">
            <?php foreach ($storeHealth as $id => $store) { ?>
                <li>
                    <div>
                        <a class="store-health__name" href="inventory/view.php?store=<?php echo (int) $id; ?>">
                            <?php echo e($store["name"]); ?>
                        </a>
                        <div class="store-health__meta">
                            <?php
                            $count = count($store["bins"]);
                            echo $count . ($count === 1 ? " product" : " products");
                            if ($store["attention"] > 0) {
                                echo ", " . $store["attention"] . ($store["attention"] === 1 ? " needs" : " need") . " restock";
                            }
                            ?>
                        </div>
                    </div>

                    <ul class="bins" aria-label="Stock by product at <?php echo e($store["name"]); ?>">
                        <?php foreach ($store["bins"] as $i => $bin) { ?>
                            <li class="bin bin--<?php echo $bin["band"]; ?>" style="--i:<?php echo $i; ?>" title="<?php echo e($bin["name"] . ": " . number_format($bin["qty"]) . " in stock (" . $bin["label"] . ")"); ?>">
                                <span class="bin__name"><?php echo e($bin["name"]); ?></span>
                                <span class="bin__qty"><?php echo number_format($bin["qty"]); ?><span class="visually-hidden"> in stock, <?php echo e(strtolower($bin["label"])); ?></span></span>
                            </li>
                        <?php } ?>
                    </ul>

                    <div class="store-health__value">
                        <?php echo number_format($store["units"]); ?> units
                        <small><?php echo money($store["value"]); ?> retail</small>
                    </div>
                </li>
            <?php } ?>
        </ul>

    </section>


    <div class="split">

        <section class="panel panel--attention" aria-labelledby="restock-title">

            <div class="panel__head">
                <h2 id="restock-title">Needs restock</h2>
                <p>5 units or fewer</p>
            </div>

            <?php if ($restock->num_rows === 0) { ?>

                <div class="empty">
                    <strong>Nothing is running low.</strong>
                    Every store has more than 5 units of each product it carries.
                </div>

            <?php } else { ?>

                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>On hand</th>
                                <th>On the way</th>
                                <th class="tight"><span class="visually-hidden">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $restock->fetch_assoc()) { ?>
                                <tr>
                                    <td>
                                        <span class="cell-main"><?php echo e($row["product_name"]); ?></span>
                                        <span class="cell-sub"><?php echo e($row["store_name"]); ?></span>
                                    </td>
                                    <td>
                                        <span class="qty">
                                            <span class="qty__num"><?php echo (int) $row["quantity"]; ?></span>
                                            <?php echo stock_pill((int) $row["quantity"]); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($row["incoming_units"]) { ?>
                                            <?php echo (int) $row["incoming_units"]; ?> units
                                            <span class="cell-sub">arrives <?php echo e(nice_date($row["next_date"])); ?></span>
                                        <?php } else { ?>
                                            <span class="muted">None planned</span>
                                        <?php } ?>
                                    </td>
                                    <td class="tight">
                                        <a class="link-action" href="inventory/edit.php?id=<?php echo (int) $row["inventory_id"]; ?>">Update</a>
                                    </td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

            <?php } ?>

        </section>


        <section class="panel" aria-labelledby="inbound-title">

            <div class="panel__head">
                <h2 id="inbound-title">Inbound shipments</h2>
                <a class="link-action" href="shipments/view.php">All shipments</a>
            </div>

            <?php if ($inbound->num_rows === 0) { ?>

                <div class="empty">
                    <strong>No shipments are on the way.</strong>
                    <a href="shipments/create.php">Plan a shipment</a> to restock a store.
                </div>

            <?php } else { ?>

                <ul class="list">
                    <?php while ($row = $inbound->fetch_assoc()) { ?>
                        <li>
                            <div>
                                <a class="cell-main" href="shipments/details.php?id=<?php echo (int) $row["shipment_id"]; ?>">
                                    <?php echo e($row["supplier_name"]); ?>
                                </a>
                                <span class="cell-sub">
                                    To <?php echo e($row["store_name"]); ?>, <?php echo number_format($row["units"]); ?> units
                                </span>
                            </div>
                            <div class="when">
                                <?php echo e(days_until($row["planned_date"])); ?>
                                <small><?php echo e(nice_date($row["planned_date"])); ?></small>
                            </div>
                        </li>
                    <?php } ?>
                </ul>

            <?php } ?>

        </section>

    </div>


    <section class="panel" aria-labelledby="orders-title">

        <div class="panel__head">
            <h2 id="orders-title">Recent orders</h2>
            <a class="link-action" href="customer_orders/view.php">All orders</a>
        </div>

        <?php if ($orders->num_rows === 0) { ?>

            <div class="empty">
                <strong>No orders yet.</strong>
                <a href="customer_orders/create.php">Create the first order</a>.
            </div>

        <?php } else { ?>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Customer</th>
                            <th>Store</th>
                            <th>Placed</th>
                            <th class="num">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $orders->fetch_assoc()) { ?>
                            <tr>
                                <td class="id">#<?php echo (int) $row["order_id"]; ?></td>
                                <td class="cell-main"><?php echo e($row["first_name"] . " " . $row["last_name"]); ?></td>
                                <td><?php echo e($row["store_name"]); ?></td>
                                <td><?php echo e(nice_date($row["order_date"], true)); ?></td>
                                <td class="num"><?php echo money($row["total_amount"]); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

        <?php } ?>

    </section>

</div>

<?php render_footer(); ?>
