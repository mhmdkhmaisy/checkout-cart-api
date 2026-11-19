@extends('wiki.manage.layout')

@section('manage-title', 'History: ' . $page->title)
@section('manage-crumb', $page->title)

@section('manage')
<div class="wk-pagebar">
    <span class="wk-pagebar-note">Every save is kept. Open a version to see what changed, or restore it (that saves it again as the newest version).</span>
    <span class="wk-pagebar-actions">
        <a href="{{ $page->url() }}" class="wk-btn wk-btn-sm wk-btn-ghost">View page</a>
        <a href="{{ route('wiki.manage.pages.edit', $page) }}" class="wk-btn wk-btn-sm"><i class="fas fa-pen" aria-hidden="true"></i> Edit</a>
    </span>
</div>

<div class="wk-block">
    <div class="wk-tablewrap">
        <table class="wk-table wk-table-text">
            <thead><tr><th>Version</th><th>When</th><th>By</th><th>Status</th><th>Note</th><th></th></tr></thead>
            <tbody>
                @foreach ($revisions as $rev)
                    <tr>
                        <td>#{{ $rev->id }} @if ($loop->first && $revisions->onFirstPage()) <span class="wk-tag wk-tag-ok">Current</span> @endif</td>
                        <td title="{{ $rev->created_at }}">{{ $rev->created_at?->diffForHumans() }}</td>
                        <td>{{ $rev->user?->username ?? '—' }}</td>
                        <td>{{ ucfirst($rev->status) }}</td>
                        <td>{{ $rev->note ?? '' }}</td>
                        <td class="wk-actions"><a href="{{ route('wiki.manage.pages.revision', [$page, $rev]) }}">Changes</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="wk-pager">{{ $revisions->links() }}</div>
</div>
@endsection
