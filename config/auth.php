<?php

// 1. Send Security Headers
if (!headers_sent()) {
    header("X-Frame-Options: SAMEORIGIN");
    header("X-Content-Type-Options: nosniff");
    header("X-XSS-Protection: 1; mode=block");
    header("Referrer-Policy: strict-origin-when-cross-origin");
    if (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off") {
        header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
    }
}

// 2. Hardened Session Initialization
if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.use_strict_mode", "1");
    ini_set("session.use_only_cookies", "1");

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off",
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();

    // 3. Session Expiration (30 minutes of inactivity)
    $inactiveTimeout = 1800;
    if (isset($_SESSION["last_activity"]) && (time() - $_SESSION["last_activity"] > $inactiveTimeout)) {
        session_unset();
        session_destroy();
        session_start();
    }
    $_SESSION["last_activity"] = time();

    // 4. Session Hijacking Protection (User-Agent verification)
    $currentUserAgent = $_SERVER["HTTP_USER_AGENT"] ?? "unknown";
    if (isset($_SESSION["user_agent"])) {
        if ($_SESSION["user_agent"] !== $currentUserAgent) {
            session_unset();
            session_destroy();
            session_start();
            $_SESSION["user_agent"] = $currentUserAgent;
        }
    } else {
        $_SESSION["user_agent"] = $currentUserAgent;
    }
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
        $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
    }
    return $_SESSION["csrf_token"];
}

function validCsrfToken(): bool
{
    return isset($_POST["csrf_token"], $_SESSION["csrf_token"]) 
        && is_string($_POST["csrf_token"])
        && hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"]);
}

function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, "UTF-8");
}

// 5. Brute Force Protection (Rate Limiter)
function getClientIp(): string
{
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        return $_SERVER['HTTP_CF_CONNECTING_IP'];
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        return trim($ips[0]);
    }
    return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
}

function checkLoginRateLimit(): array
{
    $ip = getClientIp();
    $key = "login_attempts_" . md5($ip);
    
    $attempts = $_SESSION[$key]["count"] ?? 0;
    $lastAttempt = $_SESSION[$key]["last"] ?? 0;
    $lockoutTime = 900; // 15 minutes
    
    if ($attempts >= 5) {
        $elapsed = time() - $lastAttempt;
        if ($elapsed < $lockoutTime) {
            $remaining = ceil(($lockoutTime - $elapsed) / 60);
            return [
                "allowed" => false, 
                "message" => "Too many failed login attempts. Please wait {$remaining} minute(s) before trying again."
            ];
        } else {
            $_SESSION[$key] = ["count" => 0, "last" => time()];
        }
    }
    
    return ["allowed" => true, "message" => ""];
}

function recordFailedLoginAttempt(): void
{
    $ip = getClientIp();
    $key = "login_attempts_" . md5($ip);
    
    $count = ($_SESSION[$key]["count"] ?? 0) + 1;
    $_SESSION[$key] = [
        "count" => $count,
        "last" => time()
    ];
}

function clearFailedLoginAttempts(): void
{
    $ip = getClientIp();
    $key = "login_attempts_" . md5($ip);
    unset($_SESSION[$key]);
}
