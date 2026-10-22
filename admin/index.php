
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

// Verify administrator permissions from database.
$userId = (int)($_SESSION["user_id"] ?? 0);

$roleStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ? LIMIT 1"
);
$roleStmt->execute([$userId]);

if ($roleStmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

// Helper function for statistics.
function getDashboardCount($pdo, $sql) {
    return (int)$pdo->query($sql)->fetchColumn();
}

// BUSINESS STATISTICS

$totalOrders = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM orders"
);

$pendingOrders = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM orders
     WHERE status = 'pending'"
);

$totalCustomers = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM users
     WHERE role = 'customer'"
);

$totalRestaurants = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM restaurants"
);

$activeRestaurants = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM restaurants
     WHERE is_active = 1"
);

$totalMenuItems = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM menu_items"
);

$availableMenuItems = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM menu_items
     WHERE is_available = 1"
);

// Total order value includes all order statuses.
$totalOrderValue = (float)$pdo->query(
    "SELECT COALESCE(SUM(total), 0)
     FROM orders"
)->fetchColumn();

// Confirmed payment value.
$paidRevenue = (float)$pdo->query(
    "SELECT COALESCE(SUM(p.amount), 0)
     FROM payments p
     INNER JOIN orders o
         ON o.id = p.order_id
     WHERE p.status = 'paid'
       AND o.status = 'delivered'"
)->fetchColumn();

// REVIEW STATISTICS

$totalReviews = getDashboardCount(
    $pdo,
    "SELECT COUNT(*) FROM reviews"
);

$averageRating = (float)$pdo->query(
    "SELECT COALESCE(AVG(rv.rating), 0)
     FROM reviews rv
     INNER JOIN orders o
         ON o.id = rv.order_id
        AND o.user_id = rv.user_id
        AND o.restaurant_id = rv.restaurant_id
     WHERE o.status = 'delivered'"
)->fetchColumn();

$reviewedRestaurants = getDashboardCount(
    $pdo,
    "SELECT COUNT(DISTINCT restaurant_id)
     FROM reviews"
);

