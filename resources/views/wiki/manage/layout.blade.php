@extends('wiki.layout')

{{-- Wiki editing area (owners and wiki editors), inside the wiki chrome (both designs). Child views set
     manage-title, optional manage-crumb, and manage. --}}

@section('wiki-title', trim($__env->yieldContent('manage-title')) . ' (editing)')
@section('wiki-ns', 'Editing')
@section('wiki-class', 'wk-manage')

@section('wiki-heading')
    @yield('manage-title')
@endsection

@section('wiki-views')
    @include('wiki.partials.tabs', ['tabs' => [
        ['label' => 'Pages', 'url' => route('wiki.manage.index'), 'active' => request()->routeIs('wiki.manage.index')],
        ['label' => 'Recent changes', 'url' => route('wiki.manage.changes'), 'active' => request()->routeIs('wiki.manage.changes')],
        ['label' => 'Review', 'url' => route('wiki.manage.review'), 'active' => request()->routeIs('wiki.manage.review')],
        ['label' => 'Categories', 'url' => route('wiki.manage.categories.index'), 'active' => request()->routeIs('wiki.manage.categories.*')],
        ['label' => 'Hidden', 'url' => route('wiki.manage.hidden.index'), 'active' => request()->routeIs('wiki.manage.hidden.*')],
        ['label' => 'New page', 'icon' => 'plus', 'url' => route('wiki.manage.pages.create'), 'active' => request()->routeIs('wiki.manage.pages.create')],
    ]])
@endsection

@section('wiki-body')
    @hasSection('manage-crumb')
        <div class="wk-subnav"><a href="{{ route('wiki.manage.index') }}">All pages</a> &rsaquo; @yield('manage-crumb')</div>
    @endif

    {{-- session flashes (success, error, info) are shown by both public layouts --}}
    @if ($errors->any())
        <div class="wk-flash wk-flash-error">
            @foreach ($errors->all() as $error) <div>{{ $error }}</div> @endforeach
        </div>
    @endif

    @yield('manage')
@endsection
