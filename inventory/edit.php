<?php

/**
 * Edit the quantity of the inventory record identified by GET id.
 *
 * POST updates only the quantity; the store and product stay fixed.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

$message = "";
$ok = false;

if (!isset($_GET["id"])) {
    die("Inventory ID not provided.");
}

$inventoryId = input_id($_GET, "id");


// Join display names while selecting the inventory record by its bound ID.
$stmt = $conn->prepare(
    "SELECT
        inventory.inventory_id,
        inventory.quantity,
        stores.store_name,
        products.product_name,
        products.price
     FROM inventory

     JOIN stores
        ON inventory.store_id = stores.store_id

     JOIN products
        ON inventory.product_id = products.product_id

     WHERE inventory.inventory_id = ? AND " . store_scope_sql() . ""
);

$stmt->bind_param(
    "i",
    $inventoryId
);

$stmt->execute();

$result = $stmt->get_result();

$inventory = $result->fetch_assoc();

$stmt->close();


if (!$inventory) {
    http_response_code(404);
    exit("Inventory record not found or access denied.");
}

$previousQuantity = (int) $inventory["quantity"];


// Accept a replacement stock count for the selected inventory record.
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $quantity = filter_var($_POST["quantity"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 2147483647]]);

    // Zero stock is allowed, but negative stock is rejected.
    if ($quantity === false || $quantity < 0) {

        $message = "Quantity can't be negative. Enter 0 or more.";

    } else {

        $stmt = $conn->prepare(
            "UPDATE inventory
             SET quantity = ?
             WHERE inventory_id = ? AND " . store_scope_sql("inventory.store_id") . ""
        );

        $stmt->bind_param(
            "ii",
            $quantity,
            $inventoryId
        );

        if (try_execute($stmt)) {

            $ok = true;
            $message = "Count updated from " . $previousQuantity . " to " . $quantity . " units.";

            // Keep the form synchronized with the successfully saved quantity.
            $inventory["quantity"] = $quantity;

        } else {

            $message = "The count wasn't saved. Try again.";

        }

        $stmt->close();
    }
}

$qty = (int) $inventory["quantity"];

render_header("Update count", "inventory");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Inventory</a>
        <h1><?php echo e($inventory["product_name"]); ?></h1>
        <p class="page-head__sub">At <?php echo e($inventory["store_name"]); ?></p>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<div class="form-layout">

    <section class="panel">
        <div class="panel__head">
            <h2>Update count</h2>
        </div>

        <form class="form panel__body" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="field">
                <label for="quantity">Units on hand</label>
                <div class="stepper">
                    <button type="button" data-step="-1" aria-label="Remove one unit">&minus;</button>
                    <input class="input" type="number" id="quantity" name="quantity" min="0" value="<?php echo $qty; ?>" required>
                    <button type="button" data-step="1" aria-label="Add one unit">+</button>
                </div>
                <span class="field__hint">Enter the full count after a stock check, not the change.</span>
            </div>

            <div class="form-actions">
                <button class="btn" type="submit">Save count</button>
                <a class="btn btn--ghost" href="view.php">Back to inventory</a>
            </div>

        </form>
    </section>

    <aside class="panel">
        <div class="panel__body">
            <dl class="facts-list">
                <div>
                    <dt>Current status</dt>
                    <dd><?php echo stock_pill($qty); ?></dd>
                </div>
                <div>
                    <dt>Stock level</dt>
                    <dd class="qty">
                        <span class="qty__num"><?php echo $qty; ?></span>
                        <?php echo stock_gauge($qty); ?>
                    </dd>
                </div>
                <div>
                    <dt>Price</dt>
                    <dd><?php echo money($inventory["price"]); ?></dd>
                </div>
                <div>
                    <dt>Retail value on hand</dt>
                    <dd><?php echo money($qty * $inventory["price"]); ?></dd>
                </div>
            </dl>
        </div>
    </aside>

</div>

<script>
    // Plus/minus buttons nudge the count without going below zero.
    document.querySelectorAll("[data-step]").forEach(function (button) {
        button.addEventListener("click", function () {
            var input = document.getElementById("quantity");
            var next = (parseInt(input.value, 10) || 0) + Number(button.dataset.step);
            input.value = Math.max(0, next);
        });
    });
</script>

<?php render_footer(); ?>
