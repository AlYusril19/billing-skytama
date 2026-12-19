<?php

namespace Tests\Unit;

use App\Support\RouterOsUptime;
use PHPUnit\Framework\TestCase;

/** Uptime MikroTik ditampilkan dalam hari, tanpa minggu. */
class RouterOsUptimeTest extends TestCase
{
    public function test_weeks_become_days(): void
    {
        $this->assertSame('9d3h4m5s', RouterOsUptime::days('1w2d3h4m5s'));
        $this->assertSame('21d', RouterOsUptime::days('3w'));
        $this->assertSame('14d5m', RouterOsUptime::days('2w5m'));
        $this->assertSame('15d03:04:05', RouterOsUptime::days('2w1d03:04:05'));
        $this->assertSame('52d1h', RouterOsUptime::days(' 7w3d1h '));
    }

    public function test_values_without_weeks_are_unchanged(): void
    {
        $this->assertSame('3d4h', RouterOsUptime::days('3d4h'));
        $this->assertSame('1h2m', RouterOsUptime::days('1h2m'));
        $this->assertSame('00:05:10', RouterOsUptime::days('00:05:10'));
        $this->assertNull(RouterOsUptime::days(null));
    }
}
