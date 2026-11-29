<?php

/**
 * Open the shared MySQL connection used by the application.
 *
 * Including this file makes $conn available in the caller's scope.
 */

// Connection settings for the local targetprod database (imported from target_mock_XAMPP.sql).
$host = "localhost";
$username = "root";
$password = "";
$database = getenv("TARGET_DB_NAME") ?: "targetprod";

/** @var mysqli $conn Shared connection for queries and transactions. */
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($host, $username, $password, $database);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $error) {
    error_log("Database connection failed: " . $error->getMessage());
    http_response_code(503);
    exit("Database temporarily unavailable.");
}

// Drop the credentials so pages that include this file cannot reuse or echo them.
unset($host, $username, $password, $database);

?>
