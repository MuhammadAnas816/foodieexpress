
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: checkout.php");
    exit;
}

function orderError($message, $status = 400) {
    http_response_code($status);
    $safe = htmlspecialchars(
        $message,
        ENT_QUOTES,
        "UTF-8"
    );
    echo '<!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport"
              content="width=device-width, initial-scale=1">
        <title>Checkout | FoodieExpress</title>
        <style>
            body {
                font-family: Arial, sans-serif;
                background: #fff8f3;
                margin: 0;
                padding: 25px;
            }
            .box {
                max-width: 520px;
                margin: 80px auto;
                padding: 35px;
                background: white;
                border-radius: 16px;
                text-align: center;
                box-shadow: 0 6px 24px #00000012;
            }
            h2 { color: #dc4523; }
            p { line-height: 1.7; }
            a {
                display: inline-block;
                background: #ff641c;
                color: white;
                padding: 13px 22px;
                border-radius: 8px;
                text-decoration: none;
                margin-top: 15px;
            }
        </style>
    </head>
    <body>
        <div class="box">
            <h2>Unable to Place Order</h2>
            <p>' . $safe . '</p>
            <a href="cart.php">Review Cart</a>
        </div>
    </body>
    </html>';
    exit;
}

// Verify checkout CSRF token.
$csrf = $_POST["csrf_token"] ?? "";
$sessionCsrf = $_SESSION["checkout_csrf"] ?? "";

if (
    !is_string($csrf) ||
    !is_string($sessionCsrf) ||
    $sessionCsrf === "" ||
    !hash_equals($sessionCsrf, $csrf)
) {
    orderError(
        "Invalid checkout security token. Refresh checkout.",
        403
    );
}

// Verify single-use submission token.
$submissionToken = $_POST["submission_token"] ?? "";
$sessionToken =
    $_SESSION["checkout_submission_token"] ?? "";

if (
    !is_string($submissionToken) ||
    !preg_match('/\A[a-f0-9]{64}\z/D', $submissionToken) ||
    !is_string($sessionToken) ||
    !hash_equals($sessionToken, $submissionToken)
) {
    orderError(
        "This checkout has expired or was already submitted.",
        409
    );
}

// Validate customer information.
$name = trim((string)($_POST["name"] ?? ""));
$phone = trim((string)($_POST["phone"] ?? ""));
$address = trim((string)($_POST["address"] ?? ""));
$paymentMethod = $_POST["payment_method"] ?? "";

if (
    $name === "" ||
    $phone === "" ||
    $address === "" ||
    $paymentMethod !== "cod" ||
    strlen($name) > 100 ||
    strlen($phone) > 20 ||
    strlen($address) > 500
) {
    orderError("Please enter valid delivery details.");
}

// Validate cart.
$cart = $_SESSION["cart"] ?? [];

if (!is_array($cart) || empty($cart)) {
    orderError("Your cart is empty.");
}

$quantities = [];

foreach ($cart as $id => $quantity) {
    $validQuantity = filter_var(
        $quantity,
        FILTER_VALIDATE_INT
    );

    if (
        !ctype_digit((string)$id) ||
        (int)$id < 1 ||
        $validQuantity === false ||
        $validQuantity < 1 ||
        $validQuantity > 99
    ) {
        orderError("Your cart contains an invalid item.");
    }

    $quantities[(int)$id] = $validQuantity;
}

$ids = array_keys($quantities);
sort($ids, SORT_NUMERIC);

try {
    $pdo->beginTransaction();

    $placeholders = implode(
        ",",
        array_fill(0, count($ids), "?")
    );

    // Lock food items and verify availability.
    $stmt = $pdo->prepare(
        "SELECT
            id,
            restaurant_id,
            price,
            is_available
         FROM menu_items
         WHERE id IN ($placeholders)
         ORDER BY id
         FOR UPDATE"
    );

    $stmt->execute($ids);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($items) !== count($ids)) {
        throw new RuntimeException(
            "Some food items no longer exist."
        );
    }

    $restaurantId = (int)$items[0]["restaurant_id"];
    $subtotalCents = 0;

    foreach ($items as $item) {
        if ((int)$item["is_available"] !== 1) {
            throw new RuntimeException(
                "Some food items are unavailable."
            );
        }

        if (
            (int)$item["restaurant_id"] !==
            $restaurantId
        ) {
            throw new RuntimeException(
                "Please order from one restaurant at a time."
            );
        }

        $itemId = (int)$item["id"];
        $priceCents = (int)round(
            (float)$item["price"] * 100
        );

        $subtotalCents +=
            $priceCents * $quantities[$itemId];
    }

    // Lock and validate restaurant.
    $stmt = $pdo->prepare(
        "SELECT id, delivery_fee, is_active
         FROM restaurants
         WHERE id = ?
         FOR UPDATE"
    );

    $stmt->execute([$restaurantId]);
    $restaurant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (
        !$restaurant ||
        (int)$restaurant["is_active"] !== 1
    ) {
        throw new RuntimeException(
            "This restaurant is currently unavailable."
        );
    }

    $deliveryFeeCents = (int)round(
        (float)$restaurant["delivery_fee"] * 100
    );

    $totalCents =
        $subtotalCents + $deliveryFeeCents;

    $subtotal = number_format(
        $subtotalCents / 100, 2, ".", ""
    );

    $deliveryFee = number_format(
        $deliveryFeeCents / 100, 2, ".", ""
    );

    $total = number_format(
        $totalCents / 100, 2, ".", ""
    );

    // Check subtotal shown on checkout page.
    $expected = $_POST["expected_subtotal"] ?? null;

    if (
        !is_string($expected) ||
        !preg_match(
            '/\A\d{1,8}(?:\.\d{1,2})?\z/D',
            $expected
        )
    ) {
        throw new RuntimeException(
            "Invalid checkout amount. Refresh checkout."
        );
    }

    $expectedCents =
        (int)round((float)$expected * 100);

    if ($expectedCents !== $subtotalCents) {
        throw new RuntimeException(
            "Food prices changed. Please review your cart."
        );
    }

    $deliveryAddress =
        "Name: " . $name . "\n" .
        "Phone: " . $phone . "\n" .
        "Address: " . $address;

    // Save order WITH unique submission token.
    $stmt = $pdo->prepare(
        "INSERT INTO orders
         (
            user_id,
            restaurant_id,
            delivery_address,
            status,
            subtotal,
            delivery_fee,
            total,
            submission_token
         )
         VALUES (?, ?, ?, 'pending', ?, ?, ?, ?)"
    );

    $stmt->execute([
        (int)$_SESSION["user_id"],
        $restaurantId,
        $deliveryAddress,
        $subtotal,
        $deliveryFee,
        $total,
        $submissionToken
    ]);

    $orderId = (int)$pdo->lastInsertId();

    // Save ordered food items.
    $stmt = $pdo->prepare(
        "INSERT INTO order_items
         (
            order_id,
            menu_item_id,
            quantity,
            unit_price
         )
         VALUES (?, ?, ?, ?)"
    );

    foreach ($items as $item) {
        $itemId = (int)$item["id"];

        $stmt->execute([
            $orderId,
            $itemId,
            $quantities[$itemId],
            number_format(
                (float)$item["price"], 2, ".", ""
            )
        ]);
    }

    // Save Cash on Delivery payment.
    $stmt = $pdo->prepare(
        "INSERT INTO payments
         (order_id, method, status, amount)
         VALUES (?, 'cod', 'pending', ?)"
    );

    $stmt->execute([$orderId, $total]);

    // Record initial tracking history.
    $stmt = $pdo->prepare(
        "INSERT INTO order_status_history
         (order_id, status)
         VALUES (?, 'pending')"
    );

    $stmt->execute([$orderId]);

    // Commit all records together.
    $pdo->commit();

    // Consume submission token and clear cart.
    unset(
        $_SESSION["cart"],
        $_SESSION["checkout_submission_token"]
    );

    header(
        "Location: order_success.php?id=" . $orderId
    );
    exit;

} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    orderError($e->getMessage(), 409);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // MySQL duplicate unique-key error.
    if (
        $e->getCode() === "23000" &&
        isset($e->errorInfo[1]) &&
        (int)$e->errorInfo[1] === 1062
    ) {
        orderError(
            "This checkout has already been submitted.",
            409
        );
    }

    error_log(
        "FoodieExpress checkout error: " .
        $e->getMessage()
    );

    orderError(
        "Unable to process your order. Please try again.",
        500
    );

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        "FoodieExpress checkout error: " .
        $e->getMessage()
    );

    orderError(
        "Something went wrong. Please try again.",
        500
    );
}
