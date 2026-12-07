<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseSessionContext
{
    /**
     * Konfigurasi nama dan path cookie session sebelum StartSession berjalan.
     *
     * Area yang didukung: admin, developer.
     */
    public function handle(Request $request, Closure $next, string $area): Response
    {
        $cookie = config("session.{$area}_cookie");
        $path = config("session.{$area}_path");

        if (! is_string($cookie) || $cookie === '' || ! is_string($path) || $path === '') {
            throw new \RuntimeException("Session context [{$area}] belum dikonfigurasi.");
        }

        config([
            'session.cookie' => $cookie,
            'session.path' => $path,
        ]);

        // Pastikan session store dibangun ulang dengan konfigurasi area ini.
        app('session')->forgetDrivers();

        return $next($request);
    }
}
