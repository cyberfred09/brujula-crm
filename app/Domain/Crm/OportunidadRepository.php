<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Oportunidades.
 *
 * Alcance: las consultas reciben el vendedor del usuario cuando este NO tiene
 * `oportunidades.ver_todas`. En ese caso solo se devuelven las oportunidades en las
 * que figura como ofertante (quien_oferta_id) o comercial (comercial_id); sin vendedor
 * vinculado no ve ninguna. null = sin restricción.
 */
final class OportunidadRepository
{
    public const CAMPOS = [
        'nro_oferta', 'fecha_emision', 'fecha_vencimiento', 'departamento_id',
        'referencia', 'cliente_id', 'quien_oferta_id', 'comercial_id',
        'monto_ofertado', 'monto_aprobado', 'monto_rechazado', 'monto_coste', 'moneda', 'centro_coste',
        'status_oferta_id', 'estado_proceso_id', 'proveedor_id',
        'pedido_venta', 'pedido_compra', 'albaran_compra', 'albaran_venta',
        'factura_venta', 'observacion',
    ];

    /** Marcador de alcance: el usuario no tiene vendedor vinculado y no puede ver todas. */
    public const SIN_ALCANCE = 0;

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param array{cliente?: ?int, comercial?: ?int, status?: ?int, proceso?: ?int, desde?: ?string, hasta?: ?string, buscar?: string} $f
     * @return list<array<string, mixed>>
     */
    public function listar(array $f, ?int $alcance): array
    {
        $where = ['1=1'];
        $params = [];
        foreach (['cliente' => 'o.cliente_id', 'comercial' => 'o.comercial_id', 'status' => 'o.status_oferta_id', 'proceso' => 'o.estado_proceso_id'] as $k => $col) {
            if (($f[$k] ?? null) !== null) {
                $where[] = "{$col} = ?";
                $params[] = $f[$k];
            }
        }
        if (($f['desde'] ?? null) !== null) {
            $where[] = 'o.fecha_emision >= ?';
            $params[] = $f['desde'];
        }
        if (($f['hasta'] ?? null) !== null) {
            $where[] = 'o.fecha_emision <= ?';
            $params[] = $f['hasta'];
        }
        if (($f['buscar'] ?? '') !== '') {
            $where[] = '(o.nro_oferta LIKE ? OR o.referencia LIKE ? OR c.nombre LIKE ?)';
            array_push($params, ...array_fill(0, 3, '%' . $f['buscar'] . '%'));
        }
        [$sql, $p] = self::alcance('o', $alcance);
        $where[] = $sql;
        array_push($params, ...$p);

        return $this->db->select(
            "SELECT o.*,
                c.nombre AS cliente_nombre,
                so.nombre AS status_nombre, so.color AS status_color, so.tipo AS status_tipo,
                ep.nombre AS proceso_nombre, ep.color AS proceso_color, ep.orden AS proceso_orden, ep.es_final AS proceso_final,
                CONCAT(v1.nombre, ' ', COALESCE(v1.apellidos, '')) AS quien_oferta_nombre,
                CONCAT(v2.nombre, ' ', COALESCE(v2.apellidos, '')) AS comercial_nombre,
                pr.nombre AS proveedor_nombre
               FROM oportunidades o
               LEFT JOIN clientes c ON o.cliente_id = c.id
               LEFT JOIN status_oferta so ON o.status_oferta_id = so.id
               LEFT JOIN estado_proceso ep ON o.estado_proceso_id = ep.id
               LEFT JOIN vendedores v1 ON o.quien_oferta_id = v1.id
               LEFT JOIN vendedores v2 ON o.comercial_id = v2.id
               LEFT JOIN proveedores pr ON o.proveedor_id = pr.id
              WHERE " . implode(' AND ', $where) . ' ORDER BY o.fecha_emision DESC',
            $params
        );
    }

