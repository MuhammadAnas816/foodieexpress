<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $rateLimit = checkLoginRateLimit();
    if (!$rateLimit["allowed"]) {
        $error = $rateLimit["message"];
    } elseif (!validCsrfToken()) {
        http_response_code(403);
        exit("Invalid request.");
    } else {

        $email = strtolower(
            trim($_POST["email"] ?? "")
        );
        $password = $_POST["password"] ?? "";

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 190 ||
            !is_string($password)
        ) {
            recordFailedLoginAttempt();
            $error = "Invalid email or password.";
        } else {

            $stmt = $pdo->prepare(
                "SELECT id, full_name, password_hash, role
                 FROM users
                 WHERE email = ?
                 LIMIT 1"
            );

            $stmt->execute([$email]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if (
                $user &&
                password_verify(
                    $password,
                    $user["password_hash"]
                )
            ) {
                clearFailedLoginAttempts();
                session_regenerate_id(true);

                $_SESSION["user_id"] = (int)$user["id"];
                $_SESSION["user_name"] = $user["full_name"];
                $_SESSION["role"] = $user["role"];

                if ($user["role"] === "admin") {
                    header("Location: admin/index.php");
                    exit;
                } elseif ($user["role"] === "owner") {
                    header("Location: owner/index.php");
                    exit;
                }

                header("Location: dashboard.php");
                exit;
            }

            recordFailedLoginAttempt();
            $error = "Invalid email or password.";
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
<title>Login | FoodieExpress</title>
<link rel="stylesheet"
      href="assets/css/style.css">
<style>
body {
    background: #fff8f4;
    font-family: Arial, sans-serif;
}
.auth-box {
    max-width: 420px;
    margin: 90px auto;
    padding: 35px;
    background: white;
    border-radius: 16px;
    box-shadow: 0 8px 25px #00000012;
}
.auth-box input {
    width: 100%;
    box-sizing: border-box;
    padding: 14px;
    margin: 10px 0;
    border: 1px solid #ddd;
    border-radius: 8px;
}
.auth-box button {
    width: 100%;
    padding: 14px;
    background: #ff641c;
    color: white;
    border: none;
    border-radius: 8px;
    cursor: pointer;
}
.error { color: #c62828; }
.success { color: green; }
</style>
</head>
<body>

<div class="auth-box">
<h1>🍔 Welcome Back</h1>
<p>Login to FoodieExpress</p>

<?php if (isset($_GET["registered"])): ?>
<p class="success">
Registration successful. Please log in.
</p>
<?php endif; ?>

<?php if ($error): ?>
<p class="error"><?= escapeHtml($error) ?></p>
<?php endif; ?>

<form method="POST">
    <input type="hidden" name="csrf_token"
           value="<?= escapeHtml(csrfToken()) ?>">

    <input type="email" name="email"
           placeholder="Email Address" required>

    <input type="password" name="password"
           placeholder="Password" required>

    <button type="submit">Login</button>
</form>

<p>Don't have an account?
<a href="register.php">Register</a></p>
</div>

</body>
</html>
