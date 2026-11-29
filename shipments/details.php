<?php

/**
 * Display shipment details, line items, and available actions.
 */

require_once __DIR__ . '/_common.php';

$id = sh_id('id');

$shipment = sh_require($id);

$items = sh_items($id);

$totalPlanned = 0;
$totalReceived = 0;
$totalCost = 0.0;

foreach ($items as $item) {
    $totalPlanned += (int)$item['quantity_planned'];
    $totalReceived += (int)($item['quantity_received'] ?? 0);
    $totalCost += (float)$item['unit_cost'] * (int)$item['quantity_planned'];
}

$actions = '';

if (sh_can_add($shipment)) {
    $actions .= '<a class="btn btn--ghost" href="add_item.php?shipment_id=' . $id . '">Add product</a>';
}

if (sh_can_receive($shipment) && $items) {
    $actions .= '<a class="btn" href="receive.php?id=' . $id . '">Receive shipment</a>';
}

sh_header(
    'Shipment #' . $id,
    'From ' . $shipment['supplier_name'] . ' to ' . $shipment['store_name'],
    $actions
);

?>

<div class="form-layout">

    <section class="panel">

        <div class="panel__head">
            <h2>Products</h2>
            <p>
                <?= number_format($totalPlanned) ?> units planned<?php if ($shipment['received_date'] !== null): ?>, <?= number_format($totalReceived) ?> received<?php endif; ?>,
                <?= sh_money($totalCost) ?> estimated cost
            </p>
        </div>

        <?php if (!$items): ?>

            <div class="empty">
                <strong>This shipment has no products yet.</strong>
                <?php if (sh_can_add($shipment)): ?>
                    <a href="add_item.php?shipment_id=<?= $id ?>">Add a product</a> from <?= sh_h($shipment['supplier_name']) ?>.
                <?php endif; ?>
            </div>

        <?php else: ?>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="num">Planned</th>
                            <th class="num">Received</th>
                            <th class="num">Unit cost</th>
                            <th class="num">Planned cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td class="cell-main"><?= sh_h($item['product_name']) ?></td>
                                <td class="num"><?= number_format((int)$item['quantity_planned']) ?></td>
                                <td class="num"><?= number_format((int)($item['quantity_received'] ?? 0)) ?></td>
                                <td class="num"><?= sh_money($item['unit_cost']) ?></td>
                                <td class="num"><?= sh_money($item['unit_cost'] === null ? null : (float)$item['unit_cost'] * (int)$item['quantity_planned']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php endif; ?>

    </section>

    <aside class="panel">
        <div class="panel__body">
            <dl class="facts-list">
                <div>
                    <dt>Status</dt>
                    <dd><?= sh_status_pill($shipment) ?></dd>
                </div>
                <div>
                    <dt>Planned arrival</dt>
                    <dd><?= $shipment['planned_date'] ? sh_h(nice_date($shipment['planned_date'])) : '<span class="muted">Not set</span>' ?></dd>
                </div>
                <?php if ($shipment['received_date'] !== null): ?>
                    <div>
                        <dt>Received</dt>
                        <dd><?= sh_h(nice_date($shipment['received_date'], true)) ?></dd>
                    </div>
                <?php endif; ?>
                <div>
                    <dt>Destination</dt>
                    <dd><?= sh_h($shipment['store_name']) ?></dd>
                </div>
                <div>
                    <dt>Supplier</dt>
                    <dd><?= sh_h($shipment['supplier_name']) ?></dd>
                </div>
                <div>
                    <dt>Tracking number</dt>
                    <dd><?= $shipment['tracking_number'] ? sh_h($shipment['tracking_number']) : '<span class="muted">None</span>' ?></dd>
                </div>
            </dl>
        </div>
    </aside>

</div>

<?php sh_footer(); ?>
