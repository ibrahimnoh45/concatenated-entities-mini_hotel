<?php
declare(strict_types=1);

/**
 * Test bootstrap.
 *
 * The tests run your real login.php / register.php / api.php in a separate PHP
 * process (see support/run-endpoint.php) against a THROWAWAY database called
 * `mini_hotel_test` -- never your real `mini_hotel` database.
 *
 * Configure with environment variables if the defaults don't fit:
 *   TEST_DB_HOST (localhost)  TEST_DB_USER (root)  TEST_DB_PASS ('')  TEST_DB_NAME (mini_hotel_test)
 */
$autoload = dirname(__DIR__, 1) . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "Run `composer install` first (vendor/autoload.php is missing).\n");
    exit(1);
}
require_once $autoload;

date_default_timezone_set('Asia/Amman'); // api.php uses the same zone for "today"
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function testDbConfig(): array
{
    $pass = getenv('TEST_DB_PASS');
    $config = [
        'host' => getenv('TEST_DB_HOST') ?: 'localhost',
        'user' => getenv('TEST_DB_USER') ?: 'root',
        'pass' => $pass === false ? '' : $pass,
        'name' => getenv('TEST_DB_NAME') ?: 'mini_hotel_test',
    ];
    if ($config['name'] === 'mini_hotel' || stripos($config['name'], 'test') === false) {
        fwrite(STDERR, "Refusing to run: TEST_DB_NAME must contain 'test' (got '{$config['name']}'). "
            . "The tests TRUNCATE every table.\n");
        exit(1);
    }
    return $config;
}

function testDbConnect(): mysqli
{
    $c = testDbConfig();
    return new mysqli($c['host'], $c['user'], $c['pass'], $c['name']);
}

function createTestSchema(): void
{
    $c = testDbConfig();
    $server = new mysqli($c['host'], $c['user'], $c['pass']);
    $server->query('CREATE DATABASE IF NOT EXISTS `' . $c['name'] . '` CHARACTER SET utf8mb4');
    $server->select_db($c['name']);
    foreach (require __DIR__ . '/schema.php' as $statement) {
        $server->query($statement);
    }
    $server->close();
}

function resetTestDatabase(mysqli $db): void
{
    $db->query('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['bookings', 'rooms', 'room_types', 'users'] as $table) {
        $db->query("TRUNCATE TABLE `$table`");
    }
    $db->query('SET FOREIGN_KEY_CHECKS = 1');
}


createTestSchema();

require_once __DIR__ . '/ApiTestCase.php';
