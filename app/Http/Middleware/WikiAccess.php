<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The wiki is private until the Reforged launch (config wiki.public / WIKI_PUBLIC): until then only owners and
 * wiki editors can open it, and everyone else gets a 404, so nobody learns it exists.
 */
class WikiAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('wiki.public')) {
            return $next($request);
        }

        $user = $request->user();
        abort_unless($user instanceof User && $user->canEditWiki(), 404);

        $response = $next($request);

        // Never let LiteSpeed, browsers or search engines keep or list a private wiki page.
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
