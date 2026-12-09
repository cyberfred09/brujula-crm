<?php
declare(strict_types=1);

namespace App\Domain\Datos;

use App\Core\Database\Connection;
use App\Domain\Crm\HistorialOportunidad;
use App\Domain\Crm\Monedas;
use App\Domain\Crm\OportunidadRepository;
use App\Domain\Crm\TipoCambioService;

defined('APP_ENTRY') || exit;

/**
 * Importación de oportunidades desde una hoja (V2-d, docs/especificaciones/v2-informes-e-importacion.md §4).
 *
 * analizar() valida cada fila sin guardar nada (vista previa); aplicar() guarda todo en una transacción
 * y solo si no hay ningún error (todo o nada). Reglas:
 * - Obligatorias: nº de oferta, fechas de emisión y vencimiento, referencia, cliente y comercial.
 * - Cliente, comercial, proveedor, etapa y estado se buscan por nombre sin distinguir mayúsculas ni
 *   tildes (el comercial también por email); si no existen, la fila es un error (decisión C).
 * - Nº de oferta que ya existe: se omite, o se actualiza si se elige ese modo (decisión D). Al
 *   actualizar, una celda vacía conserva el valor actual.
 * - Sin oportunidades.ver_todas: solo oportunidades en las que el usuario figure como comercial o
 *   como quién oferta. Sin ver_costes, la columna Coste se ignora.
 * - Tipo de cambio: el de la hoja; si no, el guardado del día de emisión o el último (sin descargar).
 */
final class ImportadorOportunidades
{
    public const OMITIR = 'omitir';
    public const ACTUALIZAR = 'actualizar';
    public const MAX_FILAS = 5000;

    /** Otros encabezados aceptados (ya normalizados con Texto::clave). */
    private const ALIAS = [
        'nro_oferta' => ['nro oferta', 'n oferta', 'no oferta', 'numero de oferta', 'num oferta', 'oferta', 'nº', 'n° oferta'],
        'fecha_emision' => ['emision', 'fecha emision', 'fecha'],
        'fecha_vencimiento' => ['vencimiento', 'fecha vencimiento', 'vence'],
        'comercial' => ['vendedor', 'comercial responsable'],
        'quien_oferta' => ['quien oferta', 'preparada por'],
        'monto_ofertado' => ['importe', 'ofertado', 'monto ofertado'],
        'monto_aprobado' => ['aprobado', 'monto aprobado'],
        'monto_rechazado' => ['rechazado', 'monto rechazado'],
        'monto_coste' => ['monto coste', 'coste'],
        'tasa_eur' => ['tipo de cambio', 'tasa'],
        'etapa' => ['proceso', 'estado del proceso', 'etapa del proceso'],
        'estado' => ['estado oferta', 'estado de la oferta', 'status'],
        'observacion' => ['observacion', 'notas'],
    ];

    /** Longitud máxima de los textos (columnas de la tabla). */
    private const MAX_TEXTO = ['nro_oferta' => 30, 'referencia' => 255, 'centro_coste' => 20, 'pedido_venta' => 30, 'pedido_compra' => 30,
        'albaran_compra' => 30, 'albaran_venta' => 30, 'factura_venta' => 30, 'observacion' => 5000];

    /** @var array<string, array<string, list<int|string>>> catálogo => clave => ids */
    private array $mapas = [];
    private ?int $etapaInicial = null;
    private ?int $estadoInicial = null;
    /** @var array<string, true> */
    private array $monedas = [];

    public function __construct(
        private readonly Connection $db,
        private readonly TipoCambioService $tipos,
    ) {
    }

