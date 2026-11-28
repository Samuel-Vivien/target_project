<?php

/**
 * Display the customer form and insert a customer on POST.
 *
 * First name, last name, and email are required; phone is optional.
 */

require_once "../includes/bootstrap.php";
require_once "../includes/layout.php";

$message = "";
$ok = false;

$firstName = "";
$lastName = "";
$email = "";
$phone = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $firstName = trim(input_string($_POST, "first_name"));
    $lastName = trim(input_string($_POST, "last_name"));
    $email = trim(input_string($_POST, "email"));
    $phone = trim(input_string($_POST, "phone"));

    // Validate required fields and email format before attempting the insert.
    if (
        empty($firstName) ||
        empty($lastName) ||
        empty($email)
    ) {

        $message = "Enter a first name, last name, and email.";

    } elseif (mb_strlen($firstName) > 75 || mb_strlen($lastName) > 75
        || mb_strlen($email) > 150 || mb_strlen($phone) > 25) {
        $message = "Use names up to 75 characters, an email up to 150, and a phone up to 25.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $message = "Enter an email in the form name@example.com.";

    } else {

        // Bind submitted values separately from the SQL statement.
        $stmt = $conn->prepare(
            "INSERT INTO customers
            (first_name, last_name, email, phone)
            VALUES (?, ?, ?, ?)"
        );

        $stmt->bind_param(
            "ssss",
            $firstName,
            $lastName,
            $email,
            $phone
        );

        if (try_execute($stmt)) {

            $ok = true;
            $message = "Added " . $firstName . " " . $lastName . ".";

            // Clear the form for the next customer.
            $firstName = "";
            $lastName = "";
            $email = "";
            $phone = "";

        } else {

            $message = "A customer with this email already exists. Use a different email.";

        }

        $stmt->close();
    }
}


render_header("Add customer", "customers");

?>

<header class="page-head">
    <div>
        <a class="crumb" href="view.php">Customers</a>
        <h1>Add customer</h1>
    </div>
</header>

<?php render_flash($message, $ok); ?>

<div class="form-layout form-layout--single">

    <section class="panel">
        <form class="form panel__body" method="POST">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">

            <div class="form-row">
                <div class="field">
                    <label for="first_name">First name</label>
                    <input class="input" type="text" id="first_name" name="first_name" maxlength="75" autocomplete="given-name" value="<?php echo e($firstName); ?>" required>
                </div>

                <div class="field">
                    <label for="last_name">Last name</label>
                    <input class="input" type="text" id="last_name" name="last_name" maxlength="75" autocomplete="family-name" value="<?php echo e($lastName); ?>" required>
                </div>
            </div>

            <div class="form-row">
                <div class="field">
                    <label for="email">Email</label>
                    <input class="input" type="email" id="email" name="email" maxlength="150" autocomplete="email" value="<?php echo e($email); ?>" required>
                    <span class="field__hint">Each customer needs their own email.</span>
                </div>

                <div class="field">
                    <label for="phone">Phone <span class="optional">(optional)</span></label>
                    <input class="input" type="tel" id="phone" name="phone" maxlength="25" autocomplete="tel" value="<?php echo e($phone); ?>">
                </div>
            </div>

            <div class="form-actions">
                <button class="btn" type="submit">Add customer</button>
                <a class="btn btn--ghost" href="view.php">Cancel</a>
            </div>

        </form>
    </section>

</div>

<?php render_footer(); ?>
