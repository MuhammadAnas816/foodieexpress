<?php

if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => !empty($_SERVER["HTTPS"])
            && $_SERVER["HTTPS"] !== "off",
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

function requireLogin(): void
{
    if (empty($_SESSION["user_id"])) {
        $loginUrl = (strpos($_SERVER["REQUEST_URI"] ?? "", "/foodieexpress/") !== false)
            ? "/foodieexpress/login.php"
            : "/login.php";
        header("Location: " . $loginUrl);
        exit;
    }
}

function csrfToken(): string
{
    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] =
            bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf_token"];
}

function validCsrfToken(): bool
{
    return isset(
        $_POST["csrf_token"],
        $_SESSION["csrf_token"]
    ) && is_string($_POST["csrf_token"])
      && hash_equals(
          $_SESSION["csrf_token"],
          $_POST["csrf_token"]
      );
}

function escapeHtml(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES,
        "UTF-8"
    );
}