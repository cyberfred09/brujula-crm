<?php
declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Application;
use App\Core\Http\HttpException;
use App\Core\Http\Request;
use App\Core\Http\Response;
use App\Core\Security\AuditTrail;
use App\Core\Security\Rbac;
use App\Domain\Crm\EtapaRepository;
use App\Domain\Crm\MonedaRepository;
use App\Domain\Crm\Monedas;
use App\Domain\Crm\MonedasDelMundo;
use App\Domain\Empresa\EmpresaRepository;
use App\Domain\Empresa\LogoException;
use App\Domain\Empresa\LogoStore;
use App\Http\CrmView;

defined('APP_ENTRY') || exit;

/**
 * Ajustes: datos de la empresa (ajustes.gestionar), etapas del proceso y estados de la oferta
 * (catalogos.gestionar). El permiso de cada ruta está en routes.php.
 */
final class AjustesController extends CrmController
{
    private readonly LogoStore $logos;

    public function __construct(
        CrmView $view,
        AuditTrail $audit,
        Rbac $rbac,
        Application $app,
        private readonly EmpresaRepository $empresa,
        private readonly EtapaRepository $etapas,
        private readonly MonedaRepository $monedas,
    ) {
        parent::__construct($view, $audit, $rbac);
        $this->logos = LogoStore::enStorage($app->storage());
    }

    public function index(Request $request): Response
    {
        return $this->view->page($request, 'ajustes/index', [
            'faltaConfigurar' => $this->etapas->faltaConfigurar(),
            'actualizado' => $request->query('ok') === 'updated' ? Application::VERSION : null,
        ], ['title' => 'Ajustes', 'active' => 'ajustes']);
    }

    // ---------------------------------------------------------------- Empresa

    public function empresa(Request $request): Response
    {
        return $this->paginaEmpresa($request, (array) $this->empresa->obtener());
    }

    public function guardarEmpresa(Request $request): Response
    {
        $antes = (array) $this->empresa->obtener();
        [$datos, $errores] = EmpresaRepository::validar($request->allInput());
        $logo = $antes['logo'] ?? null;
        $nuevoLogo = $logo;

        if ($request->input('quitar_logo') === '1') {
            $nuevoLogo = null;
        }
        $upload = $request->files()['logo'] ?? null;
        if ($errores === [] && is_array($upload) && (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                $nuevoLogo = $this->logos->guardarSubida($upload);
            } catch (LogoException $e) {
                $errores[] = $e->getMessage();
            }
        }
        if ($errores !== []) {
            if ($nuevoLogo !== $logo) {
                $this->logos->borrar($nuevoLogo);
            }
            return $this->paginaEmpresa($request, $datos + ['logo' => $logo], $errores, 422);
        }

        $this->empresa->guardar($datos + ['logo' => $nuevoLogo]);
        if ($nuevoLogo !== $logo) {
            $this->logos->borrar($logo);
        }
        $diff = self::diff($antes, $datos);
        if ($nuevoLogo !== $logo) {
            $diff['logo'] = [$logo === null ? null : 'logo', $nuevoLogo === null ? null : 'logo nuevo'];
        }
        $this->audit($request, 'empresa.updated', 'empresa', 1, $diff);
        return $this->redirect($request, '/ajustes/empresa', ['ok' => 'saved']);
    }

    /**
     * Logo de la empresa (público: también se ve en la pantalla de acceso). La URL lleva el nombre
     * del fichero como versión, así que se puede cachear sin caducidad.
     */
    public function logo(Request $request): Response
    {
        $nombre = $this->empresa->obtener()['logo'] ?? null;
        $ruta = $this->logos->ruta(is_string($nombre) ? $nombre : null);
        if ($ruta === null) {
            throw new HttpException(404);
        }
        $etag = '"' . substr(hash('sha256', (string) $nombre), 0, 32) . '"';
        $headers = [
            'Content-Type' => LogoStore::mime($ruta),
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $etag,
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; sandbox",
            'Content-Disposition' => 'inline; filename="logo.' . pathinfo($ruta, PATHINFO_EXTENSION) . '"',
        ];
        if ($request->header('if-none-match') === $etag) {
            return new Response('', 304, $headers);
        }
        return new Response((string) file_get_contents($ruta), 200, $headers);
    }

    // ---------------------------------------------------------------- Etapas y estados

    public function etapas(Request $request): Response
    {
        return $this->view->page($request, 'ajustes/etapas', [
            'etapas' => $this->etapas->listar('etapa'),
            'estados' => $this->etapas->listar('estado'),
            'tipos' => EtapaRepository::TIPOS_ESTADO,
            'plantilla' => EtapaRepository::PLANTILLA,
            'ok' => (string) $request->query('ok', ''),
            'err' => (string) $request->query('err', ''),
        ], ['title' => 'Etapas y estados', 'active' => 'ajustes', 'js' => ['etapas.js']]);
    }

    public function guardarEtapa(Request $request): Response
    {
        $clase = $this->clase($request);
        [$datos, $errores] = EtapaRepository::validar($clase, $request->allInput());
        if ($errores !== []) {
            throw new HttpException(422, implode(' ', $errores));
        }
        $id = self::intOrNull($request, 'id');
        if ($id !== null) {
            $antes = $this->etapas->find($clase, $id) ?? throw new HttpException(404);
            $this->etapas->actualizar($clase, $id, $datos);
            $this->audit($request, "{$clase}.updated", $clase, $id, self::diff($antes, self::paraAuditoria($clase, $datos)));
            return $this->redirect($request, '/ajustes/etapas', ['ok' => 'updated']);
        }
        $id = $this->etapas->crear($clase, $datos);
        $this->audit($request, "{$clase}.created", $clase, $id, self::paraAuditoria($clase, $datos));
        return $this->redirect($request, '/ajustes/etapas', ['ok' => 'created']);
    }

