<?php
declare(strict_types=1);

namespace App\Domain\Empresa;

defined('APP_ENTRY') || exit;

/**
 * Logo de la empresa: validación, normalización y almacenamiento fuera del webroot
 * (storage/app/empresa/). Se sirve por la ruta /empresa/logo, nunca como fichero estático.
 *
 * Seguridad:
 *  - Solo PNG, JPEG, WebP o GIF reconocidos por su contenido (getimagesize), nunca por la extensión.
 *  - SVG no se admite (puede llevar scripts).
 *  - Con GD (lo habitual) la imagen se vuelve a codificar como PNG: se descartan metadatos y cualquier
 *    contenido incrustado, y se reduce a un tamaño razonable para la barra superior.
 *  - Límites de tamaño de fichero y de píxeles (evita «bombas» de descompresión).
 *  - Nombre aleatorio: el nombre original del usuario nunca llega al disco.
 */
final class LogoStore
{
    public const MAX_BYTES = 2 * 1024 * 1024;
    public const MAX_PIXELS = 25_000_000;
    public const MAX_ANCHO = 600;
    public const MAX_ALTO = 240;

    private const TIPOS = [
        IMAGETYPE_PNG => ['png', 'image/png'],
        IMAGETYPE_JPEG => ['jpg', 'image/jpeg'],
        IMAGETYPE_WEBP => ['webp', 'image/webp'],
        IMAGETYPE_GIF => ['gif', 'image/gif'],
    ];

    private const MIME = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'];

    public function __construct(private readonly string $dir)
    {
    }

    public static function enStorage(string $storage): self
    {
        return new self($storage . '/app/empresa');
    }

    /**
     * Guarda el logo subido en un formulario ($_FILES['logo']).
     *
     * @param array<string, mixed> $upload
     * @return string nombre del fichero guardado
     * @throws LogoException con un mensaje apto para el usuario
     */
    public function guardarSubida(array $upload): string
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new LogoException('El logo pesa demasiado (máximo 2 MB).');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new LogoException('No se pudo recibir el logo. Vuelve a intentarlo.');
        }
        $tmp = (string) ($upload['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new LogoException('No se pudo recibir el logo. Vuelve a intentarlo.');
        }
        return $this->guardarFichero($tmp);
    }

    /**
     * Valida y guarda una imagen que ya está en disco (lo usan la subida y los tests).
     *
     * @throws LogoException
     */
    public function guardarFichero(string $origen): string
    {
        $bytes = @filesize($origen);
        if ($bytes === false || $bytes === 0) {
            throw new LogoException('El fichero del logo está vacío.');
        }
        if ($bytes > self::MAX_BYTES) {
            throw new LogoException('El logo pesa demasiado (máximo 2 MB).');
        }
        $info = @getimagesize($origen);
        if ($info === false || !isset(self::TIPOS[$info[2]])) {
            throw new LogoException('El logo debe ser una imagen PNG, JPG, WebP o GIF.');
        }
        [$ancho, $alto] = [(int) $info[0], (int) $info[1]];
        if ($ancho < 1 || $alto < 1 || $ancho * $alto > self::MAX_PIXELS) {
            throw new LogoException('Las dimensiones del logo no son válidas (máximo 25 megapíxeles).');
        }

        $this->asegurarDirectorio();
        $base = 'logo-' . bin2hex(random_bytes(8));

        if (self::conGd($info[2])) {
            $nombre = $base . '.png';
            $this->recodificar($origen, $info[2], $ancho, $alto, $this->dir . '/' . $nombre);
        } else {
            // Sin GD: se guarda tal cual (validado por contenido) y se sirve con su tipo y nosniff.
            $nombre = $base . '.' . self::TIPOS[$info[2]][0];
            if (!@copy($origen, $this->dir . '/' . $nombre)) {
                throw new LogoException('No se pudo guardar el logo: revisa los permisos de storage/.');
            }
        }
        @chmod($this->dir . '/' . $nombre, 0640);
        return $nombre;
    }

    /** Ruta absoluta de un logo guardado, o null si el nombre no es válido o no existe. */
    public function ruta(?string $nombre): ?string
    {
        if ($nombre === null || !preg_match('/^logo-[a-f0-9]{16}\.(png|jpg|webp|gif)$/', $nombre)) {
            return null;
        }
        $ruta = $this->dir . '/' . $nombre;
        return is_file($ruta) ? $ruta : null;
    }

    public static function mime(string $nombre): string
    {
        return self::MIME[strtolower(pathinfo($nombre, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }

    /** data: URI para previsualizar un logo (el Wizard aún no tiene la ruta /empresa/logo). */
    public function dataUri(?string $nombre): ?string
    {
        $ruta = $this->ruta($nombre);
        if ($ruta === null) {
            return null;
        }
        $contenido = @file_get_contents($ruta);
        return is_string($contenido) ? 'data:' . self::mime($ruta) . ';base64,' . base64_encode($contenido) : null;
    }

    public function borrar(?string $nombre): void
    {
        if (($ruta = $this->ruta($nombre)) !== null) {
            @unlink($ruta);
        }
    }

    private static function conGd(int $tipo): bool
    {
        return match ($tipo) {
            IMAGETYPE_PNG => function_exists('imagecreatefrompng'),
            IMAGETYPE_JPEG => function_exists('imagecreatefromjpeg'),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp'),
            IMAGETYPE_GIF => function_exists('imagecreatefromgif'),
            default => false,
        } && function_exists('imagepng');
    }

    private function recodificar(string $origen, int $tipo, int $ancho, int $alto, string $destino): void
    {
        $img = @match ($tipo) {
            IMAGETYPE_PNG => imagecreatefrompng($origen),
            IMAGETYPE_JPEG => imagecreatefromjpeg($origen),
            IMAGETYPE_WEBP => imagecreatefromwebp($origen),
            IMAGETYPE_GIF => imagecreatefromgif($origen),
        };
        if ($img === false) {
            throw new LogoException('La imagen del logo está dañada o no se puede leer.');
        }

        $escala = min(1.0, self::MAX_ANCHO / $ancho, self::MAX_ALTO / $alto);
        $nAncho = max(1, (int) round($ancho * $escala));
        $nAlto = max(1, (int) round($alto * $escala));

        $lienzo = imagecreatetruecolor($nAncho, $nAlto);
        imagealphablending($lienzo, false);
        imagesavealpha($lienzo, true);
        imagefill($lienzo, 0, 0, imagecolorallocatealpha($lienzo, 0, 0, 0, 127));
        imagecopyresampled($lienzo, $img, 0, 0, 0, 0, $nAncho, $nAlto, $ancho, $alto);

        $ok = @imagepng($lienzo, $destino, 9);
        imagedestroy($img);
        imagedestroy($lienzo);
        if (!$ok) {
            @unlink($destino);
            throw new LogoException('No se pudo guardar el logo: revisa los permisos de storage/.');
        }
    }

    private function asegurarDirectorio(): void
    {
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0750, true) && !is_dir($this->dir)) {
            throw new LogoException('No se pudo crear storage/app/empresa: revisa los permisos de storage/.');
        }
    }
}
