
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

$adminCheck = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$adminCheck->execute([(int)$_SESSION["user_id"]]);

if ($adminCheck->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied.");
}

if (empty($_SESSION["menu_csrf"])) {
    $_SESSION["menu_csrf"] = bin2hex(random_bytes(32));
}

function menuEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$restaurants = $pdo->query(
    "SELECT id, name FROM restaurants ORDER BY name"
)->fetchAll(PDO::FETCH_ASSOC);

$categories = $pdo->query(
    "SELECT id, name, icon FROM categories ORDER BY name"
)->fetchAll(PDO::FETCH_ASSOC);

$validRestaurants = array_map(
    "intval",
    array_column($restaurants, "id")
);

$validCategories = array_map(
    "intval",
    array_column($categories, "id")
);

$form = [
    "restaurant_id" => "",
    "category_id" => "",
    "name" => "",
    "description" => "",
    "price" => "",
    "image_url" => "",
    "is_available" => "1"
];

$errors = [];
$success = "";
$editing = null;

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["menu_csrf"], $token)
    ) {
        http_response_code(403);
        exit("Invalid security token.");
    }

    $action = $_POST["action"] ?? "";

    if ($action === "toggle") {
        $id = filter_var(
            $_POST["id"] ?? null,
            FILTER_VALIDATE_INT
        );

        if (!$id || $id < 1) {
            $errors[] = "Invalid menu item.";
        } else {
            $stmt = $pdo->prepare(
                "UPDATE menu_items
                 SET is_available =
                    CASE WHEN is_available = 1
                         THEN 0 ELSE 1 END
                 WHERE id = ?"
            );
            $stmt->execute([$id]);

            header("Location: menu.php?success=status");
            exit;
        }
    } elseif (
        $action === "create" ||
        $action === "update"
    ) {
        foreach ($form as $key => $default) {
            $value = $_POST[$key] ?? $default;
            $form[$key] = is_scalar($value)
                ? trim((string)$value)
                : "";
        }

        $id = null;

        if ($action === "update") {
            $id = filter_var(
                $_POST["id"] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                $errors[] = "Invalid menu item ID.";
            } else {
                $check = $pdo->prepare(
                    "SELECT id FROM menu_items WHERE id = ?"
                );
                $check->execute([$id]);

                if (!$check->fetchColumn()) {
                    $errors[] = "Menu item not found.";
                }
            }
        }

        $restaurantId = filter_var(
            $form["restaurant_id"],
            FILTER_VALIDATE_INT
        );

        $categoryId = filter_var(
            $form["category_id"],
            FILTER_VALIDATE_INT
        );

        if (
            $restaurantId === false ||
            !in_array(
                $restaurantId,
                $validRestaurants,
                true
            )
        ) {
            $errors[] = "Select a valid restaurant.";
        }

        if (
            $categoryId === false ||
            !in_array(
                $categoryId,
                $validCategories,
                true
            )
        ) {
            $errors[] = "Select a valid category.";
        }

        if (
            $form["name"] === "" ||
            strlen($form["name"]) > 150
        ) {
            $errors[] =
                "Food name must be 1–150 characters.";
        }

        $price = filter_var(
            $form["price"],
            FILTER_VALIDATE_FLOAT
        );

        if (
            $price === false ||
            !is_finite((float)$price) ||
            $price < 0 ||
            $price > 99999999.99
        ) {
            $errors[] = "Enter a valid food price.";
        }

        if (strlen($form["image_url"]) > 500) {
            $errors[] = "Image URL is too long.";
        }

        if ($form["image_url"] !== "") {
            $scheme = strtolower(
                (string)parse_url(
                    $form["image_url"],
                    PHP_URL_SCHEME
                )
            );

            if (
                !filter_var(
                    $form["image_url"],
                    FILTER_VALIDATE_URL
                ) ||
                !in_array(
                    $scheme,
                    ["http", "https"],
                    true
                )
            ) {
                $errors[] =
                    "Enter a valid HTTP or HTTPS image URL.";
            }
        }

        if (
            !in_array(
                $form["is_available"],
                ["0", "1"],
                true
            )
        ) {
            $errors[] = "Invalid availability value.";
        }

        if (empty($errors)) {
            try {
                if ($action === "create") {
                    $stmt = $pdo->prepare(
                        "INSERT INTO menu_items
                         (
                            restaurant_id,
                            category_id,
                            name,
                            description,
                            price,
                            image_url,
                            is_available
                         )
                         VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $restaurantId,
                        $categoryId,
                        $form["name"],
                        $form["description"],
                        $price,
                        $form["image_url"],
                        (int)$form["is_available"]
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        "UPDATE menu_items
                         SET restaurant_id = ?,
                             category_id = ?,
                             name = ?,
                             description = ?,
                             price = ?,
                             image_url = ?,
                             is_available = ?
                         WHERE id = ?"
                    );

                    $stmt->execute([
                        $restaurantId,
                        $categoryId,
                        $form["name"],
                        $form["description"],
                        $price,
                        $form["image_url"],
                        (int)$form["is_available"],
                        $id
                    ]);
                }

                header("Location: menu.php?success=saved");
                exit;
            } catch (PDOException $e) {
                error_log($e->getMessage());
                $errors[] =
                    "Could not save the menu item.";
            }
        }

        if ($action === "update" && $id) {
            $editing = $id;
        }
    } else {
        $errors[] = "Unknown action.";
    }
}

