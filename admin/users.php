<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

// Verify administrator privileges
$adminStmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
$adminStmt->execute([(int)$_SESSION["user_id"]]);
if ($adminStmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

if (empty($_SESSION["admin_users_csrf"])) {
    $_SESSION["admin_users_csrf"] = bin2hex(random_bytes(32));
}

function userEscape($val) {
    return htmlspecialchars((string)($val ?? ""), ENT_QUOTES, "UTF-8");
}

$success = "";
$error = "";

// Fetch all restaurants for dropdowns
$restaurants = $pdo->query("SELECT id, name, owner_id FROM restaurants ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Handle Actions (Create Owner, Change Role & Assign Restaurant)
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";
    if (!hash_equals($_SESSION["admin_users_csrf"], $token)) {
        http_response_code(403);
        exit("Invalid security token.");
    }

    $action = $_POST["action"] ?? "";

    // 1. Create a brand new Restaurant Owner account
    if ($action === "create_owner") {
        $name = trim($_POST["name"] ?? "");
        $email = strtolower(trim($_POST["email"] ?? ""));
        $password = $_POST["password"] ?? "";
        $phone = trim($_POST["phone"] ?? "");
        $restaurantId = (int)($_POST["restaurant_id"] ?? 0);

        if ($name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            $error = "Please provide a valid name, valid email, and password of at least 6 characters.";
        } else {
            // Check if email already registered
            $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
            $checkStmt->execute([$email]);
            if ($checkStmt->fetch()) {
                $error = "An account with this email address already exists.";
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $insertStmt = $pdo->prepare("
                    INSERT INTO users (full_name, email, password_hash, phone, role)
                    VALUES (?, ?, ?, ?, 'owner')
                ");
                $insertStmt->execute([$name, $email, $hash, $phone ?: null]);
                $newUserId = (int)$pdo->lastInsertId();

                if ($restaurantId > 0) {
                    // Link this restaurant to the new owner
                    $linkStmt = $pdo->prepare("UPDATE restaurants SET owner_id = ? WHERE id = ?");
                    $linkStmt->execute([$newUserId, $restaurantId]);
                }

                $success = "Restaurant Owner account created successfully for '$name'!";
            }
        }
    }

    // 2. Change Role & Assign Restaurant for existing user
    if ($action === "update_user_role") {
        $targetUserId = (int)($_POST["user_id"] ?? 0);
        $newRole = $_POST["role"] ?? "customer";
        $assignRestId = (int)($_POST["restaurant_id"] ?? 0);

        if (!in_array($newRole, ["customer", "owner", "admin"], true) || $targetUserId <= 0) {
            $error = "Invalid role update requested.";
        } else {
            // Update role
            $roleUpdateStmt = $pdo->prepare("UPDATE users SET role = ? WHERE id = ?");
            $roleUpdateStmt->execute([$newRole, $targetUserId]);

            // If role is owner and restaurant selected, update ownership
            if ($newRole === "owner") {
                // Clear any previous restaurant this user owned
                $clearStmt = $pdo->prepare("UPDATE restaurants SET owner_id = NULL WHERE owner_id = ?");
                $clearStmt->execute([$targetUserId]);

                if ($assignRestId > 0) {
                    $assignStmt = $pdo->prepare("UPDATE restaurants SET owner_id = ? WHERE id = ?");
                    $assignStmt->execute([$targetUserId, $assignRestId]);
                }
            } elseif ($newRole !== "owner") {
                // Remove ownership if role changed to customer or admin
                $clearStmt = $pdo->prepare("UPDATE restaurants SET owner_id = NULL WHERE owner_id = ?");
                $clearStmt->execute([$targetUserId]);
            }

            $success = "User role and restaurant assignment updated!";
        }
    }
}

// Fetch all users with their owned restaurants
$usersStmt = $pdo->query("
    SELECT 
        u.id, u.full_name, u.email, u.phone, u.role, u.created_at,
        r.id AS restaurant_id, r.name AS restaurant_name
    FROM users u
    LEFT JOIN restaurants r ON r.owner_id = u.id
    ORDER BY u.id DESC
");
$users = $usersStmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>User & Owner Access Management | FoodieExpress</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f6f7fb; font-family: Arial, sans-serif; color: #202638; }
        .topbar { background: #172033; color: white; padding: 20px 5%; display: flex; justify-content: space-between; align-items: center; gap: 15px; flex-wrap: wrap; }
        .topbar h2 { margin: 0; font-size: 22px; }
        .topbar a { color: white; text-decoration: none; background: #344054; padding: 9px 15px; border-radius: 8px; font-size: 14px; font-weight: bold; }
        .topbar a.primary { background: #ff641c; }
        
        .container { max-width: 1200px; margin: 30px auto; padding: 0 20px; }
        .grid-layout { display: grid; grid-template-columns: 360px 1fr; gap: 25px; align-items: start; }
        @media (max-width: 900px) { .grid-layout { grid-template-columns: 1fr; } }
        
        .card { background: white; border-radius: 16px; padding: 25px; box-shadow: 0 4px 15px rgba(0,0,0,0.04); border: 1px solid #eef0f4; }
        .card h3 { margin-top: 0; font-size: 18px; color: #172033; margin-bottom: 15px; }
        
        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-weight: 600; font-size: 13px; color: #475569; margin-bottom: 5px; }
        .form-group input, .form-group select { width: 100%; padding: 10px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 14px; }
        .btn-submit { width: 100%; background: #ff641c; color: white; border: none; padding: 12px; border-radius: 8px; font-weight: 700; cursor: pointer; font-size: 14px; }
        .btn-submit:hover { background: #e05312; }
        
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; padding: 12px 10px; font-size: 12px; color: #64748b; text-transform: uppercase; border-bottom: 2px solid #f1f5f9; }
        td { padding: 14px 10px; border-bottom: 1px solid #f1f5f9; font-size: 14px; vertical-align: middle; }
        
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 700; text-transform: uppercase; display: inline-block; }
        .badge-admin { background: #fee2e2; color: #b91c1c; }
        .badge-owner { background: #ffedd5; color: #c2410c; }
        .badge-customer { background: #dbeafe; color: #1d4ed8; }
        
        .inline-form { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .inline-select { padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 13px; }
        .btn-save-sm { background: #0f172a; color: white; border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; }
        .btn-save-sm:hover { background: #334155; }
        
        .alert-success { background: #dcfce7; border: 1px solid #86efac; color: #166534; padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 500; }
        .alert-error { background: #fee2e2; border: 1px solid #fca5a5; color: #991b1b; padding: 12px 18px; border-radius: 10px; margin-bottom: 20px; font-weight: 500; }
    </style>
</head>
<body>

<div class="topbar">
    <h2>🍔 FoodieExpress &bull; User & Owner Management</h2>
    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
        <a href="index.php">Dashboard</a>
        <a href="restaurants.php">Restaurants</a>
        <a href="orders.php">Orders</a>
        <a href="users.php" class="primary">User Access & Roles</a>
        <a href="../logout.php" style="background: #b91c1c;">Logout</a>
    </div>
</div>

<div class="container">
    <?php if ($success !== ""): ?>
        <div class="alert-success">✅ <?= userEscape($success) ?></div>
    <?php endif; ?>
    <?php if ($error !== ""): ?>
        <div class="alert-error">⚠️ <?= userEscape($error) ?></div>
    <?php endif; ?>

    <div class="grid-layout">
        <!-- Create Restaurant Owner Account -->
        <div class="card">
            <h3>➕ Create Restaurant Owner</h3>
            <p style="font-size: 13px; color: #64748b; margin-top: -5px; margin-bottom: 15px;">
                Create an account for a restaurant manager. They can log in to view their kitchen orders.
            </p>

            <form action="users.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= userEscape($_SESSION["admin_users_csrf"]) ?>">
                <input type="hidden" name="action" value="create_owner">

                <div class="form-group">
                    <label for="name">Owner Full Name:</label>
                    <input type="text" id="name" name="name" required placeholder="e.g. Tariq Khan">
                </div>

                <div class="form-group">
                    <label for="email">Owner Email (Login ID):</label>
                    <input type="email" id="email" name="email" required placeholder="e.g. owner@pizzaparadise.com">
                </div>

                <div class="form-group">
                    <label for="password">Initial Password:</label>
                    <input type="password" id="password" name="password" required placeholder="At least 6 characters">
                </div>

                <div class="form-group">
                    <label for="phone">Phone Number:</label>
                    <input type="text" id="phone" name="phone" placeholder="e.g. 03001234567">
                </div>

                <div class="form-group">
                    <label for="restaurant_id">Assign to Restaurant:</label>
                    <select id="restaurant_id" name="restaurant_id" required>
                        <option value="">-- Select Restaurant --</option>
                        <?php foreach ($restaurants as $r): ?>
                            <option value="<?= (int)$r["id"] ?>">
                                <?= userEscape($r["name"]) ?> <?= $r["owner_id"] ? "(Current Owner Assigned)" : "(No Owner)" ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="submit" class="btn-submit">Create Owner Account</button>
            </form>
        </div>

        <!-- Users & Role Assignment List -->
        <div class="card">
            <h3>👥 All Users & Permissions (<?= count($users) ?> users)</h3>
            <p style="font-size: 13px; color: #64748b; margin-top: -5px; margin-bottom: 15px;">
                Change any user's role to Owner or Admin, or assign them to a restaurant.
            </p>

            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Current Role</th>
                            <th>Assigned Restaurant</th>
                            <th>Change Access</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                            <tr>
                                <td>
                                    <strong><?= userEscape($u["full_name"]) ?></strong>
                                    <div style="font-size: 12px; color: #64748b;"><?= userEscape($u["email"]) ?></div>
                                    <?php if (!empty($u["phone"])): ?>
                                        <div style="font-size: 11px; color: #94a3b8;">📞 <?= userEscape($u["phone"]) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge badge-<?= userEscape($u["role"]) ?>">
                                        <?= userEscape($u["role"]) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($u["restaurant_name"])): ?>
                                        <strong style="color: #0f172a;">🍽️ <?= userEscape($u["restaurant_name"]) ?></strong>
                                    <?php elseif ($u["role"] === "owner"): ?>
                                        <span style="color: #dc2626; font-size: 12px;">⚠️ No restaurant assigned</span>
                                    <?php else: ?>
                                        <span style="color: #94a3b8; font-size: 12px;">—</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <form action="users.php" method="POST" class="inline-form">
                                        <input type="hidden" name="csrf_token" value="<?= userEscape($_SESSION["admin_users_csrf"]) ?>">
                                        <input type="hidden" name="action" value="update_user_role">
                                        <input type="hidden" name="user_id" value="<?= (int)$u["id"] ?>">

                                        <select name="role" class="inline-select">
                                            <option value="customer" <?= $u["role"] === "customer" ? "selected" : "" ?>>Customer</option>
                                            <option value="owner" <?= $u["role"] === "owner" ? "selected" : "" ?>>Owner</option>
                                            <option value="admin" <?= $u["role"] === "admin" ? "selected" : "" ?>>Admin</option>
                                        </select>

                                        <select name="restaurant_id" class="inline-select">
                                            <option value="0">-- None --</option>
                                            <?php foreach ($restaurants as $r): ?>
                                                <option value="<?= (int)$r["id"] ?>" <?= $u["restaurant_id"] == $r["id"] ? "selected" : "" ?>>
                                                    <?= userEscape($r["name"]) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>

                                        <button type="submit" class="btn-save-sm">Save</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

</body>
</html>
