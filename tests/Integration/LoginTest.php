<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\HttpTestCase;

/** Login: límite por cuenta (usuario o email cuentan juntos) y auditoría sin texto arbitrario. */
final class LoginTest extends HttpTestCase
{
    public function testElLimiteEsPorCuentaAunqueSeAlterneUsuarioYEmail(): void
    {
        $this->withApp(function (): void {
            $this->crearUsuario('ana_login', 'comercial');
            for ($i = 0; $i < 5; $i++) {
                $id = $i % 2 === 0 ? 'ana_login' : 'ana_login@test.local';
                $this->assertSame(422, $this->login($id, 'incorrecta-' . $i)->status(), "intento {$i}");
            }
            // Sexto intento, con la contraseña BUENA y por email: bloqueado igualmente
            $r = $this->login('ana_login@test.local');
            $this->assertSame(429, $r->status(), 'bloqueado tras 5 fallos combinados');
            $this->assertTrue($r->header('Retry-After') !== null);
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'auth.throttled'"));
        });
    }

    public function testLaAuditoriaNoGuardaLoEscritoSiNoEsUnUsuario(): void
    {
        $this->withApp(function (): void {
            $this->crearUsuario('beto_login', 'lectura');
            $this->login('MiContraseñaSecreta2026', 'lo-que-sea');   // contraseña escrita en el campo de usuario
            $this->login('beto_login', 'incorrecta');

            $diffs = array_column($this->db->select("SELECT diff_payload FROM audit_logs WHERE action = 'auth.login_failed' ORDER BY id"), 'diff_payload');
            $this->assertSame(2, count($diffs));
            $this->assertStringNotContains('MiContraseña', $diffs[0], 'no se guarda el texto escrito');
            $this->assertTrue(str_contains($diffs[0], 'sha256:'), 'solo un hash truncado');
            $this->assertTrue(str_contains($diffs[1], 'beto_login'), 'un usuario existente sí se identifica');

            // Login correcto tras un fallo: entra y queda auditado
            $this->assertSame(302, $this->login('beto_login')->status());
        });
    }
}
