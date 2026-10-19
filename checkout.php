
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();
// Security token for checkout
if (empty($_SESSION["checkout_csrf"])) {
    $_SESSION["checkout_csrf"] =
        bin2hex(random_bytes(32));
}

// Single-use token to prevent duplicate orders
if (empty($_SESSION["checkout_submission_token"])) {
    $_SESSION["checkout_submission_token"] =
        bin2hex(random_bytes(32));
}

function checkoutEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function checkoutMoney($cents) {
    return number_format($cents / 100, 2);
}

$cart = $_SESSION["cart"] ?? [];
$items = [];
$error = "";
$subtotalCents = 0;
$deliveryFeeCents = 0;
$totalCents = 0;
$restaurantName = "";

if (!is_array($cart) || empty($cart)) {
    header("Location: cart.php");
    exit;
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
        $error = "Your cart contains an invalid quantity.";
        break;
    }

    $quantities[(int)$id] = $validQuantity;
}

if ($error === "") {
    $ids = array_keys($quantities);
    $placeholders = implode(
        ",",
        array_fill(0, count($ids), "?")
    );

    $stmt = $pdo->prepare(
        "SELECT
            m.id,
            m.name,
            m.price,
            m.restaurant_id,
            m.is_available,
            r.name AS restaurant_name,
            r.delivery_fee,
            r.is_active
         FROM menu_items m
         INNER JOIN restaurants r
            ON m.restaurant_id = r.id
         WHERE m.id IN ($placeholders)
         ORDER BY m.id"
    );

    $stmt->execute($ids);
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($items) !== count($ids)) {
        $error = "Some food items no longer exist.";
    }
}

if ($error === "") {
    $restaurantId = (int)$items[0]["restaurant_id"];
    $restaurantName = $items[0]["restaurant_name"];

    foreach ($items as $item) {
        if ((int)$item["restaurant_id"] !== $restaurantId) {
            $error =
                "Please order from one restaurant at a time.";
            break;
        }

        if (
            (int)$item["is_available"] !== 1 ||
            (int)$item["is_active"] !== 1
        ) {
            $error =
                "Some food items or their restaurant are unavailable.";
            break;
        }

        $priceCents = (int)round(
            (float)$item["price"] * 100
        );

        $subtotalCents +=
            $priceCents * $quantities[(int)$item["id"]];
    }

    if ($error === "") {
        $deliveryFeeCents = (int)round(
            (float)$items[0]["delivery_fee"] * 100
        );

        $totalCents =
            $subtotalCents + $deliveryFeeCents;
    }
}

