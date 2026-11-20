@extends('admin.layout')

@section('title', 'Wiki Import #' . $import->id . ' - Admin')

@php
    $kinds = ['npcs' => 'NPCs', 'dropTables' => 'Drop tables', 'items' => 'Items', 'lootTables' => 'Loot tables'];
    $fmt = function ($v) {
        if ($v === null) return '—';
        if (is_bool($v)) return $v ? 'yes' : 'no';
        if (is_int($v)) return number_format($v);
        return (string) $v;
    };
@endphp

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap justify-between items-start gap-4">
        <div>
            <a href="{{ route('admin.wiki.imports.index') }}" class="text-sm text-dragon-silver-dark hover:text-dragon-silver">&larr; Wiki Data</a>
            <h2 class="text-3xl font-bold text-dragon-red dragon-text-glow">Import #{{ $import->id }}
                <span class="text-base align-middle px-2 py-1 rounded border border-dragon-border text-dragon-silver uppercase">{{ $import->status }}</span>
            </h2>
            <p class="text-dragon-silver-dark mt-1">
                {{ $import->source_branch }} @ <code class="text-dragon-silver">{{ $import->source_commit }}</code>,
                generated {{ $import->generated_at?->format('M j, Y H:i') }} UTC, uploaded via {{ $import->uploaded_via }}
                {{ $import->created_at->diffForHumans() }}.
                {{ number_format($import->counts['npcs'] ?? 0) }} NPCs, {{ number_format($import->counts['dropTables'] ?? 0) }} drop tables,
                {{ number_format($import->counts['items'] ?? 0) }} items.
            </p>
        </div>

        <div class="flex gap-2">
            @if(!$isPublished)
                <form method="POST" action="{{ route('admin.wiki.imports.publish', $import) }}"
                      onsubmit="return confirm('{{ $import->status === 'superseded' ? 'Roll back to' : 'Publish' }} import #{{ $import->id }}? The wiki shows it straight away.')">
                    @csrf
                    @php $stubCount = count($stubs['npc'] ?? []) + count($stubs['item'] ?? []); @endphp
                    @if($stubCount > 0)
                        <label class="flex items-center gap-2 text-sm text-dragon-silver mb-2" title="Draft pages with no text, listed under Wiki editing; they show the data blocks only">
                            <input type="checkbox" name="stubs" value="1" class="rounded">
                            Create draft stub pages for {{ number_format(count($stubs['npc'])) }} new {{ Str::plural('NPC', count($stubs['npc'])) }} and {{ number_format(count($stubs['item'])) }} new {{ Str::plural('item', count($stubs['item'])) }}
                        </label>
                    @endif
                    <button class="px-4 py-2 bg-dragon-red text-dragon-silver rounded-lg hover:bg-dragon-red-bright">
                        {{ $import->status === 'superseded' ? 'Roll back to this import' : 'Publish' }}
                    </button>
                </form>
            @endif
            @if($import->status === 'draft')
                <form method="POST" action="{{ route('admin.wiki.imports.destroy', $import) }}"
                      onsubmit="return confirm('Discard draft #{{ $import->id }}? Its data is deleted.')">
                    @csrf
                    @method('DELETE')
                    <button class="px-4 py-2 border border-dragon-border text-dragon-silver rounded-lg hover:bg-dragon-border/30">Discard</button>
                </form>
            @endif
        </div>
    </div>

    @if($isPublished)
        <div class="glass-effect rounded-xl border border-dragon-border p-5 text-dragon-silver">
            This is the published import: the wiki shows this data. Open a newer draft to see what publishing it would change.
        </div>
    @else
        <div class="glass-effect rounded-xl border border-dragon-border p-5">
            <div class="text-dragon-silver mb-3">
                What {{ $import->status === 'superseded' ? 'rolling back to' : 'publishing' }} this import changes
                {{ $published ? 'compared with the published import #' . $published->id : '(nothing is published yet, so everything is new)' }}:
            </div>
            <div class="grid md:grid-cols-3 gap-4">
                @foreach($kinds as $key => $label)
                    @php $c = $summary[$key]; @endphp
                    <div class="rounded-lg border border-dragon-border p-4">
                        <div class="text-xs uppercase text-dragon-silver-dark">{{ $label }}</div>
                        <div class="text-lg">
                            <span class="text-green-400">+{{ number_format($c['added']) }}</span> added,
                            <span class="text-amber-300">{{ number_format($c['changed']) }}</span> changed,
                            <span class="text-red-400">{{ number_format($c['removed']) }}</span> removed
                        </div>
                    </div>
                @endforeach
            </div>
            @if(array_sum(array_map(fn ($c) => $c['added'] + $c['changed'] + $c['removed'], $summary)) === 0)
                <p class="text-dragon-silver-dark mt-3">No differences in the data (only the source commit or time differs).</p>
            @endif
        </div>

        @if($affected->isNotEmpty())
            <div class="glass-effect rounded-xl border border-amber-500/40 p-5">
                <div class="text-amber-300 font-semibold mb-1">
                    <i class="fas fa-triangle-exclamation mr-1"></i>
                    {{ $affected->count() }} {{ $affected->count() === 1 ? 'page uses' : 'pages use' }} ids this import removes
                </div>
                <p class="text-dragon-silver-dark text-xs mb-2">After publishing they show "no longer in the game" where those ids are used, and they are listed in the wiki's review queue. Nothing is deleted.</p>
                <ul class="text-sm text-dragon-silver space-y-1">
                    @foreach($affected->take($show) as $row)
                        <li>
                            <a href="{{ $row['page']->url() }}" class="text-dragon-red hover:underline" target="_blank" rel="noopener">{{ $row['page']->title }}</a>
                            <span class="text-dragon-silver-dark">{{ implode(', ', $row['ids']) }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @foreach($kinds as $key => $label)
            @php $part = $changes[$key] ?? ['added' => [], 'changed' => [], 'removed' => []]; @endphp
            @if($part['added'] || $part['changed'] || $part['removed'])
                <div class="glass-effect rounded-xl border border-dragon-border">
                    <div class="px-5 py-3 border-b border-dragon-border text-dragon-silver font-semibold">{{ $label }}</div>
                    <div class="p-5 space-y-5 text-sm">
                        @foreach(['removed' => ['Removed', 'text-red-400'], 'added' => ['Added', 'text-green-400']] as $which => [$title, $color])
                            @if($part[$which])
                                <div>
                                    <div class="{{ $color }} font-semibold mb-1">{{ $title }} ({{ number_format(count($part[$which])) }})</div>
                                    @if($which === 'removed')
                                        <p class="text-dragon-silver-dark text-xs mb-1">Pages or blocks that still use these will show "no longer in the game".</p>
                                    @endif
                                    <div class="flex flex-wrap gap-x-4 gap-y-1 text-dragon-silver">
                                        @foreach(array_slice($part[$which], 0, $show, true) as $id => $name)
                                            <span>@if($key !== 'dropTables')<span class="text-dragon-silver-dark">{{ $id }}</span> @endif{{ $name }}</span>
                                        @endforeach
                                        @if(count($part[$which]) > $show)
                                            <span class="text-dragon-silver-dark">and {{ number_format(count($part[$which]) - $show) }} more</span>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        @endforeach

                        @if($part['changed'])
                            <div>
                                <div class="text-amber-300 font-semibold mb-1">Changed ({{ number_format(count($part['changed'])) }})</div>
                                <table class="w-full border-collapse">
                                    <thead>
                                        <tr class="text-left text-xs uppercase text-dragon-silver-dark border-b border-dragon-border">
                                            <th class="py-2 pr-4">{{ $key === 'dropTables' ? 'Table' : 'Id / name' }}</th>
                                            <th class="py-2 pr-4">Field</th>
                                            <th class="py-2 pr-4">Before</th>
                                            <th class="py-2">After</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach(array_slice($part['changed'], 0, $show, true) as $id => $row)
                                            @foreach($row['fields'] as $i => [$field, $before, $after])
                                                <tr class="border-b border-dragon-border/50 align-top">
                                                    <td class="py-1 pr-4 text-dragon-silver">
                                                        @if($i === 0)
                                                            @if($key !== 'dropTables')<span class="text-dragon-silver-dark">{{ $id }}</span> @endif{{ $row['name'] }}
                                                        @endif
                                                    </td>
                                                    <td class="py-1 pr-4 text-dragon-silver-dark">{{ $field }}</td>
                                                    <td class="py-1 pr-4 text-red-300">{{ $fmt($before) }}</td>
                                                    <td class="py-1 text-green-300">{{ $fmt($after) }}</td>
                                                </tr>
                                            @endforeach
                                        @endforeach
                                    </tbody>
                                </table>
                                @if(count($part['changed']) > $show)
                                    <p class="text-dragon-silver-dark mt-2">and {{ number_format(count($part['changed']) - $show) }} more changed.</p>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        @endforeach
    @endif
</div>
@endsection
