<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Core\Security\RateLimiter;
use App\Domain\User\RestablecerPassword;
use App\Domain\User\UserException;
use App\Tests\HttpTestCase;

/** `php console user:password`: restablecer la contraseña desde el servidor (v2.0). */
final class RestablecerPasswordTest extends HttpTestCase
{
    public function testRestableceAuditaCierraSesionesYLevantaElBloqueo(): void
    {
        $this->withApp(function (): void {
            $id = $this->crearUsuario('olvidadiza', 'full-access');
            $version = (int) $this->db->scalar('SELECT sesion_version FROM usuarios WHERE id = ?', [$id]);
            $this->app->container()->get(RateLimiter::class)->hit('login:user:' . $id, 900);
            $servicio = $this->app->container()->get(RestablecerPassword::class);

            foreach ([['corta', 'corta', 'pass_corta'], ['olvidadiza-2026-abc', 'olvidadiza-2026-abc', 'pass_usuario'],
                ['una-clave-larga-1', 'otra-clave-larga-2', 'pass_distinta']] as [$p, $c, $codigo]) {
                $this->assertThrows(UserException::class, fn () => $servicio->ejecutar('olvidadiza', $p, $c), fn (UserException $e) => $this->assertSame($codigo, $e->codigo));
            }
            $this->assertThrows(UserException::class, fn () => $servicio->ejecutar('nadie', 'una-clave-larga-1', 'una-clave-larga-1'));

            $r = $servicio->ejecutar('olvidadiza@test.local', 'nueva-clave-segura-1', 'nueva-clave-segura-1');
            $this->assertSame(['id' => $id, 'username' => 'olvidadiza', 'activo' => true], $r, 'también por email');
            $this->assertSame($version + 1, (int) $this->db->scalar('SELECT sesion_version FROM usuarios WHERE id = ?', [$id]), 'cierra sus sesiones');
            $this->assertSame(0, $this->app->container()->get(RateLimiter::class)->attempts('login:user:' . $id), 'levanta el bloqueo');
            $this->assertRedirectContains('/crm/', $this->login('olvidadiza', 'nueva-clave-segura-1'));
            $log = $this->db->selectOne("SELECT actor_id, ip_address, diff_payload FROM audit_logs WHERE action = 'usuario.password_reset' ORDER BY id DESC LIMIT 1");
            $this->assertSame(null, $log['actor_id']);
            $this->assertSame('cli', $log['ip_address']);
            $this->assertSame(['username' => 'olvidadiza', 'via' => 'consola'], json_decode((string) $log['diff_payload'], true));
            $this->assertStringNotContains('nueva-clave', (string) $log['diff_payload']);

            $generada = RestablecerPassword::generar();
            $this->assertSame(20, strlen($generada));
            $this->assertFalse((bool) preg_match('/[0O1lI]/', $generada), 'sin caracteres confundibles');
        });
    }
}
