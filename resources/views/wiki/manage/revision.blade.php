@extends('wiki.manage.layout')

{{-- One revision: what changed against the one before, and how it looked. --}}

@section('manage-title', 'Version #' . $revision->id . ' of ' . $page->title)
@section('manage-crumb', $page->title)

@section('manage')
<div class="wk-pagebar">
    <span class="wk-pagebar-note">
        Saved {{ $revision->created_at?->diffForHumans() }} by {{ $revision->user?->username ?? 'unknown' }}@if ($revision->note): &ldquo;{{ $revision->note }}&rdquo;@endif.
        @if ($revision->title !== $page->title) Title then: &ldquo;{{ $revision->title }}&rdquo;. @endif
    </span>
    <span class="wk-pagebar-actions">
        <a href="{{ route('wiki.manage.pages.history', $page) }}" class="wk-btn wk-btn-sm wk-btn-ghost">All versions</a>
        @unless ($isLatest)
            <form method="POST" action="{{ route('wiki.manage.pages.restore', [$page, $revision]) }}" onsubmit="return confirm('Restore version #{{ $revision->id }}? It is saved again as the newest version.')">
                @csrf
                <button class="wk-btn wk-btn-sm"><i class="fas fa-rotate-left" aria-hidden="true"></i> Restore this version</button>
            </form>
        @endunless
    </span>
</div>

<section class="wk-block">
    <div class="wk-block-head"><h2>{{ $previous ? 'Changes since #' . $previous->id : 'First version' }}</h2></div>
    @if ($diff === null)
        <p class="wk-empty">This page is too long to compare line by line.</p>
    @elseif (!$diff)
        <p class="wk-empty">The text did not change{{ $previous && ($previous->status !== $revision->status) ? ' (status: ' . $previous->status . ' → ' . $revision->status . ')' : '' }}.</p>
    @else
        <pre class="wk-diff">@foreach ($diff as [$op, $line])<span class="wk-diff-line {{ ['+' => 'is-add', '-' => 'is-del', '…' => 'is-gap', ' ' => ''][$op] }}"><b>{{ $op === '…' ? '⋯' : $op }}</b>{{ $line }}
</span>@endforeach</pre>
    @endif
</section>

<section class="wk-block">
    <div class="wk-block-head"><h2>How it looked</h2></div>
    <div class="wk-prose">{!! $rendered['html'] !!}</div>
</section>
@endsection
