<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (!validCsrfToken()) {
        http_response_code(403);
        exit("Invalid request. Refresh and try again.");
    }

    $name = trim($_POST["name"] ?? "");
    $email = strtolower(
        trim($_POST["email"] ?? "")
    );
    $phone = trim($_POST["phone"] ?? "");
    $password = $_POST["password"] ?? "";
    $confirm = $_POST["confirm_password"] ?? "";

    if (
        strlen($name) < 2 ||
        strlen($name) > 120
    ) {
        $error = "Enter a valid full name.";
    } elseif (
        !filter_var($email, FILTER_VALIDATE_EMAIL) ||
        strlen($email) > 190
    ) {
        $error = "Enter a valid email.";
    } elseif (
        strlen($phone) > 25
    ) {
        $error = "Phone number is too long.";
    } elseif (
        strlen($password) < 12 ||
        strlen($password) > 72
    ) {
        $error = "Password must be 12 to 72 characters.";
    } elseif ($password !== $confirm) {
        $error = "Passwords do not match.";
    } else {
        $hash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO users
                (full_name, email, password_hash, phone, role)
                VALUES (?, ?, ?, ?, 'customer')"
            );

            $stmt->execute([
                $name,
                $email,
                $hash,
                $phone ?: null
            ]);

            header("Location: login.php?registered=1");
            exit;

        } catch (PDOException $e) {
            if ($e->getCode() === "23000") {
                $error = "Email is already registered.";
            } else {
                error_log($e->getMessage());
                $error = "Registration failed. Try again.";
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>Register | FoodieExpress</title>
<link rel="stylesheet"
      href="assets/css/style.css">
<style>
body {
    background: #fff8f4;
    font-family: Arial, sans-serif;
}
.auth-box {
    max-width: 430px;
    margin: 65px auto;
    background: white;
    padding: 35px;
    border-radius: 16px;
    box-shadow: 0 8px 25px #00000012;
}
.auth-box h1 {
    text-align: center;
}
.auth-box input {
    width: 100%;
    box-sizing: border-box;
    padding: 13px;
    margin: 9px 0;
    border: 1px solid #ddd;
    border-radius: 8px;
}
.auth-box button {
    width: 100%;
    background: #ff641c;
    color: white;
    border: none;
    padding: 14px;
    border-radius: 8px;
    cursor: pointer;
    margin-top: 12px;
}
.error { color: #c62828; }
</style>
</head>
<body>

<div class="auth-box">
<h1>🍔 Create Account</h1>
<p>Join FoodieExpress today!</p>

<?php if ($error): ?>
<p class="error"><?= escapeHtml($error) ?></p>
<?php endif; ?>

<form method="POST">
    <input type="hidden" name="csrf_token"
           value="<?= escapeHtml(csrfToken()) ?>">

    <input type="text" name="name"
           placeholder="Full Name"
           maxlength="120" required>

    <input type="email" name="email"
           placeholder="Email Address"
           maxlength="190" required>

    <input type="tel" name="phone"
           placeholder="Phone Number"
           maxlength="25">

    <input type="password" name="password"
           placeholder="Password (12+ characters)"
           minlength="12" required>

    <input type="password"
           name="confirm_password"
           placeholder="Confirm Password"
           required>

    <button type="submit">
        Create Account
    </button>
</form>

<p>Already registered?
<a href="login.php">Login here</a></p>
</div>

</body>
</html>