    /** Ficha completa (vista v_oportunidades) si está dentro del alcance. */
    public function ficha(int $id, ?int $alcance): ?array
    {
        if (!$this->dentroDeAlcance($id, $alcance)) {
            return null;
        }
        return $this->db->selectOne('SELECT * FROM v_oportunidades WHERE id = ?', [$id]);
    }

    public function find(int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM oportunidades WHERE id = ?', [$id]);
    }

    /** Comprobación de propiedad (IDOR) en una sola consulta. */
    public function dentroDeAlcance(int $id, ?int $alcance): bool
    {
        [$sql, $params] = self::alcance('o', $alcance);
        return $this->db->scalar("SELECT 1 FROM oportunidades o WHERE o.id = ? AND {$sql}", [$id, ...$params]) !== null;
    }

    /** @return list<array<string, mixed>> historial con descripción legible de cada cambio */
    public function historial(int $id): array
    {
        return $this->db->select(
            "SELECT l.*,
                ep.nombre AS proceso_nombre, ep.color AS proceso_color,
                so.nombre AS status_nombre, so.color AS status_color,
                CASE l.campo
                    WHEN 'estado_proceso_id' THEN CONCAT(
                        IFNULL((SELECT nombre FROM estado_proceso WHERE id = l.valor_anterior), '—'), ' → ',
                        IFNULL((SELECT nombre FROM estado_proceso WHERE id = l.valor_nuevo), '—'))
                    WHEN 'status_oferta_id' THEN CONCAT(
                        IFNULL((SELECT nombre FROM status_oferta WHERE id = l.valor_anterior), '—'), ' → ',
                        IFNULL((SELECT nombre FROM status_oferta WHERE id = l.valor_nuevo), '—'))
                    WHEN 'cliente_id' THEN CONCAT(
                        IFNULL((SELECT nombre FROM clientes WHERE id = l.valor_anterior), '—'), ' → ',
                        IFNULL((SELECT nombre FROM clientes WHERE id = l.valor_nuevo), '—'))
                    WHEN 'proveedor_id' THEN CONCAT(
                        IFNULL((SELECT nombre FROM proveedores WHERE id = l.valor_anterior), '—'), ' → ',
                        IFNULL((SELECT nombre FROM proveedores WHERE id = l.valor_nuevo), '—'))
                    WHEN 'monto_ofertado' THEN CONCAT(FORMAT(IFNULL(l.valor_anterior, 0), 2, 'es_ES'), ' → ', FORMAT(IFNULL(l.valor_nuevo, 0), 2, 'es_ES'), ' ', o.moneda)
                    WHEN 'monto_aprobado' THEN CONCAT(FORMAT(IFNULL(l.valor_anterior, 0), 2, 'es_ES'), ' → ', FORMAT(IFNULL(l.valor_nuevo, 0), 2, 'es_ES'), ' ', o.moneda)
                    WHEN 'monto_rechazado' THEN CONCAT(FORMAT(IFNULL(l.valor_anterior, 0), 2, 'es_ES'), ' → ', FORMAT(IFNULL(l.valor_nuevo, 0), 2, 'es_ES'), ' ', o.moneda)
                    WHEN 'monto_coste' THEN CONCAT('Coste: ', FORMAT(IFNULL(l.valor_anterior, 0), 2, 'es_ES'), ' → ', FORMAT(IFNULL(l.valor_nuevo, 0), 2, 'es_ES'), ' ', o.moneda)
                    WHEN 'moneda' THEN CONCAT('Moneda: ', IFNULL(l.valor_anterior, '—'), ' → ', IFNULL(l.valor_nuevo, '—'))
                    ELSE NULL
                END AS descripcion_cambio
               FROM oportunidad_log l
               JOIN oportunidades o ON o.id = l.oportunidad_id
               LEFT JOIN estado_proceso ep ON l.estado_proceso_id = ep.id
               LEFT JOIN status_oferta so ON l.status_oferta_id = so.id
              WHERE l.oportunidad_id = ?
              ORDER BY l.created_at ASC, l.id ASC",
            [$id]
        );
    }

