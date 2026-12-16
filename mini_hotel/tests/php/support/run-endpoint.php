<?php
/**
 * Runs one app script (api.php, login.php, register.php) as if it were a web
 * request, then prints "\n__META__{status, session}" after the script's output.
 *
 *   php run-endpoint.php api.php      (request described in $TEST_REQUEST as JSON)
 */
$script = $argv[1] ?? '';
$req = json_decode(getenv('TEST_REQUEST') ?: '{}', true) ?: [];

$root = dirname(__DIR__, 3);
chdir($root);
set_include_path(__DIR__ . PATH_SEPARATOR . get_include_path()); // so `require "db.php"` finds the test db.php

$_SERVER['REQUEST_METHOD'] = $req['method'] ?? 'GET';
$_GET     = $req['get']  ?? [];
$_POST    = $req['post'] ?? [];
$_REQUEST = array_merge($_GET, $_POST);

// Pre-load a session so "logged in as ..." can be simulated.
ini_set('session.use_cookies', '0');
ini_set('session.use_strict_mode', '0');
session_save_path(sys_get_temp_dir());
session_id(bin2hex(random_bytes(12)));
if (!empty($req['session'])) {
    session_start();
    $_SESSION = $req['session'];
    session_write_close();
}

error_reporting(E_ALL);

register_shutdown_function(function () {
    $status = http_response_code();
    echo "\n__META__" . json_encode([
        'status'  => $status ?: 200,
        'session' => $_SESSION ?? [],
    ]);
});

require $root . '/' . $script;
