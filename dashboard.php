
<?php
require_once __DIR__ . "/config/auth.php";
require_once __DIR__ . "/config/database.php";

requireLogin();

$userId = (int)($_SESSION["user_id"] ?? 0);

if ($userId < 1) {
    http_response_code(403);
    exit("Invalid login session.");
}

// Load customer profile.
$stmt = $pdo->prepare(
    "SELECT full_name, role
     FROM users
     WHERE id = ?"
);
$stmt->execute([$userId]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$user) {
    http_response_code(403);
    exit("Account not found.");
}

if ($user["role"] === "admin") {
    header("Location: admin/index.php");
    exit;
}

if ($user["role"] !== "customer") {
    http_response_code(403);
    exit("Customer access only.");
}

$name = $user["full_name"];

// Calculate dashboard statistics.
$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(
            CASE
                WHEN status IN (
                    'pending',
                    'confirmed',
                    'preparing',
                    'out_for_delivery'
                )
                THEN 1 ELSE 0
            END
        ), 0) AS active_orders,
        COALESCE(SUM(
            CASE WHEN status = 'delivered'
                THEN 1 ELSE 0 END
        ), 0) AS delivered_orders,
        COALESCE(SUM(
            CASE WHEN status = 'delivered'
                THEN total ELSE 0 END
        ), 0) AS total_spent
     FROM orders
     WHERE user_id = ?"
);
$stmt->execute([$userId]);
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

// Retrieve recent customer orders.
$stmt = $pdo->prepare(
    "SELECT
        o.id,
        o.status,
        o.total,
        r.name AS restaurant_name
     FROM orders o
     INNER JOIN restaurants r
        ON r.id = o.restaurant_id
     WHERE o.user_id = ?
     ORDER BY o.id DESC
     LIMIT 5"
);
$stmt->execute([$userId]);
$recentOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

$cartCount = 0;

if (
    isset($_SESSION["cart"]) &&
    is_array($_SESSION["cart"])
) {
    foreach ($_SESSION["cart"] as $quantity) {
        $qty = filter_var(
            $quantity,
            FILTER_VALIDATE_INT
        );

        if ($qty !== false && $qty > 0) {
            $cartCount += min($qty, 99);
        }
    }
}

function dashboardStatus($status) {
    return ucwords(
        str_replace("_", " ", (string)$status)
    );
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>My Dashboard | FoodieExpress</title>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f7f8fc;
    color: #192338;
    font-family: Arial, sans-serif;
}

.navbar {
    background: #172033;
    color: white;
    padding: 19px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}

.logo {
    font-size: 24px;
    font-weight: bold;
    color: white;
    text-decoration: none;
}

.logo span {
    color: #ff641c;
}

.navlinks {
    display: flex;
    align-items: center;
    gap: 18px;
    flex-wrap: wrap;
}

.navlinks a {
    color: white;
    text-decoration: none;
    font-size: 14px;
}

.navlinks form {
    margin: 0;
}

.logout {
    background: #ff641c;
    border: 0;
    color: white;
    border-radius: 8px;
    padding: 11px 17px;
    cursor: pointer;
    font-weight: bold;
}

.container {
    max-width: 1200px;
    margin: 35px auto;
    padding: 0 20px;
}

.welcome {
    background: linear-gradient(
        120deg,
        #ff641c,
        #ff9b43
    );
    color: white;
    padding: 36px;
    border-radius: 18px;
    margin-bottom: 27px;
}

.welcome h1 {
    margin: 0 0 12px;
    font-size: 30px;
}

.welcome p {
    margin-bottom: 22px;
    line-height: 1.6;
}

.btn {
    display: inline-block;
    background: #ff641c;
    color: white;
    padding: 12px 18px;
    border-radius: 9px;
    text-decoration: none;
    font-weight: bold;
    border: 0;
    cursor: pointer;
}

.btn.white {
    background: white;
    color: #e85512;
}

.btn.secondary {
    background: #e9edf5;
    color: #263247;
}

.stats {
    display: grid;
    grid-template-columns: repeat(
        4, minmax(0, 1fr)
    );
    gap: 18px;
    margin-bottom: 28px;
}

.stat-card {
    background: white;
    padding: 25px;
    border-radius: 15px;
    box-shadow: 0 5px 18px #00000008;
}

.stat-card .icon {
    font-size: 29px;
}

.stat-card h2 {
    font-size: 29px;
    margin: 14px 0 7px;
}

.stat-card p {
    margin: 0;
    color: #697386;
    font-size: 14px;
}

.panel {
    background: white;
    padding: 27px;
    border-radius: 16px;
    margin-bottom: 26px;
    box-shadow: 0 5px 18px #00000008;
}

.panel h2 {
    margin-top: 0;
}

.quick-actions {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    padding: 16px 12px;
    text-align: left;
    border-bottom: 1px solid #edf0f4;
}

