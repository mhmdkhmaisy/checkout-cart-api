@extends('admin.layout')

@section('title', 'Wiki Editors - Admin')

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-dragon-red dragon-text-glow">Wiki Editors</h2>
        <p class="text-dragon-silver-dark mt-1">
            Editors can open the wiki while it is private and (from phase 3) write pages. They get no access to this
            admin panel, the store or the wiki data imports. Owners can always edit.
        </p>
    </div>

    @if($errors->any())
        <div class="p-4 bg-red-600 text-red-100 rounded-lg">{{ $errors->first() }}</div>
    @endif

    <div class="glass-effect rounded-xl border border-dragon-border p-5">
        <h3 class="text-lg font-semibold text-dragon-silver mb-3">Add an editor</h3>
        <form method="POST" action="{{ route('admin.wiki.editors.store') }}" class="grid md:grid-cols-3 gap-3 items-end">
            @csrf
            <label class="block">
                <span class="text-sm text-dragon-silver-dark">Username</span>
                <input name="username" value="{{ old('username') }}" required maxlength="50" autocomplete="off"
                       class="mt-1 w-full px-3 py-2 rounded-lg bg-dragon-surface border border-dragon-border text-dragon-silver">
            </label>
            <label class="block">
                <span class="text-sm text-dragon-silver-dark">Password (only for a new account, 12+ characters)</span>
                <input name="password" type="password" minlength="12" autocomplete="new-password"
                       class="mt-1 w-full px-3 py-2 rounded-lg bg-dragon-surface border border-dragon-border text-dragon-silver">
            </label>
            <button class="px-4 py-2 bg-dragon-red text-dragon-silver rounded-lg hover:bg-dragon-red-bright">Add editor</button>
        </form>
        <p class="text-xs text-dragon-silver-dark mt-2">
            An existing account just gets the editor flag (its password stays). A new username creates a site account
            with no admin rights.
        </p>
    </div>

    <div class="glass-effect rounded-xl border border-dragon-border overflow-hidden">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-dragon-surface border-b border-dragon-border text-dragon-silver-dark uppercase text-xs">
                    <th class="px-4 py-3">Username</th>
                    <th class="px-4 py-3">Role</th>
                    <th class="px-4 py-3">Account created</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach($editors as $editor)
                    <tr class="border-b border-dragon-border bg-dragon-surface/50">
                        <td class="px-4 py-3 text-dragon-silver">{{ $editor->username }}</td>
                        <td class="px-4 py-3 text-dragon-silver-dark">Wiki editor</td>
                        <td class="px-4 py-3 text-dragon-silver-dark">{{ $editor->created_at?->format('M j, Y') }}</td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('admin.wiki.editors.destroy', $editor) }}" class="inline"
                                  onsubmit="return confirm('Remove {{ $editor->username }} as a wiki editor?')">
                                @csrf
                                @method('DELETE')
                                <button class="text-red-400 hover:text-red-300">Remove</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                @foreach($owners as $owner)
                    <tr class="border-b border-dragon-border bg-dragon-surface/30">
                        <td class="px-4 py-3 text-dragon-silver">{{ $owner->username }}</td>
                        <td class="px-4 py-3 text-dragon-silver-dark">Owner</td>
                        <td class="px-4 py-3 text-dragon-silver-dark">{{ $owner->created_at?->format('M j, Y') }}</td>
                        <td class="px-4 py-3 text-right text-dragon-silver-dark">&mdash;</td>
                    </tr>
                @endforeach
                @if($editors->isEmpty())
                    <tr><td colspan="4" class="px-4 py-4 text-center text-dragon-silver-dark">No wiki editors yet; only owners can open the wiki.</td></tr>
                @endif
            </tbody>
        </table>
    </div>
</div>
@endsection
