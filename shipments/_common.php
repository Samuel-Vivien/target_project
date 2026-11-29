<?php

/**
 * Shared authentication, validation, database, and page helpers for shipments.
 */

require_once __DIR__ . '/../auth/auth.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$user = require_login();

[$allowedStore, $allowedDistrict, $allowAll] = manager_scope($user);

// Fail closed if an assignment is missing or invalid.
if (($user['role'] === 'store_manager' && ($allowedStore <= 0 || $allowedDistrict !== 0)) ||
    ($user['role'] === 'division_manager' && ($allowedDistrict <= 0 || $allowedStore !== 0)) ||
    ($user['role'] === 'admin' && ($allowAll !== 1 || $allowedStore !== 0 || $allowedDistrict !== 0)) ||
    ($user['role'] !== 'admin' && $allowAll !== 0) ||
    !in_array($user['role'], ['store_manager', 'division_manager', 'admin'], true)) {

    http_response_code(403);

    exit('Invalid manager assignment.');

}

function sh_h($value): string {

    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

}

function sh_int($value, int $min = 1) {

    if (!is_string($value) && !is_int($value)) {

        return false;

    }

    return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => 2147483647]]);

}

function sh_id(string $name): int {

    $id = sh_int($_GET[$name] ?? null);

    if ($id === false) {

        http_response_code(400);

        exit('Invalid shipment ID.');

    }

    return $id;

}

function sh_query(string $sql, string $types = '', ...$params): mysqli_stmt {

    global $conn;

    $stmt = $conn->prepare($sql);

    if ($types !== '') {

        $stmt->bind_param($types, ...$params);

    }

    $stmt->execute();

    return $stmt;

}

function sh_rows(string $sql, string $types = '', ...$params): array {

    $stmt = sh_query($sql, $types, ...$params);

    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    return $rows;

}

function sh_find(int $id, bool $lock = false): ?array {

    global $allowedStore, $allowedDistrict, $allowAll;

    // Scope is checked in SQL, before returning any shipment information.
    $sql = "SELECT h.*, CASE WHEN h.received_date IS NULL THEN 'Planned' ELSE 'Received' END AS status, su.supplier_name, s.store_name
            FROM shipments h JOIN stores s ON h.store_id = s.store_id
            JOIN suppliers su ON h.supplier_id = su.supplier_id
            WHERE h.shipment_id = ? AND (? = 1 OR s.store_id = ? OR s.district_id = ?)";

    if ($lock) {

        $sql .= ' FOR UPDATE';

    }

    $rows = sh_rows($sql, 'iiii', $id, $allowAll, $allowedStore, $allowedDistrict);

    return $rows[0] ?? null;

}

function sh_require(int $id): array {

    $shipment = sh_find($id);

    if (!$shipment) {

        http_response_code(404);

        exit('Shipment not found or access denied.');

    }

    return $shipment;

}

function sh_items(int $id, bool $lock = false): array {

    // Call only after checking access to the parent shipment.
    $sql = 'SELECT si.*, p.product_name FROM shipment_items si
            JOIN products p ON si.product_id = p.product_id
            WHERE si.shipment_id = ? ORDER BY si.product_id';

    if ($lock) {

        $sql .= ' FOR UPDATE';

    }

    return sh_rows($sql, 'i', $id);

}

function sh_can_add(array $h): bool {

    return $h['received_date'] === null;

}

function sh_can_receive(array $h): bool {

    return $h['received_date'] === null;

}

function sh_money($value): string {

    return $value === null ? 'Not set' : '$' . number_format((float)$value, 2);

}

function sh_token(): void {

    echo '<input type="hidden" name="csrf_token" value="' . sh_h(csrf_token()) . '">';

}

function sh_redirect(int $id): void {

    header('Location: details.php?id=' . $id, true, 303);

    exit;

}

function sh_error(Throwable $e): string {

    if ($e instanceof DomainException) {

        return $e->getMessage();

    }

    error_log('Shipment module: ' . $e->getMessage());

    return 'Database operation failed. No changes were saved. Check the server error log.';

}

/** Status pill derived from received_date, matching the rest of the app. */
function sh_status_pill(array $h): string {

    $received = $h['received_date'] !== null;

    return '<span class="pill pill--' . ($received ? 'received' : 'planned') . '">'
        . ($received ? 'Received' : 'Planned') . '</span>';

}

/**
 * Page header for shipment pages. $actions is trusted markup built by the
 * caller (links with escaped values only).
 */
function sh_header(string $title, string $sub = '', string $actions = '', bool $crumb = true): void {

    render_header($title, "shipments");
    ?>
    <header class="page-head">
        <div>
            <?php if ($crumb): ?><a class="crumb" href="view.php">Shipments</a><?php endif; ?>
            <h1><?= sh_h($title) ?></h1>
            <?php if ($sub !== ''): ?><p class="page-head__sub"><?= sh_h($sub) ?></p><?php endif; ?>
        </div>
        <?php if ($actions !== ''): ?><div class="page-head__actions"><?= $actions ?></div><?php endif; ?>
    </header>
    <div class="shipment-content stack">
    <?php
}

function sh_footer(): void {

    echo '</div>';
    render_footer();
}
