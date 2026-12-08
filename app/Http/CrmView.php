<?php
declare(strict_types=1);

namespace App\Http;

use App\Core\Application;
use App\Core\Config;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware\SecurityHeadersMiddleware;
use App\Core\Scheduler\Scheduler;
use App\Core\Security\Csrf;
use App\Core\Security\Escaper;
use App\Core\Security\Rbac;
use App\Core\View;
use App\Domain\Crm\Monedas;
use App\Domain\Empresa\EmpresaRepository;
use App\Domain\Tareas\AuditoriaRotaException;
use App\Domain\Tareas\TareasProgramadas;
use Throwable;

defined('APP_ENTRY') || exit;

/**
 * Render de las páginas del CRM dentro del layout común.
 *
 * Variables disponibles en todas las plantillas:
 *   $e(mixed): string         escape HTML (también válido en atributos entre comillas)
 *   $url(string): string      ruta interna respetando la subcarpeta de instalación
 *   $asset(string): string    URL de /public/assets con versión (caché)
 *   $can(string): bool        permiso RBAC del usuario actual (solo para la interfaz;
 *                             la autorización real la hace RbacMiddleware y el controlador)
 *   $json(string, mixed)      bloque <script type="application/json"> (datos, no código)
 *   $money(importe, moneda)   importe con su moneda («1.234,50 €»); '—' si es null
 *   $fmtPct(tanto_por_uno)    porcentaje («25,3 %»); '—' si es null
 *   $csrfField / $csrfToken / $nonce / $user
 *   $siteName                 nombre del producto (Brújula CRM)
 *   $empresa                  datos de la empresa (nombre, teléfono, web, email, dirección, logo) o null
 *   $logoUrl                  URL del logo de la empresa o null si no tiene
 */
final class CrmView
{
    /**
     * Menú: [etiqueta, ruta, permiso, icono, claves activas].
     * Solo se muestran las entradas para las que el usuario tiene permiso.
     */
    private const NAV = [
        ['Oportunidades', '/oportunidades', 'oportunidades.ver', 'bi-kanban', ['oportunidades']],
        ['Clientes', '/clientes', 'clientes.ver', 'bi-building', ['clientes']],
        ['Contactos', '/contactos', 'contactos.ver', 'bi-person-lines-fill', ['contactos']],
        ['Proveedores', '/proveedores', 'proveedores.ver', 'bi-truck', ['proveedores']],
        ['Equipo', '/equipo', 'equipo.ver', 'bi-people', ['equipo']],
        ['Dashboard', '/dashboard', 'dashboard.ver', 'bi-bar-chart-line', ['dashboard']],
        ['Informes', '/informes', 'informes.ver', 'bi-printer', ['informes']],
        // Ajustes agrupa la administración (empresa, etapas, catálogos, usuarios y auditoría).
        ['Ajustes', '/ajustes', 'catalogos.gestionar', 'bi-gear', ['ajustes', 'departamentos', 'paises', 'usuarios', 'auditoria']],
    ];

    private readonly View $view;

    /** @var \WeakMap<Request, array<string, mixed>|null> datos de la empresa por petición */
    private \WeakMap $empresaPorPeticion;

    public function __construct(
        private readonly Application $app,
        private readonly Config $config,
        private readonly Csrf $csrf,
        private readonly Rbac $rbac,
        private readonly EmpresaRepository $empresas,
        private readonly Scheduler $scheduler,
    ) {
        $this->view = new View($app->root() . '/app/Http/templates');
        $this->empresaPorPeticion = new \WeakMap();
    }

