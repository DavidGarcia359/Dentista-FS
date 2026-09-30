<?php

declare(strict_types=1);

namespace Dental\Core;

/**
 * Enrutador propio: mapea "METODO /ruta/{param}" a handlers.
 * Unos cuantas decenas de líneas cubren lo que necesita el proyecto.
 */
final class Router
{
    /** @var list<array{method: string, path: string, regex: string, handler: callable, name: ?string}> */
    private array $routes = [];

    public function get(string $path, callable $handler, ?string $name = null): void
    {
        $this->add('GET', $path, $handler, $name);
    }

    public function post(string $path, callable $handler, ?string $name = null): void
    {
        $this->add('POST', $path, $handler, $name);
    }

    public function add(string $method, string $path, callable $handler, ?string $name = null): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => $path,
            'regex' => $this->compile($path),
            'handler' => $handler,
            'name' => $name,
        ];
    }

    /**
     * Resuelve la ruta. Lanza NotFoundException (404) o
     * MethodNotAllowedException (405) si no hay coincidencia.
     *
     * @return array{handler: callable, params: array<string, string>, name: ?string}
     */
    public function dispatch(string $method, string $path): array
    {
        $method = strtoupper($method);
        $allowed = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $path, $matches)) {
                continue;
            }

            if ($route['method'] === $method) {
                $params = [];
                foreach ($matches as $key => $value) {
                    if (is_string($key)) {
                        $params[$key] = $value;
                    }
                }

                return ['handler' => $route['handler'], 'params' => $params, 'name' => $route['name']];
            }

            $allowed[] = $route['method'];
        }

        if ($allowed !== []) {
            throw new MethodNotAllowedException($method, array_unique($allowed));
        }

        throw new NotFoundException('Ruta no encontrada: ' . $path);
    }

    /** Construye la URL de una ruta con nombre, reemplazando sus parámetros. */
    public function url(string $name, array $params = []): string
    {
        foreach ($this->routes as $route) {
            if ($route['name'] !== $name) {
                continue;
            }

            $url = $route['path'];
            foreach ($params as $key => $value) {
                $url = str_replace('{' . $key . '}', rawurlencode((string) $value), $url);
            }

            return $url;
        }

        throw new NotFoundException('Ruta con nombre no encontrada: ' . $name);
    }

    private function compile(string $path): string
    {
        $regex = preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $path);

        return '#^' . $regex . '$#';
    }
}
