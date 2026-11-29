<?php

/**
 * Create a planned shipment for an authorized store and active supplier.
 */

require_once __DIR__ . '/_common.php';

$message = '';

$suppliers = sh_rows('SELECT supplier_id, supplier_name FROM suppliers WHERE active = 1 ORDER BY supplier_name');

$stores = sh_rows('SELECT store_id, store_name FROM stores WHERE ? = 1 OR store_id = ? OR district_id = ? ORDER BY store_name', 'iii', $allowAll, $allowedStore, $allowedDistrict);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $supplierId = sh_int($_POST['supplier_id'] ?? null);

    $storeId = sh_int($_POST['store_id'] ?? null);

    $date = $_POST['planned_date'] ?? '';

    $tracking = $_POST['tracking_number'] ?? '';

    if (!is_string($date) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $date, $parts) ||
        (int)$parts[1] < 1000 || !checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) ||
        $supplierId === false || $storeId === false || !is_string($tracking) || strlen(trim($tracking)) > 100) {

        $message = 'Enter a valid supplier, store, arrival date and tracking number (max 100 bytes).';

    } else {

        require_store_access($user, $storeId);

        $tracking = trim($tracking);

        if ($tracking === '') {

            $tracking = null;

        }

        try {

            // The INSERT itself verifies the destination scope and active supplier.
            $stmt = sh_query("INSERT INTO shipments (supplier_id, store_id, planned_date, tracking_number)
                SELECT su.supplier_id, s.store_id, ?, ?
                FROM suppliers su CROSS JOIN stores s
                WHERE su.supplier_id = ? AND su.active = 1 AND s.store_id = ?
                  AND (? = 1 OR s.store_id = ? OR s.district_id = ?)",
                'ssiiiii', $date, $tracking, $supplierId, $storeId, $allowAll, $allowedStore, $allowedDistrict);

            $inserted = $stmt->affected_rows;

            $id = (int)$conn->insert_id;

            $stmt->close();

            if ($inserted !== 1) {

                throw new DomainException('Supplier or destination is unavailable.');

            }

            sh_redirect($id);

        } catch (Throwable $e) {

            $message = sh_error($e);

        }

    }

}

sh_header('Create Shipment');

?>

<?php if ($message): ?>

    <p class="flash flash--error" role="alert">
        <?= sh_h($message) ?>
    </p>

<?php endif; ?>

<?php if (!$stores || !$suppliers): ?>

    <p>
        No authorized stores or active suppliers are available.
    </p>

<?php else: ?>

    <form class="form panel panel__body" method="POST">
        <?php sh_token(); ?>

        <label>
            Supplier:
            <select class="select" name="supplier_id" required>
                <option value="">
                    Select Supplier
                </option>

                <?php foreach ($suppliers as $s): ?>

                    <option value="<?= (int)$s['supplier_id'] ?>">
                        <?= sh_h($s['supplier_name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </label>

        <br><br>

        <label>
            Destination Store:
            <select class="select" name="store_id" required>
                <option value="">
                    Select Store
                </option>

                <?php foreach ($stores as $s): ?>

                    <option value="<?= (int)$s['store_id'] ?>" <?= count($stores) === 1 ? 'selected' : '' ?>>
                        <?= sh_h($s['store_name']) ?>
                    </option>

                <?php endforeach; ?>

            </select>

        </label>

        <br><br>

        <label>
            Planned Arrival Date:
            <input
                class="input"
                type="date"
                name="planned_date"
                required
            >
        </label>

        <br><br>

        <label>
            Tracking Number:
            <input
                class="input"
                type="text"
                name="tracking_number"
                maxlength="100"
            >
        </label>

        <br><br>

        <button class="btn" type="submit">
            Create Shipment
        </button>

    </form>

<?php endif; ?>

<p>
    Planning does not change inventory.
</p>

<?php sh_footer(); ?>
