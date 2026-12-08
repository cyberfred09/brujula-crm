<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/** Departamentos: la clave es un código corto (EVE, SW...). */
final class DepartamentoRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listar(string $buscar = ''): array
    {
        $where = '1=1';
        $params = [];
        if ($buscar !== '') {
            $where = '(dep.id LIKE ? OR dep.nombre LIKE ?)';
            $params = ['%' . $buscar . '%', '%' . $buscar . '%'];
        }
        return $this->db->select(
            "SELECT dep.id, dep.nombre,
                (SELECT COUNT(*) FROM vendedores v WHERE v.departamento_id = dep.id) AS total_vendedores,
                (SELECT COUNT(*) FROM oportunidades o WHERE o.departamento_id = dep.id) AS total_ops
               FROM departamentos dep WHERE {$where} ORDER BY dep.nombre ASC",
            $params
        );
    }

    /** @return list<array<string, mixed>> */
    public function todos(): array
    {
        return $this->db->select('SELECT id, nombre FROM departamentos ORDER BY nombre');
    }

    public function find(string $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM departamentos WHERE id = ?', [$id]);
    }

    public function crear(string $id, string $nombre): void
    {
        $this->db->execute('INSERT INTO departamentos (id, nombre) VALUES (?, ?)', [$id, $nombre]);
    }

    public function renombrar(string $id, string $nombre): void
    {
        $this->db->execute('UPDATE departamentos SET nombre = ? WHERE id = ?', [$nombre, $id]);
    }

    public function enUso(string $id): bool
    {
        return (int) $this->db->scalar(
            'SELECT (SELECT COUNT(*) FROM vendedores WHERE departamento_id = ?)
                  + (SELECT COUNT(*) FROM oportunidades WHERE departamento_id = ?)',
            [$id, $id]
        ) > 0;
    }

    public function eliminar(string $id): void
    {
        $this->db->execute('DELETE FROM departamentos WHERE id = ?', [$id]);
    }
}
