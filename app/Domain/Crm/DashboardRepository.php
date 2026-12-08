<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/** KPIs del dashboard (consultas de v0, parametrizadas). Filtros: año, comercial y departamento. */
final class DashboardRepository
{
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

    /** @return array<string, mixed> */
    public function datos(int $anio, ?int $comercial, string $dep): array
    {
        $w = ['YEAR(o.fecha_emision) = ?'];
        $p = [$anio];
        if ($comercial !== null) {
            $w[] = 'o.comercial_id = ?';
            $p[] = $comercial;
        }
        if ($dep !== '') {
            $w[] = 'o.departamento_id = ?';
            $p[] = $dep;
        }
        $where = implode(' AND ', $w);
        $t = Margen::TASA_SQL; // importes en EUR
        [$acep, $rech, $curso, $final] = [Margen::ACEPTADA_SQL, Margen::RECHAZADA_SQL, Margen::EN_CURSO_SQL, Margen::FINAL_SQL];

        $kpi = $this->db->selectOne("SELECT
                COUNT(*) AS total,
                COALESCE(SUM(monto_ofertado / {$t}), 0) AS ofertado,
                COALESCE(SUM(monto_aprobado / {$t}), 0) AS aprobado,
                COALESCE(SUM(monto_rechazado / {$t}), 0) AS rechazado,
                COALESCE(SUM(CASE WHEN {$acep} THEN 1 ELSE 0 END), 0) AS aceptadas,
                COALESCE(SUM(CASE WHEN {$rech} THEN 1 ELSE 0 END), 0) AS rechazadas_count,
                COALESCE(SUM(CASE WHEN {$curso} THEN 1 ELSE 0 END), 0) AS en_curso,
                ROUND(100.0 * SUM(CASE WHEN {$acep} THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0), 1) AS tasa_exito
            FROM oportunidades o WHERE {$where}", $p);

        $mensual = $this->db->select("SELECT MONTH(o.fecha_emision) AS mes, COUNT(*) AS total,
                COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS ofertado, COALESCE(SUM(o.monto_aprobado / {$t}), 0) AS aprobado,
                SUM(CASE WHEN {$acep} THEN 1 ELSE 0 END) AS aceptadas
            FROM oportunidades o WHERE {$where} GROUP BY MONTH(o.fecha_emision) ORDER BY mes", $p);

        $procesos = $this->db->select("SELECT ep.nombre, ep.color, ep.orden, COUNT(o.id) AS total, COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS monto
            FROM oportunidades o JOIN estado_proceso ep ON o.estado_proceso_id = ep.id
            WHERE {$where} GROUP BY ep.id, ep.nombre, ep.color, ep.orden ORDER BY ep.orden", $p);

        $status = $this->db->select("SELECT so.nombre, so.color, COUNT(o.id) AS total, COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS monto
            FROM oportunidades o JOIN status_oferta so ON o.status_oferta_id = so.id
            WHERE {$where} GROUP BY so.id, so.nombre, so.color, so.orden ORDER BY so.orden", $p);

        $topCli = $this->db->select("SELECT c.nombre AS cliente, COUNT(o.id) AS total_ops,
                COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS ofertado, COALESCE(SUM(o.monto_aprobado / {$t}), 0) AS aprobado,
                ROUND(100.0 * SUM(CASE WHEN {$acep} THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0), 1) AS tasa
            FROM oportunidades o JOIN clientes c ON o.cliente_id = c.id
            WHERE {$where} GROUP BY c.id, c.nombre ORDER BY aprobado DESC LIMIT 10", $p);

        $topVend = $this->db->select("SELECT CONCAT(v.nombre, ' ', COALESCE(v.apellidos, '')) AS comercial, COUNT(o.id) AS total_ops,
                COALESCE(SUM(o.monto_ofertado / {$t}), 0) AS ofertado, COALESCE(SUM(o.monto_aprobado / {$t}), 0) AS aprobado,
                ROUND(100.0 * SUM(CASE WHEN {$acep} THEN 1 ELSE 0 END) / NULLIF(COUNT(*), 0), 1) AS tasa
            FROM oportunidades o JOIN vendedores v ON o.comercial_id = v.id
            WHERE {$where} GROUP BY v.id, v.nombre, v.apellidos ORDER BY aprobado DESC", $p);

        $tiempoEtapa = $this->db->select("SELECT etapa_nombre, etapa_orden, etapa_id,
                ROUND(AVG(dias_en_etapa), 1) AS dias_promedio, ROUND(MAX(dias_en_etapa), 1) AS dias_maximo,
                COUNT(DISTINCT oportunidad_id) AS total
            FROM v_tiempos_entre_etapas te JOIN oportunidades o ON te.oportunidad_id = o.id
            WHERE {$where} GROUP BY etapa_id, etapa_nombre, etapa_orden ORDER BY etapa_orden", $p);

        $enRiesgo = (int) $this->db->scalar("SELECT COUNT(*) FROM oportunidades o
            WHERE {$where} AND o.fecha_vencimiento < CURDATE() AND NOT {$final}", $p);

        return compact('kpi', 'mensual', 'procesos', 'status', 'topCli', 'topVend', 'tiempoEtapa', 'enRiesgo');
    }

    /**
     * Costes y márgenes en EUR (v1.1). Solo cuentan las oportunidades con coste, precio y tipo de cambio.
     *
     * @param 'mes'|'trimestre'|'anio' $agrupar agrupación del periodo (con 'anio' se ignora el filtro de año)
     * @return array<string, mixed>
     */
    public function margenes(int $anio, ?int $comercial, string $dep, string $agrupar = 'mes'): array
    {
        $p = Margen::PRECIO_SQL;
        $t = Margen::TASA_SQL;
        $precio = "(({$p}) / {$t})";
        $coste = "(o.monto_coste / {$t})";
        $valida = "o.monto_coste IS NOT NULL AND ({$p}) IS NOT NULL AND {$t} IS NOT NULL";
        $agg = "COUNT(*) AS n, SUM({$precio}) AS precio, SUM({$coste}) AS coste, SUM({$precio} - {$coste}) AS margen";

        [$w, $params] = self::filtros($anio, $comercial, $dep, true);
        $where = implode(' AND ', [...$w, $valida]);

        $total = $this->db->selectOne("SELECT {$agg} FROM oportunidades o WHERE {$where}", $params);
        $sinCoste = (int) $this->db->scalar('SELECT COUNT(*) FROM oportunidades o WHERE ' . implode(' AND ', [...$w, 'o.monto_coste IS NULL']), $params);
        $sinTasa = (int) $this->db->scalar('SELECT COUNT(*) FROM oportunidades o WHERE ' . implode(' AND ', [...$w, "o.moneda <> 'EUR' AND o.tasa_eur IS NULL"]), $params);

        $porVendedor = $this->db->select("SELECT CONCAT(v.nombre, ' ', COALESCE(v.apellidos, '')) AS etiqueta, {$agg}
              FROM oportunidades o JOIN vendedores v ON v.id = o.comercial_id
             WHERE {$where} GROUP BY v.id, v.nombre, v.apellidos ORDER BY margen DESC", $params);

        $porDepartamento = $this->db->select("SELECT COALESCE(d.nombre, o.departamento_id) AS etiqueta, {$agg}
              FROM oportunidades o LEFT JOIN departamentos d ON d.id = o.departamento_id
             WHERE {$where} AND o.departamento_id IS NOT NULL GROUP BY o.departamento_id, d.nombre ORDER BY margen DESC", $params);

        $grupo = match ($agrupar) {
            'trimestre' => "CONCAT(YEAR(o.fecha_emision), '-T', QUARTER(o.fecha_emision))",
            'anio' => "CAST(YEAR(o.fecha_emision) AS CHAR)",
            default => "DATE_FORMAT(o.fecha_emision, '%Y-%m')",
        };
        [$wp, $pp] = self::filtros($anio, $comercial, $dep, $agrupar !== 'anio');
        $porPeriodo = $this->db->select("SELECT {$grupo} AS etiqueta, {$agg}
              FROM oportunidades o
             WHERE " . implode(' AND ', [...$wp, $valida, 'o.fecha_emision IS NOT NULL']) . "
             GROUP BY etiqueta ORDER BY etiqueta", $pp);

        $porOportunidad = $this->db->select("SELECT o.id, o.nro_oferta, o.referencia, o.moneda, c.nombre AS cliente,
                   ({$p}) AS precio_orig, o.monto_coste AS coste_orig,
                   {$precio} AS precio, {$coste} AS coste, {$precio} - {$coste} AS margen
              FROM oportunidades o LEFT JOIN clientes c ON c.id = o.cliente_id
             WHERE {$where} ORDER BY margen DESC LIMIT 15", $params);

        $porPedido = $this->db->select("SELECT o.pedido_venta AS etiqueta, {$agg}
              FROM oportunidades o
             WHERE {$where} AND o.pedido_venta IS NOT NULL AND o.pedido_venta <> ''
             GROUP BY o.pedido_venta ORDER BY margen DESC LIMIT 20", $params);

        return compact('total', 'sinCoste', 'sinTasa', 'porVendedor', 'porDepartamento', 'porPeriodo', 'porOportunidad', 'porPedido');
    }

    /** @return array{0: list<string>, 1: list<int|string>} */
    private static function filtros(int $anio, ?int $comercial, string $dep, bool $conAnio): array
    {
        $w = [];
        $p = [];
        if ($conAnio) {
            $w[] = 'YEAR(o.fecha_emision) = ?';
            $p[] = $anio;
        }
        if ($comercial !== null) {
            $w[] = 'o.comercial_id = ?';
            $p[] = $comercial;
        }
        if ($dep !== '') {
            $w[] = 'o.departamento_id = ?';
            $p[] = $dep;
        }
        return [$w === [] ? ['1=1'] : $w, $p];
    }
}
