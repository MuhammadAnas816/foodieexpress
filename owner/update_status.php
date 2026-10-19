<?php
require_once __DIR__ . "/auth_owner.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

if (!$restaurant) {
    http_response_code(403);
    exit("No restaurant assigned.");
}

// Verify CSRF token
$expectedToken = $_SESSION["owner_csrf"] ?? "";
$submittedToken = $_POST["csrf_token"] ?? "";

if (
    !is_string($submittedToken) ||
    !is_string($expectedToken) ||
    $expectedToken === "" ||
    !hash_equals($expectedToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid security token. Please refresh the page.");
}

$orderId = filter_input(INPUT_POST, "order_id", FILTER_VALIDATE_INT);
$newStatus = $_POST["status"] ?? "";
$displayedStatus = $_POST["current_status"] ?? "";

$transitions = [
    "pending" => ["confirmed", "preparing", "cancelled"],
    "confirmed" => ["preparing", "cancelled"],
    "preparing" => ["out_for_delivery", "cancelled"],
    "out_for_delivery" => ["delivered"],
    "delivered" => [],
    "cancelled" => []
];

if (
    !$orderId ||
    !is_string($newStatus) ||
    !is_string($displayedStatus) ||
    !array_key_exists($newStatus, $transitions) ||
    !array_key_exists($displayedStatus, $transitions)
) {
    http_response_code(400);
    exit("Invalid order update request.");
}

try {
    $pdo->beginTransaction();

    // Lock the order and strictly verify it belongs to this owner's restaurant!
    $stmt = $pdo->prepare("
        SELECT status, restaurant_id 
        FROM orders 
        WHERE id = ? 
        FOR UPDATE
    ");
    $stmt->execute([$orderId]);
    $orderData = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$orderData) {
        $pdo->rollBack();
        http_response_code(404);
        exit("Order not found.");
    }

    if ((int)$orderData["restaurant_id"] !== $restaurantId) {
        $pdo->rollBack();
        http_response_code(403);
        exit("Access denied: This order does not belong to your restaurant.");
    }

    $currentStatus = $orderData["status"];

    // Validate that the new status is an allowed transition
    if (!in_array($newStatus, $transitions[$currentStatus] ?? [], true)) {
        $pdo->rollBack();
        http_response_code(400);
        exit("Status transition from '$currentStatus' to '$newStatus' is not permitted.");
    }

    // Update order status
    $updateStmt = $pdo->prepare("UPDATE orders SET status = ? WHERE id = ?");
    $updateStmt->execute([$newStatus, $orderId]);

    // Record in history log
    $histStmt = $pdo->prepare("INSERT INTO order_status_history (order_id, status) VALUES (?, ?)");
    $histStmt->execute([$orderId, $newStatus]);

    $pdo->commit();

    $redirectUrl = isset($_SERVER['HTTP_REFERER']) && strpos($_SERVER['HTTP_REFERER'], 'index.php') !== false 
        ? "index.php?updated=1" 
        : "orders.php?updated=1";

    header("Location: " . $redirectUrl, true, 303);
    exit;

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    exit("Server error: " . $e->getMessage());
}
?>
