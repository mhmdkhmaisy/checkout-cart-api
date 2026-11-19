@extends('layouts.public')

{{-- Wiki editing area (owners and wiki editors). One set of views for both designs: layouts.public resolves to the
     Reforged layout for owners previewing it, and wk-reforged switches the Reforged styling on. --}}

@section('title', trim($__env->yieldContent('manage-title')) . ' - Wiki editing')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/wiki/wiki.css') }}?v={{ @filemtime(public_path('assets/wiki/wiki.css')) }}">
    @if ($reforged ?? false)
        <link rel="stylesheet" href="{{ asset('assets/reforged/reforged-wiki.css') }}?v={{ @filemtime(public_path('assets/reforged/reforged-wiki.css')) }}">
    @endif
@endpush

@section('content')
<div class="wk-page wk-manage {{ ($reforged ?? false) ? 'wk-reforged' : '' }}">
    <header class="wk-head">
        <nav class="wk-crumbs" aria-label="Breadcrumb">
            <a href="{{ route('wiki.index') }}"><i class="fas fa-book-open" aria-hidden="true"></i> Wiki</a>
            <span aria-hidden="true">&rsaquo;</span>
            <a href="{{ route('wiki.manage.index') }}">Editing</a>
            @hasSection('manage-crumb')
                <span aria-hidden="true">&rsaquo;</span> <span>@yield('manage-crumb')</span>
            @endif
        </nav>
        <h1>@yield('manage-title')</h1>
    </header>

    <nav class="wk-tabs" aria-label="Wiki editing">
        <a href="{{ route('wiki.manage.index') }}" class="{{ request()->routeIs('wiki.manage.index') ? 'is-active' : '' }}"><i class="fas fa-file-lines" aria-hidden="true"></i> Pages</a>
        <a href="{{ route('wiki.manage.changes') }}" class="{{ request()->routeIs('wiki.manage.changes') ? 'is-active' : '' }}"><i class="fas fa-clock-rotate-left" aria-hidden="true"></i> Recent changes</a>
        <a href="{{ route('wiki.manage.review') }}" class="{{ request()->routeIs('wiki.manage.review') ? 'is-active' : '' }}"><i class="fas fa-list-check" aria-hidden="true"></i> Review</a>
        <a href="{{ route('wiki.manage.categories.index') }}" class="{{ request()->routeIs('wiki.manage.categories.*') ? 'is-active' : '' }}"><i class="fas fa-folder" aria-hidden="true"></i> Categories</a>
        <a href="{{ route('wiki.manage.pages.create') }}" class="wk-tabs-cta"><i class="fas fa-plus" aria-hidden="true"></i> New page</a>
    </nav>

    {{-- session flashes (success, error, info) are shown by both public layouts --}}
    @if ($errors->any())
        <div class="wk-flash wk-flash-error">
            @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
        </div>
    @endif

    @yield('manage')
</div>
@endsection
