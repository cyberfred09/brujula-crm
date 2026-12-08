<?php
declare(strict_types=1);

namespace App\Core\Spreadsheet;

defined('APP_ENTRY') || exit;

/** Error al leer una hoja de cálculo: el mensaje es apto para mostrarlo al usuario. */
final class SpreadsheetException extends \RuntimeException
{
}
