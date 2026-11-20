@extends('wiki.manage.layout')

@section('manage-title', 'Hidden from the wiki')

@section('manage')
<p class="wk-muted">Hidden NPCs and items don't appear in lists, search, "Dropped by" tables, the main page or random, and their page is not found for readers. Editors can still open it. They stay hidden through every data import. To hide one, use <b>Hide</b> on its page, or paste ids below.</p>

<section class="wk-block">
    <div class="wk-block-head"><h2>Hide ids</h2></div>
    <form method="POST" action="{{ route('wiki.manage.hidden.store') }}" class="wk-form-grid">
        @csrf
        <label class="wk-field"><span>Type</span>
            <select name="type" class="wk-input">
                <option value="item" @selected(old('type') !== 'npc')>Items</option>
                <option value="npc" @selected(old('type') === 'npc')>NPCs</option>
            </select>
        </label>
        <label class="wk-field wk-field-wide"><span>Ids <small>(any separator; "item 123  # note" lines work too)</small></span>
            <textarea name="ids" rows="3" required class="wk-input" placeholder="5238 5239 9392">{{ old('ids') }}</textarea>
        </label>
        <div class="wk-form-actions"><button class="wk-btn wk-btn-sm"><i class="fas fa-eye-slash" aria-hidden="true"></i> Hide</button></div>
    </form>
</section>

<section class="wk-block">
    <div class="wk-block-head"><h2>Hidden</h2><span class="wk-count">{{ $hidden->count() }}</span></div>
    @if ($hidden->isEmpty())
        <p class="wk-empty">Nothing is hidden.</p>
    @else
        <table class="wk-table">
            <thead><tr><th>Type</th><th class="wk-col-item">Name</th><th>Id</th><th>Hidden by</th><th></th></tr></thead>
            <tbody>
                @foreach ($hidden as $h)
                    @php
                        $page = $pages[$h->type . ':' . $h->subject_id] ?? null;
                        $name = $names[$h->type][$h->subject_id] ?? null;
                        $url = $page ? $page->url() : route($h->type === 'npc' ? 'wiki.npc' : 'wiki.item', $h->subject_id);
                    @endphp
                    <tr>
                        <td>{{ $h->type === 'npc' ? 'NPC' : 'Item' }}</td>
                        <td class="wk-col-item"><a href="{{ $url }}">{{ $name ?? ($page?->title ?? '(not in the published data)') }}</a></td>
                        <td>{{ $h->subject_id }}</td>
                        <td class="wk-muted">{{ $h->user?->username ?? '-' }}, {{ $h->created_at?->diffForHumans() }}</td>
                        <td>
                            <form method="POST" action="{{ route('wiki.manage.hidden.destroy', [$h->type, $h->subject_id]) }}">
                                @csrf
                                @method('DELETE')
                                <button class="wk-btn wk-btn-sm wk-btn-ghost"><i class="fas fa-eye" aria-hidden="true"></i> Show</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
