<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class ApiRoomsTest extends ApiTestCase
{
    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->w = $this->seedBasic(); // room 101 already exists
    }

    private function admin(): array { return $this->asAdmin($this->w['admin']); }

    private function roomFields(array $overrides = []): array
    {
        return array_merge([
            'room_number' => '301', 'floor' => '3', 'type_id' => $this->w['type'], 'status' => 'available',
        ], $overrides);
    }

    private function roomCount(): int { return (int)$this->scalar('SELECT COUNT(*) FROM rooms'); }

    // ================================================================== addRoom

    public function testAdminCanAddARoom(): void
    {
        $res = $this->post('addRoom', $this->roomFields(), $this->admin());

        $this->assertSuccess($res);
        $row = $this->row('SELECT * FROM rooms WHERE room_id = ?', [$res['json']['room_id']]);
        $this->assertSame('301', $row['room_number']);
        $this->assertSame(3, (int)$row['floor']);
        $this->assertSame($this->w['type'], (int)$row['type_id']);
        $this->assertSame('available', $row['status']);
    }

    public function testAddedRoomCanStartInMaintenance(): void
    {
        $res = $this->post('addRoom', $this->roomFields(['status' => 'maintenance']), $this->admin());

        $this->assertSame('maintenance', $this->roomStatus($res['json']['room_id']));
    }

    public function testStatusDefaultsToAvailableAndRoomNumberIsTrimmed(): void
    {
        $fields = $this->roomFields(['room_number' => '  305  ']);
        unset($fields['status']);

        $res = $this->post('addRoom', $fields, $this->admin());

        $this->assertSuccess($res);
        $this->assertSame('305', $this->scalar('SELECT room_number FROM rooms WHERE room_id = ?', [$res['json']['room_id']]));
        $this->assertSame('available', $this->roomStatus($res['json']['room_id']));
    }

    public function testFloorZeroAndATenCharacterRoomNumberAreAllowed(): void
    {
        $res = $this->post('addRoom', $this->roomFields(['room_number' => '0123456789', 'floor' => '0']), $this->admin());

        $this->assertSuccess($res);
    }

    public static function invalidRoomInput(): array
    {
        return [
            'empty number'        => [['room_number' => ''], 'Room number is required'],
            'blank number'        => [['room_number' => '   '], 'Room number is required'],
            'number too long'     => [['room_number' => '12345678901'], 'Room number is required'],
            'floor not a number'  => [['floor' => 'abc'], 'Floor must be'],
            'negative floor'      => [['floor' => '-1'], 'Floor must be'],
            'decimal floor'       => [['floor' => '1.5'], 'Floor must be'],
            'empty floor'         => [['floor' => ''], 'Floor must be'],
            'occupied is derived' => [['status' => 'occupied'], 'Invalid room status'],
            'unknown status'      => [['status' => 'broken'], 'Invalid room status'],
            'type id zero'        => [['type_id' => '0'], 'valid room type'],
            'unknown type'        => [['type_id' => '99999'], 'valid room type'],
            'type not numeric'    => [['type_id' => 'abc'], 'valid room type'],
        ];
    }

    #[DataProvider('invalidRoomInput')]
    public function testAddRoomValidatesItsInput(array $overrides, string $message): void
    {
        $res = $this->post('addRoom', $this->roomFields($overrides), $this->admin());

        $this->assertFailure($res, 400, $message);
        $this->assertSame(1, $this->roomCount(), 'no room was added');
    }

    public function testDuplicateRoomNumbersAreRejected(): void
    {
        $res = $this->post('addRoom', $this->roomFields(['room_number' => '101']), $this->admin());

        $this->assertFailure($res, 409, 'already exists');
        $this->assertSame(1, $this->roomCount());
    }

    // =============================================================== updateRoom

    private function updateFields(int $roomId, array $overrides = []): array
    {
        return array_merge([
            'room_id' => $roomId, 'room_number' => '101', 'floor' => '1',
            'type_id' => $this->w['type'], 'status' => 'available',
        ], $overrides);
    }

    public function testAdminCanEditARoom(): void
    {
        $other = $this->addType('Suite', 120, 4);

        $res = $this->post('updateRoom',
            $this->updateFields($this->w['room'], ['room_number' => '105', 'floor' => '2', 'type_id' => $other, 'status' => 'maintenance']),
            $this->admin());

        $this->assertSuccess($res);
        $this->assertSame(0, $res['json']['canceled_bookings']);
        $this->assertSame('105', $res['json']['room']['room_number']);
        $row = $this->row('SELECT * FROM rooms WHERE room_id = ?', [$this->w['room']]);
        $this->assertSame('105', $row['room_number']);
        $this->assertSame(2, (int)$row['floor']);
        $this->assertSame($other, (int)$row['type_id']);
        $this->assertSame('maintenance', $row['status']);
    }

    public function testKeepingTheSameRoomNumberIsNotADuplicate(): void
    {
        $res = $this->post('updateRoom', $this->updateFields($this->w['room'], ['floor' => '4']), $this->admin());

        $this->assertSuccess($res);
    }

    public function testRenamingToAnotherRoomsNumberIsADuplicate(): void
    {
        $this->addRoom($this->w['type'], '102', 1);

        $res = $this->post('updateRoom', $this->updateFields($this->w['room'], ['room_number' => '102']), $this->admin());

        $this->assertFailure($res, 409, 'already exists');
        $this->assertSame('101', $this->scalar('SELECT room_number FROM rooms WHERE room_id = ?', [$this->w['room']]));
    }

    public function testEditingAnUnknownRoomGives404(): void
    {
        $res = $this->post('updateRoom', $this->updateFields(99999), $this->admin());
        $this->assertFailure($res, 404, 'Room not found');
    }

    #[DataProvider('invalidRoomInput')]
    public function testUpdateRoomValidatesItsInput(array $overrides, string $message): void
    {
        $res = $this->post('updateRoom', $this->updateFields($this->w['room'], $overrides), $this->admin());

        $this->assertFailure($res, 400, $message);
        $this->assertSame('101', $this->scalar('SELECT room_number FROM rooms WHERE room_id = ?', [$this->w['room']]));
    }

    public function testMakingARoomAvailableAsksForConfirmationWhenItHasActiveBookings(): void
    {
        $future  = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12), 'reserved');
        $current = $this->addBooking($this->w['bob'], $this->w['room'], $this->day(-1), $this->day(2), 'confirmed');

        $res = $this->post('updateRoom', $this->updateFields($this->w['room'], ['room_number' => '777']), $this->admin());

        $this->assertFailure($res, 409, '2 active booking');
        $this->assertTrue($res['json']['needs_confirmation']);
        $this->assertSame('reserved', $this->bookingRow($future)['status'], 'nothing is canceled before the admin agrees');
        $this->assertSame('confirmed', $this->bookingRow($current)['status']);
        $this->assertSame('101', $this->scalar('SELECT room_number FROM rooms WHERE room_id = ?', [$this->w['room']]), 'room not changed yet');
    }

    public function testConfirmingCancelsTheActiveBookingsAndSavesTheRoom(): void
    {
        $future  = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12), 'reserved');
        $current = $this->addBooking($this->w['bob'], $this->w['room'], $this->day(-1), $this->day(2), 'confirmed');

        $res = $this->post('updateRoom',
            $this->updateFields($this->w['room'], ['room_number' => '777', 'cancel_bookings' => '1']), $this->admin());

        $this->assertSuccess($res);
        $this->assertSame(2, $res['json']['canceled_bookings']);
        $this->assertSame('canceled', $this->bookingRow($future)['status']);
        $this->assertSame('canceled', $this->bookingRow($current)['status']);
        $this->assertSame('777', $this->scalar('SELECT room_number FROM rooms WHERE room_id = ?', [$this->w['room']]));
        $this->assertSame('available', $this->roomStatus($this->w['room']));
    }

    public function testPastCanceledAndCompletedBookingsDoNotNeedConfirmation(): void
    {
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(-10), $this->day(-5), 'completed');
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(-3), $this->day(0), 'confirmed');   // checks out today
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12), 'canceled');

        $res = $this->post('updateRoom', $this->updateFields($this->w['room']), $this->admin());

        $this->assertSuccess($res);
        $this->assertSame(0, $res['json']['canceled_bookings']);
    }

    public function testMovingARoomToMaintenanceDoesNotCancelItsBookings(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12), 'reserved');

        $res = $this->post('updateRoom', $this->updateFields($this->w['room'], ['status' => 'maintenance']), $this->admin());

        $this->assertSuccess($res);
        $this->assertSame('reserved', $this->bookingRow($id)['status']);
        $this->assertSame('maintenance', $this->roomStatus($this->w['room']));
    }

    // =============================================================== deleteRoom

    public function testAdminCanDeleteARoomWithNoBookings(): void
    {
        $res = $this->post('deleteRoom', ['room_id' => $this->w['room']], $this->admin());

        $this->assertSuccess($res);
        $this->assertSame(0, $this->roomCount());
    }

    public static function bookingStatuses(): array
    {
        return [['reserved'], ['confirmed'], ['completed'], ['canceled']];
    }

    #[DataProvider('bookingStatuses')]
    public function testARoomWithAnyBookingHistoryCannotBeDeleted(string $status): void
    {
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(-20), $this->day(-18), $status);

        $res = $this->post('deleteRoom', ['room_id' => $this->w['room']], $this->admin());

        $this->assertFailure($res, 409, 'has bookings');
        $this->assertSame(1, $this->roomCount());
    }

    // ================================================== automatic room statuses

    /** Room statuses are derived from bookings every time getInitialData runs. */
    public function testRoomStatusesAreSyncedFromBookings(): void
    {
        $type = $this->w['type'];
        $occupiedNow   = $this->addRoom($type, 'A1', 1);
        $reservedLater = $this->addRoom($type, 'A2', 1);
        $onlyCanceled  = $this->addRoom($type, 'A3', 1, 'reserved'); // stale value
        $maintenance   = $this->addRoom($type, 'A4', 1, 'maintenance');
        $stayEnded     = $this->addRoom($type, 'A5', 1, 'occupied');  // stale value
        $checksOutToday= $this->addRoom($type, 'A6', 1, 'occupied');  // stale value
        $guest = $this->w['alice'];

        $this->addBooking($guest, $occupiedNow,   $this->day(-1), $this->day(2));
        $this->addBooking($guest, $reservedLater, $this->day(3),  $this->day(5), 'confirmed');
        $this->addBooking($guest, $onlyCanceled,  $this->day(-1), $this->day(2), 'canceled');
        $this->addBooking($guest, $maintenance,   $this->day(-1), $this->day(2));
        $this->addBooking($guest, $stayEnded,     $this->day(-5), $this->day(-1));
        $this->addBooking($guest, $checksOutToday,$this->day(-3), $this->day(0));

        $res = $this->get('getInitialData');

        $this->assertSuccess($res);
        $status = array_column($res['json']['rooms'], 'status', 'room_number');
        $this->assertSame('occupied',    $status['A1'], 'a stay covering today');
        $this->assertSame('reserved',    $status['A2'], 'only future stays');
        $this->assertSame('available',   $status['A3'], 'canceled bookings are ignored');
        $this->assertSame('maintenance', $status['A4'], 'maintenance is never overwritten');
        $this->assertSame('available',   $status['A5'], 'past stays are ignored');
        $this->assertSame('available',   $status['A6'], 'checking out today frees the room');
        $this->assertSame('available',   $status['101']);
    }
}
