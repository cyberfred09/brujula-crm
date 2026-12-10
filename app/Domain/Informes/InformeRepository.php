<?php
declare(strict_types=1);

namespace App\Domain\Informes;

use App\Core\Database\Connection;
use App\Domain\Crm\Margen;

defined('APP_ENTRY') || exit;

/**
 * Datos de los informes A4 (v2, docs/especificaciones/v2-informes-e-importacion.md).
 *
 * Definiciones comunes, todas en EUR con el tipo congelado de cada oportunidad (Margen::TASA_SQL):
 * - ganada  = su estado es de tipo «aceptada»; su importe es el precio (aprobado, o el ofertado si falta).
 * - perdida = su estado es de tipo «rechazada»; su importe es el ofertado.
 * - beneficio bruto = precio − coste de las ganadas CON coste registrado (las demás se avisan aparte).
 * - tasa de éxito = ganadas / total de ofertas del periodo (igual que el dashboard).
 * Ningún id fijo: estados y etapas por su significado (ADR 0010). Siempre con el alcance del usuario.
 */
final class InformeRepository
{
    private const TOP = 10;

    public function __construct(private readonly Connection $db)
    {
    }

    /** @return list<int> años con oportunidades */
    public function anios(): array
    {
        return array_map('intval', array_column($this->db->select(
            'SELECT DISTINCT YEAR(fecha_emision) AS anio FROM oportunidades WHERE fecha_emision IS NOT NULL ORDER BY anio DESC'
        ), 'anio'));
    }

    // ------------------------------------------------------------------ 1. Por vendedor