// Prevent unsafe HTML output.
function adminDashboardEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}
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
            font-family: Arial, sans-serif;
            color: #172033;
        }

        a {
            text-decoration: none;
        }

        /* TOP NAVIGATION */

        .admin-navbar {
            background: #172033;
            color: white;
            padding: 20px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .admin-logo {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -0.5px;
        }

        .admin-logo span {
            color: #ff641c;
        }

        .nav-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }

        .nav-link {
            color: white;
            background: #344054;
            padding: 11px 16px;
            border-radius: 9px;
            font-size: 14px;
            font-weight: bold;
        }

        .nav-link.primary {
            background: #ff641c;
        }

        .nav-link:hover {
            opacity: 0.9;
        }

        /* MAIN CONTAINER */

        .admin-container {
            max-width: 1250px;
            margin: 40px auto;
            padding: 0 22px;
        }

        .welcome-section {
            background: linear-gradient(
                120deg,
                #172033,
                #344054
            );
            color: white;
            padding: 36px;
            border-radius: 18px;
            margin-bottom: 38px;
        }

        .welcome-section h1 {
            font-size: 34px;
            margin: 0 0 12px;
        }

        .welcome-section p {
            color: #e2e8f0;
            margin: 0;
            line-height: 1.7;
        }

        .section-header {
            margin: 36px 0 22px;
        }

        .section-header h2 {
            font-size: 27px;
            margin: 0 0 8px;
        }

        .section-header p {
            color: #667085;
            margin: 0;
            line-height: 1.6;
        }

        /* STATISTICS */

        .stats-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 16px;
            border: 1px solid #eef0f4;
            box-shadow: 0 5px 20px #00000008;
            transition: transform 0.2s ease;
        }

        .stat-card:hover {
            transform: translateY(-3px);
        }

        .stat-icon {
            font-size: 31px;
            margin-bottom: 15px;
        }

        .stat-label {
            color: #667085;
            font-size: 15px;
            font-weight: bold;
        }

        .stat-value {
            color: #ff641c;
            font-size: 30px;
            font-weight: 800;
            margin: 12px 0;
            overflow-wrap: anywhere;
        }

        .stat-description {
            color: #98a2b3;
            font-size: 13px;
            line-height: 1.5;
        }

        /* MANAGEMENT CENTER */

        .management-grid {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(260px, 1fr));
            gap: 22px;
        }

        .management-card {
            background: white;
            padding: 28px;
            border-radius: 17px;
            border: 1px solid #eef0f4;
            box-shadow: 0 5px 20px #00000008;
            display: flex;
            flex-direction: column;
        }

        .management-icon {
            font-size: 37px;
            margin-bottom: 15px;
        }

        .management-card h3 {
            font-size: 20px;
            margin: 0 0 12px;
        }

        .management-card p {
            color: #667085;
            font-size: 14px;
            line-height: 1.7;
            margin: 0 0 22px;
            flex-grow: 1;
        }

        .manage-btn {
            display: inline-block;
            align-self: flex-start;
            background: #ff641c;
            color: white;
            padding: 13px 19px;
            border-radius: 9px;
            font-size: 14px;
            font-weight: bold;
            transition: background 0.2s;
        }

        .manage-btn:hover {
            background: #e95512;
        }

        /* SPECIAL REVIEW CARD */

        .review-card {
            border: 1px solid #fed7aa;
            background: #fffaf5;
        }

        .review-card .manage-btn {
            background: #ea580c;
        }

        /* FOOTER */

        .admin-footer {
            text-align: center;
            padding: 35px 20px;
            color: #98a2b3;
            font-size: 13px;
        }

        /* MOBILE RESPONSIVENESS */

        @media (max-width: 768px) {
            .admin-container {
                margin: 22px auto;
                padding: 0 14px;
            }

            .welcome-section {
                padding: 25px 20px;
            }

            .welcome-section h1 {
                font-size: 26px;
            }

            .section-header h2 {
                font-size: 23px;
            }

            .admin-navbar {
                padding: 18px;
            }

            .admin-logo {
                font-size: 21px;
            }

            .stats-grid {
                grid-template-columns:
                    repeat(auto-fit, minmax(160px, 1fr));
                gap: 12px;
            }

            .stat-card {
                padding: 18px;
            }

            .stat-value {
                font-size: 25px;
            }

            .management-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<!-- ADMIN NAVIGATION -->

<header class="admin-navbar">

    <div class="admin-logo">
        🍔 Foodie<span>Express</span>
    </div>

    <div class="nav-actions">
        <a href="users.php" class="nav-link">?? Owner Access</a>

        <a
            href="../index.php"
            class="nav-link"
        >
            View Website
        </a>

        <a
            href="../dashboard.php"
            class="nav-link primary"
        >
            My Account
        </a>

    </div>

</header>

<!-- MAIN DASHBOARD -->

<main class="admin-container">

    <section class="welcome-section">

        <h1>Welcome to FoodieExpress Admin</h1>

        <p>
            Manage restaurants, food menus,
            customer orders, payments,
            business analytics, and customer reviews
            from one professional dashboard.
        </p>

    </section>

    <!-- BUSINESS OVERVIEW -->

    <section>

        <div class="section-header">

            <h2>📊 Business Overview</h2>

            <p>
                Monitor important statistics
                from your restaurant ordering system.
            </p>

        </div>

        <div class="stats-grid">

            <div class="stat-card">

                <div class="stat-icon">📦</div>

                <div class="stat-label">
                    Total Orders
                </div>

                <div class="stat-value">
                    <?= $totalOrders ?>
                </div>

                <div class="stat-description">
                    Orders placed on FoodieExpress
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">⏳</div>

                <div class="stat-label">
                    Pending Orders
                </div>

                <div class="stat-value">
                    <?= $pendingOrders ?>
                </div>

                <div class="stat-description">
                    Awaiting order confirmation
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">👥</div>

                <div class="stat-label">
                    Registered Customers
                </div>

                <div class="stat-value">
                    <?= $totalCustomers ?>
                </div>

                <div class="stat-description">
                    Customer accounts
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">🏪</div>

                <div class="stat-label">
                    Restaurants
                </div>

                <div class="stat-value">
                    <?= $totalRestaurants ?>
                </div>

                <div class="stat-description">
                    <?= $activeRestaurants ?>
                    currently active
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">🍔</div>

                <div class="stat-label">
                    Menu Items
                </div>

                <div class="stat-value">
                    <?= $totalMenuItems ?>
                </div>

                <div class="stat-description">
                    <?= $availableMenuItems ?>
                    available to order
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">💰</div>

                <div class="stat-label">
                    Total Order Value
                </div>

                <div class="stat-value">
                    Rs. <?= number_format(
                        $totalOrderValue,
                        2
                    ) ?>
                </div>

                <div class="stat-description">
                    Includes pending and other order statuses
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">💳</div>

                <div class="stat-label">
                    Confirmed Payments
                </div>

                <div class="stat-value">
                    Rs. <?= number_format(
                        $paidRevenue,
                        2
                    ) ?>
                </div>

                <div class="stat-description">
                    Paid payments for delivered orders
                </div>

            </div>

            <!-- CUSTOMER REVIEW STATISTICS -->

            <div class="stat-card">

                <div class="stat-icon">⭐</div>

                <div class="stat-label">
                    Customer Reviews
                </div>

                <div class="stat-value">
                    <?= $totalReviews ?>
                </div>

                <div class="stat-description">
                    Total submitted reviews
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">🌟</div>

                <div class="stat-label">
                    Average Rating
                </div>

                <div class="stat-value">
                    <?= number_format(
                        $averageRating,
                        1
                    ) ?>/5
                </div>

                <div class="stat-description">
                    Average verified-order rating
                </div>

            </div>

            <div class="stat-card">

                <div class="stat-icon">📝</div>

                <div class="stat-label">
                    Reviewed Restaurants
                </div>

                <div class="stat-value">
                    <?= $reviewedRestaurants ?>
                </div>

                <div class="stat-description">
                    Restaurants with customer feedback
                </div>

            </div>

        </div>

    </section>

    <!-- MANAGEMENT CENTER -->

    <section>

        <div class="section-header">

            <h2>⚙️ Management Center</h2>

            <p>
                Access your administration tools below.
            </p>

        </div>

        <div class="management-grid">

            <!-- USER & OWNER ACCESS -->
            <div class="management-card" style="border: 1px solid #bfdbfe; background: #f8faff;">
                <div class="management-icon">??</div>
                <h3>User & Owner Access</h3>
                <p>Create restaurant owner accounts, assign owners to restaurants, and manage permissions.</p>
                <a href="users.php" class="manage-btn" style="background: #0f172a;">Manage Owner Access ?</a>
            </div>

            <!-- ORDER MANAGEMENT -->

            <div class="management-card">

                <div class="management-icon">📦</div>

                <h3>Order Management</h3>

                <p>
                    View all customer orders,
                    confirm orders, update preparation
                    statuses, and manage deliveries.
                </p>

                <a
                    href="orders.php"
                    class="manage-btn"
                >
                    Manage Orders →
                </a>

            </div>

            <!-- RESTAURANT MANAGEMENT -->

            <div class="management-card">

                <div class="management-icon">🏪</div>

                <h3>Restaurant Management</h3>

                <p>
                    Add restaurants, edit restaurant
                    information, update delivery fees,
                    and activate or deactivate restaurants.
                </p>

                <a
                    href="restaurants.php"
                    class="manage-btn"
                >
                    Manage Restaurants →
                </a>

            </div>

            <!-- MENU MANAGEMENT -->

            <div class="management-card">

                <div class="management-icon">🍔</div>

                <h3>Menu Management</h3>

                <p>
                    Add food items, change prices,
                    update descriptions, and control
                    food availability.
                </p>

                <a
                    href="menu.php"
                    class="manage-btn"
                >
                    Manage Menu →
                </a>

            </div>

            <!-- REVIEW MANAGEMENT -->

            <div class="management-card review-card">

                <div class="management-icon">⭐</div>

                <h3>Customer Review Management</h3>

                <p>
                    View customer ratings, read feedback,
                    identify reviewed restaurants,
                    and moderate inappropriate reviews.
                </p>

                <a
                    href="reviews.php"
                    class="manage-btn"
                >
                    Manage Reviews →
                </a>

            </div>

            <!-- SALES REPORTS -->

            <div class="management-card">

                <div class="management-icon">📈</div>

                <h3>Sales Reports & Analytics</h3>

                <p>
                    Analyze order values, delivered sales,
                    restaurant performance, and
                    download CSV reports.
                </p>

                <a
                    href="reports.php"
                    class="manage-btn"
                >
                    View Sales Reports →
                </a>

            </div>

        </div>

    </section>

</main>

<footer class="admin-footer">

    © <?= date("Y") ?> FoodieExpress
    | Restaurant Management System

</footer>

</body>
</html>
