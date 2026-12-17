<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use Closure;

final class SessionMiddleware
{
    public function __construct(
        private readonly Session $session,
        private readonly View $view
    ) {
    }

    public function handle(Request $request, Closure $next, ?string $arg = null): Response
    {
        $this->session->start($request);
        $this->view->share('csrfToken', $this->session->csrfToken());
        $this->view->share('flashSuccess', $this->session->getFlash('success'));
        $this->view->share('flashError', $this->session->getFlash('error'));

        $response = $next($request);
        return $this->session->save($request, $response);
    }
}
