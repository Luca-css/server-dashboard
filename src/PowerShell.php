<?php

declare(strict_types=1);

namespace LucaCss\ServerDashboard;

/**
 * Execução de scripts PowerShell fixos.
 *
 * O script é enviado via -EncodedCommand (Base64 de UTF-16LE), então aspas,
 * pipes e `$_` nunca são interpretados pelo shell intermediário (cmd.exe).
 */
final class PowerShell
{
    public static function encode(string $script): string
    {
        $utf16 = function_exists('mb_convert_encoding')
            ? mb_convert_encoding($script, 'UTF-16LE', 'UTF-8')
            : iconv('UTF-8', 'UTF-16LE', $script);

        return base64_encode((string) $utf16);
    }

    public static function commandLine(string $script): string
    {
        // Desliga barras de progresso, que poluiriam o stderr/log do servidor.
        $script = '$ProgressPreference = \'SilentlyContinue\'; ' . $script;

        return 'powershell -NoProfile -NonInteractive -ExecutionPolicy Bypass -EncodedCommand ' . self::encode($script);
    }

    /** Executa o script e devolve a saída padrão (string vazia em caso de falha). */
    public static function run(string $script): string
    {
        $out = shell_exec(self::commandLine($script));
        return is_string($out) ? $out : '';
    }
}
