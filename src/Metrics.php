<?php

declare(strict_types=1);

namespace LucaCss\ServerDashboard;

/**
 * Funções puras de normalização e classificação das métricas coletadas.
 */
final class Metrics
{
    public const GIB = 1073741824;

    /** Limiares (%) usados pelos cards: [alerta, crítico]. */
    public const CPU_THRESHOLDS  = [70, 90];
    public const RAM_THRESHOLDS  = [75, 90];
    public const DISK_THRESHOLDS = [75, 90];

    /**
     * Classe CSS do card/barra: '' (normal), 'warn' ou 'danger'.
     *
     * @param array{0: int|float, 1: int|float} $thresholds [alerta, crítico]
     */
    public static function statusClass(int|float $percent, array $thresholds): string
    {
        [$warn, $danger] = $thresholds;
        if ($percent >= $danger) {
            return 'danger';
        }
        if ($percent >= $warn) {
            return 'warn';
        }
        return '';
    }

    /** Converte qualquer valor em um percentual inteiro entre 0 e 100. */
    public static function clampPercent(mixed $value): int
    {
        if (!is_numeric($value)) {
            return 0;
        }
        return (int) max(0, min(100, round((float) $value)));
    }

    public static function bytesToGb(mixed $bytes): float
    {
        return is_numeric($bytes) ? round((float) $bytes / self::GIB, 1) : 0.0;
    }

    /** Percentual de uso a partir de usado/livre (0 quando o total é 0). */
    public static function usagePercent(mixed $used, mixed $free): int
    {
        $u = is_numeric($used) ? (float) $used : 0.0;
        $f = is_numeric($free) ? (float) $free : 0.0;
        $total = $u + $f;
        return $total > 0 ? (int) round($u / $total * 100) : 0;
    }

    /** Formata segundos como "Xd Yh Zm". */
    public static function formatUptime(int $seconds): string
    {
        $seconds = max(0, $seconds);
        return sprintf(
            '%dd %dh %dm',
            intdiv($seconds, 86400),
            intdiv($seconds % 86400, 3600),
            intdiv($seconds % 3600, 60)
        );
    }

    /**
     * ConvertTo-Json devolve um objeto quando há um único item e uma lista
     * quando há vários; esta função sempre devolve uma lista.
     *
     * @return list<array<string, mixed>>
     */
    public static function normalizeList(mixed $decoded): array
    {
        if (!is_array($decoded) || $decoded === []) {
            return [];
        }
        if (array_is_list($decoded)) {
            return array_values(array_filter($decoded, 'is_array'));
        }
        return [$decoded];
    }

    /**
     * @return array{Name: string, LoadPercentage: int}
     */
    public static function parseCpu(mixed $decoded): array
    {
        $list = self::normalizeList($decoded);
        $cpu  = $list[0] ?? [];
        return [
            'Name'           => is_string($cpu['Name'] ?? null) ? trim($cpu['Name']) : 'N/A',
            'LoadPercentage' => self::clampPercent($cpu['LoadPercentage'] ?? 0),
        ];
    }

    /**
     * Entrada em KB (Win32_OperatingSystem).
     *
     * @return array{total_gb: float, free_gb: float, used_gb: float, pct: int}
     */
    public static function parseRam(mixed $decoded): array
    {
        $os    = self::normalizeList($decoded)[0] ?? [];
        $total = is_numeric($os['TotalVisibleMemorySize'] ?? null) ? (float) $os['TotalVisibleMemorySize'] / 1048576 : 0.0;
        $free  = is_numeric($os['FreePhysicalMemory'] ?? null) ? (float) $os['FreePhysicalMemory'] / 1048576 : 0.0;
        $free  = min($free, $total);

        return [
            'total_gb' => round($total, 1),
            'free_gb'  => round($free, 1),
            'used_gb'  => round($total - $free, 1),
            'pct'      => $total > 0 ? (int) round(($total - $free) / $total * 100) : 0,
        ];
    }

    /**
     * Entrada de Get-PSDrive (Used/Free em bytes). Drives sem nome ou sem
     * capacidade (ex.: unidades de CD vazias) são descartados.
     *
     * @return list<array{name: string, used_gb: float, free_gb: float, total_gb: float, pct: int}>
     */
    public static function parseDisks(mixed $decoded): array
    {
        $disks = [];
        foreach (self::normalizeList($decoded) as $d) {
            $name = is_string($d['Name'] ?? null) ? $d['Name'] : '';
            $used = is_numeric($d['Used'] ?? null) ? (float) $d['Used'] : 0.0;
            $free = is_numeric($d['Free'] ?? null) ? (float) $d['Free'] : 0.0;
            if ($name === '' || ($used + $free) <= 0) {
                continue;
            }
            $disks[] = [
                'name'     => $name,
                'used_gb'  => self::bytesToGb($used),
                'free_gb'  => self::bytesToGb($free),
                'total_gb' => self::bytesToGb($used + $free),
                'pct'      => self::usagePercent($used, $free),
            ];
        }
        return $disks;
    }

    /**
     * @param list<array{name: string}> $disks
     * @return array<string, mixed>|null
     */
    public static function findDisk(array $disks, string $name): ?array
    {
        foreach ($disks as $d) {
            if (strcasecmp($d['name'], $name) === 0) {
                return $d;
            }
        }
        return null;
    }

    /**
     * No Windows PowerShell 5.1, ConvertTo-Json serializa o enum de status
     * como número (4 = Running); no PowerShell 7 pode vir como texto.
     */
    public static function isServiceRunning(mixed $status): bool
    {
        return $status === 4 || $status === '4' || (is_string($status) && strcasecmp($status, 'Running') === 0);
    }

    /**
     * @return list<array{Name: string, DisplayName: string, running: bool}>
     */
    public static function parseServices(mixed $decoded): array
    {
        $out = [];
        foreach (self::normalizeList($decoded) as $s) {
            $out[] = [
                'Name'        => (string) ($s['Name'] ?? ''),
                'DisplayName' => (string) ($s['DisplayName'] ?? ''),
                'running'     => self::isServiceRunning($s['Status'] ?? null),
            ];
        }
        return $out;
    }
}
