<?php

declare(strict_types=1);

namespace LucaCss\ServerDashboard\Tests;

use LucaCss\ServerDashboard\Collector;
use LucaCss\ServerDashboard\PowerShell;
use PHPUnit\Framework\TestCase;

final class CollectorTest extends TestCase
{
    public function testCollectAssemblesMetricsFromPowerShellOutput(): void
    {
        $now = (int) strtotime('2026-01-10 12:30:00');
        $outputs = [
            Collector::SCRIPT_CPU      => '{"Name":"Intel Xeon","LoadPercentage":95}',
            Collector::SCRIPT_RAM      => '{"TotalVisibleMemorySize":8388608,"FreePhysicalMemory":2097152}',
            Collector::SCRIPT_DISKS    => '[{"Name":"C","Used":53687091200,"Free":53687091200},{"Name":"E","Used":null,"Free":null}]',
            Collector::SCRIPT_BOOT     => "2026-01-08 10:00:00\r\n",
            Collector::SCRIPT_SERVICES => '[{"Name":"EventLog","DisplayName":"Log de Eventos","Status":4},{"Name":"Fax","DisplayName":"Fax","Status":1}]',
            Collector::SCRIPT_HOSTNAME => "SRV-01\r\n",
        ];
        $runner = static fn (string $script): string => $outputs[$script] ?? '';

        $m = (new Collector($runner, static fn (): int => $now))->collect();

        self::assertSame(95, $m['cpu']['LoadPercentage']);
        self::assertSame(75, $m['ram']['pct']);
        self::assertCount(1, $m['disks']);
        self::assertSame(50, $m['disks'][0]['pct']);
        self::assertSame('2d 2h 30m', $m['uptime']);
        self::assertTrue($m['services'][0]['running']);
        self::assertFalse($m['services'][1]['running']);
        self::assertSame('SRV-01', $m['hostname']);
        self::assertSame(date('d/m/Y H:i:s', $now), $m['generated']);
    }

    public function testCollectDegradesGracefullyWhenPowerShellFails(): void
    {
        $m = (new Collector(static fn (string $s): string => ''))->collect();

        self::assertSame(['Name' => 'N/A', 'LoadPercentage' => 0], $m['cpu']);
        self::assertSame(0, $m['ram']['pct']);
        self::assertSame([], $m['disks']);
        self::assertSame([], $m['services']);
        self::assertSame('N/A', $m['uptime']);
        self::assertNotSame('', $m['hostname']);
    }

    public function testEncodedCommandIsUtf16LeBase64WithoutShellMetacharacters(): void
    {
        $script = 'Get-Service | Where-Object {$_.StartType -ne "Disabled"}';
        $encoded = PowerShell::encode($script);

        self::assertMatchesRegularExpression('/^[A-Za-z0-9+\/=]+$/', $encoded);
        self::assertSame($script, mb_convert_encoding(base64_decode($encoded), 'UTF-8', 'UTF-16LE'));

        $cmd = PowerShell::commandLine($script);
        self::assertStringStartsWith('powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -EncodedCommand ', $cmd);
        self::assertStringNotContainsString('|', $cmd);
        self::assertStringNotContainsString('"', $cmd);
    }
}
