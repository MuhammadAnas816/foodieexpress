
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();

$userId = (int) $_SESSION["user_id"];

// Load only the logged-in customer's orders.
// Check whether each order has already been reviewed.
$stmt = $pdo->prepare(
    "SELECT
        o.id,
        o.status,
        o.subtotal,
        o.delivery_fee,
        o.total,
        o.created_at,
        r.name AS restaurant_name,
        EXISTS (
            SELECT 1
            FROM reviews rv
            WHERE rv.order_id = o.id
              AND rv.user_id = o.user_id
        ) AS already_reviewed
     FROM orders o
     INNER JOIN restaurants r
         ON o.restaurant_id = r.id
     WHERE o.user_id = ?
     ORDER BY o.created_at DESC, o.id DESC"
);

$stmt->execute([$userId]);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Order tracking stages.
$stages = [
    "pending" => "Order Placed",
    "confirmed" => "Confirmed",
    "preparing" => "Preparing",
    "out_for_delivery" => "Out for Delivery",
    "delivered" => "Delivered"
];

$stageKeys = array_keys($stages);

// Load recorded order status history.
$historyByOrder = [];

if (!empty($orders)) {
    $orderIds = array_map(
        "intval",
        array_column($orders, "id")
    );

    $placeholders = implode(
        ",",
        array_fill(0, count($orderIds), "?")
    );

    $historyStmt = $pdo->prepare(
        "SELECT order_id, status, changed_at
         FROM order_status_history
         WHERE order_id IN ($placeholders)
         ORDER BY changed_at ASC, id ASC"
    );

    $historyStmt->execute($orderIds);

    foreach (
        $historyStmt->fetchAll(PDO::FETCH_ASSOC)
        as $history
    ) {
        $historyOrderId = (int) $history["order_id"];
        $historyStatus = $history["status"];

        if (
            !isset(
                $historyByOrder[$historyOrderId][$historyStatus]
            )
        ) {
            $historyByOrder[$historyOrderId][$historyStatus] =
                $history["changed_at"];
        }
    }
}

