<?php
session_start();
require "db.php";

header("Content-Type: application/json; charset=UTF-8");

$fullName = trim($_POST['full_name'] ?? '');
$username = trim($_POST['username'] ?? '');
$password = $_POST['password'] ?? '';
$confirm  = $_POST['confirm_password'] ?? '';
$PhoneNumber  = trim($_POST['PhoneNumber'] ?? '');

if ($fullName === '' || $username === '' || $password === ''|| $PhoneNumber==='') {
    echo json_encode(["success" => false, "message" => "Please fill in all fields."]);
    exit;
}

if ($password !== $confirm) {
    echo json_encode(["success" => false, "message" => "Passwords do not match."]);
    exit;
}

if (strlen($password) < 6) {
    echo json_encode(["success" => false, "message" => "Password must be at least 6 characters."]);
    exit;
}


$check = $conn->prepare("SELECT user_id FROM users WHERE username = ? LIMIT 1");
$check->bind_param("s", $username);
$check->execute();
$check->store_result();

if ($check->num_rows > 0) {
    echo json_encode(["success" => false, "message" => "This username is already taken."]);
    exit;
}
$check->close();


$hash = password_hash($password, PASSWORD_DEFAULT);
$role = "user";

$stmt = $conn->prepare("INSERT INTO users (full_name, username, password, role,phone) VALUES (?, ?, ?, ?,?)");
$stmt->bind_param("sssss", $fullName, $username, $hash, $role,$PhoneNumber);

if (!$stmt->execute()) {
    echo json_encode(["success" => false, "message" => "Database error: " . $stmt->error]);
    exit;
}

$userId = $conn->insert_id;

// Log in new users
session_regenerate_id(true);
$_SESSION['user_id'] = $userId;
$_SESSION['role'] = $role;

echo json_encode([
    "success" => true,
    "user" => [
        "user_id" => $userId,
        "full_name" => $fullName,
        "username" => $username,
        "role" => $role,
        "phone" =>$PhoneNumber
    ]
]);

$stmt->close();
$conn->close();