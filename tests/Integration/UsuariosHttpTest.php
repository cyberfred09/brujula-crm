<?php
declare(strict_types=1);

namespace App\Tests\Integration;

use App\Tests\HttpTestCase;

final class UsuariosHttpTest extends HttpTestCase
{
    private function rol(string $slug): string
    {
        return (string) $this->db->scalar('SELECT id FROM roles WHERE slug = ?', [$slug]);
    }

    public function testAltaEdicionYSinHashEnLaPagina(): void
    {
        $this->withApp(function (): void {
            $this->actingAs('full-access');
            $r = $this->post('/usuarios/guardar', [
                'username' => 'nuevo.comercial', 'email' => 'Nuevo@Test.local', 'nombre_completo' => 'Nuevo Comercial',
                'role_id' => $this->rol('comercial'), 'activo' => '1', 'password' => 'una-clave-larga-segura',
            ]);
            $this->assertRedirectContains('ok=created', $r);
            $u = $this->db->selectOne("SELECT * FROM usuarios WHERE username = 'nuevo.comercial'");
            $this->assertTrue(str_starts_with((string) $u['password_hash'], '$argon2id$'), 'Argon2id');
            $this->assertSame('nuevo@test.local', $u['email']);

            $html = $this->request('GET', '/usuarios')->body();
            $this->assertStringNotContains('password_hash', $html);
            $this->assertStringNotContains('$argon2id$', $html);
            $this->assertStringNotContains('$2y$', $html);

            // Contraseña corta o que contiene el usuario
            $this->assertRedirectContains('err=pass_corta', $this->post('/usuarios/guardar', [
                'username' => 'otro', 'email' => 'otro@test.local', 'nombre_completo' => 'Otro', 'role_id' => $this->rol('lectura'), 'password' => 'corta',
            ]));
            $this->assertRedirectContains('err=dup_user', $this->post('/usuarios/guardar', [
                'username' => 'nuevo.comercial', 'email' => 'x@test.local', 'nombre_completo' => 'X', 'role_id' => $this->rol('lectura'), 'password' => 'otra-clave-larga-segura',
            ]));
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM audit_logs WHERE action = 'usuario.created'"));
        });
    }

    public function testProteccionesDelAdministrador(): void
    {
        $this->withApp(function (): void {
            // Único admin activo de la BD de pruebas en esta transacción
            $this->db->execute("UPDATE usuarios u JOIN roles r ON r.id = u.role_id SET u.activo = 0 WHERE r.slug = 'full-access'");
            $yo = $this->actingAs('full-access');
            $base = ['username' => 'yo_admin', 'email' => 'yo@test.local', 'nombre_completo' => 'Yo', 'activo' => '1'];
            $this->db->execute("UPDATE usuarios SET username = 'yo_admin', email = 'yo@test.local' WHERE id = ?", [$yo]);

            $this->assertRedirectContains('err=self_role', $this->post('/usuarios/guardar', ['id' => (string) $yo, 'role_id' => $this->rol('lectura')] + $base));
            $this->assertRedirectContains('err=self_disable', $this->post('/usuarios/guardar', ['id' => (string) $yo, 'role_id' => $this->rol('full-access'), 'activo' => null] + $base));
            $this->assertRedirectContains('err=self_delete', $this->post("/usuarios/{$yo}/eliminar"));

            // Otro admin: se puede degradar a uno mientras quede otro activo, pero no al último
            $otro = $this->crearUsuario('otro_admin', 'full-access');
            $this->assertRedirectContains('ok=updated', $this->post('/usuarios/guardar', [
                'id' => (string) $otro, 'username' => 'otro_admin', 'email' => 'otro_admin@test.local', 'nombre_completo' => 'Otro', 'role_id' => $this->rol('comercial'), 'activo' => '1',
            ]));
            $this->assertSame(1, (int) $this->db->scalar('SELECT sesion_version FROM usuarios WHERE id = ?', [$otro]), 'cambio de rol invalida su sesión');
            $this->assertRedirectContains('ok=deleted', $this->post("/usuarios/{$otro}/eliminar"));
            $this->assertSame(1, (int) $this->db->scalar("SELECT COUNT(*) FROM usuarios u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'full-access' AND u.activo = 1"));
        });
    }

    public function testCambioDeRolExpulsaAlUsuarioAfectado(): void
    {
        $this->withApp(function (): void {
            $id = $this->actingAs('jefe-ventas');
            $this->assertSame(200, $this->request('GET', '/dashboard')->status());
            // Un administrador le cambia el rol (simulado en BD, como haría otra sesión)
            $this->db->execute('UPDATE usuarios SET role_id = ?, sesion_version = sesion_version + 1 WHERE id = ?', [(int) $this->rol('lectura'), $id]);
            $this->assertRedirectContains('/crm/login?next=%2Fdashboard&msg=expirada', $this->request('GET', '/dashboard'));
        });
    }
}
