
<?php
require_once __DIR__ . "/../config/auth.php";
require_once __DIR__ . "/../config/database.php";

requireLogin();

// Check administrator role using the database.
$userId = (int)($_SESSION["user_id"] ?? 0);

$roleStmt = $pdo->prepare(
    "SELECT role FROM users WHERE id = ?"
);

$roleStmt->execute([$userId]);

if ($roleStmt->fetchColumn() !== "admin") {
    http_response_code(403);
    exit("Access denied. Administrators only.");
}

// Create CSRF token.
if (empty($_SESSION["reviews_csrf_token"])) {
    $_SESSION["reviews_csrf_token"] =
        bin2hex(random_bytes(32));
}

function reviewAdminEscape($value) {
    return htmlspecialchars(
        (string)($value ?? ""),
        ENT_QUOTES,
        "UTF-8"
    );
}

$error = "";

// Delete reviews only through POST requests.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = (string)(
        $_POST["csrf_token"] ?? ""
    );

    $validToken = hash_equals(
        (string)$_SESSION["reviews_csrf_token"],
        $token
    );

    $reviewId = filter_var(
        $_POST["review_id"] ?? null,
        FILTER_VALIDATE_INT,
        ["options" => ["min_range" => 1]]
    );

    if (!$validToken) {
        http_response_code(403);
        $error = "Invalid security token.";
    } elseif (!$reviewId) {
        http_response_code(400);
        $error = "Invalid review ID.";
    } else {
        try {

            $deleteStmt = $pdo->prepare(
                "DELETE FROM reviews
                 WHERE id = ?"
            );

            $deleteStmt->execute([$reviewId]);

            if ($deleteStmt->rowCount() !== 1) {
                $error = "Review not found.";
            } else {
                header(
                    "Location: reviews.php?deleted=1",
                    true,
                    303
                );
                exit;
            }

        } catch (PDOException $e) {

            error_log(
                "Review deletion error: " .
                $e->getMessage()
            );

            http_response_code(500);
            $error = "Unable to delete review.";
        }
    }
}

// Get review statistics.
$statsStmt = $pdo->query(
    "SELECT
        COUNT(*) AS total_reviews,
        COALESCE(AVG(rating), 0) AS average_rating,
        COUNT(DISTINCT restaurant_id)
            AS reviewed_restaurants
     FROM reviews"
);

$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

// Get reviews with customer and restaurant names.
$reviewsStmt = $pdo->query(
    "SELECT
        rv.id,
        rv.user_id,
        rv.restaurant_id,
        rv.order_id,
        rv.rating,
        rv.comment,
        rv.created_at,
        u.full_name AS customer_name,
        u.email AS customer_email,
        r.name AS restaurant_name
     FROM reviews rv
     INNER JOIN users u
         ON u.id = rv.user_id
     INNER JOIN restaurants r
         ON r.id = rv.restaurant_id
     ORDER BY rv.created_at DESC, rv.id DESC"
);

$reviews = $reviewsStmt->fetchAll(
    PDO::FETCH_ASSOC
);
?>
<!DOCTYPE html>
<html lang="en">

<head>
<meta charset="UTF-8">

<meta
    name="viewport"
    content="width=device-width, initial-scale=1"
>

<title>Manage Reviews | FoodieExpress</title>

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
    padding: 22px 5%;
    color: white;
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
    background: #ff641c;
    padding: 11px 16px;
    border-radius: 8px;
    color: white;
    text-decoration: none;
    font-weight: bold;
}

.container {
    max-width: 1250px;
    margin: 35px auto;
    padding: 0 20px;
}

.page-heading {
    margin-bottom: 30px;
}

.page-heading h1 {
    font-size: 32px;
    margin-bottom: 10px;
}

.page-heading p {
    color: #64748b;
}

.stats-grid {
    display: grid;
    grid-template-columns:
        repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 35px;
}

.stat-card {
    background: white;
    padding: 25px;
    border-radius: 14px;
    box-shadow: 0 5px 20px #00000009;
}

.stat-card h3 {
    font-size: 15px;
    color: #64748b;
}

.stat-card h2 {
    font-size: 30px;
    color: #ff641c;
}

.review-table-container {
    background: white;
    border-radius: 15px;
    overflow-x: auto;
    box-shadow: 0 5px 20px #00000009;
}

.review-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

.review-table th {
    background: #fff0e6;
    color: #172033;
    text-align: left;
    padding: 16px;
    font-size: 14px;
}

.review-table td {
    padding: 16px;
    border-bottom: 1px solid #e5e7eb;
    vertical-align: top;
    font-size: 14px;
}

.review-table tr:hover {
    background: #fffaf6;
}

.stars {
    color: #f59e0b;
    font-size: 18px;
    white-space: nowrap;
}

.review-comment {
    max-width: 300px;
    line-height: 1.6;
    white-space: pre-wrap;
    overflow-wrap: anywhere;
    text-align: left;
}

.customer-email {
    color: #64748b;
    font-size: 12px;
    margin-top: 6px;
}

