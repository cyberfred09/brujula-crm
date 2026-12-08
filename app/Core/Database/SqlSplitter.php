<?php
declare(strict_types=1);

namespace App\Core\Database;

defined('APP_ENTRY') || exit;

/**
 * Divide un script SQL en sentencias individuales.
 *
 * Necesario en MySQL/MariaDB, donde el driver no admite multi-sentencias
 * (PDO::MYSQL_ATTR_MULTI_STATEMENTS = false, a propósito).
 *
 * - Respeta cadenas ('...', "..."), identificadores (`...`) y comentarios (--, #, /* *\/).
 * - Entiende la directiva de cliente `DELIMITER xx` (triggers y procedimientos).
 * - Descarta comentarios y sentencias vacías, salvo el marcador `-- brujula:opcional`, que marca la
 *   sentencia siguiente como opcional (se omite si el servidor no la permite por privilegios).
 */
final class SqlSplitter
{
    public const OPCIONAL = '-- brujula:opcional';

    /** @return list<string> */
    public static function split(string $sql): array
    {
        return array_column(self::splitMarcado($sql), 0);
    }

    /** @return list<array{0: string, 1: bool}> [sentencia, opcional] */
    public static function splitMarcado(string $sql): array
    {
        $sql = str_replace("\r\n", "\n", $sql);
        $statements = [];
        $delimiter = ';';
        $buffer = '';
        $length = strlen($sql);
        $i = 0;
        $atLineStart = true;
        $opcional = false;

        while ($i < $length) {
            // Directiva DELIMITER al principio de línea (solo fuera de cadenas).
            if ($atLineStart && preg_match('/\G[ \t]*DELIMITER[ \t]+(\S+)[ \t]*(?:\n|$)/Ai', $sql, $m, 0, $i)) {
                self::push($statements, $buffer, $opcional);
                $buffer = '';
                $delimiter = $m[1];
                $i += strlen($m[0]);
                continue;
            }

            $char = $sql[$i];
            $next = $sql[$i + 1] ?? '';

            // Comentarios
            if (($char === '-' && $next === '-' && in_array($sql[$i + 2] ?? ' ', [' ', "\t", "\n"], true)) || $char === '#') {
                $end = strpos($sql, "\n", $i);
                if (trim(substr($sql, $i, ($end === false ? $length : $end) - $i)) === self::OPCIONAL && trim($buffer) === '') {
                    $opcional = true;
                }
                $i = $end === false ? $length : $end;
                continue;
            }
            if ($char === '/' && $next === '*') {
                // Los comentarios condicionales /*!40101 ... */ también se ignoran: son ajustes de sesión de volcados.
                $end = strpos($sql, '*/', $i + 2);
                $i = $end === false ? $length : $end + 2;
                continue;
            }

            // Cadenas e identificadores
            if ($char === "'" || $char === '"' || $char === '`') {
                $j = $i + 1;
                while ($j < $length) {
                    if ($sql[$j] === '\\' && $char !== '`') {
                        $j += 2;
                        continue;
                    }
                    if ($sql[$j] === $char) {
                        if (($sql[$j + 1] ?? '') === $char) { // comilla duplicada
                            $j += 2;
                            continue;
                        }
                        break;
                    }
                    $j++;
                }
                $buffer .= substr($sql, $i, $j + 1 - $i);
                $i = $j + 1;
                $atLineStart = false;
                continue;
            }

            // Fin de sentencia
            if (substr_compare($sql, $delimiter, $i, strlen($delimiter)) === 0) {
                self::push($statements, $buffer, $opcional);
                $buffer = '';
                $i += strlen($delimiter);
                $atLineStart = false;
                continue;
            }

            $buffer .= $char;
            $atLineStart = $char === "\n" || ($atLineStart && ($char === ' ' || $char === "\t"));
            $i++;
        }
        self::push($statements, $buffer, $opcional);
        return $statements;
    }

    /** @param list<array{0: string, 1: bool}> $statements */
    private static function push(array &$statements, string $buffer, bool &$opcional): void
    {
        $buffer = trim($buffer);
        if ($buffer !== '') {
            $statements[] = [$buffer, $opcional];
            $opcional = false;
        }
    }
}
