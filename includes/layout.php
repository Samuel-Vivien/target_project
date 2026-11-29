<?php

/**
 * Shared page shell and small view helpers for every screen.
 *
 * Include after config/database.php, then call render_header() before the
 * page body and render_footer() after it.
 */


// The stores are in Louisiana; XAMPP's PHP defaults to Europe/Berlin.
date_default_timezone_set("America/Chicago");


/** Escape any value for HTML output (NULL becomes an empty string). */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ""), ENT_QUOTES, "UTF-8");
}


/** Format a number as dollars and cents. */
function money($value): string
{
    if ($value === null) {
        return "Not set";
    }

    return "$" . number_format((float) $value, 2);
}


/** Format a DATE or DATETIME column for display, e.g. "Nov 20, 2026". */
function nice_date($value, bool $withTime = false): string
{
    if (empty($value)) {
        return "";
    }

    $time = strtotime($value);

    return $withTime
        ? date("M j, Y g:i a", $time)
        : date("M j, Y", $time);
}


/**
 * Stock bands used across the app: 0 is out, up to 5 is low,
 * 6-15 is medium, and above 15 is in stock.
 *
 * @return array{0:string,1:string} [css key, label]
 */
function stock_band(int $quantity): array
{
    if ($quantity <= 0) {
        return ["out", "Out of stock"];
    }

    if ($quantity <= 5) {
        return ["low", "Low stock"];
    }

    if ($quantity <= 15) {
        return ["medium", "Medium stock"];
    }

    return ["ok", "In stock"];
}


/**
 * Render the stock gauge: a bar on a 0-40 scale with ticks at the
 * low (5) and medium (15) thresholds.
 */
function stock_gauge(int $quantity): string
{
    [$band, $label] = stock_band($quantity);

    $fill = max(0, min(100, $quantity / 40 * 100));

    return '<span class="gauge gauge--' . $band . '" role="img" aria-label="'
        . e($quantity . " units, " . strtolower($label)) . '">'
        . '<span class="gauge__fill" style="width:' . round($fill, 1) . '%"></span>'
        . '</span>';
}


/** Status pill for a stock band. */
function stock_pill(int $quantity): string
{
    [$band, $label] = stock_band($quantity);

    return '<span class="pill pill--' . $band . '">' . e($label) . '</span>';
}


/**
 * Run a prepared statement and report success as a boolean.
 *
 * PHP 8.1+ makes mysqli throw on errors such as duplicate keys; catching
 * the exception here lets pages show their friendly message instead of a 500.
 */
function try_execute(mysqli_stmt $stmt): bool
{
    try {
        return $stmt->execute();
    } catch (mysqli_sql_exception $error) {
        return false;
    }
}


/** Web path to the app root (e.g. "/DBMSTargetclone/"), so links work from any folder. */
function app_url(string $path = ""): string
{
    static $root = null;

    if ($root === null) {
        $docRoot = realpath($_SERVER["DOCUMENT_ROOT"] ?? "") ?: "";
        $appDir = realpath(__DIR__ . "/..") ?: "";

        $relative = ($docRoot !== "" && str_starts_with($appDir, $docRoot))
            ? substr($appDir, strlen($docRoot))
            : "";

        $root = rtrim(str_replace("\\", "/", $relative), "/") . "/";
    }

    return $root . ltrim($path, "/");
}


/**
 * URL for a static file with its modification time appended, so browsers
 * fetch the new copy after every change instead of reusing a cached one.
 */
function asset_url(string $path): string
{
    $file = __DIR__ . "/../" . ltrim($path, "/");
    $version = is_file($file) ? filemtime($file) : 0;

    return app_url($path) . "?v=" . $version;
}


/** Render a success or error banner when there is a message. */
function render_flash(string $message, bool $ok): void
{
    if ($message === "") {
        return;
    }

    $kind = $ok ? "success" : "error";
    $role = $ok ? "status" : "alert";

    echo '<div class="flash flash--' . $kind . '" role="' . $role . '">' . e($message) . '</div>';
}


/**
 * Print the document head, sidebar, and open the main column.
 *
 * @param string $title  Page title shown in the tab.
 * @param string $active Key of the sidebar item to highlight.
 */
function render_header(string $title, string $active = "", bool $guest = false): void
{
    global $user;
    $groups = [
        "Overview" => [
            "dashboard" => ["Dashboard", "index.php"],
        ],
        "Stock" => [
            "inventory" => ["Inventory", "inventory/view.php"],
            "products"  => ["Products", "products/view.php"],
        ],
        "Inbound" => [
            "shipments" => ["Shipments", "shipments/view.php"],
            "suppliers" => ["Suppliers", "suppliers/view.php"],
        ],
        "Sales" => [
            "orders"    => ["Orders", "customer_orders/view.php"],
            "customers" => ["Customers", "customers/view.php"],
        ],
        "Locations" => [
            "stores" => ["Stores", "stores/view.php"],
        ],
        "Reports" => [
            "report-sales"      => ["Sales", "reports/sales.php"],
            "report-inventory"  => ["Inventory health", "reports/inventory.php"],
            "report-purchasing" => ["Suppliers & margins", "reports/purchasing.php"],
        ],
    ];

    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo e($title); ?> | Backroom</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@62..125,100..900&display=swap">
    <link rel="stylesheet" href="<?php echo e(asset_url("css/style.css")); ?>">
</head>
<body>

<a class="skip-link" href="#main">Skip to content</a>

<div class="shell<?php echo $guest ? ' shell--guest' : ''; ?>">

    <?php if (!$guest) { ?>
    <aside class="sidebar">

        <a class="brand" href="<?php echo e(app_url("index.php")); ?>">
            <span class="brand__tape" aria-hidden="true"></span>
            <span class="brand__name">Backroom</span>
            <span class="brand__sub">Store operations</span>
        </a>

        <nav class="nav" aria-label="Main">
            <?php foreach ($groups as $groupName => $items) { ?>
                <div class="nav__group">
                    <span class="nav__heading"><?php echo e($groupName); ?></span>
                    <?php foreach ($items as $key => [$label, $href]) { ?>
                        <a
                            class="nav__link<?php echo $key === $active ? " is-active" : ""; ?>"
                            href="<?php echo e(app_url($href)); ?>"
                            <?php echo $key === $active ? 'aria-current="page"' : ""; ?>
                        ><?php echo e($label); ?></a>
                    <?php } ?>
                </div>
            <?php } ?>
        </nav>

        <div class="account">
            <strong><?php echo e($user["username"]); ?></strong>
            <span><?php echo ["store_manager" => "Store manager", "division_manager" => "Division manager", "admin" => "Admin (all stores)"][$user["role"]] ?? ""; ?></span>
            <form method="POST" action="<?php echo e(app_url("auth/logout.php")); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <button class="btn btn--ghost btn--small" type="submit">Sign out</button>
            </form>
        </div>

    </aside>
    <?php } ?>

    <main class="main" id="main">
<?php
}


/** Close the main column and document. */
function render_footer(): void
{
    ?>
    </main>

</div>

</body>
</html>
<?php
}