    public function eliminarEtapa(Request $request): Response
    {
        $clase = $this->clase($request);
        $id = $this->id($request);
        $fila = $this->etapas->find($clase, $id) ?? throw new HttpException(404);
        if ($this->etapas->enUso($clase, $id)) {
            return $this->redirect($request, '/ajustes/etapas', ['err' => 'in_use']);
        }
        $this->etapas->eliminar($clase, $id);
        $this->audit($request, "{$clase}.deleted", $clase, $id, ['nombre' => $fila['nombre']]);
        return $this->redirect($request, '/ajustes/etapas', ['ok' => 'deleted']);
    }

    public function moverEtapa(Request $request): Response
    {
        $clase = $this->clase($request);
        $id = $this->id($request);
        $this->etapas->find($clase, $id) ?? throw new HttpException(404);
        $direccion = $request->input('direccion') === 'subir' ? -1 : 1;
        $this->etapas->mover($clase, $id, $direccion);
        $this->audit($request, "{$clase}.reordered", $clase, $id, ['direccion' => $direccion < 0 ? 'subir' : 'bajar']);
        return $this->redirect($request, '/ajustes/etapas');
    }

    public function plantilla(Request $request): Response
    {
        if (!$this->etapas->cargarPlantilla()) {
            return $this->redirect($request, '/ajustes/etapas', ['err' => 'not_empty']);
        }
        $this->audit($request, 'etapa.template_loaded', 'etapa', 'plantilla', [
            'etapas' => array_column(EtapaRepository::PLANTILLA['etapa'], 0),
            'estados' => array_column(EtapaRepository::PLANTILLA['estado'], 0),
        ]);
        return $this->redirect($request, '/ajustes/etapas', ['ok' => 'template']);
    }

    // ---------------------------------------------------------------- Monedas

    public function monedas(Request $request): Response
    {
        return $this->view->page($request, 'ajustes/monedas', [
            'monedas' => $this->monedas->listar(),
            'disponibles' => $this->monedas->disponibles(),
            'total' => count(MonedasDelMundo::LISTA),
            'base' => Monedas::BASE,
            'ok' => (string) $request->query('ok', ''),
            'nuevas' => (int) $request->query('n', 0),
        ], ['title' => 'Monedas', 'active' => 'ajustes']);
    }

    public function anadirMoneda(Request $request): Response
    {
        $codigo = strtoupper(trim((string) $request->input('codigo', '')));
        if (!$this->monedas->anadir($codigo)) {
            throw new HttpException(422, 'Moneda desconocida.');
        }
        $this->audit($request, 'moneda.added', 'moneda', $codigo);
        return $this->redirect($request, '/ajustes/monedas', ['ok' => 'added']);
    }

    public function cargarMonedas(Request $request): Response
    {
        $nuevas = $this->monedas->cargarDelMundo();
        if ($nuevas > 0) {
            $this->audit($request, 'moneda.world_loaded', 'moneda', '-', ['added' => $nuevas]);
        }
        return $this->redirect($request, '/ajustes/monedas', ['ok' => 'world', 'n' => $nuevas]);
    }

    public function estadoMoneda(Request $request): Response
    {
        $codigo = (string) $request->attribute('codigo');
        $activa = $request->input('activa') === '1';
        if (!$this->monedas->cambiarEstado($codigo, $activa)) {
            throw new HttpException($codigo === Monedas::BASE ? 422 : 404, $codigo === Monedas::BASE ? 'El euro es la moneda base: siempre está activo.' : 'Moneda no encontrada.');
        }
        $this->audit($request, $activa ? 'moneda.enabled' : 'moneda.disabled', 'moneda', $codigo);
        return $this->redirect($request, '/ajustes/monedas', ['ok' => $activa ? 'enabled' : 'disabled']);
    }

    // ---------------------------------------------------------------- Soporte

    /**
     * @param array<string, mixed> $form
     * @param list<string> $errores
     */
    private function paginaEmpresa(Request $request, array $form, array $errores = [], int $status = 200): Response
    {
        return $this->view->page($request, 'ajustes/empresa', [
            'form' => $form + array_fill_keys(EmpresaRepository::CAMPOS, null) + ['logo' => null],
            'errores' => $errores,
            'ok' => (string) $request->query('ok', ''),
            'maxBytes' => LogoStore::MAX_BYTES,
        ], ['title' => 'Empresa', 'active' => 'ajustes'], $status);
    }

    private function clase(Request $request): string
    {
        $clase = (string) $request->attribute('clase');
        if (!isset(EtapaRepository::TABLAS[$clase])) {
            throw new HttpException(404);
        }
        return $clase;
    }

    /**
     * @param array{nombre: string, color: string, marca: int|string} $datos
     * @return array<string, int|string>
     */
    private static function paraAuditoria(string $clase, array $datos): array
    {
        return ['nombre' => $datos['nombre'], 'color' => $datos['color']]
            + ($clase === 'etapa' ? ['es_final' => (int) $datos['marca']] : ['tipo' => (string) $datos['marca']]);
    }
}
