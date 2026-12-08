<?php
declare(strict_types=1);

namespace App\Tests;

use App\Core\Application;
use App\Core\Config;
use App\Core\Database\Connection;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\Auth;
use App\Core\Security\Csrf;
use App\Core\Security\RateLimiter;
use App\Domain\Crm\TipoCambioService;

/**
 * Tests de extremo a extremo a través de todo el kernel (middlewares, router, RBAC,
 * controladores y vistas) contra la BD temporal, dentro de una transacción revertida.
 *
 * La sesión vive en memoria (CLI) y se comparte entre peticiones del mismo test,
 * como lo haría un navegador.
 */
abstract class HttpTestCase extends TestCase
{
    protected Application $app;
    protected Connection $db;
    protected string $storage;

    /** Ejecuta $test con una aplicación nueva dentro de una transacción revertida. */
    protected function withApp(callable $test): void
    {
        TestDatabase::rollback(fn (Connection $db) => $this->withAppEn($db, $test));
    }

    /** Ejecuta $test con una aplicación nueva sobre $db (sin transacción: p. ej. una BD temporal propia). */
    protected function withAppEn(Connection $db, callable $test): void
    {
        $this->db = $db;
        $this->storage = sys_get_temp_dir() . '/crm-test-' . bin2hex(random_bytes(4));
        foreach (['', '/logs', '/cache', '/sessions'] as $dir) {
            @mkdir($this->storage . $dir, 0700, true);
        }
        file_put_contents($this->storage . '/installed.lock', '{}');
        $this->app = new Application(APP_ROOT, $this->storage, new Config([
            'app' => ['name' => 'CRM test', 'debug' => true, 'timezone' => 'Europe/Madrid'],
            'database' => TestDatabase::config(),
        ]));
        $c = $this->app->container();
        $c->instance(Connection::class, $db);
        $c->instance(RateLimiter::class, new RateLimiter($this->storage . '/cache/ratelimit'));
        // Tipos de cambio sin red: respuestas fijas (tests/FakeTiposCambio.php)
        FakeTiposCambio::$sinConexion = false;
        $c->instance(TipoCambioService::class, new TipoCambioService($db, FakeTiposCambio::fetch(...)));
        try {
            $test();
        } finally {
            self::rmdir($this->storage);
        }
    }

    /** @param array<string, mixed> $post @param array<string, string> $server */
    protected function request(string $method, string $uri, array $post = [], array $server = [], string $body = ''): Response
    {
        $request = Request::create($method, '/crm' . $uri, $post, $server + [
            'SCRIPT_NAME' => '/crm/public/index.php',
            'REMOTE_ADDR' => '10.9.9.9',
            'HTTP_HOST' => 'crm.test',
        ], $body);
        $response = $this->app->handle($request);
        if ($response->status() >= 500 && getenv('CRM_DEBUG')) {
            fwrite(STDERR, "\n[{$method} {$uri}] " . strip_tags($response->body()) . "\n");
        }
        return $response;
    }

    /** POST de formulario con token CSRF válido. @param array<string, mixed> $post */
    protected function post(string $uri, array $post = []): Response
    {
        return $this->request('POST', $uri, $post + ['_csrf' => $this->csrf()]);
    }

    /** POST JSON con el token CSRF en cabecera. */
    protected function postJson(string $uri, array $data, bool $withCsrf = true): Response
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
        if ($withCsrf) {
            $server['HTTP_X_CSRF_TOKEN'] = $this->csrf();
        }
        return $this->request('POST', $uri, [], $server, (string) json_encode($data));
    }

    protected function csrf(): string
    {
        return $this->app->container()->get(Csrf::class)->token();
    }

    /** Crea un usuario con el rol indicado y devuelve su id. */
    protected function crearUsuario(string $username, string $rol, string $password = 'clave-de-prueba-123', ?int $vendedorId = null): int
    {
        return (int) $this->db->insert('usuarios', [
            'username' => $username,
            'email' => $username . '@test.local',
            'nombre_completo' => 'Usuario ' . $username,
            'password_hash' => Auth::hashPassword($password),
            'role_id' => (int) $this->db->scalar('SELECT id FROM roles WHERE slug = ?', [$rol]),
            'vendedor_id' => $vendedorId,
            'activo' => 1,
        ]);
    }

    protected function login(string $username, string $password = 'clave-de-prueba-123'): Response
    {
        $this->request('GET', '/login');
        return $this->post('/login', ['username' => $username, 'password' => $password]);
    }

    /** Crea un usuario con ese rol e inicia sesión con él. */
    protected function actingAs(string $rol, ?int $vendedorId = null): int
    {
        $username = 't_' . str_replace('-', '_', $rol) . '_' . bin2hex(random_bytes(2));
        $id = $this->crearUsuario($username, $rol, 'clave-de-prueba-123', $vendedorId);
        $response = $this->login($username);
        $this->assertSame(302, $response->status(), "login de {$username}");
        return $id;
    }

    protected function assertRedirectContains(string $needle, Response $response): void
    {
        $this->assertTrue(in_array($response->status(), [301, 302, 303], true), 'se esperaba una redirección, status ' . $response->status());
        $location = (string) $response->header('Location');
        $this->assertTrue(str_contains($location, $needle), "Location «{$location}» no contiene «{$needle}»");
    }

    protected function assertContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertTrue(str_contains($haystack, $needle), $message !== '' ? $message : "no contiene «{$needle}»");
    }

    private static function rmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
