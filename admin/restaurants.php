
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

// Verify the user's current admin role.
$adminStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);
$adminStmt->execute([(int)$_SESSION["user_id"]]);

if ($adminStmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

if (empty($_SESSION["restaurant_csrf"])) {
    $_SESSION["restaurant_csrf"] = bin2hex(
        random_bytes(32)
    );
}

function restaurantEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

function restaurantSlug($value) {
    $value = strtolower(trim($value));
    $value = preg_replace(
        "/[^a-z0-9]+/",
        "-",
        $value
    );
    return trim($value, "-");
}

$errors = [];
$success = "";
$editing = null;

$form = [
    "name" => "",
    "description" => "",
    "cuisine" => "",
    "location" => "",
    "image_url" => "",
    "delivery_fee" => "0.00",
    "delivery_minutes" => "30",
    "is_active" => "1"
];

// Process create, update and activation actions.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION["restaurant_csrf"],
            $token
        )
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
            $errors[] = "Invalid restaurant ID.";
        } else {
            $stmt = $pdo->prepare(
                "UPDATE restaurants
                 SET is_active =
                    CASE WHEN is_active = 1
                         THEN 0 ELSE 1 END
                 WHERE id = ?"
            );
            $stmt->execute([$id]);

            header(
                "Location: restaurants.php?success=status"
            );
            exit;
        }

    } elseif (
        $action === "create" ||
        $action === "update"
    ) {

        foreach ($form as $key => $default) {
            $form[$key] = trim(
                (string)($_POST[$key] ?? $default)
            );
        }

        $id = null;

        if ($action === "update") {
            $id = filter_var(
                $_POST["id"] ?? null,
                FILTER_VALIDATE_INT
            );

            if (!$id || $id < 1) {
                $errors[] = "Invalid restaurant ID.";
            } else {
                $exists = $pdo->prepare(
                    "SELECT id FROM restaurants
                     WHERE id = ?"
                );
                $exists->execute([$id]);

                if (!$exists->fetchColumn()) {
                    $errors[] = "Restaurant not found.";
                }
            }
        }

        if (
            $form["name"] === "" ||
            strlen($form["name"]) > 150
        ) {
            $errors[] =
                "Restaurant name must be 1–150 characters.";
        }

        if (strlen($form["cuisine"]) > 100) {
            $errors[] = "Cuisine is too long.";
        }

        if (strlen($form["location"]) > 180) {
            $errors[] = "Location is too long.";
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
                    "Image URL must be a valid HTTP or HTTPS URL.";
            }
        }

        $fee = filter_var(
            $form["delivery_fee"],
            FILTER_VALIDATE_FLOAT
        );

        if (
            $fee === false ||
            !is_finite((float)$fee) ||
            $fee < 0 ||
            $fee > 99999999.99
        ) {
            $errors[] = "Enter a valid delivery fee.";
        }

        $minutes = filter_var(
            $form["delivery_minutes"],
            FILTER_VALIDATE_INT
        );

        if (
            $minutes === false ||
            $minutes < 1 ||
            $minutes > 1440
        ) {
            $errors[] =
                "Delivery time must be 1–1440 minutes.";
        }

        if (
            !in_array(
                $form["is_active"],
                ["0", "1"],
                true
            )
        ) {
            $errors[] = "Invalid active status.";
        }

        if (empty($errors)) {
            try {
                if ($action === "create") {

                    $slugBase = restaurantSlug(
                        $form["name"]
                    );

                    if ($slugBase === "") {
                        $slugBase = "restaurant";
                    }

                    // A random suffix avoids duplicate slugs.
                    $slug = substr(
                        $slugBase,
                        0,
                        140
                    ) . "-" . bin2hex(random_bytes(5));

                    $stmt = $pdo->prepare(
                        "INSERT INTO restaurants
                         (
                            owner_id,
                            name,
                            slug,
                            description,
                            cuisine,
                            location,
                            image_url,
                            delivery_fee,
                            delivery_minutes,
                            is_active
                         )
                         VALUES
                         (
                            NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?
                         )"
                    );

                    $stmt->execute([
                        $form["name"],
                        $slug,
                        $form["description"],
                        $form["cuisine"],
                        $form["location"],
                        $form["image_url"],
                        $fee,
                        $minutes,
                        (int)$form["is_active"]
                    ]);

                } else {

                    // Preserve the existing slug and owner.
                    // This avoids breaking existing links.
                    $stmt = $pdo->prepare(
                        "UPDATE restaurants
                         SET name = ?,
                             description = ?,
                             cuisine = ?,
                             location = ?,
                             image_url = ?,
                             delivery_fee = ?,
                             delivery_minutes = ?,
                             is_active = ?
                         WHERE id = ?"
                    );

                    $stmt->execute([
                        $form["name"],
                        $form["description"],
                        $form["cuisine"],
                        $form["location"],
                        $form["image_url"],
                        $fee,
                        $minutes,
                        (int)$form["is_active"],
                        $id
                    ]);
                }

                header(
                    "Location: restaurants.php?success=saved"
                );
                exit;

            } catch (PDOException $e) {
                error_log($e->getMessage());

                $errors[] =
                    "Could not save the restaurant. Please try again.";
            }
        }

        if ($action === "update" && $id) {
            $editing = $id;
        }

    } else {
        $errors[] = "Unknown action.";
    }
}

