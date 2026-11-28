<?php

/**
 * List inventory by store and product, with stock gauges, filters, and edit links.
 *
 * Optional GET filters: store (store_id), status (out|low|medium|ok), q (product name).
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";


$storeFilter = input_id($_GET, "store", true);
$statusFilter = input_string($_GET, "status");
$search = trim(input_string($_GET, "q"));

// Each status maps to the same quantity bands used by stock_band().
$statusRanges = [
    "out"    => [0, 0],
    "low"    => [1, 5],
    "medium" => [6, 15],
    "ok"     => [16, PHP_INT_MAX],
];

if (!isset($statusRanges[$statusFilter])) {
    $statusFilter = "";
}


$stores = $conn->query(
    "SELECT store_id, store_name
     FROM stores
     WHERE " . store_scope_sql() . "
     ORDER BY store_name"
);


// Build the WHERE clause from whichever filters are set; all values are bound.
$where = [store_scope_sql()];
$types = "";
$params = [];

if ($storeFilter > 0) {
    $where[] = "inventory.store_id = ?";
    $types .= "i";
    $params[] = $storeFilter;
}

if ($statusFilter !== "") {
    $where[] = "inventory.quantity BETWEEN ? AND ?";
    $types .= "ii";
    $params[] = $statusRanges[$statusFilter][0];
    $params[] = $statusRanges[$statusFilter][1];
}

if ($search !== "") {
    $where[] = "products.product_name LIKE ?";
    $types .= "s";
    $params[] = "%" . $search . "%";
}

$sql = "
    SELECT
        inventory.inventory_id,
        stores.store_name,
        products.product_name,
        categories.category_name,
        products.price,
        inventory.quantity
    FROM inventory

    JOIN stores
        ON inventory.store_id = stores.store_id

    JOIN products
        ON inventory.product_id = products.product_id

    JOIN categories
        ON products.category_id = categories.category_id
    "
    . ($where ? "WHERE " . implode(" AND ", $where) : "") .
    "
    ORDER BY
        stores.store_name,
        products.product_name
";

$stmt = $conn->prepare($sql);

if ($params) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$result = $stmt->get_result();

$rows = $result->fetch_all(MYSQLI_ASSOC);

$stmt->close();

$isFiltered = $storeFilter > 0 || $statusFilter !== "" || $search !== "";

$totalUnits = array_sum(array_column($rows, "quantity"));


render_header("Inventory", "inventory");

?>

<header class="page-head">
    <div>
        <h1>Inventory</h1>
        <p class="page-head__sub">Units on hand for each product at each store.</p>
    </div>

    <div class="page-head__actions">
        <a class="btn" href="add.php">Stock a product</a>
    </div>
</header>


<section class="panel">

    <form class="filters" method="GET" role="search">

        <div class="field field--grow">
            <label for="q">Product</label>
            <input class="input" type="search" id="q" name="q" value="<?php echo e($search); ?>" placeholder="Search by name">
        </div>

        <div class="field">
            <label for="store">Store</label>
            <select class="select" id="store" name="store">
                <option value="">Assigned stores</option>
                <?php while ($store = $stores->fetch_assoc()) { ?>
                    <option value="<?php echo (int) $store["store_id"]; ?>" <?php echo $storeFilter === (int) $store["store_id"] ? "selected" : ""; ?>>
                        <?php echo e($store["store_name"]); ?>
                    </option>
                <?php } ?>
            </select>
        </div>

        <div class="field">
            <label for="status">Status</label>
            <select class="select" id="status" name="status">
                <option value="">Any status</option>
                <?php foreach (["out" => "Out of stock", "low" => "Low stock", "medium" => "Medium stock", "ok" => "In stock"] as $key => $label) { ?>
                    <option value="<?php echo $key; ?>" <?php echo $statusFilter === $key ? "selected" : ""; ?>><?php echo $label; ?></option>
                <?php } ?>
            </select>
        </div>

        <button class="btn btn--ghost" type="submit">Apply filters</button>

        <?php if ($isFiltered) { ?>
            <a class="link-action" href="view.php">Clear</a>
        <?php } ?>

        <span class="filters__count">
            <?php echo count($rows); ?> <?php echo count($rows) === 1 ? "row" : "rows"; ?>,
            <?php echo number_format($totalUnits); ?> units
        </span>

    </form>


    <?php if (!$rows) { ?>

        <div class="empty">
            <?php if ($isFiltered) { ?>
                <strong>No inventory matches these filters.</strong>
                <a href="view.php">Clear the filters</a> to see your assigned stores.
            <?php } else { ?>
                <strong>No products are stocked yet.</strong>
                <a href="add.php">Stock a product</a> at a store to start tracking it.
            <?php } ?>
        </div>

    <?php } else { ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Product</th>
                        <th>Store</th>
                        <th class="num">Price</th>
                        <th>On hand</th>
                        <th>Status</th>
                        <th class="num">Retail value</th>
                        <th class="tight"><span class="visually-hidden">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row) {
                        $qty = (int) $row["quantity"]; ?>
                        <tr>
                            <td>
                                <span class="cell-main"><?php echo e($row["product_name"]); ?></span>
                                <span class="cell-sub"><?php echo e($row["category_name"]); ?></span>
                            </td>
                            <td><?php echo e($row["store_name"]); ?></td>
                            <td class="num"><?php echo money($row["price"]); ?></td>
                            <td>
                                <span class="qty">
                                    <span class="qty__num"><?php echo $qty; ?></span>
                                    <?php echo stock_gauge($qty); ?>
                                </span>
                            </td>
                            <td><?php echo stock_pill($qty); ?></td>
                            <td class="num"><?php echo money($qty * $row["price"]); ?></td>
                            <td class="tight">
                                <a class="link-action" href="edit.php?id=<?php echo (int) $row["inventory_id"]; ?>">Update</a>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

    <?php } ?>

</section>

<?php render_footer(); ?>
