<?php
session_start();

require_once __DIR__ . "/config/database.php";

$cart = $_SESSION["cart"] ?? [];
$items = [];
$total = 0;

if (!empty($cart)) {
    $ids = array_values(array_filter(
        array_map("intval", array_keys($cart)),
        fn($id) => $id > 0
    ));

    if ($ids) {
        $placeholders = implode(
            ",",
            array_fill(0, count($ids), "?")
        );

        $stmt = $pdo->prepare(
            "SELECT id, name, price
             FROM menu_items
             WHERE id IN ($placeholders)"
        );

        $stmt->execute($ids);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>My Cart | FoodieExpress</title>

    <link rel="stylesheet"
          href="assets/css/style.css">

    <style>
        .cart-container {
            max-width: 900px;
            margin: 50px auto;
            padding: 30px;
            background: white;
            border-radius: 16px;
        }

        .cart-item {
            padding: 20px 0;
            border-bottom: 1px solid #eee;
        }

        .cart-total {
            font-size: 24px;
            font-weight: bold;
            margin-top: 25px;
        }

        .cart-button {
            display: inline-block;
            padding: 14px 25px;
            background: #ff641c;
            color: white;
            text-decoration: none;
            border-radius: 8px;
            margin-top: 20px;
        }
    </style>
</head>

<body>

<div class="cart-container">

    <h1>🛒 My Shopping Cart</h1>

    <?php if (empty($items)): ?>

        <p>Your cart is empty.</p>

    <?php else: ?>

        <?php foreach ($items as $item): ?>

            <?php
            $quantity = (int)(
                $cart[(string)$item["id"]] ?? 0
            );

            $subtotal =
                (float)$item["price"] * $quantity;

            $total += $subtotal;
            ?>

            <div class="cart-item">

                <h3>
                    <?= htmlspecialchars(
                        $item["name"],
                        ENT_QUOTES,
                        "UTF-8"
                    ) ?>
                </h3>

                <form action="update_cart.php" method="POST">
    <input type="hidden"
           name="item_id"
           value="<?= (int)$item['id'] ?>">

    <p>Quantity: <?= $quantity ?></p>

    <button type="submit" name="action"
            value="decrease">−</button>

    <button type="submit" name="action"
            value="increase">+</button>

    <button type="submit" name="action"
            value="remove">🗑 Remove</button>
</form>

                <p>
                    Price: Rs.
                    <?= number_format(
                        (float)$item["price"],
                        2
                    ) ?>
                </p>

                <strong>
                    Subtotal: Rs.
                    <?= number_format($subtotal, 2) ?>
                </strong>

            </div>

        <?php endforeach; ?>

        <div class="cart-total">
            Total: Rs.
            <?= number_format($total, 2) ?>
        </div>

    <?php endif; ?>



    <a href="index.php" class="cart-button">
        ← Continue Shopping

        <?php if (!empty($items)): ?>
    <a href="checkout.php" class="cart-button">
        Proceed to Checkout →
    </a>
<?php endif; ?>
    </a>

</div>

</body>
</html>