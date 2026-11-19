<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For pages that only exist in Aragon Reforged: a 404 for everyone except owners with the preview on.
 */
class ReforgedOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(ReforgedPreview::isActive($request), 404);

        return $next($request);
    }
}
