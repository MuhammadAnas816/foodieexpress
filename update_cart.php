<?php
session_start();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: cart.php");
    exit;
}

$item_id = filter_input(
    INPUT_POST,
    "item_id",
    FILTER_VALIDATE_INT
);

$action = $_POST["action"] ?? "";

if (
    !$item_id ||
    !isset($_SESSION["cart"][(string)$item_id])
) {
    header("Location: cart.php");
    exit;
}

$key = (string)$item_id;

switch ($action) {
    case "increase":
        if ($_SESSION["cart"][$key] < 99) {
            $_SESSION["cart"][$key]++;
        }
        break;

    case "decrease":
        $_SESSION["cart"][$key]--;

        if ($_SESSION["cart"][$key] <= 0) {
            unset($_SESSION["cart"][$key]);
        }
        break;

    case "remove":
        unset($_SESSION["cart"][$key]);
        break;
}

header("Location: cart.php");
exit;