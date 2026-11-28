<?php

/**
 * Receive a planned shipment (GET id shows a preview; POST receives it).
 *
 * In one transaction: lock the shipment, add every item's quantity to the
 * destination store's inventory (creating the inventory row if the store
 * did not carry the product), record each item's quantity_received, then mark
 * the shipment received by setting received_date to the current date and time.
 * A shipment's status is derived from received_date (NULL = Planned), so
 * there is no separate status column to update.
 */

// Make database failures throw so any failed step rolls the whole receipt back.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once "../config/database.php";
require_once "../includes/layout.php";

$message = "";


if (!isset($_GET["id"])) {
    die("Shipment ID not provided.");
}

$shipmentId = intval($_GET["id"]);


/** Load the shipment header, or NULL if it does not exist. */
function load_shipment(mysqli $conn, int $shipmentId): ?array
{
    $stmt = $conn->prepare(
        "SELECT
            shipments.shipment_id,
            shipments.store_id,
            shipments.planned_date,
            CASE WHEN shipments.received_date IS NULL THEN 'Planned' ELSE 'Received' END AS status,
            suppliers.supplier_name,
            stores.store_name
         FROM shipments
         JOIN suppliers ON shipments.supplier_id = suppliers.supplier_id
         JOIN stores ON shipments.store_id = stores.store_id
         WHERE shipments.shipment_id = ?"
    );

    $stmt->bind_param("i", $shipmentId);
    $stmt->execute();
    $shipment = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $shipment ?: null;
}


$shipment = load_shipment($conn, $shipmentId);

if (!$shipment) {
    die("Shipment not found.");
}


if ($_SERVER["REQUEST_METHOD"] == "POST") {

    try {

        $conn->begin_transaction();


        // Lock the shipment row so two people cannot receive it twice.
        $stmt = $conn->prepare(
            "SELECT received_date, store_id
             FROM shipments
             WHERE shipment_id = ?
             FOR UPDATE"
        );
        $stmt->bind_param("i", $shipmentId);
        $stmt->execute();
        $locked = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($locked["received_date"] !== null) {
            throw new Exception("This shipment was already received.");
        }


        $stmt = $conn->prepare(
            "SELECT product_id, quantity_planned
             FROM shipment_items
             WHERE shipment_id = ?"
        );
        $stmt->bind_param("i", $shipmentId);
        $stmt->execute();
        $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if (!$items) {
            throw new Exception("This shipment has no products. Add products before receiving it.");
        }


        // Add each item to the store's stock. The unique (store_id, product_id)
        // key turns the insert into an update when the store already carries it.
        $stmt = $conn->prepare(
            "INSERT INTO inventory (store_id, product_id, quantity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity)"
        );

        foreach ($items as $item) {
            $stmt->bind_param(
                "iii",
                $locked["store_id"],
                $item["product_id"],
                $item["quantity_planned"]
            );
            $stmt->execute();
        }

        $stmt->close();


        // The whole shipment arrives, so received matches planned.
        $stmt = $conn->prepare(
            "UPDATE shipment_items
             SET quantity_received = quantity_planned
             WHERE shipment_id = ?"
        );
        $stmt->bind_param("i", $shipmentId);
        $stmt->execute();
        $stmt->close();


        $stmt = $conn->prepare(
            "UPDATE shipments
             SET received_date = NOW()
             WHERE shipment_id = ?"
        );
        $stmt->bind_param("i", $shipmentId);
        $stmt->execute();
        $stmt->close();


        $conn->commit();

        header("Location: details.php?id=" . $shipmentId . "&received=1");
        exit;

    } catch (Throwable $error) {

        $conn->rollback();

        $message = "Shipment not received. " . $error->getMessage();

        // Reload in case another user received it meanwhile.
        $shipment = load_shipment($conn, $shipmentId);
    }
}


// Preview: each item with the store's stock before and after receiving.
$stmt = $conn->prepare(
    "SELECT
        products.product_name,
        shipment_items.quantity_planned,
        inventory.quantity AS on_hand
     FROM shipment_items
     JOIN products ON products.product_id = shipment_items.product_id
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

$alreadyReceived = $shipment["status"] === "Received";
$totalUnits = array_sum(array_column($items, "quantity_planned"));


render_header("Receive shipment #" . $shipmentId, "shipments");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="details.php?id=<?php echo $shipmentId; ?>">Shipment #<?php echo $shipmentId; ?></a>
        <h1>Receive shipment</h1>
        <p class="page-head__sub">
            From <?php echo e($shipment["supplier_name"]); ?> to <?php echo e($shipment["store_name"]); ?>.
            Receiving adds these units to the store's inventory.
        </p>
    </div>
</header>

<?php render_flash($message, false); ?>

<?php if ($alreadyReceived) { ?>

    <section class="panel">
        <div class="empty">
            <strong>This shipment was already received.</strong>
            <a href="details.php?id=<?php echo $shipmentId; ?>">View the shipment</a>.
        </div>
    </section>

<?php } elseif (!$items) { ?>

    <section class="panel">
        <div class="empty">
            <strong>This shipment has no products yet.</strong>
            <a href="add_item.php?shipment_id=<?php echo $shipmentId; ?>">Add products</a> before receiving it.
        </div>
    </section>

<?php } else { ?>

    <section class="panel">
        <div class="panel__head">
            <h2>Stock after receiving</h2>
            <p><?php echo number_format($totalUnits); ?> units into <?php echo e($shipment["store_name"]); ?></p>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th class="num">On hand now</th>
                        <th class="num">Arriving</th>
                        <th>After receiving</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item) {
                        $now = (int) ($item["on_hand"] ?? 0);
                        $after = $now + (int) $item["quantity_planned"]; ?>
                        <tr>
                            <td>
                                <span class="cell-main"><?php echo e($item["product_name"]); ?></span>
                                <?php if ($item["on_hand"] === null) { ?>
                                    <span class="cell-sub">New to this store</span>
                                <?php } ?>
                            </td>
                            <td class="num"><?php echo $now; ?></td>
                            <td class="num">+<?php echo number_format($item["quantity_planned"]); ?></td>
                            <td>
                                <span class="qty">
                                    <span class="qty__num"><?php echo $after; ?></span>
                                    <?php echo stock_gauge($after); ?>
                                </span>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

        <form class="panel__body form-actions" method="POST" style="border-top:1px solid var(--rule-soft)">
            <button class="btn" type="submit">Receive shipment</button>
            <a class="btn btn--ghost" href="details.php?id=<?php echo $shipmentId; ?>">Cancel</a>
        </form>
    </section>

<?php } ?>

<?php render_footer(); ?>
