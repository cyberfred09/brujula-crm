<?php
declare(strict_types=1);

namespace App\Tests;

/**
 * Base mínima de tests (sin dependencias). Compatible en espíritu con PHPUnit
 * para facilitar una migración futura.
 */
abstract class TestCase
{
    public int $assertions = 0;

    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        $this->assertions++;
        if ($expected !== $actual) {
            throw new AssertionFailed(($message !== '' ? $message . ' — ' : '')
                . 'esperado ' . var_export($expected, true) . ', obtenido ' . var_export($actual, true));
        }
    }

    protected function assertTrue(mixed $value, string $message = 'se esperaba true'): void
    {
        $this->assertSame(true, $value, $message);
    }

    protected function assertFalse(mixed $value, string $message = 'se esperaba false'): void
    {
        $this->assertSame(false, $value, $message);
    }

    protected function assertStringNotContains(string $needle, string $haystack, string $message = ''): void
    {
        $this->assertions++;
        if (str_contains($haystack, $needle)) {
            throw new AssertionFailed(($message !== '' ? $message . ' — ' : '') . "'{$haystack}' contiene '{$needle}'");
        }
    }

    /**
     * @param class-string<\Throwable> $class
     */
    protected function assertThrows(string $class, callable $callback, ?callable $inspect = null): void
    {
        $this->assertions++;
        try {
            $callback();
        } catch (\Throwable $e) {
            if (!$e instanceof $class) {
                throw new AssertionFailed("se esperaba {$class}, se lanzó " . $e::class . ': ' . $e->getMessage());
            }
            if ($inspect !== null) {
                $inspect($e);
            }
            return;
        }
        throw new AssertionFailed("se esperaba la excepción {$class}");
    }
    /** PNG de prueba con transparencia (necesita GD). */
    protected static function png(int $ancho, int $alto): string
    {
        $img = imagecreatetruecolor($ancho, $alto);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagefilledrectangle($img, 10, 10, $ancho - 10, $alto - 10, imagecolorallocate($img, 200, 30, 60));
        $file = (string) tempnam(sys_get_temp_dir(), 'logo');
        imagepng($img, $file);
        imagedestroy($img);
        register_shutdown_function(static fn () => @unlink($file));
        return $file;
    }
}

final class AssertionFailed extends \RuntimeException
{
}
