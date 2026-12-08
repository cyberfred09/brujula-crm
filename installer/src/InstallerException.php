<?php
declare(strict_types=1);

namespace App\Installer;

defined('APP_ENTRY') || exit;

/** Error de instalación con mensaje apto para mostrarse en el Wizard. */
final class InstallerException extends \RuntimeException
{
}
