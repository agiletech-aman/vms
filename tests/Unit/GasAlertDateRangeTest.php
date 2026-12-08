<?php

namespace Tests\Unit;

use App\Http\Controllers\GasAlertController;
use Carbon\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GasAlertDateRangeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'Asia/Kolkata'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[DataProvider('ranges')]
    public function test_range(mixed $from, mixed $to, string $expectedFrom, string $expectedTo): void
    {
        [$actualFrom, $actualTo, $max] = (new GasAlertController)->resolveDateRange($from, $to);

        $this->assertSame([$expectedFrom, $expectedTo], [$actualFrom, $actualTo]);
        $this->assertSame('2026-11-05', $max);
    }

    public static function ranges(): array
    {
        return [
            'defaults to the current month'   => [null, null, '2026-11-01', '2026-11-05'],
            'valid range is kept'             => ['2026-10-10', '2026-10-20', '2026-10-10', '2026-10-20'],
            'old dates are kept'              => ['2025-01-01', '2026-11-02', '2025-01-01', '2026-11-02'],
            'future is limited to today'      => ['2026-11-02', '2027-01-01', '2026-11-02', '2026-11-05'],
            'old month defaults to its start' => [null, '2026-10-10', '2026-10-01', '2026-10-10'],
            'reversed range collapses to end' => ['2026-11-04', '2026-11-01', '2026-11-01', '2026-11-01'],
            'garbage falls back to default'   => ['abc', ['x'], '2026-11-01', '2026-11-05'],
        ];
    }

    public function test_month_start_on_the_31st_defaults_to_the_1st(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-31 12:00:00', 'Asia/Kolkata'));

        $range = (new GasAlertController)->resolveDateRange(null, null);

        $this->assertSame(['2026-12-01', '2026-12-31'], [$range[0], $range[1]]);
    }
}
