
<?php
require_once __DIR__ . "/config/database.php";

// Safely display text in HTML.
function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

// Get restaurant ID from URL.
$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id < 1) {
    http_response_code(400);
    exit("Invalid restaurant ID.");
}

// Get active restaurant.
$stmt = $pdo->prepare(
    "SELECT *
     FROM restaurants
     WHERE id = ?
       AND is_active = 1"
);

$stmt->execute([$id]);

$restaurant = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$restaurant) {
    http_response_code(404);
    exit("Restaurant not found.");
}

// Get restaurant menu items.
$stmt = $pdo->prepare(
    "SELECT *
     FROM menu_items
     WHERE restaurant_id = ?
     ORDER BY is_available DESC, name ASC"
);

$stmt->execute([$id]);

$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate average restaurant rating.
$ratingStmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_reviews,
        COALESCE(AVG(rating), 0) AS average_rating
     FROM reviews
     WHERE restaurant_id = ?
       AND order_id IS NOT NULL"
);

$ratingStmt->execute([$id]);

$ratingData = $ratingStmt->fetch(PDO::FETCH_ASSOC);

$totalReviews = (int)$ratingData["total_reviews"];
$averageRating = (float)$ratingData["average_rating"];

// Fetch customer reviews linked to orders.
$reviewsStmt = $pdo->prepare(
    "SELECT
        rv.id,
        rv.rating,
        rv.comment,
        rv.created_at,
        u.full_name AS customer_name
     FROM reviews rv
     INNER JOIN users u
         ON u.id = rv.user_id
     INNER JOIN orders o
         ON o.id = rv.order_id
        AND o.user_id = rv.user_id
        AND o.restaurant_id = rv.restaurant_id
        AND o.status = 'delivered'
     WHERE rv.restaurant_id = ?
     ORDER BY rv.created_at DESC, rv.id DESC"
);

$reviewsStmt->execute([$id]);

$reviews = $reviewsStmt->fetchAll(PDO::FETCH_ASSOC);

// Format the rating for display.
$ratingText = number_format(
    $averageRating,
    1
);

?>
<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>
    <?= e($restaurant["name"]) ?>
    | FoodieExpress
</title>

<link
    rel="stylesheet"
    href="assets/css/style.css"
>

<style>

/* Existing menu styles */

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

/* Restaurant rating summary */

.rating-summary {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 12px;
    margin-top: 16px;
}

.rating-number {
    font-size: 25px;
    font-weight: bold;
    color: #172033;
}

.rating-stars {
    color: #f59e0b;
    font-size: 24px;
    letter-spacing: 2px;
}

.rating-count {
    color: #64748b;
    font-size: 14px;
}

/* Reviews section */

.reviews-section {
    max-width: 1150px;
    margin: 30px auto 70px;
    padding: 20px;
}

.reviews-heading {
    margin-bottom: 25px;
}

.reviews-heading h2 {
    font-size: 30px;
    color: #172033;
    margin-bottom: 8px;
}

.reviews-heading p {
    color: #64748b;
}

.reviews-grid {
    display: grid;
    grid-template-columns:
        repeat(2, minmax(0, 1fr));
    gap: 22px;
}

.review-card {
    background: white;
    border-radius: 15px;
    padding: 24px;
    box-shadow: 0 6px 24px #0000000d;
    border: 1px solid #f1f5f9;
}

.review-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 15px;
}

.review-customer {
    font-size: 17px;
    font-weight: bold;
    color: #172033;
}

.review-date {
    color: #64748b;
    font-size: 13px;
    margin-top: 6px;
}

.review-stars {
    color: #f59e0b;
    font-size: 19px;
    letter-spacing: 2px;
}

.review-comment {
    color: #475569;
    font-size: 15px;
    line-height: 1.8;
    overflow-wrap: anywhere;
    white-space: pre-wrap;
}

.verified-badge {
    display: inline-block;
    background: #dcfce7;
    color: #166534;
    border-radius: 20px;
    padding: 7px 12px;
    font-size: 12px;
    font-weight: bold;
    margin-top: 14px;
}

.no-reviews {
    padding: 28px;
    background: white;
    border-radius: 12px;
    color: #64748b;
    text-align: center;
    box-shadow: 0 5px 20px #0000000a;
}

.review-divider {
    border: 0;
    border-top: 1px solid #e5e7eb;
    margin: 20px 0;
}

/* Responsive layout */

@media (max-width: 768px) {

    .reviews-grid {
        grid-template-columns: 1fr;
    }

    .reviews-section {
        padding: 15px;
    }

    .reviews-heading h2 {
        font-size: 25px;
    }

    .review-card {
        padding: 20px;
    }

    .rating-summary {
        gap: 8px;
    }

    .rating-stars {
        font-size: 20px;
    }

}

</style>

</head>

<body>

<!-- NAVIGATION -->

