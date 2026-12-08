<?php
declare(strict_types=1);

namespace App\Domain\Empresa;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Datos de la empresa que usa el CRM (fila única id = 1): nombre o razón social, contacto y logo.
 * Los crea el Wizard y se editan en Ajustes → Empresa.
 */
final class EmpresaRepository
{
    public const CAMPOS = ['nombre', 'telefono', 'web', 'email', 'direccion'];

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return array<string, mixed>|null */
    public function obtener(): ?array
    {
        return $this->db->selectOne('SELECT * FROM empresa WHERE id = 1');
    }

    /**
     * Crea o actualiza la fila. Con 'logo' en $datos también cambia el logo (null = quitarlo).
     *
     * @param array<string, mixed> $datos
     */
    public function guardar(array $datos): void
    {
        $fila = [];
        foreach (self::CAMPOS as $campo) {
            $valor = $datos[$campo] ?? null;
            $fila[$campo] = is_string($valor) && trim($valor) !== '' ? trim($valor) : null;
        }
        $fila['nombre'] = (string) $fila['nombre'];

        if (array_key_exists('logo', $datos)) {
            $fila['logo'] = $datos['logo'];
        }
        if ($this->db->scalar('SELECT 1 FROM empresa WHERE id = 1') !== null) {
            $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($fila)));
            $this->db->execute("UPDATE empresa SET {$sets} WHERE id = 1", array_values($fila));
        } else {
            $this->db->insert('empresa', ['id' => 1] + $fila);
        }
    }

    /**
     * Valida y normaliza los datos de un formulario de empresa.
     *
     * @param array<string, mixed> $input
     * @return array{0: array<string, ?string>, 1: list<string>} [datos, errores]
     */
    public static function validar(array $input): array
    {
        $d = [];
        foreach (self::CAMPOS as $campo) {
            $d[$campo] = trim((string) ($input[$campo] ?? ''));
        }
        $errores = [];
        if ($d['nombre'] === '' || mb_strlen($d['nombre']) > 150) {
            $errores[] = 'El nombre de la empresa o razón social es obligatorio (máx. 150 caracteres).';
        }
        if ($d['telefono'] !== '' && !preg_match('/^[0-9+()\/.\s\-]{3,50}$/u', $d['telefono'])) {
            $errores[] = 'Teléfono no válido (solo números, espacios y + ( ) - . /).';
        }
        if ($d['web'] !== '') {
            if (!preg_match('#^https?://#i', $d['web'])) {
                $d['web'] = 'https://' . $d['web'];
            }
            $scheme = strtolower((string) parse_url($d['web'], PHP_URL_SCHEME));
            if (strlen($d['web']) > 255 || filter_var($d['web'], FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
                $errores[] = 'La web debe ser una dirección válida (p. ej. https://miempresa.com).';
            }
        }
        if ($d['email'] !== '') {
            $d['email'] = strtolower($d['email']);
            if (strlen($d['email']) > 255 || filter_var($d['email'], FILTER_VALIDATE_EMAIL) === false) {
                $errores[] = 'Email de la empresa no válido.';
            }
        }
        if (mb_strlen($d['direccion']) > 500) {
            $errores[] = 'La dirección es demasiado larga (máx. 500 caracteres).';
        }
        $d = array_map(static fn (string $v): ?string => $v === '' ? null : $v, $d);
        return [$d, $errores];
    }
}
