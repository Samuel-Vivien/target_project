<?php

/**
 * Add a supplier and its price list (INSERT into suppliers and supplier_products).
 */

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";
require_once "../includes/supplier_form.php";

$message = "";

$supplier = blank_supplier();
$costs = [];

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    [$supplier, $costs, $message] = read_supplier_post();

    if ($message === "") {
        try {
            $supplierId = save_supplier($conn, null, $supplier, $costs);

            header("Location: view.php?added=" . $supplierId);
            exit;
        } catch (mysqli_sql_exception $error) {
            $message = "The supplier wasn't added. Check the details, then try again.";
        }
    }
}

$products = load_products_for_price_list($conn);


render_header("Add supplier", "suppliers");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Suppliers</a>
        <h1>Add supplier</h1>
        <p class="page-head__sub">Add the vendor and the products they sell, so you can plan shipments from them.</p>
    </div>
</header>

<?php render_flash($message, false); ?>

<div class="form-layout form-layout--single" style="grid-template-columns:minmax(0, 760px)">
    <?php render_supplier_form($supplier, $costs, $products, "Add supplier", "view.php"); ?>
</div>

<?php render_footer(); ?>
