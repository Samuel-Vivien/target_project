<?php

/**
 * Create a single-product order for a customer at a selected store.
 *
 * POST creates the order and its item and reduces inventory in one transaction.
 */

// Make database failures throw so transaction errors reach the rollback handler.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

$message = "";
$ok = false;


// Load customers in surname order for the selection list.
$customers = $conn->query(
    "SELECT
        customer_id,
        first_name,
        last_name
     FROM customers
     ORDER BY last_name, first_name"
);


// Load stores for the order location selector.
$stores = $conn->query(
    "SELECT
        store_id,
        store_name
     FROM stores
     WHERE " . store_scope_sql() . "
     ORDER BY store_name"
);


// Show catalog prices in the selector; re-read the chosen price when submitting.
$products = $conn->query(
    "SELECT
        product_id,
        product_name,
        price
     FROM products
     ORDER BY product_name"
);


// Process the selected customer, store, product, and quantity only on submission.
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $customerId = input_id($_POST, "customer_id");
    $storeId = input_id($_POST, "store_id");
    $productId = input_id($_POST, "product_id");
    $quantity = filter_var($_POST["quantity"] ?? null, FILTER_VALIDATE_INT, ["options" => ["min_range" => 0, "max_range" => 2147483647]]);

    require_store_access($user, $storeId);

    // Require positive identifiers and at least one unit before starting a transaction.
    if (
        $customerId <= 0 ||
        $storeId <= 0 ||
        $productId <= 0 ||
        $quantity === false ||
        $quantity <= 0
    ) {

        $message = "Choose a customer, store, and product, and enter at least 1 unit.";

    } else {

        try {

            // Keep the order, line item, and stock deduction atomic.
            // This relies on transaction-capable database tables.
            $conn->begin_transaction();


            // Use the database price instead of trusting a client-supplied amount.
            $stmt = $conn->prepare(
                "SELECT price
                 FROM products
                 WHERE product_id = ?"
            );

            $stmt->bind_param(
                "i",
                $productId
            );

            $stmt->execute();

            $productResult = $stmt->get_result();

            $product = $productResult->fetch_assoc();

            $stmt->close();


            if (!$product) {
                throw new Exception("That product no longer exists.");
            }


            // Lock the store/product stock row until commit or rollback so concurrent
            // orders cannot both allocate the same available units.
            $stmt = $conn->prepare(
                "SELECT
                    inventory_id,
                    quantity
                 FROM inventory
                 WHERE store_id = ?
                 AND product_id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param(
                "ii",
                $storeId,
                $productId
            );

            $stmt->execute();

            $inventoryResult = $stmt->get_result();

            $inventory = $inventoryResult->fetch_assoc();

            $stmt->close();


            if (!$inventory) {

                throw new Exception(
                    "This store doesn't carry that product. Choose another store or product."
                );

            }


            if ($inventory["quantity"] < $quantity) {

                throw new Exception(
                    "Only " . $inventory["quantity"] . " units are in stock at this store. Lower the quantity."
                );

            }


            // This form creates one line item, so its subtotal is the order total.
            // The total is only shown in the confirmation message; it is not
            // stored, because it is always derived from order_items.
            $unitPrice = $product["price"];

            $totalAmount =
                $unitPrice * $quantity;


            // Create the order header and retain its generated ID for the line item.
            $status = "Completed";

            $stmt = $conn->prepare(
                "INSERT INTO orders
                (
                    customer_id,
                    store_id,
                    status
                )
                VALUES (?, ?, ?)"
            );

            $stmt->bind_param(
                "iis",
                $customerId,
                $storeId,
                $status
            );

            $stmt->execute();

            $orderId = $conn->insert_id;

            $stmt->close();


            // Store the purchase-time unit price so later catalog changes do not alter it.
            $stmt = $conn->prepare(
                "INSERT INTO order_items
                (
                    order_id,
                    product_id,
                    quantity,
                    unit_price
                )
                VALUES (?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "iiid",
                $orderId,
                $productId,
                $quantity,
                $unitPrice
            );

            $stmt->execute();

            $stmt->close();


            // Deduct units from the inventory row locked and checked above.
            $stmt = $conn->prepare(
                "UPDATE inventory
                 SET quantity = quantity - ?
                 WHERE inventory_id = ?"
            );

            $stmt->bind_param(
                "ii",
                $quantity,
                $inventory["inventory_id"]
            );

            $stmt->execute();

            $stmt->close();


            // Persist all three writes together only after every step succeeds.
            $conn->commit();

            $ok = true;

            $message =
                "Order #" .
                $orderId .
                " created for " .
                money($totalAmount) .
                ".";

        } catch (Throwable $error) {

            // Undo partial writes and release the inventory lock on failure.
            $conn->rollback();

            if ($error instanceof mysqli_sql_exception) {
                error_log("Order database error: " . $error->getMessage());
                $message = "Order not created. Please check the selected customer and products.";
            } else {
                $message = "Order not created. " . $error->getMessage();
            }

        }
    }
}


// Units on hand per store and product, so the form can show availability as you choose.
$stockMap = [];

$stockResult = $conn->query(
    "SELECT store_id, product_id, quantity FROM inventory WHERE " . store_scope_sql("inventory.store_id")
);

while ($stock = $stockResult->fetch_assoc()) {
    $stockMap[$stock["store_id"]][$stock["product_id"]] = (int) $stock["quantity"];
}


render_header("Create order", "orders");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Orders</a>
        <h1>Create order</h1>
        <p class="page-head__sub">Sell one product from a store's stock. The order total uses the current catalog price.</p>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<form class="form-layout" method="POST" id="order-form">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

    <section class="panel">
        <div class="form panel__body">

            <div class="field">
                <label for="customer_id">Customer</label>
                <select class="select" id="customer_id" name="customer_id" required>
                    <option value="">Choose a customer</option>
                    <?php while ($customer = $customers->fetch_assoc()) { ?>
                        <option value="<?php echo (int) $customer["customer_id"]; ?>">
                            <?php echo e($customer["last_name"] . ", " . $customer["first_name"]); ?>
                        </option>
                    <?php } ?>
                </select>
            </div>

            <div class="form-row">

                <div class="field">
                    <label for="store_id">Store</label>
                    <select class="select" id="store_id" name="store_id" required>
                        <option value="">Choose a store</option>
                        <?php while ($store = $stores->fetch_assoc()) { ?>
                            <option value="<?php echo (int) $store["store_id"]; ?>">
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
                            <option value="<?php echo (int) $product["product_id"]; ?>" data-price="<?php echo e($product["price"]); ?>">
                                <?php echo e($product["product_name"]); ?> (<?php echo money($product["price"]); ?>)
                            </option>
                        <?php } ?>
                    </select>
                </div>

            </div>

            <div class="field">
                <label for="quantity">Quantity</label>
                <input class="input" style="max-width:160px" type="number" id="quantity" name="quantity" min="1" value="1" required>
                <span class="field__hint" id="availability" aria-live="polite">Choose a store and product to see how many are in stock.</span>
            </div>

        </div>
    </section>

    <aside class="panel">
        <div class="panel__head">
            <h2>Order summary</h2>
        </div>
        <div class="panel__body">
            <dl class="facts-list">
                <div>
                    <dt>Unit price</dt>
                    <dd id="summary-price">None selected</dd>
                </div>
                <div>
                    <dt>Quantity</dt>
                    <dd id="summary-qty">1</dd>
                </div>
            </dl>

            <div class="total-line" style="margin-top:16px">
                <span>Total</span>
                <strong id="summary-total">$0.00</strong>
            </div>

            <div class="form-actions" style="margin-top:18px">
                <button class="btn" type="submit" style="width:100%">Create order</button>
            </div>
        </div>
    </aside>

</form>

<script>
    (function () {
        var stock = <?php echo json_encode($stockMap, JSON_FORCE_OBJECT); ?>;
        var store = document.getElementById("store_id");
        var product = document.getElementById("product_id");
        var quantity = document.getElementById("quantity");
        var availability = document.getElementById("availability");
        var money = new Intl.NumberFormat("en-US", { style: "currency", currency: "USD" });

        function update() {
            var option = product.options[product.selectedIndex];
            var price = option && option.dataset.price ? Number(option.dataset.price) : 0;
            var qty = Math.max(0, parseInt(quantity.value, 10) || 0);

            document.getElementById("summary-price").textContent = price ? money.format(price) : "None selected";
            document.getElementById("summary-qty").textContent = qty;
            document.getElementById("summary-total").textContent = money.format(price * qty);

            if (!store.value || !product.value) {
                availability.textContent = "Choose a store and product to see how many are in stock.";
                return;
            }

            var onHand = stock[store.value] ? stock[store.value][product.value] : undefined;

            if (onHand === undefined) {
                availability.textContent = "This store doesn't carry this product.";
            } else if (qty > onHand) {
                availability.textContent = "Only " + onHand + " in stock at this store.";
            } else {
                availability.textContent = onHand + " in stock at this store.";
            }
        }

        // Offer only products the chosen store carries; ones it carries at 0 stay
        // listed but disabled. The server still re-checks stock on submit.
        function filterProducts() {
            var carried = store.value ? (stock[store.value] || {}) : null;

            Array.prototype.forEach.call(product.options, function (option) {
                if (!option.value) {
                    return;
                }
                if (option.dataset.label === undefined) {
                    option.dataset.label = option.textContent.trim();
                }

                var onHand = carried ? carried[option.value] : null;
                var notCarried = carried !== null && onHand === undefined;
                var empty = onHand === 0;

                option.hidden = notCarried;
                option.disabled = notCarried || empty;
                option.textContent = option.dataset.label + (empty ? " — out of stock" : "");
            });

            var selected = product.options[product.selectedIndex];
            if (selected && selected.disabled) {
                product.value = "";
            }
        }

        // A manager with a single store has nothing to choose.
        if (store.options.length === 2) {
            store.selectedIndex = 1;
        }

        store.addEventListener("change", filterProducts);

        [store, product, quantity].forEach(function (el) {
            el.addEventListener("input", update);
            el.addEventListener("change", update);
        });

        filterProducts();
        update();
    })();
</script>

<?php render_footer(); ?>
