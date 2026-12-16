<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Base class: runs the real endpoint scripts in a child PHP process and gives
 * you helpers to seed the test database and make assertions.
 */
abstract class ApiTestCase extends TestCase
{
    protected mysqli $db;

    protected function setUp(): void
    {
        $this->db = testDbConnect();
        resetTestDatabase($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->close();
    }

    // ------------------------------------------------------------ requests

    /** @return array{status:int, json:array, raw:string, session:array, stderr:string} */
    protected function call(string $script, string $method, array $get = [], array $post = [], ?array $session = null): array
    {
        $cfg = testDbConfig();
        $request = json_encode([
            'method'  => $method,
            'get'     => array_map('strval', $get),   // real $_GET/$_POST values are always strings
            'post'    => array_map('strval', $post),
            'session' => $session ?? [],
        ]);
        $env = array_merge(getenv(), [
            'TEST_REQUEST' => $request,
            'TEST_DB_HOST' => $cfg['host'], 'TEST_DB_USER' => $cfg['user'],
            'TEST_DB_PASS' => $cfg['pass'], 'TEST_DB_NAME' => $cfg['name'],
        ]);
        // output_buffering=4096 mirrors a default XAMPP/php.ini-development setup.
        $cmd = [PHP_BINARY, '-d', 'output_buffering=4096', '-d', 'display_errors=stderr',
                __DIR__ . '/support/run-endpoint.php', $script];

        $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), $env);
        $this->assertIsResource($process, 'Could not start php');
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $marker = "\n__META__";
        $pos = strrpos($stdout, $marker);
        if ($pos === false || str_contains($stderr, 'Fatal error')) {
            $this->fail("$script crashed.\nSTDOUT:\n$stdout\nSTDERR:\n$stderr");
        }
        $body = substr($stdout, 0, $pos);
        $meta = json_decode(substr($stdout, $pos + strlen($marker)), true);
        $json = json_decode($body, true);
        if (!is_array($json)) {
            $this->fail("$script did not return a JSON object.\nSTDOUT:\n$body\nSTDERR:\n$stderr");
        }
        return [
            'status'  => (int)$meta['status'],
            'json'    => $json,
            'raw'     => trim($body),
            'session' => $meta['session'],
            'stderr'  => $stderr,
        ];
    }

    protected function get(string $action, array $query = [], ?array $session = null): array
    {
        return $this->call('api.php', 'GET', ['action' => $action] + $query, [], $session);
    }

    protected function post(string $action, array $fields = [], ?array $session = null): array
    {
        return $this->call('api.php', 'POST', ['action' => $action], $fields, $session);
    }

    protected function asUser(int $id): array  { return ['user_id' => $id, 'role' => 'user']; }
    protected function asAdmin(int $id): array { return ['user_id' => $id, 'role' => 'admin']; }

    // ---------------------------------------------------------- assertions

    protected function assertSuccess(array $res): void
    {
        $this->assertSame(200, $res['status'], 'Response: ' . $res['raw']);
        $this->assertTrue($res['json']['success'] ?? false, 'Response: ' . $res['raw']);
    }

    protected function assertFailure(array $res, int $status, ?string $messageContains = null): void
    {
        $this->assertSame($status, $res['status'], 'Response: ' . $res['raw']);
        $this->assertFalse($res['json']['success'] ?? true, 'Response: ' . $res['raw']);
        if ($messageContains !== null) {
            $this->assertStringContainsStringIgnoringCase($messageContains, (string)($res['json']['message'] ?? ''));
        }
    }

    // ------------------------------------------------------------- seeding

    protected function addUser(string $username = 'guest', string $role = 'user', string $password = 'secret123', string $fullName = 'Test User'): int
    {
        return $this->insert(
            'INSERT INTO users (full_name, username, password, role, phone) VALUES (?, ?, ?, ?, ?)',
            [$fullName, $username, password_hash($password, PASSWORD_DEFAULT), $role, '0790000000']
        );
    }

    protected function addType(string $name = 'Single', float $rate = 40.0, int $capacity = 2): int
    {
        return $this->insert('INSERT INTO room_types (type_name, base_rate, max_capacity) VALUES (?, ?, ?)', [$name, $rate, $capacity]);
    }

    protected function addRoom(int $typeId, string $number = '101', int $floor = 1, string $status = 'available'): int
    {
        return $this->insert('INSERT INTO rooms (type_id, room_number, floor, status) VALUES (?, ?, ?, ?)', [$typeId, $number, $floor, $status]);
    }

    protected function addBooking(int $userId, int $roomId, string $in, string $out, string $status = 'reserved', float $total = 0.0): int
    {
        return $this->insert(
            'INSERT INTO bookings (user_id, room_id, check_in_d, check_out_d, total_price, status) VALUES (?, ?, ?, ?, ?, ?)',
            [$userId, $roomId, $in, $out, $total, $status]
        );
    }

    /** One admin, two guests, one room type (40/night) and room 101. */
    protected function seedBasic(): array
    {
        $admin = $this->addUser('admin1', 'admin', 'AdminPass1', 'Hotel Admin');
        $alice = $this->addUser('alice', 'user', 'secret123', 'Alice Guest');
        $bob   = $this->addUser('bob', 'user', 'secret123', 'Bob Guest');
        $type  = $this->addType('Single', 40.0, 2);
        $room  = $this->addRoom($type, '101', 1);
        return compact('admin', 'alice', 'bob', 'type', 'room');
    }

    /** Date relative to today in the hotel's timezone: day(0) = today, day(3) = in 3 days. */
    protected function day(int $offset): string
    {
        return (new DateTime('today', new DateTimeZone('Asia/Amman')))->modify(sprintf('%+d days', $offset))->format('Y-m-d');
    }

    // ------------------------------------------------------------ db access

    protected function insert(string $sql, array $params = []): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $id = $this->db->insert_id;
        $stmt->close();
        return $id;
    }

    protected function row(string $sql, array $params = []): ?array
    {
        $stmt = $this->db->prepare($sql);
        $params ? $stmt->execute($params) : $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    protected function scalar(string $sql, array $params = [])
    {
        $row = $this->row($sql, $params);
        return $row === null ? null : array_values($row)[0];
    }

    protected function bookingRow(int $id): ?array { return $this->row('SELECT * FROM bookings WHERE booking_id = ?', [$id]); }
    protected function roomStatus(int $roomId): ?string { return $this->scalar('SELECT status FROM rooms WHERE room_id = ?', [$roomId]); }
}
