<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;
use InvalidArgumentException;

defined('APP_ENTRY') || exit;

/**
 * Etapas del proceso (columnas del Kanban) y estados de la oferta. Cada instalación define los suyos:
 * el CRM no trae ninguno precargado. El significado lo dan las marcas, nunca el id:
 *   - etapa.es_final: cierre del ciclo (no vence; fin del ciclo de ventas en los KPIs).
 *   - estado.tipo: en_curso | aceptada (precio = aprobado, cuenta como éxito) | rechazada.
 */
final class EtapaRepository
{
    public const TABLAS = ['etapa' => 'estado_proceso', 'estado' => 'status_oferta'];

    public const TIPOS_ESTADO = [
        'en_curso' => 'En curso',
        'aceptada' => 'Aceptada (ganada)',
        'rechazada' => 'Rechazada (perdida)',
    ];

    /**
     * Plantilla opcional que el administrador puede cargar con un botón. Nunca se instala sola.
     * Etapas: [nombre, color, es_final]. Estados: [nombre, color, tipo].
     */
    public const PLANTILLA = [
        'etapa' => [
            ['Nueva', '#4f8eff', 0],
            ['Propuesta enviada', '#8b5cf6', 0],
            ['Negociación', '#f59e0b', 0],
            ['Pedido', '#06b6d4', 0],
            ['Facturación', '#ec4899', 0],
            ['Cerrada', '#10b981', 1],
        ],
        'estado' => [
            ['En preparación', '#4f8eff', 'en_curso'],
            ['Enviada', '#f59e0b', 'en_curso'],
            ['Aceptada', '#10b981', 'aceptada'],
            ['Rechazada', '#ef4444', 'rechazada'],
        ],
    ];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> con el número de oportunidades que usan cada fila */
    public function listar(string $clase): array
    {
        $tabla = self::tabla($clase);
        $columna = $clase === 'etapa' ? 'estado_proceso_id' : 'status_oferta_id';
        return $this->db->select(
            "SELECT t.*, (SELECT COUNT(*) FROM oportunidades o WHERE o.{$columna} = t.id) AS total_ops
               FROM {$tabla} t ORDER BY t.orden, t.id"
        );
    }

    /** @return array<string, mixed>|null */
    public function find(string $clase, int $id): ?array
    {
        return $this->db->selectOne('SELECT * FROM ' . self::tabla($clase) . ' WHERE id = ?', [$id]);
    }

    /** ¿Faltan etapas o estados? (el CRM pide configurarlos antes de trabajar) */
    public function faltaConfigurar(): bool
    {
        return (int) $this->db->scalar('SELECT COUNT(*) FROM estado_proceso') === 0
            || (int) $this->db->scalar('SELECT COUNT(*) FROM status_oferta') === 0;
    }

    /** @param array{nombre: string, color: string, marca: int|string} $datos */
    public function crear(string $clase, array $datos): int
    {
        $tabla = self::tabla($clase);
        $orden = (int) $this->db->scalar("SELECT COALESCE(MAX(orden), 0) + 1 FROM {$tabla}");
        return (int) $this->db->insert($tabla, self::fila($clase, $datos) + ['orden' => $orden]);
    }