// Load an existing restaurant for editing.
if (
    $_SERVER["REQUEST_METHOD"] !== "POST" &&
    isset($_GET["edit"])
) {
    $editId = filter_var(
        $_GET["edit"],
        FILTER_VALIDATE_INT
    );

    if ($editId && $editId > 0) {
        $stmt = $pdo->prepare(
            "SELECT * FROM restaurants WHERE id = ?"
        );
        $stmt->execute([$editId]);
        $restaurant = $stmt->fetch(
            PDO::FETCH_ASSOC
        );

        if ($restaurant) {
            $editing = (int)$restaurant["id"];

            foreach ($form as $key => $default) {
                $form[$key] =
                    (string)($restaurant[$key] ?? $default);
            }
        } else {
            $errors[] = "Restaurant not found.";
        }
    } else {
        $errors[] = "Invalid restaurant ID.";
    }
}

if (isset($_GET["success"])) {
    if ($_GET["success"] === "saved") {
        $success = "Restaurant saved successfully.";
    } elseif ($_GET["success"] === "status") {
        $success = "Restaurant status updated.";
    }
}

$search = trim((string)($_GET["search"] ?? ""));

if ($search !== "") {
    $stmt = $pdo->prepare(
        "SELECT *
         FROM restaurants
         WHERE name LIKE ?
            OR cuisine LIKE ?
            OR location LIKE ?
         ORDER BY id DESC"
    );

    $pattern = "%" . $search . "%";
    $stmt->execute([
        $pattern,
        $pattern,
        $pattern
    ]);
} else {
    $stmt = $pdo->query(
        "SELECT * FROM restaurants ORDER BY id DESC"
    );
}

