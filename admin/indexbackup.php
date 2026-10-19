
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

// Verify administrator privileges.
$stmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$stmt->execute([
    (int)$_SESSION["user_id"]
]);

if ($stmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

// Dashboard statistics.
$totalOrders = (int)$pdo->query(
    "SELECT COUNT(*) FROM orders"
)->fetchColumn();

$pendingOrders = (int)$pdo->query(
    "SELECT COUNT(*) FROM orders
     WHERE status = 'pending'"
)->fetchColumn();

$totalCustomers = (int)$pdo->query(
    "SELECT COUNT(*) FROM users
     WHERE role = 'customer'"
)->fetchColumn();

$totalOrderValue = (float)$pdo->query(
    "SELECT COALESCE(SUM(total), 0)
     FROM orders"
)->fetchColumn();

$totalRestaurants = (int)$pdo->query(
    "SELECT COUNT(*) FROM restaurants"
)->fetchColumn();

$activeRestaurants = (int)$pdo->query(
    "SELECT COUNT(*) FROM restaurants
     WHERE is_active = 1"
)->fetchColumn();

$totalMenuItems = (int)$pdo->query(
    "SELECT COUNT(*) FROM menu_items"
)->fetchColumn();

$availableMenuItems = (int)$pdo->query(
    "SELECT COUNT(*) FROM menu_items
     WHERE is_available = 1"
)->fetchColumn();

// New review statistics.
$totalReviews = (int)$pdo->query(
    "SELECT COUNT(*) FROM reviews"
)->fetchColumn();

$averageRating = (float)$pdo->query(
    "SELECT COALESCE(AVG(rating), 0)
     FROM reviews
     WHERE order_id IS NOT NULL"
)->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Admin Dashboard | FoodieExpress</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f6f7fb;
            color: #202638;
            font-family: Arial, sans-serif;
        }

        .topbar {
            background: #172033;
            color: white;
            padding: 20px 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 15px;
        }

        .brand {
            font-size: 23px;
            font-weight: bold;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            background: #ff641c;
            padding: 11px 17px;
            border-radius: 9px;
        }

        .container {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 20px;
        }

        .welcome h1 {
            margin-bottom: 8px;
        }

        .welcome p {
            color: #667085;
            margin-top: 0;
        }

        .section-title {
            margin-top: 38px;
            margin-bottom: 20px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-top: 25px;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 26px;
            box-shadow: 0 5px 20px #00000009;
            border: 1px solid #f0f0f0;
        }

        .stat-icon {
            font-size: 28px;
        }

        .stat-card h3 {
            font-size: 15px;
            color: #667085;
            margin: 15px 0 8px;
        }

        .stat-card h2 {
            color: #ff641c;
            font-size: 31px;
            margin: 0;
            overflow-wrap: anywhere;
        }

        .stat-card p {
            color: #667085;
            font-size: 13px;
            margin-bottom: 0;
        }

        .management-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
        }

        .management-card {
            background: white;
            border-radius: 16px;
            padding: 27px;
            box-shadow: 0 5px 20px #00000009;
            border: 1px solid #f0f0f0;
        }

        .management-card .icon {
            font-size: 34px;
        }

        .management-card h3 {
            margin-bottom: 9px;
        }

        .management-card p {
            color: #667085;
            font-size: 14px;
            line-height: 1.6;
            min-height: 44px;
        }

        .btn {
            display: inline-block;
            background: #ff641c;
            color: white;
            text-decoration: none;
            border-radius: 9px;
            padding: 12px 18px;
            font-weight: bold;
            margin-top: 10px;
        }

        .btn:hover,
        .topbar a:hover {
            background: #e95512;
        }

        .footer {
            text-align: center;
            color: #98a2b3;
            padding: 35px 15px;
            font-size: 13px;
        }

        @media (max-width: 600px) {
            .container {
                padding: 0 14px;
            }

            .welcome h1 {
                font-size: 26px;
            }

            .stat-card,
            .management-card {
                padding: 20px;
            }
        }
    </style>
</head>

<body>

