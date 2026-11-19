@extends('wiki.manage.layout')

{{-- Review queue (plan section 5): pages that need an editor's look after data imports or edits.
     $import, $queue (gone, wanted, renamed, drafts) from WikiUpkeep::queue --}}

@section('manage-title', 'Review')

@section('manage')
@php
    $total = count($queue['gone']) + count($queue['wanted']) + count($queue['renamed']);
@endphp

@if (!$import)
    <div class="wk-flash wk-flash-info">No game data is published yet, so pages can't be checked against it. Red links and drafts are still listed.</div>
@endif

@if ($total === 0)
    <div class="wk-block"><p class="wk-empty"><i class="fas fa-check" aria-hidden="true"></i> Nothing to review: every page's ids are in the game data and every link has a page.</p></div>
@endif

@if ($queue['gone'])
    <section class="wk-block" aria-label="No longer in the game">
        <div class="wk-block-head"><h2>No longer in the game</h2><span class="wk-count">{{ count($queue['gone']) }}</span></div>
        <p class="wk-hint">These pages use NPC or item ids that the published import doesn't have (removed from the game, or hidden from the wiki). Readers see "no longer in the game" there.</p>
        <div class="wk-tablewrap">
            <table class="wk-table wk-table-text">
                <thead><tr><th>Page</th><th>Missing</th><th></th></tr></thead>
                <tbody>
                    @foreach ($queue['gone'] as $row)
                        <tr>
                            <td><a href="{{ $row['page']->url() }}">{{ $row['page']->title }}</a> @unless ($row['page']->isPublished())<span class="wk-tag wk-tag-draft">Draft</span>@endunless</td>
                            <td>
                                @if ($row['subjectGone'])
                                    <span class="wk-tag wk-tag-rare">Page subject: {{ $row['page']->type === 'npc' ? 'NPC' : 'Item' }} {{ $row['page']->subject_id }}</span>
                                @endif
                                {{ implode(', ', $row['ids']) }}
                            </td>
                            <td class="wk-actions"><a href="{{ route('wiki.manage.pages.edit', $row['page']) }}">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if ($queue['wanted'])
    <section class="wk-block" aria-label="Wanted pages">
        <div class="wk-block-head"><h2>Wanted pages (red links)</h2><span class="wk-count">{{ count($queue['wanted']) }}</span></div>
        <p class="wk-hint">Pages link to these titles, but no page has them yet. Create the page, or fix the link.</p>
        <div class="wk-tablewrap">
            <table class="wk-table wk-table-text">
                <thead><tr><th>Title</th><th>Linked from</th><th></th></tr></thead>
                <tbody>
                    @foreach ($queue['wanted'] as $row)
                        <tr>
                            <td><span class="wk-link-missing">{{ $row['title'] }}</span></td>
                            <td>
                                @foreach ($row['pages'] as $p)
                                    <a href="{{ $p->url() }}">{{ $p->title }}</a>@unless ($loop->last), @endunless
                                @endforeach
                            </td>
                            <td class="wk-actions"><a href="{{ route('wiki.manage.pages.create', ['title' => $row['title']]) }}">Create</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

@if ($queue['renamed'])
    <section class="wk-block" aria-label="Renamed in the game">
        <div class="wk-block-head"><h2>Renamed in the game</h2><span class="wk-count">{{ count($queue['renamed']) }}</span></div>
        <p class="wk-hint">These pages have their own title, and the game now calls their NPC or item something else. Pages whose title follows the game data are renamed automatically when an import is published.</p>
        <div class="wk-tablewrap">
            <table class="wk-table wk-table-text">
                <thead><tr><th>Page title</th><th>Name in the game</th><th></th></tr></thead>
                <tbody>
                    @foreach ($queue['renamed'] as $row)
                        <tr>
                            <td><a href="{{ $row['page']->url() }}">{{ $row['page']->title }}</a></td>
                            <td>{{ $row['name'] }}</td>
                            <td class="wk-actions"><a href="{{ route('wiki.manage.pages.edit', $row['page']) }}">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif

<section class="wk-block" aria-label="Drafts">
    <div class="wk-block-head"><h2>Drafts</h2><span class="wk-count">{{ $queue['drafts']->count() }}</span></div>
    @if ($queue['drafts']->isEmpty())
        <p class="wk-empty">No drafts.</p>
    @else
        <p class="wk-hint">Only owners and wiki editors see drafts. Stubs were created by a data import and have no text yet; publishing one as it is shows the data blocks only.</p>
        <div class="wk-tablewrap">
            <table class="wk-table wk-table-text">
                <thead><tr><th>Page</th><th>Type</th><th>Updated</th><th></th></tr></thead>
                <tbody>
                    @foreach ($queue['drafts']->take(300) as $p)
                        <tr>
                            <td><a href="{{ $p->url() }}">{{ $p->title }}</a> @if (trim((string) $p->content) === '')<span class="wk-tag">Stub</span>@endif</td>
                            <td>{{ ucfirst($p->type) }}</td>
                            <td title="{{ $p->updated_at }}">{{ $p->updated_at?->diffForHumans() }}</td>
                            <td class="wk-actions"><a href="{{ route('wiki.manage.pages.edit', $p) }}">Edit</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($queue['drafts']->count() > 300)
            <p class="wk-hint">and {{ number_format($queue['drafts']->count() - 300) }} more; filter the <a href="{{ route('wiki.manage.index', ['status' => 'draft']) }}">pages list</a> by Draft.</p>
        @endif
    @endif
</section>
@endsection
