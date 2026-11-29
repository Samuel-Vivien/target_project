<?php

/**
 * Record the final shipment receipt and update inventory in one transaction.
 */

require_once __DIR__ . '/_common.php';

$id = sh_id('id');

$shipment = sh_require($id);

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $submitted = $_POST['received'] ?? null;

    $conn->begin_transaction();

    try {

        // Serialize concurrent receiving and add-item requests on the shipment row.
        $locked = sh_find($id, true);

        if (!$locked || !sh_can_receive($locked)) {

            throw new DomainException('Shipment is not accessible or has already been closed.');

        }

        $items = sh_items($id, true);

        if (!$items) {

            throw new DomainException('Add at least one shipment item first.');

        }

        if (!is_array($submitted) || count($submitted) !== count($items)) {

            throw new DomainException('Enter a received quantity for every current shipment item.');

        }

        $quantities = [];

        $total = 0;

        foreach ($items as $item) {

            $itemId = (int)$item['shipment_item_id'];

            $planned = (int)$item['quantity_planned'];

            if ((int)$item['quantity_received'] !== 0) {

                throw new DomainException('This shipment already has recorded receipts. Review the existing data before proceeding.');

            }

            $qty = sh_int($submitted[$itemId] ?? null, 0);

            if ($qty === false || $planned <= 0 || $qty > $planned) {

                throw new DomainException('Received quantities must be whole numbers between zero and the planned quantity.');

            }

            $quantities[$itemId] = $qty;

            $total += $qty;

        }

        if ($total === 0) {

            throw new DomainException('At least one unit must be received. Leave the shipment open if nothing arrived.');

        }

        $storeId = (int)$locked['store_id'];

        foreach ($items as $item) {

            $itemId = (int)$item['shipment_item_id'];

            $productId = (int)$item['product_id'];

            $qty = $quantities[$itemId];

            $stmt = sh_query('UPDATE shipment_items SET quantity_received = ? WHERE shipment_item_id = ? AND shipment_id = ?', 'iii', $qty, $itemId, $id);

            $stmt->close();

            if ($qty > 0) {

                // UNIQUE(store_id, product_id) is required for this upsert.
                $stmt = sh_query('INSERT INTO inventory (store_id, product_id, quantity) VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE quantity = quantity + ?', 'iiii', $storeId, $productId, $qty, $qty);

                $stmt->close();

            }

        }

        $stmt = sh_query("UPDATE shipments SET received_date = NOW()
            WHERE shipment_id = ? AND received_date IS NULL", 'i', $id);

        $changed = $stmt->affected_rows;

        $stmt->close();

        if ($changed !== 1) {

            throw new DomainException('Shipment could not be closed.');

        }

        $conn->commit();

        sh_redirect($id);

    } catch (Throwable $e) {

        $conn->rollback();

        $message = sh_error($e);

    }

}

$shipment = sh_require($id);

$items = sh_items($id);

sh_header(
    'Receive shipment #' . $id,
    'From ' . $shipment['supplier_name'] . ' to ' . $shipment['store_name']
);

?>

<?php if ($message): ?>
    <div class="flash flash--error" role="alert"><?= sh_h($message) ?></div>
<?php endif; ?>

<?php if (!sh_can_receive($shipment)): ?>

    <section class="panel">
        <div class="empty">
            <strong>This shipment has already been received.</strong>
            <a href="details.php?id=<?= $id ?>">Back to the shipment</a>.
        </div>
    </section>

<?php elseif (!$items): ?>

    <section class="panel">
        <div class="empty">
            <strong>This shipment has no products yet.</strong>
            <a href="add_item.php?shipment_id=<?= $id ?>">Add a product</a> before receiving it.
        </div>
    </section>

<?php else: ?>

    <form method="POST" onsubmit="return confirm('Finalize this shipment and update inventory?');">
        <?php sh_token(); ?>
        <section class="panel">
            <div class="panel__head">
                <h2>Units received</h2>
                <p>Enter what actually arrived. Inventory grows by these amounts, and the shipment closes.</p>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="num">Planned</th>
                            <th>Received</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td class="cell-main"><?= sh_h($item['product_name']) ?></td>
                                <td class="num"><?= number_format((int)$item['quantity_planned']) ?></td>
                                <td>
                                    <input
                                        class="input"
                                        style="max-width:120px"
                                        aria-label="Received quantity for <?= sh_h($item['product_name']) ?>"
                                        type="number"
                                        name="received[<?= (int)$item['shipment_item_id'] ?>]"
                                        min="0"
                                        max="<?= (int)$item['quantity_planned'] ?>"
                                        step="1"
                                        value="<?= (int)$item['quantity_planned'] ?>"
                                        required
                                    >
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="panel__body">
                <p class="field__hint" style="margin:0 0 14px">This is a one-time final receipt. A shortage is recorded and the shipment still closes; anything delivered later needs a new shipment.</p>
                <div class="form-actions">
                    <button class="btn" type="submit">Confirm receipt</button>
                    <a class="btn btn--ghost" href="details.php?id=<?= $id ?>">Cancel</a>
                </div>
            </div>
        </section>
    </form>

<?php endif; ?>

<?php sh_footer(); ?>