    /**
     * Página completa con el layout.
     *
     * @param array<string, mixed> $data
     * @param array{title?: string, active?: string, css?: list<string>, js?: list<string>, btnNuevo?: array<string, string>} $page
     */
    public function page(Request $request, string $template, array $data = [], array $page = [], int $status = 200): Response
    {
        $common = $this->common($request);
        $nav = [];
        foreach (self::NAV as [$label, $path, $permission, $icon, $keys]) {
            if (($common['can'])($permission)) {
                $nav[] = ['label' => $label, 'path' => $path, 'icon' => $icon, 'active' => in_array($page['active'] ?? '', $keys, true)];
            }
        }
        $content = $this->view->render($template, $data + $common);
        return $this->respond($this->view->render('layout', $common + [
            'content' => $content,
            'title' => $page['title'] ?? Application::NAME,
            'nav' => $nav,
            'pageCss' => $page['css'] ?? [],
            'pageJs' => $page['js'] ?? [],
            'btnNuevo' => $page['btnNuevo'] ?? null,
            'flash' => $data['flash'] ?? null,
            'alertaAuditoria' => ($common['can'])('auditoria.ver') && $this->auditoriaRota(),
        ]), $status);
    }

    /** Página sin layout (login). @param array<string, mixed> $data */
    public function standalone(Request $request, string $template, array $data = [], int $status = 200): Response
    {
        return $this->respond($this->view->render($template, $data + $this->common($request)), $status);
    }

    /** @return array<string, mixed> */
    private function common(Request $request): array
    {
        $user = $request->attribute(AuthenticateMiddleware::USER_ATTRIBUTE);
        $userId = is_array($user) ? (int) $user['id'] : null;
        $publicDir = $this->app->root() . '/public';
        $nonce = (string) $request->attribute(SecurityHeadersMiddleware::NONCE_ATTRIBUTE, '');

        return [
            'user' => $user,
            'csrfField' => $this->csrf->field(),
            'csrfToken' => $this->csrf->token(),
            'nonce' => $nonce,
            'siteName' => Application::NAME,
            'version' => Application::VERSION,
            'empresa' => $this->empresa($request),
            'logoUrl' => $this->logoUrl($request),
            'url' => static fn (string $path = '/'): string => $request->url($path),
            'asset' => static function (string $path) use ($request, $publicDir): string {
                $path = ltrim($path, '/');
                $mtime = @filemtime($publicDir . '/' . $path);
                return $request->url('/' . $path) . ($mtime ? '?v=' . $mtime : '');
            },
            'can' => fn (string $permission): bool => $userId !== null && $this->rbac->can($userId, $permission),
            'money' => static fn (mixed $v, ?string $moneda = null, ?int $dec = null): string => Monedas::formatear($v, $moneda ?? Monedas::BASE, $dec),
            'fmtPct' => static fn (?float $v): string => $v === null ? '—' : number_format($v * 100, 1, ',', '.') . ' %',
            'json' => static fn (string $id, mixed $data): string => '<script type="application/json" id="' . Escaper::attr($id) . '">'
                . json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                . '</script>',
        ];
    }

    /** @return array<string, mixed>|null */
    private function empresa(Request $request): ?array
    {
        if (!isset($this->empresaPorPeticion[$request])) {
            try {
                $this->empresaPorPeticion[$request] = $this->empresas->obtener();
            } catch (Throwable) {
                $this->empresaPorPeticion[$request] = null; // p. ej. páginas de error con la BD caída: sin marca de empresa
            }
        }
        return $this->empresaPorPeticion[$request];
    }

    /** La verificación automática semanal (cron web) encontró la cadena de auditoría rota. */
    private function auditoriaRota(): bool
    {
        $estado = $this->scheduler->state()[TareasProgramadas::AUDITORIA] ?? null;
        return is_array($estado) && ($estado['error'] ?? null) === AuditoriaRotaException::class;
    }

    private function logoUrl(Request $request): ?string
    {
        $logo = $this->empresa($request)['logo'] ?? null;
        return is_string($logo) && $logo !== '' ? $request->url('/empresa/logo') . '?v=' . substr(hash('sha256', $logo), 0, 12) : null;
    }

    private function respond(string $html, int $status): Response
    {
        return Response::html($html, $status)
            ->withHeader('Cache-Control', 'no-store, max-age=0')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }
}
