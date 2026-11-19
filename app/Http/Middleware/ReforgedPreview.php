<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Owner-only preview of the Aragon Reforged redesign.
 *
 * When the logged-in user is an owner and has `reforged_preview` on, views are looked up in
 * resources/views/reforged first, so a Reforged template with the same name (e.g. reforged/home.blade.php,
 * reforged/layouts/public.blade.php, reforged/admin/layout.blade.php) replaces the current one; anything
 * not redesigned yet falls back to the current design. Everyone else always gets the current site.
 *
 * Add ?classic=1 to any URL to see the current design for that request (escape hatch if a Reforged
 * layout breaks).
 */
class ReforgedPreview
{
    public const ATTRIBUTE = 'reforged';

    public function handle(Request $request, Closure $next): Response
    {
        $active = self::shouldPreview($request);

        $request->attributes->set(self::ATTRIBUTE, $active);
        View::share('reforged', $active);

        if ($active) {
            $finder = View::getFinder();
            $finder->prependLocation(resource_path('views/reforged'));
            $finder->flush();
        }

        $response = $next($request);

        if ($active) {
            // Never let LiteSpeed, the CDN, browsers or search engines keep or show a preview page.
            $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }

    public static function shouldPreview(Request $request): bool
    {
        if ($request->boolean('classic')) {
            return false;
        }

        $user = $request->user();

        // Re-checked on every request: the flag alone never grants the preview.
        return $user instanceof User && $user->isOwner() && $user->reforged_preview;
    }

    public static function isActive(?Request $request = null): bool
    {
        return (bool) ($request ?? request())->attributes->get(self::ATTRIBUTE, false);
    }
}
