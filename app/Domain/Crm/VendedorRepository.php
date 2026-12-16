<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/** Equipo comercial (tabla vendedores). */
final class VendedorRepository
{
    public const CAMPOS = ['nombre', 'apellidos', 'email', 'departamento_id', 'pais_id'];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listar(string $buscar = '', string $departamento = ''): array
    {
        $where = ['v.activo = 1'];
        $params = [];
        if ($buscar !== '') {
            $where[] = "(CONCAT(v.nombre, ' ', COALESCE(v.apellidos, '')) LIKE ? OR v.email LIKE ?)";
            array_push($params, '%' . $buscar . '%', '%' . $buscar . '%');
        }
        if ($departamento !== '') {
            $where[] = 'v.departamento_id = ?';
            $params[] = $departamento;
        }
        return $this->db->select(
            'SELECT v.*, d.nombre AS dep_nombre, p.nombre AS pais_nombre,
                (SELECT COUNT(*) FROM oportunidades o WHERE o.quien_oferta_id = v.id) AS ops_ofertadas,
                (SELECT COUNT(*) FROM oportunidades o WHERE o.comercial_id = v.id) AS ops_comercial,
                (SELECT SUM(monto_aprobado) FROM oportunidades o WHERE o.comercial_id = v.id) AS total_aprobado
               FROM vendedores v
               LEFT JOIN departamentos d ON v.departamento_id = d.id
               LEFT JOIN paises p ON v.pais_id = p.id
              WHERE ' . implode(' AND ', $where) . ' ORDER BY v.nombre ASC',
            $params
        );
    }

    /** @return list<array<string, mixed>> para selects */
    public function activos(): array
    {
        return $this->db->select("SELECT v.id, CONCAT(v.nombre, ' ', COALESCE(v.apellidos, '')) AS nombre_completo, v.nombre, v.apellidos,
                                         p.nombre AS pais_nombre
                                    FROM vendedores v LEFT JOIN paises p ON p.id = v.pais_id
                                   WHERE v.activo = 1 ORDER BY v.nombre");
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM vendedores WHERE id = ?', [$id]);
    }

    /** @param array<string, mixed> $data */
    public function crear(array $data): int
    {
        return (int) $this->db->insert('vendedores', array_intersect_key($data, array_flip(self::CAMPOS)) + ['activo' => 1]);
    }

    /** @param array<string, mixed> $data */
    public function actualizar(int $id, array $data): void
    {
        $data = array_intersect_key($data, array_flip(self::CAMPOS));
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($data)));
        $this->db->transaction(function (Connection $db) use ($sets, $data, $id): void {
            $db->execute("UPDATE vendedores SET {$sets} WHERE id = ?", [...array_values($data), $id]);
            // El país de la oportunidad es el de su comercial: sus oportunidades lo siguen.
            PaisDelComercial::deComercial($db, $id);
        });
    }

    public function enUso(int $id): bool
    {
        return (int) $this->db->scalar(
            'SELECT (SELECT COUNT(*) FROM oportunidades WHERE quien_oferta_id = ? OR comercial_id = ?)
                  + (SELECT COUNT(*) FROM usuarios WHERE vendedor_id = ?)',
            [$id, $id, $id]
        ) > 0;
    }

    public function desactivar(int $id): void
    {
        $this->db->execute('UPDATE vendedores SET activo = 0 WHERE id = ?', [$id]);
    }

    public function eliminar(int $id): void
    {
        $this->db->execute('DELETE FROM vendedores WHERE id = ?', [$id]);
    }
}
