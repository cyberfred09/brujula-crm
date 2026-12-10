<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Base común de clientes y proveedores: entidades con país, varios contactos (tabla pivote
 * con uno principal) y oportunidades asociadas. Las subclases solo fijan tablas y campos
 * (constantes de confianza: nunca vienen del usuario).
 */
abstract class DirectorioRepository
{
    /** Tabla principal, tabla pivote y columna FK en la pivote y en oportunidades. */
    protected const TABLE = '';
    protected const PIVOT = '';
    protected const FK = '';
    /** @var list<string> columnas editables */
    public const CAMPOS = [];
    /** @var list<string> columnas en las que busca el filtro de texto */
    protected const BUSQUEDA = [];
    /** Columna de contactos que marca el tipo (es_cliente / es_proveedor). */
    protected const TIPO_CONTACTO = '';

    public function __construct(protected readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listar(string $buscar = '', ?int $pais = null): array
    {
        $where = ['t.activo = 1'];
        $params = [];
        if ($buscar !== '') {
            $where[] = '(' . implode(' OR ', array_map(static fn (string $c): string => "t.{$c} LIKE ?", static::BUSQUEDA)) . ')';
            foreach (static::BUSQUEDA as $_) {
                $params[] = '%' . $buscar . '%';
            }
        }
        if ($pais !== null) {
            $where[] = 't.pais_id = ?';
            $params[] = $pais;
        }
        return $this->db->select(
            'SELECT t.*, pa.nombre AS pais_nombre,
                (SELECT COUNT(*) FROM oportunidades o WHERE o.' . static::FK . ' = t.id) AS total_ops
               FROM ' . static::TABLE . ' t
               LEFT JOIN paises pa ON t.pais_id = pa.id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY t.nombre ASC',
            $params
        );
    }

    /**
     * Contactos de cada entidad (principal primero).
     *
     * @param list<int> $ids
     * @return array<int, list<array<string, mixed>>> id de la entidad => contactos
     */
    public function contactosPor(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->db->select(
            'SELECT pv.' . static::FK . ' AS entidad_id, pv.es_principal, ct.id, ct.nombre, ct.email, ct.telefono
               FROM ' . static::PIVOT . ' pv JOIN contactos ct ON pv.contacto_id = ct.id
              WHERE pv.' . static::FK . " IN ({$marks})
              ORDER BY pv.es_principal DESC, ct.nombre ASC",
            array_map('intval', $ids)
        );
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['entidad_id']][] = $r;
        }
        return $out;
    }

    /** @return list<array<string, mixed>> contactos que se pueden asignar */
    public function contactosSeleccionables(): array
    {
        return $this->db->select('SELECT id, nombre, email, telefono FROM contactos WHERE ' . static::TIPO_CONTACTO . ' = 1 ORDER BY nombre');
    }

    /** @return list<array<string, mixed>> para selects */
    public function activos(): array
    {
        return $this->db->select('SELECT id, nombre FROM ' . static::TABLE . ' WHERE activo = 1 ORDER BY nombre');
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM ' . static::TABLE . ' WHERE id = ?', [$id]);
    }

    /** @return list<int> */
    public function contactoIds(int $id): array
    {
        return array_map('intval', array_column(
            $this->db->select('SELECT contacto_id FROM ' . static::PIVOT . ' WHERE ' . static::FK . ' = ? ORDER BY contacto_id', [$id]),
            'contacto_id'
        ));
    }

    /**
     * Crea o actualiza la entidad y sincroniza sus contactos en una transacción.
     *
     * @param array<string, mixed> $data
     * @param list<int> $contactos
     */
    public function guardar(?int $id, array $data, array $contactos, ?int $principal): int
    {
        $data = array_intersect_key($data, array_flip(static::CAMPOS));
        $contactos = $this->contactosValidos($contactos);
        if ($principal === null || !in_array($principal, $contactos, true)) {
            $principal = $contactos[0] ?? null;
        }
        $data['contacto_id'] = $principal; // columna heredada: contacto principal

        return $this->db->transaction(function (Connection $db) use ($id, $data, $contactos, $principal): int {
            if ($id !== null) {
                $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($data)));
                $db->execute('UPDATE ' . static::TABLE . " SET {$sets} WHERE id = ?", [...array_values($data), $id]);
            } else {
                $id = (int) $db->insert(static::TABLE, $data + ['activo' => 1]);
            }
            $db->execute('DELETE FROM ' . static::PIVOT . ' WHERE ' . static::FK . ' = ?', [$id]);
            foreach ($contactos as $cid) {
                $db->execute(
                    'INSERT INTO ' . static::PIVOT . ' (' . static::FK . ', contacto_id, es_principal) VALUES (?, ?, ?)',
                    [$id, $cid, $cid === $principal ? 1 : 0]
                );
            }
            return $id;
        });
    }

    /** Otra entidad activa con el mismo NIF (normalizado). */
    public function idPorNif(string $nif, ?int $excepto = null): ?int
    {
        $id = $this->db->scalar('SELECT id FROM ' . static::TABLE . ' WHERE nif = ? AND activo = 1 AND id <> ? LIMIT 1', [$nif, $excepto ?? 0]);
        return $id === null || $id === false ? null : (int) $id;
    }

    public function tieneOportunidades(int $id): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM oportunidades WHERE ' . static::FK . ' = ?', [$id]) > 0;
    }

    public function desactivar(int $id): void
    {
        $this->db->execute('UPDATE ' . static::TABLE . ' SET activo = 0 WHERE id = ?', [$id]);
    }

    /** Borrado físico (la pivote se borra en cascada). */
    public function eliminar(int $id): void
    {
        $this->db->execute('DELETE FROM ' . static::TABLE . ' WHERE id = ?', [$id]);
    }

    /**
     * Solo contactos existentes, sin duplicados, en el orden recibido.
     *
     * @param list<int> $ids
     * @return list<int>
     */
    private function contactosValidos(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)));
        if ($ids === []) {
            return [];
        }
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $existentes = array_map('intval', array_column($this->db->select("SELECT id FROM contactos WHERE id IN ({$marks})", $ids), 'id'));
        return array_values(array_filter($ids, static fn (int $i): bool => in_array($i, $existentes, true)));
    }
}
