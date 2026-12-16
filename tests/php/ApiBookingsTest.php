<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

final class ApiBookingsTest extends ApiTestCase
{
    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->w = $this->seedBasic(); // admin, alice, bob, type (40/night), room 101
    }

    private function create(int $inOffset, int $outOffset, ?int $roomId = null, ?int $asUser = null, array $extra = []): array
    {
        return $this->post('createBooking', [
            'room_id'     => $roomId ?? $this->w['room'],
            'check_in_d'  => $this->day($inOffset),
            'check_out_d' => $this->day($outOffset),
        ] + $extra, $this->asUser($asUser ?? $this->w['alice']));
    }

    private function update(int $bookingId, string $in, string $out, string $status, array $session): array
    {
        return $this->post('updateBooking', [
            'booking_id' => $bookingId, 'check_in_d' => $in, 'check_out_d' => $out, 'status' => $status,
        ], $session);
    }

    // ============================================================ createBooking

    public function testCreatesABookingAndCalculatesTheTotal(): void
    {
        $res = $this->create(10, 13);

        $this->assertSuccess($res);
        $this->assertEqualsWithDelta(120.0, $res['json']['total_price'], 0.001);
        $row = $this->bookingRow($res['json']['booking_id']);
        $this->assertSame($this->w['alice'], (int)$row['user_id']);
        $this->assertSame($this->w['room'], (int)$row['room_id']);
        $this->assertSame($this->day(10), $row['check_in_d']);
        $this->assertSame($this->day(13), $row['check_out_d']);
        $this->assertEqualsWithDelta(120.0, (float)$row['total_price'], 0.001);
        $this->assertSame('reserved', $row['status']);
    }

    public function testNightlyRateComesFromTheRoomType(): void
    {
        $suite = $this->addType('Suite', 45.50, 4);
        $room = $this->addRoom($suite, '201', 2);

        $res = $this->create(10, 13, $room);

        $this->assertSuccess($res);
        $this->assertEqualsWithDelta(136.5, $res['json']['total_price'], 0.001);
    }

    public function testASingleNightIsChargedOneNight(): void
    {
        $res = $this->create(10, 11);
        $this->assertEqualsWithDelta(40.0, $res['json']['total_price'], 0.001);
    }

    public function testBookingIsAlwaysCreatedForTheLoggedInUser(): void
    {
        $res = $this->create(10, 12, null, $this->w['alice'], ['user_id' => $this->w['bob']]);

        $this->assertSuccess($res);
        $this->assertSame($this->w['alice'], (int)$this->bookingRow($res['json']['booking_id'])['user_id']);
    }

    public function testClientCannotChooseTheStatusOrPrice(): void
    {
        $res = $this->create(10, 12, null, null, ['status' => 'completed', 'total_price' => '1']);

        $row = $this->bookingRow($res['json']['booking_id']);
        $this->assertSame('reserved', $row['status']);
        $this->assertEqualsWithDelta(80.0, (float)$row['total_price'], 0.001);
    }

    public function testFutureBookingMarksTheRoomReserved(): void
    {
        $this->create(10, 12);
        $this->assertSame('reserved', $this->roomStatus($this->w['room']));
    }

    public function testBookingThatStartsTodayMarksTheRoomOccupied(): void
    {
        $res = $this->create(0, 2);

        $this->assertSuccess($res);
        $this->assertSame('occupied', $this->roomStatus($this->w['room']));
    }

    public static function invalidDates(): array
    {
        return [
            'impossible date'    => ['2099-02-30', '2099-03-05'],
            'not a date'         => ['abc', '2099-03-05'],
            'both empty'         => ['', ''],
            'missing leading 0'  => ['2099-1-5', '2099-01-09'],
            'wrong separator'    => ['2099/01/05', '2099/01/09'],
            'checkout invalid'   => ['2099-01-05', '2099-13-01'],
        ];
    }

    #[DataProvider('invalidDates')]
    public function testRejectsMalformedDates(string $in, string $out): void
    {
        $res = $this->post('createBooking',
            ['room_id' => $this->w['room'], 'check_in_d' => $in, 'check_out_d' => $out],
            $this->asUser($this->w['alice']));

        $this->assertFailure($res, 400, 'valid dates');
        $this->assertSame(0, (int)$this->scalar('SELECT COUNT(*) FROM bookings'));
    }

    public static function checkoutNotAfterCheckin(): array
    {
        return ['same day' => [0], 'day before' => [-1], 'week before' => [-7]];
    }

    #[DataProvider('checkoutNotAfterCheckin')]
    public function testCheckoutMustBeAfterCheckin(int $outRelativeToIn): void
    {
        $res = $this->create(5, 5 + $outRelativeToIn);
        $this->assertFailure($res, 400, 'Check-out must be after check-in');
    }

    public function testCheckInInThePastIsRejected(): void
    {
        $res = $this->create(-1, 2);

        $this->assertFailure($res, 400, 'cannot be in the past');
        $this->assertSame(0, (int)$this->scalar('SELECT COUNT(*) FROM bookings'));
    }

    public function testRoomIdIsRequired(): void
    {
        $res = $this->post('createBooking',
            ['check_in_d' => $this->day(5), 'check_out_d' => $this->day(6)],
            $this->asUser($this->w['alice']));

        $this->assertFailure($res, 400, 'choose a room');
    }

    public function testUnknownRoomGives404(): void
    {
        $this->assertFailure($this->create(5, 6, 99999), 404, 'Room not found');
    }

    public function testRoomUnderMaintenanceCannotBeBooked(): void
    {
        $room = $this->addRoom($this->w['type'], '102', 1, 'maintenance');

        $res = $this->create(5, 6, $room);

        $this->assertFailure($res, 409, 'not available');
        $this->assertSame(0, (int)$this->scalar('SELECT COUNT(*) FROM bookings'));
    }

    public function testRoomsThatAreReservedOrOccupiedTodayCanStillBeBookedForOtherDates(): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(0), $this->day(2), 'confirmed', 80);
        $this->get('getInitialData'); // room becomes 'occupied'
        $this->assertSame('occupied', $this->roomStatus($this->w['room']));

        $res = $this->create(10, 12);

        $this->assertSuccess($res);
    }

    /** Existing booking in these tests: day 10 (check-in) to day 15 (check-out). */
    public static function overlappingStays(): array
    {
        return [
            'identical dates'            => [10, 15],
            'overlaps the start'         => [8, 12],
            'overlaps the end'           => [13, 18],
            'inside the existing stay'   => [11, 13],
            'surrounds the existing stay'=> [8, 18],
            'one night inside'           => [14, 15],
        ];
    }

    #[DataProvider('overlappingStays')]
    public function testOverlappingBookingsAreRejected(int $in, int $out): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(15), 'reserved', 200);

        $res = $this->create($in, $out);

        $this->assertFailure($res, 409, 'already booked');
        $this->assertSame(1, (int)$this->scalar('SELECT COUNT(*) FROM bookings'), 'nothing was inserted');
    }

    public static function backToBackStays(): array
    {
        return [
            'starts on the existing check-out day' => [15, 17],
            'ends on the existing check-in day'    => [8, 10],
            'long stay after'                      => [20, 30],
            'long stay before'                     => [1, 5],
        ];
    }

    #[DataProvider('backToBackStays')]
    public function testBackToBackBookingsAreAllowed(int $in, int $out): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(15), 'reserved', 200);

        $this->assertSuccess($this->create($in, $out));
    }

    public function testAConfirmedOrCompletedBookingAlsoBlocksTheRoom(): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(15), 'confirmed', 200);
        $this->assertFailure($this->create(11, 12), 409);
    }

    public function testACanceledBookingDoesNotBlockTheRoom(): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(15), 'canceled', 200);

        $this->assertSuccess($this->create(10, 15));
    }

    public function testBookingsForOtherRoomsDoNotConflict(): void
    {
        $other = $this->addRoom($this->w['type'], '102', 1);
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(15), 'reserved', 200);

        $this->assertSuccess($this->create(10, 15, $other));
    }

    // ============================================================== getBookings

    public function testRegularUserSeesOnlyTheirOwnBookingsNewestFirst(): void
    {
        $a1 = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12));
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(20), $this->day(22));
        $a2 = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(30), $this->day(32));

        $res = $this->get('getBookings', [], $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
        $this->assertSame([$a2, $a1], array_map('intval', array_column($res['json']['bookings'], 'booking_id')));
        $this->assertSame('Alice Guest', $res['json']['bookings'][0]['guest_name']);
    }

    public function testAdminSeesEveryBooking(): void
    {
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12));
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(20), $this->day(22));

        $res = $this->get('getBookings', [], $this->asAdmin($this->w['admin']));

        $this->assertCount(2, $res['json']['bookings']);
        $this->assertEqualsCanonicalizing(['Alice Guest', 'Bob Guest'], array_column($res['json']['bookings'], 'guest_name'));
    }

    public function testNoBookingsGivesAnEmptyList(): void
    {
        $res = $this->get('getBookings', [], $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
        $this->assertSame([], $res['json']['bookings']);
    }

    // ============================================================= getBusyRooms

    public function testBusyRoomsListsRoomsBookedDuringThePeriod(): void
    {
        $other = $this->addRoom($this->w['type'], '102', 1);
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(15));
        $this->addBooking($this->w['bob'], $other, $this->day(40), $this->day(42));

        $res = $this->get('getBusyRooms', ['check_in_d' => $this->day(12), 'check_out_d' => $this->day(14)],
            $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
        $this->assertSame([$this->w['room']], $res['json']['busy_room_ids']);
    }

    public function testBusyRoomsIgnoresCanceledBookingsAndBackToBackDates(): void
    {
        $other = $this->addRoom($this->w['type'], '102', 1);
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(15), 'canceled');
        $this->addBooking($this->w['bob'], $other, $this->day(10), $this->day(15));

        $res = $this->get('getBusyRooms', ['check_in_d' => $this->day(15), 'check_out_d' => $this->day(17)],
            $this->asUser($this->w['alice']));

        $this->assertSame([], $res['json']['busy_room_ids']);
    }

    public function testARoomBookedTwiceIsListedOnce(): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(12));
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(12), $this->day(14));

        $res = $this->get('getBusyRooms', ['check_in_d' => $this->day(9), 'check_out_d' => $this->day(20)],
            $this->asUser($this->w['alice']));

        $this->assertSame([$this->w['room']], $res['json']['busy_room_ids']);
    }

    public static function badBusyRoomDates(): array
    {
        return [
            'missing both'  => ['', ''],
            'garbage'       => ['abc', 'def'],
            'equal dates'   => ['2099-03-10', '2099-03-10'],
            'reversed'      => ['2099-03-12', '2099-03-10'],
        ];
    }

    #[DataProvider('badBusyRoomDates')]
    public function testBusyRoomsRejectsInvalidDates(string $in, string $out): void
    {
        $res = $this->get('getBusyRooms', ['check_in_d' => $in, 'check_out_d' => $out], $this->asUser($this->w['alice']));

        $this->assertFailure($res, 400, 'valid dates');
    }

    // =========================================================== getRoomBookings

    public function testRoomBookingsListsUpcomingAndCurrentStaysInDateOrder(): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(30), $this->day(32));
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(-2), $this->day(0));  // ends today -> still listed
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(12));

        $res = $this->get('getRoomBookings', ['room_id' => $this->w['room']], $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
        $this->assertSame(
            [$this->day(-2), $this->day(10), $this->day(30)],
            array_column($res['json']['booked'], 'check_in_d')
        );
        $this->assertSame(['check_in_d', 'check_out_d'], array_keys($res['json']['booked'][0]), 'no personal data is exposed');
    }

    public function testRoomBookingsLeavesOutPastAndCanceledStaysAndOtherRooms(): void
    {
        $other = $this->addRoom($this->w['type'], '102', 1);
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(-10), $this->day(-5));          // past
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(12), 'canceled');
        $this->addBooking($this->w['bob'], $other, $this->day(10), $this->day(12));                       // other room

        $res = $this->get('getRoomBookings', ['room_id' => $this->w['room']], $this->asUser($this->w['alice']));

        $this->assertSame([], $res['json']['booked']);
    }

    // ============================================================= updateBooking

    public function testOwnerCanChangeDatesAndThePriceIsRecalculated(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13), 'reserved', 120);

        $res = $this->update($id, $this->day(20), $this->day(22), 'reserved', $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
        $this->assertEqualsWithDelta(80.0, $res['json']['total_price'], 0.001);
        $row = $this->bookingRow($id);
        $this->assertSame($this->day(20), $row['check_in_d']);
        $this->assertSame($this->day(22), $row['check_out_d']);
        $this->assertEqualsWithDelta(80.0, (float)$row['total_price'], 0.001);
    }

    public function testRegularUsersCannotChangeTheStatusExceptToCancel(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));

        $this->update($id, $this->day(10), $this->day(13), 'confirmed', $this->asUser($this->w['alice']));
        $this->assertSame('reserved', $this->bookingRow($id)['status']);

        $this->update($id, $this->day(10), $this->day(13), 'completed', $this->asUser($this->w['alice']));
        $this->assertSame('reserved', $this->bookingRow($id)['status']);
    }

    public function testOwnerCanCancelThroughUpdateAndTheRoomIsFreedUp(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));
        $this->get('getInitialData');
        $this->assertSame('reserved', $this->roomStatus($this->w['room']));

        $res = $this->update($id, $this->day(10), $this->day(13), 'canceled', $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
        $this->assertSame('canceled', $this->bookingRow($id)['status']);
        $this->assertSame('available', $this->roomStatus($this->w['room']));
    }

    public function testUserCannotEditSomeoneElsesBooking(): void
    {
        $id = $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->update($id, $this->day(20), $this->day(22), 'reserved', $this->asUser($this->w['alice']));

        $this->assertFailure($res, 403, 'own bookings');
        $this->assertSame($this->day(10), $this->bookingRow($id)['check_in_d']);
    }

    public function testUserCannotEditACanceledBooking(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13), 'canceled');

        $res = $this->update($id, $this->day(20), $this->day(22), 'reserved', $this->asUser($this->w['alice']));

        $this->assertFailure($res, 400, 'canceled');
        $this->assertSame('canceled', $this->bookingRow($id)['status']);
    }

    public function testChangingDatesIntoAnotherBookingIsRejected(): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(20), $this->day(25));
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->update($id, $this->day(22), $this->day(24), 'reserved', $this->asUser($this->w['alice']));

        $this->assertFailure($res, 409, 'conflict');
        $this->assertSame($this->day(10), $this->bookingRow($id)['check_in_d']);
    }

    public function testABookingDoesNotConflictWithItself(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->update($id, $this->day(10), $this->day(15), 'reserved', $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
    }

    public function testUnknownBookingGives404(): void
    {
        $res = $this->update(99999, $this->day(10), $this->day(12), 'reserved', $this->asUser($this->w['alice']));
        $this->assertFailure($res, 404, 'not found');
    }

    public function testUpdateRejectsInvalidAndReversedDates(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));
        $alice = $this->asUser($this->w['alice']);

        $this->assertFailure($this->update($id, 'garbage', $this->day(12), 'reserved', $alice), 400, 'valid dates');
        $this->assertFailure($this->update($id, $this->day(12), $this->day(12), 'reserved', $alice), 400, 'Check-out must be after');
        $this->assertFailure($this->update($id, $this->day(12), $this->day(11), 'reserved', $alice), 400, 'Check-out must be after');
    }

    public static function validBookingStatuses(): array
    {
        return [['reserved'], ['confirmed'], ['completed'], ['canceled']];
    }

    #[DataProvider('validBookingStatuses')]
    public function testAdminCanSetAnyValidStatusOnAnyBooking(string $status): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->update($id, $this->day(10), $this->day(13), $status, $this->asAdmin($this->w['admin']));

        $this->assertSuccess($res);
        $this->assertSame($status, $this->bookingRow($id)['status']);
    }

    public static function invalidBookingStatuses(): array
    {
        return [['bogus'], [''], ['available'], ['CONFIRMED']];
    }

    #[DataProvider('invalidBookingStatuses')]
    public function testAdminCannotSetAnInvalidStatus(string $status): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->update($id, $this->day(10), $this->day(13), $status, $this->asAdmin($this->w['admin']));

        $this->assertFailure($res, 400, 'Invalid booking status');
        $this->assertSame('reserved', $this->bookingRow($id)['status']);
    }

    public function testCancelingSkipsTheDateConflictCheck(): void
    {
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(20), $this->day(25));
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));
        $admin = $this->asAdmin($this->w['admin']);

        $this->assertFailure($this->update($id, $this->day(21), $this->day(23), 'confirmed', $admin), 409);
        $this->assertSuccess($this->update($id, $this->day(21), $this->day(23), 'canceled', $admin));
    }

    /**
     * KNOWN INCONSISTENCY: createBooking refuses a check-in in the past, but updateBooking
     * has no such rule, so a guest can edit an upcoming booking and move it into the past.
     * If that is not intended, add the same `$start < date('Y-m-d')` check for non-admins.
     */
    #[Group('known-bug')]
    public function testRegularUserCannotMoveABookingIntoThePast(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->update($id, $this->day(-5), $this->day(-2), 'reserved', $this->asUser($this->w['alice']));

        $this->assertFailure($res, 400, 'past');
    }

    // ============================================================= cancelBooking

    public function testOwnerCanCancelTheirBooking(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));
        $this->get('getInitialData');

        $res = $this->post('cancelBooking', ['booking_id' => $id], $this->asUser($this->w['alice']));

        $this->assertSuccess($res);
        $this->assertSame('canceled', $this->bookingRow($id)['status']);
        $this->assertSame('available', $this->roomStatus($this->w['room']));
    }

    public function testCancelingKeepsTheRoomReservedWhenAnotherBookingRemains(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(20), $this->day(22));

        $this->post('cancelBooking', ['booking_id' => $id], $this->asUser($this->w['alice']));

        $this->assertSame('reserved', $this->roomStatus($this->w['room']));
    }

    public function testUserCannotCancelSomeoneElsesBooking(): void
    {
        $id = $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->post('cancelBooking', ['booking_id' => $id], $this->asUser($this->w['alice']));

        $this->assertFailure($res, 403, 'own bookings');
        $this->assertSame('reserved', $this->bookingRow($id)['status']);
    }

    public function testAdminCanCancelAnyBooking(): void
    {
        $id = $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(13));

        $res = $this->post('cancelBooking', ['booking_id' => $id], $this->asAdmin($this->w['admin']));

        $this->assertSuccess($res);
        $this->assertSame('canceled', $this->bookingRow($id)['status']);
    }

    public function testCancelingAnUnknownOrMissingBookingGives404(): void
    {
        $alice = $this->asUser($this->w['alice']);

        $this->assertFailure($this->post('cancelBooking', ['booking_id' => 99999], $alice), 404, 'not found');
        $this->assertFailure($this->post('cancelBooking', [], $alice), 404, 'not found');
    }

    public function testCancelingTwiceIsHarmless(): void
    {
        $id = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(13));
        $alice = $this->asUser($this->w['alice']);

        $this->assertSuccess($this->post('cancelBooking', ['booking_id' => $id], $alice));
        $this->assertSuccess($this->post('cancelBooking', ['booking_id' => $id], $alice));
        $this->assertSame('canceled', $this->bookingRow($id)['status']);
    }

    public function testACanceledSlotCanBeBookedAgain(): void
    {
        $id = $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(13));
        $this->post('cancelBooking', ['booking_id' => $id], $this->asUser($this->w['bob']));

        $this->assertSuccess($this->create(10, 13));
    }
}
