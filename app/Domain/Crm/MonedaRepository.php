<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/** Monedas de esta instalación (tabla `monedas`, ADR 0013). El EUR, moneda base, siempre está activo. */
final class MonedaRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * Monedas que se ofrecen en las oportunidades: EUR primero y el resto por nombre.
     * $incluir añade una moneda aunque esté desactivada (la de una oportunidad que se edita).
     *
     * @return array<string, array{0: string, 1: string, 2: int}> código => [nombre, símbolo, decimales]
     */
    public function activas(?string $incluir = null): array
    {
        $codigos = array_column($this->db->select('SELECT codigo FROM monedas WHERE activa = 1'), 'codigo');
        if ($incluir !== null && $incluir !== '') {
            $codigos[] = $incluir;
        }
        return self::ordenar(array_unique([Monedas::BASE, ...$codigos]));
    }

    public function esActiva(string $codigo): bool
    {
        return $codigo === Monedas::BASE
            || (int) $this->db->scalar('SELECT COUNT(*) FROM monedas WHERE codigo = ? AND activa = 1', [$codigo]) > 0;
    }

    /** @return list<string> todas las de la instalación (activas o no): las que necesitan tipo de cambio */
    public function codigos(): array
    {
        return array_values(array_unique([Monedas::BASE, ...array_column($this->db->select('SELECT codigo FROM monedas'), 'codigo')]));
    }

    /** @return list<array{codigo: string, nombre: string, simbolo: string, decimales: int, activa: bool, oportunidades: int}> */
    public function listar(): array
    {
        $filas = $this->db->select(
            'SELECT m.codigo, m.activa, (SELECT COUNT(*) FROM oportunidades o WHERE o.moneda = m.codigo) AS oportunidades
               FROM monedas m'
        );
        $porCodigo = array_column($filas, null, 'codigo');
        $out = [];
        foreach (self::ordenar(array_keys($porCodigo)) as $codigo => [$nombre, $simbolo, $dec]) {
            $f = $porCodigo[$codigo];
            $out[] = ['codigo' => $codigo, 'nombre' => $nombre, 'simbolo' => $simbolo, 'decimales' => $dec,
                'activa' => (int) $f['activa'] === 1 || $codigo === Monedas::BASE, 'oportunidades' => (int) $f['oportunidades']];
        }
        return $out;
    }

    /** @return array<string, string> monedas de la lista mundial que aún no están (código => nombre) */
    public function disponibles(): array
    {
        $faltan = array_diff_key(MonedasDelMundo::LISTA, array_flip($this->codigos()));
        $out = array_map(static fn (array $m): string => $m[0], $faltan);
        uasort($out, self::comparar(...));
        return $out;
    }

    /** Añade una moneda de la lista mundial (o la reactiva). */
    public function anadir(string $codigo): bool
    {
        if (!isset(MonedasDelMundo::LISTA[$codigo])) {
            return false;
        }
        if ($this->db->selectOne('SELECT codigo FROM monedas WHERE codigo = ?', [$codigo]) === null) {
            $this->db->insert('monedas', ['codigo' => $codigo, 'activa' => 1]);
        } else {
            $this->db->execute('UPDATE monedas SET activa = 1 WHERE codigo = ?', [$codigo]);
        }
        return true;
    }

    /** Añade las monedas de la lista mundial que falten (no reactiva las desactivadas). @return int añadidas */
    public function cargarDelMundo(): int
    {
        return (int) $this->db->transaction(function (Connection $db): int {
            $existentes = array_flip(array_column($db->select('SELECT codigo FROM monedas'), 'codigo'));
            $nuevas = 0;
            foreach (array_keys(MonedasDelMundo::LISTA) as $codigo) {
                if (!isset($existentes[$codigo])) {
                    $db->insert('monedas', ['codigo' => $codigo, 'activa' => 1]);
                    $nuevas++;
                }
            }
            return $nuevas;
        });
    }

    /** Activa o desactiva (no se borra: las oportunidades existentes la siguen usando). El EUR no. */
    public function cambiarEstado(string $codigo, bool $activa): bool
    {
        if ($codigo === Monedas::BASE) {
            return false;
        }
        if ($this->db->selectOne('SELECT codigo FROM monedas WHERE codigo = ?', [$codigo]) === null) {
            return false;
        }
        $this->db->execute('UPDATE monedas SET activa = ? WHERE codigo = ?', [$activa ? 1 : 0, $codigo]);
        return true;
    }

    /**
     * @param iterable<string> $codigos
     * @return array<string, array{0: string, 1: string, 2: int}>
     */
    private static function ordenar(iterable $codigos): array
    {
        $out = [];
        foreach ($codigos as $c) {
            $out[$c] = Monedas::info($c);
        }
        uksort($out, static fn (string $a, string $b): int => ($b === Monedas::BASE) <=> ($a === Monedas::BASE) ?: self::comparar($out[$a][0], $out[$b][0]));
        return $out;
    }

    /** Orden alfabético en español (tildes incluidas), con o sin la extensión intl. */
    private static function comparar(string $a, string $b): int
    {
        static $collator = false;
        if ($collator === false) {
            $collator = class_exists(\Collator::class) ? new \Collator('es_ES') : null;
        }
        if ($collator !== null) {
            return (int) $collator->compare($a, $b);
        }
        $plano = static fn (string $s): string => strtolower(strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'nz', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'nz']));
        return $plano($a) <=> $plano($b);
    }
}
