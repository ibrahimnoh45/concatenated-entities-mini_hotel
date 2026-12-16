<?php
session_start();
require "db.php";

header("Content-Type: application/json");

$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

$stmt = $conn->prepare(
    "SELECT user_id, full_name, username, password, role
     FROM users
     WHERE username = ?
     LIMIT 1"
);

$stmt->bind_param("s", $username);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

if ($user) {

    $storedPassword = $user['password'];

   
    $validPassword = password_verify($password, $storedPassword);

   
    if (!$validPassword && password_get_info($storedPassword)['algo'] === null && hash_equals($storedPassword, $password)) {

        $validPassword = true;
        $newHash = password_hash($password, PASSWORD_DEFAULT);

        $update = $conn->prepare(
            "UPDATE users SET password = ? WHERE user_id = ?"
        );

        $update->bind_param("si", $newHash, $user['user_id']);
        $update->execute();
        $update->close();
    }

    if ($validPassword) {
session_regenerate_id(true);

$_SESSION['user_id'] = $user['user_id'];
$_SESSION['role'] = $user['role'];
        echo json_encode([
            "success" => true,
            "user" => [
                "user_id" => $user['user_id'],
                "full_name" => $user['full_name'],
                "username" => $user['username'],
                "role" => $user['role']
            ]
        ]);

    } else {

        echo json_encode([
            "success" => false,
            "message" => "Invalid username or password."
        ]);

    }

} else {

    echo json_encode([
        "success" => false,
        "message" => "Invalid username or password."
    ]);

}

$stmt->close();
$conn->close();
?>
