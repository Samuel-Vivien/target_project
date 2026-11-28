<?php

/**
 * Shared form and save logic for suppliers/add.php and suppliers/edit.php.
 *
 * A supplier is saved together with its price list (supplier_products):
 * one unit cost per product it sells. A blank cost means "doesn't sell it".
 * Column sizes follow target_mock_XAMPP.sql (state is VARCHAR(50), so
 * "Louisiana" and "LA" are both accepted).
 */


/** Empty values for a new supplier. */
function blank_supplier(): array
{
    return [
        "supplier_name" => "",
        "contact_name" => "",
        "email" => "",
        "phone" => "",
        "city" => "",
        "state" => "",
        "active" => 1,
    ];
}


/**
 * Read and validate the posted supplier and price list.
 *
 * @return array{0: array, 1: array<int,string>, 2: string} [supplier, costs by product_id, error message]
 */
function read_supplier_post(): array
{
    $supplier = [
        "supplier_name" => trim(input_string($_POST, "supplier_name")),
        "contact_name" => trim(input_string($_POST, "contact_name")),
        "email" => trim(input_string($_POST, "email")),
        "phone" => trim(input_string($_POST, "phone")),
        "city" => trim(input_string($_POST, "city")),
        "state" => trim(input_string($_POST, "state")),
        "active" => isset($_POST["active"]) ? 1 : 0,
    ];

    $costs = [];

    $submittedCosts = $_POST["cost"] ?? [];
    if (!is_array($submittedCosts)) {
        http_response_code(400);
        exit("Invalid price list.");
    }

    foreach ($submittedCosts as $productId => $cost) {
        $id = input_id(["id" => (string) $productId], "id");
        $costs[$id] = trim(input_string(["cost" => $cost], "cost"));
    }

    $error = "";

    if ($supplier["supplier_name"] === "") {
        $error = "Enter the supplier's name.";
    } elseif ($supplier["email"] !== "" && !filter_var($supplier["email"], FILTER_VALIDATE_EMAIL)) {
        $error = "Enter an email in the form name@example.com, or leave it blank.";
    } elseif (mb_strlen($supplier["state"]) > 50) {
        $error = "Enter the state in 50 characters or fewer.";
    } else {
        foreach ($costs as $cost) {
            if ($cost !== "" && (!preg_match('/^\d{1,8}(\.\d{1,2})?$/D', $cost))) {
                $error = "Unit costs must be numbers of 0 or more. Leave a cost blank if the supplier doesn't sell that product.";
                break;
            }
        }
    }

    foreach (["supplier_name" => 150, "contact_name" => 100, "email" => 150, "phone" => 25, "city" => 100, "state" => 50] as $field => $limit) {
        if (mb_strlen($supplier[$field]) > $limit) {
            $error = "Supplier details exceed the allowed field length.";
            break;
        }
    }

    return [$supplier, $costs, $error];
}


/**
 * Insert or update a supplier and its price list in one transaction.
 *
 * Existing price-list rows are updated in place so their supplier_sku and
 * lead_time_days are kept; rows whose cost was cleared are removed, while
 * unpriced mappings (NULL unit_cost) are left alone.
 *
 * @param int|null $supplierId NULL to insert a new supplier.
 * @return int The supplier's ID.
 */
