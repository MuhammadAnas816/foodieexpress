
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

// Verify administrator privileges.
$stmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$stmt->execute([(int)$_SESSION["user_id"]]);

if ($stmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

// Verify CSRF token.
$expectedToken = $_SESSION["admin_csrf_token"] ?? "";
$submittedToken = $_POST["csrf_token"] ?? "";

if (
    !is_string($submittedToken) ||
    !is_string($expectedToken) ||
    $expectedToken === "" ||
    !hash_equals($expectedToken, $submittedToken)
) {
    http_response_code(403);
    exit("Invalid security token. Refresh the page.");
}

$orderId = filter_input(
    INPUT_POST,
    "order_id",
    FILTER_VALIDATE_INT
);

$newStatus = $_POST["status"] ?? "";
$displayedStatus = $_POST["current_status"] ?? "";

$transitions = [
    "pending" => ["confirmed", "cancelled"],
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
    exit("Invalid order information.");
}

try {
    $pdo->beginTransaction();

    // Lock the order while updating.
    $stmt = $pdo->prepare(
        "SELECT status
         FROM orders
         WHERE id = ?
         FOR UPDATE"
    );

    $stmt->execute([$orderId]);
    $currentStatus = $stmt->fetchColumn();

    if ($currentStatus === false) {
    $pdo->rollBack();
    http_response_code(404);
    exit("Order not found.");
}

    // Prevent updates based on an outdated page.
    if ($currentStatus !== $displayedStatus) {
        throw new RuntimeException(
            "Order status changed. Refresh the page."
        );
    }

    // Allow only the next valid status.
    if (
        !in_array(
            $newStatus,
            $transitions[$currentStatus] ?? [],
            true
        )
    ) {
        throw new RuntimeException(
            "This status change is not permitted."
        );
    }

    // Update the order.
    $stmt = $pdo->prepare(
        "UPDATE orders
         SET status = ?
         WHERE id = ?"
    );

    $stmt->execute([$newStatus, $orderId]);

    // Save status history.
    $stmt = $pdo->prepare(
        "INSERT INTO order_status_history
         (order_id, status)
         VALUES (?, ?)"
    );

    $stmt->execute([$orderId, $newStatus]);

    $pdo->commit();

    header("Location: orders.php?updated=1", true, 303);
    exit;

} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(409);
    exit(htmlspecialchars(
        $e->getMessage(),
        ENT_QUOTES,
        "UTF-8"
    ));

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log("Status update error: " . $e->getMessage());

    http_response_code(500);
    exit("Unable to update order. Please try again.");
}

