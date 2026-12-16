<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class ApiReportTest extends ApiTestCase
{
    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->w = $this->seedBasic(); // room 101 (free in most tests)
    }

    private function report(string $date): array
    {
        return $this->get('getOccupancyReport', ['date' => $date], $this->asAdmin($this->w['admin']));
    }

    public function testAnEmptyHotelHasNoOccupiedRooms(): void
    {
        $res = $this->report($this->day(5));

        $this->assertSuccess($res);
        $this->assertSame(1, $res['json']['total_rooms']);
        $this->assertSame(0, $res['json']['occupied_rooms']);
        $this->assertSame(0, $res['json']['maintenance_rooms']);
        $this->assertSame(1, $res['json']['free_rooms']);
        $this->assertSame([], $res['json']['stays']);
    }

    public function testCountsOccupiedMaintenanceAndFreeRooms(): void
    {
        $type = $this->w['type'];
        $guest = $this->w['alice'];
        $r102 = $this->addRoom($type, '102', 1);                  // occupied on the date
        $r103 = $this->addRoom($type, '103', 1, 'maintenance');   // maintenance, nobody staying
        $r104 = $this->addRoom($type, '104', 1, 'maintenance');   // maintenance but a guest is booked
        // room 101 stays free

        $this->addBooking($guest, $r102, $this->day(8), $this->day(12));
        $this->addBooking($guest, $r104, $this->day(9), $this->day(11));

        $res = $this->report($this->day(10));

        $this->assertSuccess($res);
        $this->assertSame(4, $res['json']['total_rooms']);
        $this->assertSame(2, $res['json']['occupied_rooms']);
        $this->assertSame(1, $res['json']['maintenance_rooms'], 'a maintenance room with a guest counts as occupied, not maintenance');
        $this->assertSame(1, $res['json']['free_rooms']);
        $this->assertCount(2, $res['json']['stays']);
    }

    public function testCheckInDayCountsButCheckOutDayDoesNot(): void
    {
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12));

        $this->assertSame(1, $this->report($this->day(10))['json']['occupied_rooms'], 'check-in day');
        $this->assertSame(1, $this->report($this->day(11))['json']['occupied_rooms'], 'middle night');
        $this->assertSame(0, $this->report($this->day(12))['json']['occupied_rooms'], 'check-out day');
        $this->assertSame(0, $this->report($this->day(9))['json']['occupied_rooms'], 'day before');
    }

    public function testCanceledBookingsAreNotCounted(): void
    {
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12), 'canceled');

        $res = $this->report($this->day(10));

        $this->assertSame(0, $res['json']['occupied_rooms']);
        $this->assertSame([], $res['json']['stays']);
    }

    public function testEachStayShowsRoomGuestAndPriceSortedByRoomNumber(): void
    {
        $suite = $this->addType('Suite', 120, 4);
        $r201 = $this->addRoom($suite, '201', 2);
        $this->addBooking($this->w['bob'], $r201, $this->day(10), $this->day(12), 'confirmed', 240);
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(9), $this->day(11), 'reserved', 80);

        $res = $this->report($this->day(10));

        $stays = $res['json']['stays'];
        $this->assertSame(['101', '201'], array_column($stays, 'room_number'));
        $this->assertSame('Single', $stays[0]['type_name']);
        $this->assertSame('Alice Guest', $stays[0]['guest_name']);
        $this->assertSame('Suite', $stays[1]['type_name']);
        $this->assertSame('Bob Guest', $stays[1]['guest_name']);
        $this->assertEqualsWithDelta(240.0, (float)$stays[1]['total_price'], 0.001);
        $this->assertSame('confirmed', $stays[1]['status']);
    }

    public function testFreeRoomsNeverGoesNegative(): void
    {
        // Two guests double-booked into the same room (bad data) must not produce negative numbers.
        $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12));
        $this->addBooking($this->w['bob'], $this->w['room'], $this->day(10), $this->day(12));

        $res = $this->report($this->day(10));

        $this->assertSame(1, $res['json']['occupied_rooms'], 'a room is occupied once, however many bookings');
        $this->assertGreaterThanOrEqual(0, $res['json']['free_rooms']);
    }

    public static function badReportDates(): array
    {
        return [['', 'empty'], ['not-a-date', 'text'], ['2099-02-30', 'impossible'], ['10/03/2099', 'wrong format']];
    }

    #[DataProvider('badReportDates')]
    public function testInvalidDatesAreRejected(string $date, string $why): void
    {
        $res = $this->report($date);

        $this->assertFailure($res, 400, 'valid date');
    }
}
