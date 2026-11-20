<?php

declare(strict_types=1);

namespace Dental\Core;

/** Respuesta HTTP inmutable; el controlador la construye, index.php la envía. */
final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        private string $body = '',
        private int $status = 200,
        private array $headers = [],
    ) {
    }

    public static function html(string $body, int $status = 200): self
    {
        return new self($body, $status, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public static function text(string $body, int $status = 200): self
    {
        return new self($body, $status, ['Content-Type' => 'text/plain; charset=utf-8']);
    }

    /** @param array<string, mixed>|list<mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self(
            (string) json_encode($data, JSON_UNESCAPED_UNICODE),
            $status,
            [
                'Content-Type' => 'application/json; charset=utf-8',
                'Cache-Control' => 'no-store, no-cache, must-revalidate',
            ],
        );
    }

    public static function redirect(string $to, int $status = 302): self
    {
        return new self('', $status, ['Location' => $to]);
    }

    /** Sirve un archivo local con Content-Disposition (adjuntos fuera de /public). */
    public static function file(string $absPath, string $mime, string $downloadName, bool $inline = false): self
    {
        $body = is_file($absPath) ? (string) file_get_contents($absPath) : '';
        $safe = str_replace(['"', "\r", "\n"], '', $downloadName);
        $disposition = $inline ? 'inline' : 'attachment';

        return new self($body, $body === '' ? 404 : 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($body),
            'Content-Disposition' => $disposition . '; filename="' . $safe . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function body(): string
    {
        return $this->body;
    }

    public function status(): int
    {
        return $this->status;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Cabeceras de seguridad aplicadas a TODA respuesta:
     * - X-Frame-Options / frame-ancestors: evita que la app se cargue en
     *   iframes de otros sitios (clickjacking).
     * - nosniff: el navegador no adivina tipos de contenido.
     * - CSP: solo recursos del propio origen (sin CDNs ni scripts externos).
     *   'unsafe-inline'/'unsafe-eval' son necesarios para Alpine.js, el
     *   config de Tailwind y los handlers inline de las vistas.
     *
     * @return array<string, string>
     */
    public static function securityHeaders(): array
    {
        return [
            'X-Frame-Options' => 'SAMEORIGIN',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'",
        ];
    }

    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers + self::securityHeaders() as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}
