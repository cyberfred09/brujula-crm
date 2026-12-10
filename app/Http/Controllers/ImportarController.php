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
use App\Domain\Datos\ImportadorDirectorio;
use App\Domain\Datos\ImportadorOportunidades;
use App\Domain\Datos\ResultadoImportacion;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/**
 * Importar desde Excel o CSV (V2-d oportunidades, V2-e directorio): plantilla → subir → vista
 * previa → confirmar, todo o nada (ADR 0017). Exige datos.importar (en la ruta) y el permiso de alta
 * de la entidad; actualizar las existentes exige además el de edición.
 */
final class ImportarController extends CrmController
{
    public const MAX_BYTES = 5 * 1024 * 1024;
    /** Filas que se muestran en la vista previa (las de error, siempre todas). */
    private const MAX_VISTA = 300;

    /**
     * Entidades importables, en el orden recomendado.
     * titulo, crear (permiso), editar (permiso), lista (ruta), identificador (columna de la vista previa),
     * auditoría [acción, tipo de entidad].
     */
    public const ENTIDADES = [
        'contactos' => ['titulo' => 'Contactos', 'crear' => 'contactos.gestionar', 'editar' => 'contactos.gestionar', 'lista' => '/contactos',
            'identificador' => 'Nombre', 'audit' => ['contactos.importados', 'contacto'], 'icono' => 'bi-person-lines-fill',
            'desc' => 'Personas de contacto de clientes y proveedores. Se reconocen por email (o por nombre si no tienen).'],
        'clientes' => ['titulo' => 'Clientes', 'crear' => 'clientes.gestionar', 'editar' => 'clientes.gestionar', 'lista' => '/clientes',
            'identificador' => 'Nombre', 'audit' => ['clientes.importados', 'cliente'], 'icono' => 'bi-building',
            'desc' => 'Se reconocen por NIF/CIF (o por nombre si no lo tienen). El contacto principal debe existir.'],
        'proveedores' => ['titulo' => 'Proveedores', 'crear' => 'proveedores.gestionar', 'editar' => 'proveedores.gestionar', 'lista' => '/proveedores',
            'identificador' => 'Nombre', 'audit' => ['proveedores.importados', 'proveedor'], 'icono' => 'bi-truck',
            'desc' => 'Igual que los clientes: por NIF/CIF o por nombre.'],
        'equipo' => ['titulo' => 'Equipo comercial', 'crear' => 'equipo.gestionar', 'editar' => 'equipo.gestionar', 'lista' => '/equipo',
            'identificador' => 'Nombre', 'audit' => ['vendedores.importados', 'vendedor'], 'icono' => 'bi-people',
            'desc' => 'Comerciales. Se reconocen por email (o por nombre y apellidos).'],
        'oportunidades' => ['titulo' => 'Oportunidades', 'crear' => 'oportunidades.crear', 'editar' => 'oportunidades.editar', 'lista' => '/oportunidades',
            'identificador' => 'Nº oferta', 'audit' => ['oportunidades.importadas', 'oportunidad'], 'icono' => 'bi-kanban',
            'desc' => 'Cliente y comercial deben existir: impórtalos antes. Se reconocen por nº de oferta.'],
    ];

