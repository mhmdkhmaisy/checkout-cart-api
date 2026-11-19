<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Owners grant and remove the wiki editor flag. Site accounts are only made here or by hand (no sign-up), so
 * "Add editor" also creates the account when the username is new; editor accounts get rights 0 (no admin).
 */
class WikiEditorController extends Controller
{
    public function index()
    {
        $editors = User::where('wiki_editor', true)->orderBy('username')->get();
        $owners = User::where('rights', 4)->orderBy('username')->get();

        return view('admin.wiki.editors', compact('editors', 'owners'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9 _-]+$/'],
            'password' => ['nullable', 'string', 'min:12', 'max:255'],
        ], [
            'username.regex' => 'Usernames may only use letters, numbers, spaces, - and _.',
        ]);

        $username = trim($validated['username']);
        $user = User::where('username', $username)->first();

        if ($user) {
            if ($user->isOwner()) {
                return back()->with('error', "{$user->username} is an owner and can already edit the wiki.");
            }
            if ($user->wiki_editor) {
                return back()->with('error', "{$user->username} is already a wiki editor.");
            }
            $user->forceFill(['wiki_editor' => true])->save();
            $message = "{$user->username} is now a wiki editor (existing account; password unchanged).";
        } else {
            if (empty($validated['password'])) {
                return back()->withInput()->with('error', "There is no account called {$username}. Enter a password (12 characters or more) to create one.");
            }
            $user = new User();
            $user->forceFill([
                'username' => $username,
                'password' => Hash::make($validated['password']),
                'rights' => 0,
                'wiki_editor' => true,
            ])->save();
            $message = "Created the account {$username} as a wiki editor. Give them the password privately; they sign in at /login.";
        }

        Log::info('Wiki editor added', ['user' => $user->username, 'by' => $request->user()->username]);

        return back()->with('success', $message);
    }

    public function destroy(Request $request, User $user)
    {
        if (!$user->wiki_editor) {
            return back()->with('error', "{$user->username} is not a wiki editor.");
        }

        $user->forceFill(['wiki_editor' => false])->save();
        Log::info('Wiki editor removed', ['user' => $user->username, 'by' => $request->user()->username]);

        return back()->with('success', "{$user->username} is no longer a wiki editor. Their account still exists but can't open the wiki.");
    }
}