th {
    color: #667085;
    background: #f9fafb;
    font-size: 13px;
}

.badge {
    display: inline-block;
    padding: 8px 12px;
    border-radius: 20px;
    background: #fff0df;
    color: #b45309;
    font-size: 12px;
    font-weight: bold;
}

.badge.delivered {
    background: #dcfce7;
    color: #166534;
}

.badge.cancelled {
    background: #fee2e2;
    color: #991b1b;
}

.track-link {
    color: #ff641c;
    text-decoration: none;
    font-weight: bold;
}

.empty {
    text-align: center;
    padding: 35px;
    color: #667085;
}

.footer {
    text-align: center;
    padding: 24px;
    color: #697386;
}

@media (max-width: 850px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 520px) {
    .stats {
        grid-template-columns: 1fr;
    }

    .welcome {
        padding: 24px;
    }

    .welcome h1 {
        font-size: 25px;
    }

    .panel {
        padding: 16px;
    }
}
</style>
</head>

<body>

<header class="navbar">
    <a class="logo" href="index.php">
        🍔 Foodie<span>Express</span>
    </a>

    <nav class="navlinks">
        <a href="index.php">Home</a>
        <a href="my_orders.php">My Orders</a>
        <a href="profile.php">My Profile</a>
        <a href="cart.php">
            Cart (<?= $cartCount ?>)
        </a>

        <form action="logout.php" method="POST">
            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml(csrfToken()) ?>"
            >
            <button class="logout" type="submit">
                Logout
            </button>
        </form>
    </nav>
</header>

<main class="container">

    <section class="welcome">
        <h1>
            Welcome back,
            <?= escapeHtml($name) ?>! 👋
        </h1>

        <p>
            Discover delicious food, manage your
            orders, and track your deliveries
            from one place.
        </p>

        <a href="index.php" class="btn white">
            🍽️ Explore Restaurants
        </a>
    </section>

    <section class="stats">

        <div class="stat-card">
            <div class="icon">🛍️</div>
            <h2>
                <?= (int)$stats["total_orders"] ?>
            </h2>
            <p>Total Orders</p>
        </div>

        <div class="stat-card">
            <div class="icon">🚴</div>
            <h2>
                <?= (int)$stats["active_orders"] ?>
            </h2>
            <p>Active Orders</p>
        </div>

        <div class="stat-card">
            <div class="icon">✅</div>
            <h2>
                <?= (int)$stats["delivered_orders"] ?>
            </h2>
            <p>Delivered Orders</p>
        </div>

        <div class="stat-card">
            <div class="icon">💰</div>
            <h2>
                Rs. <?= number_format(
                    (float)$stats["total_spent"],
                    2
                ) ?>
            </h2>
            <p>Delivered Order Value</p>
        </div>

    </section>

    <section class="panel">
        <h2>⚡ Quick Actions</h2>

        <div class="quick-actions">
            <a href="index.php" class="btn">
                🍔 Order Food
            </a>

            <a href="cart.php" class="btn secondary">
                🛒 View Cart
            </a>

            <a href="my_orders.php" class="btn secondary">
                📦 All My Orders
            </a>
        </div>
    </section>

    <section class="panel">

        <h2>📦 Recent Orders</h2>

        <?php if (empty($recentOrders)): ?>

            <div class="empty">
                <h3>No orders yet</h3>
                <p>
                    Your recent orders will appear here.
                </p>
                <a href="index.php" class="btn">
                    Order Your First Meal
                </a>
            </div>

        <?php else: ?>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Order</th>
                            <th>Restaurant</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Tracking</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach (
                        $recentOrders as $order
                    ): ?>

                        <?php
                        $status = (string)$order["status"];
                        ?>

                        <tr>
                            <td>
                                #<?= (int)$order["id"] ?>
                            </td>

                            <td>
                                <?= escapeHtml(
                                    $order["restaurant_name"]
                                ) ?>
                            </td>

                            <td>
                                Rs. <?= number_format(
                                    (float)$order["total"],
                                    2
                                ) ?>
                            </td>

                            <td>
                                <span class="badge <?= escapeHtml(
                                    in_array(
                                        $status,
                                        ["delivered", "cancelled"],
                                        true
                                    ) ? $status : ""
                                ) ?>">
                                    <?= escapeHtml(
                                        dashboardStatus($status)
                                    ) ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    class="track-link"
                                    href="track_order.php?id=<?= (int)$order["id"] ?>"
                                >
                                    Track →
                                </a>
                            </td>
                        </tr>

                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <p>
                <a href="my_orders.php" class="track-link">
                    View all orders →
                </a>
            </p>

        <?php endif; ?>

    </section>

</main>

<footer class="footer">
    © FoodieExpress — Fresh food, delivered fast.
</footer>

</body>
</html>