    /** Ayuda de cada columna (hoja «Instrucciones» y pantalla). */
    public const AYUDA = [
        'nro_oferta' => 'Número único de la oferta (máx. 30 caracteres). Si ya existe, la fila se omite o actualiza la oportunidad, según elijas al importar.',
        'fecha_emision' => 'Fecha de Excel o texto dd/mm/aaaa.',
        'fecha_vencimiento' => 'Fecha de Excel o texto dd/mm/aaaa; no puede ser anterior a la emisión.',
        'referencia' => 'Descripción breve de la oferta (máx. 255 caracteres).',
        'cliente' => 'Nombre exacto del cliente (no distingue mayúsculas ni tildes). Debe existir: créalo o impórtalo antes.',
        'comercial' => 'Nombre y apellidos, o email, de un comercial del equipo.',
        'quien_oferta' => 'Comercial que prepara la oferta. Si se deja vacía, el mismo comercial.',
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
        // Directorio
        'nombre' => 'Nombre o razón social.',
        'nif' => 'NIF, CIF o identificación fiscal (letras y números; se ignoran espacios, puntos y guiones). Identifica el registro al volver a importar.',
        'apellidos' => 'Apellidos del comercial.',
        'direccion' => 'Texto (máx. 255).',
        'ciudad' => 'Texto (máx. 100).',
        'provincia' => 'Texto (máx. 100).',
        'codigo_postal' => 'Texto (máx. 15).',
        'pais' => 'Nombre o código ISO (ES, PT…) de un país dado de alta en Ajustes → Países.',
        'email' => 'Email válido.',
        'telefono' => 'Texto (máx. 50).',
        'contacto' => 'Contacto principal: email o nombre de un contacto existente (impórtalo antes en Contactos).',
        'contacto_email' => 'Email de contacto adicional (texto libre heredado).',
        'contacto_telefono' => 'Teléfono de contacto adicional (texto libre heredado).',
        'es_cliente' => 'Sí o No: aparece en la lista de contactos de clientes.',
        'es_proveedor' => 'Sí o No: aparece en la lista de contactos de proveedores.',
        'departamento' => 'Nombre o código del departamento.',
    ];

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly ImportadorOportunidades $oportunidades,
        private readonly ImportadorDirectorio $directorio,
        private readonly ImportacionesPendientes $pendientes,
        private readonly Connection $db,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    /** Página de inicio: qué se puede importar y en qué orden. */
    public function inicio(Request $request): Response
    {
        $entidades = array_filter(self::ENTIDADES, fn (array $e): bool => $this->can($request, $e['crear']));
        if ($entidades === []) {
            throw new HttpException(403);
        }
        return $this->view->page($request, 'importar/inicio', ['entidades' => $entidades],
            ['title' => 'Importar desde Excel', 'active' => '', 'css' => ['importar.css']]);
    }

    public function index(Request $request, ?string $error = null, int $status = 200): Response
    {
        [$entidad, $cfg] = $this->entidad($request);
        $hecho = $request->query('hecho') === '1' ? [
            'creadas' => max(0, (int) $request->query('creadas', 0)),
            'actualizadas' => max(0, (int) $request->query('actualizadas', 0)),
            'omitidas' => max(0, (int) $request->query('omitidas', 0)),
        ] : null;
        return $this->view->page($request, 'importar/formulario', [
            'entidad' => $entidad,
            'cfg' => $cfg,
            'columnas' => $this->columnasVisibles($request, $entidad),
            'puedeActualizar' => $this->can($request, $cfg['editar']),
            'soloSuyas' => $entidad === 'oportunidades' && !$this->can($request, 'oportunidades.ver_todas'),
            'error' => $error,
            'hecho' => $hecho,
            'maxFilas' => ImportadorOportunidades::MAX_FILAS,
        ], ['title' => 'Importar ' . mb_strtolower($cfg['titulo']), 'active' => ltrim($cfg['lista'], '/'), 'css' => ['importar.css']], $status);
    }

