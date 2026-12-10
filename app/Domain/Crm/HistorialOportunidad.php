<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Historial de cada oportunidad (tabla oportunidad_log): alta y cambios de los campos clave, con
 * el usuario que los hizo. Lo escribe la aplicación (no triggers: muchos servidores MySQL no dejan
 * crearlos sin SUPER) dentro de la misma transacción que el cambio.
 */
final class HistorialOportunidad
{
    /** campo => tipo de evento */
    public const CAMPOS = [
        'estado_proceso_id' => 'CAMBIO_PROCESO',
        'status_oferta_id' => 'CAMBIO_STATUS',
        'monto_ofertado' => 'CAMBIO_MONTO',
        'monto_aprobado' => 'CAMBIO_MONTO',
        'monto_rechazado' => 'CAMBIO_MONTO',
        'monto_coste' => 'CAMBIO_MONTO',
        'cliente_id' => 'CAMBIO_CLIENTE',
        'proveedor_id' => 'CAMBIO_PROVEEDOR',
        'moneda' => 'CAMBIO_MONEDA',
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    /** Fila actual con los campos del historial (bloqueada hasta el final de la transacción). */
    public function estado(int $id): ?array
    {
        $cols = implode(', ', array_merge(['id', 'nro_oferta', 'referencia'], array_keys(self::CAMPOS)));
        return $this->db->selectOne("SELECT {$cols} FROM oportunidades WHERE id = ? FOR UPDATE", [$id]);
    }

    public function creacion(int $id, string $usuario, ?string $nota = null): void
    {
        $op = $this->estado($id);
        if ($op === null) {
            return;
        }
        $this->insertar($op, 'CREACION', null, null, (string) $op['nro_oferta'],
            $nota ?? 'Oportunidad creada: ' . ($op['referencia'] ?? 'Sin referencia'), $usuario);
    }

    /** Registra un evento por cada campo que cambió entre $antes y el estado actual. @param array<string, mixed> $antes */
    public function cambios(array $antes, string $usuario, ?string $nota = null): void
    {
        $despues = $this->estado((int) $antes['id']);
        if ($despues === null) {
            return;
        }
        foreach (self::CAMPOS as $campo => $tipo) {
            $viejo = $antes[$campo] ?? null;
            $nuevo = $despues[$campo] ?? null;
            if ($viejo === null && $nuevo === null || $viejo !== null && $nuevo !== null && (string) $viejo === (string) $nuevo) {
                continue;
            }
            $this->insertar($despues, $tipo, $campo, $viejo, $nuevo, $nota, $usuario);
        }
    }

    /** @param array<string, mixed> $op */
    private function insertar(array $op, string $tipo, ?string $campo, mixed $viejo, mixed $nuevo, ?string $nota, string $usuario): void
    {
        $this->db->insert('oportunidad_log', [
            'oportunidad_id' => (int) $op['id'],
            'tipo_evento' => $tipo,
            'campo' => $campo,
            'valor_anterior' => $viejo === null ? null : mb_substr((string) $viejo, 0, 255),
            'valor_nuevo' => $nuevo === null ? null : mb_substr((string) $nuevo, 0, 255),
            'estado_proceso_id' => $op['estado_proceso_id'],
            'status_oferta_id' => $op['status_oferta_id'],
            'nota' => $nota,
            'usuario' => mb_substr($usuario, 0, 100),
        ]);
    }
}
