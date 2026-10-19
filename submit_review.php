
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();

$userId = (int) $_SESSION["user_id"];
$orderId = filter_input(
    INPUT_GET,
    "order_id",
    FILTER_VALIDATE_INT
);

if (!$orderId || $orderId < 1) {
    http_response_code(400);
    exit("Invalid order ID.");
}

$stmt = $pdo->prepare(
    "SELECT o.id, o.restaurant_id, o.status,
            r.name AS restaurant_name
     FROM orders o
     JOIN restaurants r
       ON r.id = o.restaurant_id
     WHERE o.id = ?
       AND o.user_id = ?"
);
$stmt->execute([$orderId, $userId]);
$order = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    http_response_code(404);
    exit("Order not found.");
}

if ($order["status"] !== "delivered") {
    http_response_code(403);
    exit("Reviews are available after delivery.");
}

$existing = $pdo->prepare(
    "SELECT id FROM reviews WHERE order_id = ?"
);
$existing->execute([$orderId]);

if ($existing->fetchColumn()) {
    exit("You have already reviewed this order.");
}

if (empty($_SESSION["review_csrf_token"])) {
    $_SESSION["review_csrf_token"] =
        bin2hex(random_bytes(32));
}

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = (string)(
        $_POST["csrf_token"] ?? ""
    );

    if (!hash_equals(
        $_SESSION["review_csrf_token"],
        $token
    )) {
        $error = "Invalid security token.";
    } else {
        $rating = filter_var(
            $_POST["rating"] ?? null,
            FILTER_VALIDATE_INT
        );

        $comment = trim(
            (string)($_POST["comment"] ?? "")
        );

        if ($rating === false ||
            $rating < 1 || $rating > 5) {
            $error = "Choose a rating from 1 to 5.";
        } elseif (mb_strlen($comment) > 1000) {
            $error = "Review must be under 1000 characters.";
        } else {
            try {
                $pdo->beginTransaction();

                // Recheck order ownership and status
                // while holding a database row lock.
                $check = $pdo->prepare(
                    "SELECT id, restaurant_id
                     FROM orders
                     WHERE id = ?
                       AND user_id = ?
                       AND status = 'delivered'
                     FOR UPDATE"
                );
                $check->execute([
                    $orderId,
                    $userId
                ]);
                $eligible = $check->fetch(
                    PDO::FETCH_ASSOC
                );

                if (!$eligible) {
                    throw new RuntimeException(
                        "Order is no longer eligible."
                    );
                }

                $insert = $pdo->prepare(
                    "INSERT INTO reviews
                     (user_id, restaurant_id,
                      order_id, rating, comment)
                     VALUES (?, ?, ?, ?, ?)"
                );
                $insert->execute([
                    $userId,
                    (int)$eligible["restaurant_id"],
                    $orderId,
                    $rating,
                    $comment
                ]);

                $pdo->commit();

                header(
                    "Location: my_orders.php?reviewed=1",
                    true,
                    303
                );
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log(
                    "Review error: " .
                    $e->getMessage()
                );
                $error =
                    "Unable to submit review. " .
                    "It may already exist.";
            }
        }
    }
}

function reviewEscape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">
<title>Write a Review | FoodieExpress</title>
<link rel="stylesheet"
      href="assets/css/style.css">
<style>
body {
    background: #fff8f3;
    font-family: Arial, sans-serif;
}
.review-container {
    max-width: 560px;
    margin: 60px auto;
    padding: 30px;
    background: white;
    border-radius: 16px;
    box-shadow: 0 8px 28px #00000012;
}
.review-container h1 {
    margin-bottom: 10px;
}
.review-container textarea {
    width: 100%;
    box-sizing: border-box;
    min-height: 130px;
    padding: 14px;
    border: 1px solid #ddd;
    border-radius: 9px;
    resize: vertical;
    font: inherit;
}
.stars {
    display: flex;
    flex-direction: row-reverse;
    justify-content: flex-end;
    gap: 8px;
    margin: 20px 0;
}
.stars input {
    position: absolute;
    opacity: 0;
    width: 1px;
    height: 1px;
}
.stars label {
    cursor: pointer;
    font-size: 36px;
    color: #cbd5e1;
}
.stars label:hover,
.stars label:hover ~ label,
.stars input:checked ~ label {
    color: #f59e0b;
}
.stars input:focus-visible + label {
    outline: 2px solid #2563eb;
}
.submit-btn {
    width: 100%;
    padding: 14px;
    background: #ff641c;
    border: 0;
    border-radius: 9px;
    color: white;
    font-weight: bold;
    cursor: pointer;
    margin-top: 18px;
}
.error {
    background: #fee2e2;
    padding: 12px;
    border-radius: 8px;
    color: #991b1b;
}
@media (max-width: 600px) {
    .review-container {
        margin: 20px 12px;
        padding: 20px;
    }
}
</style>
</head>
<body>
<main class="review-container">
    <a href="my_orders.php">
        ← My Orders
    </a>

    <h1>⭐ Rate Your Experience</h1>

    <p>
        Restaurant:
        <strong><?= reviewEscape(
            $order["restaurant_name"]
        ) ?></strong>
    </p>

    <p>Order #<?= (int)$orderId ?></p>

    <?php if ($error !== ""): ?>
        <p class="error" role="alert">
            <?= reviewEscape($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST">
        <input
            type="hidden"
            name="csrf_token"
            value="<?= reviewEscape(
                $_SESSION["review_csrf_token"]
            ) ?>"
        >

        <p><strong>Select your rating:</strong></p>

        <div class="stars" role="group"
             aria-label="Restaurant rating">
            <?php for ($i = 5; $i >= 1; $i--): ?>
                <input
                    type="radio"
                    name="rating"
                    id="star<?= $i ?>"
                    value="<?= $i ?>"
                    required
                >
                <label
                    for="star<?= $i ?>"
                    title="<?= $i ?> stars"
                    aria-label="<?= $i ?> stars"
                >★</label>
            <?php endfor; ?>
        </div>

        <label for="comment">
            <strong>Your review (optional)</strong>
        </label>

        <textarea
            name="comment"
            id="comment"
            maxlength="1000"
            placeholder="Tell us about your experience..."
        ><?= reviewEscape(
            $_POST["comment"] ?? ""
        ) ?></textarea>

        <button class="submit-btn" type="submit">
            Submit Review
        </button>
    </form>
</main>
</body>
</html>
