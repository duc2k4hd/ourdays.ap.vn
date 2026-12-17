<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use Throwable;

/**
 * Lõi điều phối ứng dụng MVC và chuỗi Middleware.
 */
final class Application
{
    /** @var list<string> */
    private array $globalMiddleware = [];

    /** @var array<string, string> */
    private array $middlewareAliases = [];

    public function __construct(
        private readonly Container $container,
        private readonly Router $router
    ) {
    }

    public function container(): Container
    {
        return $this->container;
    }

    public function router(): Router
    {
        return $this->router;
    }

    /**
     * @param list<string> $middleware
     */
    public function setGlobalMiddleware(array $middleware): void
    {
        $this->globalMiddleware = $middleware;
    }

    /**
     * @param array<string, string> $aliases
     */
    public function setMiddlewareAliases(array $aliases): void
    {
        $this->middlewareAliases = $aliases;
    }

    public function handle(Request $request): Response
    {
        try {
            $coreHandler = function (Request $req): Response {
                $matched = $this->router->match($req->method(), $req->path());
                if ($matched === null) {
                    return $this->notFound($req);
                }

                $req->setAttribute('route_params', $matched['params']);
                $routePipeline = $this->buildPipeline(
                    $matched['middleware'],
                    fn (Request $r): Response => $this->invokeHandler($matched['handler'], $r, $matched['params'])
                );

                return $routePipeline($req);
            };

            $pipeline = $this->buildPipeline($this->globalMiddleware, $coreHandler);
            return $pipeline($request);
        } catch (Throwable $e) {
            /** @var ExceptionHandler $handler */
            $handler = $this->container->get(ExceptionHandler::class);
            return $handler->handle($e, $request);
        }
    }

    /**
     * @param list<string> $middlewareList
     * @param Closure(Request): Response $destination
     * @return Closure(Request): Response
     */
    private function buildPipeline(array $middlewareList, Closure $destination): Closure
    {
        $pipeline = $destination;
        foreach (array_reverse($middlewareList) as $entry) {
            $pipeline = function (Request $request) use ($entry, $pipeline): Response {
                [$alias, $arg] = array_pad(explode(':', $entry, 2), 2, null);
                $class = $this->middlewareAliases[$alias] ?? $alias;
                $middleware = $this->container->get($class);
                return $middleware->handle($request, $pipeline, $arg);
            };
        }
        return $pipeline;
    }

    /**
     * @param array<string, string> $params
     */
    private function invokeHandler(mixed $handler, Request $request, array $params): Response
    {
        if (is_callable($handler)) {
            return $handler($request, $params);
        }

        if (is_array($handler) && count($handler) === 2 && is_string($handler[0]) && is_string($handler[1])) {
            $controller = $this->container->get($handler[0]);
            $method = $handler[1];
            return $controller->$method($request, $params);
        }

        throw new \RuntimeException('Route handler không hợp lệ.');
    }

    private function notFound(Request $request): Response
    {
        $requestId = (string) ($request->attribute('request_id') ?? '');
        if ($request->expectsJson()) {
            return Response::api(false, 'Không tìm thấy tài nguyên yêu cầu.', status: 404, requestId: $requestId);
        }

        /** @var View $view */
        $view = $this->container->get(View::class);
        /** @var Config $config */
        $config = $this->container->get(Config::class);

        $html = $view->render('errors/error', [
            'status' => 404,
            'title' => 'Không tìm thấy trang',
            'message' => 'Đường dẫn bạn truy cập không tồn tại hoặc đã bị thay đổi.',
            'requestId' => $requestId,
            'appName' => (string) $config->get('app.name', 'My Space'),
        ]);

        return Response::html($html, 404);
    }
}
