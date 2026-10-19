
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();

$orderId = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$orderId) {
    header("Location: index.php");
    exit;
}

$stmt = $pdo->prepare(
    "SELECT id, status, total
     FROM orders
     WHERE id = ? AND user_id = ?"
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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">
    <title>Order Confirmed | FoodieExpress</title>
    <link rel="stylesheet"
          href="assets/css/style.css">
    <style>
        .success-box {
            max-width: 520px;
            margin: 80px auto;
            padding: 40px;
            text-align: center;
            background: white;
            border-radius: 16px;
            box-shadow: 0 8px 30px #00000015;
        }
        .success-box a {
            display: inline-block;
            margin-top: 20px;
            padding: 12px 24px;
            background: #ff641c;
            color: white;
            border-radius: 8px;
            text-decoration: none;
        }
    </style>
</head>
<body>
    <div class="success-box">
        <h1>✅ Order Placed!</h1>
        <h2>Order #<?= (int)$order["id"] ?></h2>
        <p>Status:
            <?= htmlspecialchars(
                $order["status"],
                ENT_QUOTES,
                "UTF-8"
            ) ?>
        </p>
        <h3>
            Total: Rs.
            <?= number_format(
                (float)$order["total"], 2
            ) ?>
        </h3>
        <p>Payment: Cash on Delivery</p>
        <a href="index.php">
            Explore Restaurants
        </a>
    </div>
</body>
</html>
