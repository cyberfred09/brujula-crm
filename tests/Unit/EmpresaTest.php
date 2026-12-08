<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Domain\Empresa\EmpresaRepository;
use App\Domain\Empresa\LogoException;
use App\Domain\Empresa\LogoStore;
use App\Tests\TestCase;

/** Datos de la empresa y logo: validación y saneado (sin BD). */
final class EmpresaTest extends TestCase
{
    public function testValidacionDeLosDatosDeLaEmpresa(): void
    {
        [$d, $errores] = EmpresaRepository::validar(['nombre' => '  Ñandú S.L. ', 'web' => 'nandu.test', 'email' => 'HOLA@Nandu.Test', 'telefono' => '+34 (91) 000-00-00']);
        $this->assertSame([], $errores);
        $this->assertSame('Ñandú S.L.', $d['nombre']);
        $this->assertSame('https://nandu.test', $d['web'], 'añade https:// si falta');
        $this->assertSame('hola@nandu.test', $d['email']);
        $this->assertSame(null, $d['direccion'], 'vacío → null');

        [, $errores] = EmpresaRepository::validar(['nombre' => '']);
        $this->assertTrue($errores !== [], 'el nombre es obligatorio');
        [, $errores] = EmpresaRepository::validar(['nombre' => 'X', 'web' => 'javascript:alert(1)']);
        $this->assertTrue($errores !== [], 'solo webs http(s)');
        [, $errores] = EmpresaRepository::validar(['nombre' => 'X', 'email' => 'no-es-un-email']);
        $this->assertTrue($errores !== []);
        [, $errores] = EmpresaRepository::validar(['nombre' => 'X', 'telefono' => '<script>']);
        $this->assertTrue($errores !== []);
    }

    public function testElLogoSeRecodificaYSeAjustaAlTamanoMaximo(): void
    {
        if (!function_exists('imagepng')) {
            echo "\n  (prueba de logo omitida: sin GD)\n";
            return;
        }
        $dir = $this->dir();
        $store = new LogoStore($dir);
        $nombre = $store->guardarFichero(self::png(1800, 600));
        $this->assertTrue((bool) preg_match('/^logo-[a-f0-9]{16}\.png$/', $nombre), 'nombre aleatorio, siempre PNG');
        [$ancho, $alto, $tipo] = getimagesize($dir . '/' . $nombre);
        $this->assertSame(IMAGETYPE_PNG, $tipo);
        $this->assertTrue($ancho <= LogoStore::MAX_ANCHO && $alto <= LogoStore::MAX_ALTO, "reducido ({$ancho}x{$alto})");
        $this->assertSame(3.0, round($ancho / $alto, 1), 'mantiene la proporción');
        $this->assertTrue(str_starts_with((string) $store->dataUri($nombre), 'data:image/png;base64,'));
        $store->borrar($nombre);
        $this->assertSame(null, $store->ruta($nombre));
    }

    public function testRechazaFicherosQueNoSonImagenesYRutasManipuladas(): void
    {
        $dir = $this->dir();
        $store = new LogoStore($dir);
        $svg = $dir . '/x.svg';
        file_put_contents($svg, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->assertThrows(LogoException::class, fn () => $store->guardarFichero($svg));
        $php = $dir . '/x.png';
        file_put_contents($php, "<?php system(\$_GET['c']); ?>");
        $this->assertThrows(LogoException::class, fn () => $store->guardarFichero($php)); // la extensión no basta
        $grande = $dir . '/grande.png';
        file_put_contents($grande, str_repeat('x', LogoStore::MAX_BYTES + 1));
        $this->assertThrows(LogoException::class, fn () => $store->guardarFichero($grande));
        $this->assertThrows(LogoException::class, fn () => $store->guardarSubida(['error' => UPLOAD_ERR_OK, 'tmp_name' => $php])); // solo ficheros subidos de verdad

        foreach (['../config/app.php', 'logo-0123456789abcdef.php', '/etc/passwd', 'logo-xyz.png', ''] as $malo) {
            $this->assertSame(null, $store->ruta($malo), "ruta rechazada: {$malo}");
        }
    }

    private function dir(): string
    {
        $dir = sys_get_temp_dir() . '/brujula-logo-' . bin2hex(random_bytes(4));
        mkdir($dir, 0700, true);
        register_shutdown_function(static function () use ($dir): void {
            array_map('unlink', glob($dir . '/*') ?: []);
            @rmdir($dir);
        });
        return $dir;
    }
}
