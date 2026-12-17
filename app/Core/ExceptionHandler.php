<?php

declare(strict_types=1);

namespace App\Core;

use Psr\Log\LoggerInterface;
use Throwable;

final class ExceptionHandler
{
    public function __construct(
        private readonly Config $config,
        private readonly View $view,
        private readonly LoggerInterface $logger
    ) {
    }

    public function handle(Throwable $e, Request $request): Response
    {
        $requestId = (string) ($request->attribute('request_id') ?? 'req_unknown');
        $debug = (bool) $this->config->get('app.debug', false);

        $this->logger->error($e->getMessage(), [
            'request_id' => $requestId,
            'exception' => $e::class,
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'path' => $request->path(),
            'method' => $request->method(),
        ]);

        $message = $debug
            ? $e->getMessage()
            : 'Đã xảy ra lỗi hệ thống. Vui lòng thử lại sau hoặc cung cấp mã yêu cầu cho quản trị viên.';

        if ($request->expectsJson()) {
            return Response::api(
                success: false,
                message: $message,
                errors: $debug ? ['exception' => $e::class, 'file' => $e->getFile(), 'line' => $e->getLine()] : null,
                status: 500,
                requestId: $requestId
            );
        }

        $html = $this->view->render('errors/error', [
            'status' => 500,
            'title' => 'Lỗi hệ thống',
            'message' => $message,
            'requestId' => $requestId,
            'appName' => (string) $this->config->get('app.name', 'My Space'),
        ]);

        return Response::html($html, 500);
    }
}
