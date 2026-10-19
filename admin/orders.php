
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

$userId = (int)($_SESSION["user_id"] ?? 0);

$roleStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$roleStmt->execute([$userId]);

if ($roleStmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

// Existing order status transitions.
$transitions = [
    "pending" => ["confirmed", "cancelled"],
    "confirmed" => ["preparing", "cancelled"],
    "preparing" => ["out_for_delivery", "cancelled"],
    "out_for_delivery" => ["delivered"],
    "delivered" => [],
    "cancelled" => []
];

// Reuse the existing admin CSRF token.
if (empty($_SESSION["admin_csrf_token"])) {
    $_SESSION["admin_csrf_token"] =
        bin2hex(random_bytes(32));
}

function adminEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Fetch orders together with their payments.
$stmt = $pdo->query(
    "SELECT
        o.id,
        o.status,
        o.total,
        o.delivery_address,
        o.created_at,
        u.full_name AS customer_name,
        r.name AS restaurant_name,
        p.id AS payment_id,
        p.method AS payment_method,
        p.status AS payment_status,
        p.amount AS payment_amount
     FROM orders o
     INNER JOIN users u
         ON u.id = o.user_id
     INNER JOIN restaurants r
         ON r.id = o.restaurant_id
     LEFT JOIN payments p
         ON p.order_id = o.id
     ORDER BY o.id DESC"
);

$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Manage Orders | FoodieExpress</title>

<link rel="stylesheet"
      href="../assets/css/style.css">

<style>
body {
    background: #fff8f3;
    font-family: Arial, sans-serif;
    color: #263043;
}

.orders-container {
    max-width: 1100px;
    margin: 40px auto;
    padding: 20px;
}

.order-card {
    background: #ffffff;
    padding: 26px;
    border-radius: 15px;
    margin: 22px 0;
    box-shadow: 0 5px 20px #00000010;
}

.order-card h2 {
    margin-top: 0;
    color: #172033;
}

.order-card p {
    line-height: 1.7;
}

.section-title {
    font-size: 18px;
    margin: 22px 0 12px;
}

.payment-box {
    background: #f8fafc;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 18px;
    margin-top: 18px;
}

.status-form {
    display: flex;
    align-items: center;
    gap: 12px;
    flex-wrap: wrap;
    margin-top: 18px;
}

.status-form select,
.status-form button,
.pay-button {
    padding: 12px 15px;
    border-radius: 8px;
    font-size: 14px;
}

.status-form select {
    border: 1px solid #cbd5e1;
    background: white;
}

.status-form button,
.pay-button {
    background: #ff641c;
    color: #ffffff;
    border: none;
    cursor: pointer;
    font-weight: bold;
}

.pay-button {
    background: #15803d;
}

.status-form button:hover,
.pay-button:hover {
    opacity: 0.9;
}

.badge {
    display: inline-block;
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: bold;
    background: #fef3c7;
    color: #92400e;
}

.badge.paid,
.badge.delivered {
    background: #dcfce7;
    color: #166534;
}

.badge.failed,
.badge.cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.success-message {
    padding: 14px;
    background: #dcfce7;
    color: #166534;
    border-radius: 9px;
    margin-top: 18px;
}

.back-link {
    color: #ff641c;
    text-decoration: none;
    font-weight: bold;
}

@media (max-width: 600px) {
    .orders-container {
        padding: 12px;
    }

    .order-card {
        padding: 18px;
    }

    .status-form {
        align-items: stretch;
        flex-direction: column;
    }

    .status-form select,
    .status-form button {
        width: 100%;
    }
}
</style>
</head>

<body>

<main class="orders-container">

    <h1>📦 Manage Customer Orders</h1>

    <a href="index.php" class="back-link">
        ← Admin Dashboard
    </a>

    <?php if (
        ($_GET["updated"] ?? "") === "1"
    ): ?>
        <p class="success-message" role="status">
            Order status updated successfully.
        </p>
    <?php endif; ?>

    <?php if (
        ($_GET["payment_updated"] ?? "") === "1"
    ): ?>
        <p class="success-message" role="status">
            Payment confirmed successfully.
        </p>
    <?php endif; ?>

    <?php if (!$orders): ?>
        <p>No orders available.</p>
    <?php endif; ?>

    <?php foreach ($orders as $order): ?>

        <?php
        $orderId = (int)$order["id"];
        $orderStatus = (string)$order["status"];
        $nextStatuses =
            $transitions[$orderStatus] ?? [];

        $paymentStatus =
            $order["payment_status"] ?? "missing";

        $paymentMethod =
            $order["payment_method"] ?? "unknown";

        $canConfirmPayment =
            $orderStatus === "delivered" &&
            $paymentMethod === "cod" &&
            $paymentStatus === "pending" &&
            $order["payment_id"] !== null;
        ?>

        <section class="order-card">

            <h2>Order #<?= $orderId ?></h2>

            <p>
                <strong>Customer:</strong>
                <?= adminEscape(
                    $order["customer_name"]
                ) ?>
            </p>

            <p>
                <strong>Restaurant:</strong>
                <?= adminEscape(
                    $order["restaurant_name"]
                ) ?>
            </p>

            <p>
                <strong>Delivery:</strong><br>
                <?= nl2br(adminEscape(
                    $order["delivery_address"]
                )) ?>
            </p>

            <p>
                <strong>Order Status:</strong>
                <span class="badge <?= adminEscape(
                    $orderStatus
                ) ?>">
                    <?= adminEscape(
                        ucwords(str_replace(
                            "_", " ", $orderStatus
                        ))
                    ) ?>
                </span>
            </p>

            <p>
                <strong>Order Total:</strong>
                Rs. <?= number_format(
                    (float)$order["total"],
                    2
                ) ?>
            </p>

            <h3 class="section-title">
                🚚 Order Management
            </h3>

            <?php if ($nextStatuses): ?>

                <form
                    class="status-form"
                    action="update_status.php"
                    method="POST"
                >
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= adminEscape(
                            $_SESSION["admin_csrf_token"]
                        ) ?>"
                    >

                    <input
                        type="hidden"
                        name="order_id"
                        value="<?= $orderId ?>"
                    >

                    <input
                        type="hidden"
                        name="current_status"
                        value="<?= adminEscape(
                            $orderStatus
                        ) ?>"
                    >

                    <label for="status-<?= $orderId ?>">
                        Next status:
                    </label>

                    <select
                        id="status-<?= $orderId ?>"
                        name="status"
                        required
                    >
                        <?php foreach (
                            $nextStatuses as $next
                        ): ?>
                            <option value="<?= adminEscape(
                                $next
                            ) ?>">
                                <?= adminEscape(
                                    ucwords(str_replace(
                                        "_", " ", $next
                                    ))
                                ) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="submit">
                        Update Status
                    </button>
                </form>

            <?php else: ?>

                <p>
                    <strong>Final status:</strong>
                    No further updates allowed.
                </p>

            <?php endif; ?>

            <div class="payment-box">

                <h3 class="section-title">
                    💳 Payment Information
                </h3>

                <p>
                    <strong>Method:</strong>
                    <?= adminEscape(
                        strtoupper($paymentMethod)
                    ) ?>
                </p>

                <p>
                    <strong>Payment Status:</strong>
                    <span class="badge <?= adminEscape(
                        $paymentStatus
                    ) ?>">
                        <?= adminEscape(
                            ucfirst($paymentStatus)
                        ) ?>
                    </span>
                </p>

                <p>
                    <strong>Payment Amount:</strong>
                    Rs. <?= number_format(
                        (float)(
                            $order["payment_amount"] ?? 0
                        ),
                        2
                    ) ?>
                </p>

                <?php if ($canConfirmPayment): ?>

                    <form
                        action="confirm_payment.php"
                        method="POST"
                        onsubmit="return confirm('Confirm that cash was received for this order?');"
                    >
                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= adminEscape(
                                $_SESSION["admin_csrf_token"]
                            ) ?>"
                        >

                        <input
                            type="hidden"
                            name="order_id"
                            value="<?= $orderId ?>"
                        >

                        <button
                            type="submit"
                            class="pay-button"
                        >
                            ✓ Mark as Paid
                        </button>
                    </form>

                <?php elseif (
                    $paymentStatus === "paid"
                ): ?>

                    <p>
                        <strong>
                            ✓ Payment received
                        </strong>
                    </p>

                <?php elseif (
                    $orderStatus !== "delivered"
                ): ?>

                    <p>
                        Payment confirmation becomes
                        available after delivery.
                    </p>

                <?php else: ?>

                    <p>
                        Payment confirmation is
                        unavailable for this record.
                    </p>

                <?php endif; ?>

            </div>

        </section>

    <?php endforeach; ?>

</main>

</body>
</html>
