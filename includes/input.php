<?php

/** Read a scalar form value without coercing arrays or changing its contents. */
function input_string(array $source, string $name, string $default = ""): string
{
    $value = $source[$name] ?? $default;

    if (!is_string($value)) {
        http_response_code(400);
        exit("Invalid input.");
    }

    return $value;
}

/** Reject malformed identifiers instead of silently truncating them with intval(). */
function input_id(array $source, string $name, bool $optional = false): int
{
    $value = $source[$name] ?? null;

    if ($optional && ($value === null || $value === "")) {
        return 0;
    }

    if (!is_string($value) || !preg_match('/^[1-9][0-9]*$/D', $value)
        || strlen($value) > 10 || (float) $value > 2147483647) {
        http_response_code(400);
        exit("Invalid identifier.");
    }

    return (int) $value;
}

/** Validate DECIMAL(10,2) input before binding it to a numeric SQL parameter. */
function input_price(array $source, string $name): string
{
    $value = input_string($source, $name);

    if (!preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/D', $value)) {
        http_response_code(400);
        exit("Invalid price.");
    }

    return $value;
}
