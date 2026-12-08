<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\DashboardRepository;
use App\Domain\Crm\DepartamentoRepository;
use App\Domain\Crm\VendedorRepository;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/** Dashboard de KPIs del equipo. Permiso: dashboard.ver. */
final class DashboardController extends CrmController
{
    private const MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly DashboardRepository $dashboard,
        private readonly VendedorRepository $vendedores,
        private readonly DepartamentoRepository $departamentos,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $anioQ = (string) $request->query('anio', '');
        $anio = preg_match('/^\d{4}$/', $anioQ) ? (int) $anioQ : (int) date('Y');
        $comQ = (string) $request->query('comercial', '');
        $comercial = ctype_digit($comQ) && (int) $comQ > 0 ? (int) $comQ : null;
        $dep = mb_substr(trim((string) $request->query('dep', '')), 0, 5);

        $d = $this->dashboard->datos($anio, $comercial, $dep);
        $agrupar = in_array($request->query('agrupar'), ['mes', 'trimestre', 'anio'], true) ? (string) $request->query('agrupar') : 'mes';
        $margenes = $this->can($request, 'oportunidades.ver_costes') ? $this->dashboard->margenes($anio, $comercial, $dep, $agrupar) : null;

        $byMes = array_fill(1, 12, ['total' => 0, 'ofertado' => 0, 'aprobado' => 0, 'aceptadas' => 0]);
        foreach ($d['mensual'] as $r) {
            $byMes[(int) $r['mes']] = $r;
        }
        $charts = [
            'chartMeses' => self::MESES,
            'chartOfertado' => array_values(array_map(static fn (array $r): float => round((float) $r['ofertado'], 2), $byMes)),
            'chartAprobado' => array_values(array_map(static fn (array $r): float => round((float) $r['aprobado'], 2), $byMes)),
            'chartTotal' => array_values(array_map(static fn (array $r): int => (int) $r['total'], $byMes)),
            'chartProcNombres' => array_column($d['procesos'], 'nombre'),
            'chartProcTotales' => array_map('intval', array_column($d['procesos'], 'total')),
            'chartProcColores' => array_column($d['procesos'], 'color'),
            'chartStatusNombres' => array_column($d['status'], 'nombre'),
            'chartStatusTotales' => array_map('intval', array_column($d['status'], 'total')),
            'chartStatusColores' => array_column($d['status'], 'color'),
        ];

        $anios = array_map(static fn (int $a): array => ['anio' => $a], $this->dashboard->anios());
        if (!in_array($anio, array_column($anios, 'anio'), true)) {
            array_unshift($anios, ['anio' => $anio]);
        }

        return $this->view->page($request, 'dashboard/index', [
            'kpi' => $d['kpi'],
            'statusData' => $d['status'],
            'topCli' => $d['topCli'],
            'topVend' => $d['topVend'],
            'tiempoEtapa' => $d['tiempoEtapa'],
            'enRiesgo' => $d['enRiesgo'],
            'anios' => $anios,
            'comerciales' => array_map(static fn (array $v): array => ['id' => $v['id'], 'nombre' => $v['nombre_completo']], $this->vendedores->activos()),
            'deptos' => $this->departamentos->todos(),
            'f_anio' => $anio,
            'f_comercial' => $comercial ?? 0,
            'f_dep' => $dep,
            'charts' => $charts,
            'margenes' => $margenes,
            'f_agrupar' => $agrupar,
        ], ['title' => 'Dashboard', 'active' => 'dashboard', 'css' => ['dashboard.css'], 'js' => ['../vendor/chartjs/chart.umd.min.js', 'dashboard.js']]);
    }
}
