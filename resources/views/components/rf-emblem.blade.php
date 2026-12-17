{{-- Reforged emblem (public/assets/reforged/emblems/<name>.svg), decorative. Give a name, or a news post to pick by its subject. --}}
@props(['name' => null, 'update' => null])
<img {{ $attributes->merge(['class' => 'rf-emblem']) }} src="{{ asset('assets/reforged/emblems/' . ($name ?? \App\Support\NewsEmblem::for($update)) . '.svg') }}" alt="" width="64" height="64">
