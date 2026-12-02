<?php

declare(strict_types=1);

namespace LucaCss\ServerDashboard;

use Closure;

/**
 * Coleta as métricas do host Windows via PowerShell/CIM.
 *
 * O executor é injetável para que a montagem do resultado possa ser testada
 * sem PowerShell.
 */
final class Collector
{
    public const SCRIPT_CPU      = 'Get-CimInstance Win32_Processor | Select-Object Name,LoadPercentage,NumberOfCores,NumberOfLogicalProcessors | ConvertTo-Json';
    public const SCRIPT_RAM      = 'Get-CimInstance Win32_OperatingSystem | Select-Object TotalVisibleMemorySize,FreePhysicalMemory | ConvertTo-Json';
    public const SCRIPT_DISKS    = 'Get-PSDrive -PSProvider FileSystem | Select-Object Name,Used,Free | ConvertTo-Json';
    public const SCRIPT_BOOT     = '(Get-CimInstance Win32_OperatingSystem).LastBootUpTime.ToString("yyyy-MM-dd HH:mm:ss")';
    public const SCRIPT_SERVICES = 'Get-Service | Where-Object {$_.StartType -ne "Disabled"} | Select-Object Name,DisplayName,Status | Sort-Object Status,Name | Select-Object -First 20 | ConvertTo-Json';
    public const SCRIPT_HOSTNAME = '$env:COMPUTERNAME';

    /** @var Closure(string): string */
    private Closure $runner;

    /** @var Closure(): int */
    private Closure $clock;

    /**
     * @param (callable(string): string)|null $runner executa um script e devolve o stdout
     * @param (callable(): int)|null          $clock  timestamp atual (para testes)
     */
    public function __construct(?callable $runner = null, ?callable $clock = null)
    {
        $this->runner = Closure::fromCallable($runner ?? [PowerShell::class, 'run']);
        $this->clock  = Closure::fromCallable($clock ?? 'time');
    }

    private function json(string $script): mixed
    {
        return json_decode(trim(($this->runner)($script)), true);
    }

    /**
     * @return array{
     *   cpu: array{Name: string, LoadPercentage: int},
     *   ram: array{total_gb: float, free_gb: float, used_gb: float, pct: int},
     *   disks: list<array{name: string, used_gb: float, free_gb: float, total_gb: float, pct: int}>,
     *   uptime: string,
     *   services: list<array{Name: string, DisplayName: string, running: bool}>,
     *   hostname: string,
     *   generated: string
     * }
     */
    public function collect(): array
    {
        $now = ($this->clock)();

        $boot   = strtotime(trim(($this->runner)(self::SCRIPT_BOOT)));
        $uptime = ($boot !== false && $boot <= $now) ? Metrics::formatUptime($now - $boot) : 'N/A';

        $hostname = trim(($this->runner)(self::SCRIPT_HOSTNAME));

        return [
            'cpu'       => Metrics::parseCpu($this->json(self::SCRIPT_CPU)),
            'ram'       => Metrics::parseRam($this->json(self::SCRIPT_RAM)),
            'disks'     => Metrics::parseDisks($this->json(self::SCRIPT_DISKS)),
            'uptime'    => $uptime,
            'services'  => Metrics::parseServices($this->json(self::SCRIPT_SERVICES)),
            'hostname'  => $hostname !== '' ? $hostname : (gethostname() ?: 'N/A'),
            'generated' => date('d/m/Y H:i:s', $now),
        ];
    }
}
