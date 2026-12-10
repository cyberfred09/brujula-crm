<?php
declare(strict_types=1);

namespace App\Domain\Datos;

defined('APP_ENTRY') || exit;

/** Fila de títulos de una hoja → índice de columna por clave (común a todas las importaciones). */
final class Cabecera
{
    /**
     * Reconoce el título de la plantilla, la clave interna y los alias, sin tildes ni mayúsculas y con
     * o sin el «*» de obligatoria. Errores si faltan obligatorias o hay repetidas; aviso si sobran.
     *
     * @param array<string, array{0: string, 1: string, 2: int, 3: bool}> $columnas Columnas::de($entidad)
     * @param array<string, list<string>> $alias clave => otros títulos (ya normalizados con Texto::clave)
     * @param list<string|float|null> $titulos
     * @return array<string, int>
     */
    public static function indice(array $columnas, array $alias, array $titulos, ResultadoImportacion $r): array
    {
        $porClave = [];
        foreach ($columnas as $clave => [$titulo]) {
            foreach ([Texto::clave($titulo), Texto::clave(str_replace('_', ' ', $clave)), ...($alias[$clave] ?? [])] as $a) {
                $porClave[$a] ??= $clave;
            }
        }
        $indice = [];
        $ignoradas = [];
        foreach ($titulos as $i => $t) {
            $texto = Texto::texto($t);
            if ($texto === null) {
                continue;
            }
            $clave = $porClave[Texto::clave(rtrim($texto, ' *'))] ?? null;
            if ($clave === null) {
                $ignoradas[] = $texto;
            } elseif (isset($indice[$clave])) {
                $r->errores[] = 'La columna «' . $columnas[$clave][0] . '» aparece dos veces.';
            } else {
                $indice[$clave] = $i;
            }
        }
        $faltan = [];
        foreach ($columnas as $clave => [$titulo, , , $obligatoria]) {
            if ($obligatoria && !isset($indice[$clave])) {
                $faltan[] = '«' . $titulo . '»';
            }
        }
        if ($faltan !== []) {
            $r->errores[] = 'Faltan columnas obligatorias: ' . implode(', ', $faltan) . '. Usa la plantilla: la primera fila debe tener los títulos.';
        }
        if ($ignoradas !== []) {
            $r->avisos[] = 'Se ignoran las columnas que no reconozco: ' . implode(', ', array_map(static fn (string $c): string => '«' . $c . '»', array_slice($ignoradas, 0, 10)))
                . (count($ignoradas) > 10 ? '…' : '') . '.';
        }
        return $indice;
    }
}
