
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

// Only allow POST requests.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: index.php");
    exit;
}

// Show a friendly error page.
function cartError($message, $status = 409) {
    http_response_code($status);

    $safeMessage = htmlspecialchars(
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
<title>Cart Notice | FoodieExpress</title>
<style>
body {
    margin: 0;
    background: #fff8f3;
    font-family: Arial, sans-serif;
    color: #182238;
}
.card {
    max-width: 520px;
    margin: 100px auto;
    padding: 35px;
    background: white;
    border-radius: 18px;
    text-align: center;
    box-shadow: 0 8px 30px #00000012;
}
h2 { color: #ff641c; }
p { line-height: 1.7; }
a {
    display: inline-block;
    margin: 10px 5px 0;
    padding: 13px 20px;
    background: #ff641c;
    color: white;
    text-decoration: none;
    border-radius: 8px;
}
.secondary { background: #182238; }
</style>
</head>
<body>
<div class="card">
<h2>FoodieExpress Cart</h2>
<p>' . $safeMessage . '</p>
<a href="cart.php">Review Cart</a>
<a class="secondary" href="index.php">
Explore Restaurants
</a>
</div>
</body>
</html>';
    exit;
}

// Validate the requested item.
$itemId = filter_input(
    INPUT_POST,
    "item_id",
    FILTER_VALIDATE_INT
);

if (!$itemId || $itemId < 1) {
    cartError("Invalid food item.", 400);
}

// Retrieve item and restaurant information.
$stmt = $pdo->prepare(
    "SELECT
        m.id,
        m.restaurant_id,
        m.name,
        m.price,
        m.is_available,
        r.name AS restaurant_name,
        r.is_active
     FROM menu_items m
     INNER JOIN restaurants r
        ON r.id = m.restaurant_id
     WHERE m.id = ?"
);

$stmt->execute([$itemId]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    cartError("Food item not found.", 404);
}

if ((int)$item["is_available"] !== 1) {
    cartError(
        "This food item is currently unavailable."
    );
}

if ((int)$item["is_active"] !== 1) {
    cartError(
        "This restaurant is not accepting orders."
    );
}

// Initialize cart if necessary.
if (
    !isset($_SESSION["cart"]) ||
    !is_array($_SESSION["cart"])
) {
    $_SESSION["cart"] = [];
}

$cart = $_SESSION["cart"];
$newRestaurantId = (int)$item["restaurant_id"];

// Check existing cart items.
$existingIds = [];

foreach ($cart as $existingId => $quantity) {
    if (
        ctype_digit((string)$existingId) &&
        (int)$existingId > 0 &&
        (int)$quantity > 0
    ) {
        $existingIds[] = (int)$existingId;
    }
}

if (!empty($existingIds)) {
    $placeholders = implode(
        ",",
        array_fill(0, count($existingIds), "?")
    );

    $check = $pdo->prepare(
        "SELECT DISTINCT restaurant_id
         FROM menu_items
         WHERE id IN ($placeholders)"
    );

    $check->execute($existingIds);

    $restaurantIds = $check->fetchAll(
        PDO::FETCH_COLUMN
    );

    // Reject missing or mixed restaurant items.
    if (count($restaurantIds) !== 1) {
        cartError(
            "Your cart contains items from different " .
            "restaurants or items that no longer exist. " .
            "Please review your cart."
        );
    }

    $existingRestaurantId =
        (int)$restaurantIds[0];

    if ($existingRestaurantId !== $newRestaurantId) {
        cartError(
            "Your cart already contains food from " .
            "another restaurant. Please complete or " .
            "clear your current cart before ordering " .
            "from " . $item["restaurant_name"] . "."
        );
    }
}

// Limit quantity to 99 per item.
$key = (string)$itemId;

$currentQuantity = (int)(
    $_SESSION["cart"][$key] ?? 0
);

if ($currentQuantity >= 99) {
    cartError(
        "Maximum quantity is 99 per food item."
    );
}

// Add item to the cart.
$_SESSION["cart"][$key] =
    $currentQuantity + 1;

// Redirect to cart.
header("Location: cart.php");
exit;

