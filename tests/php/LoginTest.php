<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class LoginTest extends ApiTestCase
{
    private function login(string $username, string $password): array
    {
        return $this->call('login.php', 'POST', [], ['username' => $username, 'password' => $password]);
    }

    public function testValidCredentialsLogTheUserIn(): void
    {
        $id = $this->addUser('alice', 'user', 'secret123', 'Alice Guest');

        $res = $this->login('alice', 'secret123');

        $this->assertSuccess($res);
        $this->assertSame($id, $res['json']['user']['user_id']);
        $this->assertSame('Alice Guest', $res['json']['user']['full_name']);
        $this->assertSame('alice', $res['json']['user']['username']);
        $this->assertSame('user', $res['json']['user']['role']);
        $this->assertSame($id, $res['session']['user_id']);
        $this->assertSame('user', $res['session']['role']);
    }

    public function testAdminRoleIsReturnedAndStoredInTheSession(): void
    {
        $this->addUser('boss', 'admin', 'AdminPass1');

        $res = $this->login('boss', 'AdminPass1');

        $this->assertSuccess($res);
        $this->assertSame('admin', $res['json']['user']['role']);
        $this->assertSame('admin', $res['session']['role']);
    }

    public function testResponseNeverContainsThePasswordHash(): void
    {
        $this->addUser('alice');

        $res = $this->login('alice', 'secret123');

        $this->assertArrayNotHasKey('password', $res['json']['user']);
        $this->assertStringNotContainsString('$2y$', $res['raw']);
    }

    public function testWrongPasswordIsRejectedAndNoSessionIsCreated(): void
    {
        $this->addUser('alice');

        $res = $this->login('alice', 'wrong-password');

        $this->assertFalse($res['json']['success']);
        $this->assertSame('Invalid username or password.', $res['json']['message']);
        $this->assertArrayNotHasKey('user_id', $res['session']);
    }

    public function testUnknownUserGetsTheSameMessageAsAWrongPassword(): void
    {
        $this->addUser('alice');

        $unknown = $this->login('nobody', 'secret123');
        $wrong   = $this->login('alice', 'nope');

        $this->assertFalse($unknown['json']['success']);
        $this->assertSame($wrong['json']['message'], $unknown['json']['message'], 'must not reveal which usernames exist');
    }

    public static function emptyCredentials(): array
    {
        return [
            'both empty'     => ['', ''],
            'empty password' => ['alice', ''],
            'empty username' => ['', 'secret123'],
        ];
    }

    #[DataProvider('emptyCredentials')]
    public function testEmptyCredentialsAreRejected(string $username, string $password): void
    {
        $this->addUser('alice');

        $res = $this->login($username, $password);

        $this->assertFalse($res['json']['success']);
        $this->assertArrayNotHasKey('user_id', $res['session']);
    }

    public function testSqlInjectionInTheUsernameDoesNotBypassLogin(): void
    {
        $this->addUser('alice');

        $res = $this->login("' OR '1'='1", "' OR '1'='1");

        $this->assertFalse($res['json']['success']);
    }

    public function testCredentialsSentInTheQueryStringAreIgnored(): void
    {
        $this->addUser('alice');

        $res = $this->call('login.php', 'GET', ['username' => 'alice', 'password' => 'secret123']);

        $this->assertFalse($res['json']['success']);
    }

    public function testLegacyPlaintextPasswordStillWorksAndIsUpgradedToAHash(): void
    {
        $id = $this->insert(
            'INSERT INTO users (full_name, username, password, role, phone) VALUES (?, ?, ?, ?, ?)',
            ['Old User', 'olduser', 'plain-pass', 'user', '0790000000']
        );

        $res = $this->login('olduser', 'plain-pass');

        $this->assertSuccess($res);
        $stored = $this->scalar('SELECT password FROM users WHERE user_id = ?', [$id]);
        $this->assertNotSame('plain-pass', $stored);
        $this->assertTrue(password_verify('plain-pass', $stored));
    }

    public function testWrongPasswordForALegacyAccountDoesNotChangeTheStoredPassword(): void
    {
        $id = $this->insert(
            'INSERT INTO users (full_name, username, password, role, phone) VALUES (?, ?, ?, ?, ?)',
            ['Old User', 'olduser', 'plain-pass', 'user', '0790000000']
        );

        $res = $this->login('olduser', 'guess');

        $this->assertFalse($res['json']['success']);
        $this->assertSame('plain-pass', $this->scalar('SELECT password FROM users WHERE user_id = ?', [$id]));
    }

    /**
     * KNOWN BUG: login.php falls back to `hash_equals($storedPassword, $password)` so old
     * plaintext passwords keep working. But for an account that ALREADY has a bcrypt hash,
     * that fallback means typing the stored HASH as the password logs you in. Anyone who
     * reads the users table (SQL injection elsewhere, a backup, a leaked dump) can sign in
     * as any user without cracking anything.
     * Fix: only use the plaintext fallback when the stored value is not a hash,
     * e.g. `password_get_info($stored)['algo'] === null`.
     */
    #[Group('known-bug')]
    public function testSubmittingTheStoredHashAsThePasswordIsRejected(): void
    {
        $id = $this->addUser('alice');
        $hash = $this->scalar('SELECT password FROM users WHERE user_id = ?', [$id]);

        $res = $this->login('alice', $hash);

        $this->assertFalse($res['json']['success'], 'The password hash itself must not work as a password');
    }

    /**
     * KNOWN BUG: login.php starts with blank lines before `<?php`. Those bytes are sent as
     * output before session_start()/header(), which only works while php.ini has
     * output_buffering enabled. With it off, sessions and the JSON content-type break.
     * Fix: delete everything before the opening `<?php` tag.
     */
    #[Group('known-bug')]
    public function testLoginScriptDoesNotOutputAnythingBeforeThePhpTag(): void
    {
        $source = file_get_contents(dirname(__DIR__, 2) . '/login.php');
        $this->assertStringStartsWith('<?php', $source);
    }
}
