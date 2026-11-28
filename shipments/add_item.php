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

sh_header('Add Product to Shipment #' . $id);

?>

<p>
    Supplier:
    <?= sh_h($shipment['supplier_name']) ?>
    | Destination:
    <?= sh_h($shipment['store_name']) ?>
</p>

<?php if ($message): ?>

    <p class="flash flash--error" role="alert">
        <?= sh_h($message) ?>
    </p>

<?php endif; ?>

<?php if (!sh_can_add($shipment)): ?>

    <p>
        Only planned shipments can be edited.
    </p>

<?php elseif (!$products): ?>

    <p>
        No additional products are assigned to this supplier. Assign products to the supplier before adding them.
    </p>

<?php else: ?>

    <form class="form panel panel__body" method="POST">
        <?php sh_token(); ?>

        <label>
            Product:
            <select class="select" name="product_id" required>
                <option value="">
                    Select Product
                </option>

                <?php foreach ($products as $p): ?>

                    <option value="<?= (int)$p['product_id'] ?>">
                        <?= sh_h($p['product_name']) ?>
                        —
                        <?= sh_money($p['unit_cost']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </label>

        <br><br>

        <label>
            Quantity Planned:
            <input
                class="input"
                type="number"
                name="quantity"
                min="1"
                max="2147483647"
                step="1"
                required
            >
        </label>

        <br><br>

        <button class="btn" type="submit">
            Add to Shipment
        </button>

    </form>

<?php endif; ?>

<p>
    <a href="details.php?id=<?= $id ?>">
        Back to Shipment
    </a>

</p>

<?php sh_footer(); ?>
