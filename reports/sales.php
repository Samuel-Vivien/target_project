<?php

/**
 * Sales report: revenue by store and by category, best-selling products,
 * and top customers for a date range (GET from / to, YYYY-MM-DD).
 *
 * Revenue is calculated from order_items (quantity x unit price at the
 * time of sale), so it matches the line items exactly.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";
require_once "../includes/charts.php";


// Default range: from the first order to today.
$bounds = $conn->query("SELECT DATE(MIN(order_date)) AS first_day FROM orders WHERE " . store_scope_sql("orders.store_id") . "")->fetch_assoc();

$defaultFrom = $bounds["first_day"] ?? date("Y-m-d");
$defaultTo = date("Y-m-d");


/** Accept only a real YYYY-MM-DD date, otherwise fall back to the default. */
function valid_date(?string $value, string $fallback): string
{
    $date = DateTime::createFromFormat("!Y-m-d", (string) $value);

    return ($date && $date->format("Y-m-d") === $value) ? $value : $fallback;
}

$from = valid_date(input_string($_GET, "from"), $defaultFrom);
$to = valid_date(input_string($_GET, "to"), $defaultTo);

if ($from > $to) {
    [$from, $to] = [$to, $from];
}

// Compare against the start of the day after "to" so the whole last day counts.
$toExclusive = date("Y-m-d", strtotime($to . " +1 day"));


// Totals for the period.
$stmt = $conn->prepare(
    "SELECT
        COUNT(DISTINCT orders.order_id) AS order_count,
        COALESCE(SUM(order_items.quantity * order_items.unit_price), 0) AS revenue,
        COALESCE(SUM(order_items.quantity), 0) AS units
     FROM orders
     JOIN order_items ON order_items.order_id = orders.order_id
     WHERE orders.order_date >= ? AND orders.order_date < ? AND " . store_scope_sql("orders.store_id") . ""
);
$stmt->bind_param("ss", $from, $toExclusive);
$stmt->execute();
$totals = $stmt->get_result()->fetch_assoc();
$stmt->close();

$averageOrder = $totals["order_count"] > 0 ? $totals["revenue"] / $totals["order_count"] : 0;


// Revenue by store. Every store appears, including ones with no sales.
$stmt = $conn->prepare(
    "SELECT
        stores.store_name AS label,
        COALESCE(SUM(order_items.quantity * order_items.unit_price), 0) AS value,
        COUNT(DISTINCT orders.order_id) AS order_count
     FROM stores
     LEFT JOIN orders
        ON orders.store_id = stores.store_id
       AND orders.order_date >= ? AND orders.order_date < ?
     LEFT JOIN order_items
        ON order_items.order_id = orders.order_id
     WHERE " . store_scope_sql() . "
     GROUP BY stores.store_id, stores.store_name
     ORDER BY value DESC, stores.store_name"
);
$stmt->bind_param("ss", $from, $toExclusive);
$stmt->execute();
$byStore = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $count = (int) $row["order_count"];
    $byStore[] = [
        "label" => $row["label"],
        "value" => $row["value"],
        "note" => $count . ($count === 1 ? " order" : " orders"),
    ];
}
$stmt->close();


// Revenue by product category. Every category appears.
$stmt = $conn->prepare(
    "SELECT
        categories.category_name AS label,
        COALESCE(SUM(sold.quantity * sold.unit_price), 0) AS value,
        COALESCE(SUM(sold.quantity), 0) AS units
     FROM categories
     LEFT JOIN products
        ON products.category_id = categories.category_id
     LEFT JOIN (
        SELECT order_items.product_id, order_items.quantity, order_items.unit_price
        FROM order_items
        JOIN orders ON orders.order_id = order_items.order_id
        WHERE orders.order_date >= ? AND orders.order_date < ? AND " . store_scope_sql("orders.store_id") . "
     ) AS sold
        ON sold.product_id = products.product_id
     GROUP BY categories.category_id, categories.category_name
     ORDER BY value DESC, categories.category_name"
);
$stmt->bind_param("ss", $from, $toExclusive);
$stmt->execute();
$byCategory = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $units = (int) $row["units"];
    $byCategory[] = [
        "label" => $row["label"],
        "value" => $row["value"],
        "note" => $units . ($units === 1 ? " unit" : " units"),
    ];
}
$stmt->close();