    /**
     * @param list<list<string|float|null>> $hoja filas leídas (la primera es la cabecera)
     * @param ?int $alcance null = todo el equipo; id de vendedor; OportunidadRepository::SIN_ALCANCE
     */
    public function analizar(array $hoja, ?int $alcance, bool $verCostes, string $modo): ResultadoImportacion
    {
        $r = new ResultadoImportacion();
        $modo = $modo === self::ACTUALIZAR ? self::ACTUALIZAR : self::OMITIR;
        if ($hoja === []) {
            $r->errores[] = 'La hoja está vacía.';
            return $r;
        }
        $indice = $this->cabecera($hoja[0], $verCostes, $r);
        if ($r->errores !== []) {
            return $r;
        }
        if (count($hoja) < 2) {
            $r->errores[] = 'La hoja solo tiene la fila de títulos: añade una oportunidad por fila debajo.';
            return $r;
        }
        if ($alcance === OportunidadRepository::SIN_ALCANCE) {
            $r->errores[] = 'Tu usuario no está vinculado a ningún comercial del equipo: pide a un administrador que lo vincule para poder importar.';
            return $r;
        }
        $this->cargarCatalogos();
        $nros = [];
        foreach (array_slice($hoja, 1) as $fila) {
            $nro = Texto::texto($fila[$indice['nro_oferta']] ?? null);
            if ($nro !== null) {
                $nros[] = $nro;
            }
        }
        $existentes = $this->existentes($nros);

        $vistos = [];
        foreach (array_slice($hoja, 1) as $i => $fila) {
            $num = $i + 2; // número de fila en Excel (la 1 es la cabecera)
            $celda = static fn (string $clave): mixed => isset($indice[$clave]) ? ($fila[$indice[$clave]] ?? null) : null;
            if (array_filter($fila, static fn (mixed $v): bool => Texto::texto($v) !== null) === []) {
                continue; // fila en blanco
            }
            $r->filas[] = $this->fila($num, $celda, $indice, $existentes, $vistos, $alcance, $verCostes, $modo);
        }
        if ($r->filas === []) {
            $r->errores[] = 'La hoja no tiene ninguna oportunidad debajo de los títulos.';
        }
        return $r;
    }

