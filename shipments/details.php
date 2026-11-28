<?php

/**
 * Display shipment details, line items, and available actions.
 */

require_once __DIR__ . '/_common.php';

$id = sh_id('id');

$shipment = sh_require($id);

$items = sh_items($id);

sh_header('Shipment #' . $id);

?>

<p>
    <strong>
        Supplier:
    </strong>

    <?= sh_h($shipment['supplier_name']) ?>
</p>

<p>
    <strong>
        Destination:
    </strong>

    <?= sh_h($shipment['store_name']) ?>
</p>

<p>
    <strong>
        Planned arrival:
    </strong>

    <?= sh_h($shipment['planned_date'] ?? 'Not set') ?>
</p>

<p>
    <strong>
        Received date:
    </strong>

    <?= sh_h($shipment['received_date'] ?? '-') ?>
</p>

<p>
    <strong>
        Status:
    </strong>

    <?= sh_h($shipment['status']) ?>
</p>

<p>
    <strong>
        Tracking number:
    </strong>

    <?= sh_h($shipment['tracking_number'] ?: '-') ?>
</p>

<?php if (sh_can_add($shipment)): ?>

    <p>
        <a href="add_item.php?shipment_id=<?= $id ?>">
            Add Product
        </a>

    </p>

<?php endif; ?>

<?php if (sh_can_receive($shipment) && $items): ?>

    <p>
        <a href="receive.php?id=<?= $id ?>">
            Receive Shipment
        </a>

    </p>

<?php endif; ?>

<h2>
    Shipment Items
</h2>

<div class="panel table-wrap">
    <table class="table">
    <tr>
        <th>
            Product
        </th>

        <th>
            Planned
        </th>

        <th>
            Received
        </th>

        <th>
            Unit Cost
        </th>

        <th>
            Planned Cost
        </th>

    </tr>

    <?php foreach ($items as $item): ?>

        <tr>
            <td>
                <?= sh_h($item['product_name']) ?>
            </td>

            <td>
                <?= sh_h($item['quantity_planned']) ?>
            </td>

            <td>
                <?= sh_h($item['quantity_received'] ?? 0) ?>
            </td>

            <td>
                <?= sh_money($item['unit_cost']) ?>
            </td>

            <td>
                <?= sh_money($item['unit_cost'] === null ? null : (float)$item['unit_cost'] * (int)$item['quantity_planned']) ?>
            </td>

        </tr>

    <?php endforeach; ?>

    <?php if (!$items): ?>

        <tr>
            <td colspan="5">
                No products added yet.
            </td>

        </tr>

    <?php endif; ?>

</table>
</div>

<p>
    <a href="view.php">
        Back to Shipments
    </a>

</p>

<?php sh_footer(); ?>
