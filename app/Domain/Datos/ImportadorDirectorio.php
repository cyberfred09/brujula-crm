<?php
declare(strict_types=1);

namespace App\Domain\Datos;

use App\Core\Database\Connection;
use App\Domain\Crm\PaisDelComercial;
use App\Domain\Crm\Nif;

defined('APP_ENTRY') || exit;

/**
 * Importación del directorio desde una hoja (V2-e, especificación §4.3): contactos, clientes,
 * proveedores y equipo comercial. Mismo flujo que las oportunidades (ADR 0017): analizar() sin
 * guardar, aplicar() todo o nada en una transacción.
 *
 * Cómo se reconoce un registro existente:
 * - Clientes y proveedores: por NIF/CIF; sin NIF, por nombre (sin tildes ni mayúsculas).
 * - Equipo: por email; sin email, por nombre y apellidos.
 * - Contactos: por email; sin email, por nombre.
 * País (nombre o código ISO), departamento (código o nombre) y contacto principal (email o nombre)
 * deben existir: si no, la fila es un error (decisión C). Por eso el orden recomendado es
 * contactos → clientes y proveedores → equipo → oportunidades.
 */
final class ImportadorDirectorio
{
    public const ENTIDADES = ['contactos', 'clientes', 'proveedores', 'equipo'];

    private const TABLA = ['contactos' => 'contactos', 'clientes' => 'clientes', 'proveedores' => 'proveedores', 'equipo' => 'vendedores'];
    /** Pivote de contactos, su FK y la marca del contacto (clientes y proveedores). */
    private const PIVOTE = ['clientes' => ['cliente_contactos', 'cliente_id', 'es_cliente'], 'proveedores' => ['proveedor_contactos', 'proveedor_id', 'es_proveedor']];

    /** Otros encabezados aceptados (ya normalizados con Texto::clave). */
    private const ALIAS = [
        'nombre' => ['razon social', 'nombre o razon social', 'empresa'],
        'nif' => ['nif', 'cif', 'dni', 'nif cif', 'cif nif', 'nif/cif', 'vat', 'tax id', 'identificacion fiscal'],
        'pais' => ['country', 'codigo de pais'],
        'email' => ['correo', 'e-mail', 'correo electronico', 'mail', 'email directo'],
        'telefono' => ['tel', 'tel.', 'movil', 'phone', 'telefono directo'],
        'codigo_postal' => ['cp', 'c.p.', 'c. postal'],
        'contacto' => ['contacto', 'persona de contacto'],
        'departamento' => ['dep', 'depto', 'departamento id'],
        'es_cliente' => ['cliente', 'de cliente'],
        'es_proveedor' => ['proveedor', 'de proveedor'],
    ];

    /** Longitud máxima de cada texto (columnas de la tabla). */
    private const LARGO = ['nombre' => 255, 'direccion' => 255, 'ciudad' => 100, 'provincia' => 100, 'codigo_postal' => 15,
        'email' => 255, 'telefono' => 50, 'contacto_email' => 255, 'contacto_telefono' => 50, 'apellidos' => 100];

    /** Columnas de la hoja que se resuelven a un id (no se guardan como texto). */
    private const REFERENCIAS = ['pais' => 'pais_id', 'departamento' => 'departamento_id', 'contacto' => 'contacto_id'];

    /** Columnas que se enseñan en la vista previa (además del nombre). */
    public const RESUMEN = [
        'contactos' => ['email' => 'Email', 'telefono' => 'Teléfono', 'es_cliente' => 'Cliente', 'es_proveedor' => 'Proveedor'],
        'clientes' => ['nif' => 'NIF/CIF', 'ciudad' => 'Ciudad', 'pais' => 'País', 'contacto' => 'Contacto'],
        'proveedores' => ['nif' => 'NIF/CIF', 'pais' => 'País', 'email' => 'Email', 'contacto' => 'Contacto'],
        'equipo' => ['apellidos' => 'Apellidos', 'email' => 'Email', 'departamento' => 'Departamento', 'pais' => 'País'],
    ];

