
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();

$userId = (int)($_SESSION["user_id"] ?? 0);

if ($userId < 1) {
    http_response_code(403);
    exit("Invalid session.");
}

function profileEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

if (empty($_SESSION["profile_csrf"])) {
    $_SESSION["profile_csrf"] =
        bin2hex(random_bytes(32));
}

$stmt = $pdo->prepare(
    "SELECT id, full_name, email, phone,
            password_hash, role, created_at
     FROM users
     WHERE id = ?"
);
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user || $user["role"] !== "customer") {
    http_response_code(403);
    exit("Customer access only.");
}

$errors = [];
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION["profile_csrf"],
            $token
        )
    ) {
        http_response_code(403);
        exit("Invalid security token.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "update_profile") {

        $name = trim(
            (string)($_POST["full_name"] ?? "")
        );

        $email = trim(
            (string)($_POST["email"] ?? "")
        );

        $phone = trim(
            (string)($_POST["phone"] ?? "")
        );

        $currentPassword = $_POST[
            "current_password"
        ] ?? "";

        if (
            $name === "" ||
            strlen($name) > 120
        ) {
            $errors[] =
                "Name must be 1–120 characters.";
        }

        if (
            !filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            ) ||
            strlen($email) > 190
        ) {
            $errors[] =
                "Enter a valid email address.";
        }

        if (strlen($phone) > 25) {
            $errors[] =
                "Phone number is too long.";
        }

        if (
            !is_string($currentPassword) ||
            !password_verify(
                $currentPassword,
                $user["password_hash"]
            )
        ) {
            $errors[] =
                "Current password is incorrect.";
        }

        if (empty($errors)) {

            $check = $pdo->prepare(
                "SELECT id FROM users
                 WHERE email = ?
                   AND id <> ?"
            );

            $check->execute([
                $email,
                $userId
            ]);

            if ($check->fetchColumn()) {
                $errors[] =
                    "This email is already registered.";
            }
        }

        if (empty($errors)) {

            try {
                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET full_name = ?,
                         email = ?,
                         phone = ?
                     WHERE id = ?"
                );

                $stmt->execute([
                    $name,
                    $email,
                    $phone !== "" ? $phone : null,
                    $userId
                ]);

                $_SESSION["user_name"] = $name;

                $success =
                    "Profile updated successfully.";

            } catch (PDOException $e) {

                if ($e->getCode() === "23000") {
                    $errors[] =
                        "This email is already registered.";
                } else {
                    error_log($e->getMessage());
                    $errors[] =
                        "Unable to update profile.";
                }
            }
        }

    } elseif ($action === "change_password") {

        $current = $_POST[
            "current_password"
        ] ?? "";

        $new = $_POST[
            "new_password"
        ] ?? "";

        $confirm = $_POST[
            "confirm_password"
        ] ?? "";

        if (
            !is_string($current) ||
            !password_verify(
                $current,
                $user["password_hash"]
            )
        ) {
            $errors[] =
                "Current password is incorrect.";
        }

        if (
            !is_string($new) ||
            strlen($new) < 8 ||
            strlen($new) > 72
        ) {
            $errors[] =
                "New password must contain 8–72 characters.";
        }

        if (
            !is_string($confirm) ||
            $new !== $confirm
        ) {
            $errors[] =
                "Passwords do not match.";
        }

        if (
            is_string($new) &&
            password_verify(
                $new,
                $user["password_hash"]
            )
        ) {
            $errors[] =
                "Choose a different password.";
        }

        if (empty($errors)) {

            $hash = password_hash(
                $new,
                PASSWORD_DEFAULT
            );

            try {
                $stmt = $pdo->prepare(
                    "UPDATE users
                     SET password_hash = ?
                     WHERE id = ?
                       AND password_hash = ?"
                );

                $stmt->execute([
                    $hash,
                    $userId,
                    $user["password_hash"]
                ]);

                if ($stmt->rowCount() !== 1) {
                    $errors[] =
                        "Password changed elsewhere. Refresh and try again.";
                } else {
                    session_regenerate_id(true);

                    $success =
                        "Password changed successfully.";
                }

            } catch (PDOException $e) {
                error_log($e->getMessage());

                $errors[] =
                    "Unable to change password.";
            }
        }

    } else {
        $errors[] = "Invalid action.";
    }

    // Refresh user details after updates.
    $stmt = $pdo->prepare(
        "SELECT id, full_name, email, phone,
                password_hash, role, created_at
         FROM users WHERE id = ?"
    );
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>My Profile | FoodieExpress</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f6f7fb;
    color: #192338;
    font-family: Arial, sans-serif;
}

