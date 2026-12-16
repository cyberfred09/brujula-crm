<?php
declare(strict_types=1);

namespace App\Domain\User;

use App\Core\Database\Connection;
use App\Core\Security\Rbac;

defined('APP_ENTRY') || exit;

/**
 * Permisos y roles base del CRM. Idempotente: se puede ejecutar en cada instalación
 * o actualización. Añadir un permiso = añadirlo aquí (y a los roles que lo necesiten).
 *
 * Los roles existentes conservan los permisos que se les hayan añadido a mano:
 * el seeder solo AÑADE lo que falte, nunca quita.
 */
final class RbacSeeder
{
    /** @var array<string, array{0: string, 1: string}> nombre => [módulo, descripción] */
    public const PERMISSIONS = [
        Rbac::WILDCARD                => ['system', 'Acceso total a cualquier acción (incluidas las futuras)'],
        'oportunidades.ver'           => ['oportunidades', 'Ver sus propias oportunidades (como ofertante o comercial)'],
        'oportunidades.ver_todas'     => ['oportunidades', 'Ver y actuar sobre las oportunidades de todo el equipo'],
        'oportunidades.crear'         => ['oportunidades', 'Crear oportunidades'],
        'oportunidades.editar'        => ['oportunidades', 'Editar oportunidades y moverlas en el Kanban'],
        'oportunidades.eliminar'      => ['oportunidades', 'Eliminar oportunidades'],
        'oportunidades.comentar'      => ['oportunidades', 'Añadir comentarios a las oportunidades que puede ver'],
        'oportunidades.ver_costes'    => ['oportunidades', 'Ver costes y márgenes (solo de las oportunidades a su alcance)'],
        'clientes.ver'                => ['clientes', 'Ver clientes'],
        'clientes.gestionar'          => ['clientes', 'Crear, editar y eliminar clientes'],
        'proveedores.ver'             => ['proveedores', 'Ver proveedores'],
        'proveedores.gestionar'       => ['proveedores', 'Crear, editar y eliminar proveedores'],
        'contactos.ver'               => ['contactos', 'Ver contactos'],
        'contactos.gestionar'         => ['contactos', 'Crear, editar y eliminar contactos'],
        'equipo.ver'                  => ['equipo', 'Ver el equipo comercial'],
        'equipo.gestionar'            => ['equipo', 'Gestionar el equipo comercial (vendedores)'],
        'catalogos.gestionar'         => ['catalogos', 'Gestionar países, departamentos, etapas del proceso y estados de la oferta'],
        'ajustes.gestionar'           => ['ajustes', 'Cambiar los datos y el logo de la empresa'],
        'datos.exportar'               => ['datos', 'Exportar a Excel las listas que puede ver (con su alcance)'],
        'datos.importar'               => ['datos', 'Importar desde Excel (el comercial, solo sus oportunidades)'],
        'informes.ver'                 => ['informes', 'Ver e imprimir informes (cada usuario, con el alcance de sus oportunidades)'],
        'dashboard.ver'               => ['dashboard', 'Ver el dashboard de KPIs de todo el equipo'],
        'usuarios.gestionar'          => ['usuarios', 'Gestionar usuarios y sus roles'],
        'auditoria.ver'               => ['auditoria', 'Consultar el registro de auditoría'],
    ];

    private const LECTURA = [
        'oportunidades.ver', 'clientes.ver', 'proveedores.ver', 'contactos.ver', 'equipo.ver', 'datos.exportar',
    ];
    private const COMERCIAL = [
        ...self::LECTURA,
        'oportunidades.crear', 'oportunidades.editar', 'oportunidades.comentar', 'oportunidades.ver_costes', 'informes.ver', 'datos.importar',
    ];

    /** @var array<string, array{0: string, 1: string, 2: list<string>}> slug => [nombre, descripción, permisos] */
    public const ROLES = [
        'lectura' => ['Lectura', 'Consulta sus oportunidades y el directorio, sin modificar nada', self::LECTURA],
        'comercial' => ['Comercial', 'Crea y gestiona sus propias oportunidades', self::COMERCIAL],
        'jefe-ventas' => ['Jefe de ventas', 'Gestiona las oportunidades de todo el equipo, el directorio y los catálogos', [
            ...self::COMERCIAL,
            'oportunidades.ver_todas', 'oportunidades.eliminar',
            'clientes.gestionar', 'proveedores.gestionar', 'contactos.gestionar',
            'equipo.gestionar', 'catalogos.gestionar', 'dashboard.ver', 'auditoria.ver',
        ]],
        'full-access' => ['Administrador', 'Acceso total al sistema', [Rbac::WILDCARD]],
    ];

    public const FULL_ACCESS = 'full-access';

    public static function run(Connection $db): void
    {
        $ignore = $db->driver()->name() === 'pgsql' ? ['INSERT', ' ON CONFLICT DO NOTHING'] : ['INSERT IGNORE', ''];

        $db->transaction(static function (Connection $db) use ($ignore): void {
            foreach (self::PERMISSIONS as $name => [$module, $description]) {
                $db->execute(
                    "{$ignore[0]} INTO permissions (name, module, description) VALUES (?, ?, ?){$ignore[1]}",
                    [$name, $module, $description]
                );
            }
            foreach (self::ROLES as $slug => [$name, $description, $permissions]) {
                $db->execute(
                    "{$ignore[0]} INTO roles (name, slug, description) VALUES (?, ?, ?){$ignore[1]}",
                    [$name, $slug, $description]
                );
                foreach ($permissions as $permission) {
                    $db->execute(
                        "{$ignore[0]} INTO role_permissions (role_id, permission_id)
                         SELECT r.id, p.id FROM roles r, permissions p WHERE r.slug = ? AND p.name = ?{$ignore[1]}",
                        [$slug, $permission]
                    );
                }
            }
        });
    }
}
