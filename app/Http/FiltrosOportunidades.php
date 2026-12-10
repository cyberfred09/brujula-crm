<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\Http\Request;

defined('APP_ENTRY') || exit;

/** Filtros de la lista de oportunidades desde la URL: los comparten la lista y la exportación a Excel. */
final class FiltrosOportunidades
{
    /** @return array{cliente: ?int, comercial: ?int, status: ?int, proceso: ?int, desde: ?string, hasta: ?string, buscar: string} */
    public static function desde(Request $request): array
    {
        $q = static fn (string $k): string => mb_substr(trim((string) $request->query($k, '')), 0, 100);
        $int = static fn (string $k): ?int => ctype_digit($q($k)) && (int) $q($k) > 0 ? (int) $q($k) : null;
        $mes = static fn (string $k): ?string => preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $q($k)) ? $q($k) : null;

        $mesIni = $mes('mes_ini');
        $mesFin = $mes('mes_fin');
        return [
            'cliente' => $int('cliente'), 'comercial' => $int('comercial'), 'status' => $int('status'), 'proceso' => $int('proceso'),
            'desde' => $mesIni !== null ? $mesIni . '-01' : null,
            'hasta' => $mesFin !== null ? (new \DateTimeImmutable($mesFin . '-01'))->format('Y-m-t') : null,
            'buscar' => $q('buscar'),
        ];
    }
}
