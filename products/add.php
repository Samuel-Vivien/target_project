<?php

/**
 * Display category choices and insert a product on POST.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

// Load category IDs and labels for the product category selector.
$categorySql = "SELECT category_id, category_name FROM categories ORDER BY category_name";
$categories = $conn->query($categorySql);

$message = "";
$ok = false;

$productName = "";
$description = "";
$price = "";
$categoryId = "";

// Handle form values only on POST; GET displays the form.
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $productName = trim(input_string($_POST, "product_name"));
    $description = trim(input_string($_POST, "description"));
    $price = input_price($_POST, "price");
    $categoryId = input_id($_POST, "category_id");

    // Require nonempty name, price, and category values; empty() also rejects "0".
    if (
        empty($productName) ||
        mb_strlen($productName) > 150 ||
        mb_strlen($description) > 255 ||
        empty($price) ||
        empty($categoryId) ||
        !is_numeric($price) ||
        (float) $price <= 0
    ) {
        $message = "Enter a name up to 150 characters, a description up to 255, a price above $0, and a category.";
    } else {

        // Bind submitted values separately from the SQL statement.
        $stmt = $conn->prepare(
            "INSERT INTO products
            (category_id, product_name, description, price)
            VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "issd",
            $categoryId,
            $productName,
            $description,
            $price
        );

        if (try_execute($stmt)) {
            $ok = true;
            $message = "Added " . $productName . " to the catalog.";

            // Clear the form for the next product.
            $productName = "";
            $description = "";
            $price = "";
            $categoryId = "";
        } else {
            $message = "The product wasn't added. Check the price and category, then try again.";
        }

        $stmt->close();
    }
}


render_header("Add product", "products");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Products</a>
        <h1>Add product</h1>
        <p class="page-head__sub">New products start with no stock. Stock them at a store from Inventory.</p>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<div class="form-layout form-layout--single">

    <section class="panel">
        <form class="form panel__body" method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="field">
                <label for="product_name">Name</label>
                <input class="input" type="text" id="product_name" name="product_name" maxlength="150" value="<?php echo e($productName); ?>" required>
            </div>

            <div class="field">
                <label for="description">Description <span class="optional">(optional)</span></label>
                <textarea class="textarea" id="description" name="description" rows="4" maxlength="255"><?php echo e($description); ?></textarea>
            </div>

            <div class="form-row">

                <div class="field">
                    <label for="price">Price</label>
                    <input class="input" type="number" id="price" name="price" step="0.01" min="0" value="<?php echo e($price); ?>" required>
                </div>

                <div class="field">
                    <label for="category_id">Category</label>
                    <select class="select" id="category_id" name="category_id" required>
                        <option value="">Choose a category</option>
                        <?php while ($category = $categories->fetch_assoc()) { ?>
                            <option value="<?php echo (int) $category["category_id"]; ?>" <?php echo (string) $categoryId === (string) $category["category_id"] ? "selected" : ""; ?>>
                                <?php echo e($category["category_name"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

            </div>

            <div class="form-actions">
                <button class="btn" type="submit">Add product</button>
                <a class="btn btn--ghost" href="view.php">Cancel</a>
            </div>

        </form>
    </section>

</div>

<?php render_footer(); ?>
