<?php
declare(strict_types=1);

namespace App\Domain\Crm;

defined('APP_ENTRY') || exit;

/**
 * NIF/CIF (o identificación fiscal de otro país) de clientes y proveedores. No se valida la letra de
 * control: hay empresas de muchos países. Se guarda normalizado para poder compararlo.
 */
final class Nif
{
    /** « b-12.345.678 » → «B12345678»; vacío → null. */
    public static function normalizar(?string $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $n = strtoupper((string) preg_replace('/[\s.\-\/]+/u', '', $v));
        return $n === '' ? null : $n;
    }

    public static function valido(string $normalizado): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{2,20}$/', $normalizado);
    }
}
