<?php
// Stand-in for the app's db.php. run-endpoint.php puts this directory first on
// PHP's include_path, so `require "db.php"` inside the app loads THIS file
// and the app talks to the test database instead of `mini_hotel`.
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$__name = getenv('TEST_DB_NAME') ?: 'mini_hotel_test';
if ($__name === 'mini_hotel' || stripos($__name, 'test') === false) {
    die("Refusing to connect to non-test database '$__name'");
}
$__pass = getenv('TEST_DB_PASS');
$conn = new mysqli(
    getenv('TEST_DB_HOST') ?: 'localhost',
    getenv('TEST_DB_USER') ?: 'root',
    $__pass === false ? '' : $__pass,
    $__name
);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}
