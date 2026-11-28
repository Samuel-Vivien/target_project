<?php

require_once "../config/database.php";
require_once "../includes/layout.php";

$message = "";
$ok = false;


/*
Make sure shipment ID exists
*/
if (!isset($_GET["shipment_id"])) {
    die("Shipment ID not provided.");
}

$shipmentId = intval(
    $_GET["shipment_id"]
);


/*
Get shipment and its supplier
*/
$stmt = $conn->prepare(
    "SELECT
        shipments.shipment_id,
        shipments.supplier_id,
        shipments.store_id,
        shipments.planned_date,
        CASE WHEN shipments.received_date IS NULL THEN 'Planned' ELSE 'Received' END AS status,
        suppliers.supplier_name,
        stores.store_name

     FROM shipments

     JOIN suppliers
        ON shipments.supplier_id =
           suppliers.supplier_id

     JOIN stores
        ON shipments.store_id =
           stores.store_id

     WHERE shipments.shipment_id = ?"
);

$stmt->bind_param(
    "i",
    $shipmentId
);

$stmt->execute();

$result = $stmt->get_result();

$shipment = $result->fetch_assoc();

$stmt->close();


if (!$shipment) {
    die("Shipment not found.");
}


/*
Process form
*/
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $productId =
        intval($_POST["product_id"]);

    $quantity =
        intval($_POST["quantity"]);

    if ($quantity <= 0) {

        $message =
            "Enter a quantity of 1 or more.";

    } else {

        /*
        Get supplier cost
        */
        $costStmt = $conn->prepare(
            "SELECT unit_cost
             FROM supplier_products
             WHERE supplier_id = ?
             AND product_id = ?"
        );

        $costStmt->bind_param(
            "ii",
            $shipment["supplier_id"],
            $productId
        );

        $costStmt->execute();

        $costResult =
            $costStmt->get_result();

        $supplierProduct =
            $costResult->fetch_assoc();

        $costStmt->close();


        if (!$supplierProduct) {

            $message =
                "This supplier doesn't sell that product. Choose one from the list.";

        } else {

            $unitCost =
                $supplierProduct["unit_cost"];


            /*
            Add shipment item
            */
            $insertStmt = $conn->prepare(
                "INSERT INTO shipment_items
                (
                    shipment_id,
                    product_id,
                    quantity_planned,
                    unit_cost
                )
                VALUES (?, ?, ?, ?)"
            );

            $insertStmt->bind_param(
                "iiid",
                $shipmentId,
                $productId,
                $quantity,
                $unitCost
            );


            if (try_execute($insertStmt)) {

                $ok = true;
                $message =
                    "Added " . $quantity . " units to shipment #" . $shipmentId . ".";

            } else {

                $message =
                    "That product is already on this shipment. Choose a different product.";

            }

            $insertStmt->close();
        }
    }
}


/*
Get products supplied by this supplier, with what is already on this
shipment and what the destination store has on hand.
Loaded after the POST so a newly added product shows as already added.
*/
$stmt = $conn->prepare(
    "SELECT
        products.product_id,
        products.product_name,
        supplier_products.unit_cost,
        shipment_items.quantity_planned,
        inventory.quantity AS on_hand

     FROM supplier_products

     JOIN products
        ON supplier_products.product_id =
           products.product_id

     LEFT JOIN shipment_items
        ON shipment_items.shipment_id = ?
       AND shipment_items.product_id = products.product_id

     LEFT JOIN inventory
        ON inventory.store_id = ?
       AND inventory.product_id = products.product_id

     WHERE supplier_products.supplier_id = ?

     ORDER BY products.product_name"
);

$stmt->bind_param(
    "iii",
    $shipmentId,
    $shipment["store_id"],
    $shipment["supplier_id"]
);

$stmt->execute();

$products =
    $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

$available = array_filter($products, fn ($p) => $p["quantity_planned"] === null);


render_header("Add product to shipment", "shipments");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="details.php?id=<?php echo $shipmentId; ?>">Shipment #<?php echo $shipmentId; ?></a>
        <h1>Add product to shipment</h1>
        <p class="page-head__sub">Cost is copied from the supplier's current price when you add the product.</p>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<div class="form-layout">

    <div class="stack">

        <section class="panel">

            <?php if (!$available) { ?>

                <div class="empty">
                    <strong>Every product from <?php echo e($shipment["supplier_name"]); ?> is already on this shipment.</strong>
                    <a href="details.php?id=<?php echo $shipmentId; ?>">Review the shipment</a>.
                </div>

            <?php } else { ?>

                <form class="form panel__body" method="POST">

                    <div class="field">
                        <label for="product_id">Product</label>
                        <select class="select" id="product_id" name="product_id" required>
                            <option value="">Choose a product</option>
                            <?php foreach ($available as $product) { ?>
                                <option value="<?php echo (int) $product["product_id"]; ?>">
                                    <?php echo e($product["product_name"]); ?> (cost <?php echo money($product["unit_cost"]); ?>)
                                </option>
                            <?php } ?>
                        </select>
                    </div>

                    <div class="field">
                        <label for="quantity">Units to ship</label>
                        <input class="input" style="max-width:160px" type="number" id="quantity" name="quantity" min="1" required>
                    </div>

                    <div class="form-actions">
                        <button class="btn" type="submit">Add to shipment</button>
                        <a class="btn btn--ghost" href="details.php?id=<?php echo $shipmentId; ?>">Done</a>
                    </div>

                </form>

            <?php } ?>

        </section>

        <section class="panel">
            <div class="panel__head">
                <h2>What this supplier sells</h2>
                <p>Stock shown for <?php echo e($shipment["store_name"]); ?></p>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="num">Unit cost</th>
                            <th>On hand at store</th>
                            <th class="num">On this shipment</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product) { ?>
                            <tr>
                                <td class="cell-main"><?php echo e($product["product_name"]); ?></td>
                                <td class="num"><?php echo money($product["unit_cost"]); ?></td>
                                <td>
                                    <?php if ($product["on_hand"] === null) { ?>
                                        <span class="muted">Not stocked here</span>
                                    <?php } else { ?>
                                        <span class="qty">
                                            <span class="qty__num"><?php echo (int) $product["on_hand"]; ?></span>
                                            <?php echo stock_gauge((int) $product["on_hand"]); ?>
                                        </span>
                                    <?php } ?>
                                </td>
                                <td class="num">
                                    <?php echo $product["quantity_planned"] === null ? '<span class="muted">None</span>' : number_format($product["quantity_planned"]) . " units"; ?>
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </section>

    </div>

    <aside class="panel">
        <div class="panel__body">
            <dl class="facts-list">
                <div>
                    <dt>Shipment</dt>
                    <dd>#<?php echo (int) $shipment["shipment_id"]; ?></dd>
                </div>
                <div>
                    <dt>Supplier</dt>
                    <dd><?php echo e($shipment["supplier_name"]); ?></dd>
                </div>
                <div>
                    <dt>Destination</dt>
                    <dd><?php echo e($shipment["store_name"]); ?></dd>
                </div>
                <div>
                    <dt>Planned arrival</dt>
                    <dd><?php echo e(nice_date($shipment["planned_date"])); ?></dd>
                </div>
            </dl>
        </div>
    </aside>

</div>

<?php render_footer(); ?>
