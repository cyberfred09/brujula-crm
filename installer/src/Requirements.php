<?php
declare(strict_types=1);

namespace App\Installer;

use App\Core\Http\Request;

defined('APP_ENTRY') || exit;

/**
 * Comprobaciones previas a la instalación (pre-flight).
 *
 * Incluye una prueba HTTP real contra el propio servidor: si /config, /storage,
 * /app o /database responden 200, el servidor está exponiendo código o secretos
 * y la instalación se bloquea.
 */
final class Requirements
{
    public const OK = 'ok';
    public const WARN = 'warn';
    public const FAIL = 'fail';

    private const PHP_MIN = '8.2.0';
    private const REQUIRED_EXTENSIONS = ['pdo', 'pdo_mysql', 'mbstring', 'json', 'ctype'];
    private const RECOMMENDED_EXTENSIONS = [
        'Zend OPcache' => 'caché de código PHP (rendimiento)',
        'apcu' => 'caché en memoria L1',
        'intl' => 'formatos de fecha, moneda e idioma',
        'gd' => 'recodificar y reducir el logo de la empresa (sin GD se guarda tal cual, validado)',
        'curl' => 'descargar los tipos de cambio (sin curl se usa allow_url_fopen si está activo)',
        'sodium' => 'cifrado de secretos en la configuración (necesario cuando se usen)',
        'zlib' => 'exportar e importar hojas de Excel (.xlsx)',
        'xmlreader' => 'importar hojas de Excel (.xlsx); sin ella se puede importar en .csv',
    ];
    private const WRITABLE_DIRS = ['config', 'storage', 'storage/logs', 'storage/sessions', 'storage/cache', 'storage/app'];
    /** Archivos internos que existen y NUNCA deben servirse por HTTP. */
    private const MUST_BE_BLOCKED = [
        'config/app.example.php',
        'storage/logs/.gitkeep',
        'app/bootstrap.php',
        'database/migrations/0001_esquema_inicial.sql',
        'console',
    ];

    public function __construct(private readonly string $root)
    {
    }

    /** @return list<array{group: string, label: string, status: string, detail: string}> */
    public function check(Request $request): array
    {
        $results = [];

        $results[] = $this->item('Servidor', 'PHP ' . PHP_VERSION,
            version_compare(PHP_VERSION, self::PHP_MIN, '>=') ? self::OK : self::FAIL,
            'Se requiere PHP ' . self::PHP_MIN . ' o superior');

        $results[] = $this->item('Servidor', 'Argon2id',
            defined('PASSWORD_ARGON2ID') ? self::OK : self::FAIL,
            defined('PASSWORD_ARGON2ID') ? 'hash de contraseñas disponible' : 'PHP compilado sin Argon2 (libargon2/sodium)');
        foreach (self::REQUIRED_EXTENSIONS as $ext) {
            $results[] = $this->item('Extensiones obligatorias', $ext,
                extension_loaded($ext) ? self::OK : self::FAIL,
                extension_loaded($ext) ? 'cargada' : 'falta: instálala en PHP');
        }
        foreach (self::RECOMMENDED_EXTENSIONS as $ext => $purpose) {
            $results[] = $this->item('Extensiones recomendadas', $ext,
                extension_loaded($ext) ? self::OK : self::WARN, $purpose);
        }

        foreach (self::WRITABLE_DIRS as $dir) {
            $path = $this->root . '/' . $dir;
            $writable = is_dir($path) && is_writable($path);
            $results[] = $this->item('Permisos de escritura', $dir . '/',
                $writable ? self::OK : self::FAIL,
                $writable ? 'escribible por el servidor web' : 'el usuario del servidor web debe poder escribir aquí');
        }

        foreach (self::MUST_BE_BLOCKED as $relative) {
            $status = $this->probe($request, $relative);
            $results[] = $this->item('Aislamiento HTTP', '/' . $relative, match (true) {
                $status === null => self::WARN,
                $status === 200 => self::FAIL,
                default => self::OK,
            }, match (true) {
                $status === null => 'no se pudo comprobar automáticamente: verifica que devuelve 403',
                $status === 200 => 'EXPUESTO (HTTP 200): activa AllowOverride All o apunta el DocumentRoot a /public',
                default => "bloqueado (HTTP {$status})",
            });
        }

        $results[] = $this->item('Conexión', 'HTTPS',
            $request->isSecure() ? self::OK : self::WARN,
            $request->isSecure() ? 'conexión cifrada' : 'sin HTTPS: válido en red local, obligatorio en producción');

        return $results;
    }

    /** @param list<array{status: string}> $results */
    public static function hasFailures(array $results): bool
    {
        foreach ($results as $result) {
            if ($result['status'] === self::FAIL) {
                return true;
            }
        }
        return false;
    }

    /** @return array{group: string, label: string, status: string, detail: string} */
    private function item(string $group, string $label, string $status, string $detail): array
    {
        return compact('group', 'label', 'status', 'detail');
    }

    /**
     * Pide un archivo interno al propio servidor (siempre 127.0.0.1, nunca a hosts externos).
     * Devuelve el código HTTP o null si no fue posible comprobarlo.
     */
    private function probe(Request $request, string $relative): ?int
    {
        if (!ini_get('allow_url_fopen')) {
            return null;
        }
        $secure = $request->isSecure();
        $host = (string) $request->header('host', '127.0.0.1');
        if (!preg_match('/^[A-Za-z0-9.\-]+(?::\d{1,5})?$|^\[[0-9A-Fa-f:]+\](?::\d{1,5})?$/', $host)) {
            $host = '127.0.0.1';
        }
        // SERVER_PORT puede ser el puerto público (Host) y no el que escucha el servidor
        // (Docker 8000→80, proxies): si falla, se reintenta con el puerto estándar.
        $ports = array_values(array_unique([(int) $request->server('SERVER_PORT', $secure ? 443 : 80), $secure ? 443 : 80]));
        foreach ($ports as $port) {
            $status = $this->fetchStatus(($secure ? 'https' : 'http') . '://127.0.0.1:' . $port . $request->basePath() . '/' . $relative, $host);
            if ($status !== null) {
                return $status;
            }
        }
        return null;
    }

    private function fetchStatus(string $url, string $host): ?int
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 3,
                'ignore_errors' => true,
                'follow_location' => 0,
                'header' => "Host: {$host}\r\nUser-Agent: AppBase-Installer/1.0\r\nConnection: close\r\n",
            ],
            // Petición a nosotros mismos por IP: el certificado nunca coincidirá con 127.0.0.1.
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);

        $http_response_header = [];
        if (@file_get_contents($url, false, $context, 0, 512) === false && $http_response_header === []) {
            return null;
        }
        $headers = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers() ?? [])
            : $http_response_header;

        return isset($headers[0]) && preg_match('~^HTTP/\S+\s+(\d{3})~', $headers[0], $m) ? (int) $m[1] : null;
    }
}
