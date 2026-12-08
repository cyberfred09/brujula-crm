<?php
declare(strict_types=1);

namespace App\Domain\Tareas;

defined('APP_ENTRY') || exit;

/** La verificación automática encontró la cadena de auditoría rota (no un simple fallo de ejecución). */
final class AuditoriaRotaException extends \RuntimeException
{
}