    /** @var array<string, array<string, list<int|string>>> */
    private array $mapas = [];
    /** @var array<int, array<string, mixed>> registros activos de la entidad, por id */
    private array $actuales = [];
    /** @var array<int, array<string, mixed>> contactos por id */
    private array $contactos = [];

    public function __construct(private readonly Connection $db)
    {
    }

    public function analizar(string $entidad, array $hoja, string $modo): ResultadoImportacion
    {
        if (!in_array($entidad, self::ENTIDADES, true)) {
            throw new \InvalidArgumentException('Entidad no importable: ' . $entidad);
        }
        $r = new ResultadoImportacion();
        $modo = $modo === ImportadorOportunidades::ACTUALIZAR ? ImportadorOportunidades::ACTUALIZAR : ImportadorOportunidades::OMITIR;
        if ($hoja === []) {
            $r->errores[] = 'La hoja está vacía.';
            return $r;
        }
        $columnas = Columnas::de($entidad);
        $indice = Cabecera::indice($columnas, self::ALIAS, $hoja[0], $r);
        if ($r->errores !== []) {
            return $r;
        }
        $this->cargar($entidad);
        $vistos = [];
        foreach (array_slice($hoja, 1) as $i => $fila) {
            if (array_filter($fila, static fn (mixed $v): bool => Texto::texto($v) !== null) === []) {
                continue;
            }
            $celda = static fn (string $clave): ?string => isset($indice[$clave]) ? Texto::texto($fila[$indice[$clave]] ?? null) : null;
            $r->filas[] = $this->fila($entidad, $i + 2, $celda, $indice, $columnas, $vistos, $modo);
        }
        if ($r->filas === []) {
            $r->errores[] = 'La hoja no tiene ningún registro debajo de los títulos.';
        }
        return $r;
    }

