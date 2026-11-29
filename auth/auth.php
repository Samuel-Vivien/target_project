<?php

require_once __DIR__ . "/../config/database.php";
require_once __DIR__ . "/../includes/layout.php";
require_once __DIR__ . "/../includes/input.php";

if (session_status() === PHP_SESSION_NONE) {

    ini_set("session.use_strict_mode", "1");

    session_set_cookie_params([
        "httponly" => true,
        "secure" => !empty($_SERVER["HTTPS"])
                    && $_SERVER["HTTPS"] !== "off",
        "samesite" => "Lax"
    ]);

    session_start();
}


/*
Check whether a user is logged in.
Retrieve their current permissions.
*/
function require_login(): array {

    global $conn;

    if (!isset($_SESSION["user_id"])) {

        header(
            "Location: " . app_url("auth/login.php")
        );

        exit;
    }

    $stmt = $conn->prepare(
        "SELECT
            user_id,
            username,
            role,
            store_id,
            district_id
         FROM users
         WHERE user_id = ?
         AND active = 1"
    );

    $stmt->bind_param(
        "i",
        $_SESSION["user_id"]
    );

    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$user) {

        $_SESSION = [];
        session_destroy();

        header(
            "Location: " . app_url("auth/login.php")
        );

        exit;
    }

    manager_scope($user);

    return $user;
}


/*
Determine the user's allowed scope as
[store_id, district_id, all_stores].
Zero represents an unused assignment; all_stores
is 1 only for an admin, who can see every store.
*/
function manager_scope(array $user): array {

    if ($user["role"] === "store_manager"
        && (int) $user["store_id"] > 0
        && $user["district_id"] === null) {

        return [
            (int) $user["store_id"],
            0,
            0
        ];
    }

    if ($user["role"] === "division_manager"
        && (int) $user["district_id"] > 0
        && $user["store_id"] === null) {

        return [
            0,
            (int) $user["district_id"],
            0
        ];
    }

    if ($user["role"] === "admin"
        && $user["store_id"] === null
        && $user["district_id"] === null) {

        return [0, 0, 1];
    }

    http_response_code(403);
    exit("Access denied.");
}


/*
Determine whether a user can access
a particular store.
*/
function require_store_access(
    array $user,
    int $storeId
): void {

    global $conn;

    [$allowedStore, $allowedDistrict, $allowAll] =
        manager_scope($user);

    $stmt = $conn->prepare(
        "SELECT store_id
         FROM stores
         WHERE store_id = ?
         AND (
             ? = 1
             OR store_id = ?
             OR district_id = ?
         )"
    );

    $stmt->bind_param(
        "iiii",
        $storeId,
        $allowAll,
        $allowedStore,
        $allowedDistrict
    );

    $stmt->execute();

    $allowed = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$allowed) {

        http_response_code(403);
        exit("Access denied to this store.");
    }
}


/*
Protect forms against CSRF.
*/
function csrf_token(): string {

    if (empty($_SESSION["csrf_token"])) {

        $_SESSION["csrf_token"] =
            bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf_token"];
}


function verify_csrf(): void {

    $submittedToken = $_POST["csrf_token"] ?? "";

    if (
        !is_string($submittedToken)
        || empty($_SESSION["csrf_token"])
        || !hash_equals(
            $_SESSION["csrf_token"],
            $submittedToken
        )
    ) {

        http_response_code(403);
        exit("Invalid security token.");
    }
}
