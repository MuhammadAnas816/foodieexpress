
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

$userId = (int)($_SESSION["user_id"] ?? 0);

$roleStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$roleStmt->execute([$userId]);

if ($roleStmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

function reportEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function reportMoney($value) {
    return "Rs. " . number_format((float)$value, 2);
}

function reportJson($data) {
    return json_encode(
        $data,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_INVALID_UTF8_SUBSTITUTE
    );
}

// CSV export: one row per order.
if (
    $_SERVER["REQUEST_METHOD"] === "GET" &&
    ($_GET["export"] ?? "") === "csv"
) {
    $exportStmt = $pdo->query(
        "SELECT
            o.id,
            o.created_at,
            r.name AS restaurant_name,
            o.status,
            o.total
         FROM orders o
         INNER JOIN restaurants r
             ON r.id = o.restaurant_id
         ORDER BY o.id DESC"
    );

    header("Content-Type: text/csv; charset=UTF-8");
    header(
        'Content-Disposition: attachment; ' .
        'filename="foodieexpress_sales_report.csv"'
    );
    header("Cache-Control: no-store");

    $output = fopen("php://output", "w");

    // UTF-8 BOM helps Excel display text correctly.
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        "Order ID",
        "Date",
        "Restaurant",
        "Status",
        "Order Total (PKR)"
    ]);

    // Prevent spreadsheet formula injection.
    function csvSafe($value) {
        $value = (string)($value ?? "");

        if (
            preg_match(
                '/^\s*[=+\-@\t\r\n]/u',
                $value
            )
        ) {
            return "'" . $value;
        }

        return $value;
    }

    while (
        $row = $exportStmt->fetch(PDO::FETCH_ASSOC)
    ) {
        fputcsv($output, [
            (int)$row["id"],
            csvSafe($row["created_at"]),
            csvSafe($row["restaurant_name"]),
            csvSafe($row["status"]),
            number_format(
                (float)$row["total"],
                2,
                ".",
                ""
            )
        ]);
    }

    fclose($output);
    exit;
}

// Summary statistics.
$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total_orders,
        COALESCE(SUM(
            CASE WHEN status = 'delivered'
            THEN total ELSE 0 END
        ), 0) AS delivered_value,
        COALESCE(SUM(
            CASE WHEN status = 'delivered'
            THEN 1 ELSE 0 END
        ), 0) AS delivered_orders,
        COALESCE(SUM(
            CASE WHEN status = 'pending'
            THEN 1 ELSE 0 END
        ), 0) AS pending_orders,
        COALESCE(SUM(
            CASE WHEN status = 'cancelled'
            THEN 1 ELSE 0 END
        ), 0) AS cancelled_orders
     FROM orders"
)->fetch(PDO::FETCH_ASSOC);

// Count each order status.
$statusRows = $pdo->query(
    "SELECT status, COUNT(*) AS total
     FROM orders
     GROUP BY status"
)->fetchAll(PDO::FETCH_ASSOC);

$statusNames = [
    "pending" => "Pending",
    "confirmed" => "Confirmed",
    "preparing" => "Preparing",
    "out_for_delivery" => "Out for Delivery",
    "delivered" => "Delivered",
    "cancelled" => "Cancelled"
];

$statusLabels = array_values($statusNames);
$statusCounts = array_fill(
    0,
    count($statusNames),
    0
);

$statusKeys = array_keys($statusNames);

foreach ($statusRows as $row) {
    $index = array_search(
        $row["status"],
        $statusKeys,
        true
    );

    if ($index !== false) {
        $statusCounts[$index] =
            (int)$row["total"];
    }
}