// Best-selling products by units sold.
$stmt = $conn->prepare(
    "SELECT
        products.product_name AS label,
        SUM(order_items.quantity) AS value,
        SUM(order_items.quantity * order_items.unit_price) AS revenue
     FROM order_items
     JOIN orders ON orders.order_id = order_items.order_id
     JOIN products ON products.product_id = order_items.product_id
     WHERE orders.order_date >= ? AND orders.order_date < ? AND " . store_scope_sql("orders.store_id") . "
     GROUP BY products.product_id, products.product_name
     ORDER BY value DESC, revenue DESC
     LIMIT 8"
);
$stmt->bind_param("ss", $from, $toExclusive);
$stmt->execute();
$topProducts = [];
foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
    $topProducts[] = [
        "label" => $row["label"],
        "value" => $row["value"],
        "note" => money($row["revenue"]) . " revenue",
    ];
}
$stmt->close();


// Top customers by spend.
$stmt = $conn->prepare(
    "SELECT
        customers.first_name,
        customers.last_name,
        customers.email,
        COUNT(DISTINCT orders.order_id) AS order_count,
        SUM(order_items.quantity * order_items.unit_price) AS spend,
        MAX(orders.order_date) AS last_order
     FROM customers
     JOIN orders ON orders.customer_id = customers.customer_id
     JOIN order_items ON order_items.order_id = orders.order_id
     WHERE orders.order_date >= ? AND orders.order_date < ? AND " . store_scope_sql("orders.store_id") . "
     GROUP BY customers.customer_id, customers.first_name, customers.last_name, customers.email
     ORDER BY spend DESC
     LIMIT 10"
);
$stmt->bind_param("ss", $from, $toExclusive);
$stmt->execute();
$topCustomers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();


$unitsFormat = fn ($v) => number_format($v) . ($v == 1 ? " unit" : " units");

render_header("Sales report", "report-sales");

?>

<header class="page-head">
    <div>
        <h1>Sales report</h1>
        <p class="page-head__sub"><?php echo e(nice_date($from)); ?> to <?php echo e(nice_date($to)); ?></p>
        <ul class="facts">
            <li><strong><?php echo money($totals["revenue"]); ?></strong> revenue</li>
            <li><strong><?php echo (int) $totals["order_count"]; ?></strong> orders</li>
            <li><strong><?php echo number_format($totals["units"]); ?></strong> units sold</li>
            <li><strong><?php echo money($averageOrder); ?></strong> average order</li>
        </ul>
    </div>
</header>

<form class="panel filters" method="GET" style="margin-bottom:22px">
    <div class="field">
        <label for="from">From</label>
        <input class="input" type="date" id="from" name="from" value="<?php echo e($from); ?>">
    </div>
    <div class="field">
        <label for="to">To</label>
        <input class="input" type="date" id="to" name="to" value="<?php echo e($to); ?>">
    </div>
    <button class="btn btn--ghost" type="submit">Update report</button>
    <a class="link-action" href="sales.php">All time</a>
</form>

<div class="stack">

    <div class="grid-2">
        <?php echo bar_chart("Revenue by store", $byStore, "money", "Revenue"); ?>
        <?php echo bar_chart("Revenue by category", $byCategory, "money", "Revenue"); ?>
    </div>

    <?php echo bar_chart("Best-selling products", $topProducts, $unitsFormat, "Units sold", "By units sold, top 8"); ?>

    <section class="panel">
        <div class="panel__head">
            <h2>Top customers</h2>
            <p>By spend in this period</p>
        </div>

        <?php if (!$topCustomers) { ?>
            <p class="empty">No orders in this period.</p>
        <?php } else { ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th class="num">Orders</th>
                            <th>Last order</th>
                            <th class="num">Spend</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($topCustomers as $row) { ?>
                            <tr>
                                <td>
                                    <span class="cell-main"><?php echo e($row["first_name"] . " " . $row["last_name"]); ?></span>
                                    <span class="cell-sub"><?php echo e($row["email"]); ?></span>
                                </td>
                                <td class="num"><?php echo (int) $row["order_count"]; ?></td>
                                <td><?php echo e(nice_date($row["last_order"])); ?></td>
                                <td class="num cell-main"><?php echo money($row["spend"]); ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </section>

</div>

<?php echo chart_script(); ?>

<?php render_footer(); ?>
