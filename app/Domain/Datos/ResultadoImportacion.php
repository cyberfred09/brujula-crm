<?php
declare(strict_types=1);

namespace App\Domain\Datos;

defined('APP_ENTRY') || exit;

/** Resultado del análisis de una hoja (vista previa): nada se ha guardado todavía. */
final class ResultadoImportacion
{
    public const NUEVA = 'nueva';
    public const ACTUALIZA = 'actualiza';
    public const OMITIDA = 'omitida';
    public const ERROR = 'error';

    /** @var list<string> errores de la hoja entera (p. ej. faltan columnas obligatorias) */
    public array $errores = [];
    /** @var list<string> avisos que no impiden importar */
    public array $avisos = [];
    /**
     * @var list<array{fila: int, estado: string, errores: list<string>, notas: list<string>, nro: ?string,
     *     resumen: array<string, ?string>, datos: array<string, mixed>, id: ?int}>
     */
    public array $filas = [];

    public function cuenta(string $estado): int
    {
        return count(array_filter($this->filas, static fn (array $f): bool => $f['estado'] === $estado));
    }

    /** Todo o nada: solo se importa si no hay ningún error y hay algo que guardar. */
    public function importable(): bool
    {
        return $this->errores === [] && $this->cuenta(self::ERROR) === 0
            && $this->cuenta(self::NUEVA) + $this->cuenta(self::ACTUALIZA) > 0;
    }
}
