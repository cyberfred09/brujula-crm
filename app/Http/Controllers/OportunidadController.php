<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\ClienteRepository;
use App\Domain\Crm\ComentarioRepository;
use App\Domain\Crm\DepartamentoRepository;
use App\Domain\Crm\Margen;
use App\Domain\Crm\MonedaRepository;
use App\Domain\Crm\Monedas;
use App\Domain\Crm\TipoCambioService;
use App\Domain\Crm\OportunidadRepository;
use App\Domain\Crm\ProveedorRepository;
use App\Domain\Crm\VendedorRepository;
use App\Http\CrmView;
use App\Http\FiltrosOportunidades;

defined('APP_ENTRY') || exit;

/**
 * Oportunidades: lista/Kanban, ficha, alta, edición, borrado y cambio de etapa (API).
 *
 * Permiso por ruta en routes.php; aquí se aplica además el ALCANCE: sin
 * `oportunidades.ver_todas`, solo las oportunidades donde el usuario (su vendedor vinculado)
 * figura como ofertante o comercial. Fuera de alcance se responde 404 (no se revela su existencia).
 */
final class OportunidadController extends CrmController
{
    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly OportunidadRepository $ops,
        private readonly ClienteRepository $clientes,
        private readonly ProveedorRepository $proveedores,
        private readonly VendedorRepository $vendedores,
        private readonly DepartamentoRepository $departamentos,
        private readonly TipoCambioService $tiposCambio,
        private readonly MonedaRepository $monedas,
        private readonly ComentarioRepository $comentarios,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        $filtros = FiltrosOportunidades::desde($request);
        $verCostes = $this->can($request, 'oportunidades.ver_costes');
        $oportunidades = $this->ops->listar($filtros, $this->alcance($request));
        $totales = ['ofertado' => 0.0, 'aprobado' => 0.0, 'rechazado' => 0.0, 'precio' => 0.0, 'coste' => 0.0, 'conCoste' => 0, 'sinTasa' => 0];
        foreach ($oportunidades as &$op) {
            $op['mg'] = Margen::calcular($op);
            $eur = static fn (mixed $v): ?float => Margen::aEur($v === null ? null : (float) $v, (string) $op['moneda'], $op['tasa_eur']);
            if ($op['moneda'] !== Monedas::BASE && $op['tasa_eur'] === null) {
                $totales['sinTasa']++;
                continue;
            }
            $totales['ofertado'] += (float) $eur($op['monto_ofertado']);
            $totales['aprobado'] += (float) $eur($op['monto_aprobado']);
            $totales['rechazado'] += (float) $eur($op['monto_rechazado']);
            if ($op['mg']['coste'] !== null && $op['mg']['precio'] !== null) {
                $totales['precio'] += (float) $eur($op['mg']['precio']);
                $totales['coste'] += (float) $eur($op['mg']['coste']);
                $totales['conCoste']++;
            }
        }
        unset($op);
        if (!$verCostes) {
            foreach ($oportunidades as &$op) {
                unset($op['mg'], $op['monto_coste']);
            }
            unset($op);
        }
        $procesos = $this->ops->estados();

        $kanbanData = [];
        foreach ($procesos as $p) {
            $kanbanData[$p['id']] = ['id' => $p['id'], 'nombre' => $p['nombre'], 'color' => $p['color'], 'items' => []];
        }
        // Sin etapa asignada → primera columna (así ninguna oportunidad queda oculta en el Kanban).
        $primera = $procesos[0]['id'] ?? null;
        foreach ($oportunidades as $op) {
            $pid = $op['estado_proceso_id'] ?? $primera;
            if ($pid !== null && isset($kanbanData[$pid])) {
                $kanbanData[$pid]['items'][] = $op;
            }
        }
        $countTotal = count($oportunidades);
        $countAceptadas = count(array_filter($oportunidades, static fn (array $o): bool => Margen::aceptada($o)));

