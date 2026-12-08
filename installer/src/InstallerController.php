<?php
declare(strict_types=1);

namespace App\Installer;

use DateTimeZone;
use App\Core\Application;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Middleware\SecurityHeadersMiddleware;
use App\Core\Security\Auth;
use App\Core\Security\Csrf;
use App\Core\Security\Session;
use App\Core\View;
use App\Domain\Empresa\EmpresaRepository;
use App\Domain\Empresa\LogoException;
use App\Domain\Empresa\LogoStore;

defined('APP_ENTRY') || exit;

/**
 * Wizard web de instalación.
 *
 *   1. /install           Requisitos + clave de instalación (storage/install.key)
 *   2. /install/database  Conexión y validación de MariaDB/MySQL
 *   3. /install/empresa   Datos de la empresa y logo
 *   4. /install/admin     URL, zona horaria y administrador → instalación atómica
 *   5. (respuesta final)  Resumen; /install queda bloqueado
 */
final class InstallerController
{
    private const S_KEY_OK = 'install.key_ok';
    private const S_DB = 'install.db';
    private const S_DB_REPORT = 'install.db_report';
    private const S_EMPRESA = 'install.empresa';
    private const S_KEY_FAILS = 'install.key_fails';
    private const MAX_KEY_ATTEMPTS = 5;

    private readonly Installer $installer;
    private readonly View $view;
    private readonly LogoStore $logos;

    public function __construct(
        private readonly Application $app,
        private readonly Session $session,
        private readonly Csrf $csrf,
        private readonly Auth $auth,
    ) {
        $this->installer = new Installer($app->root());
        $this->view = new View($app->root() . '/installer/templates');
        $this->logos = LogoStore::enStorage($app->storage());
    }

    // ---------------------------------------------------------------- Paso 1

    public function welcome(Request $request): Response
    {
        return $this->renderWelcome($request);
    }

    public function verifyKey(Request $request): Response
    {
        $checks = (new Requirements($this->app->root()))->check($request);
        if (Requirements::hasFailures($checks)) {
            return $this->renderWelcome($request, null, 422);
        }

        $fails = (int) $this->session->get(self::S_KEY_FAILS, 0);
        if ($fails >= self::MAX_KEY_ATTEMPTS) {
            return $this->renderWelcome($request, 'Demasiados intentos fallidos. Cierra el navegador y vuelve a empezar.', 429);
        }

        if (!$this->installer->verifyInstallKey((string) $request->input('install_key', ''))) {
            $this->session->set(self::S_KEY_FAILS, $fails + 1);
            usleep(500_000);
            return $this->renderWelcome($request, 'La clave de instalación no es correcta.', 422);
        }

        $this->session->regenerate();
        $this->session->set(self::S_KEY_OK, true);
        $this->session->remove(self::S_KEY_FAILS);
        return Response::redirect($request->url('/install/database'));
    }

    // ---------------------------------------------------------------- Paso 2

    public function databaseForm(Request $request): Response
    {
        if ($redirect = $this->requireStep($request, 2)) {
            return $redirect;
        }
        $saved = (array) $this->session->get(self::S_DB, []);
        unset($saved['password']);
        return $this->renderDatabase($request, $saved + $this->databaseDefaults());
    }

    public function databaseSubmit(Request $request): Response
    {
        if ($redirect = $this->requireStep($request, 2)) {
            return $redirect;
        }

        $form = [
            'driver' => 'mysql',
            'host' => trim((string) $request->input('host', '')),
            'port' => (int) $request->input('port', 3306),
            'database' => trim((string) $request->input('database', '')),
            'username' => trim((string) $request->input('username', '')),
            'password' => (string) $request->input('password', ''),
        ];

        $errors = [];
        if (!preg_match('/^[A-Za-z0-9._\-]{1,253}$/', $form['host'])) {
            $errors[] = 'Servidor no válido (solo letras, números, puntos y guiones).';
        }
        if ($form['port'] < 1 || $form['port'] > 65535) {
            $errors[] = 'Puerto no válido.';
        }
        if (!preg_match('/^[A-Za-z0-9_\-]{1,63}$/', $form['database'])) {
            $errors[] = 'Nombre de base de datos no válido.';
        }
        if ($form['username'] === '' || strlen($form['username']) > 63) {
            $errors[] = 'Indica el usuario de la base de datos.';
        }

        $report = ['errors' => [], 'warnings' => [], 'info' => []];
        if ($errors === []) {
            $report = $this->installer->inspectDatabase($form);
            $errors = $report['errors'];
        }

        if ($errors !== []) {
            $display = $form;
            unset($display['password']);
            return $this->renderDatabase($request, $display, $errors, $report, 422);
        }

        $this->session->set(self::S_DB, $form);
        $this->session->set(self::S_DB_REPORT, $report);
        return Response::redirect($request->url('/install/empresa'));
    }