$canCheckout = $error === "";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Secure Checkout | FoodieExpress</title>

    <link rel="stylesheet"
          href="assets/css/style.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #fff8f3;
            color: #202638;
            font-family: Arial, sans-serif;
        }

        .checkout-container {
            max-width: 760px;
            margin: 45px auto;
            padding: 32px;
            background: white;
            border-radius: 18px;
            box-shadow: 0 8px 30px #0000000d;
        }

        .subtitle {
            color: #667085;
            line-height: 1.6;
        }

        .order-summary {
            background: #fff4ed;
            padding: 23px;
            border-radius: 13px;
            margin: 25px 0;
        }

        .order-summary h2 {
            margin-top: 0;
        }

        .restaurant-name {
            color: #ff641c;
            font-weight: bold;
            margin-bottom: 18px;
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 10px 0;
        }

        .summary-row.total {
            font-size: 21px;
            font-weight: bold;
            color: #ff641c;
            border-top: 1px solid #ffd8c1;
            margin-top: 12px;
            padding-top: 18px;
        }

        .checkout-container label {
            display: block;
            font-weight: bold;
            margin: 19px 0 8px;
        }

        .checkout-container input:not([type="hidden"]),
        .checkout-container textarea {
            width: 100%;
            padding: 13px;
            border: 1px solid #d7dce4;
            border-radius: 9px;
            font: inherit;
        }

        .checkout-container textarea {
            min-height: 100px;
            resize: vertical;
        }

        .payment-box {
            background: #f6f7fb;
            border: 1px solid #e8eaf0;
            padding: 16px;
            border-radius: 10px;
            margin: 18px 0;
        }

        .checkout-button,
        .back-button {
            display: inline-block;
            border: none;
            border-radius: 9px;
            background: #ff641c;
            color: white;
            padding: 15px 22px;
            font-size: 16px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
        }

        .checkout-button {
            width: 100%;
            margin-top: 12px;
        }

        .checkout-button:hover,
        .back-button:hover {
            background: #e95512;
        }

        .error-box {
            background: #fff0f0;
            color: #9c2222;
            border: 1px solid #ffd0d0;
            border-radius: 12px;
            padding: 20px;
            margin-top: 25px;
        }

        .security-note {
            color: #667085;
            text-align: center;
            font-size: 13px;
            margin-top: 17px;
        }

        @media (max-width: 600px) {
            .checkout-container {
                margin: 15px;
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<main class="checkout-container">

    <h1>🛒 Secure Checkout</h1>

    <p class="subtitle">
        Review your order and enter your delivery details.
    </p>

    <?php if (!$canCheckout): ?>

        <div class="error-box">
            <h2>Order Needs Attention</h2>

            <p>
                <?= checkoutEscape($error) ?>
            </p>

            <p>
                Please review your cart before continuing.
            </p>

            <a href="cart.php" class="back-button">
                Review Cart
            </a>
        </div>

    <?php else: ?>

        <section class="order-summary">

            <h2>📦 Order Summary</h2>

            <p class="restaurant-name">
                <?= checkoutEscape($restaurantName) ?>
            </p>

            <?php foreach ($items as $item): ?>

                <?php
                    $itemId = (int)$item["id"];
                    $quantity = $quantities[$itemId];
                    $lineCents = (int)round(
                        (float)$item["price"] * 100
                    ) * $quantity;
                ?>

                <div class="summary-row">

                    <span>
                        <?= checkoutEscape($item["name"]) ?>
                        × <?= $quantity ?>
                    </span>

                    <strong>
                        Rs. <?= checkoutMoney($lineCents) ?>
                    </strong>

                </div>

            <?php endforeach; ?>

            <hr>

            <div class="summary-row">
                <span>Subtotal</span>

                <strong>
                    Rs. <?= checkoutMoney($subtotalCents) ?>
                </strong>
            </div>

            <div class="summary-row">
                <span>Delivery Fee</span>

                <strong>
                    Rs. <?= checkoutMoney($deliveryFeeCents) ?>
                </strong>
            </div>

            <div class="summary-row total">
                <span>Total Payable</span>

                <span>
                    Rs. <?= checkoutMoney($totalCents) ?>
                </span>
            </div>

        </section>

        <form
            action="place_order.php"
            method="POST"
        >
        <input
    type="hidden"
    name="submission_token"
    value="<?= checkoutEscape(
        $_SESSION["checkout_submission_token"]
    ) ?>"
>
<input
    type="hidden"
    name="csrf_token"
    value="<?= checkoutEscape(
        $_SESSION["checkout_csrf"]
    ) ?>"
>

            <input
                type="hidden"
                name="expected_subtotal"
                value="<?= number_format(
                    $subtotalCents / 100,
                    2,
                    ".",
                    ""
                ) ?>"
            >

            <label for="name">
                Full Name *
            </label>

            <input
                type="text"
                id="name"
                name="name"
                maxlength="100"
                autocomplete="name"
                required
            >

            <label for="phone">
                Phone Number *
            </label>

            <input
                type="tel"
                id="phone"
                name="phone"
                maxlength="20"
                autocomplete="tel"
                required
            >

            <label for="address">
                Delivery Address *
            </label>

            <textarea
                id="address"
                name="address"
                maxlength="500"
                autocomplete="street-address"
                required
            ></textarea>

            <label>Payment Method</label>

            <div class="payment-box">
                💵 Cash on Delivery
                <p class="subtitle">
                    Pay when your order arrives.
                </p>
            </div>

            <input
                type="hidden"
                name="payment_method"
                value="cod"
            >

            <button
                type="submit"
                class="checkout-button"
            >
                Place Order — Rs.
                <?= checkoutMoney($totalCents) ?>
                →
            </button>

            <p class="security-note">
                Your order is verified again before
                being saved.
            </p>

        </form>

        <p>
            <a href="cart.php">
                ← Return to Cart
            </a>
        </p>

    <?php endif; ?>

</main>

</body>
</html>
