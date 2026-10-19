<?php
require_once __DIR__ . "/auth_owner.php";

// If no restaurant is assigned to this owner
if (!$restaurant) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Restaurant Portal | FoodieExpress</title>
        <link rel="stylesheet" href="../assets/css/style.css">
        <style>
            body { background: #fff8f3; font-family: Arial, sans-serif; padding: 40px; text-align: center; }
            .box { max-width: 500px; margin: 60px auto; background: white; padding: 35px; border-radius: 16px; box-shadow: 0 5px 20px rgba(0,0,0,0.08); }
            h2 { color: #ff641c; }
        </style>
    </head>
    <body>
        <div class="box">
            <h2>🍽️ No Restaurant Assigned</h2>
            <p>Welcome, <strong><?= ownerEscape($currentUser["full_name"]) ?></strong>!</p>
            <p>Your account has the Restaurant Owner role, but no restaurant has been linked to your profile yet.</p>
            <p style="color: #64748b; font-size: 14px;">Please ask the platform administrator to assign your restaurant in the Admin Panel.</p>
            <p><a href="../logout.php" style="color: #ff641c; text-decoration: none; font-weight: bold;">Logout</a></p>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Fetch dashboard stats for this restaurant
$statsStmt = $pdo->prepare("
    SELECT 
        COUNT(CASE WHEN DATE(created_at) = CURDATE() THEN 1 END) AS today_orders,
        COUNT(CASE WHEN status IN ('pending', 'confirmed', 'preparing') THEN 1 END) AS active_orders,
        COUNT(CASE WHEN status = 'delivered' THEN 1 END) AS delivered_orders,
        COALESCE(SUM(CASE WHEN status = 'delivered' THEN total ELSE 0 END), 0) AS total_revenue
    FROM orders 
    WHERE restaurant_id = ?
");
$statsStmt->execute([$restaurantId]);
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

// Menu item count
$menuCountStmt = $pdo->prepare("SELECT COUNT(*) FROM menu_items WHERE restaurant_id = ? AND is_available = 1");
$menuCountStmt->execute([$restaurantId]);
$activeMenuItems = (int)$menuCountStmt->fetchColumn();

// Fetch Active Kitchen Orders (pending, confirmed, preparing)
$activeOrdersStmt = $pdo->prepare("
    SELECT 
        o.id, o.status, o.total, o.delivery_address, o.created_at,
        u.full_name AS customer_name, u.phone AS customer_phone,
        p.method AS payment_method, p.status AS payment_status
    FROM orders o
    INNER JOIN users u ON u.id = o.user_id
    LEFT JOIN payments p ON p.order_id = o.id
    WHERE o.restaurant_id = ? AND o.status IN ('pending', 'confirmed', 'preparing')
    ORDER BY o.id DESC
");
$activeOrdersStmt->execute([$restaurantId]);
$activeOrders = $activeOrdersStmt->fetchAll(PDO::FETCH_ASSOC);

// Helper for items
$itemsStmt = $pdo->prepare("
    SELECT oi.quantity, oi.unit_price, m.name
    FROM order_items oi
    INNER JOIN menu_items m ON m.id = oi.menu_item_id
    WHERE oi.order_id = ?
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= ownerEscape($restaurant["name"]) ?> | Owner Portal</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { background: #fdfbf7; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1e293b; margin: 0; }
        .owner-nav { background: #ffffff; border-bottom: 1px solid #e2e8f0; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .owner-brand { font-size: 20px; font-weight: 700; color: #ff641c; text-decoration: none; display: flex; align-items: center; gap: 8px; }
        .owner-links { display: flex; gap: 15px; align-items: center; }
        .owner-links a { text-decoration: none; color: #475569; font-weight: 600; padding: 8px 14px; border-radius: 8px; font-size: 14px; transition: all 0.2s; }
        .owner-links a:hover, .owner-links a.active { background: #fff1eb; color: #ff641c; }
        .owner-links .logout-link { color: #dc2626; }
        
        .container { max-width: 1180px; margin: 30px auto; padding: 0 20px; }
        .restaurant-header { background: white; border-radius: 16px; padding: 25px 30px; margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .restaurant-title h1 { margin: 0 0 6px 0; font-size: 24px; color: #0f172a; }
        .restaurant-title p { margin: 0; color: #64748b; font-size: 14px; }
        
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px; margin-bottom: 30px; }
        .stat-card { background: white; border-radius: 16px; padding: 22px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); border: 1px solid #f1f5f9; }
        .stat-card .label { font-size: 13px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card .value { font-size: 30px; font-weight: 700; color: #0f172a; margin: 10px 0 0 0; }
        .stat-card.alert-card .value { color: #ff641c; }
        
        .section-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .section-header h2 { font-size: 20px; margin: 0; color: #0f172a; }
        
        .order-card { background: white; border-radius: 16px; padding: 22px; margin-bottom: 18px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); border: 1px solid #f1f5f9; display: flex; flex-direction: column; gap: 14px; }
        .order-card-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; }
        .order-id { font-weight: 700; font-size: 16px; color: #0f172a; }
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .badge-pending { background: #fef3c7; color: #b45309; }
        .badge-confirmed { background: #dbeafe; color: #1d4ed8; }
        .badge-preparing { background: #ffedd5; color: #c2410c; }
        
        .order-details-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px; font-size: 14px; }
        .items-list { background: #f8fafc; border-radius: 10px; padding: 12px 16px; margin: 8px 0; }
        .items-list ul { margin: 0; padding-left: 18px; }
        
        .status-form { display: flex; gap: 10px; align-items: center; margin-top: 5px; flex-wrap: wrap; }
        .status-select { padding: 9px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 14px; background: white; font-weight: 500; }
        .btn-update { background: #ff641c; color: white; border: none; padding: 9px 16px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 14px; transition: background 0.2s; }
        .btn-update:hover { background: #e05312; }
        
        .empty-orders { background: white; border-radius: 16px; padding: 50px 20px; text-align: center; color: #64748b; }
        .admin-switcher { background: #eff6ff; border: 1px solid #bfdbfe; padding: 6px 12px; border-radius: 8px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
    </style>
</head>
<body>

<nav class="owner-nav">
    <a href="index.php" class="owner-brand">
        🍔 Foodie<span>Express</span> <span style="font-size: 12px; background: #fff1eb; color: #ff641c; padding: 2px 8px; border-radius: 6px;">Owner Portal</span>
    </a>
    
    <div class="owner-links">
        <a href="index.php" class="active">Dashboard</a>
        <a href="orders.php">Incoming Orders <?php if (!empty($activeOrders)): ?><span style="background: #ff641c; color: white; padding: 2px 6px; border-radius: 10px; font-size: 11px;"><?= count($activeOrders) ?></span><?php endif; ?></a>
        <a href="menu.php">Menu Items</a>
        <?php if ($userRole === "admin"): ?>
            <a href="../admin/index.php" style="background: #e2e8f0;">Return to Admin</a>
        <?php endif; ?>
        <a href="../logout.php" class="logout-link">Logout</a>
    </div>
</nav>

<div class="container">
    <div class="restaurant-header">
        <div class="restaurant-title">
            <h1><?= ownerEscape($restaurant["name"]) ?></h1>
            <p>📍 <?= ownerEscape($restaurant["location"]) ?> &bull; Cuisine: <?= ownerEscape($restaurant["cuisine"]) ?> &bull; Logged in as: <strong><?= ownerEscape($currentUser["full_name"]) ?></strong></p>
        </div>
        
        <?php if ($userRole === "admin" && count($allRestaurants) > 1): ?>
            <form method="GET" class="admin-switcher">
                <span><strong>Admin View:</strong></span>
                <select name="restaurant_id" onchange="this.form.submit()" style="padding: 4px 8px; border-radius: 6px; border: 1px solid #cbd5e1;">
                    <?php foreach ($allRestaurants as $r): ?>
                        <option value="<?= (int)$r["id"] ?>" <?= $r["id"] == $restaurantId ? "selected" : "" ?>>
                            <?= ownerEscape($r["name"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php endif; ?>
    </div>

    <div class="stats-grid">
        <div class="stat-card alert-card">
            <div class="label">Kitchen Orders To Prepare</div>
            <div class="value"><?= (int)$stats["active_orders"] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Today's Orders</div>
            <div class="value"><?= (int)$stats["today_orders"] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Delivered Orders</div>
            <div class="value"><?= (int)$stats["delivered_orders"] ?></div>
        </div>
        <div class="stat-card">
            <div class="label">Total Revenue</div>
            <div class="value">Rs. <?= number_format((float)$stats["total_revenue"], 2) ?></div>
        </div>
    </div>

    <div class="section-header">
        <h2>⚡ Urgent Kitchen Orders</h2>
        <a href="orders.php" style="color: #ff641c; font-weight: 600; text-decoration: none;">View All Orders &rarr;</a>
    </div>

    <?php if (empty($activeOrders)): ?>
        <div class="empty-orders">
            <p style="font-size: 32px; margin: 0 0 10px 0;">✨</p>
            <h3 style="margin: 0; color: #1e293b;">All caught up!</h3>
            <p style="margin: 8px 0 0 0;">No pending or preparing orders right now. New customer orders will show up here automatically.</p>
        </div>
    <?php else: ?>
        <?php foreach ($activeOrders as $order): ?>
            <?php
            $itemsStmt->execute([(int)$order["id"]]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
            $statusClass = "badge-" . strtolower($order["status"]);
            ?>
            <div class="order-card">
                <div class="order-card-header">
                    <span class="order-id">Order #<?= (int)$order["id"] ?></span>
                    <div>
                        <span class="badge <?= $statusClass ?>"><?= ownerEscape(str_replace('_', ' ', $order["status"])) ?></span>
                        <span style="font-size: 13px; color: #64748b; margin-left: 10px;"><?= date("h:i A, d M", strtotime($order["created_at"])) ?></span>
                    </div>
                </div>

                <div class="order-details-grid">
                    <div>
                        <strong>Customer Details:</strong>
                        <p style="margin: 4px 0;">👤 <?= ownerEscape($order["customer_name"]) ?></p>
                        <?php if (!empty($order["customer_phone"])): ?>
                            <p style="margin: 4px 0;">📞 <a href="tel:<?= ownerEscape($order["customer_phone"]) ?>" style="color: #ff641c;"><?= ownerEscape($order["customer_phone"]) ?></a></p>
                        <?php endif; ?>
                        <p style="margin: 4px 0;">📍 <?= ownerEscape($order["delivery_address"]) ?></p>
                    </div>

                    <div>
                        <strong>Items to Cook / Prepare:</strong>
                        <div class="items-list">
                            <ul>
                                <?php foreach ($items as $item): ?>
                                    <li><strong><?= (int)$item["quantity"] ?>x</strong> <?= ownerEscape($item["name"]) ?> (Rs. <?= number_format((float)$item["unit_price"], 2) ?>)</li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                        <p style="margin: 6px 0; font-size: 15px;"><strong>Order Total:</strong> Rs. <?= number_format((float)$order["total"], 2) ?> (<?= strtoupper($order["payment_method"]) ?>)</p>
                    </div>
                </div>

                <form action="update_status.php" method="POST" class="status-form">
                    <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION["owner_csrf"]) ?>">
                    <input type="hidden" name="order_id" value="<?= (int)$order["id"] ?>">
                    <input type="hidden" name="current_status" value="<?= ownerEscape($order["status"]) ?>">
                    
                    <label for="status_<?= (int)$order["id"] ?>" style="font-weight: 600; font-size: 13px; color: #475569;">Update Kitchen Status:</label>
                    <select name="status" id="status_<?= (int)$order["id"] ?>" class="status-select">
                        <?php if ($order["status"] === "pending"): ?>
                            <option value="confirmed">Confirm Order</option>
                            <option value="preparing">Start Preparing</option>
                            <option value="cancelled">Cancel Order</option>
                        <?php elseif ($order["status"] === "confirmed"): ?>
                            <option value="preparing">Start Preparing</option>
                            <option value="cancelled">Cancel Order</option>
                        <?php elseif ($order["status"] === "preparing"): ?>
                            <option value="out_for_delivery">Food Ready & Out for Delivery</option>
                            <option value="cancelled">Cancel Order</option>
                        <?php endif; ?>
                    </select>

                    <button type="submit" class="btn-update">Update Status</button>
                </form>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>
