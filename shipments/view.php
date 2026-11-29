<?php

/**
 * List shipments and totals for the manager's assigned stores.
 */

require_once __DIR__ . '/_common.php';

$rows = sh_rows(
    "SELECT h.shipment_id, su.supplier_name, s.store_name, h.planned_date,
            h.received_date, CASE WHEN h.received_date IS NULL THEN 'Planned' ELSE 'Received' END AS status, h.tracking_number,
            COUNT(si.shipment_item_id) AS item_count,
            COALESCE(SUM(si.quantity_planned), 0) AS planned_units,
            COALESCE(SUM(si.quantity_received), 0) AS received_units,
            CASE WHEN COUNT(si.shipment_item_id) <> COUNT(si.unit_cost) THEN NULL
                 ELSE COALESCE(SUM(si.quantity_planned * si.unit_cost), 0) END AS estimated_cost
     FROM shipments h JOIN suppliers su ON h.supplier_id = su.supplier_id
     JOIN stores s ON h.store_id = s.store_id
     LEFT JOIN shipment_items si ON h.shipment_id = si.shipment_id
     WHERE ? = 1 OR s.store_id = ? OR s.district_id = ?
     GROUP BY h.shipment_id, su.supplier_name, s.store_name, h.planned_date,
              h.received_date, h.tracking_number
     ORDER BY h.planned_date DESC, h.shipment_id DESC",
    'iii', $allowAll, $allowedStore, $allowedDistrict
    );

sh_header('Shipments');

?>

<p>
    <a href="create.php">
        Create New Shipment
    </a>

</p>

<div class="panel table-wrap">
    <table class="table">
    <tr>
        <th>
            Shipment #
        </th>

        <th>
            Supplier
        </th>

        <th>
            Destination Store
        </th>

        <th>
            Planned Arrival
        </th>

        <th>
            Received Date
        </th>

        <th>
            Status
        </th>

        <th>
            Tracking Number
        </th>

        <th>
            Products
        </th>

        <th>
            Planned Units
        </th>

        <th>
            Received Units
        </th>

        <th>
            Estimated Cost
        </th>

        <th>
            Actions
        </th>

    </tr>

    <?php foreach ($rows as $row): ?>

        <tr>
            <td>
                <?= sh_h($row['shipment_id']) ?>
            </td>

            <td>
                <?= sh_h($row['supplier_name']) ?>
            </td>

            <td>
                <?= sh_h($row['store_name']) ?>
            </td>

            <td>
                <?= sh_h($row['planned_date'] ?? 'Not set') ?>
            </td>

            <td>
                <?= sh_h($row['received_date'] ?? '-') ?>
            </td>

            <td>
                <?= sh_h($row['status']) ?>
            </td>

            <td>
                <?= sh_h($row['tracking_number'] ?: '-') ?>
            </td>

            <td>
                <?= sh_h($row['item_count']) ?>
            </td>

            <td>
                <?= sh_h($row['planned_units']) ?>
            </td>

            <td>
                <?= sh_h($row['received_units']) ?>
            </td>

            <td>
                <?= sh_money($row['estimated_cost']) ?>
            </td>

            <td>
                <a href="details.php?id=<?= (int)$row['shipment_id'] ?>">
                    View
                </a>

                <?php if (sh_can_add($row)): ?>

                    |
                    <a href="add_item.php?shipment_id=<?= (int)$row['shipment_id'] ?>">
                        Add Product
                    </a>

                <?php endif; ?>

                <?php if (sh_can_receive($row) && $row['item_count'] > 0): ?>

                    |
                    <a href="receive.php?id=<?= (int)$row['shipment_id'] ?>">
                        Receive
                    </a>

                <?php endif; ?>

            </td>

        </tr>

    <?php endforeach; ?>

    <?php if (!$rows): ?>

        <tr>
            <td colspan="12">
                No shipments found in your assigned stores.
            </td>

        </tr>

    <?php endif; ?>

</table>
</div>

<?php sh_footer(); ?>
