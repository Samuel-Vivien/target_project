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

        $stmt = sh_query("UPDATE shipments SET status = 'Received', received_date = NOW()
            WHERE shipment_id = ? AND status IN ('Planned', 'Shipped') AND received_date IS NULL", 'i', $id);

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

sh_header('Receive Shipment #' . $id);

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
        Status:
    </strong>

    <?= sh_h($shipment['status']) ?>
</p>

<?php if ($message): ?>

    <p class="flash flash--error" role="alert">
        <?= sh_h($message) ?>
    </p>

<?php endif; ?>

<?php if (!sh_can_receive($shipment)): ?>

    <p>
        This shipment is closed or cannot be received.
    </p>

<?php elseif (!$items): ?>

    <p>
        Add shipment items before receiving.
    </p>

<?php else: ?>

    <p>
        Enter the actual quantities received. This is a one-time final receipt. Shortages are recorded, and the shipment is closed; additional deliveries require a separate shipment. Inventory increases only by the actual quantity received.
    </p>

    <form class="form panel panel__body" method="POST" onsubmit="return confirm('Finalize this shipment and update inventory?');">
        <?php sh_token(); ?>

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
                    Actual Received
                </th>

            </tr>

            <?php foreach ($items as $item): ?>

                <tr>
                    <td>
                        <?= sh_h($item['product_name']) ?>
                    </td>

                    <td>
                        <?= (int)$item['quantity_planned'] ?>
                    </td>

                    <td>
                        <input
                            class="input"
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

        </table>
        </div>

        <br>

        <button class="btn" type="submit">
            Confirm Receipt
        </button>

    </form>

<?php endif; ?>

<p>
    <a href="details.php?id=<?= $id ?>">
        Back to Shipment
    </a>

</p>

<?php sh_footer(); ?>
