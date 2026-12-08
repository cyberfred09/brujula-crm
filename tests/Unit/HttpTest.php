<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Config;
use App\Core\Database\DatabaseException;
use App\Core\Database\MysqlDriver;
use App\Core\Database\PgsqlDriver;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Tests\TestCase;

final class HttpTest extends TestCase
{
    /** Ruta interna correcta en todos los modos de despliegue. */
    public function testPathResolutionAcrossDeployments(): void
    {
        $cases = [
            // [REQUEST_URI, SCRIPT_NAME, basePath esperado, path esperado]
            ['/install', '/index.php', '', '/install'],                                   // DocumentRoot = public
            ['/', '/index.php', '', '/'],
            ['/miapp/install?step=2', '/miapp/public/index.php', '/miapp', '/install'],  // subcarpeta + rewrite
            ['/miapp/', '/miapp/public/index.php', '/miapp', '/'],
            ['/miapp', '/miapp/public/index.php', '/miapp', '/'],
            ['/miapp/public/install', '/miapp/public/index.php', '/miapp', '/install'],  // acceso directo a /public
            ['/miapp/index.php/install', '/miapp/index.php', '/miapp', '/install'],      // sin mod_rewrite
            ['/miapp/blog/a%20b/', '/miapp/public/index.php', '/miapp', '/blog/a b'],
            ['/miapperos/x', '/miapp/public/index.php', '/miapp', '/miapperos/x'],       // prefijo parecido no se recorta
        ];
        foreach ($cases as [$uri, $script, $base, $path]) {
            $request = Request::create('GET', $uri, [], ['SCRIPT_NAME' => $script]);
            $this->assertSame($base, $request->basePath(), "basePath de {$uri}");
            $this->assertSame($path, $request->path(), "path de {$uri}");
        }
    }

    public function testRequestHeadersAndUrl(): void
    {
        $request = Request::create('post', '/miapp/x?a=1', ['b' => '2'], [
            'SCRIPT_NAME' => '/miapp/public/index.php',
            'HTTP_X_CSRF_TOKEN' => 'abc',
            'CONTENT_TYPE' => 'application/json',
        ]);
        $this->assertSame('POST', $request->method());
        $this->assertSame('1', $request->query('a'));
        $this->assertSame('2', $request->input('b'));
        $this->assertSame('abc', $request->header('X-CSRF-Token'));
        $this->assertSame('application/json', $request->header('content-type'));
        $this->assertSame('/miapp/install', $request->url('/install'));
        $this->assertFalse($request->isSecure());
        $this->assertTrue(Request::create('GET', '/', [], ['HTTPS' => 'on'])->isSecure());
    }

    public function testRequestIsImmutable(): void
    {
        $a = Request::create('GET', '/');
        $b = $a->withAttribute('k', 'v');
        $this->assertSame(null, $a->attribute('k'));
        $this->assertSame('v', $b->attribute('k'));
    }

    public function testRedirectRejectsOpenRedirects(): void
    {
        $this->assertSame('/miapp/install', Response::redirect('/miapp/install')->header('location'));
        foreach (['https://evil.com', '//evil.com', '/\\evil.com', "/x\r\nSet-Cookie: a=b", 'javascript:x'] as $bad) {
            $this->assertThrows(\InvalidArgumentException::class, fn () => Response::redirect($bad));
        }
    }

    public function testHeaderInjectionRejected(): void
    {
        $this->assertThrows(\InvalidArgumentException::class, fn () => Response::html('')->withHeader('X-A', "v\r\nX-B: c"));
    }

    public function testJsonResponseIsSafeForHtmlContexts(): void
    {
        $body = Response::json(['x' => '</script>'])->body();
        $this->assertStringNotContains('</script>', $body);
    }

    public function testConfigDotNotation(): void
    {
        $config = new Config(['app' => ['debug' => false, 'nested' => ['k' => 'v']]]);
        $this->assertSame(false, $config->get('app.debug', true));
        $this->assertSame('v', $config->get('app.nested.k'));
        $this->assertSame('d', $config->get('app.missing', 'd'));
        $this->assertTrue($config->has('app.debug'));
        $this->assertFalse($config->has('app.nope'));
        $config->set('database.host', 'postgres_db');
        $this->assertSame('postgres_db', $config->get('database.host'));
    }

    public function testDriversRejectDsnInjection(): void
    {
        $pg = new PgsqlDriver();
        $this->assertSame(
            "pgsql:host=postgres_db;port=5432;dbname=app_db;options='--client_encoding=UTF8'",
            $pg->dsn(['host' => 'postgres_db', 'database' => 'app_db'])
        );
        $this->assertThrows(DatabaseException::class, fn () => $pg->dsn(['host' => 'h;sslmode=disable', 'database' => 'd']));
        $this->assertThrows(DatabaseException::class, fn () => $pg->dsn(['host' => 'h', 'database' => 'd;user=postgres']));
        $this->assertThrows(DatabaseException::class, fn () => $pg->dsn(['host' => 'h', 'database' => 'd', 'port' => 70000]));
        $this->assertSame('"a""b"', $pg->quoteIdentifier('a"b'));
        $this->assertSame('`a``b`', (new MysqlDriver())->quoteIdentifier('a`b'));
    }
}