// Last 7 calendar days, including zero-sales days.
// Only delivered orders contribute to sales value.
$dailyRows = $pdo->query(
    "SELECT
        DATE(created_at) AS order_day,
        COUNT(*) AS order_count,
        COALESCE(SUM(
            CASE WHEN status = 'delivered'
            THEN total ELSE 0 END
        ), 0) AS delivered_value
     FROM orders
     WHERE created_at >= CURDATE()
                           - INTERVAL 6 DAY
       AND created_at < CURDATE()
                           + INTERVAL 1 DAY
     GROUP BY DATE(created_at)
     ORDER BY order_day ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$dailyMap = [];

foreach ($dailyRows as $row) {
    $dailyMap[$row["order_day"]] = $row;
}

$dailyLabels = [];
$dailyValues = [];
$dailyCounts = [];

for ($i = 6; $i >= 0; $i--) {
    $day = date(
        "Y-m-d",
        strtotime("-$i days")
    );

    $dailyLabels[] = $day;

    $dailyValues[] = isset($dailyMap[$day])
        ? (float)$dailyMap[$day]["delivered_value"]
        : 0;

    $dailyCounts[] = isset($dailyMap[$day])
        ? (int)$dailyMap[$day]["order_count"]
        : 0;
}

// Restaurant performance.
$restaurants = $pdo->query(
    "SELECT
        r.id,
        r.name,
        COUNT(o.id) AS total_orders,
        COALESCE(SUM(
            CASE WHEN o.status = 'delivered'
            THEN o.total ELSE 0 END
        ), 0) AS delivered_value
     FROM restaurants r
     LEFT JOIN orders o
        ON o.restaurant_id = r.id
     GROUP BY r.id, r.name
     ORDER BY delivered_value DESC,
              total_orders DESC,
              r.name ASC
     LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);

$restaurantLabels = [];
$restaurantValues = [];

foreach ($restaurants as $restaurant) {
    $restaurantLabels[] =
        $restaurant["name"];

    $restaurantValues[] =
        (float)$restaurant["delivered_value"];
}

// Popular food items.
// Excludes cancelled orders from ordered units.
$popularItems = $pdo->query(
    "SELECT
        m.id,
        m.name,
        r.name AS restaurant_name,
        COALESCE(SUM(
            CASE
                WHEN o.status <> 'cancelled'
                THEN oi.quantity
                ELSE 0
            END
        ), 0) AS units_ordered,
        COALESCE(SUM(
            CASE
                WHEN o.status = 'delivered'
                THEN oi.quantity
                ELSE 0
            END
        ), 0) AS units_delivered,
        COALESCE(SUM(
            CASE
                WHEN o.status = 'delivered'
                THEN oi.quantity * oi.unit_price
                ELSE 0
            END
        ), 0) AS delivered_item_value
     FROM menu_items m
     INNER JOIN restaurants r
         ON r.id = m.restaurant_id
     LEFT JOIN order_items oi
         ON oi.menu_item_id = m.id
     LEFT JOIN orders o
         ON o.id = oi.order_id
     GROUP BY m.id, m.name, r.name
     ORDER BY units_ordered DESC,
              m.name ASC
     LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);

// Latest orders.
$recentOrders = $pdo->query(
    "SELECT
        o.id,
        o.status,
        o.total,
        o.created_at,
        r.name AS restaurant_name
     FROM orders o
     INNER JOIN restaurants r
         ON r.id = o.restaurant_id
     ORDER BY o.id DESC
     LIMIT 10"
)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Sales Analytics | FoodieExpress</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js"></script>

<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    background: #f5f7fb;
    color: #182238;
    font-family: Arial, sans-serif;
}

.navbar {
    background: #172033;
    color: white;
    padding: 20px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
}

.logo {
    font-size: 24px;
    font-weight: bold;
}

.logo span {
    color: #ff641c;
}

.back,
.export {
    display: inline-block;
    padding: 12px 18px;
    background: #ff641c;
    color: white;
    text-decoration: none;
    border-radius: 9px;
    font-weight: bold;
}

.container {
    max-width: 1280px;
    margin: 35px auto;
    padding: 0 20px;
}

.heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 25px;
}

.heading h1 {
    margin: 0 0 10px;
}

.heading p {
    margin: 0;
    color: #667085;
    line-height: 1.6;
}

