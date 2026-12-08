<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\HttpTestCase;

require_once __DIR__ . '/DatosDeEjemplo.php';

/**
 * Recorre todas las páginas con cada rol: lo que el rol puede ver responde 200 sin avisos
 * de PHP ni manejadores inline; lo que no, 403. Se ejecuta con datos de ejemplo.
 */
final class PaginasHttpTest extends HttpTestCase
{
    /** ruta => permiso */
    private const PAGINAS = [
        '/oportunidades' => 'oportunidades.ver',
        '/oportunidades?vista=lista' => 'oportunidades.ver',
        '/clientes' => 'clientes.ver',
        '/contactos' => 'contactos.ver',
        '/proveedores' => 'proveedores.ver',
        '/equipo' => 'equipo.ver',
        '/departamentos' => 'catalogos.gestionar',
        '/paises' => 'catalogos.gestionar',
        '/dashboard' => 'dashboard.ver',
        '/usuarios' => 'usuarios.gestionar',
        '/auditoria' => 'auditoria.ver',
    ];

    public function testCadaRolVeSoloLoQueLePermiteSuRol(): void
    {
        foreach (['full-access', 'jefe-ventas', 'comercial', 'lectura'] as $rol) {
            $this->withApp(function () use ($rol): void {
                DatosDeEjemplo::crear($this->db);
                $userId = $this->actingAs($rol);
                $rbac = new \App\Core\Security\Rbac($this->db);
                // CRM_PAGINAS=/paises,/equipo limita el recorrido (útil al depurar una página).
                $solo = array_filter(explode(',', (string) getenv('CRM_PAGINAS')));
                foreach (self::PAGINAS as $ruta => $permiso) {
                    if ($solo !== [] && !in_array(strtok($ruta, '?'), $solo, true)) {
                        continue;
                    }
                    $response = $this->request('GET', $ruta);
                    $esperado = $rbac->can($userId, $permiso) ? 200 : 403;
                    $this->assertSame($esperado, $response->status(), "{$rol} GET {$ruta}");
                    if ($esperado === 200) {
                        $body = $response->body();
                        $this->assertStringNotContains(' onclick=', $body, "{$ruta}: sin manejadores inline");
                        $this->assertStringNotContains('<script>', $body, "{$ruta}: sin scripts inline");
                        $this->assertStringNotContains('.php"', $body, "{$ruta}: sin enlaces a *.php");
                    }
                }
            });
        }
    }
}
