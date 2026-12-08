<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\DepartamentoRepository;
use App\Domain\Crm\OportunidadRepository;
use App\Domain\Crm\VendedorRepository;
use App\Domain\Informes\FiltrosInforme;
use App\Domain\Informes\InformeRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/**
 * Informes A4 imprimibles (v2). Cada informe es una página sin menú pensada para «Imprimir» o
 * «Guardar como PDF» desde el navegador, con el logo de la empresa y el de Brújula.
 *
 * Alcance: quien no tiene oportunidades.ver_todas solo ve sus oportunidades y solo su propia hoja
 * de vendedor; beneficio y costes exigen oportunidades.ver_costes.
 */
final class InformeController extends CrmController
{
    /** tipo => [título, descripción, permisos exigidos además de informes.ver] */
    public const INFORMES = [
        'vendedores' => ['Por vendedor', 'Ofertas, importe ganado y perdido, tasa de éxito, ticket medio y margen de cada comercial. Con un comercial elegido, su hoja individual.', []],
        'beneficio' => ['Beneficio bruto', 'Venta menos coste de las oportunidades ganadas: total, evolución mensual, las de más beneficio y las de margen negativo.', ['oportunidades.ver_costes']],
        'costes' => ['Costes', 'Coste de lo ganado por mes, proveedor y departamento, y su peso sobre la venta.', ['oportunidades.ver_costes']],
        'departamentos' => ['Por departamento', 'Ofertado, ganado, tasa de éxito y margen de cada departamento frente al año anterior.', ['oportunidades.ver_todas']],
    ];

    private const MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly InformeRepository $informes,
        private readonly VendedorRepository $vendedores,
        private readonly DepartamentoRepository $departamentos,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $disponibles = [];
        foreach (self::INFORMES as $tipo => [$titulo, $descripcion, $permisos]) {
            if ($this->puede($request, $permisos)) {
                $disponibles[$tipo] = ['titulo' => $titulo, 'descripcion' => $descripcion];
            }
        }
        $todas = $this->can($request, 'oportunidades.ver_todas');
        $anios = $this->informes->anios();
        if (!in_array((int) date('Y'), $anios, true)) {
            array_unshift($anios, (int) date('Y'));
        }
        return $this->view->page($request, 'informes/index', [
            'informes' => $disponibles,
            'anios' => $anios,
            'comerciales' => $todas ? $this->vendedores->activos() : [],
            'deptos' => $this->departamentos->todos(),
            'verTodas' => $todas,
        ], ['title' => 'Informes', 'active' => 'informes', 'css' => ['informes.css']]);
    }

    public function ver(Request $request): Response
    {
        $tipo = (string) $request->attribute('tipo', '');
        if (!isset(self::INFORMES[$tipo])) {
            throw new HttpException(404);
        }
        [$titulo, , $permisos] = self::INFORMES[$tipo];
        $this->exigir($request, $permisos);

        $todas = $this->can($request, 'oportunidades.ver_todas');
        $alcance = $todas ? null : ($this->user($request)['vendedor_id'] ?? OportunidadRepository::SIN_ALCANCE);
        $anioQ = (string) $request->query('anio', '');
        $anio = preg_match('/^\d{4}$/', $anioQ) ? (int) $anioQ : (int) date('Y');
        $comQ = (string) $request->query('comercial', '');
        $comercial = $todas && ctype_digit($comQ) && (int) $comQ > 0 ? (int) $comQ : null;
        $dep = mb_substr(trim((string) $request->query('dep', '')), 0, 5);
        $f = new FiltrosInforme($anio, $comercial, $dep, $alcance);

        $verCostes = $this->can($request, 'oportunidades.ver_costes');
        $datos = ['verCostes' => $verCostes, 'meses' => self::MESES];
        $parte = $tipo;
        switch ($tipo) {
            case 'vendedores':
                // Sin ver_todas: siempre la hoja propia. Con ver_todas: la hoja del comercial elegido o el ranking.
                $id = $todas ? $comercial : ($alcance !== OportunidadRepository::SIN_ALCANCE ? $alcance : null);
                if ($id !== null) {
                    $datos['hoja'] = $this->informes->vendedor($f->conComercial(null), $id) ?? throw new HttpException(404);
                    $titulo = 'Vendedor: ' . $datos['hoja']['vendedor']['nombre'];
                    $parte = 'vendedor';
                } elseif (!$todas) {
                    throw new HttpException(403); // usuario sin ficha de vendedor
                } else {
                    $datos['filas'] = $this->informes->vendedores($f);
                }
                break;
            case 'beneficio':
                $datos += $this->informes->beneficio($f);
                break;
            case 'costes':
                $datos += $this->informes->costes($f);
                break;
            case 'departamentos':
                $datos['filas'] = $this->informes->departamentos($f);
                break;
        }

        $filtros = ['anio' => $anio, 'comercial' => $comercial, 'dep' => $dep !== '' ? $dep : null];
        $this->audit($request, 'informe.generado', 'informe', $tipo, array_filter($filtros, static fn ($v): bool => $v !== null));

        return $this->view->standalone($request, 'informes/hoja', $datos + [
            'tipo' => $tipo,
            'parte' => $parte,
            'tituloInforme' => $titulo,
            'periodo' => (string) $anio,
            'filtrosTexto' => $this->filtrosTexto($parte === 'vendedor' ? null : $comercial, $dep, $todas), // la hoja individual ya lo dice en el título
            'generadoPor' => (string) ($this->user($request)['nombre_completo'] ?? $this->user($request)['username'] ?? ''),
            'generadoEl' => date('d/m/Y H:i'),
        ]);
    }

    /** @param list<string> $permisos */
    private function puede(Request $request, array $permisos): bool
    {
        foreach ($permisos as $p) {
            if (!$this->can($request, $p)) {
                return false;
            }
        }
        return true;
    }

    /** @param list<string> $permisos */
    private function exigir(Request $request, array $permisos): void
    {
        if (!$this->puede($request, $permisos)) {
            throw new HttpException(403);
        }
    }

    /** @return list<string> */
    private function filtrosTexto(?int $comercial, string $dep, bool $todas): array
    {
        $out = [];
        if ($comercial !== null && ($v = $this->vendedores->find($comercial)) !== null) {
            $out[] = 'Comercial: ' . trim($v['nombre'] . ' ' . ($v['apellidos'] ?? ''));
        }
        if ($dep !== '') {
            $nombre = array_column($this->departamentos->todos(), 'nombre', 'id')[$dep] ?? $dep;
            $out[] = 'Departamento: ' . $nombre;
        }
        if (!$todas) {
            $out[] = 'Solo mis oportunidades';
        }
        return $out;
    }
}
