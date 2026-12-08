<?php
declare(strict_types=1);

namespace App\Core\Router;

use App\Core\Http\MiddlewareInterface;

defined('APP_ENTRY') || exit;

/**
 * Definición de una ruta. Handler admitido:
 *   - class-string de una Action invocable (ADR): __invoke(Request): Response
 *   - [class-string, 'metodo']
 *   - Closure(Request): Response
 */
final class Route
{
    /** @var list<class-string<MiddlewareInterface>> */
    private array $middleware = [];
    private ?string $permission = null;

    /**
     * @param list<string> $methods
     * @param list<string> $paramNames
     */
    public function __construct(
        public readonly array $methods,
        public readonly string $pattern,
        public readonly mixed $handler,
        public readonly string $regex,
        public readonly array $paramNames,
        public readonly ?string $name = null,
    ) {
    }

    /** @param class-string<MiddlewareInterface> ...$middleware */
    public function middleware(string ...$middleware): self
    {
        array_push($this->middleware, ...$middleware);
        return $this;
    }

    /** Permiso RBAC requerido (p. ej. 'page.edit'). Lo verifica RbacMiddleware. */
    public function can(string $permission): self
    {
        $this->permission = $permission;
        return $this;
    }

    /** @return list<class-string<MiddlewareInterface>> */
    public function getMiddleware(): array
    {
        return $this->middleware;
    }

    public function getPermission(): ?string
    {
        return $this->permission;
    }
}
