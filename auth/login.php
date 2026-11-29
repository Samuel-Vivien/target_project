<?php

require_once "auth.php";

$message = "";

// Own variable: config/database.php defines $username for the DB connection.
$loginName = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verify_csrf();

    $loginName = trim(input_string($_POST, "username"));
    $password = input_string($_POST, "password");

    $stmt = $conn->prepare(
        "SELECT
            user_id,
            password_hash, role, store_id, district_id
         FROM users
         WHERE username = ?
         AND active = 1"
    );

    $stmt->bind_param(
        "s",
        $loginName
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

        manager_scope($user);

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

render_header("Manager login", "", true);

?>

<section class="login-card panel">
    <div class="panel__body">
        <div class="login-brand">
            <span class="brand__tape" aria-hidden="true"></span>
            <strong>Backroom</strong>
        </div>
        <header class="page-head">
            <div>
                <h1>Manager login</h1>
                <p class="page-head__sub">Sign in to manage stock, shipments, and sales for your assigned stores.</p>
            </div>
        </header>
        <?php render_flash($message, false); ?>
        <form class="form" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <div class="field">
                <label for="username">Username</label>
                <input class="input" type="text" id="username" name="username" maxlength="100" autocomplete="username" placeholder="Username" value="<?php echo e($loginName); ?>" required autofocus>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input class="input" type="password" id="password" name="password" autocomplete="current-password" required>
            </div>
            <div class="form-actions">
                <button class="btn" type="submit">Sign in</button>
            </div>
        </form>
    </div>
</section>

<?php render_footer(); ?>