if (
    $_SERVER["REQUEST_METHOD"] !== "POST" &&
    isset($_GET["edit"])
) {
    $id = filter_var(
        $_GET["edit"],
        FILTER_VALIDATE_INT
    );

    if ($id && $id > 0) {
        $stmt = $pdo->prepare(
            "SELECT * FROM menu_items WHERE id = ?"
        );
        $stmt->execute([$id]);
        $item = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($item) {
            $editing = (int)$item["id"];

            foreach ($form as $key => $default) {
                $form[$key] =
                    (string)($item[$key] ?? $default);
            }
        } else {
            $errors[] = "Food item not found.";
        }
    } else {
        $errors[] = "Invalid food item ID.";
    }
}

if (isset($_GET["success"])) {
    $success = $_GET["success"] === "saved"
        ? "Menu item saved successfully."
        : (
            $_GET["success"] === "status"
                ? "Availability updated successfully."
                : ""
        );
}

$search = trim((string)($_GET["search"] ?? ""));
$filterRestaurant = filter_var(
    $_GET["restaurant_id"] ?? 0,
    FILTER_VALIDATE_INT
);

$sql = "
    SELECT
        m.*,
        r.name AS restaurant_name,
        c.name AS category_name
    FROM menu_items m
    INNER JOIN restaurants r
        ON m.restaurant_id = r.id
    INNER JOIN categories c
        ON m.category_id = c.id
    WHERE 1 = 1
";

$params = [];

if ($search !== "") {
    $sql .= " AND m.name LIKE ?";
    $params[] = "%" . $search . "%";
}

if (
    $filterRestaurant &&
    in_array(
        $filterRestaurant,
        $validRestaurants,
        true
    )
) {
    $sql .= " AND m.restaurant_id = ?";
    $params[] = $filterRestaurant;
}

