<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

final class ContactoRepository
{
    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listar(string $buscar = '', string $tipo = ''): array
    {
        $where = ['1=1'];
        $params = [];
        if ($buscar !== '') {
            $where[] = '(c.nombre LIKE ? OR c.email LIKE ? OR c.telefono LIKE ?)';
            $like = '%' . $buscar . '%';
            array_push($params, $like, $like, $like);
        }
        if ($tipo === 'cliente') {
            $where[] = 'c.es_cliente = 1';
        } elseif ($tipo === 'proveedor') {
            $where[] = 'c.es_proveedor = 1';
        }
        return $this->db->select(
            'SELECT c.*,
                (SELECT COUNT(*) FROM clientes cl WHERE cl.contacto_id = c.id) AS en_clientes,
                (SELECT COUNT(*) FROM proveedores pv WHERE pv.contacto_id = c.id) AS en_proveedores
               FROM contactos c WHERE ' . implode(' AND ', $where) . ' ORDER BY c.nombre ASC',
            $params
        );
    }

    /** @return list<array<string, mixed>> para los selectores de contactos */
    public function todos(): array
    {
        return $this->db->select('SELECT id, nombre, email, telefono, es_cliente, es_proveedor FROM contactos ORDER BY nombre');
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM contactos WHERE id = ?', [$id]);
    }

    /** @param array<string, mixed> $data */
    public function crear(array $data): int
    {
        return (int) $this->db->insert('contactos', $data);
    }

    /** @param array<string, mixed> $data */
    public function actualizar(int $id, array $data): void
    {
        $this->db->execute(
            'UPDATE contactos SET nombre = ?, email = ?, telefono = ?, es_cliente = ?, es_proveedor = ? WHERE id = ?',
            [$data['nombre'], $data['email'], $data['telefono'], $data['es_cliente'], $data['es_proveedor'], $id]
        );
    }

    public function enUso(int $id): bool
    {
        return (int) $this->db->scalar(
            'SELECT (SELECT COUNT(*) FROM clientes WHERE contacto_id = ?)
                  + (SELECT COUNT(*) FROM proveedores WHERE contacto_id = ?)
                  + (SELECT COUNT(*) FROM cliente_contactos WHERE contacto_id = ?)
                  + (SELECT COUNT(*) FROM proveedor_contactos WHERE contacto_id = ?)',
            [$id, $id, $id, $id]
        ) > 0;
    }

    public function eliminar(int $id): void
    {
        $this->db->execute('DELETE FROM contactos WHERE id = ?', [$id]);
    }
}
