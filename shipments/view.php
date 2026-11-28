<?php

require_once "../config/database.php";
require_once "../includes/layout.php";

/*
Get all shipments.

LEFT JOIN shipment_items is used so that
a newly-created shipment will still appear
even if no products have been added yet.
*/

$sql = "
    SELECT
        shipments.shipment_id,
        suppliers.supplier_name,
        stores.store_name,
        shipments.planned_date,
        shipments.received_date,
        CASE WHEN shipments.received_date IS NULL THEN 'Planned' ELSE 'Received' END AS status,
        shipments.tracking_number,

        COUNT(shipment_items.shipment_item_id)
            AS item_count,

        COALESCE(SUM(shipment_items.quantity_planned), 0)
            AS units,

        COALESCE(
            SUM(
                shipment_items.quantity_planned
                * shipment_items.unit_cost
            ),
            0
        ) AS estimated_cost

    FROM shipments

    JOIN suppliers
        ON shipments.supplier_id =
           suppliers.supplier_id

    JOIN stores
        ON shipments.store_id =
           stores.store_id

    LEFT JOIN shipment_items
        ON shipments.shipment_id =
           shipment_items.shipment_id

    GROUP BY
        shipments.shipment_id,
        suppliers.supplier_name,
        stores.store_name,
        shipments.planned_date,
        shipments.received_date,
        shipments.tracking_number

    ORDER BY
        shipments.planned_date DESC,
        shipments.shipment_id DESC
";

$result = $conn->query($sql);


render_header("Shipments", "shipments");

?>

<header class="page-head">
    <div>
        <h1>Shipments</h1>
        <p class="page-head__sub">Stock coming in from suppliers, latest planned arrival first.</p>
    </div>

    <div class="page-head__actions">
        <a class="btn" href="create.php">Plan shipment</a>
    </div>
</header>

<section class="panel">

    <?php if ($result->num_rows === 0) { ?>

        <div class="empty">
            <strong>No shipments yet.</strong>
            <a href="create.php">Plan a shipment</a> to restock a store.
        </div>

    <?php } else { ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th class="tight">Shipment</th>
                        <th>Supplier</th>
                        <th>Destination</th>
                        <th>Arrival</th>
                        <th>Status</th>
                        <th>Tracking</th>
                        <th class="num">Products</th>
                        <th class="num">Est. cost</th>
                        <th class="tight"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()) {
                        $received = $row["status"] === "Received"; ?>
                        <tr>
                            <td class="id tight">#<?php echo (int) $row["shipment_id"]; ?></td>
                            <td class="cell-main"><?php echo e($row["supplier_name"]); ?></td>
                            <td><?php echo e($row["store_name"]); ?></td>
                            <td>
                                <?php if ($received && !empty($row["received_date"])) { ?>
                                    <?php echo e(nice_date($row["received_date"])); ?>
                                    <span class="cell-sub">Planned <?php echo e(nice_date($row["planned_date"])); ?></span>
                                <?php } else { ?>
                                    <?php echo !empty($row["planned_date"]) ? e(nice_date($row["planned_date"])) : '<span class="muted">Not set</span>'; ?>
                                    <span class="cell-sub">Planned</span>
                                <?php } ?>
                            </td>
                            <td>
                                <span class="pill pill--<?php echo $received ? "received" : "planned"; ?>"><?php echo e($row["status"]); ?></span>
                            </td>
                            <td><?php echo !empty($row["tracking_number"]) ? e($row["tracking_number"]) : '<span class="muted">None</span>'; ?></td>
                            <td class="num">
                                <?php echo (int) $row["item_count"]; ?>
                                <span class="cell-sub"><?php echo number_format($row["units"]); ?> units</span>
                            </td>
                            <td class="num"><?php echo money($row["estimated_cost"]); ?></td>
                            <td class="tight">
                                <div class="actions">
                                    <a class="link-action" href="details.php?id=<?php echo (int) $row["shipment_id"]; ?>">View</a>
                                    <?php if (!$received) { ?>
                                        <a class="link-action" href="add_item.php?shipment_id=<?php echo (int) $row["shipment_id"]; ?>">Add product</a>
                                        <?php if ((int) $row["item_count"] > 0) { ?>
                                            <a class="link-action" href="receive.php?id=<?php echo (int) $row["shipment_id"]; ?>">Receive</a>
                                        <?php } ?>
                                    <?php } ?>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

    <?php } ?>

</section>

<?php render_footer(); ?>
