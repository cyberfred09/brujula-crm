<?php
declare(strict_types=1);

namespace App\Core\Http;

defined('APP_ENTRY') || exit;

/**
 * Respuesta HTTP inmutable.
 */
final class Response
{
    /** @var array<string, array{0: string, 1: string}> nombre en minúsculas => [nombre original, valor] */
    private array $headers = [];

    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        array $headers = [],
    ) {
        foreach ($headers as $name => $value) {
            $this->headers[strtolower($name)] = [$name, $value];
        }
    }

    public static function html(string $html, int $status = 200): self
    {
        return new self($html, $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function text(string $text, int $status = 200): self
    {
        return new self($text, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $json = json_encode(
            $data,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        return new self($json, $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    /**
     * Redirección interna. Solo admite rutas locales para evitar Open Redirect.
     */
    public static function redirect(string $location, int $status = 302): self
    {
        if (!str_starts_with($location, '/') || str_starts_with($location, '//') || str_contains($location, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $location)) {
            throw new \InvalidArgumentException('Redirección no permitida: solo se aceptan rutas locales.');
        }
        return new self('', $status, ['Location' => $location]);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)][1] ?? null;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        $out = [];
        foreach ($this->headers as [$name, $value]) {
            $out[$name] = $value;
        }
        return $out;
    }

    public function withHeader(string $name, string $value): self
    {
        if (preg_match('/[\r\n\0]/', $name . $value)) {
            throw new \InvalidArgumentException('Cabecera HTTP con caracteres de control no permitida.');
        }
        $clone = clone $this;
        $clone->headers[strtolower($name)] = [$name, $value];
        return $clone;
    }

    public function withStatus(int $status): self
    {
        $clone = clone $this;
        $clone->status = $status;
        return $clone;
    }

    /**
     * Envía la respuesta. Con $close se indica al cliente que la respuesta termina aquí (Content-Length +
     * Connection: close) y se vacían los búferes: el navegador no espera al trabajo posterior (cron web).
     */
    public function send(bool $close = false): void
    {
        if (!headers_sent()) {
            header_remove('X-Powered-By');
            http_response_code($this->status);
            foreach ($this->headers as [$name, $value]) {
                header("{$name}: {$value}", true);
            }
            if ($close) {
                header('Content-Length: ' . strlen($this->body), true);
                header('Connection: close', true);
            }
        }
        echo $this->body;
        if ($close) {
            while (ob_get_level() > 0) {
                @ob_end_flush();
            }
            flush();
        }
    }
}
