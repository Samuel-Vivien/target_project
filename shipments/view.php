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

sh_header(
    'Shipments',
    'Deliveries planned from suppliers to your stores. Receiving one adds its units to store inventory.',
    '<a class="btn" href="create.php">Plan shipment</a>',
    false
);

?>

<section class="panel">

    <?php if (!$rows): ?>

        <div class="empty">
            <strong>No shipments yet for your stores.</strong>
            <a href="create.php">Plan a shipment</a> from an active supplier.
        </div>

    <?php else: ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Shipment</th>
                        <th>Supplier</th>
                        <th>Destination</th>
                        <th>Planned arrival</th>
                        <th>Status</th>
                        <th class="num">Units</th>
                        <th class="num">Est. cost</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td class="cell-main">
                                <a href="details.php?id=<?= (int)$row['shipment_id'] ?>">#<?= (int)$row['shipment_id'] ?></a>
                                <?php if ($row['tracking_number']): ?>
                                    <span class="cell-sub"><?= sh_h($row['tracking_number']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= sh_h($row['supplier_name']) ?></td>
                            <td><?= sh_h($row['store_name']) ?></td>
                            <td>
                                <?= $row['planned_date'] ? sh_h(nice_date($row['planned_date'])) : '<span class="muted">Not set</span>' ?>
                                <?php if ($row['received_date']): ?>
                                    <span class="cell-sub">received <?= sh_h(nice_date($row['received_date'])) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= sh_status_pill($row) ?></td>
                            <td class="num">
                                <?= number_format((int)$row['planned_units']) ?>
                                <span class="cell-sub">
                                    <?php if ($row['received_date'] !== null): ?>
                                        <?= number_format((int)$row['received_units']) ?> received
                                    <?php else: ?>
                                        <?= (int)$row['item_count'] ?> <?= (int)$row['item_count'] === 1 ? 'product' : 'products' ?>
                                    <?php endif; ?>
                                </span>
                            </td>
                            <td class="num"><?= sh_money($row['estimated_cost']) ?></td>
                            <td class="tight">
                                <?php if (sh_can_receive($row) && $row['item_count'] > 0): ?>
                                    <a class="btn btn--small" href="receive.php?id=<?= (int)$row['shipment_id'] ?>">Receive</a>
                                <?php else: ?>
                                    <a class="btn btn--ghost btn--small" href="details.php?id=<?= (int)$row['shipment_id'] ?>">View</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php endif; ?>

</section>

<?php sh_footer(); ?>