    /** @return array{creadas: int, actualizadas: int, omitidas: int, ids: list<int>} */
    public function aplicar(string $entidad, ResultadoImportacion $r): array
    {
        if (!$r->importable()) {
            throw new \LogicException('La importación tiene errores: no se guarda nada.');
        }
        $tabla = self::TABLA[$entidad];
        return $this->db->transaction(function (Connection $db) use ($entidad, $tabla, $r): array {
            $out = ['creadas' => 0, 'actualizadas' => 0, 'omitidas' => $r->cuenta(ResultadoImportacion::OMITIDA), 'ids' => []];
            foreach ($r->filas as $f) {
                if ($f['estado'] === ResultadoImportacion::NUEVA) {
                    $id = (int) $db->insert($tabla, $f['datos'] + ($entidad === 'contactos' ? [] : ['activo' => 1]));
                    $out['creadas']++;
                } elseif ($f['estado'] === ResultadoImportacion::ACTUALIZA && $f['id'] !== null) {
                    $id = $f['id'];
                    $sets = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($f['datos'])));
                    $db->execute("UPDATE {$tabla} SET {$sets} WHERE id = ?", [...array_values($f['datos']), $id]);
                    $out['actualizadas']++;
                } else {
                    continue;
                }
                $out['ids'][] = $id;
                if (isset(self::PIVOTE[$entidad], $f['datos']['contacto_id'])) {
                    $this->principal($db, $entidad, $id, (int) $f['datos']['contacto_id']);
                }
            }
            if ($entidad === 'equipo') {
                // Si cambia el país de un comercial, sus oportunidades lo siguen.
                PaisDelComercial::todas($db);
            }
            return $out;
        });
    }

    /** El contacto pasa a ser el principal (y queda marcado como contacto de cliente/proveedor). */
    private function principal(Connection $db, string $entidad, int $id, int $contacto): void
    {
        [$pivote, $fk, $marca] = self::PIVOTE[$entidad];
        $db->execute("UPDATE {$pivote} SET es_principal = 0 WHERE {$fk} = ?", [$id]);
        if ($db->execute("UPDATE {$pivote} SET es_principal = 1 WHERE {$fk} = ? AND contacto_id = ?", [$id, $contacto]) === 0) {
            $db->execute("INSERT INTO {$pivote} ({$fk}, contacto_id, es_principal) VALUES (?, ?, 1)", [$id, $contacto]);
        }
        $db->execute("UPDATE contactos SET {$marca} = 1 WHERE id = ?", [$contacto]);
    }

    /**
     * @param callable(string): ?string $celda
     * @param array<string, int> $indice
     * @param array<string, array{0: string, 1: string, 2: int, 3: bool}> $columnas
     * @param array<string, int> $vistos clave de identidad => fila donde apareció
     * @return array{fila: int, estado: string, errores: list<string>, notas: list<string>, nro: ?string, resumen: array<string, ?string>, datos: array<string, mixed>, id: ?int}
     */
    private function fila(string $entidad, int $num, callable $celda, array $indice, array $columnas, array &$vistos, string $modo): array
    {
        $errores = [];
        $notas = [];
        $titulo = static fn (string $k): string => '«' . $columnas[$k][0] . '»';
        $d = [];

        foreach (array_keys($columnas) as $k) {
            if (!isset($indice[$k])) {
                continue;
            }
            $v = $celda($k);
            if (isset(self::REFERENCIAS[$k])) {
                $d[self::REFERENCIAS[$k]] = $v === null ? null : $this->referencia($k, $v, $entidad, $errores, $notas);
            } elseif ($k === 'nif') {
                $nif = Nif::normalizar($v);
                if ($nif !== null && !Nif::valido($nif)) {
                    $errores[] = "El NIF/CIF «{$v}» solo puede tener letras y números (máximo 20).";
                }
                $d['nif'] = $nif;
            } elseif ($k === 'es_cliente' || $k === 'es_proveedor') {
                $b = $v === null ? null : self::siNo($v);
                if ($b === false) {
                    $errores[] = $titulo($k) . " debe ser Sí o No («{$v}»).";
                }
                $d[$k] = is_int($b) ? $b : null;
            } else {
                $max = $entidad === 'equipo' && $k === 'nombre' ? 100 : (self::LARGO[$k] ?? 255);
                if ($v !== null && mb_strlen($v) > $max) {
                    $errores[] = $titulo($k) . " es demasiado largo (máximo {$max} caracteres).";
                }
                if ($v !== null && in_array($k, ['email', 'contacto_email'], true)) {
                    $v = mb_strtolower($v);
                    if (filter_var($v, FILTER_VALIDATE_EMAIL) === false) {
                        $errores[] = $titulo($k) . " no es un email válido («{$v}»).";
                    }
                }
                $d[$k] = $v;
            }
        }
        $nombre = $d['nombre'] ?? null;
        if ($nombre === null) {
            $errores[] = 'Falta ' . $titulo('nombre') . '.';
        }

        // ¿Ya existe? (y no se repite en la hoja)
        [$claveId, $ids, $comoSe] = $this->identidad($entidad, $d);
        if ($claveId !== null && isset($vistos[$claveId])) {
            $errores[] = "Repite el registro de la fila {$vistos[$claveId]} (mismo {$comoSe}).";
        } elseif ($claveId !== null) {
            $vistos[$claveId] = $num;
        }
        if (count($ids) > 1) {
            $errores[] = 'Hay ' . count($ids) . " registros que coinciden por {$comoSe}: "
                . ($entidad === 'clientes' || $entidad === 'proveedores' ? 'añade el NIF/CIF para distinguirlos.' : 'añade el email para distinguirlos.');
        }
        $id = count($ids) === 1 ? (int) $ids[0] : null;
        $resumen = [];
        foreach (array_keys(self::RESUMEN[$entidad]) as $k) {
            $resumen[$k] = $celda($k);
        }
        $base = ['fila' => $num, 'errores' => [], 'notas' => [], 'nro' => $nombre, 'resumen' => $resumen, 'datos' => [], 'id' => $id];

        if ($id !== null && $modo === ImportadorOportunidades::OMITIR && $errores === []) {
            return ['estado' => ResultadoImportacion::OMITIDA, 'notas' => ['Ya existe: se deja como está.']] + $base;
        }
        if ($errores !== []) {
            return ['estado' => ResultadoImportacion::ERROR, 'errores' => $errores] + $base;
        }
        if ($id === null) {
            $datos = array_filter($d, static fn (mixed $v): bool => $v !== null);
            if ($entidad === 'contactos') {
                $datos += ['es_cliente' => 0, 'es_proveedor' => 0];
            }
            return ['estado' => ResultadoImportacion::NUEVA, 'notas' => $notas, 'datos' => $datos] + $base;
        }
        // Actualizar: solo lo que la hoja trae con valor y cambia.
        $actual = $this->actuales[$id];
        $cambios = [];
        foreach ($d as $campo => $valor) {
            if ($valor === null || (string) $valor === (string) ($actual[$campo] ?? '')) {
                continue;
            }
            // Un nombre que solo cambia de mayúsculas o tildes es el mismo: no se reescribe.
            if (in_array($campo, ['nombre', 'apellidos'], true) && Texto::clave($valor) === Texto::clave($actual[$campo] ?? '')) {
                continue;
            }
            $cambios[$campo] = $valor;
        }
        if (isset($cambios['contacto_id']) && isset(self::PIVOTE[$entidad])) {
            // contacto_id de la tabla es el principal heredado; aplicar() también ajusta la pivote.
            $notas[] = 'Cambia el contacto principal.';
        }
        if ($cambios === []) {
            return ['estado' => ResultadoImportacion::OMITIDA, 'notas' => ['Ya está igual: sin cambios.']] + $base;
        }
        $porCampo = array_flip(self::REFERENCIAS);
        array_unshift($notas, 'Cambia: ' . implode(', ', array_map(static fn (string $c): string => mb_strtolower($columnas[$porCampo[$c] ?? $c][0] ?? $c), array_keys($cambios))) . '.');
        return ['estado' => ResultadoImportacion::ACTUALIZA, 'notas' => $notas, 'datos' => $cambios] + $base;
    }

    /**
     * Clave única en la hoja, ids que coinciden en la BD y cómo se ha buscado.
     *
     * @param array<string, mixed> $d
     * @return array{0: ?string, 1: list<int>, 2: string}
     */
    private function identidad(string $entidad, array $d): array
    {
        $nombre = Texto::clave($d['nombre'] ?? '');
        switch ($entidad) {
            case 'clientes':
            case 'proveedores':
                if (($d['nif'] ?? null) !== null) {
                    $ids = $this->mapas['nif'][$d['nif']] ?? [];
                    if ($ids === []) {
                        // Mismo nombre sin NIF guardado: es la misma empresa, que ahora tendrá NIF.
                        $ids = array_values(array_filter($this->mapas['nombre'][$nombre] ?? [], fn (int $i): bool => ($this->actuales[$i]['nif'] ?? null) === null));
                    }
                    return ['nif:' . $d['nif'], $ids, 'NIF/CIF'];
                }
                return $nombre === '' ? [null, [], 'nombre'] : ['nombre:' . $nombre, $this->mapas['nombre'][$nombre] ?? [], 'nombre'];
            case 'equipo':
                if (($d['email'] ?? null) !== null) {
                    return ['email:' . $d['email'], $this->mapas['email'][$d['email']] ?? [], 'email'];
                }
                $completo = Texto::clave(trim(($d['nombre'] ?? '') . ' ' . ($d['apellidos'] ?? '')));
                return $completo === '' ? [null, [], 'nombre'] : ['nombre:' . $completo, $this->mapas['completo'][$completo] ?? [], 'nombre y apellidos'];
            default: // contactos
                if (($d['email'] ?? null) !== null) {
                    return ['email:' . $d['email'], $this->mapas['email'][$d['email']] ?? [], 'email'];
                }
                return $nombre === '' ? [null, [], 'nombre'] : ['nombre:' . $nombre, $this->mapas['nombre'][$nombre] ?? [], 'nombre'];
        }
    }

    /**
     * @param list<string> $errores
     * @param list<string> $notas
     */
    private function referencia(string $k, string $v, string $entidad, array &$errores, array &$notas): int|string|null
    {
        if ($k === 'pais') {
            $ids = strlen($v) === 2 ? ($this->mapas['pais_codigo'][strtoupper($v)] ?? []) : [];
            $ids = $ids !== [] ? $ids : ($this->mapas['pais'][Texto::clave($v)] ?? []);
            if (count($ids) !== 1) {
                $errores[] = "El país «{$v}» no existe: añádelo en Ajustes → Países (o usa su código ISO, p. ej. ES).";
                return null;
            }
            return $ids[0];
        }
        if ($k === 'departamento') {
            $ids = $this->mapas['departamento'][Texto::clave($v)] ?? [];
            if (count($ids) !== 1) {
                $errores[] = "El departamento «{$v}» no existe: créalo en Ajustes → Departamentos.";
                return null;
            }
            return $ids[0];
        }
        // contacto principal (clientes y proveedores), por email o por nombre
        $ids = str_contains($v, '@') ? ($this->mapas['contacto_email'][mb_strtolower($v)] ?? []) : ($this->mapas['contacto_nombre'][Texto::clave($v)] ?? []);
        if ($ids === []) {
            $errores[] = "El contacto «{$v}» no existe: impórtalo antes en Contactos.";
            return null;
        }
        if (count($ids) > 1) {
            $errores[] = "Hay varios contactos llamados «{$v}»: usa su email.";
            return null;
        }
        $marca = self::PIVOTE[$entidad][2] ?? null;
        if ($marca !== null && (int) ($this->contactos[$ids[0]][$marca] ?? 0) === 0) {
            $notas[] = "«{$v}» se marcará como contacto de " . ($entidad === 'clientes' ? 'cliente.' : 'proveedor.');
        }
        return $ids[0];
    }

    /** «Sí», «si», «x», «1», «true»… → 1; «No», «0», «false» → 0; otra cosa → false. */
    private static function siNo(string $v): int|false
    {
        $k = Texto::clave($v);
        return match (true) {
            in_array($k, ['si', 's', 'x', '1', 'true', 'verdadero', 'yes', 'y'], true) => 1,
            in_array($k, ['no', 'n', '0', 'false', 'falso'], true) => 0,
            default => false,
        };
    }

    private function cargar(string $entidad): void
    {
        $agrupar = static function (array $filas, callable $clave): array {
            $out = [];
            foreach ($filas as $f) {
                $k = $clave($f);
                if ($k !== null && $k !== '') {
                    $out[$k][] = is_numeric($f['id']) ? (int) $f['id'] : (string) $f['id'];
                }
            }
            return $out;
        };
        $paises = $this->db->select('SELECT id, nombre, codigo FROM paises');
        $this->mapas['pais'] = $agrupar($paises, static fn (array $f): string => Texto::clave($f['nombre']));
        $this->mapas['pais_codigo'] = $agrupar($paises, static fn (array $f): string => strtoupper((string) $f['codigo']));
        $this->mapas['departamento'] = [];
        foreach ($this->db->select('SELECT id, nombre FROM departamentos') as $dep) {
            foreach (array_unique([Texto::clave($dep['id']), Texto::clave($dep['nombre'])]) as $k) {
                $this->mapas['departamento'][$k][] = (string) $dep['id'];
            }
        }
        $contactos = $this->db->select('SELECT id, nombre, email, telefono, es_cliente, es_proveedor FROM contactos');
        $this->contactos = array_column($contactos, null, 'id');
        $this->mapas['contacto_email'] = $agrupar($contactos, static fn (array $f): ?string => $f['email'] === null ? null : mb_strtolower(trim((string) $f['email'])));
        $this->mapas['contacto_nombre'] = $agrupar($contactos, static fn (array $f): string => Texto::clave($f['nombre']));

        $tabla = self::TABLA[$entidad];
        $filas = $this->db->select("SELECT * FROM {$tabla}" . ($entidad === 'contactos' ? '' : ' WHERE activo = 1'));
        $this->actuales = array_column($filas, null, 'id');
        $this->mapas['nombre'] = $agrupar($filas, static fn (array $f): string => Texto::clave($f['nombre']));
        $this->mapas['email'] = $agrupar($filas, static fn (array $f): ?string => ($f['email'] ?? null) === null ? null : mb_strtolower(trim((string) $f['email'])));
        $this->mapas['nif'] = $agrupar($filas, static fn (array $f): ?string => Nif::normalizar($f['nif'] ?? null));
        $this->mapas['completo'] = $agrupar($filas, static fn (array $f): string => Texto::clave(trim($f['nombre'] . ' ' . ($f['apellidos'] ?? ''))));
    }
}