    /** Alta con su evento de historial. @param array<string, mixed> $data */
    public function crear(array $data, string $usuario): int
    {
        return (int) $this->db->transaction(function (Connection $db) use ($data, $usuario): int {
            $id = (int) $db->insert('oportunidades', $data);
            PaisDelComercial::deOportunidad($db, $id);
            (new HistorialOportunidad($db))->creacion($id, $usuario);
            return $id;
        });
    }

    /** Actualización con un evento de historial por campo clave cambiado. @param array<string, mixed> $data */
    public function actualizar(int $id, array $data, string $usuario, ?string $nota = null): void
    {
        $this->db->transaction(function (Connection $db) use ($id, $data, $usuario, $nota): void {
            $historial = new HistorialOportunidad($db);
            $antes = $historial->estado($id);
            $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($data)));
            $db->execute("UPDATE oportunidades SET {$sets}, updated_at = NOW() WHERE id = ?", [...array_values($data), $id]);
            PaisDelComercial::deOportunidad($db, $id);
            if ($antes !== null) {
                $historial->cambios($antes, $usuario, $nota);
            }
        });
    }

    /** Cambio de etapa desde el Kanban. */
    public function moverProceso(int $id, int $estado, string $usuario): void
    {
        $this->actualizar($id, ['estado_proceso_id' => $estado], $usuario, 'Movido desde Kanban');
    }

    public function eliminar(int $id): void
    {
        $this->db->execute('DELETE FROM oportunidades WHERE id = ?', [$id]);
    }

    public function existeNroOferta(string $nro, ?int $exceptoId = null): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM oportunidades WHERE nro_oferta = ? AND (? IS NULL OR id <> ?)', [$nro, $exceptoId, $exceptoId]) > 0;
    }

    /** Campo => tabla referenciada (lista blanca: nunca viene del usuario). */
    private const REFERENCIAS = [
        'cliente_id' => 'clientes', 'quien_oferta_id' => 'vendedores', 'comercial_id' => 'vendedores',
        'proveedor_id' => 'proveedores', 'departamento_id' => 'departamentos',
        'status_oferta_id' => 'status_oferta', 'estado_proceso_id' => 'estado_proceso',
    ];

    /**
     * Campos cuyo valor no existe en su tabla (para responder 422 en lugar de un error de clave foránea).
     *
     * @param array<string, mixed> $data
     * @return list<string>
     */
    public function referenciasInvalidas(array $data): array
    {
        $invalidas = [];
        foreach (self::REFERENCIAS as $campo => $tabla) {
            $valor = $data[$campo] ?? null;
            if ($valor !== null && $this->db->scalar("SELECT 1 FROM {$tabla} WHERE id = ?", [$valor]) === null) {
                $invalidas[] = $campo;
            }
        }
        return $invalidas;
    }

    // ---------------------------------------------------------------- Catálogos

    /** @return list<array<string, mixed>> */
    public function estados(): array
    {
        return $this->db->select('SELECT * FROM estado_proceso ORDER BY orden');
    }

    /** @return list<array<string, mixed>> */
    public function statuses(): array
    {
        return $this->db->select('SELECT * FROM status_oferta ORDER BY orden');
    }

    public function existeEstado(int $id): bool
    {
        return $this->db->scalar('SELECT 1 FROM estado_proceso WHERE id = ?', [$id]) !== null;
    }

    /** Condición SQL del alcance de un usuario (null = todo el equipo). @return array{0: string, 1: list<int>} */
    public static function alcance(string $alias, ?int $alcance): array
    {
        if ($alcance === null) {
            return ['1=1', []];
        }
        if ($alcance === self::SIN_ALCANCE) {
            return ['1=0', []];
        }
        return ["({$alias}.quien_oferta_id = ? OR {$alias}.comercial_id = ?)", [$alcance, $alcance]];
    }
}