    /** @return list<array<string, mixed>> una fila por comercial, ordenadas por importe ganado */
    public function vendedores(FiltrosInforme $f): array
    {
        [$where, $p] = $f->where();
        return $this->normalizar($this->db->select("SELECT v.id, TRIM(CONCAT(v.nombre, ' ', COALESCE(v.apellidos, ''))) AS nombre,
                {$this->agregados()}
              FROM oportunidades o JOIN vendedores v ON v.id = o.comercial_id
             WHERE {$where}
             GROUP BY v.id, v.nombre, v.apellidos
             ORDER BY ganado DESC, ofertado DESC, nombre", $p));
    }

    /** Hoja individual de un comercial. @return array<string, mixed>|null */
    public function vendedor(FiltrosInforme $f, int $id): ?array
    {
        $v = $this->db->selectOne("SELECT id, TRIM(CONCAT(nombre, ' ', COALESCE(apellidos, ''))) AS nombre, email FROM vendedores WHERE id = ?", [$id]);
        if ($v === null) {
            return null;
        }
        $f = $f->conComercial($id);
        [$where, $p] = $f->where();
        $kpi = $this->normalizar([$this->db->selectOne("SELECT {$this->agregados()} FROM oportunidades o WHERE {$where}", $p)])[0];
        [$wAnt, $pAnt] = $f->conAnio($f->anio - 1)->where();
        $anterior = $this->normalizar([$this->db->selectOne("SELECT {$this->agregados()} FROM oportunidades o WHERE {$wAnt}", $pAnt)])[0];

        $t = Margen::TASA_SQL;
        [$acep, $precio] = [Margen::ACEPTADA_SQL, Margen::PRECIO_SQL];
        $top = $this->db->select("SELECT o.nro_oferta, o.referencia, c.nombre AS cliente, o.fecha_emision,
                (({$precio}) / {$t}) AS importe
              FROM oportunidades o LEFT JOIN clientes c ON c.id = o.cliente_id
             WHERE {$where} AND {$acep} ORDER BY importe DESC, o.fecha_emision, o.id LIMIT " . self::TOP, $p);
        $abiertas = $this->db->select("SELECT o.nro_oferta, o.referencia, c.nombre AS cliente, o.fecha_vencimiento,
                (o.monto_ofertado / {$t}) AS importe, ep.nombre AS etapa
              FROM oportunidades o LEFT JOIN clientes c ON c.id = o.cliente_id LEFT JOIN estado_proceso ep ON ep.id = o.estado_proceso_id
             WHERE {$where} AND " . Margen::EN_CURSO_SQL . ' AND NOT ' . Margen::FINAL_SQL . '
             ORDER BY importe DESC, o.fecha_emision, o.id LIMIT ' . self::TOP, $p);

        return ['vendedor' => $v, 'kpi' => $kpi, 'anterior' => $anterior, 'mensual' => $this->mensual($f), 'top' => $top, 'abiertas' => $abiertas];
    }

    // ------------------------------------------------------------------ 2. Beneficio bruto

    /** @return array<string, mixed> */
    public function beneficio(FiltrosInforme $f): array
    {
        $t = Margen::TASA_SQL;
        $precio = '((' . Margen::PRECIO_SQL . ") / {$t})";
        $coste = "(o.monto_coste / {$t})";
        $conCoste = [Margen::ACEPTADA_SQL, 'o.monto_coste IS NOT NULL', "{$t} IS NOT NULL"];
        [$where, $p] = $f->where($conCoste);

        $total = $this->db->selectOne("SELECT COUNT(*) AS n, COALESCE(SUM({$precio}), 0) AS venta, COALESCE(SUM({$coste}), 0) AS coste,
                COALESCE(SUM({$precio} - {$coste}), 0) AS beneficio
              FROM oportunidades o WHERE {$where}", $p);
        $mensual = $this->porMes("SELECT MONTH(o.fecha_emision) AS mes, SUM({$precio}) AS venta, SUM({$coste}) AS coste,
                SUM({$precio} - {$coste}) AS beneficio FROM oportunidades o WHERE {$where} GROUP BY mes", $p, ['venta', 'coste', 'beneficio']);
        $campos = "o.nro_oferta, o.referencia, c.nombre AS cliente, {$precio} AS venta, {$coste} AS coste, {$precio} - {$coste} AS beneficio";
        $top = $this->db->select("SELECT {$campos} FROM oportunidades o LEFT JOIN clientes c ON c.id = o.cliente_id
             WHERE {$where} ORDER BY beneficio DESC, o.fecha_emision, o.id LIMIT " . self::TOP, $p);
        $negativas = $this->db->select("SELECT {$campos} FROM oportunidades o LEFT JOIN clientes c ON c.id = o.cliente_id
             WHERE {$where} AND {$precio} - {$coste} < 0 ORDER BY beneficio, o.fecha_emision, o.id LIMIT " . self::TOP, $p);

        return ['total' => $this->numeros($total), 'mensual' => $mensual, 'top' => $top, 'negativas' => $negativas,
            'sinCoste' => $this->sinCoste($f)];
    }

    // ------------------------------------------------------------------ 3. Costes

    /** @return array<string, mixed> */
    public function costes(FiltrosInforme $f): array
    {
        $t = Margen::TASA_SQL;
        $precio = '((' . Margen::PRECIO_SQL . ") / {$t})";
        $coste = "(o.monto_coste / {$t})";
        [$where, $p] = $f->where([Margen::ACEPTADA_SQL, 'o.monto_coste IS NOT NULL', "{$t} IS NOT NULL"]);

        $total = $this->db->selectOne("SELECT COUNT(*) AS n, COALESCE(SUM({$coste}), 0) AS coste, COALESCE(SUM({$precio}), 0) AS venta
              FROM oportunidades o WHERE {$where}", $p);
        $mensual = $this->porMes("SELECT MONTH(o.fecha_emision) AS mes, SUM({$coste}) AS coste, SUM({$precio}) AS venta
              FROM oportunidades o WHERE {$where} GROUP BY mes", $p, ['coste', 'venta']);
        $agrupado = fn (string $etiqueta, string $join, string $grupo): array => $this->topConResto($this->db->select(
            "SELECT {$etiqueta} AS etiqueta, COUNT(*) AS n, SUM({$coste}) AS coste, SUM({$precio}) AS venta
               FROM oportunidades o {$join} WHERE {$where} GROUP BY {$grupo} ORDER BY coste DESC, etiqueta", $p));

        return [
            'total' => $this->numeros($total),
            'mensual' => $mensual,
            'porProveedor' => $agrupado("COALESCE(pr.nombre, '(sin proveedor)')", 'LEFT JOIN proveedores pr ON pr.id = o.proveedor_id', 'o.proveedor_id, pr.nombre'),
            'porDepartamento' => $agrupado("COALESCE(d.nombre, o.departamento_id, '(sin departamento)')", 'LEFT JOIN departamentos d ON d.id = o.departamento_id', 'o.departamento_id, d.nombre'),
            'sinCoste' => $this->sinCoste($f),
        ];
    }

    // ------------------------------------------------------------------ 4. Por departamento

    /** Cada departamento con el año pedido y el anterior. @return list<array<string, mixed>> */
    public function departamentos(FiltrosInforme $f): array
    {
        $porDep = function (FiltrosInforme $f): array {
            [$where, $p] = $f->where();
            $filas = $this->normalizar($this->db->select("SELECT COALESCE(o.departamento_id, '') AS id,
                    COALESCE(d.nombre, o.departamento_id, '(sin departamento)') AS nombre, {$this->agregados()}
                  FROM oportunidades o LEFT JOIN departamentos d ON d.id = o.departamento_id
                 WHERE {$where} GROUP BY o.departamento_id, d.nombre", $p));
            return array_column($filas, null, 'id');
        };
        $actual = $porDep($f);
        $anterior = $porDep($f->conAnio($f->anio - 1));
        $out = [];
        foreach ($actual + $anterior as $id => $fila) {
            $out[] = ['nombre' => $fila['nombre'], 'actual' => $actual[$id] ?? null, 'anterior' => $anterior[$id] ?? null];
        }
        usort($out, static fn (array $a, array $b): int => ($b['actual']['ganado'] ?? 0) <=> ($a['actual']['ganado'] ?? 0));
        return $out;
    }

    // ------------------------------------------------------------------ 5. Resumen ejecutivo

    /** KPIs del año frente al anterior, cartera abierta y los 5 primeros clientes y comerciales. @return array<string, mixed> */
    public function resumen(FiltrosInforme $f): array
    {
        [$where, $p] = $f->where();
        $kpi = $this->normalizar([$this->db->selectOne("SELECT {$this->agregados()} FROM oportunidades o WHERE {$where}", $p)])[0];
        [$wAnt, $pAnt] = $f->conAnio($f->anio - 1)->where();
        $anterior = $this->normalizar([$this->db->selectOne("SELECT {$this->agregados()} FROM oportunidades o WHERE {$wAnt}", $pAnt)])[0];

        $t = Margen::TASA_SQL;
        [$wAb, $pAb] = $f->where([Margen::EN_CURSO_SQL, 'NOT ' . Margen::FINAL_SQL], false);
        $abiertas = $this->db->selectOne("SELECT COUNT(*) AS n, COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS importe,
                SUM(CASE WHEN o.fecha_vencimiento < CURDATE() THEN 1 ELSE 0 END) AS vencidas
              FROM oportunidades o WHERE {$wAb}", $pAb);

        $top = fn (string $campo, string $join, string $grupo): array => $this->db->select(
            "SELECT {$campo} AS nombre, COUNT(*) AS ofertas,
                    COALESCE(SUM(CASE WHEN " . Margen::ACEPTADA_SQL . ' THEN ((' . Margen::PRECIO_SQL . ") / {$t}) END), 0) AS ganado
               FROM oportunidades o {$join} WHERE {$where} GROUP BY {$grupo} ORDER BY ganado DESC, nombre LIMIT 5", $p);

        return [
            'kpi' => $kpi,
            'anterior' => $anterior,
            'mensual' => $this->mensual($f),
            'mensualAnterior' => $this->mensual($f->conAnio($f->anio - 1)),
            'abiertas' => ['n' => (int) ($abiertas['n'] ?? 0), 'importe' => (float) ($abiertas['importe'] ?? 0), 'vencidas' => (int) ($abiertas['vencidas'] ?? 0)],
            'topClientes' => $top('c.nombre', 'JOIN clientes c ON c.id = o.cliente_id', 'c.id, c.nombre'),
            'topVendedores' => $top("TRIM(CONCAT(v.nombre, ' ', COALESCE(v.apellidos, '')))", 'JOIN vendedores v ON v.id = o.comercial_id', 'v.id, v.nombre, v.apellidos'),
        ];
    }

    // ------------------------------------------------------------------ 6. Embudo

    /** Oportunidades del año por etapa actual (todas las etapas, también vacías) y por estado. @return array<string, mixed> */
    public function embudo(FiltrosInforme $f): array
    {
        $t = Margen::TASA_SQL;
        [$where, $p] = $f->where();
        $porEtapa = $this->db->select("SELECT ep.id, ep.nombre, ep.color, ep.es_final, COUNT(o.id) AS n,
                COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS importe
              FROM estado_proceso ep LEFT JOIN oportunidades o ON o.estado_proceso_id = ep.id AND {$where}
             GROUP BY ep.id, ep.nombre, ep.color, ep.es_final, ep.orden ORDER BY ep.orden", $p);
        $dias = array_column($this->db->select("SELECT te.etapa_id, ROUND(AVG(te.dias_en_etapa), 1) AS dias, ROUND(MAX(te.dias_en_etapa), 1) AS maximo
              FROM v_tiempos_entre_etapas te JOIN oportunidades o ON o.id = te.oportunidad_id
             WHERE {$where} GROUP BY te.etapa_id", $p), null, 'etapa_id');
        foreach ($porEtapa as &$e) {
            $e['n'] = (int) $e['n'];
            $e['importe'] = (float) $e['importe'];
            // En la etapa final el «tiempo» sería desde el cierre hasta hoy: no se muestra.
            $conDias = isset($dias[$e['id']]) && !(int) $e['es_final'];
            $e['dias'] = $conDias ? (float) $dias[$e['id']]['dias'] : null;
            $e['maximo'] = $conDias ? (float) $dias[$e['id']]['maximo'] : null;
        }
        unset($e);
        $sinEtapa = (int) $this->db->scalar("SELECT COUNT(*) FROM oportunidades o WHERE {$where} AND o.estado_proceso_id IS NULL", $p);
        $porEstado = $this->db->select("SELECT COALESCE(so.nombre, '(sin estado)') AS nombre, COALESCE(so.tipo, '') AS tipo, COUNT(*) AS n,
                COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS importe
              FROM oportunidades o LEFT JOIN status_oferta so ON so.id = o.status_oferta_id
             WHERE {$where} GROUP BY so.id, so.nombre, so.tipo, so.orden ORDER BY so.orden", $p);
        return ['porEtapa' => $porEtapa, 'sinEtapa' => $sinEtapa, 'porEstado' => $porEstado,
            'total' => array_sum(array_column($porEtapa, 'n')) + $sinEtapa];
    }

    // ------------------------------------------------------------------ 7. Seguimiento: vencidas y por vencer

    /** Oportunidades abiertas vencidas y que vencen en los próximos $dias días, a fecha de hoy (sin filtro de año). @return array<string, mixed> */
    public function seguimiento(FiltrosInforme $f, int $dias = 30): array
    {
        $t = Margen::TASA_SQL;
        $abierta = [Margen::EN_CURSO_SQL, 'NOT ' . Margen::FINAL_SQL, 'o.fecha_vencimiento IS NOT NULL'];
        $campos = "o.nro_oferta, o.referencia, o.fecha_vencimiento, c.nombre AS cliente, ep.nombre AS etapa,
                   TRIM(CONCAT(v.nombre, ' ', COALESCE(v.apellidos, ''))) AS comercial,
                   DATEDIFF(o.fecha_vencimiento, CURDATE()) AS dias, (o.monto_ofertado / {$t}) AS importe";
        $join = 'LEFT JOIN clientes c ON c.id = o.cliente_id LEFT JOIN estado_proceso ep ON ep.id = o.estado_proceso_id
                 LEFT JOIN vendedores v ON v.id = o.comercial_id';
        $lista = function (string $cond, string $orden) use ($f, $abierta, $campos, $join, $t): array {
            [$where, $p] = $f->where([...$abierta, $cond], false);
            $total = $this->db->selectOne("SELECT COUNT(*) AS n, COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS importe FROM oportunidades o WHERE {$where}", $p);
            return ['n' => (int) ($total['n'] ?? 0), 'importe' => (float) ($total['importe'] ?? 0),
                'filas' => $this->db->select("SELECT {$campos} FROM oportunidades o {$join} WHERE {$where} ORDER BY {$orden} LIMIT 15", $p)];
        };
        $vencidas = $lista('o.fecha_vencimiento < CURDATE()', 'o.fecha_vencimiento, o.id');
        $porVencer = $lista('o.fecha_vencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL ' . max(1, $dias) . ' DAY)', 'o.fecha_vencimiento, o.id');

        [$where, $p] = $f->where([...$abierta, 'o.fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL ' . max(1, $dias) . ' DAY)'], false);
        $porComercial = $this->db->select("SELECT COALESCE(TRIM(CONCAT(v.nombre, ' ', COALESCE(v.apellidos, ''))), '(sin comercial)') AS comercial,
                SUM(CASE WHEN o.fecha_vencimiento < CURDATE() THEN 1 ELSE 0 END) AS vencidas,
                SUM(CASE WHEN o.fecha_vencimiento >= CURDATE() THEN 1 ELSE 0 END) AS por_vencer,
                COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS importe
              FROM oportunidades o LEFT JOIN vendedores v ON v.id = o.comercial_id
             WHERE {$where} GROUP BY v.id, v.nombre, v.apellidos ORDER BY vencidas DESC, importe DESC, comercial", $p);
        return ['vencidas' => $vencidas, 'porVencer' => $porVencer, 'porComercial' => $porComercial, 'dias' => $dias];
    }

    // ------------------------------------------------------------------ 8. Por cliente

    /** @return array<string, mixed> */
    public function clientes(FiltrosInforme $f): array
    {
        [$where, $p] = $f->where();
        $filas = $this->normalizar($this->db->select("SELECT c.id, c.nombre, {$this->agregados()}
              FROM oportunidades o JOIN clientes c ON c.id = o.cliente_id
             WHERE {$where} GROUP BY c.id, c.nombre ORDER BY ganado DESC, ofertado DESC, nombre", $p));
        $total = array_sum(array_column($filas, 'ganado'));
        $top5 = array_sum(array_column(array_slice($filas, 0, 5), 'ganado'));
        $inactivos = $this->db->select("SELECT c.nombre, MAX(o.fecha_emision) AS ultima
              FROM clientes c LEFT JOIN oportunidades o ON o.cliente_id = c.id
             WHERE c.activo = 1
             GROUP BY c.id, c.nombre
            HAVING MAX(o.fecha_emision) IS NULL OR MAX(o.fecha_emision) < DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
             ORDER BY MAX(o.fecha_emision) IS NULL, MAX(o.fecha_emision) DESC, c.nombre");
        return ['filas' => $filas, 'totalGanado' => $total, 'concentracion' => $total > 0 ? $top5 / $total : null,
            'conVentas' => count(array_filter($filas, static fn (array $r): bool => $r['ganado'] > 0)), 'inactivos' => $inactivos];
    }

    // ------------------------------------------------------------------ 9. Ganadas frente a perdidas

    /** @return array<string, mixed> */
    public function resultados(FiltrosInforme $f): array
    {
        $t = Margen::TASA_SQL;
        [$where, $p] = $f->where();
        $agg = "SUM(CASE WHEN " . Margen::ACEPTADA_SQL . " THEN 1 ELSE 0 END) AS ganadas,
                COALESCE(SUM(CASE WHEN " . Margen::ACEPTADA_SQL . ' THEN ((' . Margen::PRECIO_SQL . ") / {$t}) END), 0) AS ganado,
                SUM(CASE WHEN " . Margen::RECHAZADA_SQL . " THEN 1 ELSE 0 END) AS perdidas,
                COALESCE(SUM(CASE WHEN " . Margen::RECHAZADA_SQL . " THEN o.monto_ofertado / {$t} END), 0) AS perdido,
                COALESCE(SUM(o.monto_rechazado / {$t}), 0) AS rechazado";
        $grupo = fn (string $etiqueta, string $join, string $por): array => array_map([$this, 'cerradas'], $this->db->select(
            "SELECT {$etiqueta} AS nombre, {$agg} FROM oportunidades o {$join} WHERE {$where} GROUP BY {$por} ORDER BY ganado DESC, nombre", $p));
        $total = $this->cerradas($this->db->selectOne("SELECT {$agg} FROM oportunidades o WHERE {$where}", $p) ?? []);
        return [
            'total' => $total,
            'mensual' => $this->porMes("SELECT MONTH(o.fecha_emision) AS mes, {$agg} FROM oportunidades o WHERE {$where} GROUP BY mes", $p, ['ganado', 'perdido']),
            'porComercial' => $grupo("COALESCE(TRIM(CONCAT(v.nombre, ' ', COALESCE(v.apellidos, ''))), '(sin comercial)')", 'LEFT JOIN vendedores v ON v.id = o.comercial_id', 'v.id, v.nombre, v.apellidos'),
            'porDepartamento' => $grupo("COALESCE(d.nombre, o.departamento_id, '(sin departamento)')", 'LEFT JOIN departamentos d ON d.id = o.departamento_id', 'o.departamento_id, d.nombre'),
        ];
    }

    /** @param array<string, mixed> $r @return array<string, mixed> con «exito» = ganadas / cerradas */
    private function cerradas(array $r): array
    {
        foreach (['ganadas', 'perdidas'] as $k) {
            $r[$k] = (int) ($r[$k] ?? 0);
        }
        foreach (['ganado', 'perdido', 'rechazado'] as $k) {
            $r[$k] = (float) ($r[$k] ?? 0);
        }
        $cerradas = $r['ganadas'] + $r['perdidas'];
        $r['exito'] = $cerradas > 0 ? $r['ganadas'] / $cerradas : null;
        return $r;
    }

    // ------------------------------------------------------------------ 10. Por país y moneda

    /** @return array<string, mixed> */
    public function paises(FiltrosInforme $f): array
    {
        [$where, $p] = $f->where();
        $porPais = $this->normalizar($this->db->select("SELECT COALESCE(pa.nombre, '(sin país)') AS nombre, pa.codigo, {$this->agregados()}
              FROM oportunidades o LEFT JOIN clientes c ON c.id = o.cliente_id LEFT JOIN paises pa ON pa.id = c.pais_id
             WHERE {$where} GROUP BY pa.id, pa.nombre, pa.codigo ORDER BY ganado DESC, ofertado DESC, nombre", $p));
        $t = Margen::TASA_SQL;
        $acep = Margen::ACEPTADA_SQL;
        $precio = Margen::PRECIO_SQL;
        $porMoneda = $this->db->select("SELECT o.moneda, COUNT(*) AS ofertas,
                COALESCE(SUM(o.monto_ofertado), 0) AS ofertado_orig,
                COALESCE(SUM(CASE WHEN {$acep} THEN {$precio} END), 0) AS ganado_orig,
                COALESCE(SUM(CASE WHEN {$acep} THEN ({$precio}) / {$t} END), 0) AS ganado_eur,
                SUM(CASE WHEN {$t} IS NULL THEN 1 ELSE 0 END) AS sin_tasa,
                AVG(CASE WHEN o.moneda <> 'EUR' THEN o.tasa_eur END) AS tasa_media
              FROM oportunidades o WHERE {$where} GROUP BY o.moneda ORDER BY ganado_eur DESC, o.moneda", $p);
        return ['porPais' => $porPais, 'porMoneda' => $porMoneda];
    }

    // ------------------------------------------------------------------ Soporte

    /** Agregados comunes de una selección de oportunidades «o». */
    private function agregados(): string
    {
        $t = Margen::TASA_SQL;
        [$acep, $rech, $precio] = [Margen::ACEPTADA_SQL, Margen::RECHAZADA_SQL, Margen::PRECIO_SQL];
        $venta = "(({$precio}) / {$t})";
        $coste = "(o.monto_coste / {$t})";
        return "COUNT(*) AS ofertas,
                COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS ofertado,
                SUM(CASE WHEN {$acep} THEN 1 ELSE 0 END) AS ganadas,
                COALESCE(SUM(CASE WHEN {$acep} THEN {$venta} END), 0) AS ganado,
                SUM(CASE WHEN {$rech} THEN 1 ELSE 0 END) AS perdidas,
                COALESCE(SUM(CASE WHEN {$rech} THEN o.monto_ofertado / {$t} END), 0) AS perdido,
                SUM(CASE WHEN {$acep} AND o.monto_coste IS NOT NULL THEN 1 ELSE 0 END) AS con_coste,
                COALESCE(SUM(CASE WHEN {$acep} AND o.monto_coste IS NOT NULL THEN {$venta} - {$coste} END), 0) AS beneficio,
                COALESCE(SUM(CASE WHEN {$acep} AND o.monto_coste IS NOT NULL THEN {$venta} END), 0) AS venta_con_coste";
    }

    /**
     * Tipos numéricos y derivados (tasa, ticket medio, margen %).
     *
     * @param list<array<string, mixed>|null> $filas
     * @return list<array<string, mixed>>
     */
    private function normalizar(array $filas): array
    {
        $out = [];
        foreach ($filas as $r) {
            $r ??= [];
            foreach (['ofertas', 'ganadas', 'perdidas', 'con_coste'] as $k) {
                $r[$k] = (int) ($r[$k] ?? 0);
            }
            foreach (['ofertado', 'ganado', 'perdido', 'beneficio', 'venta_con_coste'] as $k) {
                $r[$k] = (float) ($r[$k] ?? 0);
            }
            $r['tasa'] = $r['ofertas'] > 0 ? $r['ganadas'] / $r['ofertas'] : null;
            $r['ticket'] = $r['ganadas'] > 0 ? $r['ganado'] / $r['ganadas'] : null;
            $r['margen_pct'] = $r['venta_con_coste'] > 0 ? $r['beneficio'] / $r['venta_con_coste'] : null;
            $out[] = $r;
        }
        return $out;
    }

    /** Serie de 12 meses (Ene–Dic) de ofertado y ganado. @return array<int, array{ofertado: float, ganado: float}> */
    private function mensual(FiltrosInforme $f): array
    {
        $t = Margen::TASA_SQL;
        [$where, $p] = $f->where();
        return $this->porMes("SELECT MONTH(o.fecha_emision) AS mes, SUM(o.monto_ofertado / {$t}) AS ofertado,
                SUM(CASE WHEN " . Margen::ACEPTADA_SQL . ' THEN ((' . Margen::PRECIO_SQL . ") / {$t}) END) AS ganado
              FROM oportunidades o WHERE {$where} GROUP BY mes", $p, ['ofertado', 'ganado']);
    }

    /**
     * @param list<int|string> $p
     * @param list<string> $campos
     * @return array<int, array<string, float>> mes (1–12) => campos
     */
    private function porMes(string $sql, array $p, array $campos): array
    {
        $out = array_fill(1, 12, array_fill_keys($campos, 0.0));
        foreach ($this->db->select($sql, $p) as $r) {
            foreach ($campos as $c) {
                $out[(int) $r['mes']][$c] = (float) ($r[$c] ?? 0);
            }
        }
        return $out;
    }

    /** Ganadas sin coste registrado (el beneficio no las incluye). @return array{n: int, importe: float, lista: list<array<string, mixed>>} */
    private function sinCoste(FiltrosInforme $f): array
    {
        $t = Margen::TASA_SQL;
        $precio = '((' . Margen::PRECIO_SQL . ") / {$t})";
        [$where, $p] = $f->where([Margen::ACEPTADA_SQL, 'o.monto_coste IS NULL']);
        $total = $this->db->selectOne("SELECT COUNT(*) AS n, COALESCE(SUM({$precio}), 0) AS importe FROM oportunidades o WHERE {$where}", $p);
        $lista = $this->db->select("SELECT o.nro_oferta, o.referencia, c.nombre AS cliente, {$precio} AS venta
              FROM oportunidades o LEFT JOIN clientes c ON c.id = o.cliente_id WHERE {$where} ORDER BY venta DESC, o.fecha_emision, o.id LIMIT 5", $p);
        return ['n' => (int) ($total['n'] ?? 0), 'importe' => (float) ($total['importe'] ?? 0), 'lista' => $lista];
    }

    /**
     * Las TOP primeras filas y el resto sumado en una fila «Resto (n)», para que la tabla quepa en la hoja.
     *
     * @param list<array<string, mixed>> $filas
     * @return list<array<string, mixed>>
     */
    private function topConResto(array $filas): array
    {
        $filas = array_map(fn (array $r): array => $this->numeros($r), $filas);
        if (count($filas) <= self::TOP) {
            return $filas;
        }
        $resto = array_slice($filas, self::TOP);
        $suma = ['etiqueta' => 'Resto (' . count($resto) . ')', 'resto' => true];
        foreach (['n', 'coste', 'venta'] as $k) {
            $suma[$k] = array_sum(array_column($resto, $k));
        }
        return [...array_slice($filas, 0, self::TOP), $suma];
    }

    /** @param array<string, mixed>|null $r @return array<string, mixed> */
    private function numeros(?array $r): array
    {
        $r ??= [];
        foreach ($r as $k => $v) {
            if ($k === 'n') {
                $r[$k] = (int) $v;
            } elseif (in_array($k, ['venta', 'coste', 'beneficio', 'importe'], true)) {
                $r[$k] = (float) $v;
            }
        }
        return $r;
    }
}
