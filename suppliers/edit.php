<?php

/**
 * Edit a supplier (GET id): UPDATE its details and price list while retaining SKU and lead time.
 * A separate form deletes the supplier when it has no shipment history.
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";
require_once "../includes/supplier_form.php";

$message = "";
$ok = false;

if (!isset($_GET["id"])) {
    die("Supplier ID not provided.");
}

$supplierId = input_id($_GET, "id");


$stmt = $conn->prepare(
    "SELECT supplier_id, supplier_name, contact_name, email, phone, city, state, active
     FROM suppliers
     WHERE supplier_id = ?"
);
$stmt->bind_param("i", $supplierId);
$stmt->execute();
$supplier = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$supplier) {
    die("Supplier not found.");
}


// Current price list keyed by product ID.
$costs = [];

$stmt = $conn->prepare("SELECT product_id, unit_cost FROM supplier_products WHERE supplier_id = ?");
$stmt->bind_param("i", $supplierId);
$stmt->execute();
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $costs[(int) $row["product_id"]] = $row["unit_cost"];
}
$stmt->close();


if ($_SERVER["REQUEST_METHOD"] == "POST") {

    [$posted, $postedCosts, $message] = read_supplier_post();

    // Keep what the user typed on screen, valid or not.
    $supplier = array_merge($supplier, $posted);
    $costs = $postedCosts;

    if ($message === "") {
        try {
            save_supplier($conn, $supplierId, $posted, $postedCosts);
            $ok = true;
            $message = "Changes saved.";
        } catch (mysqli_sql_exception $error) {
            $message = "Changes weren't saved. Check the details, then try again.";
        }
    }
}


// Suppliers with shipments can't be deleted (the shipments reference them).
$stmt = $conn->prepare("SELECT COUNT(*) AS n FROM shipments WHERE supplier_id = ?");
$stmt->bind_param("i", $supplierId);
$stmt->execute();
$shipmentCount = (int) $stmt->get_result()->fetch_assoc()["n"];
$stmt->close();

$products = load_products_for_price_list($conn);


render_header("Edit supplier", "suppliers");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Suppliers</a>
        <h1><?php echo e($supplier["supplier_name"]); ?></h1>
        <p class="page-head__sub">Supplier #<?php echo $supplierId; ?>. Changing a cost affects new shipments only.</p>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<div class="form-layout">

    <?php render_supplier_form($supplier, $costs, $products, "Save changes", "view.php"); ?>

    <aside class="panel">
        <div class="panel__head">
            <h2>Delete supplier</h2>
        </div>
        <div class="panel__body">
            <?php if ($shipmentCount > 0) { ?>
                <p class="muted" style="margin:0">
                    This supplier has <?php echo $shipmentCount; ?> <?php echo $shipmentCount === 1 ? "shipment" : "shipments"; ?>
                    on record, so it can't be deleted. Clear Active instead to stop using it.
                </p>
            <?php } else { ?>
                <p class="muted" style="margin:0 0 14px">Removes the supplier and its price list. This can't be undone.</p>
                <form method="POST" action="delete.php" onsubmit="return confirm('Delete this supplier and its price list?');">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <input type="hidden" name="id" value="<?php echo $supplierId; ?>">
                    <button class="btn btn--danger" type="submit">Delete supplier</button>
                </form>
            <?php } ?>
        </div>
    </aside>

</div>

<?php render_footer(); ?>
