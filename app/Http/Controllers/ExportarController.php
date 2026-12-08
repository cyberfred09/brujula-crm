<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Core\Spreadsheet\XlsxWriter;
use App\Domain\Crm\ClienteRepository;
use App\Domain\Crm\ContactoRepository;
use App\Domain\Crm\DepartamentoRepository;
use App\Domain\Crm\OportunidadRepository;
use App\Domain\Crm\ProveedorRepository;
use App\Domain\Crm\VendedorRepository;
use App\Domain\Datos\Columnas;
use App\Http\CrmView;
use App\Http\FiltrosOportunidades;

defined('APP_ENTRY') || exit;

/**
 * Exportación a Excel (.xlsx) de lo que se ve en cada lista, con sus filtros y el alcance del usuario
 * (v2, V2-c). Las columnas son las de la plantilla de importación (App\Domain\Datos\Columnas).
 * Exige datos.exportar además del permiso de ver la entidad; el coste, oportunidades.ver_costes.
 */
final class ExportarController extends CrmController
{
    /** entidad => [permiso de ver, nombre de la hoja] */
    private const ENTIDADES = [
        'oportunidades' => ['oportunidades.ver', 'Oportunidades'],
        'clientes' => ['clientes.ver', 'Clientes'],
        'contactos' => ['contactos.ver', 'Contactos'],
        'proveedores' => ['proveedores.ver', 'Proveedores'],
        'equipo' => ['equipo.ver', 'Equipo'],
    ];

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly OportunidadRepository $ops,
        private readonly ClienteRepository $clientes,
        private readonly ProveedorRepository $proveedores,
        private readonly ContactoRepository $contactos,
        private readonly VendedorRepository $vendedores,
        private readonly DepartamentoRepository $departamentos,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function exportar(Request $request): Response
    {
        $entidad = (string) $request->attribute('entidad', '');
        [$permiso, $hoja] = self::ENTIDADES[$entidad] ?? throw new HttpException(404);
        $this->requirePermission($request, $permiso);

        $verCostes = $entidad === 'oportunidades' && $this->can($request, 'oportunidades.ver_costes');
        ['claves' => $claves, 'columnas' => $columnas] = Columnas::paraHoja($entidad, $verCostes);
        [$filas, $filtros] = match ($entidad) {
            'oportunidades' => $this->oportunidades($request),
            'clientes' => $this->directorio($request, $this->clientes->listar(...)),
            'proveedores' => $this->directorio($request, $this->proveedores->listar(...)),
            'contactos' => $this->contactos($request),
            'equipo' => $this->equipo($request),
        };

        $xlsx = new XlsxWriter();
        $xlsx->hoja($hoja, $columnas, array_map(
            static fn (array $f): array => array_map(static fn (string $k): mixed => $f[$k] ?? null, $claves),
            $filas
        ));
        $user = $this->user($request);
        $info = [
            ['Exportado el', date('d/m/Y H:i')],
            ['Por', (string) ($user['nombre_completo'] ?? $user['username'] ?? '')],
            ['Filas', (string) count($filas)],
            ['Filtros', $filtros === [] ? 'ninguno' : implode(' · ', array_map(static fn (string $k, string $v): string => "{$k}: {$v}", array_keys($filtros), $filtros))],
        ];
        if ($entidad === 'oportunidades') {
            $info[] = ['Importes', 'En la moneda de cada oportunidad; el tipo de cambio es el guardado en ella.'];
            if (!$verCostes) {
                $info[] = ['Coste', 'No incluido (tu rol no puede ver costes).'];
            }
        }
        $info[] = ['Importar', 'Esta hoja sirve como plantilla: edita la primera hoja y vuelve a importarla.'];
        $xlsx->hoja('Información', [['titulo' => 'Dato', 'ancho' => 16], ['titulo' => 'Valor', 'ancho' => 80]], $info);

        $this->audit($request, 'datos.exportados', $entidad, $entidad, ['filas' => count($filas)] + ($filtros !== [] ? ['filtros' => $filtros] : []));

        $nombre = $entidad . '-' . date('Y-m-d') . '.xlsx';
        return new Response($xlsx->bytes(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $nombre . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, string>} filas y filtros legibles */
    private function oportunidades(Request $request): array
    {
        $f = FiltrosOportunidades::desde($request);
        $alcance = $this->can($request, 'oportunidades.ver_todas') ? null : ($this->user($request)['vendedor_id'] ?? OportunidadRepository::SIN_ALCANCE);
        $deps = array_column($this->departamentos->todos(), 'nombre', 'id');
        $filas = [];
        foreach ($this->ops->listar($f, $alcance) as $o) {
            $filas[] = [
                'nro_oferta' => $o['nro_oferta'], 'fecha_emision' => $o['fecha_emision'], 'fecha_vencimiento' => $o['fecha_vencimiento'],
                'referencia' => $o['referencia'], 'cliente' => $o['cliente_nombre'],
                'comercial' => self::nombre($o['comercial_nombre']), 'quien_oferta' => self::nombre($o['quien_oferta_nombre']),
                'departamento' => $o['departamento_id'] === null ? null : ($deps[$o['departamento_id']] ?? $o['departamento_id']),
                'etapa' => $o['proceso_nombre'], 'estado' => $o['status_nombre'], 'moneda' => $o['moneda'],
                'monto_ofertado' => $o['monto_ofertado'], 'monto_aprobado' => $o['monto_aprobado'], 'monto_rechazado' => $o['monto_rechazado'],
                'monto_coste' => $o['monto_coste'], 'tasa_eur' => $o['moneda'] === 'EUR' ? null : $o['tasa_eur'],
                'proveedor' => $o['proveedor_nombre'], 'centro_coste' => $o['centro_coste'],
                'pedido_venta' => $o['pedido_venta'], 'pedido_compra' => $o['pedido_compra'], 'albaran_compra' => $o['albaran_compra'],
                'albaran_venta' => $o['albaran_venta'], 'factura_venta' => $o['factura_venta'], 'observacion' => $o['observacion'],
            ];
        }
        $legibles = [];
        foreach (['cliente' => 'cliente', 'comercial' => 'comercial', 'status' => 'estado', 'proceso' => 'etapa'] as $k => $et) {
            if ($f[$k] !== null) {
                $legibles[$et] = '#' . $f[$k];
            }
        }
        if ($f['desde'] !== null) {
            $legibles['desde'] = date('d/m/Y', (int) strtotime($f['desde']));
        }
        if ($f['hasta'] !== null) {
            $legibles['hasta'] = date('d/m/Y', (int) strtotime($f['hasta']));
        }
        if ($f['buscar'] !== '') {
            $legibles['buscar'] = $f['buscar'];
        }
        if ($alcance !== null) {
            $legibles['alcance'] = 'solo mis oportunidades';
        }
        return [$filas, $legibles];
    }

    /**
     * Clientes o proveedores (misma forma).
     *
     * @param callable(string, ?int): list<array<string, mixed>> $listar
     * @return array{0: list<array<string, mixed>>, 1: array<string, string>}
     */
    private function directorio(Request $request, callable $listar): array
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        $paisQ = (string) $request->query('pais', '');
        $pais = ctype_digit($paisQ) && (int) $paisQ > 0 ? (int) $paisQ : null;
        $contactos = array_column($this->contactos->todos(), null, 'id');
        $filas = [];
        foreach ($listar($buscar, $pais) as $r) {
            $c = $contactos[(int) ($r['contacto_id'] ?? 0)] ?? null;
            $filas[] = $r + ['pais' => $r['pais_nombre'] ?? null, 'contacto' => $c['nombre'] ?? null];
        }
        return [$filas, array_filter(['buscar' => $buscar, 'país' => $pais === null ? '' : '#' . $pais], static fn (string $v): bool => $v !== '')];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, string>} */
    private function contactos(Request $request): array
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        $tipo = in_array($request->query('tipo'), ['cliente', 'proveedor'], true) ? (string) $request->query('tipo') : '';
        $filas = array_map(static fn (array $r): array => [
            'es_cliente' => (int) $r['es_cliente'] === 1 ? 'Sí' : 'No',
            'es_proveedor' => (int) $r['es_proveedor'] === 1 ? 'Sí' : 'No',
        ] + $r, $this->contactos->listar($buscar, $tipo));
        return [$filas, array_filter(['buscar' => $buscar, 'tipo' => $tipo], static fn (string $v): bool => $v !== '')];
    }

    /** @return array{0: list<array<string, mixed>>, 1: array<string, string>} */
    private function equipo(Request $request): array
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 100);
        $dep = mb_substr(trim((string) $request->query('dep', '')), 0, 20);
        $filas = array_map(static fn (array $r): array => ['departamento' => $r['dep_nombre'] ?? $r['departamento_id'], 'pais' => $r['pais_nombre']] + $r,
            $this->vendedores->listar($buscar, $dep));
        return [$filas, array_filter(['buscar' => $buscar, 'departamento' => $dep], static fn (string $v): bool => $v !== '')];
    }

    private static function nombre(?string $v): ?string
    {
        $v = $v === null ? null : trim($v);
        return $v === '' ? null : $v;
    }
}
