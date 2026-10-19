<?php
require_once __DIR__ . "/config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function e($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$search = trim($_GET["search"] ?? "");

$sql = "SELECT * FROM restaurants
        WHERE is_active = 1";

$params = [];

if ($search !== "") {
    $sql .= " AND (
        name LIKE :name
        OR cuisine LIKE :cuisine
        OR location LIKE :location
    )";

    $term = "%" . $search . "%";

    $params = [
        "name" => $term,
        "cuisine" => $term,
        "location" => $term
    ];
}

$sql .= " ORDER BY id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$restaurants = $stmt->fetchAll(
    PDO::FETCH_ASSOC
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>FoodieExpress | Food Delivery</title>

    <link rel="stylesheet"
          href="assets/css/style.css">
</head>

<body>


<header class="navbar">
    <a href="index.php" class="logo">
        🍔 Foodie<span>Express</span>
    </a>

    <button
        type="button"
        class="menu-toggle"
        id="menuToggle"
        aria-label="Open navigation menu"
        aria-controls="mainNavigation"
        aria-expanded="false"
    >
        ☰
    </button>

    <nav id="mainNavigation" class="main-navigation">
        <a href="index.php">Home</a>
        <a href="#restaurants">Restaurants</a>
        <a href="#about">About</a>

        <?php if (!empty($_SESSION["user_id"])): ?>
            <a href="dashboard.php">My Account</a>
            <a href="cart.php">🛒 My Cart</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a href="register.php">Register</a>
        <?php endif; ?>
    </nav>

    <a class="login-btn" href="#restaurants">
        Explore Food
    </a>
</header>


<section class="hero">
    <div class="hero-content">
        <div class="tag">🚀 Fresh & Delicious</div>

        <h1>
            Delicious Food,
            <span>Delivered Fast.</span>
        </h1>

        <p>
            Discover delicious meals from your
            favorite restaurants in Peshawar.
        </p>

        <form action="index.php"
              method="GET" class="search-box">

            <input
                type="search"
                name="search"
                placeholder="Search restaurants or cuisines..."
                value="<?= e($search) ?>"
            >

            <button type="submit">
                Search
            </button>
        </form>
    </div>

    <div class="hero-image">
        <img
          src="https://images.unsplash.com/photo-1568901346375-23c9450c58cd?w=900"
          alt="Delicious burger"
        >
    </div>
</section>

<section class="features">
    <div>🚚 Fast Delivery</div>
    <div>🍽️ Fresh Food</div>
    <div>⭐ Great Selection</div>
    <div>💳 Easy Ordering</div>
</section>

<section class="restaurants-section"
         id="restaurants">

    <div class="section-heading">
        <div>
            <p class="eyebrow">EXPLORE & ENJOY</p>
            <h2>Popular Restaurants</h2>
        </div>

        <p>Discover your next favorite meal.</p>
    </div>

    <div class="restaurant-grid">

    <?php foreach ($restaurants as $r): ?>

        <article class="restaurant-card">

            <img
                src="<?= e($r["image_url"]) ?>"
                alt="<?= e($r["name"]) ?>"
                loading="lazy"
            >

            <div class="card-body">

                <span class="cuisine">
                    <?= e($r["cuisine"]) ?>
                </span>

                <h3><?= e($r["name"]) ?></h3>

                <p>📍 <?= e($r["location"]) ?></p>

                <div class="card-footer">
                    <span>
                        🚚 Rs.
                        <?= number_format(
                            (float)$r["delivery_fee"],
                            0
                        ) ?>
                    </span>

                    <span>
                        ⏱ <?= (int)$r["delivery_minutes"] ?>
                        min
                    </span>
                </div>

                <a class="view-btn"
                   href="menu.php?id=<?= (int)$r["id"] ?>">
                    View Menu →
                </a>

            </div>
        </article>

    <?php endforeach; ?>

    <?php if (empty($restaurants)): ?>
        <p>No restaurants found.</p>
    <?php endif; ?>

    </div>
</section>

<section class="about" id="about">
    <h2>Why FoodieExpress?</h2>
    <p>
        FoodieExpress helps you explore
        restaurants, discover meals, and
        enjoy a simple food ordering experience.
    </p>
</section>

<footer>
    <h3>🍔 FoodieExpress</h3>
    <p>Made with ❤️ in Peshawar</p>
    <small>
        © <?= date("Y") ?> FoodieExpress.
        All rights reserved.
    </small>

</footer>

<!-- Mobile Navigation -->
<script>
document.addEventListener("DOMContentLoaded", function () {
    const button = document.getElementById("menuToggle");
    const navigation = document.getElementById("mainNavigation");

    if (!button || !navigation) return;

    function closeMenu() {
        navigation.classList.remove("is-open");
        button.setAttribute("aria-expanded", "false");
        button.setAttribute("aria-label", "Open navigation menu");
        button.textContent = "☰";
    }

    button.addEventListener("click", function () {
        const isOpen = navigation.classList.toggle("is-open");

        button.setAttribute("aria-expanded", String(isOpen));
        button.setAttribute(
            "aria-label",
            isOpen ? "Close navigation menu" : "Open navigation menu"
        );

        button.textContent = isOpen ? "✕" : "☰";
    });

    navigation.querySelectorAll("a").forEach(function (link) {
        link.addEventListener("click", closeMenu);
    });

    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closeMenu();
    });

    window.addEventListener("resize", function () {
        if (window.innerWidth > 768) closeMenu();
    });
});
</script>

</body>
</html>
