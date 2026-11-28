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

    return "$column IN (SELECT store_id FROM stores WHERE store_id = "
        . (int) $allowedStore . " OR district_id = " . (int) $allowedDistrict . ")";
}