$sql .= " ORDER BY m.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Menu Management | FoodieExpress</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f6f7fb;
            color: #172033;
            font-family: Arial, sans-serif;
        }

        .topbar {
            background: #172033;
            padding: 20px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            color: white;
        }

        .topbar h2 {
            margin: 0;
        }

        .container {
            max-width: 1250px;
            margin: 35px auto;
            padding: 0 18px;
        }

        .heading {
            margin-bottom: 25px;
        }

        .heading h1 {
            margin-bottom: 8px;
        }

        .heading p,
        .muted {
            color: #667085;
        }

        .panel {
            background: white;
            border-radius: 15px;
            padding: 26px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px #00000009;
        }

        .panel h2 {
            margin-top: 0;
        }

        .form-grid {
            display: grid;
            grid-template-columns:
                repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .field {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .field.full {
            grid-column: 1 / -1;
        }

        label {
            font-size: 14px;
            font-weight: bold;
        }

        input,
        select,
        textarea {
            width: 100%;
            padding: 12px;
            border: 1px solid #d9dce4;
            border-radius: 8px;
            font: inherit;
        }

        textarea {
            min-height: 95px;
            resize: vertical;
        }

        .btn {
            display: inline-block;
            border: 0;
            border-radius: 8px;
            background: #ff641c;
            color: white;
            padding: 12px 18px;
            text-decoration: none;
            font-weight: bold;
            cursor: pointer;
        }

        .btn.secondary {
            background: #e9edf4;
            color: #263247;
        }

        .btn.warning {
            background: #f59e0b;
        }

        .btn.success {
            background: #15803d;
        }

        .btn.small {
            font-size: 12px;
            padding: 9px 12px;
        }

        .actions {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .alert {
            padding: 14px;
            border-radius: 8px;
            margin-bottom: 18px;
        }

        .alert.success {
            background: #dcfce7;
            color: #166534;
        }

        .alert.error {
            background: #fee2e2;
            color: #991b1b;
        }

        .search-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .search-form input,
        .search-form select {
            flex: 1;
            min-width: 180px;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 14px;
            text-align: left;
            border-bottom: 1px solid #eceef2;
            vertical-align: middle;
        }

        th {
            background: #f9fafb;
        }

        .food-cell {
            display: flex;
            gap: 12px;
            align-items: center;
            min-width: 190px;
        }

        .food-image {
            width: 62px;
            height: 54px;
            object-fit: cover;
            border-radius: 9px;
            background: #fff0e6;
        }

        .placeholder {
            width: 62px;
            height: 54px;
            border-radius: 9px;
            background: #fff0e6;
            display: grid;
            place-items: center;
            font-size: 25px;
        }

        .badge {
            display: inline-block;
            padding: 7px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }

        .badge.active {
            background: #dcfce7;
            color: #166534;
        }

        .badge.inactive {
            background: #fee2e2;
            color: #991b1b;
        }

        .row-actions {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
        }

        .row-actions form {
            margin: 0;
        }

        @media (max-width: 700px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <h2>🍔 FoodieExpress Admin</h2>
    <a href="index.php" class="btn">
        ← Dashboard
    </a>
</header>

<main class="container">

    <div class="heading">
        <h1>Menu Management</h1>
        <p>
            Manage food items across all restaurants.
        </p>
    </div>

    <?php if ($success): ?>
        <div class="alert success">
            <?= menuEscape($success) ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="alert error">
            <?= menuEscape($error) ?>
        </div>
    <?php endforeach; ?>

    <section class="panel">

        <h2>
            <?= $editing
                ? "✏️ Edit Food Item"
                : "➕ Add New Food Item" ?>
        </h2>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= menuEscape(
                    $_SESSION["menu_csrf"]
                ) ?>"
            >

            <input
                type="hidden"
                name="action"
                value="<?= $editing
                    ? "update"
                    : "create" ?>"
            >

            <?php if ($editing): ?>
                <input
                    type="hidden"
                    name="id"
                    value="<?= (int)$editing ?>"
                >
            <?php endif; ?>

            <div class="form-grid">

                <div class="field">
                    <label>Restaurant *</label>

                    <select
                        name="restaurant_id"
                        required
                    >
                        <option value="">
                            Select Restaurant
                        </option>

                        <?php foreach (
                            $restaurants as $restaurant
                        ): ?>

                            <option
                                value="<?= (int)$restaurant["id"] ?>"
                                <?=
                                    (string)$form["restaurant_id"] ===
                                    (string)$restaurant["id"]
                                    ? "selected"
                                    : ""
                                ?>
                            >
                                <?= menuEscape(
                                    $restaurant["name"]
                                ) ?>
                            </option>

                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Category *</label>

                    <select
                        name="category_id"
                        required
                    >
                        <option value="">
                            Select Category
                        </option>

                        <?php foreach (
                            $categories as $category
                        ): ?>

                            <option
                                value="<?= (int)$category["id"] ?>"
                                <?=
                                    (string)$form["category_id"] ===
                                    (string)$category["id"]
                                    ? "selected"
                                    : ""
                                ?>
                            >
                                <?= menuEscape(
                                    $category["icon"] . " " .
                                    $category["name"]
                                ) ?>
                            </option>

                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="field">
                    <label>Food Name *</label>

                    <input
                        type="text"
                        name="name"
                        maxlength="150"
                        required
                        placeholder="Chicken Tikka"
                        value="<?= menuEscape(
                            $form["name"]
                        ) ?>"
                    >
                </div>

                <div class="field">
                    <label>Price (Rs.) *</label>

                    <input
                        type="number"
                        name="price"
                        min="0"
                        max="99999999.99"
                        step="0.01"
                        required
                        value="<?= menuEscape(
                            $form["price"]
                        ) ?>"
                    >
                </div>

                <div class="field full">
                    <label>Image URL</label>

                    <input
                        type="url"
                        name="image_url"
                        maxlength="500"
                        placeholder="https://example.com/food.jpg"
                        value="<?= menuEscape(
                            $form["image_url"]
                        ) ?>"
                    >
                </div>

                <div class="field">
                    <label>Availability</label>

                    <select name="is_available">
                        <option value="1"
                            <?= $form["is_available"] === "1"
                                ? "selected"
                                : "" ?>>
                            Available
                        </option>

                        <option value="0"
                            <?= $form["is_available"] === "0"
                                ? "selected"
                                : "" ?>>
                            Unavailable
                        </option>
                    </select>
                </div>

                <div class="field full">
                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Describe this dish..."
                    ><?= menuEscape(
                        $form["description"]
                    ) ?></textarea>
                </div>

            </div>

            <div class="actions">
                <button type="submit" class="btn">
                    <?= $editing
                        ? "Save Changes"
                        : "Add Food Item" ?>
                </button>

                <?php if ($editing): ?>
                    <a
                        href="menu.php"
                        class="btn secondary"
                    >
                        Cancel Editing
                    </a>
                <?php endif; ?>
            </div>

        </form>
    </section>

    <section class="panel">

        <h2>🍽️ All Menu Items</h2>

        <form method="GET" class="search-form">

            <input
                type="search"
                name="search"
                placeholder="Search food..."
                value="<?= menuEscape($search) ?>"
            >

            <select name="restaurant_id">
                <option value="0">
                    All Restaurants
                </option>

                <?php foreach (
                    $restaurants as $restaurant
                ): ?>

                    <option
                        value="<?= (int)$restaurant["id"] ?>"
                        <?=
                            (string)$filterRestaurant ===
                            (string)$restaurant["id"]
                            ? "selected"
                            : ""
                        ?>
                    >
                        <?= menuEscape(
                            $restaurant["name"]
                        ) ?>
                    </option>

                <?php endforeach; ?>
            </select>

            <button type="submit" class="btn">
                Search
            </button>

            <a href="menu.php" class="btn secondary">
                Reset
            </a>

        </form>

        <p class="muted">
            <?= count($items) ?> food item(s)
        </p>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>Food</th>
                        <th>Restaurant</th>
                        <th>Category</th>
                        <th>Price</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($items)): ?>

                    <tr>
                        <td colspan="6">
                            No food items found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($items as $item): ?>

                        <tr>

                            <td>
                                <div class="food-cell">

                                    <?php
                                        $imageScheme = strtolower(
                                            (string)parse_url(
                                                $item["image_url"] ?? "",
                                                PHP_URL_SCHEME
                                            )
                                        );
                                    ?>

                                    <?php if (
                                        !empty($item["image_url"]) &&
                                        in_array(
                                            $imageScheme,
                                            ["http", "https"],
                                            true
                                        )
                                    ): ?>

                                        <img
                                            class="food-image"
                                            src="<?= menuEscape(
                                                $item["image_url"]
                                            ) ?>"
                                            alt="Food"
                                        >

                                    <?php else: ?>

                                        <div class="placeholder">
                                            🍔
                                        </div>

                                    <?php endif; ?>

                                    <div>
                                        <strong>
                                            <?= menuEscape(
                                                $item["name"]
                                            ) ?>
                                        </strong>

                                        <div class="muted">
                                            ID:
                                            <?= (int)$item["id"] ?>
                                        </div>
                                    </div>

                                </div>
                            </td>

                            <td>
                                <?= menuEscape(
                                    $item["restaurant_name"]
                                ) ?>
                            </td>

                            <td>
                                <?= menuEscape(
                                    $item["category_name"]
                                ) ?>
                            </td>

                            <td>
                                Rs.
                                <?= number_format(
                                    (float)$item["price"],
                                    2
                                ) ?>
                            </td>

                            <td>

                                <?php if (
                                    (int)$item["is_available"] === 1
                                ): ?>

                                    <span class="badge active">
                                        Available
                                    </span>

                                <?php else: ?>

                                    <span class="badge inactive">
                                        Unavailable
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>
                                <div class="row-actions">

                                    <a
                                        class="btn small secondary"
                                        href="menu.php?edit=<?=
                                            (int)$item["id"]
                                        ?>"
                                    >
                                        Edit
                                    </a>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= menuEscape(
                                                $_SESSION["menu_csrf"]
                                            ) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="toggle"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$item["id"] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn small <?=
                                                (int)$item["is_available"] === 1
                                                ? "warning"
                                                : "success"
                                            ?>"
                                        >
                                            <?=
                                                (int)$item["is_available"] === 1
                                                ? "Make Unavailable"
                                                : "Make Available"
                                            ?>
                                        </button>

                                    </form>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>

        </div>
    </section>

</main>

</body>
</html>
