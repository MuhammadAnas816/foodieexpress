<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

$userId = (int)($_SESSION["user_id"] ?? 0);

// Fetch user and verify owner or admin role
$userStmt = $pdo->prepare("SELECT id, full_name, email, role FROM users WHERE id = ? LIMIT 1");
$userStmt->execute([$userId]);
$currentUser = $userStmt->fetch(PDO::FETCH_ASSOC);

if (!$currentUser || !in_array($currentUser["role"], ["owner", "admin"], true)) {
    http_response_code(403);
    exit("Access denied. Restaurant owners only.");
}

$userRole = $currentUser["role"];
$restaurant = null;
$restaurantId = 0;
$allRestaurants = [];

if ($userRole === "admin") {
    // Admin can view any restaurant or switch between them
    $allRestStmt = $pdo->query("SELECT id, name, is_active FROM restaurants ORDER BY name ASC");
    $allRestaurants = $allRestStmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (isset($_GET["restaurant_id"])) {
        $_SESSION["owner_active_restaurant_id"] = (int)$_GET["restaurant_id"];
    }
    
    $selectedId = (int)($_SESSION["owner_active_restaurant_id"] ?? ($allRestaurants[0]["id"] ?? 0));
    $restStmt = $pdo->prepare("SELECT * FROM restaurants WHERE id = ? LIMIT 1");
    $restStmt->execute([$selectedId]);
    $restaurant = $restStmt->fetch(PDO::FETCH_ASSOC);
    if ($restaurant) {
        $restaurantId = (int)$restaurant["id"];
    }
} else {
    // Owner role: fetch their assigned restaurant
    $restStmt = $pdo->prepare("SELECT * FROM restaurants WHERE owner_id = ? LIMIT 1");
    $restStmt->execute([$userId]);
    $restaurant = $restStmt->fetch(PDO::FETCH_ASSOC);
    if ($restaurant) {
        $restaurantId = (int)$restaurant["id"];
    }
}

if (empty($_SESSION["owner_csrf"])) {
    $_SESSION["owner_csrf"] = bin2hex(random_bytes(32));
}

function ownerEscape($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}
?>
