<?php
$conn = new mysqli("localhost", "root", "", "mini_hotel");
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}