// HTML escaping.
function trackingEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Format order dates.
function trackingDate($value) {
    if (empty($value)) {
        return "";
    }

    $timestamp = strtotime($value);

    return $timestamp === false
        ? (string)$value
        : date("d M Y, h:i A", $timestamp);
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>My Orders | FoodieExpress</title>

    <link
        rel="stylesheet"
        href="assets/css/style.css"
    >

    <style>
        body {
            margin: 0;
            background: #fff8f3;
            font-family: Arial, sans-serif;
            color: #292929;
        }

        .orders-container {
            max-width: 950px;
            margin: 45px auto;
            padding: 20px;
        }

        .orders-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
        }

        .orders-header h1 {
            font-size: 32px;
            margin: 0;
        }

        .back-btn {
            display: inline-block;
            padding: 12px 20px;
            background: #ff641c;
            color: white;
            text-decoration: none;
            border-radius: 9px;
            font-weight: bold;
        }

        .back-btn:hover {
            background: #e95512;
        }

        .order-card {
            background: white;
            padding: 28px;
            margin-bottom: 25px;
            border-radius: 16px;
            box-shadow: 0 6px 24px #00000010;
        }

        .order-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
        }

        .order-top h2 {
            margin: 0;
        }

        .status-badge {
            padding: 9px 16px;
            border-radius: 25px;
            background: #fff0d8;
            color: #a65b00;
            font-size: 14px;
            font-weight: bold;
        }

        .status-badge.delivered {
            background: #e0f7e7;
            color: #176e35;
        }

        .status-badge.cancelled {
            background: #ffe5e5;
            color: #a62626;
        }

        .order-info {
            margin-top: 20px;
            line-height: 1.8;
        }

        .order-info p {
            margin: 7px 0;
        }

        .tracking-section {
            margin-top: 30px;
            padding: 22px;
            background: #fffaf6;
            border: 1px solid #ffe6d5;
            border-radius: 12px;
        }

        .tracking-section h3 {
            margin-top: 0;
            margin-bottom: 25px;
        }

        .timeline {
            position: relative;
            margin-left: 12px;
            padding-left: 30px;
            border-left: 3px solid #e4e4e4;
        }

        .timeline-step {
            position: relative;
            min-height: 70px;
            padding-bottom: 14px;
        }

        .timeline-dot {
            position: absolute;
            left: -42px;
            top: 0;
            width: 21px;
            height: 21px;
            background: white;
            border: 3px solid #cccccc;
            border-radius: 50%;
            box-sizing: border-box;
        }

        .timeline-step.completed .timeline-dot {
            background: #24a148;
            border-color: #24a148;
        }

        .timeline-step.current .timeline-dot {
            background: #ff641c;
            border-color: #ff641c;
            box-shadow: 0 0 0 5px #ffe9dc;
        }

        .timeline-title {
            font-weight: bold;
            color: #999999;
        }

        .timeline-step.completed .timeline-title {
            color: #238b45;
        }

        .timeline-step.current .timeline-title {
            color: #ff641c;
        }

        .timeline-time {
            font-size: 12px;
            color: #777777;
            margin-top: 7px;
        }

        .current-label {
            display: inline-block;
            margin-left: 8px;
            padding: 4px 9px;
            background: #ffe7d9;
            color: #c14b0d;
            border-radius: 20px;
            font-size: 11px;
        }

        .cancelled-box {
            margin-top: 25px;
            padding: 20px;
            background: #fff0f0;
            border: 1px solid #ffcccc;
            border-radius: 10px;
            color: #9b2424;
        }

        .total-section {
            margin-top: 25px;
            padding-top: 18px;
            border-top: 1px solid #eeeeee;
        }

        .price-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin: 12px 0;
        }

        .total-row {
            font-size: 20px;
            font-weight: bold;
            color: #ff641c;
        }

        .empty-card {
            text-align: center;
            padding: 45px 25px;
            background: white;
            border-radius: 16px;
        }

        /* New customer review section */

        .review-section {
            margin-top: 24px;
            padding: 20px;
            background: #fffaf0;
            border: 1px solid #fde5bd;
            border-radius: 12px;
        }

        .review-section h3 {
            margin: 0 0 10px;
            color: #172033;
        }

        .review-section p {
            margin: 8px 0 15px;
            color: #64748b;
            line-height: 1.6;
        }

        .write-review-btn {
            display: inline-block;
            background: #ff641c;
            color: white;
            padding: 12px 20px;
            border-radius: 9px;
            text-decoration: none;
            font-weight: bold;
        }

        .write-review-btn:hover {
            background: #e95512;
        }

        .reviewed-badge {
            display: inline-block;
            padding: 10px 15px;
            background: #dcfce7;
            color: #166534;
            border-radius: 20px;
            font-size: 14px;
            font-weight: bold;
        }

        .success-message {
            padding: 15px 20px;
            background: #dcfce7;
            color: #166534;
            border-radius: 10px;
            margin-bottom: 25px;
        }

        @media (max-width: 600px) {
            .orders-container {
                margin: 20px auto;
                padding: 12px;
            }

            .order-card {
                padding: 18px;
            }

            .tracking-section {
                padding: 16px;
            }

            .orders-header h1 {
                font-size: 26px;
            }

            .review-section {
                padding: 16px;
            }
        }
    </style>
</head>

<body>

