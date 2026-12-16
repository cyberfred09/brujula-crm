<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Comentarios de las oportunidades (v2.1): el equipo deja constancia de cambios o eventos
 * significativos. Solo se añaden; no se editan ni se borran. Cada uno guarda autor y fecha.
 */
final class ComentarioRepository
{
    public const MAX = 2000;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<array<string, mixed>> más reciente primero */
    public function deOportunidad(int $oportunidadId): array
    {
        return $this->db->select(
            'SELECT id, usuario_id, usuario, texto, created_at FROM oportunidad_comentarios
              WHERE oportunidad_id = ? ORDER BY created_at DESC, id DESC',
            [$oportunidadId]
        );
    }

    public function crear(int $oportunidadId, ?int $usuarioId, string $usuario, string $texto): int
    {
        return (int) $this->db->insert('oportunidad_comentarios', [
            'oportunidad_id' => $oportunidadId,
            'usuario_id' => $usuarioId,
            'usuario' => mb_substr($usuario, 0, 150),
            'texto' => $texto,
        ]);
    }

    /** Texto limpio y validado, o null si está vacío. @throws \DomainException si es demasiado largo */
    public static function normalizar(mixed $texto): ?string
    {
        $t = trim(str_replace("\r\n", "\n", (string) $texto));
        if ($t === '') {
            return null;
        }
        if (mb_strlen($t) > self::MAX) {
            throw new \DomainException('El comentario es demasiado largo (máximo ' . self::MAX . ' caracteres).');
        }
        return $t;
    }
}
