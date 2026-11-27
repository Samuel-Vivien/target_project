<?php

/**
 * List suppliers alphabetically, with how many products each one supplies.
 */

require_once "../config/database.php";
require_once "../includes/layout.php";

$sql = "
    SELECT
        suppliers.supplier_id,
        suppliers.supplier_name,
        suppliers.contact_name,
        suppliers.email,
        suppliers.phone,
        suppliers.city,
        suppliers.state,
        suppliers.active,
        COUNT(supplier_products.product_id) AS product_count
    FROM suppliers
    LEFT JOIN supplier_products
        ON supplier_products.supplier_id = suppliers.supplier_id
    GROUP BY
        suppliers.supplier_id,
        suppliers.supplier_name,
        suppliers.contact_name,
        suppliers.email,
        suppliers.phone,
        suppliers.city,
        suppliers.state,
        suppliers.active
    ORDER BY suppliers.supplier_name
";

$result = $conn->query($sql);


render_header("Suppliers", "suppliers");

?>

<header class="page-head">
    <div>
        <h1>Suppliers</h1>
        <p class="page-head__sub">Vendors that ship stock to stores. Only active suppliers can be chosen for a new shipment.</p>
    </div>
</header>

<section class="panel">

    <?php if ($result->num_rows === 0) { ?>

        <div class="empty">
            <strong>No suppliers on file.</strong>
            Add suppliers to the database before planning shipments.
        </div>

    <?php } else { ?>

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th class="tight">ID</th>
                        <th>Supplier</th>
                        <th>Contact</th>
                        <th>Location</th>
                        <th class="num">Products</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()) { ?>
                        <tr>
                            <td class="id tight">#<?php echo (int) $row["supplier_id"]; ?></td>
                            <td class="cell-main"><?php echo e($row["supplier_name"]); ?></td>
                            <td>
                                <?php echo $row["contact_name"] ? e($row["contact_name"]) : '<span class="muted">No contact name</span>'; ?>
                                <span class="cell-sub">
                                    <?php
                                    $ways = array_filter([$row["email"], $row["phone"]]);
                                    echo $ways ? e(implode(", ", $ways)) : "No email or phone";
                                    ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $place = array_filter([$row["city"], $row["state"]]);
                                echo $place ? e(implode(", ", $place)) : '<span class="muted">Unknown</span>';
                                ?>
                            </td>
                            <td class="num"><?php echo (int) $row["product_count"]; ?></td>
                            <td>
                                <?php if ($row["active"]) { ?>
                                    <span class="pill pill--ok">Active</span>
                                <?php } else { ?>
                                    <span class="pill pill--inactive">Inactive</span>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>

    <?php } ?>

</section>

<?php render_footer(); ?>
