<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\Http\HttpException;
use App\Core\Router\Router;
use App\Tests\TestCase;

final class RouterTest extends TestCase
{
    public function testStaticRoute(): void
    {
        $router = new Router();
        $router->get('/', 'home');
        $router->get('/about', 'about');
        [$route] = $router->match('GET', '/about');
        $this->assertSame('about', $route->handler);
        [$route] = $router->match('GET', '/');
        $this->assertSame('home', $route->handler);
    }

    public function testParametersAndConstraints(): void
    {
        $router = new Router();
        $router->get('/pages/{id:\d+}', 'byId');
        $router->get('/pages/{slug}', 'bySlug');
        $router->get('/archive/{year:\d{4}}/{month:\d{2}}', 'archive');

        [$route, $params] = $router->match('GET', '/pages/42');
        $this->assertSame('byId', $route->handler);
        $this->assertSame(['id' => '42'], $params);

        [$route, $params] = $router->match('GET', '/pages/hola-mundo');
        $this->assertSame('bySlug', $route->handler);
        $this->assertSame(['slug' => 'hola-mundo'], $params);

        [, $params] = $router->match('GET', '/archive/2026/11');
        $this->assertSame(['year' => '2026', 'month' => '11'], $params);
    }

    public function testParamDoesNotCrossSegments(): void
    {
        $router = new Router();
        $router->get('/pages/{slug}', 'x');
        $this->assertThrows(HttpException::class, fn () => $router->match('GET', '/pages/a/b'),
            fn (HttpException $e) => $this->assertSame(404, $e->status()));
    }

    public function testMethodNotAllowedReportsAllowHeader(): void
    {
        $router = new Router();
        $router->get('/login', 'form');
        $router->post('/login', 'submit');
        $router->delete('/session', 'logout');
        $this->assertThrows(HttpException::class, fn () => $router->match('PUT', '/login'), function (HttpException $e): void {
            $this->assertSame(405, $e->status());
            $this->assertSame('GET, POST', $e->headers()['Allow']);
        });
    }

    public function testHeadFallsBackToGet(): void
    {
        $router = new Router();
        $router->get('/feed', 'feed');
        [$route] = $router->match('HEAD', '/feed');
        $this->assertSame('feed', $route->handler);
    }

    public function testGroupsPrefixAndMiddleware(): void
    {
        $router = new Router();
        $router->group('/admin', function (Router $r): void {
            $r->get('/', 'dashboard');
            $r->group('pages', function (Router $r): void {
                $r->get('/{id:\d+}/edit', 'edit')->can('page.edit');
            });
        }, ['AuthMw']);

        [$route] = $router->match('GET', '/admin');
        $this->assertSame('dashboard', $route->handler);
        [$route, $params] = $router->match('GET', '/admin/pages/7/edit');
        $this->assertSame('edit', $route->handler);
        $this->assertSame(['id' => '7'], $params);
        $this->assertSame(['AuthMw'], $route->getMiddleware());
        $this->assertSame('page.edit', $route->getPermission());
    }

    public function testManyRoutesAcrossChunks(): void
    {
        $router = new Router();
        for ($i = 0; $i < 250; $i++) {
            $router->get("/r{$i}/{id:\d+}", "h{$i}");
        }
        [$route, $params] = $router->match('GET', '/r249/5');
        $this->assertSame('h249', $route->handler);
        $this->assertSame(['id' => '5'], $params);
        [$route] = $router->match('GET', '/r0/1');
        $this->assertSame('h0', $route->handler);
    }

    public function testPathGeneration(): void
    {
        $router = new Router();
        $router->get('/blog/{slug}', 'post', 'blog.post');
        $this->assertSame('/blog/hola%20mundo', $router->path('blog.post', ['slug' => 'hola mundo']));
        $this->assertThrows(\InvalidArgumentException::class, fn () => $router->path('blog.post'));
    }

    public function testRejectsCapturingGroupsInParams(): void
    {
        $router = new Router();
        $this->assertThrows(\LogicException::class, fn () => $router->get('/x/{a:(foo|bar)}', 'x'));
        $router->get('/y/{a:(?:foo|bar)}', 'y');
        [$route] = $router->match('GET', '/y/bar');
        $this->assertSame('y', $route->handler);
    }

    public function testDuplicateNamesRejected(): void
    {
        $router = new Router();
        $router->get('/a', 'a', 'same');
        $this->assertThrows(\LogicException::class, fn () => $router->get('/b', 'b', 'same'));
    }

    public function testStaticPartsAreQuoted(): void
    {
        $router = new Router();
        $router->get('/file.json', 'json');
        $this->assertThrows(HttpException::class, fn () => $router->match('GET', '/fileXjson'));
    }
}
