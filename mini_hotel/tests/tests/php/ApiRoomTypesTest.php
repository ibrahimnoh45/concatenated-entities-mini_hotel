<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;

final class ApiRoomTypesTest extends ApiTestCase
{
    private array $w;

    protected function setUp(): void
    {
        parent::setUp();
        $this->w = $this->seedBasic();
    }

    private function admin(): array { return $this->asAdmin($this->w['admin']); }

    private function typeFields(array $overrides = []): array
    {
        return array_merge(['type_id' => '0', 'type_name' => 'Suite', 'base_rate' => '120.50', 'max_capacity' => '4'], $overrides);
    }

    private function typeCount(): int { return (int)$this->scalar('SELECT COUNT(*) FROM room_types'); }

    public function testAdminCanCreateARoomType(): void
    {
        $res = $this->post('saveRoomType', $this->typeFields(), $this->admin());

        $this->assertSuccess($res);
        $row = $this->row('SELECT * FROM room_types WHERE type_id = ?', [$res['json']['type_id']]);
        $this->assertSame('Suite', $row['type_name']);
        $this->assertEqualsWithDelta(120.5, (float)$row['base_rate'], 0.001);
        $this->assertSame(4, (int)$row['max_capacity']);
        $this->assertSame(2, $this->typeCount());
    }

    public function testPassingAnExistingTypeIdUpdatesInsteadOfCreating(): void
    {
        $res = $this->post('saveRoomType',
            $this->typeFields(['type_id' => $this->w['type'], 'type_name' => 'Deluxe Single', 'base_rate' => '55', 'max_capacity' => '3']),
            $this->admin());

        $this->assertSuccess($res);
        $this->assertSame($this->w['type'], $res['json']['type_id']);
        $this->assertSame(1, $this->typeCount());
        $row = $this->row('SELECT * FROM room_types WHERE type_id = ?', [$this->w['type']]);
        $this->assertSame('Deluxe Single', $row['type_name']);
        $this->assertEqualsWithDelta(55.0, (float)$row['base_rate'], 0.001);
        $this->assertSame(3, (int)$row['max_capacity']);
    }

    public function testNewRateAppliesToFutureBookingsButNotToExistingOnes(): void
    {
        $existing = $this->addBooking($this->w['alice'], $this->w['room'], $this->day(10), $this->day(12), 'reserved', 80);
        $this->post('saveRoomType', $this->typeFields(['type_id' => $this->w['type'], 'type_name' => 'Single', 'base_rate' => '100']), $this->admin());

        $new = $this->post('createBooking',
            ['room_id' => $this->w['room'], 'check_in_d' => $this->day(20), 'check_out_d' => $this->day(22)],
            $this->asUser($this->w['alice']));

        $this->assertEqualsWithDelta(200.0, $new['json']['total_price'], 0.001);
        $this->assertEqualsWithDelta(80.0, (float)$this->bookingRow($existing)['total_price'], 0.001);
    }

    public function testRateIsRoundedToTwoDecimalsAndZeroIsAllowed(): void
    {
        $rounded = $this->post('saveRoomType', $this->typeFields(['base_rate' => '99.999']), $this->admin());
        $this->assertEqualsWithDelta(100.0, (float)$this->scalar('SELECT base_rate FROM room_types WHERE type_id = ?', [$rounded['json']['type_id']]), 0.001);

        $free = $this->post('saveRoomType', $this->typeFields(['type_name' => 'Promo', 'base_rate' => '0']), $this->admin());
        $this->assertSuccess($free);
    }

    public static function invalidTypeInput(): array
    {
        return [
            'empty name'        => [['type_name' => ''], 'Type name is required'],
            'blank name'        => [['type_name' => '   '], 'Type name is required'],
            'name too long'     => [['type_name' => str_repeat('x', 51)], 'Type name is required'],
            'rate not numeric'  => [['base_rate' => 'abc'], 'Base rate'],
            'rate empty'        => [['base_rate' => ''], 'Base rate'],
            'negative rate'     => [['base_rate' => '-5'], 'Base rate'],
            'capacity zero'     => [['max_capacity' => '0'], 'Max capacity'],
            'capacity text'     => [['max_capacity' => 'many'], 'Max capacity'],
            'capacity decimal'  => [['max_capacity' => '2.5'], 'Max capacity'],
            'capacity empty'    => [['max_capacity' => ''], 'Max capacity'],
            'capacity negative' => [['max_capacity' => '-1'], 'Max capacity'],
        ];
    }

    #[DataProvider('invalidTypeInput')]
    public function testRoomTypeInputIsValidated(array $overrides, string $message): void
    {
        $res = $this->post('saveRoomType', $this->typeFields($overrides), $this->admin());

        $this->assertFailure($res, 400, $message);
        $this->assertSame(1, $this->typeCount(), 'nothing was saved');
    }

    public function testAFiftyCharacterNameIsAllowed(): void
    {
        $this->assertSuccess($this->post('saveRoomType', $this->typeFields(['type_name' => str_repeat('x', 50)]), $this->admin()));
    }

    public function testUnusedRoomTypeCanBeDeleted(): void
    {
        $unused = $this->addType('Penthouse', 500, 6);

        $res = $this->post('deleteRoomType', ['type_id' => $unused], $this->admin());

        $this->assertSuccess($res);
        $this->assertNull($this->row('SELECT * FROM room_types WHERE type_id = ?', [$unused]));
    }

    public function testRoomTypeInUseCannotBeDeleted(): void
    {
        $res = $this->post('deleteRoomType', ['type_id' => $this->w['type']], $this->admin());

        $this->assertFailure($res, 409, 'used by a room');
        $this->assertSame(1, $this->typeCount());
    }
}
