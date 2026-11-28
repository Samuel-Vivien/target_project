<?php

require_once "auth.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    $stmt = $conn->prepare(
        "SELECT
            user_id,
            password_hash
         FROM users
         WHERE username = ?
         AND active = 1"
    );

    $stmt->bind_param(
        "s",
        $username
    );

    $stmt->execute();

    $user = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (
        $user
        && password_verify(
            $password,
            $user["password_hash"]
        )
    ) {

        session_regenerate_id(true);

        $_SESSION = [
            "user_id" => $user["user_id"]
        ];

        header("Location: ../index.php");
        exit;

    } else {

        $message = "Invalid username or password.";
    }
}

?>

<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8">
    <title>Target Manager Login</title>
</head>

<body>

<h1>Target Management System</h1>
<h2>Manager Login</h2>

<?php if ($message !== "") { ?>

    <p>
        <?= htmlspecialchars($message) ?>
    </p>

<?php } ?>

<form method="POST">

    <input
        type="hidden"
        name="csrf_token"
        value="<?= htmlspecialchars(csrf_token()) ?>"
    >

    <label>Username:</label>
    <br>

    <input
        type="text"
        name="username"
        autocomplete="username"
        required
    >

    <br><br>

    <label>Password:</label>
    <br>

    <input
        type="password"
        name="password"
        autocomplete="current-password"
        required
    >

    <br><br>

    <button type="submit">
        Login
    </button>

</form>

</body>
</html>