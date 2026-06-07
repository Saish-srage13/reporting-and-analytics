<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectToLoginIfNotAuthenticated
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->session()->get('log_viewer_authenticated', false)) {
            // For API requests, return JSON response
            if ($request->expectsJson() || $request->is('*/api/*')) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            
            // For web requests, redirect to login
            return redirect()->route('login')->with('message', 'Please login to access the log viewer.');
        }

        return $next($request);
    }
}
