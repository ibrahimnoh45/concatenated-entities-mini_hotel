<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class RegisterTest extends ApiTestCase
{
    private function register(array $overrides = []): array
    {
        $fields = array_merge([
            'full_name'        => 'New Guest',
            'username'         => 'newguest',
            'password'         => 'abc12345',
            'confirm_password' => 'abc12345',
            'PhoneNumber'      => '0791234567',
        ], $overrides);
        return $this->call('register.php', 'POST', [], $fields);
    }

    private function userRow(string $username): ?array
    {
        return $this->row('SELECT * FROM users WHERE username = ?', [$username]);
    }

    public function testRegistersANewUserAndLogsThemIn(): void
    {
        $res = $this->register();

        $this->assertSuccess($res);
        $user = $res['json']['user'];
        $this->assertSame('New Guest', $user['full_name']);
        $this->assertSame('newguest', $user['username']);
        $this->assertSame('user', $user['role']);
        $this->assertSame('0791234567', $user['phone']);
        $this->assertGreaterThan(0, $user['user_id']);
        $this->assertSame($user['user_id'], $res['session']['user_id']);
        $this->assertSame('user', $res['session']['role']);
    }

    public function testStoresAHashedPasswordNotThePlainOne(): void
    {
        $this->register();

        $row = $this->userRow('newguest');
        $this->assertNotNull($row);
        $this->assertNotSame('abc12345', $row['password']);
        $this->assertTrue(password_verify('abc12345', $row['password']));
        $this->assertSame('0791234567', $row['phone']);
        $this->assertSame('user', $row['role']);
    }

    public function testResponseDoesNotExposeThePassword(): void
    {
        $res = $this->register();

        $this->assertArrayNotHasKey('password', $res['json']['user']);
        $this->assertStringNotContainsString('abc12345', $res['raw']);
    }

    public function testTheNewAccountCanLogInAfterwards(): void
    {
        $this->register();

        $login = $this->call('login.php', 'POST', [], ['username' => 'newguest', 'password' => 'abc12345']);

        $this->assertSuccess($login);
    }

    public static function missingFields(): array
    {
        return [
            'full name' => ['full_name'],
            'username'  => ['username'],
            'password'  => ['password'],
            'phone'     => ['PhoneNumber'],
        ];
    }

    #[DataProvider('missingFields')]
    public function testEveryRequiredFieldMustBeFilledIn(string $field): void
    {
        $overrides = [$field => ''];
        if ($field === 'password') {
            $overrides['confirm_password'] = '';
        }

        $res = $this->register($overrides);

        $this->assertFailure($res, 200, 'fill in all fields');
        $this->assertNull($this->userRow('newguest'));
    }

    #[DataProvider('missingFields')]
    public function testWhitespaceOnlyValuesCountAsEmpty(string $field): void
    {
        if ($field === 'password') {
            $this->markTestSkipped('Passwords are intentionally not trimmed.');
        }

        $res = $this->register([$field => '   ']);

        $this->assertFailure($res, 200, 'fill in all fields');
    }

    public function testPasswordsMustMatch(): void
    {
        $res = $this->register(['confirm_password' => 'different1']);

        $this->assertFailure($res, 200, 'do not match');
        $this->assertNull($this->userRow('newguest'));
    }

    public function testPasswordMustBeAtLeastSixCharacters(): void
    {
        $res = $this->register(['password' => 'abc12', 'confirm_password' => 'abc12']);

        $this->assertFailure($res, 200, 'at least 6');
        $this->assertNull($this->userRow('newguest'));
    }

    public function testASixCharacterPasswordIsAccepted(): void
    {
        $res = $this->register(['password' => 'abc123', 'confirm_password' => 'abc123']);

        $this->assertSuccess($res);
    }

    public function testDuplicateUsernamesAreRejected(): void
    {
        $this->addUser('taken');

        $res = $this->register(['username' => 'taken']);

        $this->assertFailure($res, 200, 'already taken');
        $this->assertSame(1, (int)$this->scalar("SELECT COUNT(*) FROM users WHERE username = 'taken'"));
    }

    public function testUsernameIsTrimmedBeforeTheDuplicateCheckAndStorage(): void
    {
        $this->addUser('taken');

        $dup = $this->register(['username' => '  taken  ']);
        $this->assertFailure($dup, 200, 'already taken');

        $ok = $this->register(['username' => '  spacey  ']);
        $this->assertSuccess($ok);
        $this->assertSame('spacey', $ok['json']['user']['username']);
        $this->assertNotNull($this->userRow('spacey'));
    }

    public function testCannotRegisterAsAnAdmin(): void
    {
        $res = $this->register(['role' => 'admin', 'user_role' => 'admin']);

        $this->assertSuccess($res);
        $this->assertSame('user', $res['json']['user']['role']);
        $this->assertSame('user', $res['session']['role']);
        $this->assertSame('user', $this->userRow('newguest')['role']);
    }

    public function testSqlInjectionInTheFieldsIsStoredAsPlainText(): void
    {
        $evil = "x'); DROP TABLE users;--";

        $res = $this->register(['username' => $evil, 'full_name' => $evil]);

        $this->assertSuccess($res);
        $this->assertSame($evil, $this->userRow($evil)['username']);
        $this->assertSame(1, (int)$this->scalar('SELECT COUNT(*) FROM users'), 'users table must still exist');
    }

    public function testValidationOrderChecksMismatchBeforeLength(): void
    {
        $res = $this->register(['password' => 'abc', 'confirm_password' => 'xyz']);

        $this->assertFailure($res, 200, 'do not match');
    }
}
