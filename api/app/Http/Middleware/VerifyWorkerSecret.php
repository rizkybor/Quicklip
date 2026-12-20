<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyWorkerSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('quicklip.worker_secret');
        abort_if($secret === '' || ! hash_equals($secret, (string) $request->header('X-Worker-Secret')), 401);

        return $next($request);
    }
}
