<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

final class PaisRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> países activos con su uso */
    public function listar(string $buscar = ''): array
    {
        $where = ['p.activo = 1'];
        $params = [];
        if ($buscar !== '') {
            $where[] = '(p.nombre LIKE ? OR p.codigo LIKE ?)';
            $like = '%' . $buscar . '%';
            array_push($params, $like, $like);
        }
        return $this->db->select(
            'SELECT p.*,
                (SELECT COUNT(*) FROM clientes c WHERE c.pais_id = p.id) AS total_clientes,
                (SELECT COUNT(*) FROM proveedores v WHERE v.pais_id = p.id) AS total_proveedores,
                (SELECT COUNT(*) FROM oportunidades o WHERE o.pais_id = p.id) AS total_ops
               FROM paises p WHERE ' . implode(' AND ', $where) . ' ORDER BY p.nombre ASC',
            $params
        );
    }

    /** @return list<array<string, mixed>> para selects */
    public function activos(): array
    {
        return $this->db->select('SELECT id, nombre, codigo FROM paises WHERE activo = 1 ORDER BY nombre');
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM paises WHERE id = ?', [$id]);
    }

    public function crear(string $nombre, string $codigo): int
    {
        return (int) $this->db->insert('paises', ['nombre' => $nombre, 'codigo' => $codigo, 'activo' => 1]);
    }

    public function actualizar(int $id, string $nombre, string $codigo): void
    {
        $this->db->execute('UPDATE paises SET nombre = ?, codigo = ? WHERE id = ?', [$nombre, $codigo, $id]);
    }

    public function enUso(int $id): bool
    {
        return (int) $this->db->scalar(
            'SELECT (SELECT COUNT(*) FROM clientes WHERE pais_id = ?)
                  + (SELECT COUNT(*) FROM proveedores WHERE pais_id = ?)
                  + (SELECT COUNT(*) FROM oportunidades WHERE pais_id = ?)',
            [$id, $id, $id]
        ) > 0;
    }

    /**
     * Añade los países de ISO 3166-1 que falten (por código, sin tocar los existentes ni los dados de
     * baja). Idempotente. @return int países añadidos
     */
    public function cargarDelMundo(): int
    {
        return (int) $this->db->transaction(function (Connection $db): int {
            $existentes = array_flip(array_map('strtoupper', array_column($db->select('SELECT codigo FROM paises'), 'codigo')));
            $nuevos = 0;
            foreach (PaisesDelMundo::LISTA as $codigo => $nombre) {
                if (!isset($existentes[$codigo])) {
                    $db->insert('paises', ['nombre' => $nombre, 'codigo' => $codigo, 'activo' => 1]);
                    $nuevos++;
                }
            }
            return $nuevos;
        });
    }

    /** Cuántos códigos de ISO 3166-1 hay ya en la tabla (activos o no). */
    public function codigosDelMundo(): int
    {
        $codigos = array_map('strtoupper', array_column($this->db->select('SELECT codigo FROM paises'), 'codigo'));
        return count(array_intersect_key(PaisesDelMundo::LISTA, array_flip($codigos)));
    }

    /** Baja lógica (se conserva por integridad histórica). */
    public function desactivar(int $id): void
    {
        $this->db->execute('UPDATE paises SET activo = 0 WHERE id = ?', [$id]);
    }
}
