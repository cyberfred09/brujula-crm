<?php
declare(strict_types=1);

namespace App\Domain\Crm;

use App\Core\Database\Connection;

defined('APP_ENTRY') || exit;

/**
 * Tipos de cambio respecto al EUR (1 EUR = tasa moneda), con caché diaria en `tipos_cambio`.
 *
 * Fuentes (ADR 0007):
 *   1. BCE — tipos de referencia oficiales (~30 monedas: USD, GBP, CHF, MXN…), sin clave.
 *   2. ExchangeRate-API (open.er-api.com) — para las que el BCE no publica (CLP, COP, MAD…), sin clave.
 * Se descargan las monedas de la instalación (tabla `monedas`, ADR 0013); las dos fuentes cubren
 * todas las de MonedasDelMundo.
 * Solo se envían peticiones GET a URL fijas: ningún dato del CRM sale del servidor.
 *
 * Si no hay conexión se usa el último tipo guardado (y se indica su fecha). Sin ninguno → null.
 */
final class TipoCambioService
{
    public const URL_BCE = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-daily.xml';
    public const URL_ERAPI = 'https://open.er-api.com/v6/latest/EUR';

    /** @var callable(string): ?string */
    private $fetch;
    private bool $intentado = false;

    /** @var array<string, string> fuente => motivo del último fallo (para la consola y el log) */
    private array $errores = [];

    /** @param callable(string): ?string|null $fetch descarga una URL (inyectable en tests) */
    public function __construct(private readonly Connection $db, ?callable $fetch = null)
    {
        $this->fetch = $fetch ?? self::httpGet(...);
    }

    /**
     * Tipo para hoy (descargándolo si hace falta) o el último disponible.
     *
     * @return array{tasa: float, fecha: string, fuente: string}|null
     */
    public function tasa(string $moneda): ?array
    {
        if ($moneda === Monedas::BASE) {
            return ['tasa' => 1.0, 'fecha' => date('Y-m-d'), 'fuente' => 'base'];
        }
        if (!isset(MonedasDelMundo::LISTA[$moneda])) {
            return null;
        }
        $hoy = $this->ultima($moneda);
        if (($hoy === null || $hoy['fecha'] < date('Y-m-d', strtotime('-1 day'))) && !$this->intentado) {
            $this->actualizar();
            $hoy = $this->ultima($moneda);
        }
        return $hoy;
    }

    /**
     * Descarga los tipos del día de todas las monedas admitidas y los guarda.
     *
     * @return array<string, float> moneda => tasa guardada
     */
    public function actualizar(): array
    {
        $this->intentado = true;
        $faltan = array_values(array_diff((new MonedaRepository($this->db))->codigos(), [Monedas::BASE]));
        $guardadas = [];

        [$fechaBce, $bce] = $this->leerBce();
        foreach ($bce as $moneda => $tasa) {
            if (in_array($moneda, $faltan, true)) {
                $this->guardar($moneda, $fechaBce, $tasa, 'BCE');
                $guardadas[$moneda] = $tasa;
            }
        }
        $faltan = array_diff($faltan, array_keys($guardadas));
        if ($faltan !== []) {
            [$fechaEr, $er] = $this->leerErApi();
            foreach ($faltan as $moneda) {
                if (isset($er[$moneda])) {
                    $this->guardar($moneda, $fechaEr, $er[$moneda], 'ExchangeRate-API');
                    $guardadas[$moneda] = $er[$moneda];
                }
            }
        }
        return $guardadas;
    }

    /**
     * Pone a las oportunidades en otra moneda que aún no tienen tipo de cambio el último disponible.
     *
     * @return int oportunidades completadas
     */
    public function completarPendientes(): int
    {
        $completadas = 0;
        foreach ($this->db->select("SELECT id, moneda FROM oportunidades WHERE moneda <> 'EUR' AND tasa_eur IS NULL") as $op) {
            $t = $this->ultima((string) $op['moneda']);
            if ($t !== null) {
                $this->db->execute('UPDATE oportunidades SET tasa_eur = ?, tasa_fecha = ? WHERE id = ?', [number_format($t['tasa'], 8, '.', ''), $t['fecha'], (int) $op['id']]);
                $completadas++;
            }
        }
        return $completadas;
    }

    /**
     * Tipo guardado del día $fecha o el anterior más próximo (BCE primero en la misma fecha); si no hay
     * ninguno anterior, el último disponible. Nunca descarga: para importaciones en bloque.
     *
     * @return array{tasa: float, fecha: string, fuente: string}|null
     */
    public function enFecha(string $moneda, string $fecha): ?array
    {
        if ($moneda === Monedas::BASE) {
            return ['tasa' => 1.0, 'fecha' => $fecha, 'fuente' => 'base'];
        }
        $row = $this->db->selectOne(
            "SELECT tasa, fecha, fuente FROM tipos_cambio WHERE moneda = ? AND fecha <= ?
              ORDER BY fecha DESC, (fuente = 'BCE') DESC LIMIT 1",
            [$moneda, $fecha]
        );
        return $row === null ? $this->ultima($moneda) : ['tasa' => (float) $row['tasa'], 'fecha' => (string) $row['fecha'], 'fuente' => (string) $row['fuente']];
    }