.delete-btn {
    background: #dc2626;
    color: white;
    border: none;
    padding: 10px 15px;
    border-radius: 8px;
    cursor: pointer;
    font-weight: bold;
}

.delete-btn:hover {
    background: #b91c1c;
}

.success-message {
    background: #dcfce7;
    color: #166534;
    padding: 15px 20px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.error-message {
    background: #fee2e2;
    color: #991b1b;
    padding: 15px 20px;
    border-radius: 10px;
    margin-bottom: 20px;
}

.empty-state {
    padding: 35px;
    text-align: center;
    color: #64748b;
}

.badge {
    display: inline-block;
    background: #dcfce7;
    color: #166534;
    border-radius: 20px;
    padding: 6px 10px;
    font-size: 12px;
    font-weight: bold;
}

@media (max-width: 600px) {
    .container {
        padding: 0 12px;
    }

    .page-heading h1 {
        font-size: 26px;
    }

    .stat-card {
        padding: 18px;
    }
}
</style>

</head>

<body>

<header class="topbar">

    <h2>
        ⭐ FoodieExpress Reviews
    </h2>

    <a href="index.php">
        ← Admin Dashboard
    </a>

</header>

<main class="container">

    <div class="page-heading">

        <h1>
            Customer Review Management
        </h1>

        <p>
            Monitor customer feedback,
            ratings, and restaurant reviews.
        </p>

    </div>

    <?php if (
        ($_GET["deleted"] ?? "") === "1"
    ): ?>

        <div class="success-message" role="status">
            ✓ Review deleted successfully.
        </div>

    <?php endif; ?>

    <?php if ($error !== ""): ?>

        <div class="error-message" role="alert">
            <?= reviewAdminEscape($error) ?>
        </div>

    <?php endif; ?>

    <!-- REVIEW STATISTICS -->

    <div class="stats-grid">

        <div class="stat-card">

            <h3>Total Reviews</h3>

            <h2>
                <?= (int)$stats["total_reviews"] ?>
            </h2>

        </div>

        <div class="stat-card">

            <h3>Average Rating</h3>

            <h2>
                <?= number_format(
                    (float)$stats["average_rating"],
                    1
                ) ?>/5
            </h2>

        </div>

        <div class="stat-card">

            <h3>Reviewed Restaurants</h3>

            <h2>
                <?= (int)$stats["reviewed_restaurants"] ?>
            </h2>

        </div>

    </div>

    <!-- CUSTOMER REVIEWS TABLE -->

    <div class="review-table-container">

        <?php if (empty($reviews)): ?>

            <div class="empty-state">

                <h3>No Customer Reviews</h3>

                <p>
                    Reviews will appear here
                    when customers submit feedback.
                </p>

            </div>

        <?php else: ?>

            <table class="review-table">

                <thead>

                    <tr>
                        <th>Review ID</th>
                        <th>Customer</th>
                        <th>Restaurant</th>
                        <th>Order</th>
                        <th>Rating</th>
                        <th>Comment</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($reviews as $review): ?>

                    <?php
                        $rating = max(
                            1,
                            min(
                                5,
                                (int)$review["rating"]
                            )
                        );
                    ?>

                    <tr>

                        <td>
                            #<?= (int)$review["id"] ?>
                        </td>

                        <td>

                            <strong>
                                <?= reviewAdminEscape(
                                    $review["customer_name"]
                                ) ?>
                            </strong>

                            <div class="customer-email">
                                <?= reviewAdminEscape(
                                    $review["customer_email"]
                                ) ?>
                            </div>

                        </td>

                        <td>
                            <?= reviewAdminEscape(
                                $review["restaurant_name"]
                            ) ?>
                        </td>

                        <td>

                            <?php if (
                                $review["order_id"] !== null
                            ): ?>

                                <span class="badge">
                                    #<?= (int)$review["order_id"] ?>
                                </span>

                            <?php else: ?>

                                Not linked

                            <?php endif; ?>

                        </td>

                        <td>

                            <div
                                class="stars"
                                aria-label="<?= $rating ?> out of 5 stars"
                            >
                                <?= str_repeat(
                                    "★",
                                    $rating
                                ) ?>
                                <?= str_repeat(
                                    "☆",
                                    5 - $rating
                                ) ?>
                            </div>

                        </td>

                        <td>
                          <div class="review-comment"><?= reviewAdminEscape($review["comment"]) ?></div>
                        </td>

                        <td>
                            <?= reviewAdminEscape(
                                date(
                                    "d M Y",
                                    strtotime(
                                        $review["created_at"]
                                    )
                                )
                            ) ?>
                        </td>

                        <td>

                            <form
                                method="POST"
                                onsubmit="return confirm('Permanently delete this customer review?');"
                            >

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= reviewAdminEscape(
                                        $_SESSION["reviews_csrf_token"]
                                    ) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="review_id"
                                    value="<?= (int)$review["id"] ?>"
                                >

                                <button
                                    type="submit"
                                    class="delete-btn"
                                >
                                    Delete
                                </button>

                            </form>

                        </td>

                    </tr>

                <?php endforeach; ?>

                </tbody>

            </table>

        <?php endif; ?>

    </div>

</main>

</body>
</html>
