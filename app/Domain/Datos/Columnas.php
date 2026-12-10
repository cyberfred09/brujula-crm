<?php
declare(strict_types=1);

namespace App\Domain\Datos;

use App\Core\Spreadsheet\XlsxWriter as X;

defined('APP_ENTRY') || exit;

/**
 * Columnas de las hojas de Excel de cada entidad: las mismas para exportar, para la plantilla y para
 * importar (V2-d). Los títulos son el contrato con el usuario: no se cambian sin migrar las plantillas.
 * Las referencias (cliente, comercial, etapa…) van por nombre, nunca por id interno.
 *
 * Cada columna: clave => [título, tipo, ancho, obligatoria].
 */
final class Columnas
{
    public const ENTIDADES = ['oportunidades', 'clientes', 'contactos', 'proveedores', 'equipo'];

    /** @var array<string, array{0: string, 1: string, 2: int, 3: bool}> */
    public const OPORTUNIDADES = [
        'nro_oferta' => ['Nº oferta', X::TEXTO, 14, true],
        'fecha_emision' => ['Fecha de emisión', X::FECHA, 13, true],
        'fecha_vencimiento' => ['Fecha de vencimiento', X::FECHA, 13, true],
        'referencia' => ['Referencia', X::TEXTO, 32, true],
        'cliente' => ['Cliente', X::TEXTO, 28, true],
        'comercial' => ['Comercial', X::TEXTO, 22, true],
        'quien_oferta' => ['Oferta preparada por', X::TEXTO, 22, false],
        'departamento' => ['Departamento', X::TEXTO, 16, false],
        'etapa' => ['Etapa', X::TEXTO, 14, false],
        'estado' => ['Estado', X::TEXTO, 14, false],
        'moneda' => ['Moneda', X::TEXTO, 8, false],
        'monto_ofertado' => ['Importe ofertado', X::NUMERO, 15, false],
        'monto_aprobado' => ['Importe aprobado', X::NUMERO, 15, false],
        'monto_rechazado' => ['Importe rechazado', X::NUMERO, 15, false],
        'monto_coste' => ['Coste', X::NUMERO, 15, false],
        'tasa_eur' => ['Tipo de cambio (1 € =)', X::TASA, 12, false],
        'proveedor' => ['Proveedor', X::TEXTO, 24, false],
        'centro_coste' => ['Centro de coste', X::TEXTO, 14, false],
        'pedido_venta' => ['Pedido de venta', X::TEXTO, 14, false],
        'pedido_compra' => ['Pedido de compra', X::TEXTO, 14, false],
        'albaran_compra' => ['Albarán de compra', X::TEXTO, 14, false],
        'albaran_venta' => ['Albarán de venta', X::TEXTO, 14, false],
        'factura_venta' => ['Factura de venta', X::TEXTO, 14, false],
        'observacion' => ['Observaciones', X::TEXTO, 40, false],
    ];

    /** Columnas que solo ve (y exporta) quien tiene oportunidades.ver_costes. */
    public const SOLO_COSTES = ['monto_coste'];

    /** @var array<string, array{0: string, 1: string, 2: int, 3: bool}> */
    public const CLIENTES = [
        'nombre' => ['Nombre', X::TEXTO, 32, true],
        'nif' => ['NIF/CIF', X::TEXTO, 13, false],
        'direccion' => ['Dirección', X::TEXTO, 32, false],
        'ciudad' => ['Ciudad', X::TEXTO, 18, false],
        'provincia' => ['Provincia', X::TEXTO, 16, false],
        'codigo_postal' => ['Código postal', X::TEXTO, 10, false],
        'pais' => ['País', X::TEXTO, 16, false],
        'email' => ['Email', X::TEXTO, 26, false],
        'telefono' => ['Teléfono', X::TEXTO, 16, false],
        'contacto' => ['Contacto principal', X::TEXTO, 24, false],
        'contacto_email' => ['Email de contacto', X::TEXTO, 26, false],
        'contacto_telefono' => ['Teléfono de contacto', X::TEXTO, 16, false],
    ];

    /** @var array<string, array{0: string, 1: string, 2: int, 3: bool}> */
    public const PROVEEDORES = [
        'nombre' => ['Nombre', X::TEXTO, 32, true],
        'nif' => ['NIF/CIF', X::TEXTO, 13, false],
        'pais' => ['País', X::TEXTO, 16, false],
        'direccion' => ['Dirección', X::TEXTO, 32, false],
        'email' => ['Email', X::TEXTO, 26, false],
        'telefono' => ['Teléfono', X::TEXTO, 16, false],
        'contacto' => ['Contacto principal', X::TEXTO, 24, false],
    ];

    /** @var array<string, array{0: string, 1: string, 2: int, 3: bool}> */
    public const CONTACTOS = [
        'nombre' => ['Nombre', X::TEXTO, 28, true],
        'email' => ['Email', X::TEXTO, 28, false],
        'telefono' => ['Teléfono', X::TEXTO, 16, false],
        'es_cliente' => ['Es cliente', X::TEXTO, 10, false],
        'es_proveedor' => ['Es proveedor', X::TEXTO, 12, false],
    ];

    /** @var array<string, array{0: string, 1: string, 2: int, 3: bool}> */
    public const EQUIPO = [
        'nombre' => ['Nombre', X::TEXTO, 18, true],
        'apellidos' => ['Apellidos', X::TEXTO, 22, false],
        'email' => ['Email', X::TEXTO, 28, false],
        'departamento' => ['Departamento', X::TEXTO, 16, false],
        'pais' => ['País', X::TEXTO, 16, false],
    ];

    /** @return array<string, array{0: string, 1: string, 2: int, 3: bool}> */
    public static function de(string $entidad): array
    {
        return match ($entidad) {
            'oportunidades' => self::OPORTUNIDADES,
            'clientes' => self::CLIENTES,
            'contactos' => self::CONTACTOS,
            'proveedores' => self::PROVEEDORES,
            'equipo' => self::EQUIPO,
            default => throw new \InvalidArgumentException("Entidad desconocida: {$entidad}"),
        };
    }

    /**
     * Columnas en el formato de XlsxWriter, sin las de costes si no se pueden ver.
     *
     * @return array{claves: list<string>, columnas: list<array{titulo: string, tipo: string, ancho: int}>}
     */
    public static function paraHoja(string $entidad, bool $verCostes): array
    {
        $claves = [];
        $columnas = [];
        foreach (self::de($entidad) as $clave => [$titulo, $tipo, $ancho]) {
            if (!$verCostes && in_array($clave, self::SOLO_COSTES, true)) {
                continue;
            }
            $claves[] = $clave;
            $columnas[] = ['titulo' => $titulo, 'tipo' => $tipo, 'ancho' => $ancho];
        }
        return ['claves' => $claves, 'columnas' => $columnas];
    }
}
