<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ReforgedPreviewController extends Controller
{
    /**
     * Turn the Aragon Reforged preview on or off for the current owner account.
     * Sends `enabled` (1/0) to set it explicitly; without it, the current state is flipped.
     */
    public function toggle(Request $request): RedirectResponse
    {
        $user = $request->user();
        $enabled = $request->has('enabled') ? $request->boolean('enabled') : ! $user->reforged_preview;

        $user->forceFill(['reforged_preview' => $enabled])->save();

        return back()->with('info', $enabled
            ? 'Aragon Reforged preview is on. Only you can see it.'
            : 'Aragon Reforged preview is off.');
    }
}
