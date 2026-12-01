<?php
declare(strict_types=1);
namespace Cogran\Core;

final class Router
{
    private array $routes = [];
    public function __construct(private string $basePath = '/cogran/public') {}

    public function get(string $path, callable $handler): void { $this->add('GET', $path, $handler); }
    public function post(string $path, callable $handler): void { $this->add('POST', $path, $handler); }

    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[$method . ' ' . $path] = $handler;
    }

    public function dispatch(): void
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $base = rtrim($this->basePath, '/');
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        } elseif ($path === $base) {
            $path = '/';
        } elseif ($base !== '') {
            $this->error('Rota não encontrada.', 404, $path);
            return;
        }
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $handler = $this->routes[$method . ' ' . $path] ?? null;
        if ($handler === null) {
            $allowed = [];
            foreach (array_keys($this->routes) as $route) {
                [$routeMethod, $routePath] = explode(' ', $route, 2);
                if ($routePath === $path) {
                    $allowed[] = $routeMethod;
                }
            }
            if ($allowed !== []) {
                header('Allow: ' . implode(', ', $allowed));
                $this->error('Método não permitido.', 405, $path);
                return;
            }
            $this->error('Rota não encontrada.', 404, $path);
            return;
        }
        $handler();
    }

    private function error(string $message, int $status, string $path): void
    {
        if ($path === '/api' || str_starts_with($path, '/api/')) {
            Response::json(['sucesso' => false, 'mensagem' => $message], $status);
            return;
        }
        Response::error($message, $status);
    }
}