function save_supplier(mysqli $conn, ?int $supplierId, array $supplier, array $costs): int
{
    // Blank optional fields are stored as NULL rather than empty strings.
    $nullable = fn ($v) => $v === "" ? null : $v;

    $contact = $nullable($supplier["contact_name"]);
    $email = $nullable($supplier["email"]);
    $phone = $nullable($supplier["phone"]);
    $city = $nullable($supplier["city"]);
    $state = $nullable($supplier["state"]);

    $conn->begin_transaction();

    try {

        if ($supplierId === null) {

            $stmt = $conn->prepare(
                "INSERT INTO suppliers
                 (supplier_name, contact_name, email, phone, city, state, active)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->bind_param(
                "ssssssi",
                $supplier["supplier_name"],
                $contact,
                $email,
                $phone,
                $city,
                $state,
                $supplier["active"]
            );
            $stmt->execute();
            $supplierId = $conn->insert_id;
            $stmt->close();

        } else {

            $stmt = $conn->prepare(
                "UPDATE suppliers
                 SET supplier_name = ?, contact_name = ?, email = ?, phone = ?,
                     city = ?, state = ?, active = ?
                 WHERE supplier_id = ?"
            );
            $stmt->bind_param(
                "ssssssii",
                $supplier["supplier_name"],
                $contact,
                $email,
                $phone,
                $city,
                $state,
                $supplier["active"],
                $supplierId
            );
            $stmt->execute();
            $stmt->close();
        }

        // Past shipments keep their own copied cost, so changing prices here
        // does not rewrite shipment history.
        $upsert = $conn->prepare(
            "INSERT INTO supplier_products (supplier_id, product_id, unit_cost)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE unit_cost = VALUES(unit_cost)"
        );
        $remove = $conn->prepare(
            "DELETE FROM supplier_products
             WHERE supplier_id = ? AND product_id = ? AND unit_cost IS NOT NULL"
        );

        foreach ($costs as $productId => $cost) {
            if ($cost === "") {
                $remove->bind_param("ii", $supplierId, $productId);
                $remove->execute();
                continue;
            }
            $unitCost = (float) $cost;
            $upsert->bind_param("iid", $supplierId, $productId, $unitCost);
            $upsert->execute();
        }

        $upsert->close();
        $remove->close();

        $conn->commit();

        return $supplierId;

    } catch (Throwable $error) {

        $conn->rollback();
        throw $error;
    }
}


/** Render the supplier fields and price list. */
function render_supplier_form(array $supplier, array $costs, array $products, string $submitLabel, string $cancelHref): void
{
    ?>
    <form class="stack" method="POST">
        <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

        <section class="panel">
            <div class="panel__head">
                <h2>Supplier details</h2>
            </div>

            <div class="form panel__body">

                <div class="form-row">
                    <div class="field">
                        <label for="supplier_name">Name</label>
                        <input class="input" type="text" id="supplier_name" name="supplier_name" maxlength="150" value="<?php echo e($supplier["supplier_name"]); ?>" required>
                    </div>
                    <div class="field">
                        <label for="contact_name">Contact person <span class="optional">(optional)</span></label>
                        <input class="input" type="text" id="contact_name" name="contact_name" maxlength="100" value="<?php echo e($supplier["contact_name"]); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label for="email">Email <span class="optional">(optional)</span></label>
                        <input class="input" type="email" id="email" name="email" maxlength="150" value="<?php echo e($supplier["email"]); ?>">
                    </div>
                    <div class="field">
                        <label for="phone">Phone <span class="optional">(optional)</span></label>
                        <input class="input" type="tel" id="phone" name="phone" maxlength="25" value="<?php echo e($supplier["phone"]); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label for="city">City <span class="optional">(optional)</span></label>
                        <input class="input" type="text" id="city" name="city" maxlength="100" value="<?php echo e($supplier["city"]); ?>">
                    </div>
                    <div class="field">
                        <label for="state">State <span class="optional">(optional)</span></label>
                        <input class="input" type="text" id="state" name="state" maxlength="50" value="<?php echo e($supplier["state"]); ?>">
                    </div>
                </div>

                <label class="check">
                    <input type="checkbox" name="active" value="1" <?php echo $supplier["active"] ? "checked" : ""; ?>>
                    <span>
                        Active
                        <small>Only active suppliers can be chosen for new shipments.</small>
                    </span>
                </label>

            </div>
        </section>

        <section class="panel">
            <div class="panel__head">
                <h2>Price list</h2>
                <p>Enter what this supplier charges per unit. Leave blank for products they don't sell. Existing products with an unknown cost are kept.</p>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th class="num">Retail price</th>
                            <th style="width:180px">Unit cost</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($products as $product) {
                            $pid = (int) $product["product_id"]; ?>
                            <tr>
                                <td>
                                    <label class="cell-main" for="cost-<?php echo $pid; ?>"><?php echo e($product["product_name"]); ?></label>
                                    <span class="cell-sub"><?php echo e($product["category_name"]); ?></span>
                                </td>
                                <td class="num"><?php echo money($product["price"]); ?></td>
                                <td>
                                    <input
                                        class="input"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        id="cost-<?php echo $pid; ?>"
                                        name="cost[<?php echo $pid; ?>]"
                                        value="<?php echo e($costs[$pid] ?? ""); ?>"
                                        placeholder="Doesn't sell"
                                    >
                                </td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="form-actions">
            <button class="btn" type="submit"><?php echo e($submitLabel); ?></button>
            <a class="btn btn--ghost" href="<?php echo e($cancelHref); ?>">Cancel</a>
        </div>

    </form>
    <?php
}


/** All products, for the price list. */
function load_products_for_price_list(mysqli $conn): array
{
    return $conn->query(
        "SELECT products.product_id, products.product_name, products.price, categories.category_name
         FROM products
         JOIN categories ON categories.category_id = products.category_id
         ORDER BY products.product_name"
    )->fetch_all(MYSQLI_ASSOC);
}