    public function plantilla(Request $request): Response
    {
        [$entidad] = $this->entidad($request);
        $verCostes = $this->can($request, 'oportunidades.ver_costes');
        ['claves' => $claves, 'columnas' => $columnas] = Columnas::paraHoja($entidad, $verCostes);
        $definicion = Columnas::de($entidad);
        foreach ($columnas as $i => $c) {
            if ($definicion[$claves[$i]][3]) {
                $columnas[$i]['titulo'] .= ' *';
            }
        }

        // Valores válidos (una columna por catálogo) para los desplegables y como referencia.
        $listas = $this->listas($entidad);
        $hojaValores = 'Valores válidos';
        $cabeceras = [];
        $columnasValores = [];
        $rangos = [];
        foreach (array_values(array_unique(array_map(static fn (array $l): string => $l[0], $listas))) as $n => $titulo) {
            $valores = array_values(array_filter($listas, static fn (array $l): bool => $l[0] === $titulo))[0][1];
            $cabeceras[] = ['titulo' => $titulo, 'ancho' => 28];
            $columnasValores[] = $valores;
            $letra = XlsxWriter::columna($n + 1);
            $rangos[$titulo] = "'{$hojaValores}'!\${$letra}\$2:\${$letra}\$" . max(2, count($valores) + 1);
        }
        $desplegables = [];
        foreach ($claves as $i => $clave) {
            if (isset($listas[$clave]) && $listas[$clave][1] !== []) {
                $desplegables[$i] = $rangos[$listas[$clave][0]];
            }
        }
        $filasValores = [];
        $max = $columnasValores === [] ? 0 : max(array_map('count', $columnasValores));
        for ($i = 0; $i < $max; $i++) {
            $filasValores[] = array_map(static fn (array $col): ?string => $col[$i] ?? null, $columnasValores);
        }

        $xlsx = new XlsxWriter();
        $xlsx->hoja(self::ENTIDADES[$entidad]['titulo'], $columnas, [], $desplegables, ImportadorOportunidades::MAX_FILAS + 1);
        $xlsx->hoja('Instrucciones', [['titulo' => 'Columna', 'ancho' => 24], ['titulo' => 'Obligatoria', 'ancho' => 11], ['titulo' => 'Cómo rellenarla', 'ancho' => 90]],
            array_map(static fn (string $k): array => [$definicion[$k][0], $definicion[$k][3] ? 'Sí' : 'No', self::ayuda($entidad, $k)], $claves));
        if ($cabeceras !== []) {
            $xlsx->hoja($hojaValores, $cabeceras, $filasValores);
        }
        return $this->xlsx($xlsx, 'plantilla-' . $entidad . '.xlsx');
    }

    public function subir(Request $request): Response
    {
        [$entidad] = $this->entidad($request);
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
        $token = $this->pendientes->guardar($this->userId($request), $entidad, $nombre, $filas);
        $modo = $request->input('modo') === ImportadorOportunidades::ACTUALIZAR ? ImportadorOportunidades::ACTUALIZAR : ImportadorOportunidades::OMITIR;
        return $this->redirect($request, '/importar/' . $entidad . '/' . $token, ['modo' => $modo]);
    }

    public function revisar(Request $request): Response
    {
        [$entidad, $token, $pendiente] = $this->pendiente($request);
        $modo = $this->modo($request, $entidad, (string) $request->query('modo', ''));
        return $this->vistaPrevia($request, $entidad, $token, $pendiente, $modo, $this->analizar($request, $entidad, $pendiente, $modo));
    }

    /** Las filas con error y su motivo, en Excel, para corregirlas y volver a importarlas. */
    public function errores(Request $request): Response
    {
        [$entidad, , $pendiente] = $this->pendiente($request);
        $modo = $this->modo($request, $entidad, (string) $request->query('modo', ''));
        $r = $this->analizar($request, $entidad, $pendiente, $modo);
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
        $xlsx->hoja(self::ENTIDADES[$entidad]['titulo'], $columnas, $filas);
        return $this->xlsx($xlsx, 'errores-' . $entidad . '-' . date('Y-m-d') . '.xlsx');
    }

    public function confirmar(Request $request): Response
    {
        [$entidad, $token, $pendiente] = $this->pendiente($request);
        $modo = $this->modo($request, $entidad, (string) $request->input('modo', ''));
        $r = $this->analizar($request, $entidad, $pendiente, $modo);
        if (!$r->importable()) {
            return $this->vistaPrevia($request, $entidad, $token, $pendiente, $modo, $r, 422);
        }
        if (!$this->pendientes->reclamar($token)) {
            throw new HttpException(409, 'Esta importación ya se está guardando o ya se guardó.');
        }
        try {
            $hecho = $entidad === 'oportunidades'
                ? $this->oportunidades->aplicar($r, $this->usuario($request), $pendiente['fichero'])
                : $this->directorio->aplicar($entidad, $r);
        } catch (\Throwable $e) {
            $this->pendientes->liberar($token);
            throw $e;
        }
        $this->pendientes->borrar($token);
        [$accion, $tipo] = self::ENTIDADES[$entidad]['audit'];
        $this->audit($request, $accion, $tipo, 'importacion', [
            'fichero' => $pendiente['fichero'], 'modo' => $modo, 'creadas' => $hecho['creadas'],
            'actualizadas' => $hecho['actualizadas'], 'omitidas' => $hecho['omitidas'], 'ids' => array_slice($hecho['ids'], 0, 500),
        ]);
        return $this->redirect($request, '/importar/' . $entidad, [
            'hecho' => 1, 'creadas' => $hecho['creadas'], 'actualizadas' => $hecho['actualizadas'], 'omitidas' => $hecho['omitidas'],
        ]);
    }

