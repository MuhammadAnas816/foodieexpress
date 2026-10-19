
<?php
require_once __DIR__ . "/config/database.php";

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(400);
    exit("Invalid restaurant ID.");
}

$stmt = $pdo->prepare(
    "SELECT * FROM restaurants
     WHERE id = ? AND is_active = 1"
);
$stmt->execute([$id]);
$restaurant = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$restaurant) {
    http_response_code(404);
    exit("Restaurant not found.");
}

$stmt = $pdo->prepare(
    "SELECT * FROM menu_items
     WHERE restaurant_id = ?
     ORDER BY is_available DESC, name ASC"
);
$stmt->execute([$id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title><?= e($restaurant["name"]) ?> | FoodieExpress</title>

    <link rel="stylesheet"
          href="assets/css/style.css">

    <style>
        .menu-status {
            display: inline-block;
            margin: 12px 0;
            padding: 8px 13px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: bold;
        }

        .menu-status.available {
            color: #166534;
            background: #dcfce7;
        }

        .menu-status.unavailable {
            color: #991b1b;
            background: #fee2e2;
        }

        .food-unavailable {
            opacity: 0.65;
        }

        .food-unavailable img {
            filter: grayscale(70%);
        }

        .unavailable-btn {
            background: #9ca3af !important;
            color: white !important;
            cursor: not-allowed;
            border: none;
            padding: 12px 18px;
            border-radius: 8px;
        }

        .menu-placeholder {
            height: 190px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff0e6;
            font-size: 65px;
        }
    </style>
</head>

<body>

<header class="navbar">
    <a href="index.php" class="logo">
        🍔 Foodie<span>Express</span>
    </a>

    <nav>
        <a href="index.php">Home</a>
        <a href="index.php#restaurants">Restaurants</a>
        <a href="cart.php">🛒 Cart</a>
    </nav>
</header>

<section class="restaurants-section">

    <div class="section-heading">
        <div>
            <p class="eyebrow">EXPLORE OUR MENU</p>

            <h2><?= e($restaurant["name"]) ?></h2>

            <p>
                📍 <?= e($restaurant["location"]) ?>
            </p>
        </div>
    </div>

    <div class="restaurant-grid">

        <?php foreach ($items as $item): ?>

            <?php
                $available =
                    (int)$item["is_available"] === 1;

                $image = trim(
                    (string)($item["image_url"] ?? "")
                );

                $scheme = strtolower(
                    (string)parse_url(
                        $image,
                        PHP_URL_SCHEME
                    )
                );

                $validImage =
                    filter_var($image, FILTER_VALIDATE_URL) &&
                    in_array($scheme, ["http", "https"], true);
            ?>

            <article class="restaurant-card
                <?= !$available ? 'food-unavailable' : '' ?>">

                <?php if ($validImage): ?>
                    <img
                        src="<?= e($image) ?>"
                        alt="<?= e($item["name"]) ?>"
                        loading="lazy"
                    >
                <?php else: ?>
                    <div class="menu-placeholder">🍔</div>
                <?php endif; ?>

                <div class="card-body">

                    <h3><?= e($item["name"]) ?></h3>

                    <p>
                        <?= e($item["description"]) ?>
                    </p>

                    <h3>
                        Rs. <?= number_format(
                            (float)$item["price"],
                            0
                        ) ?>
                    </h3>

                    <?php if ($available): ?>

                        <span class="menu-status available">
                            ✓ Available
                        </span>

                        <form
                            action="add_to_cart.php"
                            method="POST"
                        >
                            <input
                                type="hidden"
                                name="item_id"
                                value="<?= (int)$item["id"] ?>"
                            >

                            <button
                                type="submit"
                                class="view-btn"
                            >
                                🛒 Add to Cart
                            </button>
                        </form>

                    <?php else: ?>

                        <span class="menu-status unavailable">
                            ✕ Currently Unavailable
                        </span>

                        <div>
                            <button
                                type="button"
                                class="unavailable-btn"
                                disabled
                            >
                                Not Available
                            </button>
                        </div>

                    <?php endif; ?>

                </div>
            </article>

        <?php endforeach; ?>

        <?php if (empty($items)): ?>
            <p>No menu items available yet.</p>
        <?php endif; ?>

    </div>
</section>

<footer>
    <h3>🍔 FoodieExpress</h3>
    <p>Fresh food, delivered fast.</p>
</footer>

</body>
</html>
