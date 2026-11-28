<?php

/**
 * Display store and product choices and create an inventory record on POST.
 *
 * Each submission sets the initial quantity for a store/product pair.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

$message = "";
$ok = false;

$storeId = 0;
$productId = 0;
$quantity = "";


// Load alphabetized stores for the selection list.
$stores = $conn->query(
    "SELECT store_id, store_name
     FROM stores
     WHERE " . store_scope_sql() . "
     ORDER BY store_name"
);


// Load catalog products for the selection list.
$products = $conn->query(
    "SELECT product_id, product_name
     FROM products
     ORDER BY product_name"
);


if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $storeId = input_id($_POST, "store_id");

    $productId = input_id($_POST, "product_id");

    $quantity = filter_var($_POST["quantity"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 2147483647]]);

    require_store_access($user, $storeId);


    // Zero stock is allowed, but negative stock is rejected.
    if ($quantity === false || $quantity < 0) {

        $message = "Quantity can't be negative. Enter 0 or more.";

    } else {

        // Insert a new store/product record; this does not replenish an existing row.
        $stmt = $conn->prepare(
            "INSERT INTO inventory
             (store_id, product_id, quantity)
             VALUES (?, ?, ?)"
        );

        $stmt->bind_param(
            "iii",
            $storeId,
            $productId,
            $quantity
        );


        if (try_execute($stmt)) {

            $ok = true;
            $message = "Product stocked with " . $quantity . " units.";

            // Clear the form for the next entry.
            $storeId = 0;
            $productId = 0;
            $quantity = "";

        } else {

            $message =
                "This product is already stocked at that store. Update its quantity from the inventory list instead.";

        }

        $stmt->close();
    }
}


render_header("Stock a product", "inventory");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Inventory</a>
        <h1>Stock a product</h1>
        <p class="page-head__sub">Start tracking a product at a store. To change a count that already exists, use Update on the inventory list.</p>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<div class="form-layout form-layout--single">

    <section class="panel">
        <form class="form panel__body" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="form-row">

                <div class="field">
                    <label for="store_id">Store</label>
                    <select class="select" id="store_id" name="store_id" required>
                        <option value="">Choose a store</option>
                        <?php while ($store = $stores->fetch_assoc()) { ?>
                            <option value="<?php echo (int) $store["store_id"]; ?>" <?php echo $storeId === (int) $store["store_id"] ? "selected" : ""; ?>>
                                <?php echo e($store["store_name"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="field">
                    <label for="product_id">Product</label>
                    <select class="select" id="product_id" name="product_id" required>
                        <option value="">Choose a product</option>
                        <?php while ($product = $products->fetch_assoc()) { ?>
                            <option value="<?php echo (int) $product["product_id"]; ?>" <?php echo $productId === (int) $product["product_id"] ? "selected" : ""; ?>>
                                <?php echo e($product["product_name"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

            </div>

            <div class="field">
                <label for="quantity">Units on hand</label>
                <input class="input" style="max-width:160px" type="number" id="quantity" name="quantity" min="0" value="<?php echo e($quantity); ?>" required>
                <span class="field__hint">Enter 0 to list the product before any stock arrives.</span>
            </div>

            <div class="form-actions">
                <button class="btn" type="submit">Stock product</button>
                <a class="btn btn--ghost" href="view.php">Cancel</a>
            </div>

        </form>
    </section>

</div>

<?php render_footer(); ?>