    // ---------------------------------------------------------------- Soporte

    /** @return array{0: string, 1: array<string, mixed>} */
    private function entidad(Request $request): array
    {
        $entidad = (string) $request->attribute('entidad', '');
        $cfg = self::ENTIDADES[$entidad] ?? throw new HttpException(404);
        $this->requirePermission($request, $cfg['crear']);
        return [$entidad, $cfg];
    }

    /** @return array{0: string, 1: string, 2: array{fichero: string, creado: int, filas: list<list<string|float|null>>}} */
    private function pendiente(Request $request): array
    {
        [$entidad] = $this->entidad($request);
        $token = (string) $request->attribute('token', '');
        $p = $this->pendientes->cargar($token, $this->userId($request), $entidad)
            ?? throw new HttpException(404, 'Esta importación ya no existe o ha caducado: vuelve a subir el fichero.');
        return [$entidad, $token, $p];
    }

    /** Actualizar exige poder editar; si no, siempre se omiten las existentes. */
    private function modo(Request $request, string $entidad, string $pedido): string
    {
        return $pedido === ImportadorOportunidades::ACTUALIZAR && $this->can($request, self::ENTIDADES[$entidad]['editar'])
            ? ImportadorOportunidades::ACTUALIZAR : ImportadorOportunidades::OMITIR;
    }

    /** @param array{filas: list<list<string|float|null>>} $pendiente */
    private function analizar(Request $request, string $entidad, array $pendiente, string $modo): ResultadoImportacion
    {
        if ($entidad !== 'oportunidades') {
            return $this->directorio->analizar($entidad, $pendiente['filas'], $modo);
        }
        $alcance = $this->can($request, 'oportunidades.ver_todas') ? null : ($this->user($request)['vendedor_id'] ?? OportunidadRepository::SIN_ALCANCE);
        return $this->oportunidades->analizar($pendiente['filas'], $alcance === null ? null : (int) $alcance, $this->can($request, 'oportunidades.ver_costes'), $modo);
    }

    /** @param array{fichero: string, creado: int, filas: list<mixed>} $pendiente */
    private function vistaPrevia(Request $request, string $entidad, string $token, array $pendiente, string $modo, ResultadoImportacion $r, int $status = 200): Response
    {
        $cfg = self::ENTIDADES[$entidad];
        // Primero los errores (todos), luego el resto hasta el máximo.
        $errores = array_values(array_filter($r->filas, static fn (array $f): bool => $f['estado'] === ResultadoImportacion::ERROR));
        $resto = array_values(array_filter($r->filas, static fn (array $f): bool => $f['estado'] !== ResultadoImportacion::ERROR));
        $hueco = max(0, self::MAX_VISTA - count($errores));
        return $this->view->page($request, 'importar/revisar', [
            'entidad' => $entidad,
            'cfg' => $cfg,
            'resumen' => $entidad === 'oportunidades' ? ['cliente' => 'Cliente', 'comercial' => 'Comercial', 'referencia' => 'Referencia'] : ImportadorDirectorio::RESUMEN[$entidad],
            'token' => $token,
            'fichero' => $pendiente['fichero'],
            'modo' => $modo,
            'r' => $r,
            'filas' => [...$errores, ...array_slice($resto, 0, $hueco)],
            'ocultas' => max(0, count($resto) - $hueco),
            'puedeActualizar' => $this->can($request, $cfg['editar']),
        ], ['title' => 'Revisar importación', 'active' => ltrim($cfg['lista'], '/'), 'css' => ['importar.css']], $status);
    }