$restaurants = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Restaurant Management | FoodieExpress</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f6f7fb;
            font-family: Arial, sans-serif;
            color: #202638;
        }

        .topbar {
            background: #172033;
            color: white;
            padding: 20px 5%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .topbar h2 {
            margin: 0;
        }

        .topbar a {
            color: white;
            text-decoration: none;
            background: #ff641c;
            padding: 11px 17px;
            border-radius: 8px;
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

        .heading p {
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
        textarea,
        select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d9dce4;
            border-radius: 8px;
            font: inherit;
        }

        textarea {
            min-height: 100px;
            resize: vertical;
        }

        .btn {
            border: 0;
            background: #ff641c;
            color: white;
            padding: 12px 19px;
            border-radius: 8px;
            font-weight: bold;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
        }

        .btn:hover {
            background: #e95512;
        }

        .btn.secondary {
            background: #edf0f5;
            color: #263247;
        }

        .btn.warning {
            background: #f59e0b;
        }

        .btn.success {
            background: #15803d;
        }

        .btn.small {
            font-size: 13px;
            padding: 9px 13px;
        }

        .actions {
            display: flex;
            gap: 9px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .alert {
            padding: 15px;
            border-radius: 9px;
            margin-bottom: 18px;
        }

        .alert.success {
            background: #e6f7ed;
            color: #166534;
        }

        .alert.error {
            background: #ffebeb;
            color: #991b1b;
        }

        .search-form {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 20px;
        }

        .search-form input {
            flex: 1;
            min-width: 200px;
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
            text-align: left;
            padding: 14px;
            border-bottom: 1px solid #eceef2;
            vertical-align: middle;
        }

        th {
            background: #f9fafb;
            font-size: 13px;
        }

        .restaurant-cell {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 180px;
        }

        .restaurant-img {
            width: 58px;
            height: 52px;
            border-radius: 9px;
            object-fit: cover;
            background: #fff0e6;
        }

        .image-placeholder {
            width: 58px;
            height: 52px;
            display: grid;
            place-items: center;
            background: #fff0e6;
            border-radius: 9px;
            font-size: 24px;
        }

        .badge {
            display: inline-block;
            border-radius: 30px;
            padding: 7px 12px;
            font-size: 12px;
            font-weight: bold;
        }

        .badge.active {
            color: #166534;
            background: #dcfce7;
        }

        .badge.inactive {
            color: #991b1b;
            background: #fee2e2;
        }

        .inline-form {
            display: inline;
        }

        .row-actions {
            display: flex;
            gap: 7px;
            flex-wrap: wrap;
        }

        .muted {
            color: #667085;
            font-size: 13px;
        }

        @media (max-width: 700px) {
            .form-grid {
                grid-template-columns: 1fr;
            }

            .panel {
                padding: 17px;
            }

            .topbar {
                padding: 17px;
            }
        }
    </style>
</head>

<body>

<header class="topbar">
    <h2>🍽️ FoodieExpress Admin</h2>

    <a href="index.php">
        ← Dashboard
    </a>
</header>

<main class="container">

    <div class="heading">
        <h1>Restaurant Management</h1>
        <p>
            Add, edit, search and manage restaurants.
        </p>
    </div>

    <?php if ($success): ?>
        <div class="alert success">
            <?= restaurantEscape($success) ?>
        </div>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <div class="alert error">
            <?= restaurantEscape($error) ?>
        </div>
    <?php endforeach; ?>

    <section class="panel">

        <h2>
            <?= $editing
                ? "✏️ Edit Restaurant"
                : "➕ Add New Restaurant" ?>
        </h2>

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?=
                       restaurantEscape(
                           $_SESSION["restaurant_csrf"]
                       )
                   ?>">

            <input type="hidden"
                   name="action"
                   value="<?=
                       $editing ? "update" : "create"
                   ?>">

            <?php if ($editing): ?>
                <input type="hidden"
                       name="id"
                       value="<?= (int)$editing ?>">
            <?php endif; ?>

            <div class="form-grid">

                <div class="field">
                    <label>Restaurant Name *</label>

                    <input type="text"
                           name="name"
                           maxlength="150"
                           required
                           value="<?=
                               restaurantEscape(
                                   $form["name"]
                               )
                           ?>">
                </div>

                <div class="field">
                    <label>Cuisine</label>

                    <input type="text"
                           name="cuisine"
                           maxlength="100"
                           placeholder="Pakistani, Chinese..."
                           value="<?=
                               restaurantEscape(
                                   $form["cuisine"]
                               )
                           ?>">
                </div>

                <div class="field">
                    <label>Location</label>

                    <input type="text"
                           name="location"
                           maxlength="180"
                           placeholder="Peshawar"
                           value="<?=
                               restaurantEscape(
                                   $form["location"]
                               )
                           ?>">
                </div>

                <div class="field">
                    <label>Image URL</label>

                    <input type="url"
                           name="image_url"
                           maxlength="500"
                           placeholder="https://example.com/food.jpg"
                           value="<?=
                               restaurantEscape(
                                   $form["image_url"]
                               )
                           ?>">
                </div>

                <div class="field">
                    <label>Delivery Fee (Rs.)</label>

                    <input type="number"
                           name="delivery_fee"
                           step="0.01"
                           min="0"
                           max="99999999.99"
                           required
                           value="<?=
                               restaurantEscape(
                                   $form["delivery_fee"]
                               )
                           ?>">
                </div>

                <div class="field">
                    <label>Delivery Time (minutes)</label>

                    <input type="number"
                           name="delivery_minutes"
                           min="1"
                           max="1440"
                           required
                           value="<?=
                               restaurantEscape(
                                   $form["delivery_minutes"]
                               )
                           ?>">
                </div>

                <div class="field">
                    <label>Status</label>

                    <select name="is_active">
                        <option value="1"
                            <?=
                                $form["is_active"] === "1"
                                ? "selected" : ""
                            ?>>
                            Active
                        </option>

                        <option value="0"
                            <?=
                                $form["is_active"] === "0"
                                ? "selected" : ""
                            ?>>
                            Inactive
                        </option>
                    </select>
                </div>

                <div class="field full">
                    <label>Description</label>

                    <textarea
                        name="description"
                        placeholder="Describe this restaurant..."
                    ><?= restaurantEscape(
                        $form["description"]
                    ) ?></textarea>
                </div>

            </div>

            <div class="actions">

                <button type="submit" class="btn">
                    <?= $editing
                        ? "Save Changes"
                        : "Add Restaurant" ?>
                </button>

                <?php if ($editing): ?>
                    <a href="restaurants.php"
                       class="btn secondary">
                        Cancel Editing
                    </a>
                <?php endif; ?>

            </div>

        </form>

    </section>

    <section class="panel">

        <h2>🏪 All Restaurants</h2>

        <form method="GET" class="search-form">

            <input
                type="search"
                name="search"
                placeholder="Search restaurants..."
                value="<?=
                    restaurantEscape($search)
                ?>"
            >

            <button type="submit" class="btn">
                Search
            </button>

            <a href="restaurants.php"
               class="btn secondary">
                Reset
            </a>

        </form>

        <p class="muted">
            <?= count($restaurants) ?>
            restaurant(s) displayed
        </p>

        <div class="table-wrap">

            <table>
                <thead>
                    <tr>
                        <th>Restaurant</th>
                        <th>Cuisine</th>
                        <th>Location</th>
                        <th>Delivery</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($restaurants)): ?>

                    <tr>
                        <td colspan="6">
                            No restaurants found.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach (
                        $restaurants as $restaurant
                    ): ?>

                        <tr>

                            <td>
                                <div class="restaurant-cell">

                                    <?php if (
                                        !empty(
                                            $restaurant["image_url"]
                                        ) &&
                                        in_array(
                                            strtolower(
                                                (string)parse_url(
                                                    $restaurant["image_url"],
                                                    PHP_URL_SCHEME
                                                )
                                            ),
                                            ["http", "https"],
                                            true
                                        )
                                    ): ?>

                                        <img
                                            class="restaurant-img"
                                            src="<?=
                                                restaurantEscape(
                                                    $restaurant[
                                                        "image_url"
                                                    ]
                                                )
                                            ?>"
                                            alt="Restaurant"
                                        >

                                    <?php else: ?>

                                        <div
                                            class="image-placeholder"
                                        >
                                            🍽️
                                        </div>

                                    <?php endif; ?>

                                    <div>
                                        <strong>
                                            <?= restaurantEscape(
                                                $restaurant["name"]
                                            ) ?>
                                        </strong>

                                        <div class="muted">
                                            ID:
                                            <?= (int)$restaurant["id"] ?>
                                        </div>
                                    </div>

                                </div>
                            </td>

                            <td>
                                <?= restaurantEscape(
                                    $restaurant["cuisine"]
                                ) ?>
                            </td>

                            <td>
                                <?= restaurantEscape(
                                    $restaurant["location"]
                                ) ?>
                            </td>

                            <td>
                                Rs.
                                <?= number_format(
                                    (float)$restaurant[
                                        "delivery_fee"
                                    ],
                                    2
                                ) ?>

                                <div class="muted">
                                    <?= (int)$restaurant[
                                        "delivery_minutes"
                                    ] ?>
                                    min
                                </div>
                            </td>

                            <td>

                                <?php if (
                                    (int)$restaurant[
                                        "is_active"
                                    ] === 1
                                ): ?>

                                    <span class="badge active">
                                        Active
                                    </span>

                                <?php else: ?>

                                    <span class="badge inactive">
                                        Inactive
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <div class="row-actions">

                                    <a
                                        class="btn small secondary"
                                        href="restaurants.php?edit=<?=
                                            (int)$restaurant["id"]
                                        ?>"
                                    >
                                        Edit
                                    </a>

                                    <form
                                        method="POST"
                                        class="inline-form"
                                    >

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?=
                                                restaurantEscape(
                                                    $_SESSION[
                                                        "restaurant_csrf"
                                                    ]
                                                )
                                            ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="action"
                                            value="toggle"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?=
                                                (int)$restaurant["id"]
                                            ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn small <?=
                                                (int)$restaurant[
                                                    "is_active"
                                                ] === 1
                                                ? "warning"
                                                : "success"
                                            ?>"
                                        >
                                            <?=
                                                (int)$restaurant[
                                                    "is_active"
                                                ] === 1
                                                ? "Deactivate"
                                                : "Activate"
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