    /**
     * Guarda todas las filas nuevas y actualizadas en una transacción. Exige un análisis sin errores.
     *
     * @return array{creadas: int, actualizadas: int, omitidas: int, ids: list<int>}
     */
    public function aplicar(ResultadoImportacion $r, string $usuario, string $fichero): array
    {
        if (!$r->importable()) {
            throw new \LogicException('La importación tiene errores: no se guarda nada.');
        }
        return $this->db->transaction(function (Connection $db) use ($r, $usuario, $fichero): array {
            $historial = new HistorialOportunidad($db);
            $nota = mb_substr('Importada desde Excel (' . $fichero . ')', 0, 250);
            $out = ['creadas' => 0, 'actualizadas' => 0, 'omitidas' => $r->cuenta(ResultadoImportacion::OMITIDA), 'ids' => []];
            foreach ($r->filas as $f) {
                if ($f['estado'] === ResultadoImportacion::NUEVA) {
                    $id = (int) $db->insert('oportunidades', $f['datos']);
                    $historial->creacion($id, $usuario, $nota);
                    $out['creadas']++;
                    $out['ids'][] = $id;
                } elseif ($f['estado'] === ResultadoImportacion::ACTUALIZA && $f['id'] !== null && $f['datos'] !== []) {
                    $antes = $historial->estado($f['id']);
                    $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($f['datos'])));
                    $db->execute("UPDATE oportunidades SET {$sets}, updated_at = NOW() WHERE id = ?", [...array_values($f['datos']), $f['id']]);
                    if ($antes !== null) {
                        $historial->cambios($antes, $usuario, 'Actualizada desde Excel (' . mb_substr($fichero, 0, 200) . ')');
                    }
                    $out['actualizadas']++;
                    $out['ids'][] = $f['id'];
                }
            }
            return $out;
        });
    }

    /**
     * Encabezados → índice de columna. Errores si faltan obligatorias o hay repetidas.
     *
     * @param list<string|float|null> $titulos
     * @return array<string, int>
     */
    private function cabecera(array $titulos, bool $verCostes, ResultadoImportacion $r): array
    {
        $porClave = [];
        foreach (Columnas::OPORTUNIDADES as $clave => [$titulo]) {
            foreach ([Texto::clave($titulo), Texto::clave(str_replace('_', ' ', $clave)), ...(self::ALIAS[$clave] ?? [])] as $alias) {
                $porClave[$alias] ??= $clave;
            }
        }
        $indice = [];
        $ignoradas = [];
        foreach ($titulos as $i => $t) {
            $texto = Texto::texto($t);
            if ($texto === null) {
                continue;
            }
            $clave = $porClave[Texto::clave(rtrim($texto, ' *'))] ?? null;
            if ($clave === null) {
                $ignoradas[] = $texto;
            } elseif (isset($indice[$clave])) {
                $r->errores[] = 'La columna «' . Columnas::OPORTUNIDADES[$clave][0] . '» aparece dos veces.';
            } else {
                $indice[$clave] = $i;
            }
        }
        $faltan = [];
        foreach (Columnas::OPORTUNIDADES as $clave => [$titulo, , , $obligatoria]) {
            if ($obligatoria && !isset($indice[$clave])) {
                $faltan[] = '«' . $titulo . '»';
            }
        }
        if ($faltan !== []) {
            $r->errores[] = 'Faltan columnas obligatorias: ' . implode(', ', $faltan) . '. Usa la plantilla: la primera fila debe tener los títulos.';
        }
        if ($ignoradas !== []) {
            $r->avisos[] = 'Se ignoran las columnas que no reconozco: ' . implode(', ', array_map(static fn (string $c): string => '«' . $c . '»', array_slice($ignoradas, 0, 10)))
                . (count($ignoradas) > 10 ? '…' : '') . '.';
        }
        if (!$verCostes && isset($indice['monto_coste'])) {
            unset($indice['monto_coste']);
            $r->avisos[] = 'Se ignora la columna «Coste»: tu rol no puede ver ni modificar costes.';
        }
        return $indice;
    }

    /**
     * @param callable(string): mixed $celda
     * @param array<string, int> $indice
     * @param array<string, array<string, mixed>> $existentes nro en minúsculas => fila actual
     * @param array<string, int> $vistos nro en minúsculas => fila donde apareció
     * @return array{fila: int, estado: string, errores: list<string>, notas: list<string>, nro: ?string, resumen: array<string, ?string>, datos: array<string, mixed>, id: ?int}
     */
    private function fila(int $num, callable $celda, array $indice, array $existentes, array &$vistos, ?int $alcance, bool $verCostes, string $modo): array
    {
        $errores = [];
        $notas = [];
        $titulo = static fn (string $k): string => '«' . Columnas::OPORTUNIDADES[$k][0] . '»';
        $d = [];

        // Textos
        foreach (['nro_oferta', 'referencia', 'centro_coste', 'pedido_venta', 'pedido_compra', 'albaran_compra', 'albaran_venta', 'factura_venta', 'observacion'] as $k) {
            $v = Texto::texto($celda($k));
            if ($v !== null && mb_strlen($v) > self::MAX_TEXTO[$k]) {
                $errores[] = $titulo($k) . ' es demasiado largo (máximo ' . self::MAX_TEXTO[$k] . ' caracteres).';
            }
            $d[$k] = $v;
        }
        $nro = $d['nro_oferta'];
        $claveNro = $nro === null ? null : mb_strtolower($nro);
        if ($claveNro !== null && isset($vistos[$claveNro])) {
            $errores[] = "El nº de oferta {$nro} ya aparece en la fila {$vistos[$claveNro]}.";
        } elseif ($claveNro !== null) {
            $vistos[$claveNro] = $num;
        }

        // Fechas
        foreach (['fecha_emision', 'fecha_vencimiento'] as $k) {
            $f = Texto::fecha($celda($k));
            if ($f === false) {
                $errores[] = $titulo($k) . ' no es una fecha válida («' . Texto::texto($celda($k)) . '»): usa dd/mm/aaaa.';
                $f = null;
            }
            $d[$k] = $f;
        }
        if ($d['fecha_emision'] !== null && $d['fecha_vencimiento'] !== null && $d['fecha_vencimiento'] < $d['fecha_emision']) {
            $errores[] = 'La fecha de vencimiento es anterior a la de emisión.';
        }

        // Referencias por nombre
        $resolver = function (string $k, string $catalogo, string $que) use ($celda, &$errores): int|string|null {
            $v = Texto::texto($celda($k));
            if ($v === null) {
                return null;
            }
            $ids = $this->mapas[$catalogo][Texto::clave($v)] ?? [];
            if (count($ids) === 1) {
                return $ids[0];
            }
            $errores[] = $ids === [] ? "{$que} «{$v}» no existe" . (in_array($catalogo, ['clientes', 'proveedores', 'vendedores'], true) ? ': créalo antes o impórtalo primero.' : '.')
                : "Hay varios registros llamados «{$v}» en {$catalogo}: renombra uno" . ($catalogo === 'vendedores' ? ' o usa su email.' : '.');
            return null;
        };
        $d['cliente_id'] = $resolver('cliente', 'clientes', 'El cliente');
        $d['comercial_id'] = $resolver('comercial', 'vendedores', 'El comercial');
        $d['quien_oferta_id'] = $resolver('quien_oferta', 'vendedores', 'El comercial que prepara la oferta');
        $d['proveedor_id'] = $resolver('proveedor', 'proveedores', 'El proveedor');
        $dep = $resolver('departamento', 'departamentos', 'El departamento');
        $d['departamento_id'] = $dep === null ? null : (string) $dep;
        $d['estado_proceso_id'] = $resolver('etapa', 'etapas', 'La etapa');
        $d['status_oferta_id'] = $resolver('estado', 'estados', 'El estado');

        // Obligatorias (vacías)
        foreach (['nro_oferta', 'fecha_emision', 'fecha_vencimiento', 'referencia', 'cliente', 'comercial'] as $k) {
            $valor = Texto::texto($celda($k));
            if ($valor === null) {
                $errores[] = 'Falta ' . $titulo($k) . '.';
            }
        }

        // Moneda e importes
        $moneda = Texto::texto($celda('moneda'));
        $d['moneda'] = $moneda === null ? null : strtoupper($moneda);
        if ($d['moneda'] !== null && !isset($this->monedas[$d['moneda']])) {
            $errores[] = "La moneda «{$moneda}» no está activa: actívala en Ajustes → Monedas (usa el código ISO, p. ej. USD).";
        }
        foreach (['monto_ofertado', 'monto_aprobado', 'monto_rechazado', 'monto_coste', 'tasa_eur'] as $k) {
            if ($k === 'monto_coste' && !$verCostes) {
                continue;
            }
            $n = Texto::numero($celda($k));
            if ($n === false) {
                $errores[] = $titulo($k) . ' no es un número («' . Texto::texto($celda($k)) . '»).';
                $n = null;
            } elseif ($n !== null && $n < 0) {
                $errores[] = $titulo($k) . ' no puede ser negativo.';
                $n = null;
            } elseif ($k === 'tasa_eur' && $n !== null && $n == 0.0) {
                $errores[] = $titulo($k) . ' no puede ser 0.';
                $n = null;
            }
            $d[$k] = $n === null ? null : number_format($n, $k === 'tasa_eur' ? 8 : 2, '.', '');
        }

        // Alcance
        if ($alcance !== null && $d['comercial_id'] !== null && $d['comercial_id'] !== $alcance && ($d['quien_oferta_id'] ?? null) !== $alcance) {
            $errores[] = 'Solo puedes importar oportunidades en las que figures como comercial o como quien prepara la oferta.';
        }

        $existente = $claveNro === null ? null : ($existentes[$claveNro] ?? null);
        $id = $existente === null ? null : (int) $existente['id'];
        $resumen = ['cliente' => Texto::texto($celda('cliente')), 'comercial' => Texto::texto($celda('comercial')), 'referencia' => $d['referencia']];

        if ($existente !== null && $modo === self::OMITIR) {
            return ['fila' => $num, 'estado' => ResultadoImportacion::OMITIDA, 'errores' => [], 'notas' => ['Ya existe: se deja como está.'],
                'nro' => $nro, 'resumen' => $resumen, 'datos' => [], 'id' => $id];
        }
        if ($existente !== null && $alcance !== null && (int) $existente['comercial_id'] !== $alcance && (int) $existente['quien_oferta_id'] !== $alcance) {
            $errores[] = 'Ya existe una oportunidad con ese número que no es tuya.';
        }
        if ($errores !== []) {
            return ['fila' => $num, 'estado' => ResultadoImportacion::ERROR, 'errores' => $errores, 'notas' => [], 'nro' => $nro,
                'resumen' => $resumen, 'datos' => [], 'id' => $id];
        }

        if ($existente === null) {
            $datos = $this->datosNuevos($d, $notas);
            return ['fila' => $num, 'estado' => ResultadoImportacion::NUEVA, 'errores' => [], 'notas' => $notas, 'nro' => $nro,
                'resumen' => $resumen, 'datos' => $datos, 'id' => null];
        }
        $datos = $this->datosActualizados($d, $indice, $existente, $notas);
        if ($datos === []) {
            return ['fila' => $num, 'estado' => ResultadoImportacion::OMITIDA, 'errores' => [], 'notas' => ['Ya está igual: sin cambios.'],
                'nro' => $nro, 'resumen' => $resumen, 'datos' => [], 'id' => $id];
        }
        return ['fila' => $num, 'estado' => ResultadoImportacion::ACTUALIZA, 'errores' => [], 'notas' => $notas, 'nro' => $nro,
            'resumen' => $resumen, 'datos' => $datos, 'id' => $id];
    }

    /**
     * @param array<string, mixed> $d
     * @param list<string> $notas
     * @return array<string, mixed>
     */
    private function datosNuevos(array $d, array &$notas): array
    {
        $moneda = $d['moneda'] ?? Monedas::BASE;
        $datos = [
            'nro_oferta' => $d['nro_oferta'], 'fecha_emision' => $d['fecha_emision'], 'fecha_vencimiento' => $d['fecha_vencimiento'],
            'anio' => substr((string) $d['fecha_emision'], 0, 4), 'referencia' => $d['referencia'],
            'cliente_id' => $d['cliente_id'], 'comercial_id' => $d['comercial_id'], 'quien_oferta_id' => $d['quien_oferta_id'] ?? $d['comercial_id'],
            'departamento_id' => $d['departamento_id'], 'proveedor_id' => $d['proveedor_id'],
            'estado_proceso_id' => $d['estado_proceso_id'] ?? $this->etapaInicial,
            'status_oferta_id' => $d['status_oferta_id'] ?? $this->estadoInicial,
            'moneda' => $moneda,
            'monto_ofertado' => $d['monto_ofertado'], 'monto_aprobado' => $d['monto_aprobado'], 'monto_rechazado' => $d['monto_rechazado'],
            'centro_coste' => $d['centro_coste'], 'pedido_venta' => $d['pedido_venta'], 'pedido_compra' => $d['pedido_compra'],
            'albaran_compra' => $d['albaran_compra'], 'albaran_venta' => $d['albaran_venta'], 'factura_venta' => $d['factura_venta'],
            'observacion' => $d['observacion'],
        ];
        if (array_key_exists('monto_coste', $d)) {
            $datos['monto_coste'] = $d['monto_coste'];
        }
        $datos += $this->tasa($moneda, $d['tasa_eur'] ?? null, (string) $d['fecha_emision'], $notas);
        return $datos;
    }

    /**
     * Solo las columnas presentes en la hoja y con valor: una celda vacía conserva el valor actual.
     * El nº de oferta es la clave: no se reescribe (p. ej. para no cambiarle las mayúsculas).
     *
     * @param array<string, mixed> $d
     * @param array<string, int> $indice
     * @param array<string, mixed> $actual
     * @param list<string> $notas
     * @return array<string, mixed> campos que cambian
     */
    private function datosActualizados(array $d, array $indice, array $actual, array &$notas): array
    {
        $columnas = [
            'fecha_emision' => 'fecha_emision', 'fecha_vencimiento' => 'fecha_vencimiento', 'referencia' => 'referencia',
            'cliente' => 'cliente_id', 'comercial' => 'comercial_id', 'quien_oferta' => 'quien_oferta_id', 'departamento' => 'departamento_id',
            'proveedor' => 'proveedor_id', 'etapa' => 'estado_proceso_id', 'estado' => 'status_oferta_id', 'moneda' => 'moneda',
            'monto_ofertado' => 'monto_ofertado', 'monto_aprobado' => 'monto_aprobado', 'monto_rechazado' => 'monto_rechazado', 'monto_coste' => 'monto_coste',
            'centro_coste' => 'centro_coste', 'pedido_venta' => 'pedido_venta', 'pedido_compra' => 'pedido_compra', 'albaran_compra' => 'albaran_compra',
            'albaran_venta' => 'albaran_venta', 'factura_venta' => 'factura_venta', 'observacion' => 'observacion',
        ];
        $cambios = [];
        foreach ($columnas as $col => $campo) {
            if (!isset($indice[$col]) || !array_key_exists($campo, $d) || $d[$campo] === null) {
                continue;
            }
            if ((string) $d[$campo] !== (string) ($actual[$campo] ?? '')) {
                $cambios[$campo] = $d[$campo];
            }
        }
        if (isset($cambios['fecha_emision'])) {
            $cambios['anio'] = substr((string) $cambios['fecha_emision'], 0, 4);
        }
        $moneda = (string) ($cambios['moneda'] ?? $actual['moneda']);
        $tasaHoja = $d['tasa_eur'] ?? null;
        if ($tasaHoja !== null && $moneda !== Monedas::BASE && (string) $tasaHoja !== (string) $actual['tasa_eur']) {
            $cambios += $this->tasa($moneda, $tasaHoja, (string) ($cambios['fecha_emision'] ?? $actual['fecha_emision'] ?? date('Y-m-d')), $notas);
        } elseif (isset($cambios['moneda']) || ($moneda !== Monedas::BASE && $actual['tasa_eur'] === null)) {
            $cambios += $this->tasa($moneda, null, (string) ($cambios['fecha_emision'] ?? $actual['fecha_emision'] ?? date('Y-m-d')), $notas);
        }
        return $cambios;
    }

    /**
     * @param list<string> $notas
     * @return array{tasa_eur: ?string, tasa_fecha: ?string}
     */
    private function tasa(string $moneda, ?string $tasaHoja, string $fecha, array &$notas): array
    {
        if ($moneda === Monedas::BASE) {
            return ['tasa_eur' => null, 'tasa_fecha' => null];
        }
        if ($tasaHoja !== null) {
            return ['tasa_eur' => $tasaHoja, 'tasa_fecha' => $fecha];
        }
        $t = $this->tipos->enFecha($moneda, $fecha);
        if ($t === null) {
            $notas[] = "Sin tipo de cambio para {$moneda}: no sumará en los totales en EUR hasta que se complete.";
            return ['tasa_eur' => null, 'tasa_fecha' => null];
        }
        return ['tasa_eur' => number_format($t['tasa'], 8, '.', ''), 'tasa_fecha' => $t['fecha']];
    }

    private function cargarCatalogos(): void
    {
        /** @return array<string, list<int>> */
        $mapa = static function (array $filas, callable ...$claves): array {
            $out = [];
            foreach ($filas as $f) {
                foreach ($claves as $clave) {
                    $k = Texto::clave($clave($f));
                    if ($k !== '' && !in_array((int) $f['id'], $out[$k] ?? [], true)) {
                        $out[$k][] = (int) $f['id'];
                    }
                }
            }
            return $out;
        };
        // Activos primero: si hay un activo y un inactivo con el mismo nombre, vale el activo.
        $soloActivos = static function (array $todos, array $activos): array {
            foreach ($todos as $k => $ids) {
                if (count($ids) > 1 && count($activos[$k] ?? []) === 1) {
                    $todos[$k] = $activos[$k];
                }
            }
            return $todos;
        };
        foreach (['clientes', 'proveedores'] as $t) {
            $filas = $this->db->select("SELECT id, nombre, activo FROM {$t}");
            $this->mapas[$t] = $soloActivos($mapa($filas, static fn (array $f): string => (string) $f['nombre']),
                $mapa(array_filter($filas, static fn (array $f): bool => (int) $f['activo'] === 1), static fn (array $f): string => (string) $f['nombre']));
        }
        $vend = $this->db->select('SELECT id, nombre, apellidos, email, activo FROM vendedores');
        $porNombre = static fn (array $f): string => trim($f['nombre'] . ' ' . ($f['apellidos'] ?? ''));
        $todos = $mapa($vend, $porNombre, static fn (array $f): string => (string) ($f['email'] ?? ''));
        // El nombre de pila solo vale si no se confunde con nadie.
        foreach ($mapa($vend, static fn (array $f): string => (string) $f['nombre']) as $k => $ids) {
            $todos[$k] ??= $ids;
        }
        $this->mapas['vendedores'] = $soloActivos($todos, $mapa(array_filter($vend, static fn (array $f): bool => (int) $f['activo'] === 1), $porNombre));

        // Departamento por código o por nombre (su id es el código, texto).
        $this->mapas['departamentos'] = [];
        foreach ($this->db->select('SELECT id, nombre FROM departamentos') as $dep) {
            foreach ([Texto::clave($dep['id']), Texto::clave($dep['nombre'])] as $k) {
                if (!in_array((string) $dep['id'], $this->mapas['departamentos'][$k] ?? [], true)) {
                    $this->mapas['departamentos'][$k][] = (string) $dep['id'];
                }
            }
        }

        $etapas = $this->db->select('SELECT id, nombre FROM estado_proceso ORDER BY orden, id');
        $this->mapas['etapas'] = $mapa($etapas, static fn (array $f): string => (string) $f['nombre']);
        $this->etapaInicial = $etapas === [] ? null : (int) $etapas[0]['id'];
        $estados = $this->db->select('SELECT id, nombre, tipo FROM status_oferta ORDER BY orden, id');
        $this->mapas['estados'] = $mapa($estados, static fn (array $f): string => (string) $f['nombre']);
        foreach ($estados as $e) {
            if ($e['tipo'] === 'en_curso') {
                $this->estadoInicial = (int) $e['id'];
                break;
            }
        }
        $this->monedas = array_fill_keys(array_column($this->db->select('SELECT codigo FROM monedas WHERE activa = 1'), 'codigo'), true);
        $this->monedas[Monedas::BASE] = true;
    }

    /**
     * @param list<string> $nros
     * @return array<string, array<string, mixed>>
     */
    private function existentes(array $nros): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique($nros)), 500) as $lote) {
            $marcas = implode(', ', array_fill(0, count($lote), '?'));
            foreach ($this->db->select("SELECT * FROM oportunidades WHERE nro_oferta IN ({$marcas})", $lote) as $f) {
                $out[mb_strtolower((string) $f['nro_oferta'])] = $f;
            }
        }
        return $out;
    }
}
