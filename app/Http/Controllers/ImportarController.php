<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Database\Connection;
use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Core\Spreadsheet\LectorHojas;
use App\Core\Spreadsheet\SpreadsheetException;
use App\Core\Spreadsheet\XlsxWriter;
use App\Domain\Crm\OportunidadRepository;
use App\Domain\Datos\Columnas;
use App\Domain\Datos\ImportacionesPendientes;
use App\Domain\Datos\ImportadorOportunidades;
use App\Domain\Datos\ResultadoImportacion;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/**
 * Importar oportunidades desde Excel o CSV (V2-d): plantilla → subir → vista previa → confirmar.
 * Todo o nada: con un solo error no se guarda nada. Exige datos.importar y oportunidades.crear;
 * actualizar las existentes exige además oportunidades.editar.
 */
final class ImportarController extends CrmController
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    private const ENTIDAD = 'oportunidades';
    /** Filas que se muestran en la vista previa (las de error, siempre todas). */
    private const MAX_VISTA = 300;

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly ImportadorOportunidades $importador,
        private readonly ImportacionesPendientes $pendientes,
        private readonly Connection $db,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request, ?string $error = null, int $status = 200): Response
    {
        $this->requirePermission($request, 'oportunidades.crear');
        $hecho = $request->query('hecho') === '1' ? [
            'creadas' => max(0, (int) $request->query('creadas', 0)),
            'actualizadas' => max(0, (int) $request->query('actualizadas', 0)),
            'omitidas' => max(0, (int) $request->query('omitidas', 0)),
        ] : null;
        return $this->view->page($request, 'importar/oportunidades', [
            'columnas' => $this->columnasVisibles($request),
            'puedeActualizar' => $this->can($request, 'oportunidades.editar'),
            'verTodas' => $this->can($request, 'oportunidades.ver_todas'),
            'error' => $error,
            'hecho' => $hecho,
            'maxFilas' => ImportadorOportunidades::MAX_FILAS,
        ], ['title' => 'Importar oportunidades', 'active' => 'oportunidades', 'css' => ['importar.css']], $status);
    }

    public function plantilla(Request $request): Response
    {
        $this->requirePermission($request, 'oportunidades.crear');
        $verCostes = $this->can($request, 'oportunidades.ver_costes');
        ['claves' => $claves, 'columnas' => $columnas] = Columnas::paraHoja(self::ENTIDAD, $verCostes);
        foreach ($columnas as $i => $c) {
            if (Columnas::OPORTUNIDADES[$claves[$i]][3]) {
                $columnas[$i]['titulo'] .= ' *';
            }
        }

        // Valores válidos (una columna por catálogo) para los desplegables y como referencia.
        $listas = [
            'comercial' => ['Comerciales', array_map(static fn (array $v): string => trim($v['nombre'] . ' ' . ($v['apellidos'] ?? '')),
                $this->db->select('SELECT nombre, apellidos FROM vendedores WHERE activo = 1 ORDER BY nombre, apellidos LIMIT 2000'))],
            'cliente' => ['Clientes', array_column($this->db->select('SELECT nombre FROM clientes WHERE activo = 1 ORDER BY nombre LIMIT 5000'), 'nombre')],
            'proveedor' => ['Proveedores', array_column($this->db->select('SELECT nombre FROM proveedores WHERE activo = 1 ORDER BY nombre LIMIT 5000'), 'nombre')],
            'departamento' => ['Departamentos', array_column($this->db->select('SELECT nombre FROM departamentos ORDER BY nombre'), 'nombre')],
            'etapa' => ['Etapas', array_column($this->db->select('SELECT nombre FROM estado_proceso ORDER BY orden, id'), 'nombre')],
            'estado' => ['Estados', array_column($this->db->select('SELECT nombre FROM status_oferta ORDER BY orden, id'), 'nombre')],
            'moneda' => ['Monedas', array_column($this->db->select("SELECT codigo FROM monedas WHERE activa = 1 ORDER BY codigo = 'EUR' DESC, codigo"), 'codigo')],
        ];
        $listas['quien_oferta'] = $listas['comercial'];
        $cabeceras = [];
        $columnasValores = [];
        $rangos = [];
        $hojaValores = 'Valores válidos';
        foreach (['comercial', 'cliente', 'proveedor', 'departamento', 'etapa', 'estado', 'moneda'] as $n => $clave) {
            [$titulo, $valores] = $listas[$clave];
            $cabeceras[] = ['titulo' => $titulo, 'ancho' => 28];
            $columnasValores[] = $valores;
            $letra = XlsxWriter::columna($n + 1);
            $rangos[$clave] = "'{$hojaValores}'!\${$letra}\$2:\${$letra}\$" . max(2, count($valores) + 1);
        }
        $rangos['quien_oferta'] = $rangos['comercial'];
        $desplegables = [];
        foreach ($claves as $i => $clave) {
            if (isset($rangos[$clave]) && $listas[$clave][1] !== []) {
                $desplegables[$i] = $rangos[$clave];
            }
        }
        $filasValores = [];
        $max = max(array_map('count', $columnasValores));
        for ($i = 0; $i < $max; $i++) {
            $filasValores[] = array_map(static fn (array $col): ?string => $col[$i] ?? null, $columnasValores);
        }

        $xlsx = new XlsxWriter();
        $xlsx->hoja('Oportunidades', $columnas, [], $desplegables, ImportadorOportunidades::MAX_FILAS + 1);
        $xlsx->hoja('Instrucciones', [['titulo' => 'Columna', 'ancho' => 24], ['titulo' => 'Obligatoria', 'ancho' => 11], ['titulo' => 'Cómo rellenarla', 'ancho' => 90]],
            array_map(static fn (string $k): array => [Columnas::OPORTUNIDADES[$k][0], Columnas::OPORTUNIDADES[$k][3] ? 'Sí' : 'No', self::AYUDA[$k] ?? ''], $claves));
        $xlsx->hoja($hojaValores, $cabeceras, $filasValores);

        return new Response($xlsx->bytes(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="plantilla-oportunidades.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function subir(Request $request): Response
    {
        $this->requirePermission($request, 'oportunidades.crear');
        $upload = $request->files()['fichero'] ?? null;
        $error = (int) (is_array($upload) ? ($upload['error'] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE);
        $mensaje = match (true) {
            $error === UPLOAD_ERR_NO_FILE => 'Elige un fichero .xlsx o .csv.',
            $error === UPLOAD_ERR_INI_SIZE, $error === UPLOAD_ERR_FORM_SIZE => 'El fichero pesa demasiado (máximo 5 MB).',
            $error !== UPLOAD_ERR_OK => 'No se pudo recibir el fichero. Vuelve a intentarlo.',
            default => null,
        };
        $tmp = is_array($upload) ? (string) ($upload['tmp_name'] ?? '') : '';
        if ($mensaje === null && ($tmp === '' || !is_uploaded_file($tmp))) {
            $mensaje = 'No se pudo recibir el fichero. Vuelve a intentarlo.';
        }
        if ($mensaje === null && (int) filesize($tmp) > self::MAX_BYTES) {
            $mensaje = 'El fichero pesa demasiado (máximo 5 MB).';
        }
        if ($mensaje !== null) {
            return $this->index($request, $mensaje, 422);
        }
        $nombre = basename(str_replace('\\', '/', (string) ($upload['name'] ?? 'fichero')));
        try {
            $filas = LectorHojas::leer($nombre, (string) file_get_contents($tmp), ImportadorOportunidades::MAX_FILAS);
        } catch (SpreadsheetException $e) {
            return $this->index($request, $e->getMessage(), 422);
        }
        $token = $this->pendientes->guardar($this->userId($request), self::ENTIDAD, $nombre, $filas);
        $modo = $request->input('modo') === ImportadorOportunidades::ACTUALIZAR ? ImportadorOportunidades::ACTUALIZAR : ImportadorOportunidades::OMITIR;
        return $this->redirect($request, '/importar/oportunidades/' . $token, ['modo' => $modo]);
    }

    public function revisar(Request $request): Response
    {
        [$token, $pendiente] = $this->pendiente($request);
        $modo = $this->modo($request, (string) $request->query('modo', ''));
        return $this->vistaPrevia($request, $token, $pendiente, $modo, $this->analizar($request, $pendiente, $modo));
    }

    /** Las filas con error y su motivo, en Excel, para corregirlas y volver a importarlas. */
    public function errores(Request $request): Response
    {
        [, $pendiente] = $this->pendiente($request);
        $modo = $this->modo($request, (string) $request->query('modo', ''));
        $r = $this->analizar($request, $pendiente, $modo);
        $cabecera = $pendiente['filas'][0] ?? [];
        $ancho = max(count($cabecera), ...array_map('count', $pendiente['filas']));
        $columnas = [];
        for ($i = 0; $i < $ancho; $i++) {
            $columnas[] = ['titulo' => (string) ($cabecera[$i] ?? ''), 'ancho' => 16];
        }
        $columnas[] = ['titulo' => 'Errores (borra esta columna o déjala: se ignora)', 'ancho' => 80];
        $filas = [];
        foreach ($r->filas as $f) {
            if ($f['estado'] === ResultadoImportacion::ERROR) {
                $original = array_pad($pendiente['filas'][$f['fila'] - 1] ?? [], $ancho, null);
                $filas[] = [...$original, 'Fila ' . $f['fila'] . ': ' . implode(' ', $f['errores'])];
            }
        }
        $xlsx = new XlsxWriter();
        $xlsx->hoja('Oportunidades', $columnas, $filas);
        return new Response($xlsx->bytes(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="errores-' . date('Y-m-d') . '.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function confirmar(Request $request): Response
    {
        [$token, $pendiente] = $this->pendiente($request);
        $modo = $this->modo($request, (string) $request->input('modo', ''));
        $r = $this->analizar($request, $pendiente, $modo);
        if (!$r->importable()) {
            return $this->vistaPrevia($request, $token, $pendiente, $modo, $r, 422);
        }
        $hecho = $this->importador->aplicar($r, $this->usuario($request), $pendiente['fichero']);
        $this->pendientes->borrar($token);
        $this->audit($request, 'oportunidades.importadas', 'oportunidad', 'importacion', [
            'fichero' => $pendiente['fichero'], 'modo' => $modo, 'creadas' => $hecho['creadas'],
            'actualizadas' => $hecho['actualizadas'], 'omitidas' => $hecho['omitidas'], 'ids' => array_slice($hecho['ids'], 0, 500),
        ]);
        return $this->redirect($request, '/importar/oportunidades', [
            'hecho' => 1, 'creadas' => $hecho['creadas'], 'actualizadas' => $hecho['actualizadas'], 'omitidas' => $hecho['omitidas'],
        ]);
    }

    /** Ayuda de cada columna (hoja «Instrucciones» y pantalla). */
    public const AYUDA = [
        'nro_oferta' => 'Número único de la oferta (máx. 30 caracteres). Si ya existe, la fila se omite o actualiza la oportunidad, según elijas al importar.',
        'fecha_emision' => 'Fecha de Excel o texto dd/mm/aaaa.',
        'fecha_vencimiento' => 'Fecha de Excel o texto dd/mm/aaaa; no puede ser anterior a la emisión.',
        'referencia' => 'Descripción breve de la oferta (máx. 255 caracteres).',
        'cliente' => 'Nombre exacto del cliente (no distingue mayúsculas ni tildes). Debe existir: créalo o impórtalo antes.',
        'comercial' => 'Nombre y apellidos, o email, de un comercial del equipo.',
        'quien_oferta' => 'Comercial que prepara la oferta. Si se deja vacía, el mismo comercial.',
        'departamento' => 'Nombre o código del departamento.',
        'etapa' => 'Etapa del Kanban. Si se deja vacía, la primera.',
        'estado' => 'Estado de la oferta. Si se deja vacío, el primero «en curso».',
        'moneda' => 'Código ISO de una moneda activa (EUR, USD…). Si se deja vacía, EUR.',
        'monto_ofertado' => 'Número (1234,56). En la moneda de la fila.',
        'monto_aprobado' => 'Número. Importe aprobado si la oferta se ganó.',
        'monto_rechazado' => 'Número.',
        'monto_coste' => 'Número. Coste de la oferta (solo lo importa quien puede ver costes).',
        'tasa_eur' => 'Cuántas unidades de la moneda vale 1 €. Si se deja vacía, el tipo guardado del día de emisión (o el último).',
        'proveedor' => 'Nombre de un proveedor existente.',
        'centro_coste' => 'Texto (máx. 20).',
        'pedido_venta' => 'Texto (máx. 30).',
        'pedido_compra' => 'Texto (máx. 30).',
        'albaran_compra' => 'Texto (máx. 30).',
        'albaran_venta' => 'Texto (máx. 30).',
        'factura_venta' => 'Texto (máx. 30).',
        'observacion' => 'Texto libre.',
    ];

    // ---------------------------------------------------------------- Soporte

    /** @return array{0: string, 1: array{fichero: string, creado: int, filas: list<list<string|float|null>>}} */
    private function pendiente(Request $request): array
    {
        $this->requirePermission($request, 'oportunidades.crear');
        $token = (string) $request->attribute('token', '');
        $p = $this->pendientes->cargar($token, $this->userId($request), self::ENTIDAD)
            ?? throw new HttpException(404, 'Esta importación ya no existe o ha caducado: vuelve a subir el fichero.');
        return [$token, $p];
    }

    /** Actualizar exige poder editar; si no, siempre se omiten las existentes. */
    private function modo(Request $request, string $pedido): string
    {
        return $pedido === ImportadorOportunidades::ACTUALIZAR && $this->can($request, 'oportunidades.editar')
            ? ImportadorOportunidades::ACTUALIZAR : ImportadorOportunidades::OMITIR;
    }

    /** @param array{filas: list<list<string|float|null>>} $pendiente */
    private function analizar(Request $request, array $pendiente, string $modo): ResultadoImportacion
    {
        $alcance = $this->can($request, 'oportunidades.ver_todas') ? null : ($this->user($request)['vendedor_id'] ?? OportunidadRepository::SIN_ALCANCE);
        return $this->importador->analizar($pendiente['filas'], $alcance === null ? null : (int) $alcance, $this->can($request, 'oportunidades.ver_costes'), $modo);
    }

    /** @param array{fichero: string, creado: int, filas: list<mixed>} $pendiente */
    private function vistaPrevia(Request $request, string $token, array $pendiente, string $modo, ResultadoImportacion $r, int $status = 200): Response
    {
        // Primero los errores (todos), luego el resto hasta el máximo.
        $errores = array_values(array_filter($r->filas, static fn (array $f): bool => $f['estado'] === ResultadoImportacion::ERROR));
        $resto = array_values(array_filter($r->filas, static fn (array $f): bool => $f['estado'] !== ResultadoImportacion::ERROR));
        return $this->view->page($request, 'importar/revisar', [
            'token' => $token,
            'fichero' => $pendiente['fichero'],
            'modo' => $modo,
            'r' => $r,
            'filas' => [...$errores, ...array_slice($resto, 0, max(0, self::MAX_VISTA - count($errores)))],
            'ocultas' => max(0, count($resto) - max(0, self::MAX_VISTA - count($errores))),
            'puedeActualizar' => $this->can($request, 'oportunidades.editar'),
        ], ['title' => 'Revisar importación', 'active' => 'oportunidades', 'css' => ['importar.css']], $status);
    }

    /** @return list<array{titulo: string, obligatoria: bool, ayuda: string}> */
    private function columnasVisibles(Request $request): array
    {
        ['claves' => $claves] = Columnas::paraHoja(self::ENTIDAD, $this->can($request, 'oportunidades.ver_costes'));
        return array_map(static fn (string $k): array => ['titulo' => Columnas::OPORTUNIDADES[$k][0], 'obligatoria' => Columnas::OPORTUNIDADES[$k][3], 'ayuda' => self::AYUDA[$k] ?? ''], $claves);
    }
}
