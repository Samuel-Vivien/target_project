<?php

/** Authenticate before a page reads data or handles a form submission. */
require_once __DIR__ . "/../auth/auth.php";

$user = require_login();
[$allowedStore, $allowedDistrict] = manager_scope($user);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    verify_csrf();
}

/** SQL predicate for a trusted store-ID column; assignments are validated integers. */
function store_scope_sql(string $column = "stores.store_id"): string
{
    global $allowedStore, $allowedDistrict;

    // Identifiers cannot be bound as parameters. Only code-owned names are allowed.
    if (!in_array($column, [
        "stores.store_id", "inventory.store_id", "orders.store_id", "shipments.store_id"
    ], true)) {
        throw new InvalidArgumentException("Unsupported store scope column.");
    }

    // Values here come from the authenticated assignment and are forced to integers.
    // All other request values must use placeholders and bind_param().
    return "$column IN (SELECT store_id FROM stores WHERE store_id = "
        . (int) $allowedStore . " OR district_id = " . (int) $allowedDistrict . ")";
}
