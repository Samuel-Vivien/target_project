<?php

/**
 * Load the product identified by GET id and update its details on POST.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

$message = "";
$ok = false;

// Require the product identifier for both form display and submission.
if (!isset($_GET["id"])) {
    die("Product ID not provided.");
}

$productId = input_id($_GET, "id");


// Load category choices used to display the current selection.
$categorySql = "
    SELECT category_id, category_name
    FROM categories
    ORDER BY category_name
";

$categories = $conn->query($categorySql);


// Load current values using a bound product ID to populate the form.
$stmt = $conn->prepare(
    "SELECT product_id,
            category_id,
            product_name,
            description,
            price
     FROM products
     WHERE product_id = ?"
);

$stmt->bind_param("i", $productId);

$stmt->execute();

$result = $stmt->get_result();

$product = $result->fetch_assoc();

$stmt->close();


// Stop before rendering or updating when no matching product exists.
if (!$product) {
    die("Product not found.");
}


// Apply submitted details to the product identified by the URL.
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $productName = trim(input_string($_POST, "product_name"));
    $description = trim(input_string($_POST, "description"));
    $price = input_price($_POST, "price");
    $categoryId = input_id($_POST, "category_id");

    // Require nonempty values; empty() also rejects a price of "0".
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

        $stmt = $conn->prepare(
            "UPDATE products
             SET category_id = ?,
                 product_name = ?,
                 description = ?,
                 price = ?
             WHERE product_id = ?"
        );

        $stmt->bind_param(
            "issdi",
            $categoryId,
            $productName,
            $description,
            $price,
            $productId
        );

        if (try_execute($stmt)) {

            $ok = true;
            $message = "Changes saved.";

            // Reflect the saved values in the form without another database read.
            $product["category_id"] = $categoryId;
            $product["product_name"] = $productName;
            $product["description"] = $description;
            $product["price"] = $price;

        } else {

            $message = "Changes weren't saved. Check the price and category, then try again.";

        }

        $stmt->close();
    }
}


render_header("Edit product", "products");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Products</a>
        <h1><?php echo e($product["product_name"]); ?></h1>
        <p class="page-head__sub">Product #<?php echo (int) $product["product_id"]; ?>. A new price applies to future orders only.</p>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<div class="form-layout form-layout--single">

    <section class="panel">
        <form class="form panel__body" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="field">
                <label for="product_name">Name</label>
                <input class="input" type="text" id="product_name" name="product_name" maxlength="150" value="<?php echo e($product["product_name"]); ?>" required>
            </div>

            <div class="field">
                <label for="description">Description <span class="optional">(optional)</span></label>
                <textarea class="textarea" id="description" name="description" rows="4" maxlength="255"><?php echo e($product["description"]); ?></textarea>
            </div>

            <div class="form-row">

                <div class="field">
                    <label for="price">Price</label>
                    <input class="input" type="number" id="price" name="price" step="0.01" min="0" value="<?php echo e($product["price"]); ?>" required>
                </div>

                <div class="field">
                    <label for="category_id">Category</label>
                    <select class="select" id="category_id" name="category_id" required>
                        <?php while ($category = $categories->fetch_assoc()) { ?>
                            <option value="<?php echo (int) $category["category_id"]; ?>" <?php echo $category["category_id"] == $product["category_id"] ? "selected" : ""; ?>>
                                <?php echo e($category["category_name"]); ?>
                            </option>
                        <?php } ?>
                    </select>
                </div>

            </div>

            <div class="form-actions">
                <button class="btn" type="submit">Save changes</button>
                <a class="btn btn--ghost" href="view.php">Back to products</a>
            </div>

        </form>
    </section>

</div>

<?php render_footer(); ?>