<header class="navbar">

    <a href="index.php" class="logo">
        🍔 Foodie<span>Express</span>
    </a>

    <nav>

        <a href="index.php">
            Home
        </a>

        <a href="index.php#restaurants">
            Restaurants
        </a>

        <a href="cart.php">
            🛒 Cart
        </a>

    </nav>

</header>


<!-- RESTAURANT INFORMATION -->

<section class="restaurants-section">

    <div class="section-heading">

        <div>

            <p class="eyebrow">
                EXPLORE OUR MENU
            </p>

            <h2>
                <?= e($restaurant["name"]) ?>
            </h2>

            <p>
                📍 <?= e($restaurant["location"]) ?>
            </p>

            <!-- NEW RESTAURANT RATING -->

            <div class="rating-summary">

                <?php if ($totalReviews > 0): ?>

                    <span class="rating-number">
                        <?= $ratingText ?>/5
                    </span>

                    <span
                        class="rating-stars"
                        aria-label="<?= e($ratingText) ?> out of 5 stars"
                    >
                        <?php
                        $roundedRating = (int)round(
                            $averageRating
                        );

                        for ($i = 1; $i <= 5; $i++) {
                            echo $i <= $roundedRating
                                ? "★"
                                : "☆";
                        }
                        ?>
                    </span>

                    <span class="rating-count">

                        <?= $totalReviews ?>

                        <?= $totalReviews === 1
                            ? "review"
                            : "reviews" ?>

                    </span>

                <?php else: ?>

                    <span class="rating-count">
                        ☆ No ratings yet
                    </span>

                <?php endif; ?>

            </div>

        </div>

    </div>


    <!-- RESTAURANT MENU -->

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
                filter_var(
                    $image,
                    FILTER_VALIDATE_URL
                ) &&
                in_array(
                    $scheme,
                    ["http", "https"],
                    true
                );

            ?>

            <article class="restaurant-card
                <?= !$available
                    ? 'food-unavailable'
                    : '' ?>">

                <?php if ($validImage): ?>

                    <img
                        src="<?= e($image) ?>"
                        alt="<?= e($item["name"]) ?>"
                        loading="lazy"
                    >

                <?php else: ?>

                    <div class="menu-placeholder">
                        🍔
                    </div>

                <?php endif; ?>


                <div class="card-body">

                    <h3>
                        <?= e($item["name"]) ?>
                    </h3>

                    <p>
                        <?= e($item["description"]) ?>
                    </p>

                    <h3>
                        Rs.
                        <?= number_format(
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

            <p>
                No menu items available yet.
            </p>

        <?php endif; ?>

    </div>

</section>


<!-- CUSTOMER REVIEWS -->

<section class="reviews-section" id="reviews">

    <div class="reviews-heading">

        <p class="eyebrow">
            CUSTOMER FEEDBACK
        </p>

        <h2>
            ⭐ Customer Reviews
        </h2>

        <p>
            Read what customers say about
            <?= e($restaurant["name"]) ?>.
        </p>

    </div>


    <?php if (!empty($reviews)): ?>

        <div class="reviews-grid">

            <?php foreach ($reviews as $review): ?>

                <?php

                $stars = max(
                    1,
                    min(5, (int)$review["rating"])
                );

                $reviewDate = date(
                    "d M Y",
                    strtotime(
                        $review["created_at"]
                    )
                );

                ?>

                <article class="review-card">

                    <div class="review-header">

                        <div>

                            <div class="review-customer">
                                <?= e(
                                    $review["customer_name"]
                                ) ?>
                            </div>

                            <div class="review-date">
                                <?= e($reviewDate) ?>
                            </div>

                        </div>

                        <div
                            class="review-stars"
                            aria-label="<?= $stars ?> out of 5 stars"
                        >
                            <?= str_repeat(
                                "★",
                                $stars
                            ) ?>

                            <?= str_repeat(
                                "☆",
                                5 - $stars
                            ) ?>
                        </div>

                    </div>


                    <?php if (
                        trim(
                            (string)$review["comment"]
                        ) !== ""
                    ): ?>

                        <div class="review-comment"><?= e(
                            $review["comment"]
                        ) ?></div>

                    <?php else: ?>

                        <p class="review-comment">
                            Customer submitted a star rating
                            without a written comment.
                        </p>

                    <?php endif; ?>


                    <span class="verified-badge">
                        ✓ Verified Order
                    </span>

                </article>

            <?php endforeach; ?>

        </div>

    <?php else: ?>

        <div class="no-reviews">

            <h3>
                No customer reviews yet
            </h3>

            <p>
                Be the first to share your
                experience after receiving
                an order!
            </p>

        </div>

    <?php endif; ?>

</section>


<!-- FOOTER -->

<footer>

    <h3>
        🍔 FoodieExpress
    </h3>

    <p>
        Fresh food, delivered fast.
    </p>

</footer>

</body>
</html>
