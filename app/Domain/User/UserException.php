<?php
declare(strict_types=1);

namespace App\Domain\User;

defined('APP_ENTRY') || exit;

/** Error de negocio en la gestión de usuarios. El mensaje es un código corto (dup_user, last_admin...). */
final class UserException extends \RuntimeException
{
    public function __construct(public readonly string $codigo)
    {
        parent::__construct($codigo);
    }
}
