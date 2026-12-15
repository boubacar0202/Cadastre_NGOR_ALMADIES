<?php

namespace App\Http\Middleware;

use App\Support\Acces;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckCapacite
{
    public function handle(Request $request, Closure $next): Response
    {
        $capacite = Acces::capacitePour($request);

        if ($capacite === null || Acces::autorise($request->user(), $capacite)) {
            return $next($request);
        }

        $message = 'Cette page est réservée à une autre fonction.';

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            abort(403, $message);
        }

        return redirect()
            ->route('dashboard')
            ->with('error', $message);
    }
}
