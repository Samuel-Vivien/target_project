<?php

/**
 * Show one shipment (GET id): where it's going, when, and the products on it,
 * next to what the destination store has on hand today.
 */

require_once "../config/database.php";
require_once "../includes/layout.php";


if (!isset($_GET["id"])) {
    die("Shipment ID not provided.");
}

$shipmentId = intval($_GET["id"]);


$stmt = $conn->prepare(
    "SELECT
        shipments.shipment_id,
        shipments.store_id,
        shipments.planned_date,
        shipments.received_date,
        CASE WHEN shipments.received_date IS NULL THEN 'Planned' ELSE 'Received' END AS status,
        shipments.tracking_number,
        suppliers.supplier_name,
        suppliers.contact_name,
        stores.store_name,
        stores.city,
        stores.state
     FROM shipments
     JOIN suppliers ON shipments.supplier_id = suppliers.supplier_id
     JOIN stores ON shipments.store_id = stores.store_id
     WHERE shipments.shipment_id = ?"
);

$stmt->bind_param("i", $shipmentId);

$stmt->execute();

$shipment = $stmt->get_result()->fetch_assoc();

$stmt->close();


if (!$shipment) {
    die("Shipment not found.");
}


// Line items with the destination store's current stock for each product.
$stmt = $conn->prepare(
    "SELECT
        products.product_name,
        shipment_items.quantity_planned,
        shipment_items.unit_cost,
        inventory.quantity AS on_hand
     FROM shipment_items
     JOIN products ON shipment_items.product_id = products.product_id
     LEFT JOIN inventory
        ON inventory.store_id = ?
       AND inventory.product_id = shipment_items.product_id
     WHERE shipment_items.shipment_id = ?
     ORDER BY products.product_name"
);

$stmt->bind_param("ii", $shipment["store_id"], $shipmentId);

$stmt->execute();

$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();


$received = $shipment["status"] === "Received";

$totalUnits = 0;
$totalCost = 0.0;

foreach ($items as $item) {
    $totalUnits += (int) $item["quantity_planned"];
    $totalCost += $item["quantity_planned"] * $item["unit_cost"];
}

$message = "";

if (isset($_GET["created"])) {
    $message = "Shipment planned. Add the products it will carry.";
} elseif (isset($_GET["received"])) {
    $message = "Shipment received. " . number_format($totalUnits) . " units added to " . $shipment["store_name"] . "'s inventory.";
}


render_header("Shipment #" . $shipmentId, "shipments");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Shipments</a>
        <h1>Shipment #<?php echo (int) $shipment["shipment_id"]; ?></h1>
        <p class="page-head__sub">
            From <?php echo e($shipment["supplier_name"]); ?> to <?php echo e($shipment["store_name"]); ?>
        </p>
    </div>

    <?php if (!$received) { ?>
        <div class="page-head__actions">
            <a class="btn btn--ghost" href="add_item.php?shipment_id=<?php echo (int) $shipment["shipment_id"]; ?>">Add product</a>
            <?php if ($items) { ?>
                <a class="btn" href="receive.php?id=<?php echo (int) $shipment["shipment_id"]; ?>">Receive shipment</a>
            <?php } ?>
        </div>
    <?php } ?>
</header>

<?php render_flash($message, true); ?>

<div class="form-layout">

    <section class="panel">

        <div class="panel__head">
            <h2>Products</h2>
            <p><?php echo number_format($totalUnits); ?> units, <?php echo money($totalCost); ?> estimated cost</p>
        </div>

        <?php if (!$items) { ?>

            <div class="empty">
                <strong>This shipment has no products yet.</strong>
                <?php if (!$received) { ?>
                    <a href="add_item.php?shipment_id=<?php echo (int) $shipment["shipment_id"]; ?>">Add a product</a> from <?php echo e($shipment["supplier_name"]); ?>.
                <?php } ?>
            </div>

        <?php } else { ?>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="num">Units</th>
                            <th class="num">Unit cost</th>
                            <th class="num">Line cost</th>
                            <th>On hand at store now</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item) { ?>
                            <tr>
                                <td class="cell-main"><?php echo e($item["product_name"]); ?></td>
                                <td class="num"><?php echo number_format($item["quantity_planned"]); ?></td>
                                <td class="num"><?php echo money($item["unit_cost"]); ?></td>
                                <td class="num"><?php echo money($item["quantity_planned"] * $item["unit_cost"]); ?></td>
                                <td>
                                    <?php if ($item["on_hand"] === null) { ?>
                                        <span class="muted">Not stocked here yet</span>
                                    <?php } else { ?>
                                        <span class="qty">
                                            <span class="qty__num"><?php echo (int) $item["on_hand"]; ?></span>
                                            <?php echo stock_gauge((int) $item["on_hand"]); ?>
                                        </span>
                                    <?php } ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>

        <?php } ?>

    </section>

    <aside class="panel">
        <div class="panel__body">
            <dl class="facts-list">
                <div>
                    <dt>Status</dt>
                    <dd><span class="pill pill--<?php echo $received ? "received" : "planned"; ?>"><?php echo e($shipment["status"]); ?></span></dd>
                </div>
                <div>
                    <dt>Planned arrival</dt>
                    <dd><?php echo e(nice_date($shipment["planned_date"])); ?></dd>
                </div>
                <?php if (!empty($shipment["received_date"])) { ?>
                    <div>
                        <dt>Received</dt>
                        <dd><?php echo e(nice_date($shipment["received_date"])); ?></dd>
                    </div>
                <?php } ?>
                <div>
                    <dt>Destination</dt>
                    <dd>
                        <?php echo e($shipment["store_name"]); ?>
                        <span class="cell-sub"><?php echo e($shipment["city"] . ", " . $shipment["state"]); ?></span>
                    </dd>
                </div>
                <div>
                    <dt>Supplier</dt>
                    <dd>
                        <?php echo e($shipment["supplier_name"]); ?>
                        <?php if (!empty($shipment["contact_name"])) { ?>
                            <span class="cell-sub"><?php echo e($shipment["contact_name"]); ?></span>
                        <?php } ?>
                    </dd>
                </div>
                <div>
                    <dt>Tracking number</dt>
                    <dd><?php echo !empty($shipment["tracking_number"]) ? e($shipment["tracking_number"]) : '<span class="muted">None</span>'; ?></dd>
                </div>
            </dl>
        </div>
    </aside>

</div>

<?php render_footer(); ?>
