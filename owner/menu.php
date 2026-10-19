<?php
require_once __DIR__ . "/auth_owner.php";

if (!$restaurant) {
    header("Location: index.php");
    exit;
}

$categories = $pdo->query("SELECT id, name FROM categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

$message = "";
$error = "";

// Handle Actions (Add, Edit, Toggle Availability, Delete)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $submittedToken = $_POST["csrf_token"] ?? "";
    if (!hash_equals($_SESSION["owner_csrf"], $submittedToken)) {
        http_response_code(403);
        exit("Invalid security token.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "toggle_availability") {
        $itemId = (int)($_POST["item_id"] ?? 0);
        $toggleStmt = $pdo->prepare("
            UPDATE menu_items 
            SET is_available = CASE WHEN is_available = 1 THEN 0 ELSE 1 END 
            WHERE id = ? AND restaurant_id = ?
        ");
        $toggleStmt->execute([$itemId, $restaurantId]);
        header("Location: menu.php?msg=availability_updated");
        exit;
    }

    if ($action === "add_item") {
        $name = trim($_POST["name"] ?? "");
        $categoryId = (int)($_POST["category_id"] ?? 0);
        $price = (float)($_POST["price"] ?? 0);
        $description = trim($_POST["description"] ?? "");
        $imageUrl = trim($_POST["image_url"] ?? "");

        if ($name === "" || $price <= 0 || $categoryId <= 0) {
            $error = "Please provide a valid dish name, category, and positive price.";
        } else {
            $addStmt = $pdo->prepare("
                INSERT INTO menu_items (restaurant_id, category_id, name, description, price, image_url, is_available)
                VALUES (?, ?, ?, ?, ?, ?, 1)
            ");
            $addStmt->execute([$restaurantId, $categoryId, $name, $description, $price, $imageUrl]);
            header("Location: menu.php?msg=item_added");
            exit;
        }
    }

    if ($action === "delete_item") {
        $itemId = (int)($_POST["item_id"] ?? 0);
        $delStmt = $pdo->prepare("DELETE FROM menu_items WHERE id = ? AND restaurant_id = ?");
        $delStmt->execute([$itemId, $restaurantId]);
        header("Location: menu.php?msg=item_deleted");
        exit;
    }
}

// Fetch all menu items for this restaurant
$itemsStmt = $pdo->prepare("
    SELECT m.*, c.name AS category_name
    FROM menu_items m
    LEFT JOIN categories c ON c.id = m.category_id
    WHERE m.restaurant_id = ?
    ORDER BY m.id DESC
");
$itemsStmt->execute([$restaurantId]);
$menuItems = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Manage Menu | <?= ownerEscape($restaurant["name"]) ?></title>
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
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; gap: 15px; }
        .page-header h1 { margin: 0; font-size: 24px; color: #0f172a; }
        
        .grid-layout { display: grid; grid-template-columns: 350px 1fr; gap: 30px; align-items: start; }
        @media (max-width: 860px) { .grid-layout { grid-template-columns: 1fr; } }
        
        .form-card { background: white; border-radius: 16px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); border: 1px solid #f1f5f9; }
        .form-card h2 { margin-top: 0; font-size: 18px; color: #0f172a; margin-bottom: 15px; }
        .form-group { margin-bottom: 15px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; color: #475569; margin-bottom: 6px; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; box-sizing: border-box; padding: 10px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 14px; }
        .form-group textarea { height: 75px; resize: vertical; }
        .btn-submit { width: 100%; background: #ff641c; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 15px; }
        .btn-submit:hover { background: #e05312; }
        
        .menu-table-card { background: white; border-radius: 16px; padding: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.03); border: 1px solid #f1f5f9; }
        .menu-table { width: 100%; border-collapse: collapse; }
        .menu-table th { text-align: left; padding: 12px 10px; font-size: 13px; color: #64748b; text-transform: uppercase; border-bottom: 2px solid #f1f5f9; }
        .menu-table td { padding: 14px 10px; border-bottom: 1px solid #f1f5f9; font-size: 14px; vertical-align: middle; }
        
        .dish-info { display: flex; align-items: center; gap: 12px; }
        .dish-img { width: 48px; height: 48px; border-radius: 8px; object-fit: cover; background: #f1f5f9; }
        
        .badge-available { background: #dcfce7; color: #15803d; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; }
        .badge-soldout { background: #fee2e2; color: #b91c1c; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 700; }
        
        .btn-toggle { background: #f8fafc; border: 1px solid #cbd5e1; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; color: #475569; }
        .btn-toggle:hover { background: #e2e8f0; }
        
        .btn-delete { background: none; border: none; color: #dc2626; cursor: pointer; font-size: 13px; font-weight: 600; }
        .btn-delete:hover { text-decoration: underline; }
        
        .alert-success { background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 500; }
        .alert-error { background: #fee2e2; border: 1px solid #fca5a5; color: #991b1b; padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 500; }
    </style>
</head>
<body>

<nav class="owner-nav">
    <a href="index.php" class="owner-brand">
        🍔 Foodie<span>Express</span> <span style="font-size: 12px; background: #fff1eb; color: #ff641c; padding: 2px 8px; border-radius: 6px;">Owner Portal</span>
    </a>
    
    <div class="owner-links">
        <a href="index.php">Dashboard</a>
        <a href="orders.php">Incoming Orders</a>
        <a href="menu.php" class="active">Menu Items</a>
        <?php if ($userRole === "admin"): ?>
            <a href="../admin/index.php" style="background: #e2e8f0;">Return to Admin</a>
        <?php endif; ?>
        <a href="../logout.php" class="logout-link">Logout</a>
    </div>
</nav>

<div class="container">
    <div class="page-header">
        <div>
            <h1>Menu Management &bull; <?= ownerEscape($restaurant["name"]) ?></h1>
            <p style="margin: 4px 0 0 0; color: #64748b; font-size: 14px;">Add new dishes or mark items as Available / Sold Out</p>
        </div>
    </div>

    <?php if (isset($_GET["msg"]) && $_GET["msg"] === "item_added"): ?>
        <div class="alert-success">✅ New menu item added successfully!</div>
    <?php elseif (isset($_GET["msg"]) && $_GET["msg"] === "availability_updated"): ?>
        <div class="alert-success">✅ Item availability updated!</div>
    <?php elseif (isset($_GET["msg"]) && $_GET["msg"] === "item_deleted"): ?>
        <div class="alert-success">🗑️ Item removed from menu!</div>
    <?php endif; ?>

    <?php if ($error !== ""): ?>
        <div class="alert-error"><?= ownerEscape($error) ?></div>
    <?php endif; ?>

    <div class="grid-layout">
        <!-- Add New Dish Form -->
        <div class="form-card">
            <h2>➕ Add New Dish</h2>
            <form action="menu.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION["owner_csrf"]) ?>">
                <input type="hidden" name="action" value="add_item">

                <div class="form-group">
                    <label for="name">Dish Name:</label>
                    <input type="text" id="name" name="name" required placeholder="e.g. Crispy Zinger Burger">
                </div>

                <div class="form-group">
                    <label for="category_id">Category:</label>
                    <select id="category_id" name="category_id" required>
                        <option value="">-- Select Category --</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat["id"] ?>"><?= ownerEscape($cat["name"]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="price">Price (PKR / Rs.):</label>
                    <input type="number" step="0.01" id="price" name="price" required placeholder="e.g. 550">
                </div>

                <div class="form-group">
                    <label for="description">Description:</label>
                    <textarea id="description" name="description" placeholder="Ingredients, taste, serving size..."></textarea>
                </div>

                <div class="form-group">
                    <label for="image_url">Image URL:</label>
                    <input type="url" id="image_url" name="image_url" placeholder="https://images.unsplash.com/...">
                </div>

                <button type="submit" class="btn-submit">Add to Menu</button>
            </form>
        </div>

        <!-- Menu Items List -->
        <div class="menu-table-card">
            <h2 style="margin-top: 0; font-size: 18px; color: #0f172a; margin-bottom: 15px;">Your Restaurant's Menu (<?= count($menuItems) ?> items)</h2>

            <?php if (empty($menuItems)): ?>
                <p style="color: #64748b; text-align: center; padding: 30px;">No menu items added yet. Use the form on the left to add your first dish!</p>
            <?php else: ?>
                <table class="menu-table">
                    <thead>
                        <tr>
                            <th>Dish</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($menuItems as $item): ?>
                            <tr>
                                <td>
                                    <div class="dish-info">
                                        <?php if (!empty($item["image_url"])): ?>
                                            <img src="<?= ownerEscape($item["image_url"]) ?>" alt="<?= ownerEscape($item["name"]) ?>" class="dish-img" onerror="this.style.display='none'">
                                        <?php endif; ?>
                                        <div>
                                            <strong><?= ownerEscape($item["name"]) ?></strong>
                                            <?php if (!empty($item["description"])): ?>
                                                <div style="font-size: 12px; color: #64748b;"><?= ownerEscape(substr($item["description"], 0, 50)) ?><?= strlen($item["description"]) > 50 ? '...' : '' ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td><span style="font-size: 13px; color: #475569;"><?= ownerEscape($item["category_name"] ?? "General") ?></span></td>
                                <td><strong>Rs. <?= number_format((float)$item["price"], 2) ?></strong></td>
                                <td>
                                    <?php if ($item["is_available"] == 1): ?>
                                        <span class="badge-available">Available</span>
                                    <?php else: ?>
                                        <span class="badge-soldout">Sold Out</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 8px; align-items: center;">
                                        <form action="menu.php" method="POST" style="margin: 0;">
                                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION["owner_csrf"]) ?>">
                                            <input type="hidden" name="action" value="toggle_availability">
                                            <input type="hidden" name="item_id" value="<?= (int)$item["id"] ?>">
                                            <button type="submit" class="btn-toggle">
                                                <?= $item["is_available"] == 1 ? "Mark Sold Out" : "Mark Available" ?>
                                            </button>
                                        </form>

                                        <form action="menu.php" method="POST" style="margin: 0;" onsubmit="return confirm('Are you sure you want to delete this menu item?');">
                                            <input type="hidden" name="csrf_token" value="<?= ownerEscape($_SESSION["owner_csrf"]) ?>">
                                            <input type="hidden" name="action" value="delete_item">
                                            <input type="hidden" name="item_id" value="<?= (int)$item["id"] ?>">
                                            <button type="submit" class="btn-delete">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>
