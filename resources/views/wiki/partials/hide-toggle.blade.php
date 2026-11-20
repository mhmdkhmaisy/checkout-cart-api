{{-- "Hide" / "Show" tab for an NPC or item page (editors only). $type npc|item, $id game id, $hidden bool --}}
@if (auth()->user()?->canEditWiki())
    @if ($hidden)
        <form method="POST" action="{{ route('wiki.manage.hidden.destroy', [$type, $id]) }}" class="wk-ptab-form">
            @csrf
            @method('DELETE')
            <button class="wk-ptab" title="Show this {{ $type === 'npc' ? 'NPC' : 'item' }} on the wiki again"><i class="fas fa-eye" aria-hidden="true"></i> Show</button>
        </form>
    @else
        <form method="POST" action="{{ route('wiki.manage.hidden.store') }}" class="wk-ptab-form"
              onsubmit="return confirm('Hide this {{ $type === 'npc' ? 'NPC' : 'item' }} from the wiki? It leaves lists and search, and readers get a not-found page. You can show it again here or under Editing > Hidden.')">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <input type="hidden" name="ids" value="{{ $id }}">
            <button class="wk-ptab" title="Hide this {{ $type === 'npc' ? 'NPC' : 'item' }} from the wiki"><i class="fas fa-eye-slash" aria-hidden="true"></i> Hide</button>
        </form>
    @endif
@endif
