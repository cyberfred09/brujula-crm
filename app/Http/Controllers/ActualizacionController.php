<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Application;
use App\Core\Database\DatabaseException;
use App\Core\Database\EstadoEsquema;
use App\Core\Database\Connection;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\User\RbacSeeder;
use App\Http\CrmView;
use Throwable;

defined('APP_ENTRY') || exit;

/** Actualizar la base de datos desde el navegador tras subir una versión nueva (ADR 0014). Permiso: ajustes.gestionar. */
final class ActualizacionController extends CrmController
{
    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        private readonly EstadoEsquema $esquema,
        private readonly Connection $db,
    ) {
        parent::__construct($view, $audit, $rbac);
    }

    public function index(Request $request): Response
    {
        if ($this->esquema->alDia()) {
            return $this->redirect($request, '/oportunidades');
        }
        return $this->pagina($request);
    }

    public function actualizar(Request $request): Response
    {
        if ($this->esquema->alDia()) {
            return $this->redirect($request, '/oportunidades');
        }
        if (($modificadas = $this->esquema->modificadas()) !== []) {
            return $this->pagina($request, 'Hay migraciones ya aplicadas que han cambiado (' . implode(', ', array_keys($modificadas))
                . '). No se actualiza: vuelve a subir los archivos de la versión correcta.', 409);
        }
        $desde = $this->esquema->actual();
        try {
            $resultado = $this->esquema->migrar();
            RbacSeeder::run($this->db);
        } catch (DatabaseException $e) {
            error_log('[APP] Actualización de la BD: ' . $e->getMessage());
            return $this->pagina($request, 'La actualización no se pudo completar: ' . self::sinRuta($e->getMessage())
                . ' Revisa el log y restaura la copia si es necesario.', 500);
        }
        $this->audit($request, 'system.updated', 'system', 'database', [
            'version' => Application::VERSION,
            'desde' => $desde,
            'hasta' => $this->esquema->objetivo(),
            'migrations' => $resultado['aplicadas'],
            'omitidas' => $resultado['avisos'],
        ]);
        return $this->redirect($request, '/ajustes', ['ok' => 'updated']);
    }

    private function pagina(Request $request, ?string $error = null, int $status = 200): Response
    {
        try {
            $pendientes = $this->esquema->pendientes();
            $modificadas = array_keys($this->esquema->modificadas());
            $actual = $this->esquema->actual();
        } catch (Throwable) {
            [$pendientes, $modificadas, $actual] = [[], [], null];
        }
        return $this->view->standalone($request, 'sistema/actualizar', [
            'version' => Application::VERSION,
            'actual' => $actual,
            'objetivo' => $this->esquema->objetivo(),
            'pendientes' => $pendientes,
            'modificadas' => $modificadas,
            'error' => $error,
        ], $status);
    }

    /** Mensaje de error sin rutas del servidor. */
    private static function sinRuta(string $mensaje): string
    {
        return (string) preg_replace('#(/[\w.\-]+){2,}#', '…', mb_substr($mensaje, 0, 300));
    }
}
