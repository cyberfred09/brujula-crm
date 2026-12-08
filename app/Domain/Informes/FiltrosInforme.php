<?php
declare(strict_types=1);

namespace App\Domain\Informes;

use App\Domain\Crm\OportunidadRepository;

defined('APP_ENTRY') || exit;

/** Filtros de un informe: año de emisión, comercial, departamento y alcance del usuario que lo pide. */
final class FiltrosInforme
{
    /** @param ?int $alcance null = todo el equipo; id de vendedor; OportunidadRepository::SIN_ALCANCE = nada */
    public function __construct(
        public readonly int $anio,
        public readonly ?int $comercial = null,
        public readonly string $dep = '',
        public readonly ?int $alcance = null,
    ) {
    }

    public function conAnio(int $anio): self
    {
        return new self($anio, $this->comercial, $this->dep, $this->alcance);
    }

    public function conComercial(?int $comercial): self
    {
        return new self($this->anio, $comercial, $this->dep, $this->alcance);
    }

    /**
     * Condiciones WHERE sobre la tabla «o» (oportunidades).
     *
     * @param list<string> $extra condiciones adicionales sin parámetros
     * @param bool $conAnio false en los informes «a fecha de hoy» (seguimiento)
     * @return array{0: string, 1: list<int|string>}
     */
    public function where(array $extra = [], bool $conAnio = true): array
    {
        $w = $conAnio ? ['YEAR(o.fecha_emision) = ?'] : [];
        $p = $conAnio ? [$this->anio] : [];
        if ($this->comercial !== null) {
            $w[] = 'o.comercial_id = ?';
            $p[] = $this->comercial;
        }
        if ($this->dep !== '') {
            $w[] = 'o.departamento_id = ?';
            $p[] = $this->dep;
        }
        [$alc, $pa] = OportunidadRepository::alcance('o', $this->alcance);
        $w[] = $alc;
        return [implode(' AND ', [...$w, ...$extra]), [...$p, ...$pa]];
    }
}
