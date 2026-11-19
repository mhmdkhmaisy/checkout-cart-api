@extends('layouts.public')

{{-- /reforged: owner-only overview of the Reforged preview. Lists which templates already have a Reforged version. --}}

@section('title', 'Reforged Preview - Aragon Reforged')

@php
    $base = resource_path('views/reforged');
    $templates = collect(\Illuminate\Support\Facades\File::allFiles($base))
        ->map(fn ($file) => str_replace(['\\', '.blade.php'], ['/', ''], $file->getRelativePathname()))
        ->sort()
        ->values();
@endphp

@section('content')
<div class="fade-in-up" style="max-width: 900px; margin: 0 auto;">
    <div class="text-center mb-4">
        <img src="{{ asset('assets/reforged/logo.png') }}" alt="Aragon Reforged" width="184" height="158" style="display:inline-block;">
        <h1 class="mt-2" style="font-size: 2rem;">Reforged Preview</h1>
        <p class="text-muted">Only owners with the preview switched on can see this page. Everyone else gets a 404.</p>
    </div>

    <div class="grid grid-2">
        <div class="glass-card">
            <h3 class="mb-2">Reforged templates</h3>
            <p class="text-muted text-sm mb-2">These replace the current version while the preview is on. Every other page falls back to the current design.</p>
            <ul style="list-style: none;">
                @foreach ($templates as $name)
                    <li style="padding: 0.35rem 0; border-bottom: 1px solid var(--border-color);"><code>reforged/{{ $name }}</code></li>
                @endforeach
            </ul>
        </div>

        <div class="glass-card">
            <h3 class="mb-2">How it works</h3>
            <ul class="text-muted text-sm" style="padding-left: 1.1rem; line-height: 1.9;">
                <li>To redesign a page, create the same file name under <code>resources/views/reforged/</code>.</li>
                <li>New Reforged-only pages go in the <code>reforged</code> route group.</li>
                <li>Add <code>?classic=1</code> to any URL to see the current design.</li>
                <li>Everything here uses live data: store purchases are real.</li>
            </ul>
            <div class="mt-3" style="display:flex; gap:0.75rem; flex-wrap:wrap;">
                <a href="{{ route('home') }}" class="btn btn-primary">Reforged home</a>
                <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary">Admin panel</a>
            </div>
        </div>
    </div>
</div>
@endsection
