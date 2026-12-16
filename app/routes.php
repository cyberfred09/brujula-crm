<?php
/**
 * Brújula CRM - Tabla de rutas.
 *
 * Regla: toda ruta dentro del grupo autenticado declara su permiso con ->can('modulo.accion')
 * (deny by default; RoutesTest falla si alguna lo olvida). Las de escritura son POST y pasan
 * por CsrfMiddleware.
 */
declare(strict_types=1);

use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Router\Router;
use App\Http\ActualizacionMiddleware;
use App\Http\AuthenticateMiddleware;
use App\Http\Controllers\ActualizacionController;
use App\Http\Controllers\AjustesController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ContactoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExportarController;
use App\Http\Controllers\ImportarController;
use App\Http\Controllers\InformeController;
use App\Http\Controllers\DepartamentoController;
use App\Http\Controllers\OportunidadController;
use App\Http\Controllers\PaisController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\UsuarioController;
use App\Http\Controllers\VendedorController;
use App\Installer\InstallerController;

defined('APP_ENTRY') || exit;

return static function (Router $router): void {
    // Wizard de instalación (InstallGuardMiddleware lo desactiva tras instalar).
    $router->group('/install', static function (Router $r): void {
        $r->get('/', [InstallerController::class, 'welcome'], 'install');
        $r->post('/', [InstallerController::class, 'verifyKey']);
        $r->get('/database', [InstallerController::class, 'databaseForm'], 'install.database');
        $r->post('/database', [InstallerController::class, 'databaseSubmit']);
        $r->get('/empresa', [InstallerController::class, 'empresaForm'], 'install.empresa');
        $r->post('/empresa', [InstallerController::class, 'empresaSubmit']);
        $r->get('/admin', [InstallerController::class, 'adminForm'], 'install.admin');
        $r->post('/admin', [InstallerController::class, 'adminSubmit']);
    });

    // Acceso (públicas).
    $router->get('/login', [AuthController::class, 'showLogin'], 'login');
    $router->post('/login', [AuthController::class, 'login']);
    $router->post('/logout', [AuthController::class, 'logout'], 'logout');

    // Logo de la empresa (público: también aparece en la pantalla de acceso).
    $router->get('/empresa/logo', [AjustesController::class, 'logo'], 'empresa.logo');

    // CRM: sesión obligatoria + permiso por ruta.
    $router->group('/', static function (Router $r): void {
        $r->get('/', static fn (Request $req): Response => Response::redirect($req->url('/oportunidades')), 'home')->can('oportunidades.ver');

        // Oportunidades (la propiedad de cada oportunidad se comprueba en el controlador).
        $r->get('/oportunidades', [OportunidadController::class, 'index'], 'oportunidades')->can('oportunidades.ver');
        $r->post('/oportunidades', [OportunidadController::class, 'crear'])->can('oportunidades.crear');
        $r->get('/oportunidades/{id:\d+}', [OportunidadController::class, 'detalle'])->can('oportunidades.ver');
        $r->get('/oportunidades/{id:\d+}/imprimir', [OportunidadController::class, 'imprimir'])->can('oportunidades.ver');
        $r->get('/oportunidades/{id:\d+}/editar', [OportunidadController::class, 'editar'])->can('oportunidades.editar');
        $r->post('/oportunidades/{id:\d+}', [OportunidadController::class, 'actualizar'])->can('oportunidades.editar');
        $r->post('/oportunidades/{id:\d+}/comentarios', [OportunidadController::class, 'comentar'])->can('oportunidades.comentar');
        $r->post('/oportunidades/{id:\d+}/eliminar', [OportunidadController::class, 'eliminar'])->can('oportunidades.eliminar');
        $r->post('/api/oportunidades/{id:\d+}/proceso', [OportunidadController::class, 'moverProceso'])->can('oportunidades.editar');

        // Directorio
        $r->get('/clientes', [ClienteController::class, 'index'], 'clientes')->can('clientes.ver');
        $r->post('/clientes/guardar', [ClienteController::class, 'guardar'])->can('clientes.gestionar');
        $r->post('/clientes/{id:\d+}/eliminar', [ClienteController::class, 'eliminar'])->can('clientes.gestionar');

        $r->get('/contactos', [ContactoController::class, 'index'], 'contactos')->can('contactos.ver');
        $r->post('/contactos/guardar', [ContactoController::class, 'guardar'])->can('contactos.gestionar');
        $r->post('/contactos/{id:\d+}/eliminar', [ContactoController::class, 'eliminar'])->can('contactos.gestionar');

        $r->get('/proveedores', [ProveedorController::class, 'index'], 'proveedores')->can('proveedores.ver');
        $r->post('/proveedores/guardar', [ProveedorController::class, 'guardar'])->can('proveedores.gestionar');
        $r->post('/proveedores/{id:\d+}/eliminar', [ProveedorController::class, 'eliminar'])->can('proveedores.gestionar');

        // Equipo y catálogos
        $r->get('/equipo', [VendedorController::class, 'index'], 'equipo')->can('equipo.ver');
        $r->post('/equipo/guardar', [VendedorController::class, 'guardar'])->can('equipo.gestionar');
        $r->post('/equipo/{id:\d+}/eliminar', [VendedorController::class, 'eliminar'])->can('equipo.gestionar');

        $r->get('/departamentos', [DepartamentoController::class, 'index'], 'departamentos')->can('catalogos.gestionar');
        $r->post('/departamentos/guardar', [DepartamentoController::class, 'guardar'])->can('catalogos.gestionar');
        $r->post('/departamentos/{id:[A-Za-z0-9_\-]{1,20}}/eliminar', [DepartamentoController::class, 'eliminar'])->can('catalogos.gestionar');

        $r->get('/paises', [PaisController::class, 'index'], 'paises')->can('catalogos.gestionar');
        $r->post('/paises/guardar', [PaisController::class, 'guardar'])->can('catalogos.gestionar');
        $r->post('/paises/cargar-todos', [PaisController::class, 'cargarTodos'])->can('catalogos.gestionar');
        $r->post('/paises/{id:\d+}/eliminar', [PaisController::class, 'eliminar'])->can('catalogos.gestionar');

        $r->get('/dashboard', [DashboardController::class, 'index'], 'dashboard')->can('dashboard.ver');
        $r->get('/informes', [InformeController::class, 'index'], 'informes')->can('informes.ver');
        $r->get('/exportar/{entidad:[a-z]+}', [ExportarController::class, 'exportar'])->can('datos.exportar');
        $r->get('/importar', [ImportarController::class, 'inicio'], 'importar')->can('datos.importar');
        $r->get('/importar/{entidad:[a-z]+}', [ImportarController::class, 'index'])->can('datos.importar');
        $r->get('/importar/{entidad:[a-z]+}/plantilla', [ImportarController::class, 'plantilla'])->can('datos.importar');
        $r->post('/importar/{entidad:[a-z]+}', [ImportarController::class, 'subir'])->can('datos.importar');
        $r->get('/importar/{entidad:[a-z]+}/{token:[a-f0-9]{32}}', [ImportarController::class, 'revisar'])->can('datos.importar');
        $r->get('/importar/{entidad:[a-z]+}/{token:[a-f0-9]{32}}/errores', [ImportarController::class, 'errores'])->can('datos.importar');
        $r->post('/importar/{entidad:[a-z]+}/{token:[a-f0-9]{32}}/confirmar', [ImportarController::class, 'confirmar'])->can('datos.importar');
        $r->get('/informes/{tipo:[a-z]+}', [InformeController::class, 'ver'])->can('informes.ver');

        // Administración
        $r->get('/usuarios', [UsuarioController::class, 'index'], 'usuarios')->can('usuarios.gestionar');
        $r->post('/usuarios/guardar', [UsuarioController::class, 'guardar'])->can('usuarios.gestionar');
        $r->post('/usuarios/{id:\d+}/password', [UsuarioController::class, 'cambiarPassword'])->can('usuarios.gestionar');
        $r->post('/usuarios/{id:\d+}/eliminar', [UsuarioController::class, 'eliminar'])->can('usuarios.gestionar');

        $r->get('/auditoria', [AuditoriaController::class, 'index'], 'auditoria')->can('auditoria.ver');

        // Ajustes
        $r->get('/ajustes', [AjustesController::class, 'index'], 'ajustes')->can('catalogos.gestionar');
        // Actualizar la BD tras subir una versión nueva (ActualizacionMiddleware redirige aquí al administrador).
        $r->get('/actualizar', [ActualizacionController::class, 'index'], 'actualizar')->can('ajustes.gestionar');
        $r->post('/actualizar', [ActualizacionController::class, 'actualizar'])->can('ajustes.gestionar');
        $r->get('/ajustes/empresa', [AjustesController::class, 'empresa'], 'ajustes.empresa')->can('ajustes.gestionar');
        $r->post('/ajustes/empresa', [AjustesController::class, 'guardarEmpresa'])->can('ajustes.gestionar');
        $r->get('/ajustes/etapas', [AjustesController::class, 'etapas'], 'ajustes.etapas')->can('catalogos.gestionar');
        $r->get('/ajustes/monedas', [AjustesController::class, 'monedas'], 'ajustes.monedas')->can('catalogos.gestionar');
        $r->post('/ajustes/monedas/anadir', [AjustesController::class, 'anadirMoneda'])->can('catalogos.gestionar');
        $r->post('/ajustes/monedas/cargar-todas', [AjustesController::class, 'cargarMonedas'])->can('catalogos.gestionar');
        $r->post('/ajustes/monedas/{codigo:[A-Z]{3}}/estado', [AjustesController::class, 'estadoMoneda'])->can('catalogos.gestionar');
        $r->post('/ajustes/etapas/plantilla', [AjustesController::class, 'plantilla'])->can('catalogos.gestionar');
        $r->post('/ajustes/{clase:etapa|estado}/guardar', [AjustesController::class, 'guardarEtapa'])->can('catalogos.gestionar');
        $r->post('/ajustes/{clase:etapa|estado}/{id:\d+}/mover', [AjustesController::class, 'moverEtapa'])->can('catalogos.gestionar');
        $r->post('/ajustes/{clase:etapa|estado}/{id:\d+}/eliminar', [AjustesController::class, 'eliminarEtapa'])->can('catalogos.gestionar');
    }, [AuthenticateMiddleware::class, ActualizacionMiddleware::class]);
};
