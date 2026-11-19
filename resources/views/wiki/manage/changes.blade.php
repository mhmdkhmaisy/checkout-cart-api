@extends('wiki.manage.layout')

@section('manage-title', 'Recent changes')

@section('manage')
<div class="wk-block">
    @if ($revisions->isEmpty())
        <p class="wk-empty">No edits yet.</p>
    @else
        <div class="wk-tablewrap">
            <table class="wk-table wk-table-text">
                <thead><tr><th>When</th><th>Page</th><th>By</th><th>Note</th><th></th></tr></thead>
                <tbody>
                    @foreach ($revisions as $rev)
                        <tr>
                            <td title="{{ $rev->created_at }}">{{ $rev->created_at?->diffForHumans() }}</td>
                            <td>
                                @if ($rev->page && !$rev->page->trashed())
                                    <a href="{{ $rev->page->url() }}">{{ $rev->page->title }}</a>
                                @else
                                    {{ $rev->title }} <span class="wk-tag">Deleted</span>
                                @endif
                            </td>
                            <td>{{ $rev->user?->username ?? '—' }}</td>
                            <td>{{ $rev->note ?? '' }}</td>
                            <td class="wk-actions">
                                @if ($rev->page && !$rev->page->trashed())
                                    <a href="{{ route('wiki.manage.pages.revision', [$rev->page, $rev]) }}">Changes</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="wk-pager">{{ $revisions->links() }}</div>
    @endif
</div>
@endsection