    // ---------------------------------------------------------------- Paso 3

    public function empresaForm(Request $request): Response
    {
        if ($redirect = $this->requireStep($request, 3)) {
            return $redirect;
        }
        $saved = (array) $this->session->get(self::S_EMPRESA, []);
        return $this->renderEmpresa($request, $saved + array_fill_keys(EmpresaRepository::CAMPOS, '') + ['logo' => null]);
    }

    public function empresaSubmit(Request $request): Response
    {
        if ($redirect = $this->requireStep($request, 3)) {
            return $redirect;
        }
        [$datos, $errors] = EmpresaRepository::validar($request->allInput());
        $previo = (array) $this->session->get(self::S_EMPRESA, []);
        $logo = isset($previo['logo']) && $this->logos->ruta($previo['logo']) !== null ? $previo['logo'] : null;

        if ($request->input('quitar_logo') === '1') {
            $this->logos->borrar($logo);
            $logo = null;
        }
        $upload = $request->files()['logo'] ?? null;
        if (is_array($upload) && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $nuevo = $this->logos->guardarSubida($upload);
                $this->logos->borrar($logo);
                $logo = $nuevo;
            } catch (LogoException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $form = $datos + ['logo' => $logo, 'paises' => $request->input('paises') === '1', 'monedas' => $request->input('monedas') === '1'];
        $this->session->set(self::S_EMPRESA, $form + ['_validado' => $errors === []]);
        if ($errors !== []) {
            return $this->renderEmpresa($request, $form, $errors, 422);
        }
        return Response::redirect($request->url('/install/admin'));
    }

    // ---------------------------------------------------------------- Paso 4

    public function adminForm(Request $request): Response
    {
        if ($redirect = $this->requireStep($request, 4)) {
            return $redirect;
        }
        $scheme = $request->isSecure() ? 'https' : 'http';
        $host = (string) $request->header('host', 'localhost');
        return $this->renderAdmin($request, [
            'site_url' => $scheme . '://' . $host . $request->basePath(),
            'timezone' => date_default_timezone_get(),
            'email' => '',
            'username' => '',
            'nombre_completo' => '',
        ]);
    }

    public function adminSubmit(Request $request): Response
    {
        if ($redirect = $this->requireStep($request, 4)) {
            return $redirect;
        }

        $form = [
            'site_url' => trim((string) $request->input('site_url', '')),
            'timezone' => (string) $request->input('timezone', 'UTC'),
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'username' => trim((string) $request->input('username', '')),
            'nombre_completo' => trim((string) $request->input('nombre_completo', '')),
        ];
        $password = (string) $request->input('password', '');
        $confirm = (string) $request->input('password_confirm', '');

        $errors = [];
        $scheme = strtolower((string) parse_url($form['site_url'], PHP_URL_SCHEME));
        if (filter_var($form['site_url'], FILTER_VALIDATE_URL) === false || !in_array($scheme, ['http', 'https'], true)) {
            $errors[] = 'La URL del sitio debe ser una dirección http:// o https:// válida.';
        }
        if (!in_array($form['timezone'], DateTimeZone::listIdentifiers(), true)) {
            $errors[] = 'Zona horaria no válida.';
        }
        if (filter_var($form['email'], FILTER_VALIDATE_EMAIL) === false || strlen($form['email']) > 255) {
            $errors[] = 'Email no válido.';
        }
        if (!preg_match('/^[A-Za-z0-9._\-]{3,50}$/', $form['username'])) {
            $errors[] = 'Usuario no válido: 3-50 caracteres (letras, números, punto, guion y guion bajo).';
        }
        if ($form['nombre_completo'] === '' || mb_strlen($form['nombre_completo']) > 150) {
            $errors[] = 'Indica el nombre completo (máx. 150 caracteres).';
        }
        if (mb_strlen($password) < 12 || strlen($password) > 1024) {
            $errors[] = 'La contraseña debe tener al menos 12 caracteres.';
        } elseif ((strlen($local = (string) strstr($form['email'], '@', true)) >= 4 && stripos($password, $local) !== false)
            || (strlen($form['username']) >= 4 && stripos($password, $form['username']) !== false)) {
            $errors[] = 'La contraseña no puede contener tu usuario ni tu email.';
        }
        if (!hash_equals($password, $confirm)) {
            $errors[] = 'Las contraseñas no coinciden.';
        }

        if ($errors !== []) {
            return $this->renderAdmin($request, $form, $errors, 422);
        }

        $empresa = (array) $this->session->get(self::S_EMPRESA);
        $paises = ($empresa['paises'] ?? false) === true;
        $monedas = ($empresa['monedas'] ?? false) === true;
        unset($empresa['_validado'], $empresa['paises'], $empresa['monedas']);
        try {
            $adminId = $this->installer->install(
                (array) $this->session->get(self::S_DB),
                ['url' => $form['site_url'], 'timezone' => $form['timezone']],
                $empresa,
                ['username' => $form['username'], 'email' => $form['email'], 'nombre_completo' => $form['nombre_completo'], 'password' => $password],
                $request->ip(),
                $request->userAgent(),
                $paises,
                $monedas
            );
        } catch (InstallerException $e) {
            return $this->renderAdmin($request, $form, [$e->getMessage()], 500);
        }

        foreach ([self::S_KEY_OK, self::S_DB, self::S_DB_REPORT, self::S_EMPRESA] as $key) {
            $this->session->remove($key);
        }
        $this->auth->login($adminId);

        return $this->page($request, 'done', 5, 'Instalación completada', [
            'empresa' => (string) $empresa['nombre'],
            'siteUrl' => rtrim($form['site_url'], '/') . '/',
            'email' => $form['username'],
            'secure' => $request->isSecure(),
            'sinTriggers' => $this->installer->avisos() !== [],
            'paises' => $paises,
            'monedas' => $monedas,
        ]);
    }

    // ---------------------------------------------------------------- Soporte

    private function requireStep(Request $request, int $step): ?Response
    {
        if ($this->session->get(self::S_KEY_OK) !== true) {
            return Response::redirect($request->url('/install'));
        }
        if ($step >= 3 && !is_array($this->session->get(self::S_DB))) {
            return Response::redirect($request->url('/install/database'));
        }
        if ($step >= 4 && (($this->session->get(self::S_EMPRESA)['_validado'] ?? false) !== true)) {
            return Response::redirect($request->url('/install/empresa'));
        }
        return null;
    }

    private function renderWelcome(Request $request, ?string $error = null, int $status = 200): Response
    {
        $checks = (new Requirements($this->app->root()))->check($request);
        $blocked = Requirements::hasFailures($checks);
        $keyError = null;
        if (!$blocked) {
            try {
                $this->installer->ensureInstallKey();
            } catch (InstallerException $e) {
                $keyError = $e->getMessage();
            }
        }

        $groups = [];
        foreach ($checks as $check) {
            $groups[$check['group']][] = $check;
        }

        return $this->page($request, 'welcome', 1, 'Requisitos del servidor', [
            'groups' => $groups,
            'blocked' => $blocked || $keyError !== null,
            'error' => $error ?? $keyError,
            'keyOk' => $this->session->get(self::S_KEY_OK) === true,
            'keyPath' => $this->installer->keyPath(),
        ], $status);
    }

    /**
     * @param array<string, mixed> $form
     * @param list<string> $errors
     * @param array{errors: list<string>, warnings: list<string>, info: list<string>}|null $report
     */
    private function renderDatabase(Request $request, array $form, array $errors = [], ?array $report = null, int $status = 200): Response
    {
        return $this->page($request, 'database', 2, 'Base de datos', [
            'form' => $form,
            'errors' => $errors,
            'report' => $report,
        ], $status);
    }

    /**
     * @param array<string, mixed> $form
     * @param list<string> $errors
     */
    private function renderEmpresa(Request $request, array $form, array $errors = [], int $status = 200): Response
    {
        return $this->page($request, 'empresa', 3, 'Tu empresa', [
            'form' => $form,
            'errors' => $errors,
            'logoPreview' => $this->logos->dataUri($form['logo'] ?? null),
            'maxBytes' => LogoStore::MAX_BYTES,
        ], $status);
    }

    /**
     * @param array<string, string> $form
     * @param list<string> $errors
     */
    private function renderAdmin(Request $request, array $form, array $errors = [], int $status = 200): Response
    {
        return $this->page($request, 'admin', 4, 'Administrador', [
            'form' => $form,
            'errors' => $errors,
            'dbReport' => (array) $this->session->get(self::S_DB_REPORT, []),
            'timezones' => DateTimeZone::listIdentifiers(),
        ], $status);
    }

    /** @param array<string, mixed> $data */
    private function page(Request $request, string $template, int $step, string $title, array $data, int $status = 200): Response
    {
        $common = [
            'csrfField' => $this->csrf->field(),
            'nonce' => (string) $request->attribute(SecurityHeadersMiddleware::NONCE_ATTRIBUTE, ''),
            'url' => static fn (string $path): string => $request->url($path),
        ];
        $content = $this->view->render($template, $data + $common);

        $response = Response::html($this->view->render('layout', $common + [
            'content' => $content,
            'step' => $step,
            'title' => $title,
            'version' => Application::VERSION,
            'productName' => Application::NAME,
        ]), $status);

        // Las páginas del instalador contienen datos sensibles: nunca en caché.
        return $response
            ->withHeader('Cache-Control', 'no-store, max-age=0')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    /** @return array<string, mixed> */
    private function databaseDefaults(): array
    {
        return [
            'host' => 'localhost',
            'port' => 3306,
            'database' => 'brujula',
            'username' => '',
        ];
    }
}
