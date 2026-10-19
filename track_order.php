
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();

function trackEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$orderId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$orderId || $orderId < 1) {
    http_response_code(400);
    exit("Invalid order ID.");
}

// Customers can only access their own orders.
// Admins are also limited to their own orders here.
$stmt = $pdo->prepare(
    "SELECT
        o.id,
        o.status,
        o.subtotal,
        o.delivery_fee,
        o.total,
        o.delivery_address,
        o.created_at,
        r.name AS restaurant_name
     FROM orders o
     INNER JOIN restaurants r
        ON r.id = o.restaurant_id
     WHERE o.id = ?
       AND o.user_id = ?
     LIMIT 1"
);

$stmt->execute([
    $orderId,
    (int)$_SESSION["user_id"]
]);

$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    exit("Order not found.");
}

// Retrieve ordered food items.
$stmt = $pdo->prepare(
    "SELECT
        m.name,
        oi.quantity,
        oi.unit_price
     FROM order_items oi
     INNER JOIN menu_items m
        ON m.id = oi.menu_item_id
     WHERE oi.order_id = ?
     ORDER BY oi.id ASC"
);

$stmt->execute([$orderId]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve order history.
$stmt = $pdo->prepare(
    "SELECT status, changed_at
     FROM order_status_history
     WHERE order_id = ?
     ORDER BY id ASC"
);

$stmt->execute([$orderId]);
$history = $stmt->fetchAll(PDO::FETCH_ASSOC);

$steps = [
    "pending" => "Order Placed",
    "confirmed" => "Confirmed",
    "preparing" => "Preparing",
    "out_for_delivery" => "Out for Delivery",
    "delivered" => "Delivered"
];

$statuses = array_keys($steps);
$currentStatus = $order["status"];

$currentIndex = array_search(
    $currentStatus,
    $statuses,
    true
);

$isCancelled = $currentStatus === "cancelled";

if ($currentIndex === false) {
    $currentIndex = -1;
}

$historyDates = [];

foreach ($history as $event) {
    $historyDates[$event["status"]] = $event["changed_at"];
}

// Orders created before history tracking was enabled
// may not have a pending event.
if (!isset($historyDates["pending"])) {
    $historyDates["pending"] = $order["created_at"];
}

function trackDate($value) {
    if (!$value) {
        return "";
    }

    $timestamp = strtotime($value);

    return $timestamp
        ? date("d M Y, h:i A", $timestamp)
        : "";
}

function trackMoney($value) {
    return number_format((float)$value, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>
    Track Order #<?= (int)$order["id"] ?> | FoodieExpress
</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #fff7f2;
    font-family: Arial, sans-serif;
    color: #172033;
}

header {
    background: white;
    padding: 20px 7%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    box-shadow: 0 3px 15px rgba(0,0,0,.05);
}

.logo {
    color: #ff641c;
    font-size: 25px;
    font-weight: bold;
    text-decoration: none;
}

nav a {
    text-decoration: none;
    color: #172033;
    margin-left: 20px;
    font-weight: 600;
}

.container {
    max-width: 1050px;
    margin: 35px auto;
    padding: 0 18px;
}

h1 {
    font-size: 30px;
    margin-bottom: 8px;
}

.subtitle {
    color: #64748b;
    margin-bottom: 25px;
}

.grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 22px;
}

.card {
    background: white;
    border-radius: 18px;
    padding: 27px;
    margin-bottom: 22px;
    box-shadow: 0 8px 28px rgba(0,0,0,.05);
}

.card h2 {
    font-size: 21px;
    margin-top: 0;
}

.badge {
    display: inline-block;
    background: #fff0e6;
    color: #e65313;
    padding: 9px 15px;
    border-radius: 25px;
    font-weight: bold;
    margin: 12px 0;
}

.timeline {
    margin-top: 30px;
}

.step {
    display: flex;
    gap: 18px;
    position: relative;
    padding-bottom: 32px;
}

.step:not(:last-child)::before {
    content: "";
    position: absolute;
    left: 17px;
    top: 35px;
    bottom: 0;
    width: 3px;
    background: #e5e7eb;
}

.step.done:not(:last-child)::before {
    background: #16a34a;
}

.circle {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #e5e7eb;
    color: #64748b;
    display: flex;
    justify-content: center;
    align-items: center;
    font-weight: bold;
    flex-shrink: 0;
    z-index: 1;
}

.step.done .circle {
    background: #16a34a;
    color: white;
}

.step.active .circle {
    background: #ff641c;
    color: white;
    box-shadow: 0 0 0 5px #fff0e6;
}

.step-content h3 {
    margin: 4px 0 7px;
    font-size: 17px;
}

.step-content p {
    margin: 0;
    color: #64748b;
    font-size: 13px;
}

.row {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 13px 0;
    border-bottom: 1px solid #f1f1f1;
}

.row span:last-child {
    text-align: right;
    font-weight: 600;
}

.total {
    color: #ff641c;
    font-size: 20px;
    font-weight: bold;
}

.cancelled {
    background: #fee2e2;
    color: #b91c1c;
    padding: 16px;
    border-radius: 10px;
    margin-top: 20px;
}

.btn {
    display: inline-block;
    background: #ff641c;
    color: white;
    text-decoration: none;
    padding: 13px 20px;
    border-radius: 9px;
    margin-top: 15px;
    font-weight: bold;
}

.address {
    line-height: 1.7;
    color: #475569;
    overflow-wrap: anywhere;
}

.history {
    padding-left: 18px;
    line-height: 2;
    color: #475569;
}

@media(max-width: 750px) {
    .grid {
        grid-template-columns: 1fr;
    }

    header {
        flex-direction: column;
        gap: 15px;
    }

    nav a {
        margin: 0 8px;
    }
}
</style>
</head>

<body>

<header>
    <a class="logo" href="index.php">
        🍔 FoodieExpress
    </a>

    <nav>
        <a href="index.php">Home</a>
        <a href="my_orders.php">My Orders</a>
        <a href="dashboard.php">Dashboard</a>
    </nav>
</header>

<div class="container">

    <h1>📦 Track Your Order</h1>

    <p class="subtitle">
        Follow the progress of your food delivery.
    </p>

    <div class="grid">

        <div>

            <div class="card">

                <h2>
                    Order #<?= (int)$order["id"] ?>
                </h2>

                <p>
                    Restaurant:
                    <strong>
                        <?= trackEscape($order["restaurant_name"]) ?>
                    </strong>
                </p>

                <p>
                    Placed:
                    <?= trackEscape(trackDate($order["created_at"])) ?>
                </p>

                <div class="badge">
                    <?= trackEscape(
                        ucwords(str_replace(
                            "_",
                            " ",
                            $currentStatus
                        ))
                    ) ?>
                </div>

                <?php if ($isCancelled): ?>

                    <div class="cancelled">
                        ❌ This order has been cancelled.
                    </div>

                <?php else: ?>

                    <div class="timeline">

                        <?php
                        foreach ($steps as $status => $label):

                            $stepIndex = array_search(
                                $status,
                                $statuses,
                                true
                            );

                            $done = $stepIndex < $currentIndex;
                            $active = $stepIndex === $currentIndex;

                            $class = $done
                                ? "done"
                                : ($active ? "active" : "");

                            $symbol = $done ? "✓" : ($stepIndex + 1);
                        ?>

                        <div class="step <?= $class ?>">

                            <div class="circle">
                                <?= trackEscape($symbol) ?>
                            </div>

                            <div class="step-content">

                                <h3>
                                    <?= trackEscape($label) ?>
                                </h3>

                                <?php if (isset($historyDates[$status])): ?>

                                    <p>
                                        <?= trackEscape(
                                            trackDate(
                                                $historyDates[$status]
                                            )
                                        ) ?>
                                    </p>

                                <?php elseif ($active): ?>

                                    <p>Current stage</p>

                                <?php elseif ($done): ?>

                                    <p>Completed</p>

                                <?php else: ?>

                                    <p>Waiting</p>

                                <?php endif; ?>

                            </div>
                        </div>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>

            <div class="card">

                <h2>📜 Status History</h2>

                <?php if (!$history): ?>

                    <p>No recorded status changes yet.</p>

                <?php else: ?>

                    <ul class="history">

                        <?php foreach ($history as $event): ?>

                            <li>
                                <strong>
                                    <?= trackEscape(
                                        ucwords(str_replace(
                                            "_",
                                            " ",
                                            $event["status"]
                                        ))
                                    ) ?>
                                </strong>

                                —
                                <?= trackEscape(
                                    trackDate($event["changed_at"])
                                ) ?>
                            </li>

                        <?php endforeach; ?>

                    </ul>

                <?php endif; ?>

            </div>

        </div>

        <div>

            <div class="card">

                <h2>🍽 Order Summary</h2>

                <?php foreach ($items as $item): ?>

                    <div class="row">

                        <span>
                            <?= trackEscape($item["name"]) ?>
                            × <?= (int)$item["quantity"] ?>
                        </span>

                        <span>
                            Rs.
                            <?= trackMoney(
                                (float)$item["unit_price"] *
                                (int)$item["quantity"]
                            ) ?>
                        </span>

                    </div>

                <?php endforeach; ?>

                <div class="row">
                    <span>Subtotal</span>
                    <span>
                        Rs. <?= trackMoney($order["subtotal"]) ?>
                    </span>
                </div>

                <div class="row">
                    <span>Delivery Fee</span>
                    <span>
                        Rs. <?= trackMoney($order["delivery_fee"]) ?>
                    </span>
                </div>

                <div class="row">
                    <span>Total</span>
                    <span class="total">
                        Rs. <?= trackMoney($order["total"]) ?>
                    </span>
                </div>

            </div>

            <div class="card">

                <h2>📍 Delivery Address</h2>

                <p class="address">
                    <?= nl2br(
                        trackEscape(
                            $order["delivery_address"]
                        )
                    ) ?>
                </p>

            </div>

            <a class="btn" href="my_orders.php">
                ← Back to My Orders
            </a>

        </div>

    </div>

</div>

</body>
</html>
