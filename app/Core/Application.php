<?php
declare(strict_types=1);

namespace App\Core;

use Closure;
use App\Core\Database\Connection;
use App\Core\Http\Pipeline;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware\CsrfMiddleware;
use App\Core\Middleware\ErrorHandlerMiddleware;
use App\Core\Middleware\InstallGuardMiddleware;
use App\Core\Middleware\RbacMiddleware;
use App\Core\Middleware\SecurityHeadersMiddleware;
use App\Core\Middleware\StartSessionMiddleware;
use App\Core\Router\Route;
use App\Core\Router\Router;
use App\Core\Database\EstadoEsquema;
use App\Core\Scheduler\Scheduler;
use App\Core\Security\Crypto;
use App\Core\Security\RateLimiter;
use App\Core\Support\Logger;
use Throwable;

defined('APP_ENTRY') || exit;

/**
 * Kernel HTTP.
 *
 * Flujo: SecurityHeaders → ErrorHandler → InstallGuard → StartSession → Csrf
 *        → Router → [middlewares de ruta → Rbac] → Action
 */
final class Application
{
    /** Nombre del producto: único sitio donde se define (plantillas, Wizard, consola). */
    public const NAME = 'Brújula CRM';

    public const VERSION = '2.0.0';

    /** Última migración que necesita esta versión del código (el Wizard y `console migrate` no pasan de aquí). */
    public const SCHEMA_VERSION = '0006_comentarios_pais_comercial';

    /** @var list<class-string<Http\MiddlewareInterface>> */
    private const GLOBAL_MIDDLEWARE = [
        SecurityHeadersMiddleware::class,
        ErrorHandlerMiddleware::class,
        InstallGuardMiddleware::class,
        StartSessionMiddleware::class,
        CsrfMiddleware::class,
    ];

    private readonly Container $container;
    private readonly string $storage;

    /** Instalada al arrancar: la petición que completa la instalación no lanza el cron web (aún sin configuración). */
    private readonly bool $installedAtBoot;

    /**
     * @param string|null $storage directorio de datos (por defecto <root>/storage); los tests usan uno temporal
     * @param Config|null $config  configuración ya cargada (por defecto la de <root>/config)
     */
    public function __construct(private readonly string $root, ?string $storage = null, ?Config $config = null)
    {
        $this->storage = $storage = $storage ?? $root . '/storage';
        $this->installedAtBoot = is_file($storage . '/installed.lock');
        $this->container = $c = new Container();
        $c->instance(Container::class, $c);
        $c->instance(self::class, $this);

        $config ??= Config::load($root . '/config');
        $c->instance(Config::class, $config);
        date_default_timezone_set((string) $config->get('app.timezone', 'UTC'));

        $c->set(Logger::class, static fn (): Logger => new Logger($storage . '/logs'));
        $c->set(Connection::class, static fn (): Connection => new Connection((array) $config->get('database', [])));
        $c->set(RateLimiter::class, static fn (): RateLimiter => new RateLimiter($storage . '/cache/ratelimit'));
        $c->set(Crypto::class, static fn (): Crypto => Crypto::fromBase64((string) $config->get('app.key', '')));
        $c->set(Router::class, static function () use ($root): Router {
            $router = new Router();
            (require $root . '/app/routes.php')($router);
            return $router;
        });
        $c->set(Scheduler::class, static function () use ($root, $storage, $c): Scheduler {
            $scheduler = new Scheduler($storage . '/cache/cron.json', $storage . '/cache/cron.lock', $c->get(Logger::class));
            (require $root . '/app/schedule.php')($scheduler, $c, $storage);
            return $scheduler;
        });
    }

    public function root(): string
    {
        return $this->root;
    }

    public function container(): Container
    {
        return $this->container;
    }

    /**
     * Errores de PHP en producción: nunca en pantalla (rutas internas) y los avisos se convierten en
     * excepciones para que ErrorHandlerMiddleware muestre la página genérica con su referencia y lo
     * registre en storage/logs. Con app.debug = true se muestran (solo desarrollo).
     */
    public function configureErrorReporting(): void
    {
        $debug = $this->container->get(Config::class)->get('app.debug') === true;
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('display_startup_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false; // silenciado con @
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        if (!headers_sent()) {
            header_remove('X-Powered-By');
        }
    }

    public function storage(): string
    {
        return $this->storage;
    }

    public function isInstalled(): bool
    {
        return is_file($this->storage . '/installed.lock');
    }

    /**
     * Envía la respuesta y, si toca alguna tarea programada, la ejecuta después (cron web).
     * El usuario no espera: la conexión se cierra antes de empezar el trabajo.
     */
    public function send(Response $response): void
    {
        $scheduler = $this->dueScheduler();
        if ($scheduler === null) {
            $response->send();
            return;
        }

        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1'); // mod_deflate retendría la respuesta hasta el final
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close(); // libera el bloqueo de la sesión para las siguientes peticiones
        }
        $response->send(close: true);
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        ignore_user_abort(true);
        @set_time_limit(120);

        try {
            $scheduler->run();
        } catch (Throwable $e) {
            error_log(sprintf('[APP] Cron web: %s: %s', $e::class, $e->getMessage()));
        }
    }

    private function dueScheduler(): ?Scheduler
    {
        try {
            if (!$this->installedAtBoot || !$this->isInstalled() || $this->container->get(Config::class)->get('app.cron_web', true) === false) {
                return null;
            }
            $scheduler = $this->container->get(Scheduler::class);
            if (!$scheduler->hasDue() || !$this->container->get(EstadoEsquema::class)->alDia()) {
                return null; // sin tareas, o con migraciones pendientes (se esperan a que el administrador actualice)
            }
            return $scheduler;
        } catch (Throwable $e) {
            error_log(sprintf('[APP] Cron web: %s: %s', $e::class, $e->getMessage()));
            return null;
        }
    }

    public function handle(Request $request): Response
    {
        $this->container->instance(Request::class, $request);
        try {
            return (new Pipeline($this->container))->run(
                $request,
                self::GLOBAL_MIDDLEWARE,
                fn (Request $r): Response => $this->dispatch($r)
            );
        } catch (Throwable $e) {
            // Último recurso: fallo antes de que ErrorHandlerMiddleware pudiera actuar.
            error_log(sprintf('[APP] %s: %s @ %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
            return Response::text('Error interno del servidor.', 500);
        }
    }

    private function dispatch(Request $request): Response
    {
        /** @var Router $router */
        $router = $this->container->get(Router::class);
        [$route, $params] = $router->match($request->method(), $request->path());

        $request = $request->withAttribute('_route', $route);
        foreach ($params as $name => $value) {
            $request = $request->withAttribute($name, $value);
        }

        return (new Pipeline($this->container))->run(
            $request,
            // Primero los middlewares de la ruta (p. ej. autenticación), después el control RBAC.
            [...$route->getMiddleware(), RbacMiddleware::class],
            fn (Request $r): Response => $this->callHandler($route, $r)
        );
    }

    private function callHandler(Route $route, Request $request): Response
    {
        $handler = $route->handler;
        $result = match (true) {
            $handler instanceof Closure => $handler($request),
            is_string($handler) => $this->container->make($handler)($request),
            is_array($handler) && count($handler) === 2 => $this->container->make($handler[0])->{$handler[1]}($request),
            default => throw new \LogicException("Handler inválido para la ruta {$route->pattern}"),
        };

        if ($result instanceof Response) {
            return $result;
        }
        if (is_string($result)) {
            return Response::html($result);
        }
        throw new \LogicException("La ruta {$route->pattern} no devolvió una Response.");
    }
}