<header class="topbar">

    <div class="brand">
        🍔 FoodieExpress Admin
    </div>

    <a href="../dashboard.php">
        My Account
    </a>

</header>

<main class="container">

    <section class="welcome">
        <h1>Admin Dashboard</h1>

        <p>
            Welcome, Administrator! Manage your
            restaurant ordering platform here.
        </p>
    </section>

    <!-- BUSINESS STATISTICS -->

    <section>

        <h2 class="section-title">
            📊 Business Overview
        </h2>

        <div class="stats-grid">

            <div class="stat-card">
                <div class="stat-icon">📦</div>
                <h3>Total Orders</h3>
                <h2><?= $totalOrders ?></h2>
                <p>All customer orders</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">⏳</div>
                <h3>Pending Orders</h3>
                <h2><?= $pendingOrders ?></h2>
                <p>Waiting for confirmation</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">👥</div>
                <h3>Customers</h3>
                <h2><?= $totalCustomers ?></h2>
                <p>Registered customer accounts</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">💰</div>
                <h3>Total Order Value</h3>

                <h2>
                    Rs. <?= number_format(
                        $totalOrderValue,
                        2
                    ) ?>
                </h2>

                <p>
                    Includes orders of all statuses;
                    not confirmed revenue
                </p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">🏪</div>
                <h3>Total Restaurants</h3>
                <h2><?= $totalRestaurants ?></h2>

                <p>
                    <?= $activeRestaurants ?>
                    active restaurants
                </p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">🍽️</div>
                <h3>Total Menu Items</h3>
                <h2><?= $totalMenuItems ?></h2>

                <p>
                    <?= $availableMenuItems ?>
                    available food items
                </p>
            </div>

            <!-- NEW REVIEW STATISTICS -->

            <div class="stat-card">
                <div class="stat-icon">⭐</div>
                <h3>Customer Reviews</h3>
                <h2><?= $totalReviews ?></h2>
                <p>Total submitted reviews</p>
            </div>

            <div class="stat-card">
                <div class="stat-icon">🌟</div>
                <h3>Average Customer Rating</h3>

                <h2>
                    <?= number_format(
                        $averageRating,
                        1
                    ) ?>/5
                </h2>

                <p>
                    Average rating across verified orders
                </p>
            </div>

        </div>

    </section>

    <!-- MANAGEMENT CENTER -->

    <section>

        <h2 class="section-title">
            ⚙️ Management Center
        </h2>

        <div class="management-grid">

            <div class="management-card">

                <div class="icon">📦</div>
                <h3>Order Management</h3>

                <p>
                    View customer orders and update
                    preparation or delivery statuses.
                </p>

                <a href="orders.php" class="btn">
                    Manage Orders →
                </a>

            </div>

            <div class="management-card">

                <div class="icon">🏪</div>
                <h3>Restaurant Management</h3>

                <p>
                    Add and edit restaurants,
                    update delivery fees and
                    manage restaurant availability.
                </p>

                <a href="restaurants.php" class="btn">
                    Manage Restaurants →
                </a>

            </div>

            <div class="management-card">

                <div class="icon">🍔</div>
                <h3>Menu Management</h3>

                <p>
                    Add and edit food items,
                    update prices and
                    manage menu availability.
                </p>

                <a href="menu.php" class="btn">
                    Manage Menu →
                </a>

            </div>

            <!-- NEW REVIEW MANAGEMENT CARD -->

            <div class="management-card">

                <div class="icon">⭐</div>
                <h3>Review Management</h3>

                <p>
                    Read customer ratings and feedback,
                    identify reviewed restaurants,
                    and moderate inappropriate reviews.
                </p>

                <a href="reviews.php" class="btn">
                    Manage Reviews →
                </a>

            </div>

            <div class="management-card">

                <div class="icon">📈</div>
                <h3>Sales Reports</h3>

                <p>
                    View order analytics, restaurant
                    performance and sales reports.
                </p>

                <a href="reports.php" class="btn">
                    View Reports →
                </a>

            </div>

        </div>

    </section>

</main>

<footer class="footer">
    FoodieExpress © <?= date("Y") ?>
    | Administrator Dashboard
</footer>

</body>
</html>
