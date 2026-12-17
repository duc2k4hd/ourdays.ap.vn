<?php

declare(strict_types=1);

namespace App\Core;

use Closure;

/**
 * Bộ định tuyến ưu tiên khớp route tĩnh O(1) trước khi xét route có tham số.
 */
final class Router
{
    /** @var array<string, array<string, array{handler: mixed, middleware: list<string>}>> */
    private array $staticRoutes = [];

    /** @var array<string, list<array{pattern: string, regex: string, params: list<string>, handler: mixed, middleware: list<string>}>> */
    private array $dynamicRoutes = [];

    /** @var array<string, string> Map named route => path pattern */
    private array $namedRoutes = [];

    /** @var list<array{method: string, path: string, name: ?string, middleware: list<string>}> */
    private array $inventory = [];

    /** @var list<string> */
    private array $groupMiddleware = [];

    private string $groupPrefix = '';

    /**
     * @param list<string> $middleware
     */
    public function group(string $prefix, array $middleware, Closure $callback): void
    {
        $prevPrefix = $this->groupPrefix;
        $prevMiddleware = $this->groupMiddleware;

        $this->groupPrefix = rtrim($prevPrefix . '/' . trim($prefix, '/'), '/');
        $this->groupMiddleware = array_values(array_merge($prevMiddleware, $middleware));

        $callback($this);

        $this->groupPrefix = $prevPrefix;
        $this->groupMiddleware = $prevMiddleware;
    }

    /**
     * @param list<string> $middleware
     */
    public function get(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add('GET', $path, $handler, $middleware, $name);
    }

    /**
     * @param list<string> $middleware
     */
    public function post(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add('POST', $path, $handler, $middleware, $name);
    }

    /**
     * @param list<string> $middleware
     */
    public function patch(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add('PATCH', $path, $handler, $middleware, $name);
    }

    /**
     * @param list<string> $middleware
     */
    public function delete(string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $this->add('DELETE', $path, $handler, $middleware, $name);
    }

    /**
     * @param list<string> $middleware
     */
    public function add(string $method, string $path, mixed $handler, array $middleware = [], ?string $name = null): void
    {
        $method = strtoupper($method);
        $fullPath = $this->normalizePath($this->groupPrefix . '/' . ltrim($path, '/'));
        $allMiddleware = array_values(array_merge($this->groupMiddleware, $middleware));

        if ($name !== null && $name !== '') {
            $this->namedRoutes[$name] = $fullPath;
        }
        $this->inventory[] = [
            'method' => $method,
            'path' => $fullPath,
            'name' => $name,
            'middleware' => $allMiddleware,
        ];

        if (!str_contains($fullPath, '{')) {
            $this->staticRoutes[$method][$fullPath] = [
                'handler' => $handler,
                'middleware' => $allMiddleware,
            ];
            return;
        }

        $params = [];
        $regex = (string) preg_replace_callback('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', static function (array $m) use (&$params): string {
            $params[] = $m[1];
            return '([^/]+)';
        }, $fullPath);

        $this->dynamicRoutes[$method][] = [
            'pattern' => $fullPath,
            'regex' => '#^' . $regex . '$#',
            'params' => $params,
            'handler' => $handler,
            'middleware' => $allMiddleware,
        ];
    }

    /**
     * @return array{handler: mixed, middleware: list<string>, params: array<string, string>}|null
     */
    public function match(string $method, string $path): ?array
    {
        $method = strtoupper($method);
        $normalized = $this->normalizePath($path);

        if (isset($this->staticRoutes[$method][$normalized])) {
            $route = $this->staticRoutes[$method][$normalized];
            return [
                'handler' => $route['handler'],
                'middleware' => $route['middleware'],
                'params' => [],
            ];
        }

        foreach ($this->dynamicRoutes[$method] ?? [] as $route) {
            if (preg_match($route['regex'], $normalized, $matches) === 1) {
                array_shift($matches);
                $params = [];
                foreach ($route['params'] as $idx => $name) {
                    $params[$name] = urldecode($matches[$idx] ?? '');
                }
                return [
                    'handler' => $route['handler'],
                    'middleware' => $route['middleware'],
                    'params' => $params,
                ];
            }
        }

        return null;
    }

    /**
     * Tạo URL từ named route (không hardcode URL ở View/JS).
     *
     * @param array<string, scalar> $params
     */
    public function url(string $name, array $params = []): string
    {
        if (!isset($this->namedRoutes[$name])) {
            throw new \RuntimeException("Named route không tồn tại: {$name}");
        }
        $path = $this->namedRoutes[$name];
        foreach ($params as $key => $val) {
            $path = str_replace('{' . $key . '}', rawurlencode((string) $val), $path);
        }
        return $path;
    }

    /**
     * Trả về danh sách toàn bộ route đã đăng ký để kiểm toán (Route Inventory).
     *
     * @return list<array{method: string, path: string, name: ?string, middleware: list<string>}>
     */
    public function inventory(): array
    {
        return $this->inventory;
    }

    private function normalizePath(string $path): string
    {
        $clean = '/' . trim($path, '/');
        return $clean === '/' ? '/' : rtrim($clean, '/');
    }
}
