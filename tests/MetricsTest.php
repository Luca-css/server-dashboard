<?php

declare(strict_types=1);

namespace LucaCss\ServerDashboard\Tests;

use LucaCss\ServerDashboard\Metrics;
use PHPUnit\Framework\TestCase;

final class MetricsTest extends TestCase
{
    public function testStatusClassThresholds(): void
    {
        self::assertSame('', Metrics::statusClass(69, Metrics::CPU_THRESHOLDS));
        self::assertSame('warn', Metrics::statusClass(70, Metrics::CPU_THRESHOLDS));
        self::assertSame('danger', Metrics::statusClass(90, Metrics::CPU_THRESHOLDS));

        self::assertSame('', Metrics::statusClass(74.9, Metrics::RAM_THRESHOLDS));
        self::assertSame('warn', Metrics::statusClass(75, Metrics::RAM_THRESHOLDS));
        self::assertSame('danger', Metrics::statusClass(100, Metrics::DISK_THRESHOLDS));
    }

    public function testClampPercent(): void
    {
        self::assertSame(0, Metrics::clampPercent(null));
        self::assertSame(0, Metrics::clampPercent('abc'));
        self::assertSame(0, Metrics::clampPercent(-5));
        self::assertSame(42, Metrics::clampPercent('41.6'));
        self::assertSame(100, Metrics::clampPercent(250));
    }

    public function testFormatUptime(): void
    {
        self::assertSame('0d 0h 0m', Metrics::formatUptime(0));
        self::assertSame('1d 2h 3m', Metrics::formatUptime(86400 + 2 * 3600 + 3 * 60 + 59));
        self::assertSame('0d 0h 0m', Metrics::formatUptime(-10));
    }

    public function testNormalizeListHandlesSingleObjectAndList(): void
    {
        self::assertSame([], Metrics::normalizeList(null));
        self::assertSame([], Metrics::normalizeList('texto'));
        self::assertSame([['Name' => 'C']], Metrics::normalizeList(['Name' => 'C']));
        self::assertSame([['Name' => 'C'], ['Name' => 'D']], Metrics::normalizeList([['Name' => 'C'], ['Name' => 'D']]));
    }

    public function testParseCpu(): void
    {
        $cpu = Metrics::parseCpu([['Name' => ' Intel Xeon ', 'LoadPercentage' => 37], ['Name' => 'CPU1', 'LoadPercentage' => 99]]);
        self::assertSame(['Name' => 'Intel Xeon', 'LoadPercentage' => 37], $cpu);

        self::assertSame(['Name' => 'N/A', 'LoadPercentage' => 0], Metrics::parseCpu(null));
    }

    public function testParseRamConvertsKilobytesToGigabytes(): void
    {
        // 16 GiB total, 4 GiB livres (valores em KB, como no WMI)
        $ram = Metrics::parseRam(['TotalVisibleMemorySize' => 16777216, 'FreePhysicalMemory' => 4194304]);

        self::assertSame(['total_gb' => 16.0, 'free_gb' => 4.0, 'used_gb' => 12.0, 'pct' => 75], $ram);
        self::assertSame(0, Metrics::parseRam(null)['pct']);
    }

    public function testParseDisksSkipsEmptyDrivesAndComputesUsage(): void
    {
        $gib = Metrics::GIB;
        $disks = Metrics::parseDisks([
            ['Name' => 'C', 'Used' => 100 * $gib, 'Free' => 300 * $gib],
            ['Name' => 'D', 'Used' => null, 'Free' => null],   // unidade de CD vazia
            ['Name' => '', 'Used' => 1, 'Free' => 1],
        ]);

        self::assertCount(1, $disks);
        self::assertSame(['name' => 'C', 'used_gb' => 100.0, 'free_gb' => 300.0, 'total_gb' => 400.0, 'pct' => 25], $disks[0]);
        self::assertSame($disks[0], Metrics::findDisk($disks, 'c'));
        self::assertNull(Metrics::findDisk($disks, 'Z'));
    }

    public function testServiceStatusAcceptsNumericEnumAndText(): void
    {
        self::assertTrue(Metrics::isServiceRunning(4));
        self::assertTrue(Metrics::isServiceRunning('Running'));
        self::assertFalse(Metrics::isServiceRunning(1));
        self::assertFalse(Metrics::isServiceRunning('Stopped'));
        self::assertFalse(Metrics::isServiceRunning(null));

        $svcs = Metrics::parseServices(['Name' => 'Spooler', 'DisplayName' => 'Spooler de Impressão', 'Status' => 4]);
        self::assertSame([['Name' => 'Spooler', 'DisplayName' => 'Spooler de Impressão', 'running' => true]], $svcs);
    }
}
