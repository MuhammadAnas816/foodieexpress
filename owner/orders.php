<?php
require_once __DIR__ . "/auth_owner.php";

if (!$restaurant) {
    header("Location: index.php");
    exit;
}

$statusFilter = trim($_GET["status"] ?? "all");
$validStatuses = ["pending", "confirmed", "preparing", "out_for_delivery", "delivered", "cancelled"];

$query = "
    SELECT 
        o.id, o.status, o.subtotal, o.delivery_fee, o.total, o.delivery_address, o.created_at,
        u.full_name AS customer_name, u.phone AS customer_phone,
        p.method AS payment_method, p.status AS payment_status
    FROM orders o
    INNER JOIN users u ON u.id = o.user_id
    LEFT JOIN payments p ON p.order_id = o.id
    WHERE o.restaurant_id = :restaurant_id
";

$params = [":restaurant_id" => $restaurantId];

if (in_array($statusFilter, $validStatuses, true)) {
    $query .= " AND o.status = :status";
    $params[":status"] = $statusFilter;
}

$query .= " ORDER BY o.id DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$orders = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Count per status for tabs
$countsStmt = $pdo->prepare("
    SELECT status, COUNT(*) AS count
    FROM orders
    WHERE restaurant_id = ?
    GROUP BY status
");
$countsStmt->execute([$restaurantId]);
$statusCounts = $countsStmt->fetchAll(PDO::FETCH_KEY_PAIR);
$totalOrdersCount = array_sum($statusCounts);

$itemsStmt = $pdo->prepare("
    SELECT oi.quantity, oi.unit_price, m.name
    FROM order_items oi
    INNER JOIN menu_items m ON m.id = oi.menu_item_id
    WHERE oi.order_id = ?
");

$allowedTransitions = [
    "pending" => ["confirmed", "preparing", "cancelled"],
    "confirmed" => ["preparing", "cancelled"],
    "preparing" => ["out_for_delivery", "cancelled"],
    "out_for_delivery" => ["delivered"],
    "delivered" => [],
    "cancelled" => []
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Orders | <?= ownerEscape($restaurant["name"]) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        body { background: #fdfbf7; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #1e293b; margin: 0; }
        .owner-nav { background: #ffffff; border-bottom: 1px solid #e2e8f0; padding: 15px 30px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; }
        .owner-brand { font-size: 20px; font-weight: 700; color: #ff641c; text-decoration: none; }
        .owner-links { display: flex; gap: 15px; align-items: center; }
        .owner-links a { text-decoration: none; color: #475569; font-weight: 600; padding: 8px 14px; border-radius: 8px; font-size: 14px; transition: all 0.2s; }
        .owner-links a:hover, .owner-links a.active { background: #fff1eb; color: #ff641c; }
        .owner-links .logout-link { color: #dc2626; }
        
        .container { max-width: 1180px; margin: 30px auto; padding: 0 20px; }
        .page-title { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px; }
        .page-title h1 { margin: 0; font-size: 24px; color: #0f172a; }
        
        .tabs { display: flex; gap: 8px; overflow-x: auto; padding-bottom: 10px; margin-bottom: 25px; border-bottom: 1px solid #e2e8f0; }
        .tab-btn { text-decoration: none; padding: 8px 16px; border-radius: 20px; font-size: 13px; font-weight: 600; color: #64748b; background: white; border: 1px solid #e2e8f0; white-space: nowrap; transition: all 0.2s; }
        .tab-btn:hover { background: #f8fafc; color: #0f172a; }
        .tab-btn.active { background: #ff641c; color: white; border-color: #ff641c; }
        
        .order-card { background: white; border-radius: 16px; padding: 22px; margin-bottom: 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); border: 1px solid #f1f5f9; }
        .order-card-header { display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #f1f5f9; padding-bottom: 12px; margin-bottom: 15px; }
        
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; text-transform: uppercase; }
        .badge-pending { background: #fef3c7; color: #b45309; }
        .badge-confirmed { background: #dbeafe; color: #1d4ed8; }
        .badge-preparing { background: #ffedd5; color: #c2410c; }
        .badge-out_for_delivery { background: #e0e7ff; color: #4338ca; }
        .badge-delivered { background: #dcfce7; color: #15803d; }
        .badge-cancelled { background: #fee2e2; color: #b91c1c; }
        
        .order-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 20px; font-size: 14px; }
        .items-box { background: #f8fafc; border-radius: 12px; padding: 14px 18px; margin-top: 6px; }
        .items-box table { width: 100%; border-collapse: collapse; }
        .items-box td { padding: 6px 0; border-bottom: 1px dashed #e2e8f0; }
        .items-box tr:last-child td { border-bottom: none; }
        
        .status-form { display: flex; gap: 10px; align-items: center; margin-top: 15px; padding-top: 15px; border-top: 1px solid #f1f5f9; flex-wrap: wrap; }
        .status-select { padding: 9px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 14px; background: white; font-weight: 500; }
        .btn-update { background: #ff641c; color: white; border: none; padding: 9px 16px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: 14px; }
        .btn-update:hover { background: #e05312; }
        
        .success-banner { background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 500; }
    </style>
</head>
<body>

<nav class="owner-nav">
    <a href="index.php" class="owner-brand">
        🍔 Foodie<span>Express</span> <span style="font-size: 12px; background: #fff1eb; color: #ff641c; padding: 2px 8px; border-radius: 6px;">Owner Portal</span>
    </a>
    
    <div class="owner-links">
        <a href="index.php">Dashboard</a>
        <a href="orders.php" class="active">Incoming Orders</a>
        <a href="menu.php">Menu Items</a>
        <?php if ($userRole === "admin"): ?>
            <a href="../admin/index.php" style="background: #e2e8f0;">Return to Admin</a>
        <?php endif; ?>
        <a href="../logout.php" class="logout-link">Logout</a>
    </div>
</nav>

<div class="container">
    <div class="page-title">
        <div>
            <h1>Orders &bull; <?= ownerEscape($restaurant["name"]) ?></h1>
            <p style="margin: 4px 0 0 0; color: #64748b; font-size: 14px;">Live tracking and kitchen order processing</p>
        </div>
    </div>

    <?php if (isset($_GET["updated"])): ?>
        <div class="success-banner">✅ Order status updated successfully!</div>
    <?php endif; ?>

    <div class="tabs">
        <a href="orders.php?status=all" class="tab-btn <?= $statusFilter === 'all' ? 'active' : '' ?>">
            All Orders (<?= $totalOrdersCount ?>)
        </a>
        <a href="orders.php?status=pending" class="tab-btn <?= $statusFilter === 'pending' ? 'active' : '' ?>">
            Pending (<?= (int)($statusCounts["pending"] ?? 0) ?>)
        </a>
        <a href="orders.php?status=confirmed" class="tab-btn <?= $statusFilter === 'confirmed' ? 'active' : '' ?>">
            Confirmed (<?= (int)($statusCounts["confirmed"] ?? 0) ?>)
        </a>
        <a href="orders.php?status=preparing" class="tab-btn <?= $statusFilter === 'preparing' ? 'active' : '' ?>">
            Preparing (<?= (int)($statusCounts["preparing"] ?? 0) ?>)
        </a>
        <a href="orders.php?status=out_for_delivery" class="tab-btn <?= $statusFilter === 'out_for_delivery' ? 'active' : '' ?>">
            Out for Delivery (<?= (int)($statusCounts["out_for_delivery"] ?? 0) ?>)
        </a>
        <a href="orders.php?status=delivered" class="tab-btn <?= $statusFilter === 'delivered' ? 'active' : '' ?>">
            Delivered (<?= (int)($statusCounts["delivered"] ?? 0) ?>)
        </a>
        <a href="orders.php?status=cancelled" class="tab-btn <?= $statusFilter === 'cancelled' ? 'active' : '' ?>">
            Cancelled (<?= (int)($statusCounts["cancelled"] ?? 0) ?>)
        </a>
    </div>

    <?php if (empty($orders)): ?>
        <div style="background: white; border-radius: 16px; padding: 50px 20px; text-align: center; color: #64748b;">
            <p style="font-size: 32px; margin: 0 0 10px 0;">📋</p>
            <h3>No orders found in this category</h3>
            <p>Orders placed by customers will appear here in real-time.</p>
        </div>
    <?php else: ?>
        <?php foreach ($orders as $order): ?>
            <?php
            $itemsStmt->execute([(int)$order["id"]]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
            $statusClass = "badge-" . strtolower($order["status"]);
            $transitions = $allowedTransitions[$order["status"]] ?? [];
            ?>
            <div class="order-card">
                <div class="order-card-header">
                    <div>
                        <strong style="font-size: 17px; color: #0f172a;">Order #<?= (int)$order["id"] ?></strong>
                        <span style="color: #64748b; font-size: 13px; margin-left: 12px;"><?= date("D, d M Y - h:i A", strtotime($order["created_at"])) ?></span>
                    </div>
                    <div>
                        <span class="badge <?= $statusClass ?>"><?= ownerEscape(str_replace('_', ' ', $order["status"])) ?></span>
                    </div>
                </div>

                <div class="order-grid">
                    <div>
                        <strong style="color: #475569;">Delivery Information:</strong>
                        <p style="margin: 6px 0;">👤 <strong><?= ownerEscape($order["customer_name"]) ?></strong></p>
                        <?php if (!empty($order["customer_phone"])): ?>
                            <p style="margin: 6px 0;">📞 Phone: <a href="tel:<?= ownerEscape($order["customer_phone"]) ?>" style="color: #ff641c; text-decoration: none; font-weight: 600;"><?= ownerEscape($order["customer_phone"]) ?></a></p>
                        <?php endif; ?>
                        <p style="margin: 6px 0; color: #334155;">📍 Address: <?= ownerEscape($order["delivery_address"]) ?></p>
                        <p style="margin: 6px 0; font-size: 13px; color: #64748b;">💳 Payment: <strong><?= strtoupper($order["payment_method"] ?? "COD") ?></strong> (<?= ucfirst($order["payment_status"] ?? "pending") ?>)</p>
                    </div>

                    <div>
                        <strong style="color: #475569;">Ordered Items:</strong>
                        <div class="items-box">
                            <table>
                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td><strong><?= (int)$item["quantity"] ?>x</strong> <?= ownerEscape($item["name"]) ?></td>
                                        <td style="text-align: right; font-weight: 600;">Rs. <?= number_format((float)($item["unit_price"] * $item["quantity"]), 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <tr>
                                    <td style="color: #64748b; padding-top: 8px;">Delivery Fee:</td>
                                    <td style="text-align: right; color: #64748b; padding-top: 8px;">Rs. <?= number_format((float)$order["delivery_fee"], 2) ?></td>
                                </tr>
                                <tr>
                                    <td style="font-weight: 700; font-size: 15px; padding-top: 8px; color: #0f172a;">Total:</td>
                                    <td style="text-align: right; font-weight: 700; font-size: 15px; padding-top: 8px; color: #ff641c;">Rs. <?= number_format((float)$order["total"], 2) ?></td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>

                <?php if (!empty($transitions)): ?>
                    <form action="update_status.php" method="POST" class="status-form">
                        <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION["owner_csrf"]) ?>">
                        <input type="hidden" name="order_id" value="<?= (int)$order["id"] ?>">
                        <input type="hidden" name="current_status" value="<?= ownerEscape($order["status"]) ?>">
                        
                        <label for="status_<?= (int)$order["id"] ?>" style="font-weight: 600; font-size: 13px; color: #475569;">Update Status:</label>
                        <select name="status" id="status_<?= (int)$order["id"] ?>" class="status-select">
                            <?php foreach ($transitions as $targetStatus): ?>
                                <option value="<?= ownerEscape($targetStatus) ?>">
                                    Mark as: <?= ownerEscape(ucwords(str_replace('_', ' ', $targetStatus))) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <button type="submit" class="btn-update">Save Status</button>
                    </form>
                <?php else: ?>
                    <p style="margin: 15px 0 0 0; font-size: 13px; color: #64748b; border-top: 1px solid #f1f5f9; padding-top: 12px;">
                        <em>This order is in final state (<?= ownerEscape($order["status"]) ?>). No further status updates available.</em>
                    </p>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</body>
</html>
