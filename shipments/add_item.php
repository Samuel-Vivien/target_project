<?php

/**
 * Add a supplier product and its planned quantity to an open shipment.
 */

require_once __DIR__ . '/_common.php';

$id = sh_id('shipment_id');

$shipment = sh_require($id);

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $productId = sh_int($_POST['product_id'] ?? null);

    $quantity = sh_int($_POST['quantity'] ?? null);

    if ($productId === false || $quantity === false) {

        $message = 'Select a product and enter a positive whole-number quantity.';

    } else {

        $conn->begin_transaction();

        try {

            // Lock the parent shipment; receiving uses the same lock.
            $locked = sh_find($id, true);

            if (!$locked || !sh_can_add($locked)) {

                throw new DomainException('Shipment is not accessible or is no longer planned.');

            }

            // Copy the supplier cost directly in SQL; do not trust a submitted price.
            $stmt = sh_query('INSERT INTO shipment_items (shipment_id, product_id, quantity_planned, unit_cost)
                SELECT ?, sp.product_id, ?, sp.unit_cost FROM supplier_products sp
                WHERE sp.supplier_id = ? AND sp.product_id = ?',
                'iiii', $id, $quantity, (int)$locked['supplier_id'], $productId);

            $inserted = $stmt->affected_rows;

            $stmt->close();

            if ($inserted !== 1) {

                throw new DomainException('This supplier does not supply the selected product.');

            }

            $conn->commit();

            sh_redirect($id);

        } catch (Throwable $e) {

            $conn->rollback();

            $message = $e instanceof mysqli_sql_exception && $e->getCode() === 1062
                ? 'This product is already in the shipment.' : sh_error($e);

        }

    }

}

$shipment = sh_require($id);

$products = sh_rows('SELECT p.product_id, p.product_name, sp.unit_cost
    FROM supplier_products sp JOIN products p ON p.product_id = sp.product_id
    WHERE sp.supplier_id = ? AND NOT EXISTS (SELECT 1 FROM shipment_items si WHERE si.shipment_id = ? AND si.product_id = p.product_id)
    ORDER BY p.product_name', 'ii', (int)$shipment['supplier_id'], $id);

sh_header(
    'Add product to shipment #' . $id,
    'From ' . $shipment['supplier_name'] . ' to ' . $shipment['store_name'] . '. Only products on this supplier\'s price list can be added.'
);

?>

<?php if ($message): ?>
    <div class="flash flash--error" role="alert"><?= sh_h($message) ?></div>
<?php endif; ?>

<?php if (!sh_can_add($shipment)): ?>

    <section class="panel">
        <div class="empty">
            <strong>This shipment has been received.</strong>
            Only planned shipments can be changed. <a href="details.php?id=<?= $id ?>">Back to the shipment</a>.
        </div>
    </section>

<?php elseif (!$products): ?>

    <section class="panel">
        <div class="empty">
            <strong>Nothing left to add.</strong>
            Every product on <?= sh_h($shipment['supplier_name']) ?>'s price list is already on this shipment.
            <a href="details.php?id=<?= $id ?>">Back to the shipment</a>.
        </div>
    </section>

<?php else: ?>

    <form class="form-layout form-layout--single" method="POST">
        <?php sh_token(); ?>
        <section class="panel">
            <div class="form panel__body">
                <div class="field">
                    <label for="product_id">Product</label>
                    <select class="select" id="product_id" name="product_id" required>
                        <option value="">Choose a product</option>
                        <?php foreach ($products as $p): ?>
                            <option value="<?= (int)$p['product_id'] ?>"><?= sh_h($p['product_name']) ?> (<?= sh_money($p['unit_cost']) ?> per unit)</option>
                        <?php endforeach; ?>
                    </select>
                    <span class="field__hint">The unit cost comes from the supplier's price list.</span>
                </div>
                <div class="field">
                    <label for="quantity">Units to order</label>
                    <input class="input" style="max-width:160px" type="number" id="quantity" name="quantity" min="1" max="2147483647" step="1" required>
                </div>
                <div class="form-actions">
                    <button class="btn" type="submit">Add to shipment</button>
                    <a class="btn btn--ghost" href="details.php?id=<?= $id ?>">Cancel</a>
                </div>
            </div>
        </section>
    </form>

<?php endif; ?>

<?php sh_footer(); ?>