.stats {
    display: grid;
    grid-template-columns:
        repeat(4, minmax(0, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card,
.panel {
    background: white;
    border-radius: 16px;
    padding: 25px;
    box-shadow: 0 5px 18px #00000008;
}

.stat-card .icon {
    font-size: 28px;
}

.stat-card h2 {
    margin: 14px 0 8px;
    color: #ff641c;
    font-size: 27px;
}

.stat-card p {
    color: #667085;
    margin: 0;
    font-size: 14px;
}

.charts {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
    margin-bottom: 25px;
}

.panel {
    margin-bottom: 25px;
    min-width: 0;
}

.panel h2 {
    margin: 0 0 20px;
    font-size: 21px;
}

.chart-box {
    position: relative;
    height: 320px;
    width: 100%;
}

.chart-box canvas {
    max-width: 100%;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
}

th, td {
    text-align: left;
    padding: 15px 12px;
    border-bottom: 1px solid #edf0f4;
}

th {
    background: #f9fafb;
    color: #667085;
    font-size: 13px;
}

.badge {
    display: inline-block;
    padding: 8px 12px;
    background: #fff0df;
    color: #a65b00;
    border-radius: 20px;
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

.note {
    font-size: 13px;
    color: #667085;
    line-height: 1.6;
}

.footer {
    text-align: center;
    padding: 25px;
    color: #667085;
}

@media (max-width: 950px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }

    .charts {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 520px) {
    .stats {
        grid-template-columns: 1fr;
    }

    .panel {
        padding: 16px;
    }
}
</style>
</head>

<body>

<header class="navbar">
    <div class="logo">
        🍔 Foodie<span>Express</span> Admin
    </div>

    <a href="index.php" class="back">
        ← Dashboard
    </a>
</header>

<main class="container">

    <div class="heading">
        <div>
            <h1>📊 Sales & Business Analytics</h1>
            <p>
                Monitor order trends, delivered
                order value, restaurants,
                and popular menu items.
            </p>
        </div>

        <a
            href="reports.php?export=csv"
            class="export"
        >
            ⬇ Download CSV Report
        </a>
    </div>

    <section class="stats">

        <div class="stat-card">
            <div class="icon">📦</div>
            <h2>
                <?= (int)$stats["total_orders"] ?>
            </h2>
            <p>Total Orders</p>
        </div>

        <div class="stat-card">
            <div class="icon">💰</div>
            <h2>
                <?= reportMoney(
                    $stats["delivered_value"]
                ) ?>
            </h2>
            <p>Delivered Order Value</p>
        </div>

        <div class="stat-card">
            <div class="icon">✅</div>
            <h2>
                <?= (int)$stats["delivered_orders"] ?>
            </h2>
            <p>Delivered Orders</p>
        </div>

        <div class="stat-card">
            <div class="icon">⏳</div>
            <h2>
                <?= (int)$stats["pending_orders"] ?>
            </h2>
            <p>Pending Orders</p>
        </div>

    </section>

    <section class="charts">

        <div class="panel">
            <h2>🍩 Order Status Distribution</h2>
            <div class="chart-box">
                <canvas id="statusChart"></canvas>
            </div>
        </div>

        <div class="panel">
            <h2>📈 Daily Delivered Order Value</h2>
            <div class="chart-box">
                <canvas id="dailyChart"></canvas>
            </div>
        </div>

    </section>

    <section class="panel">
        <h2>🏪 Restaurant Performance</h2>

        <div class="chart-box">
            <canvas id="restaurantChart"></canvas>
        </div>

        <p class="note">
            Values include delivered orders only.
            Delivery fees are included in order totals.
        </p>
    </section>

    <section class="panel">
        <h2>📅 Daily Order Summary</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Orders</th>
                        <th>Delivered Value</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach (
                    $dailyLabels as $i => $day
                ): ?>
                    <tr>
                        <td>
                            <?= reportEscape($day) ?>
                        </td>
                        <td>
                            <?= (int)$dailyCounts[$i] ?>
                        </td>
                        <td>
                            <?= reportMoney(
                                $dailyValues[$i]
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2>🏪 Restaurant Summary</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Restaurant</th>
                        <th>Total Orders</th>
                        <th>Delivered Value</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach (
                    $restaurants as $restaurant
                ): ?>
                    <tr>
                        <td>
                            <?= reportEscape(
                                $restaurant["name"]
                            ) ?>
                        </td>
                        <td>
                            <?= (int)$restaurant["total_orders"] ?>
                        </td>
                        <td>
                            <?= reportMoney(
                                $restaurant["delivered_value"]
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$restaurants): ?>
                    <tr>
                        <td colspan="3">
                            No restaurants found.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2>🍔 Popular Food Items</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Food Item</th>
                        <th>Restaurant</th>
                        <th>Units Ordered</th>
                        <th>Units Delivered</th>
                        <th>Delivered Item Value</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach (
                    $popularItems as $item
                ): ?>
                    <tr>
                        <td>
                            <?= reportEscape(
                                $item["name"]
                            ) ?>
                        </td>
                        <td>
                            <?= reportEscape(
                                $item["restaurant_name"]
                            ) ?>
                        </td>
                        <td>
                            <?= (int)$item["units_ordered"] ?>
                        </td>
                        <td>
                            <?= (int)$item["units_delivered"] ?>
                        </td>
                        <td>
                            <?= reportMoney(
                                $item["delivered_item_value"]
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php if (!$popularItems): ?>
                    <tr>
                        <td colspan="5">
                            No menu items found.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2>🧾 Latest Orders</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Restaurant</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Created</th>
                    </tr>
                </thead>

                <tbody>
                <?php foreach (
                    $recentOrders as $order
                ): ?>

                    <?php
                    $status =
                        (string)$order["status"];

                    $badgeClass = in_array(
                        $status,
                        ["delivered", "cancelled"],
                        true
                    ) ? $status : "";
                    ?>

                    <tr>
                        <td>
                            #<?= (int)$order["id"] ?>
                        </td>

                        <td>
                            <?= reportEscape(
                                $order["restaurant_name"]
                            ) ?>
                        </td>

                        <td>
                            <?= reportMoney(
                                $order["total"]
                            ) ?>
                        </td>

                        <td>
                            <span class="badge <?= reportEscape(
                                $badgeClass
                            ) ?>">
                                <?= reportEscape(
                                    ucwords(
                                        str_replace(
                                            "_",
                                            " ",
                                            $status
                                        )
                                    )
                                ) ?>
                            </span>
                        </td>

                        <td>
                            <?= reportEscape(
                                $order["created_at"]
                            ) ?>
                        </td>
                    </tr>

                <?php endforeach; ?>

                <?php if (!$recentOrders): ?>
                    <tr>
                        <td colspan="5">
                            No orders found.
                        </td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

<footer class="footer">
    FoodieExpress Admin Analytics
</footer>

<script>
const statusLabels =
    <?= reportJson($statusLabels) ?>;

const statusCounts =
    <?= reportJson($statusCounts) ?>;

const dailyLabels =
    <?= reportJson($dailyLabels) ?>;

const dailyValues =
    <?= reportJson($dailyValues) ?>;

const restaurantLabels =
    <?= reportJson($restaurantLabels) ?>;

const restaurantValues =
    <?= reportJson($restaurantValues) ?>;

if (typeof Chart !== "undefined") {

    Chart.defaults.font.family =
        "Arial, sans-serif";

    new Chart(
        document.getElementById("statusChart"),
        {
            type: "doughnut",
            data: {
                labels: statusLabels,
                datasets: [{
                    data: statusCounts,
                    backgroundColor: [
                        "#f59e0b",
                        "#3b82f6",
                        "#8b5cf6",
                        "#06b6d4",
                        "#22c55e",
                        "#ef4444"
                    ],
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: "bottom"
                    }
                }
            }
        }
    );

    new Chart(
        document.getElementById("dailyChart"),
        {
            type: "line",
            data: {
                labels: dailyLabels,
                datasets: [{
                    label: "Delivered Value (Rs.)",
                    data: dailyValues,
                    borderColor: "#ff641c",
                    backgroundColor:
                        "rgba(255,100,28,0.12)",
                    fill: true,
                    tension: 0.35,
                    pointRadius: 5
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        }
    );

    new Chart(
        document.getElementById(
            "restaurantChart"
        ),
        {
            type: "bar",
            data: {
                labels: restaurantLabels,
                datasets: [{
                    label: "Delivered Value (Rs.)",
                    data: restaurantValues,
                    backgroundColor: "#ff641c",
                    borderRadius: 7
                }]
            },
            options: {
                indexAxis: "y",
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    x: {
                        beginAtZero: true
                    }
                }
            }
        }
    );

} else {
    document.querySelectorAll(
        ".chart-box"
    ).forEach(function(box) {
        box.textContent =
            "Charts could not load. Check your internet connection.";
    });
}
</script>

</body>
</html>

