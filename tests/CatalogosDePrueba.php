<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Database\Connection;

/**
 * Catálogos SOLO para los tests (la aplicación no trae ninguno precargado).
 * Ids fijos para que los tests puedan referirse a ellos: estado 3 = aceptada, 4 = rechazada,
 * etapa 7 = final.
 */
final class CatalogosDePrueba
{
    public const ETAPAS = [
        1 => ['Oferta', '#3b82f6', 0], 2 => ['Pedido de Venta', '#8b5cf6', 0], 3 => ['Albarán de Venta', '#06b6d4', 0],
        4 => ['Pedido de Compra', '#f59e0b', 0], 5 => ['Albarán de Compra', '#f97316', 0], 6 => ['Facturación', '#ec4899', 0],
        7 => ['Finalizado', '#10b981', 1],
    ];
    public const ESTADOS = [
        1 => ['Oferta Realizada', '#3b82f6', 'en_curso'], 2 => ['Oferta Enviada', '#f59e0b', 'en_curso'],
        3 => ['Oferta Aceptada', '#10b981', 'aceptada'], 4 => ['Oferta No Aceptada', '#ef4444', 'rechazada'],
    ];
    public const PAISES = [['España', 'ES'], ['Portugal', 'PT'], ['México', 'MX'], ['Colombia', 'CO']];
    /** Las 8 monedas de la v1.0 (el EUR ya lo crea la migración 0002). */
    public const MONEDAS = ['USD', 'GBP', 'CHF', 'MXN', 'CLP', 'COP', 'MAD'];

    public static function sembrar(Connection $db): void
    {
        foreach (self::ETAPAS as $id => [$nombre, $color, $final]) {
            $db->execute('INSERT INTO estado_proceso (id, nombre, color, orden, es_final) VALUES (?, ?, ?, ?, ?)', [$id, $nombre, $color, $id, $final]);
        }
        foreach (self::ESTADOS as $id => [$nombre, $color, $tipo]) {
            $db->execute('INSERT INTO status_oferta (id, nombre, color, orden, tipo) VALUES (?, ?, ?, ?, ?)', [$id, $nombre, $color, $id, $tipo]);
        }
        foreach (self::PAISES as [$nombre, $codigo]) {
            $db->execute('INSERT INTO paises (nombre, codigo, activo) VALUES (?, ?, 1)', [$nombre, $codigo]);
        }
        foreach (self::MONEDAS as $codigo) {
            $db->execute('INSERT INTO monedas (codigo, activa) VALUES (?, 1)', [$codigo]);
        }
    }
}
