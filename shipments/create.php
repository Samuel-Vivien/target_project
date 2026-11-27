<?php

require_once "../config/database.php";
require_once "../includes/layout.php";

$message = "";

$suppliers = $conn->query(
    "SELECT supplier_id, supplier_name
     FROM suppliers
     WHERE active = 1
     ORDER BY supplier_name"
);

$stores = $conn->query(
    "SELECT store_id, store_name
     FROM stores
     ORDER BY store_name"
);


if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $supplierId =
        intval($_POST["supplier_id"]);

    $storeId =
        intval($_POST["store_id"]);

    $plannedDate =
        $_POST["planned_date"];

    $trackingNumber =
        trim($_POST["tracking_number"]);

    $status = "Planned";


    $stmt = $conn->prepare(
        "INSERT INTO shipments
        (
            supplier_id,
            store_id,
            planned_date,
            status,
            tracking_number
        )
        VALUES (?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "iisss",
        $supplierId,
        $storeId,
        $plannedDate,
        $status,
        $trackingNumber
    );


    if (try_execute($stmt)) {

        $shipmentId =
            $conn->insert_id;

        header(
            "Location: details.php?id="
            . $shipmentId
            . "&created=1"
        );

        exit;

    } else {

        $message =
            "The shipment wasn't created. Check the supplier, store, and arrival date, then try again.";

    }

}


render_header("Plan shipment", "shipments");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Shipments</a>
        <h1>Plan shipment</h1>
        <p class="page-head__sub">Set where it's going and when. You'll add products on the next screen.</p>
    </div>
</header>

<?php render_flash($message, false); ?>

<div class="form-layout form-layout--single">

    <section class="panel">
        <form class="form panel__body" method="POST">

            <div class="form-row">

                <div class="field">
                    <label for="supplier_id">Supplier</label>
                    <select class="select" id="supplier_id" name="supplier_id" required>
                        <option value="">Choose a supplier</option>
                        <?php while ($supplier = $suppliers->fetch_assoc()) { ?>
                            <option value="<?php echo (int) $supplier["supplier_id"]; ?>">
                                <?php echo e($supplier["supplier_name"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                    <span class="field__hint">Only active suppliers are listed.</span>
                </div>

                <div class="field">
                    <label for="store_id">Destination store</label>
                    <select class="select" id="store_id" name="store_id" required>
                        <option value="">Choose a store</option>
                        <?php while ($store = $stores->fetch_assoc()) { ?>
                            <option value="<?php echo (int) $store["store_id"]; ?>">
                                <?php echo e($store["store_name"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

            </div>

            <div class="form-row">

                <div class="field">
                    <label for="planned_date">Planned arrival</label>
                    <input class="input" type="date" id="planned_date" name="planned_date" required>
                </div>

                <div class="field">
                    <label for="tracking_number">Tracking number <span class="optional">(optional)</span></label>
                    <input class="input" type="text" id="tracking_number" name="tracking_number">
                </div>

            </div>

            <div class="form-actions">
                <button class="btn" type="submit">Plan shipment</button>
                <a class="btn btn--ghost" href="view.php">Cancel</a>
            </div>

        </form>
    </section>

</div>

<?php render_footer(); ?>