    /** @return list<array{titulo: string, obligatoria: bool, ayuda: string}> */
    private function columnasVisibles(Request $request, string $entidad): array
    {
        ['claves' => $claves] = Columnas::paraHoja($entidad, $this->can($request, 'oportunidades.ver_costes'));
        $def = Columnas::de($entidad);
        return array_map(static fn (string $k): array => ['titulo' => $def[$k][0], 'obligatoria' => $def[$k][3], 'ayuda' => self::ayuda($entidad, $k)], $claves);
    }

    private static function ayuda(string $entidad, string $clave): string
    {
        return match (true) {
            $clave === 'departamento' && $entidad === 'oportunidades' => 'Nombre o código del departamento.',
            $clave === 'nombre' && $entidad === 'clientes' => 'Nombre o razón social. Sin NIF/CIF, un cliente existente se reconoce por su nombre.',
            $clave === 'nombre' && $entidad === 'proveedores' => 'Nombre o razón social. Sin NIF/CIF, un proveedor existente se reconoce por su nombre.',
            $clave === 'nombre' && $entidad === 'equipo' => 'Nombre del comercial (máx. 100).',
            $clave === 'email' && $entidad === 'equipo' => 'Email del comercial. Identifica al comercial al volver a importar.',
            $clave === 'email' && $entidad === 'contactos' => 'Email del contacto. Identifica al contacto al volver a importar.',
            default => self::AYUDA[$clave] ?? '',
        };
    }

    /**
     * Desplegables de la plantilla: clave de columna => [título en «Valores válidos», valores].
     *
     * @return array<string, array{0: string, 1: list<string>}>
     */
    private function listas(string $entidad): array
    {
        $col = fn (string $sql): array => array_map('strval', array_column($this->db->select($sql), 'v'));
        $paises = ['Países', $col('SELECT nombre AS v FROM paises WHERE activo = 1 ORDER BY nombre')];
        $departamentos = ['Departamentos', $col('SELECT nombre AS v FROM departamentos ORDER BY nombre')];
        $siNo = ['Sí / No', ['Sí', 'No']];
        return match ($entidad) {
            'contactos' => ['es_cliente' => $siNo, 'es_proveedor' => $siNo],
            'clientes' => ['pais' => $paises, 'contacto' => ['Contactos de clientes', $col('SELECT nombre AS v FROM contactos WHERE es_cliente = 1 ORDER BY nombre LIMIT 5000')]],
            'proveedores' => ['pais' => $paises, 'contacto' => ['Contactos de proveedores', $col('SELECT nombre AS v FROM contactos WHERE es_proveedor = 1 ORDER BY nombre LIMIT 5000')]],
            'equipo' => ['departamento' => $departamentos, 'pais' => $paises],
            default => (function () use ($col, $departamentos): array {
                $comerciales = ['Comerciales', $col("SELECT TRIM(CONCAT(nombre, ' ', COALESCE(apellidos, ''))) AS v FROM vendedores WHERE activo = 1 ORDER BY nombre, apellidos LIMIT 2000")];
                return [
                    'comercial' => $comerciales,
                    'quien_oferta' => $comerciales,
                    'cliente' => ['Clientes', $col('SELECT nombre AS v FROM clientes WHERE activo = 1 ORDER BY nombre LIMIT 5000')],
                    'proveedor' => ['Proveedores', $col('SELECT nombre AS v FROM proveedores WHERE activo = 1 ORDER BY nombre LIMIT 5000')],
                    'departamento' => $departamentos,
                    'etapa' => ['Etapas', $col('SELECT nombre AS v FROM estado_proceso ORDER BY orden, id')],
                    'estado' => ['Estados', $col('SELECT nombre AS v FROM status_oferta ORDER BY orden, id')],
                    'moneda' => ['Monedas', $col("SELECT codigo AS v FROM monedas WHERE activa = 1 ORDER BY codigo = 'EUR' DESC, codigo")],
                ];
            })(),
        };
    }

    private function xlsx(XlsxWriter $xlsx, string $nombre): Response
    {
        return new Response($xlsx->bytes(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $nombre . '"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
