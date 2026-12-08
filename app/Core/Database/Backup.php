<?php
declare(strict_types=1);

namespace App\Core\Database;

defined('APP_ENTRY') || exit;

/**
 * Copias de seguridad cifradas de MySQL/MariaDB.
 *
 * Formato del fichero (.crmbk):
 *   "CRMBK1" (6) · sal (16) · IV (12) · etiqueta GCM (16) · datos cifrados
 *   datos = gzip(volcado SQL de mysqldump, sin DEFINER)
 *   clave = PBKDF2-SHA256(frase de paso, sal, 600 000 iteraciones, 32 bytes) → AES-256-GCM
 *
 * Seguridad:
 *   - La frase de paso no se guarda en ningún sitio: sin ella la copia no se puede abrir.
 *   - GCM autentica el contenido: una copia alterada o una frase incorrecta fallan al descifrar.
 *   - Las credenciales de la BD pasan a los clientes en un fichero temporal 0600 (nunca en argumentos)
 *     y los procesos se lanzan sin shell (proc_open con array).
 *   - La restauración solo se hace sobre una base de datos vacía.
 */
final class Backup
{
    private const MAGIC = 'CRMBK1';
    private const ITERATIONS = 600_000;
    public const MIN_PASSPHRASE = 16;

    /**
     * @param array<string, mixed> $db  configuración de conexión (host, port, database, username, password)
     * @param string $binDir directorio de mysqldump/mysql ('' = buscar en el PATH)
     */
    public function __construct(private readonly array $db, private readonly string $binDir = '')
    {
    }

    /** Crea la copia cifrada en $file y devuelve su tamaño en bytes. */
    public function crear(string $file, string $passphrase): int
    {
        self::validarFrase($passphrase);
        $sql = $this->run('mysqldump', [
            '--single-transaction', '--routines', '--triggers', '--hex-blob',
            '--default-character-set=utf8mb4', '--skip-comments',
            (string) $this->db['database'],
        ]);
        if (!str_contains($sql, 'CREATE TABLE')) {
            throw new DatabaseException('El volcado está vacío: no se ha creado la copia.');
        }
        // Sin DEFINER: la copia se puede restaurar con otro usuario o en otro servidor.
        $sql = (string) preg_replace('/\s*DEFINER=`[^`]+`@`[^`]+`/', '', $sql);

        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt((string) gzencode($sql, 9), 'aes-256-gcm', self::key($passphrase, $salt), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new DatabaseException('No se pudo cifrar la copia.');
        }
        $data = self::MAGIC . $salt . $iv . $tag . $cipher;

        $old = umask(0077);
        try {
            if (@file_put_contents($file, $data, LOCK_EX) === false) {
                throw new DatabaseException("No se pudo escribir {$file}.");
            }
        } finally {
            umask($old);
        }
        @chmod($file, 0600);
        return strlen($data);
    }

    /** Descifra una copia y devuelve el SQL (lanza excepción si la frase es incorrecta o el fichero está alterado). */
    public static function descifrar(string $file, string $passphrase): string
    {
        $data = @file_get_contents($file);
        if (!is_string($data) || strlen($data) < 50 || !str_starts_with($data, self::MAGIC)) {
            throw new DatabaseException('El fichero no es una copia del CRM.');
        }
        $salt = substr($data, 6, 16);
        $iv = substr($data, 22, 12);
        $tag = substr($data, 34, 16);
        $plain = openssl_decrypt(substr($data, 50), 'aes-256-gcm', self::key($passphrase, $salt), OPENSSL_RAW_DATA, $iv, $tag);
        if ($plain === false) {
            throw new DatabaseException('No se pudo descifrar: frase de paso incorrecta o copia alterada.');
        }
        $sql = @gzdecode($plain);
        if (!is_string($sql)) {
            throw new DatabaseException('La copia está dañada (no se pudo descomprimir).');
        }
        return $sql;
    }

    /** Restaura la copia en la base de datos de esta configuración, que debe estar vacía. */
    public function restaurar(string $file, string $passphrase): void
    {
        $sql = self::descifrar($file, $passphrase);
        $conn = new Connection(['driver' => 'mysql'] + $this->db);
        if ($conn->select('SHOW TABLES') !== []) {
            throw new DatabaseException("La base de datos «{$this->db['database']}» no está vacía: restaura en una vacía.");
        }
        $this->run('mysql', ['--default-character-set=utf8mb4', (string) $this->db['database']], $sql);
    }

    public static function validarFrase(string $passphrase): void
    {
        if (mb_strlen($passphrase) < self::MIN_PASSPHRASE) {
            throw new DatabaseException('La frase de paso debe tener al menos ' . self::MIN_PASSPHRASE . ' caracteres.');
        }
    }

    private static function key(string $passphrase, string $salt): string
    {
        return hash_pbkdf2('sha256', $passphrase, $salt, self::ITERATIONS, 32, true);
    }

    /**
     * Ejecuta mysqldump o mysql con las credenciales en un fichero temporal 0600.
     *
     * @param list<string> $args
     */
    private function run(string $tool, array $args, ?string $stdin = null): string
    {
        $bin = $this->binDir !== '' ? rtrim($this->binDir, '/\\') . DIRECTORY_SEPARATOR . $tool : $tool;
        if (PHP_OS_FAMILY === 'Windows' && $this->binDir !== '' && is_file($bin . '.exe')) {
            $bin .= '.exe';
        }
        $cnf = tempnam(sys_get_temp_dir(), 'crmcnf');
        if ($cnf === false) {
            throw new DatabaseException('No se pudo crear el fichero temporal de credenciales.');
        }
        @chmod($cnf, 0600);
        $esc = static fn (mixed $v): string => '"' . addcslashes((string) $v, "\\\"") . '"';
        file_put_contents($cnf, "[client]\nhost=" . $esc($this->db['host'] ?? '127.0.0.1')
            . "\nport=" . (int) ($this->db['port'] ?? 3306)
            . "\nuser=" . $esc($this->db['username'] ?? '')
            . "\npassword=" . $esc($this->db['password'] ?? '') . "\n");
        try {
            $proc = proc_open(
                [$bin, '--defaults-extra-file=' . $cnf, ...$args],
                [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes
            );
            if (!is_resource($proc)) {
                throw new DatabaseException("No se pudo ejecutar {$tool}.");
            }
            if ($stdin !== null) {
                fwrite($pipes[0], $stdin);
            }
            fclose($pipes[0]);
            $out = (string) stream_get_contents($pipes[1]);
            $err = (string) stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            if (proc_close($proc) !== 0) {
                throw new DatabaseException("{$tool} falló: " . trim(mb_substr($err, 0, 500)));
            }
            return $out;
        } finally {
            @unlink($cnf);
        }
    }
}
