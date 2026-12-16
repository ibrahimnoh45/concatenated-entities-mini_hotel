<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

/** Who may call what: login checks, admin checks, HTTP method checks, unknown actions. */
final class ApiAccessTest extends ApiTestCase
{
    /** GET endpoints that need a login. */
    public static function loginOnlyGetActions(): array
    {
        return [['getBookings'], ['getBusyRooms'], ['getRoomBookings'], ['getOccupancyReport']];
    }

    /** POST endpoints that need a login. */
    public static function loginOnlyPostActions(): array
    {
        return [
            ['createBooking'], ['updateBooking'], ['cancelBooking'],
            ['addRoom'], ['updateRoom'], ['deleteRoom'], ['saveRoomType'], ['deleteRoomType'],
        ];
    }

    public static function adminOnlyGetActions(): array
    {
        return [['getOccupancyReport']];
    }

    public static function adminOnlyPostActions(): array
    {
        return [['addRoom'], ['updateRoom'], ['deleteRoom'], ['saveRoomType'], ['deleteRoomType']];
    }

    #[DataProvider('loginOnlyGetActions')]
    public function testGuestsCannotUseGetAction(string $action): void
    {
        $this->assertFailure($this->get($action), 401, 'log in');
    }

    #[DataProvider('loginOnlyPostActions')]
    public function testGuestsCannotUsePostAction(string $action): void
    {
        $this->assertFailure($this->post($action), 401, 'log in');
    }

    #[DataProvider('adminOnlyGetActions')]
    public function testRegularUsersCannotUseAdminGetAction(string $action): void
    {
        $w = $this->seedBasic();
        $this->assertFailure($this->get($action, [], $this->asUser($w['alice'])), 403, 'admin');
    }

    #[DataProvider('adminOnlyPostActions')]
    public function testRegularUsersCannotUseAdminPostAction(string $action): void
    {
        $w = $this->seedBasic();
        $this->assertFailure($this->post($action, [], $this->asUser($w['alice'])), 403, 'admin');
    }

    public function testAdminActionsDoNothingWhenCalledByAGuestOrUser(): void
    {
        $w = $this->seedBasic();
        $fields = ['room_number' => '999', 'floor' => '9', 'type_id' => $w['type'], 'status' => 'available'];

        $this->post('addRoom', $fields);
        $this->post('addRoom', $fields, $this->asUser($w['alice']));
        $this->post('deleteRoom', ['room_id' => $w['room']], $this->asUser($w['alice']));

        $this->assertSame(1, (int)$this->scalar('SELECT COUNT(*) FROM rooms'));
    }

    public static function postOnlyActions(): array
    {
        return [['createBooking'], ['updateBooking'], ['cancelBooking']];
    }

    #[DataProvider('postOnlyActions')]
    public function testBookingChangesRequirePostNotGet(string $action): void
    {
        $w = $this->seedBasic();
        $this->assertFailure($this->get($action, [], $this->asUser($w['alice'])), 405, 'POST');
    }

    #[DataProvider('adminOnlyPostActions')]
    public function testAdminChangesRequirePostNotGet(string $action): void
    {
        $w = $this->seedBasic();
        $this->assertFailure($this->get($action, [], $this->asAdmin($w['admin'])), 405, 'POST');
    }

    public function testUnknownActionIsRejected(): void
    {
        $this->assertFailure($this->get('doesNotExist'), 400, 'Invalid API action');
    }

    public function testMissingActionIsRejected(): void
    {
        $res = $this->call('api.php', 'GET');
        $this->assertFailure($res, 400, 'Invalid API action');
    }

    public function testActionNamesAreCaseSensitive(): void
    {
        $this->assertFailure($this->get('GETINITIALDATA'), 400, 'Invalid API action');
    }

    public function testAdminCanReachAdminEndpoints(): void
    {
        $w = $this->seedBasic();
        $res = $this->get('getOccupancyReport', ['date' => $this->day(0)], $this->asAdmin($w['admin']));
        $this->assertSuccess($res);
    }

    public function testGetInitialDataIsPublic(): void
    {
        $w = $this->seedBasic();

        $res = $this->get('getInitialData');

        $this->assertSuccess($res);
        $this->assertCount(1, $res['json']['rooms']);
        $this->assertSame('101', $res['json']['rooms'][0]['room_number']);
        $this->assertCount(1, $res['json']['room_types']);
        $this->assertSame('Single', $res['json']['room_types'][0]['type_name']);
    }

    public function testGetInitialDataWorksWithEmptyTables(): void
    {
        $res = $this->get('getInitialData');

        $this->assertSuccess($res);
        $this->assertSame([], $res['json']['rooms']);
        $this->assertSame([], $res['json']['room_types']);
    }
}
