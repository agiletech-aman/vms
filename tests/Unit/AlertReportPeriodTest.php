<?php

namespace Tests\Unit;

use App\Models\AlertMailRecipient;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class AlertReportPeriodTest extends TestCase
{
    /** @return string[] [from, to] for a send at 19 Dec 2026 10:00 IST */
    private function window(?string $period, ?string $from = null, ?string $to = null, string $at = '2026-12-19 10:00'): array
    {
        $r = new AlertMailRecipient();
        $r->report_period = $period;
        $r->report_from = $from;
        $r->report_to = $to;
        $send = CarbonImmutable::parse($at, 'Asia/Kolkata');
        [$a, $b] = $r->reportWindow($send->subHours(19), $send); // previous send 18 Dec 15:00

        return [$a->format('d H:i'), $b->format('d H:i')];
    }

    public function test_each_period_gives_the_right_window(): void
    {
        $this->assertSame(['18 15:00', '19 10:00'], $this->window(null));
        $this->assertSame(['18 10:00', '19 10:00'], $this->window('24h'));
        $this->assertSame(['19 00:00', '19 10:00'], $this->window('today'));
        $this->assertSame(['18 00:00', '18 23:59'], $this->window('yesterday'));
        $this->assertSame(['12 10:00', '19 10:00'], $this->window('7d'));
        $this->assertSame(['14 10:00', '19 10:00'], $this->window('5d')); // older "last 5 days" setting
    }

    public function test_custom_window_uses_the_latest_window_ended_by_send_time(): void
    {
        $this->assertSame(['18 09:00', '18 18:00'], $this->window('custom', '09:00', '18:00'));           // 10:00 send: today's window not over yet
        $this->assertSame(['19 09:00', '19 18:00'], $this->window('custom', '09:00', '18:00', '2026-12-19 19:00'));
        $this->assertSame(['18 18:00', '19 09:00'], $this->window('custom', '18:00', '09:00'));           // overnight
    }

    public function test_period_text(): void
    {
        $r = new AlertMailRecipient();
        $this->assertSame('since previous send', $r->periodText());
        $r->report_period = 'yesterday';
        $this->assertSame('yesterday (full day)', $r->periodText());
        $r->report_period = '5d';
        $this->assertSame('last 5 days', $r->periodText());
        $r->forceFill(['report_period' => 'custom', 'report_from' => '09:00', 'report_to' => '18:00']);
        $this->assertSame('daily 09:00 to 18:00', $r->periodText());
    }
}
