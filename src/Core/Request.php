<?php

declare(strict_types=1);

namespace Dental\Core;

/** Representación mínima del request HTTP entrante. */
final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    public function __construct(
        private string $method,
        private string $path,
        private array $query = [],
        private array $body = [],
        private array $headers = [],
    ) {
    }

    public static function fromGlobals(): self
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH);
        $body = $_POST;

        if ($body === []) {
            $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? ''));
            if (str_contains($contentType, 'application/json')) {
                $raw = file_get_contents('php://input');
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $body = $decoded;
                    }
                }
            }
        }

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            is_string($path) && $path !== '' ? $path : '/',
            $_GET,
            $body,
        );
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    /** Lee de POST (o query como respaldo). */
    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $this->query[$key] ?? $default;
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** Lee una cabecera HTTP (p. ej. HX-Request de HTMX o X-Api-Key). */
    public function header(string $key, mixed $default = null): mixed
    {
        foreach ($this->headers as $hk => $hv) {
            if (strcasecmp($hk, $key) === 0) {
                return $hv;
            }
        }

        $k = 'HTTP_' . strtoupper(str_replace('-', '_', $key));
        return $_SERVER[$k] ?? $default;
    }
}