        $puedeCrear = $this->can($request, 'oportunidades.crear');
        return $this->view->page($request, 'oportunidades/index', [
            'oportunidades' => $oportunidades,
            'kanbanData' => $kanbanData,
            'clientes' => $this->clientes->activos(),
            'comerciales' => array_map(static fn (array $v): array => ['id' => $v['id'], 'nombre' => $v['nombre_completo'], 'pais' => $v['pais_nombre']], $this->vendedores->activos()),
            'statuses' => $this->ops->statuses(),
            'procesos' => $procesos,
            'deptos_list' => $this->departamentos->todos(),
            'prov_list' => $this->proveedores->activos(),
            'totalOfertado' => $totales['ofertado'],
            'totalAprobado' => $totales['aprobado'],
            'totalRechazado' => $totales['rechazado'],
            'totales' => $totales,
            'verCostes' => $verCostes,
            'monedas' => $this->monedas->activas(),
            'countTotal' => $countTotal,
            'countAceptadas' => $countAceptadas,
            'tasaExito' => $countTotal > 0 ? round(100 * $countAceptadas / $countTotal, 1) : 0,
            'f_cliente' => $filtros['cliente'] ?? '', 'f_comercial' => $filtros['comercial'] ?? '',
            'f_status' => $filtros['status'] ?? '', 'f_proceso' => $filtros['proceso'] ?? '',
            'f_mes_ini' => substr((string) $filtros['desde'], 0, 7), 'f_mes_fin' => substr((string) $filtros['hasta'], 0, 7), 'f_buscar' => $filtros['buscar'],
            'vistaInicial' => $request->query('vista') === 'lista' ? 'list' : '',
        ], ['title' => 'Oportunidades', 'active' => 'oportunidades', 'js' => ['oportunidades.js'],
            'btnNuevo' => $puedeCrear ? ['label' => 'Nueva Oportunidad', 'modal' => '#modalOp'] : null]);
    }

    public function detalle(Request $request): Response
    {
        ['o' => $o, 'logs' => $logs, 'tiempos' => $tiempos, 'verCostes' => $verCostes, 'comentarios' => $comentarios] = $this->datosFicha($request);
        return $this->view->page($request, 'oportunidades/detalle', [
            'o' => $o, 'logs' => $logs, 'tiempos' => $tiempos, 'procesos' => $this->ops->estados(), 'comentarios' => $comentarios,
            'verCostes' => $verCostes, 'mg' => $verCostes ? Margen::calcular($o) : null,
        ], ['title' => (string) ($o['nro_oferta'] ?? 'Detalle'), 'active' => 'oportunidades', 'css' => ['oportunidad.css']]);
    }

    /** Ficha en una hoja A4 para imprimir o guardar como PDF (v2, con la plantilla de los informes). */
    public function imprimir(Request $request): Response
    {
        ['o' => $o, 'logs' => $logs, 'tiempos' => $tiempos, 'verCostes' => $verCostes, 'comentarios' => $comentarios] = $this->datosFicha($request);
        $this->audit($request, 'oportunidad.impresa', 'oportunidad', (int) $o['id']);
        $user = $this->user($request);
        return $this->view->standalone($request, 'informes/hoja', [
            'o' => $o, 'logs' => $logs, 'tiempos' => $tiempos, 'verCostes' => $verCostes, 'comentarios' => $comentarios,
            'mg' => $verCostes ? Margen::calcular($o) : null,
            'tipo' => 'ficha', 'parte' => 'ficha', 'horizontal' => false,
            'tituloInforme' => 'Oportunidad ' . $o['nro_oferta'],
            'periodo' => '', 'subtitulo' => (string) ($o['cliente'] ?? ''),
            'filtrosTexto' => [],
            'generadoPor' => (string) ($user['nombre_completo'] ?? $user['username'] ?? ''),
            'generadoEl' => date('d/m/Y H:i'),
            'volver' => '/oportunidades/' . (int) $o['id'],
        ]);
    }

    /**
     * Datos de la ficha con el alcance y los permisos de costes del usuario.
     *
     * @return array{o: array<string, mixed>, logs: list<array<string, mixed>>, tiempos: list<array<string, mixed>>, verCostes: bool, comentarios: list<array<string, mixed>>}
     */
    private function datosFicha(Request $request): array
    {
        $id = $this->id($request);
        $o = $this->ops->ficha($id, $this->alcance($request)) ?? throw new HttpException(404);
        $o = array_merge($o, (array) $this->ops->find($id));
        $verCostes = $this->can($request, 'oportunidades.ver_costes');
        $logs = $this->ops->historial($id);
        if (!$verCostes) {
            unset($o['monto_coste']);
            // El historial tampoco muestra los cambios de coste a quien no puede verlos.
            $logs = array_values(array_filter($logs, static fn (array $l): bool => $l['campo'] !== 'monto_coste'));
        }

        // Tiempo en cada etapa (de un cambio de proceso al siguiente; la actual, hasta ahora).
        $tiempos = [];
        $prevTime = null;
        $prevEtapa = null;
        foreach ($logs as $entry) {
            $esEtapa = in_array($entry['tipo_evento'], ['CAMBIO_PROCESO', 'CREACION'], true);
            if ($prevTime !== null && $esEtapa) {
                $h = (strtotime((string) $entry['created_at']) - strtotime($prevTime)) / 3600;
                $tiempos[] = ['etapa' => $prevEtapa, 'horas' => round($h, 1), 'dias' => round($h / 24, 1)];
            }
            if ($esEtapa) {
                $prevTime = (string) $entry['created_at'];
                $prevEtapa = $entry['proceso_nombre'];
            }
        }
        if ($prevTime !== null) {
            $h = (time() - strtotime($prevTime)) / 3600;
            $tiempos[] = ['etapa' => $o['estado_proceso'] ?? $prevEtapa, 'horas' => round($h, 1), 'dias' => round($h / 24, 1), 'actual' => true];
        }
        return ['o' => $o, 'logs' => $logs, 'tiempos' => $tiempos, 'verCostes' => $verCostes, 'comentarios' => $this->comentarios->deOportunidad($id)];
    }

    public function editar(Request $request): Response
    {
        $id = $this->id($request);
        $ficha = $this->ops->ficha($id, $this->alcance($request)) ?? throw new HttpException(404);
        // La vista no trae todas las columnas editables: se completan con la fila real.
        $o = array_merge($ficha, (array) $this->ops->find($id));
        return $this->view->page($request, 'oportunidades/editar', [
            'o' => $o, 'id' => $id,
            'clientes' => $this->clientes->activos(),
            'comerciales' => array_map(static fn (array $v): array => ['id' => $v['id'], 'nombre' => $v['nombre_completo'], 'pais' => $v['pais_nombre']], $this->vendedores->activos()),
            'statuses' => $this->ops->statuses(),
            'procesos' => $this->ops->estados(),
            'proveedores' => $this->proveedores->activos(),
            'deptos' => $this->departamentos->todos(),
            'monedas' => $this->monedas->activas((string) $o['moneda']),
            'verCostes' => $this->can($request, 'oportunidades.ver_costes'),
            'comentarios' => $this->comentarios->deOportunidad($id),
        ], ['title' => 'Editar · ' . $o['nro_oferta'], 'active' => 'oportunidades', 'css' => ['oportunidad.css']]);
    }

    public function crear(Request $request): Response
    {
        $data = $this->datos($request);
        $this->exigirAlcance($request, $data);
        if ($this->ops->existeNroOferta((string) $data['nro_oferta'])) {
            throw new HttpException(422, 'Ya existe una oportunidad con ese número de oferta.');
        }
        $data['anio'] = substr((string) ($data['fecha_emision'] ?? date('Y-m-d')), 0, 4);
        $data += $this->tipoCambio($data['moneda']);
        $id = $this->ops->crear($data, $this->usuario($request));
        $this->audit($request, 'oportunidad.created', 'oportunidad', $id, array_filter($data, static fn ($v): bool => $v !== null));
        return $this->redirect($request, '/oportunidades', ['ok' => 1]);
    }

    public function actualizar(Request $request): Response
    {
        $id = $this->id($request);
        if (!$this->ops->dentroDeAlcance($id, $this->alcance($request))) {
            throw new HttpException(404);
        }
        $antes = $this->ops->find($id) ?? throw new HttpException(404);
        $data = $this->datos($request, $antes);
        $comentario = $this->can($request, 'oportunidades.comentar') ? $this->textoComentario($request) : null;
        $this->exigirAlcance($request, $data);
        if ($this->ops->existeNroOferta((string) $data['nro_oferta'], $id)) {
            throw new HttpException(422, 'Ya existe otra oportunidad con ese número de oferta.');
        }
        $data['anio'] = $data['fecha_emision'] !== null ? substr($data['fecha_emision'], 0, 4) : null;
        if ($data['moneda'] !== $antes['moneda'] || ($data['moneda'] !== Monedas::BASE && $antes['tasa_eur'] === null)) {
            $data += $this->tipoCambio($data['moneda']);
        }
        $this->ops->actualizar($id, $data, $this->usuario($request));
        $this->audit($request, 'oportunidad.updated', 'oportunidad', $id, self::diff($antes, $data));
        if ($comentario !== null) {
            $this->guardarComentario($request, $id, $comentario);
        }
        return $this->redirect($request, '/oportunidades/' . $id, ['ok' => 1]);
    }

    /** Añade un comentario desde la ficha (solo se añaden: no se editan ni se borran). */
    public function comentar(Request $request): Response
    {
        $id = $this->id($request);
        if (!$this->ops->dentroDeAlcance($id, $this->alcance($request))) {
            throw new HttpException(404);
        }
        $texto = $this->textoComentario($request);
        if ($texto === null) {
            throw new HttpException(422, 'Escribe el comentario antes de guardarlo.');
        }
        $this->guardarComentario($request, $id, $texto);
        return $this->redirect($request, '/oportunidades/' . $id, ['ok' => 'comentario']);
    }

    private function textoComentario(Request $request): ?string
    {
        try {
            return ComentarioRepository::normalizar($request->input('comentario'));
        } catch (\DomainException $e) {
            throw new HttpException(422, $e->getMessage());
        }
    }

    private function guardarComentario(Request $request, int $id, string $texto): void
    {
        $user = $this->user($request);
        $autor = trim((string) ($user['nombre_completo'] ?? '')) ?: $this->usuario($request);
        $cid = $this->comentarios->crear($id, $this->userId($request), $autor, $texto);
        $this->audit($request, 'oportunidad.comentada', 'oportunidad', $id, ['comentario_id' => $cid, 'texto' => mb_substr($texto, 0, 500)]);
    }

    public function eliminar(Request $request): Response
    {
        $id = $this->id($request);
        if (!$this->ops->dentroDeAlcance($id, $this->alcance($request))) {
            throw new HttpException(404);
        }
        $op = $this->ops->find($id) ?? throw new HttpException(404);
        $this->ops->eliminar($id);
        $this->audit($request, 'oportunidad.deleted', 'oportunidad', $id, [
            'nro_oferta' => $op['nro_oferta'], 'referencia' => $op['referencia'], 'cliente_id' => $op['cliente_id'],
            'monto_ofertado' => $op['monto_ofertado'],
        ]);
        return $this->redirect($request, '/oportunidades', ['ok' => 'deleted']);
    }

    /** API del Kanban: POST JSON {estado_proceso_id} con cabecera X-CSRF-Token. */
    public function moverProceso(Request $request): Response
    {
        $id = $this->id($request);
        $body = json_decode($request->body(), true);
        $estado = is_array($body) && is_int($body['estado_proceso_id'] ?? null) ? $body['estado_proceso_id'] : 0;
        if ($estado < 1 || !$this->ops->existeEstado($estado)) {
            return Response::json(['success' => false, 'error' => 'Etapa no válida.'], 422);
        }
        if (!$this->ops->dentroDeAlcance($id, $this->alcance($request))) {
            return Response::json(['success' => false, 'error' => 'Oportunidad no encontrada.'], 404);
        }
        $antes = (int) ($this->ops->find($id)['estado_proceso_id'] ?? 0);
        if ($antes !== $estado) {
            $this->ops->moverProceso($id, $estado, $this->usuario($request));
            $this->audit($request, 'oportunidad.moved', 'oportunidad', $id, ['estado_proceso_id' => [$antes, $estado]]);
        }
        return Response::json(['success' => true, 'id' => $id, 'estado_proceso_id' => $estado, 'changed' => $antes !== $estado]);
    }

    // ---------------------------------------------------------------- Soporte

    /** null = ve todas; SIN_ALCANCE = ninguna; otro = id de su vendedor. */
    private function alcance(Request $request): ?int
    {
        if ($this->can($request, 'oportunidades.ver_todas')) {
            return null;
        }
        return $this->user($request)['vendedor_id'] ?? OportunidadRepository::SIN_ALCANCE;
    }

    /** Quien no ve todas solo puede crear/dejar oportunidades en las que figure él. */
    private function exigirAlcance(Request $request, array $data): void
    {
        $alcance = $this->alcance($request);
        if ($alcance === null) {
            return;
        }
        if ($alcance === OportunidadRepository::SIN_ALCANCE
            || ((int) $data['quien_oferta_id'] !== $alcance && (int) $data['comercial_id'] !== $alcance)) {
            throw new HttpException(422, 'Debes figurar como «quién oferta» o como comercial de la oportunidad.');
        }
    }

    /**
     * Tipo de cambio congelado para la oportunidad (1 EUR = tasa moneda). Sin conexión ni caché → null:
     * la oportunidad se guarda igual y el dashboard la señala como «sin tipo de cambio».
     *
     * @return array{tasa_eur: ?string, tasa_fecha: ?string}
     */
    private function tipoCambio(string $moneda): array
    {
        if ($moneda === Monedas::BASE) {
            return ['tasa_eur' => null, 'tasa_fecha' => null];
        }
        $t = $this->tiposCambio->tasa($moneda);
        return $t === null
            ? ['tasa_eur' => null, 'tasa_fecha' => null]
            : ['tasa_eur' => number_format($t['tasa'], 8, '.', ''), 'tasa_fecha' => $t['fecha']];
    }

    /** @return array<string, mixed> campos validados del formulario */
    private function datos(Request $request, ?array $actual = null): array
    {
        $data = [
            'nro_oferta' => self::text($request, 'nro_oferta', 30),
            'fecha_emision' => self::dateOrNull($request, 'fecha_emision'),
            'fecha_vencimiento' => self::dateOrNull($request, 'fecha_vencimiento'),
            'departamento_id' => self::text($request, 'departamento_id', 5),
            'referencia' => self::text($request, 'referencia', 255),
            'cliente_id' => self::intOrNull($request, 'cliente_id'),
            'quien_oferta_id' => self::intOrNull($request, 'quien_oferta_id'),
            'comercial_id' => self::intOrNull($request, 'comercial_id'),
            'monto_ofertado' => self::decimalOrNull($request, 'monto_ofertado'),
            'monto_aprobado' => self::decimalOrNull($request, 'monto_aprobado'),
            'monto_rechazado' => self::decimalOrNull($request, 'monto_rechazado'),
            'monto_coste' => self::decimalOrNull($request, 'monto_coste'),
            'moneda' => strtoupper((string) ($request->input('moneda') ?? Monedas::BASE)),
            'centro_coste' => self::text($request, 'centro_coste', 20),
            'status_oferta_id' => self::intOrNull($request, 'status_oferta_id'),
            'estado_proceso_id' => self::intOrNull($request, 'estado_proceso_id'),
            'proveedor_id' => self::intOrNull($request, 'proveedor_id'),
            'pedido_venta' => self::text($request, 'pedido_venta', 30),
            'pedido_compra' => self::text($request, 'pedido_compra', 30),
            'albaran_compra' => self::text($request, 'albaran_compra', 30),
            'albaran_venta' => self::text($request, 'albaran_venta', 30),
            'factura_venta' => self::text($request, 'factura_venta', 30),
            'observacion' => self::text($request, 'observacion', 5000),
        ];
        // Obligatorios (decisión F de la v2, los mismos que en la importación).
        $faltan = [];
        foreach (['nro_oferta' => 'número de oferta', 'fecha_emision' => 'fecha de emisión', 'fecha_vencimiento' => 'fecha de vencimiento',
            'referencia' => 'referencia', 'cliente_id' => 'cliente', 'comercial_id' => 'comercial'] as $campo => $nombre) {
            if ($data[$campo] === null) {
                $faltan[] = $nombre;
            }
        }
        if ($faltan !== []) {
            throw new HttpException(422, 'Faltan campos obligatorios: ' . implode(', ', $faltan) . '.');
        }
        if ($data['fecha_vencimiento'] < $data['fecha_emision']) {
            throw new HttpException(422, 'La fecha de vencimiento no puede ser anterior a la de emisión.');
        }
        // Moneda activa en Ajustes → Monedas, o la que ya tenía la oportunidad (aunque luego se desactivara).
        if ($data['moneda'] !== ($actual['moneda'] ?? null) && !$this->monedas->esActiva($data['moneda'])) {
            throw new HttpException(422, 'Moneda no admitida: actívala en Ajustes → Monedas.');
        }
        // Quien no ve costes tampoco los modifica (en una edición se conserva el valor actual).
        if (!$this->can($request, 'oportunidades.ver_costes')) {
            unset($data['monto_coste']);
        }
        $invalidas = $this->ops->referenciasInvalidas($data);
        if ($invalidas !== []) {
            throw new HttpException(422, 'Valores no válidos en: ' . implode(', ', $invalidas) . '.');
        }
        return $data;
    }
}
