<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/** Consulta (solo lectura) del registro de auditoría. */
final class AuditoriaRepository
{
    public const POR_PAGINA = 50;

    public function __construct(private readonly Connection $db)
    {
    }

    /**
     * @param array{accion?: string, entidad?: string, actor?: ?int, desde?: ?string, hasta?: ?string} $f
     * @return array{filas: list<array<string, mixed>>, total: int}
     */
    public function buscar(array $f, int $pagina): array
    {
        $w = ['1=1'];
        $p = [];
        if (($f['accion'] ?? '') !== '') {
            $w[] = 'a.action LIKE ?';
            $p[] = $f['accion'] . '%';
        }
        if (($f['entidad'] ?? '') !== '') {
            $w[] = 'a.entity_type = ?';
            $p[] = $f['entidad'];
        }
        if (($f['actor'] ?? null) !== null) {
            $w[] = 'a.actor_id = ?';
            $p[] = $f['actor'];
        }
        if (($f['desde'] ?? null) !== null) {
            $w[] = 'a.created_at >= ?';
            $p[] = $f['desde'] . ' 00:00:00';
        }
        if (($f['hasta'] ?? null) !== null) {
            $w[] = 'a.created_at <= ?';
            $p[] = $f['hasta'] . ' 23:59:59.999999';
        }
        $where = implode(' AND ', $w);
        $total = (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs a WHERE {$where}", $p);
        $offset = max(0, ($pagina - 1) * self::POR_PAGINA);
        $filas = $this->db->select(
            "SELECT a.id, a.actor_id, a.action, a.entity_type, a.entity_id, a.diff_payload, a.ip_address,
                    a.created_at, u.username AS actor_username
               FROM audit_logs a LEFT JOIN usuarios u ON u.id = a.actor_id
              WHERE {$where} ORDER BY a.id DESC LIMIT " . self::POR_PAGINA . " OFFSET {$offset}",
            $p
        );
        return ['filas' => $filas, 'total' => $total];
    }

    /** @return list<string> tipos de entidad presentes (para el filtro) */
    public function entidades(): array
    {
        return array_column($this->db->select('SELECT DISTINCT entity_type FROM audit_logs ORDER BY entity_type'), 'entity_type');
    }
}