<main class="orders-container">

    <div class="orders-header">

        <h1>📦 My Orders</h1>

        <a href="dashboard.php" class="back-btn">
            My Dashboard
        </a>

    </div>

    <?php if (
        ($_GET["reviewed"] ?? "") === "1"
    ): ?>

        <p class="success-message" role="status">
            ✓ Thank you! Your review was submitted successfully.
        </p>

    <?php endif; ?>

    <?php if (empty($orders)): ?>

        <div class="empty-card">

            <h2>No Orders Yet</h2>

            <p>
                You haven't placed any orders.
            </p>

            <a href="index.php" class="back-btn">
                Explore Restaurants
            </a>

        </div>

    <?php else: ?>

        <?php foreach ($orders as $order): ?>

            <?php
                $orderId = (int)$order["id"];
                $status = $order["status"];

                $isCancelled =
                    $status === "cancelled";

                $alreadyReviewed =
                    (int)$order["already_reviewed"] === 1;

                $currentIndex = array_search(
                    $status,
                    $stageKeys,
                    true
                );

                $history =
                    $historyByOrder[$orderId] ?? [];

                $badgeClass = "status-badge";

                if ($status === "delivered") {
                    $badgeClass .= " delivered";
                }

                if ($isCancelled) {
                    $badgeClass .= " cancelled";
                }
            ?>

            <article class="order-card">

                <div class="order-top">

                    <h2>
                        Order #<?= $orderId ?>
                    </h2>

                    <span class="<?=
                        trackingEscape($badgeClass)
                    ?>">
                        <?= trackingEscape(
                            ucwords(
                                str_replace(
                                    "_",
                                    " ",
                                    $status
                                )
                            )
                        ) ?>
                    </span>

                </div>

                <div class="order-info">

                    <p>
                        <strong>Restaurant:</strong>
                        <?= trackingEscape(
                            $order["restaurant_name"]
                        ) ?>
                    </p>

                    <p>
                        <strong>Order Date:</strong>
                        <?= trackingEscape(
                            trackingDate(
                                $order["created_at"]
                            )
                        ) ?>
                    </p>

                    <p>
                        <a
                            href="track_order.php?id=<?= $orderId ?>"
                            class="back-btn"
                        >
                            🚚 View Full Tracking Details
                        </a>
                    </p>

                </div>

                <?php if ($isCancelled): ?>

                    <div class="cancelled-box">

                        <h3>❌ Order Cancelled</h3>

                        <p>
                            This order has been cancelled.
                        </p>

                        <?php if (
                            isset($history["cancelled"])
                        ): ?>

                            <small>
                                Recorded:
                                <?= trackingEscape(
                                    trackingDate(
                                        $history["cancelled"]
                                    )
                                ) ?>
                            </small>

                        <?php endif; ?>

                    </div>

                <?php elseif (
                    $currentIndex !== false
                ): ?>

                    <div class="tracking-section">

                        <h3>🚚 Track Your Order</h3>

                        <div class="timeline">

                            <?php foreach (
                                $stages as
                                $stageKey => $stageName
                            ): ?>

                                <?php
                                    $stageIndex = array_search(
                                        $stageKey,
                                        $stageKeys,
                                        true
                                    );

                                    $isCompleted =
                                        $stageIndex < $currentIndex;

                                    $isCurrent =
                                        $stageIndex === $currentIndex;

                                    $stepClass = "timeline-step";

                                    if ($isCompleted) {
                                        $stepClass .= " completed";
                                    }

                                    if ($isCurrent) {
                                        $stepClass .= " current";
                                    }
                                ?>

                                <div class="<?=
                                    trackingEscape($stepClass)
                                ?>">

                                    <span class="timeline-dot"></span>

                                    <div class="timeline-title">

                                        <?= trackingEscape(
                                            $stageName
                                        ) ?>

                                        <?php if ($isCurrent): ?>

                                            <span class="current-label">
                                                Current
                                            </span>

                                        <?php endif; ?>

                                    </div>

                                    <?php if (
                                        isset($history[$stageKey])
                                    ): ?>

                                        <div class="timeline-time">
                                            Recorded:
                                            <?= trackingEscape(
                                                trackingDate(
                                                    $history[$stageKey]
                                                )
                                            ) ?>
                                        </div>

                                    <?php elseif (
                                        $stageKey === "pending"
                                    ): ?>

                                        <div class="timeline-time">
                                            Order created:
                                            <?= trackingEscape(
                                                trackingDate(
                                                    $order["created_at"]
                                                )
                                            ) ?>
                                        </div>

                                    <?php elseif ($isCompleted): ?>

                                        <div class="timeline-time">
                                            Stage inferred from current status
                                        </div>

                                    <?php endif; ?>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </div>

                <?php else: ?>

                    <p>
                        Status:
                        <?= trackingEscape($status) ?>
                    </p>

                <?php endif; ?>

                <!-- ORDER TOTALS -->

                <div class="total-section">

                    <div class="price-row">
                        <span>Subtotal</span>

                        <span>
                            Rs.
                            <?= number_format(
                                (float)$order["subtotal"],
                                2
                            ) ?>
                        </span>
                    </div>

                    <div class="price-row">
                        <span>Delivery Fee</span>

                        <span>
                            Rs.
                            <?= number_format(
                                (float)$order["delivery_fee"],
                                2
                            ) ?>
                        </span>
                    </div>

                    <hr>

                    <div class="price-row total-row">

                        <span>Total</span>

                        <span>
                            Rs.
                            <?= number_format(
                                (float)$order["total"],
                                2
                            ) ?>
                        </span>

                    </div>

                </div>

                <!-- CUSTOMER REVIEW FEATURE -->

                <?php if ($status === "delivered"): ?>

                    <div class="review-section">

                        <h3>⭐ Rate Your Experience</h3>

                        <?php if ($alreadyReviewed): ?>

                            <p>
                                Thank you for sharing your
                                experience with this restaurant.
                            </p>

                            <span class="reviewed-badge">
                                ✓ Already Reviewed
                            </span>

                        <?php else: ?>

                            <p>
                                Your order has been delivered.
                                Tell other customers about
                                your experience!
                            </p>

                            <a
                                href="submit_review.php?order_id=<?= $orderId ?>"
                                class="write-review-btn"
                            >
                                ⭐ Write Review
                            </a>

                        <?php endif; ?>

                    </div>

                <?php endif; ?>

            </article>

        <?php endforeach; ?>

    <?php endif; ?>

</main>

</body>
</html>

