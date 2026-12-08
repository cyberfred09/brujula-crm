<?php
declare(strict_types=1);

namespace App\Domain\Empresa;

defined('APP_ENTRY') || exit;

/** Error al procesar el logo. El mensaje es apto para mostrarlo al usuario. */
final class LogoException extends \RuntimeException
{
}
