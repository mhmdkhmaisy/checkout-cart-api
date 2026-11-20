@extends('admin.layout')

@section('title', 'Wiki Data - Admin')

@php
    $statusClass = [
        'draft' => 'bg-amber-500/20 text-amber-300 border-amber-500/40',
        'published' => 'bg-green-600/20 text-green-300 border-green-600/40',
        'superseded' => 'bg-zinc-700/40 text-zinc-300 border-zinc-600',
    ];
@endphp

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-dragon-red dragon-text-glow">Wiki Data</h2>
        <p class="text-dragon-silver-dark mt-1">
            Game data for the wiki (NPCs, drop tables, items), sent by the export script. Each upload is a full snapshot
            stored as a draft; the wiki only shows the published one. Publishing an older import rolls back.
        </p>
    </div>

    <div class="glass-effect rounded-xl border border-dragon-border p-5 grid md:grid-cols-3 gap-4">
        <div>
            <div class="text-xs uppercase text-dragon-silver-dark">Published</div>
            @if($published)
                <div class="text-dragon-silver text-lg font-semibold">#{{ $published->id }} &middot; {{ $published->source_branch }} @ <code>{{ $published->shortCommit() }}</code></div>
                <div class="text-sm text-dragon-silver-dark">
                    {{ number_format($published->counts['npcs'] ?? 0) }} NPCs,
                    {{ number_format($published->counts['dropTables'] ?? 0) }} drop tables,
                    {{ number_format($published->counts['items'] ?? 0) }} items
                </div>
            @else
                <div class="text-dragon-silver text-lg font-semibold">Nothing published yet</div>
            @endif
        </div>
        <div class="md:col-span-2 text-sm text-dragon-silver-dark">
            <div class="text-xs uppercase mb-1">How data arrives</div>
            <code class="text-dragon-silver">POST {{ url('/api/wiki/import') }}</code> with
            <code class="text-dragon-silver">Authorization: Bearer &lt;WIKI_IMPORT_TOKEN&gt;</code>,
            or on the server: <code class="text-dragon-silver">php artisan wiki:import bundle.json</code>.
            @if(!config('wiki.import_token'))
                <div class="text-amber-300 mt-1">No WIKI_IMPORT_TOKEN is set in .env, so the endpoint refuses every upload.</div>
            @endif
        </div>
    </div>

    <div class="glass-effect rounded-xl border border-dragon-border overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-dragon-surface border-b border-dragon-border text-dragon-silver-dark uppercase text-xs">
                    <th class="px-4 py-3">#</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Source</th>
                    <th class="px-4 py-3">Generated</th>
                    <th class="px-4 py-3">Contents</th>
                    <th class="px-4 py-3">Changes at upload</th>
                    <th class="px-4 py-3">Published</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($imports as $import)
                    <tr class="border-b border-dragon-border bg-dragon-surface/50 hover:bg-dragon-border/20">
                        <td class="px-4 py-3 text-dragon-silver">{{ $import->id }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded border text-xs uppercase font-bold {{ $statusClass[$import->status] ?? '' }}">{{ $import->status }}</span>
                        </td>
                        <td class="px-4 py-3 text-dragon-silver">
                            {{ $import->source_branch }} @ <code>{{ $import->shortCommit() }}</code>
                            <div class="text-xs text-dragon-silver-dark">via {{ $import->uploaded_via }}, {{ number_format($import->body_bytes / 1024) }} KB</div>
                        </td>
                        <td class="px-4 py-3 text-dragon-silver-dark" title="{{ $import->generated_at?->toIso8601String() }}">
                            {{ $import->generated_at?->format('M j, Y H:i') }} UTC
                            <div class="text-xs">uploaded {{ $import->created_at->diffForHumans() }}</div>
                        </td>
                        <td class="px-4 py-3 text-dragon-silver-dark">
                            {{ number_format($import->counts['npcs'] ?? 0) }} NPCs<br>
                            {{ number_format($import->counts['dropTables'] ?? 0) }} tables<br>
                            {{ number_format($import->counts['items'] ?? 0) }} items
                        </td>
                        <td class="px-4 py-3 text-dragon-silver-dark">
                            @if($import->changes)
                                @foreach(['npcs' => 'NPCs', 'dropTables' => 'Tables', 'items' => 'Items', 'lootTables' => 'Loot'] as $key => $label)
                                    @php $c = $import->changes[$key] ?? ['added' => 0, 'changed' => 0, 'removed' => 0]; @endphp
                                    <div>{{ $label }}:
                                        <span class="text-green-400">+{{ $c['added'] }}</span>
                                        <span class="text-amber-300">~{{ $c['changed'] }}</span>
                                        <span class="text-red-400">-{{ $c['removed'] }}</span>
                                    </div>
                                @endforeach
                                <div class="text-xs">vs {{ $import->compared_to_import_id ? '#' . $import->compared_to_import_id : 'nothing (first import)' }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-dragon-silver-dark">
                            @if($import->published_at)
                                {{ $import->published_at->format('M j, Y H:i') }}
                                <div class="text-xs">by {{ $import->publisher?->username ?? 'command line' }}</div>
                            @else
                                &mdash;
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.wiki.imports.show', $import) }}" class="text-blue-400 hover:text-blue-300">
                                {{ $import->status === 'published' ? 'View' : 'Review' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-10 text-center text-dragon-silver-dark">
                            No imports yet. Run the export script, or <code>php artisan wiki:import</code> with a bundle file.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $imports->links() }}
</div>
@endsection
