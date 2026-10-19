
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

// Administrator-only access.
$userId = (int)($_SESSION["user_id"] ?? 0);

$roleStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$roleStmt->execute([$userId]);

if ($roleStmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

// Never update payment records using GET.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    exit("Method not allowed.");
}

// CSRF verification.
$submittedToken =
    (string)($_POST["csrf_token"] ?? "");

$sessionToken =
    (string)($_SESSION["admin_csrf_token"] ?? "");

if (
    $sessionToken === "" ||
    !hash_equals(
        $sessionToken,
        $submittedToken
    )
) {
    http_response_code(403);
    exit("Invalid security token.");
}

// Validate order ID.
$orderId = filter_var(
    $_POST["order_id"] ?? null,
    FILTER_VALIDATE_INT,
    ["options" => ["min_range" => 1]]
);

if ($orderId === false || $orderId === null) {
    http_response_code(400);
    exit("Invalid order ID.");
}

try {
    $pdo->beginTransaction();

    // Lock the order to coordinate with status changes.
    $orderStmt = $pdo->prepare(
        "SELECT id, status, total
         FROM orders
         WHERE id = ?
         FOR UPDATE"
    );

    $orderStmt->execute([$orderId]);
    $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        $pdo->rollBack();
        http_response_code(404);
        exit("Order not found.");
    }

    if ($order["status"] !== "delivered") {
        $pdo->rollBack();
        http_response_code(409);
        exit("Only delivered orders can be marked paid.");
    }

    // Lock payment record to prevent duplicate updates.
    $paymentStmt = $pdo->prepare(
        "SELECT id, method, status, amount
         FROM payments
         WHERE order_id = ?
         FOR UPDATE"
    );

    $paymentStmt->execute([$orderId]);

    $payment = $paymentStmt->fetch(
        PDO::FETCH_ASSOC
    );

    if (!$payment) {
        $pdo->rollBack();
        http_response_code(404);
        exit("Payment record not found.");
    }

    if (
        $payment["method"] !== "cod" ||
        $payment["status"] !== "pending"
    ) {
        $pdo->rollBack();
        http_response_code(409);
        exit("Payment is not eligible for confirmation.");
    }

    // Ensure the recorded amount matches the order.
    if (
        (int)round((float)$payment["amount"] * 100) !==
        (int)round((float)$order["total"] * 100)
    ) {
        $pdo->rollBack();
        http_response_code(409);
        exit("Payment amount does not match order total.");
    }

    $updateStmt = $pdo->prepare(
        "UPDATE payments
         SET status = 'paid'
         WHERE id = ?
           AND status = 'pending'
           AND method = 'cod'"
    );

    $updateStmt->execute([
        (int)$payment["id"]
    ]);

    if ($updateStmt->rowCount() !== 1) {
        throw new RuntimeException(
            "Payment was not updated."
        );
    }

    $pdo->commit();

    header(
        "Location: orders.php?payment_updated=1",
        true,
        303
    );
    exit;

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        "Payment confirmation error: " .
        $e->getMessage()
    );

    http_response_code(500);
    exit("Unable to confirm payment.");
}
