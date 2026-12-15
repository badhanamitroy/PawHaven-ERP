<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsSeller
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isSeller()) {
            abort(Response::HTTP_FORBIDDEN, 'Access denied. Seller privileges required.');
        }

        if ($user->isSuspended()) {
            $reason = $user->suspension_reason ? ' Reason: '.$user->suspension_reason : '';
            abort(Response::HTTP_FORBIDDEN, 'Your Marketplace Seller account is currently suspended.'.$reason);
        }

        return $next($request);
    }
}
