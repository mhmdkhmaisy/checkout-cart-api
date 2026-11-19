@extends('wiki.manage.layout')

@section('manage-title', 'Pages')

@section('manage')
<form class="wk-filters" method="GET" action="{{ route('wiki.manage.index') }}">
    <input type="search" name="q" value="{{ $q }}" placeholder="Find a page by title" class="wk-input" aria-label="Find a page">
    <select name="status" class="wk-input" aria-label="Status">
        <option value="">Any status</option>
        <option value="published" @selected($status === 'published')>Published ({{ $counts['published'] ?? 0 }})</option>
        <option value="draft" @selected($status === 'draft')>Draft ({{ $counts['draft'] ?? 0 }})</option>
    </select>
    <select name="type" class="wk-input" aria-label="Type">
        <option value="">Any type</option>
        <option value="article" @selected($type === 'article')>Articles</option>
        <option value="npc" @selected($type === 'npc')>NPC pages</option>
        <option value="item" @selected($type === 'item')>Item pages</option>
    </select>
    <button class="wk-btn wk-btn-sm">Filter</button>
</form>

<div class="wk-block">
    @if ($pages->isEmpty())
        <p class="wk-empty">
            No pages{{ $q !== '' || $status || $type ? ' match' : ' yet' }}.
            Start one with <a href="{{ route('wiki.manage.pages.create') }}">New page</a>, or open any monster or item and use "Write a page".
        </p>
    @else
        <div class="wk-tablewrap">
            <table class="wk-table wk-table-text">
                <thead>
                    <tr><th>Title</th><th>Type</th><th>Category</th><th>Status</th><th>Last edit</th><th></th></tr>
                </thead>
                <tbody>
                    @foreach ($pages as $p)
                        <tr>
                            <td><a href="{{ $p->url() }}">{{ $p->title }}</a><div class="wk-muted">/wiki/{{ $p->slug }}</div></td>
                            <td>{{ ['article' => 'Article', 'npc' => 'NPC ' . $p->subject_id, 'item' => 'Item ' . $p->subject_id][$p->type] }}</td>
                            <td>{{ $p->category?->name ?? '—' }}</td>
                            <td>@if ($p->isPublished()) <span class="wk-tag wk-tag-ok">Published</span> @else <span class="wk-tag wk-tag-draft">Draft</span> @endif</td>
                            <td>{{ $p->updated_at->diffForHumans() }}<div class="wk-muted">{{ $p->editor?->username ?? '—' }}</div></td>
                            <td class="wk-actions">
                                <a href="{{ route('wiki.manage.pages.edit', $p) }}">Edit</a>
                                <a href="{{ route('wiki.manage.pages.history', $p) }}">History</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="wk-pager">{{ $pages->links() }}</div>
    @endif
</div>
@endsection
