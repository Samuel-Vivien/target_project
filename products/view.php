<?php

/**
 * List products with category names, prices, stock coverage, and edit/delete links.
 *
 * Optional GET filter: category (category_id).
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";


$categoryFilter = input_id($_GET, "category", true);


$categories = $conn->query(
    "SELECT category_id, category_name
     FROM categories
     ORDER BY category_name"
);


// Resolve the category label and sum stock across stores for each product.
$stmt = $conn->prepare(
    "SELECT
        products.product_id,
        products.product_name,
        products.description,
        categories.category_name,
        products.price,
        COUNT(inventory.inventory_id) AS store_count,
        COALESCE(SUM(inventory.quantity), 0) AS units
     FROM products
     JOIN categories
        ON products.category_id = categories.category_id
     LEFT JOIN inventory
        ON inventory.product_id = products.product_id
        AND " . store_scope_sql("inventory.store_id") . "
     WHERE (? = 0 OR products.category_id = ?)
     GROUP BY
        products.product_id,
        products.product_name,
        products.description,
        categories.category_name,
        products.price
     ORDER BY products.product_name"
);

$stmt->bind_param("ii", $categoryFilter, $categoryFilter);

$stmt->execute();

$result = $stmt->get_result();


// delete.php redirects back here with the outcome.
$message = "";
$ok = false;

if (isset($_GET["deleted"])) {
    $ok = true;
    $message = "Product deleted.";
} elseif (($_GET["error"] ?? "") === "in_use") {
    $message = "This product can't be deleted because it is referenced by inventory, suppliers, orders, or shipments.";
}


render_header("Products", "products");

?>

<header class="page-head">
    <div>
        <h1>Products</h1>
        <p class="page-head__sub">The catalog every store sells from.</p>
    </div>

    <div class="page-head__actions">
        <a class="btn" href="add.php">Add product</a>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<section class="panel">

    <nav class="filters" aria-label="Filter by category">
        <div class="chips">
            <a class="chip<?php echo $categoryFilter === 0 ? " is-active" : ""; ?>" href="view.php">All</a>
            <?php while ($category = $categories->fetch_assoc()) { ?>
                <a
                    class="chip<?php echo $categoryFilter === (int) $category["category_id"] ? " is-active" : ""; ?>"
                    href="view.php?category=<?php echo (int) $category["category_id"]; ?>"
                ><?php echo e($category["category_name"]); ?></a>
            <?php } ?>
        </div>
    </nav>

    <?php if ($result->num_rows === 0) { ?>

        <div class="empty">
            <strong>No products in this category.</strong>
            <a href="add.php">Add a product</a> or choose another category.
        </div>

    <?php } else { ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th class="tight">ID</th>
                        <th>Product</th>
                        <th>Category</th>
                        <th class="num">Price</th>
                        <th>Stocked at</th>
                        <th class="num">Units, all stores</th>
                        <th class="tight"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()) { ?>
                        <tr>
                            <td class="id tight">#<?php echo (int) $row["product_id"]; ?></td>
                            <td>
                                <span class="cell-main"><?php echo e($row["product_name"]); ?></span>
                                <?php if (!empty($row["description"])) { ?>
                                    <span class="cell-sub"><?php echo e($row["description"]); ?></span>
                                <?php } ?>
                            </td>
                            <td><?php echo e($row["category_name"]); ?></td>
                            <td class="num"><?php echo money($row["price"]); ?></td>
                            <td>
                                <?php if ((int) $row["store_count"] === 0) { ?>
                                    <span class="muted">No stores</span>
                                <?php } else { ?>
                                    <?php echo (int) $row["store_count"]; ?> <?php echo (int) $row["store_count"] === 1 ? "store" : "stores"; ?>
                                <?php } ?>
                            </td>
                            <td class="num"><?php echo number_format($row["units"]); ?></td>
                            <td class="tight">
                                <div class="actions">
                                    <a class="link-action" href="edit.php?id=<?php echo (int) $row["product_id"]; ?>">Edit</a>
                                    <form class="inline-form" method="POST" action="delete.php" onsubmit="return confirm('Delete this product? Products referenced by inventory, suppliers, orders, or shipments cannot be deleted.');">
                                        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                                        <input type="hidden" name="id" value="<?php echo (int) $row["product_id"]; ?>">
                                        <button class="link-action link-action--danger" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

    <?php } ?>

</section>

<?php render_footer(); ?>