    /** @param array{nombre: string, color: string, marca: int|string} $datos */
    public function actualizar(string $clase, int $id, array $datos): void
    {
        $fila = self::fila($clase, $datos);
        $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($fila)));
        $this->db->execute('UPDATE ' . self::tabla($clase) . " SET {$sets} WHERE id = ?", [...array_values($fila), $id]);
    }

    public function enUso(string $clase, int $id): bool
    {
        $columna = $clase === 'etapa' ? 'estado_proceso_id' : 'status_oferta_id';
        return $this->db->scalar("SELECT 1 FROM oportunidades WHERE {$columna} = ? LIMIT 1", [$id]) !== null;
    }

    public function eliminar(string $clase, int $id): void
    {
        $this->db->execute('DELETE FROM ' . self::tabla($clase) . ' WHERE id = ?', [$id]);
        $this->renumerar($clase);
    }

    /** Sube (-1) o baja (+1) una posición. */
    public function mover(string $clase, int $id, int $direccion): void
    {
        $this->db->transaction(function () use ($clase, $id, $direccion): void {
            $ids = array_map(static fn (array $r): int => (int) $r['id'], $this->listar($clase));
            $pos = array_search($id, $ids, true);
            $destino = $pos === false ? false : $pos + ($direccion < 0 ? -1 : 1);
            if ($pos === false || $destino < 0 || $destino >= count($ids)) {
                return;
            }
            [$ids[$pos], $ids[$destino]] = [$ids[$destino], $ids[$pos]];
            $this->guardarOrden($clase, $ids);
        });
    }

    /**
     * Carga la plantilla básica. Solo si no hay ninguna etapa ni ningún estado (nunca mezcla).
     *
     * @return bool false si ya había datos
     */
    public function cargarPlantilla(): bool
    {
        return $this->db->transaction(function (Connection $db): bool {
            if ((int) $db->scalar('SELECT COUNT(*) FROM estado_proceso') > 0 || (int) $db->scalar('SELECT COUNT(*) FROM status_oferta') > 0) {
                return false;
            }
            foreach (self::PLANTILLA['etapa'] as $i => [$nombre, $color, $final]) {
                $db->insert('estado_proceso', ['nombre' => $nombre, 'color' => $color, 'es_final' => $final, 'orden' => $i + 1]);
            }
            foreach (self::PLANTILLA['estado'] as $i => [$nombre, $color, $tipo]) {
                $db->insert('status_oferta', ['nombre' => $nombre, 'color' => $color, 'tipo' => $tipo, 'orden' => $i + 1]);
            }
            return true;
        });
    }

    /**
     * Valida un formulario de etapa o estado.
     *
     * @param array<string, mixed> $input
     * @return array{0: array{nombre: string, color: string, marca: int|string}, 1: list<string>}
     */
    public static function validar(string $clase, array $input): array
    {
        self::tabla($clase);
        $nombre = trim((string) ($input['nombre'] ?? ''));
        $color = strtolower(trim((string) ($input['color'] ?? '')));
        $errores = [];
        if ($nombre === '' || mb_strlen($nombre) > 100) {
            $errores[] = 'El nombre es obligatorio (máx. 100 caracteres).';
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
            $errores[] = 'El color debe tener el formato #rrggbb.';
        }
        if ($clase === 'etapa') {
            $marca = ($input['es_final'] ?? null) !== null ? 1 : 0;
        } else {
            $marca = (string) ($input['tipo'] ?? '');
            if (!isset(self::TIPOS_ESTADO[$marca])) {
                $errores[] = 'Elige el tipo del estado.';
                $marca = 'en_curso';
            }
        }
        return [['nombre' => $nombre, 'color' => $color, 'marca' => $marca], $errores];
    }

    public static function tabla(string $clase): string
    {
        return self::TABLAS[$clase] ?? throw new InvalidArgumentException("Clase de catálogo desconocida: {$clase}");
    }

    /**
     * @param array{nombre: string, color: string, marca: int|string} $datos
     * @return array<string, int|string>
     */
    private static function fila(string $clase, array $datos): array
    {
        return ['nombre' => $datos['nombre'], 'color' => $datos['color']]
            + ($clase === 'etapa' ? ['es_final' => (int) $datos['marca']] : ['tipo' => (string) $datos['marca']]);
    }

    private function renumerar(string $clase): void
    {
        $this->guardarOrden($clase, array_map(static fn (array $r): int => (int) $r['id'], $this->listar($clase)));
    }

    /** @param list<int> $ids */
    private function guardarOrden(string $clase, array $ids): void
    {
        $tabla = self::tabla($clase);
        foreach ($ids as $i => $id) {
            $this->db->execute("UPDATE {$tabla} SET orden = ? WHERE id = ?", [$i + 1, $id]);
        }
    }
}