    /** @return array{tasa: float, fecha: string, fuente: string}|null */
    public function ultima(string $moneda): ?array
    {
        // El BCE es la referencia oficial: un tipo suyo de los últimos 4 días (no publica en fines de
        // semana ni festivos) tiene prioridad sobre uno más reciente de la fuente secundaria.
        $row = $this->db->selectOne(
            "SELECT tasa, fecha, fuente FROM tipos_cambio WHERE moneda = ?
              ORDER BY (fuente = 'BCE' AND fecha >= ?) DESC, fecha DESC LIMIT 1",
            [$moneda, date('Y-m-d', strtotime('-4 days'))]
        );
        return $row === null ? null : ['tasa' => (float) $row['tasa'], 'fecha' => (string) $row['fecha'], 'fuente' => (string) $row['fuente']];
    }

    private function guardar(string $moneda, string $fecha, float $tasa, string $fuente): void
    {
        if ($tasa <= 0) {
            return;
        }
        $this->db->execute(
            'INSERT INTO tipos_cambio (moneda, fecha, tasa, fuente) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE tasa = VALUES(tasa), fuente = VALUES(fuente)',
            [$moneda, $fecha, number_format($tasa, 8, '.', ''), $fuente]
        );
    }

    /** @return array{0: string, 1: array<string, float>} */
    private function leerBce(): array
    {
        $xml = ($this->fetch)(self::URL_BCE);
        if (!is_string($xml) || $xml === '') {
            $this->fallo('BCE', self::URL_BCE);
            return [date('Y-m-d'), []];
        }
        $fecha = preg_match("/time=['\"](\d{4}-\d{2}-\d{2})['\"]/", $xml, $m) ? $m[1] : date('Y-m-d');
        $tasas = [];
        preg_match_all("/currency=['\"]([A-Z]{3})['\"]\s+rate=['\"]([0-9.]+)['\"]/", $xml, $mm, PREG_SET_ORDER);
        foreach ($mm as $r) {
            $tasas[$r[1]] = (float) $r[2];
        }
        return [$fecha, $tasas];
    }

    /** @return array{0: string, 1: array<string, float>} */
    private function leerErApi(): array
    {
        $json = ($this->fetch)(self::URL_ERAPI);
        $data = is_string($json) ? json_decode($json, true) : null;
        if (!is_array($data) || ($data['result'] ?? '') !== 'success' || !is_array($data['rates'] ?? null)) {
            $this->fallo('ExchangeRate-API', self::URL_ERAPI);
            return [date('Y-m-d'), []];
        }
        $fecha = isset($data['time_last_update_unix']) ? date('Y-m-d', (int) $data['time_last_update_unix']) : date('Y-m-d');
        return [$fecha, array_map('floatval', array_filter($data['rates'], 'is_numeric'))];
    }

    /** @return array<string, string> fuentes que fallaron en la última actualización y por qué */
    public function errores(): array
    {
        return $this->errores;
    }

    private function fallo(string $fuente, string $url): void
    {
        $this->errores[$fuente] = self::$ultimoError !== '' ? self::$ultimoError : 'respuesta no válida';
        error_log("[CRM] Tipos de cambio: {$fuente} no disponible ({$url}): {$this->errores[$fuente]}");
    }

    private static string $ultimoError = '';

    /**
     * GET con verificación TLS y tiempo límite; null si falla.
     * Usa curl con el almacén de certificados del sistema operativo (CURLSSLOPT_NATIVE_CA) cuando existe:
     * los paquetes de certificados que traen PHP/XAMPP envejecen y rechazan cadenas nuevas (p. ej. la del BCE).
     * Nunca se desactiva la verificación del certificado.
     */
    private static function httpGet(string $url): ?string
    {
        self::$ultimoError = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_USERAGENT => 'BrujulaCRM/1.0',
                CURLOPT_MAXFILESIZE => 2_000_000,
            ] + (defined('CURLOPT_SSL_OPTIONS') && defined('CURLSSLOPT_NATIVE_CA') ? [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA] : []));
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if ($body === false || $code !== 200) {
                self::$ultimoError = $body === false ? curl_error($ch) : "HTTP {$code}";
            }
            curl_close($ch);
            return is_string($body) && $code === 200 ? $body : null;
        }

        $ctx = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => 8, 'ignore_errors' => true, 'header' => "User-Agent: BrujulaCRM/1.0\r\nAccept: */*\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx, 0, 2_000_000);
        $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        $ok = isset($headers[0]) && preg_match('~^HTTP/\S+\s+200~', (string) $headers[0]);
        if ($body === false || !$ok) {
            self::$ultimoError = (string) (error_get_last()['message'] ?? ($headers[0] ?? 'sin respuesta'));
        }
        return $body !== false && $ok ? $body : null;
    }
}