.navbar {
    background: #172033;
    color: white;
    padding: 20px 6%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.logo {
    font-size: 24px;
    font-weight: bold;
    color: white;
    text-decoration: none;
}

.logo span {
    color: #ff641c;
}

.navbar a.back {
    color: white;
    text-decoration: none;
    background: #ff641c;
    padding: 11px 17px;
    border-radius: 8px;
}

.container {
    max-width: 1000px;
    margin: 35px auto;
    padding: 0 18px;
}

.heading {
    margin-bottom: 25px;
}

.heading p {
    color: #667085;
}

.profile-header {
    background: linear-gradient(
        120deg,
        #ff641c,
        #ff9c45
    );
    padding: 30px;
    color: white;
    border-radius: 16px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 20px;
}

.avatar {
    width: 75px;
    height: 75px;
    background: white;
    color: #ff641c;
    border-radius: 50%;
    display: grid;
    place-items: center;
    font-size: 30px;
    font-weight: bold;
    flex-shrink: 0;
}

.profile-header h2 {
    margin: 0 0 8px;
}

.profile-header p {
    margin: 0;
    overflow-wrap: anywhere;
}

.grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
}

.panel {
    background: white;
    border-radius: 15px;
    padding: 27px;
    box-shadow: 0 5px 20px #00000009;
}

.panel h2 {
    margin-top: 0;
}

.field {
    margin-bottom: 18px;
}

label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: bold;
}

input {
    width: 100%;
    border: 1px solid #d9dce4;
    border-radius: 9px;
    padding: 13px;
    font: inherit;
}

input:focus {
    outline: 2px solid #ffb48e;
    border-color: #ff641c;
}

.btn {
    width: 100%;
    background: #ff641c;
    color: white;
    border: 0;
    border-radius: 9px;
    padding: 14px;
    font-weight: bold;
    cursor: pointer;
}

.alert {
    padding: 15px;
    border-radius: 9px;
    margin-bottom: 18px;
}

.alert.success {
    background: #dcfce7;
    color: #166534;
}

.alert.error {
    background: #fee2e2;
    color: #991b1b;
}

.note {
    font-size: 13px;
    color: #667085;
    line-height: 1.6;
}

@media (max-width: 750px) {
    .grid {
        grid-template-columns: 1fr;
    }

    .profile-header {
        flex-direction: column;
        text-align: center;
    }
}
</style>
</head>

<body>

<header class="navbar">
    <a href="index.php" class="logo">
        🍔 Foodie<span>Express</span>
    </a>

    <a href="dashboard.php" class="back">
        ← Dashboard
    </a>
</header>

<main class="container">

    <div class="heading">
        <h1>👤 My Profile</h1>
        <p>
            Manage your personal details
            and account security.
        </p>
    </div>

    <?php if ($success): ?>
        <div class="alert success">
            <?= profileEscape($success) ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="alert error">
            <?= profileEscape($error) ?>
        </div>
    <?php endforeach; ?>

    <section class="profile-header">

        <div class="avatar">
            <?= profileEscape(
                strtoupper(
                    substr(
                        $user["full_name"],
                        0,
                        1
                    )
                )
            ) ?>
        </div>

        <div>
            <h2>
                <?= profileEscape(
                    $user["full_name"]
                ) ?>
            </h2>

            <p>
                <?= profileEscape(
                    $user["email"]
                ) ?>
            </p>
        </div>

    </section>

    <div class="grid">

        <section class="panel">

            <h2>✏️ Edit Profile</h2>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= profileEscape(
                        $_SESSION["profile_csrf"]
                    ) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="update_profile"
                >

                <div class="field">
                    <label>Full Name</label>
                    <input
                        type="text"
                        name="full_name"
                        maxlength="120"
                        required
                        value="<?= profileEscape(
                            $user["full_name"]
                        ) ?>"
                    >
                </div>

                <div class="field">
                    <label>Email Address</label>
                    <input
                        type="email"
                        name="email"
                        maxlength="190"
                        required
                        value="<?= profileEscape(
                            $user["email"]
                        ) ?>"
                    >
                </div>

                <div class="field">
                    <label>Phone Number</label>
                    <input
                        type="tel"
                        name="phone"
                        maxlength="25"
                        value="<?= profileEscape(
                            $user["phone"]
                        ) ?>"
                    >
                </div>

                <div class="field">
                    <label>Current Password</label>
                    <input
                        type="password"
                        name="current_password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <button type="submit" class="btn">
                    Save Profile Changes
                </button>

            </form>

        </section>

        <section class="panel">

            <h2>🔐 Change Password</h2>

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= profileEscape(
                        $_SESSION["profile_csrf"]
                    ) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="change_password"
                >

                <div class="field">
                    <label>Current Password</label>
                    <input
                        type="password"
                        name="current_password"
                        autocomplete="current-password"
                        required
                    >
                </div>

                <div class="field">
                    <label>New Password</label>
                    <input
                        type="password"
                        name="new_password"
                        minlength="8"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <div class="field">
                    <label>Confirm New Password</label>
                    <input
                        type="password"
                        name="confirm_password"
                        minlength="8"
                        maxlength="72"
                        autocomplete="new-password"
                        required
                    >
                </div>

                <button type="submit" class="btn">
                    Update Password
                </button>

                <p class="note">
                    Use a unique password with
                    at least eight characters.
                </p>

            </form>

        </section>

    </div>

</main>

</body>
</html>
