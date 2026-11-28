@extends('admin.layout')

@section('title', 'Sales - Admin')

@section('content')
@php
    $statusStyle = [
        'live' => ['bg-green-600 text-green-100', 'fa-bolt', 'Live'],
        'scheduled' => ['bg-blue-600 text-blue-100', 'fa-clock', 'Scheduled'],
        'ended' => ['bg-zinc-700 text-zinc-300', 'fa-flag-checkered', 'Ended'],
        'off' => ['bg-yellow-700 text-yellow-100', 'fa-power-off', 'Off'],
    ];
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <h2 class="text-3xl font-bold text-dragon-red dragon-text-glow">Sales</h2>
            <p class="text-dragon-silver-dark mt-1 text-sm">Themed discounts on the whole store, a category or single products. Prices change on their own at the start and end times ({{ config('app.timezone') }}).</p>
        </div>
        <a href="{{ route('admin.sales.create') }}" class="px-4 py-2 bg-dragon-red text-dragon-silver rounded-lg hover:bg-dragon-red-bright transition-colors">
            <i class="fas fa-plus mr-2"></i>New sale
        </a>
    </div>

    <div class="glass-effect rounded-xl border border-dragon-border overflow-x-auto">
        <table class="w-full text-left border-collapse">
            <thead>
                <tr class="bg-dragon-surface border-b border-dragon-border text-dragon-silver-dark uppercase text-xs">
                    <th class="px-5 py-4">Sale</th>
                    <th class="px-5 py-4">Dates</th>
                    <th class="px-5 py-4">Status</th>
                    <th class="px-5 py-4">Rules</th>
                    <th class="px-5 py-4">Paid orders</th>
                    <th class="px-5 py-4 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sales as $sale)
                    @php
                        $theme = \App\Support\StoreThemes::forSale($sale);
                        [$cls, $icon, $label] = $statusStyle[$sale->status];
                        $stat = $stats[$sale->id] ?? null;
                    @endphp
                    <tr class="border-b border-dragon-border hover:bg-dragon-border/20 transition-colors align-top">
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-3">
                                <span class="w-9 h-9 rounded-full flex items-center justify-center shrink-0" style="background: {{ $theme['accent'] }}; color: {{ $theme['ink'] }};">
                                    <i class="fas {{ $theme['icon'] }}"></i>
                                </span>
                                <div>
                                    <a href="{{ route('admin.sales.edit', $sale) }}" class="font-semibold text-dragon-silver hover:text-dragon-red">{{ $sale->name }}</a>
                                    <div class="text-xs text-dragon-silver-dark">{{ \App\Support\StoreThemes::get($sale->theme)['label'] }} theme @if ($sale->priority) · priority {{ $sale->priority }} @endif</div>
                                    @if (!empty($overlaps[$sale->id]) && $sale->is_active && $sale->status !== 'ended')
                                        <div class="text-xs text-yellow-400 mt-1"><i class="fas fa-triangle-exclamation mr-1"></i>Overlaps {{ implode(', ', $overlaps[$sale->id]) }}</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="px-5 py-4 text-sm text-dragon-silver whitespace-nowrap">
                            {{ $sale->starts_at->format('M j, Y H:i') }}<br>
                            <span class="text-dragon-silver-dark">to</span> {{ $sale->ends_at->format('M j, Y H:i') }}
                            <div class="text-xs text-dragon-silver-dark mt-1">
                                @if ($sale->status === 'live') ends {{ $sale->ends_at->diffForHumans() }}
                                @elseif ($sale->status === 'scheduled') starts {{ $sale->starts_at->diffForHumans() }}
                                @endif
                            </div>
                        </td>
                        <td class="px-5 py-4">
                            <span class="px-2 py-1 rounded text-xs uppercase font-bold {{ $cls }}"><i class="fas {{ $icon }} mr-1"></i>{{ $label }}</span>
                        </td>
                        <td class="px-5 py-4 text-dragon-silver">{{ $sale->rules_count }}</td>
                        <td class="px-5 py-4 text-sm text-dragon-silver whitespace-nowrap">
                            @if ($stat)
                                {{ $stat->orders }} · ${{ number_format($stat->revenue, 2) }}
                                <div class="text-xs text-dragon-silver-dark">${{ number_format($stat->discount, 2) }} given off</div>
                            @else
                                <span class="text-dragon-silver-dark">None</span>
                            @endif
                        </td>
                        <td class="px-5 py-4 text-right whitespace-nowrap space-x-3 text-sm">
                            <a href="{{ route('admin.sales.edit', $sale) }}" class="text-blue-400 hover:text-blue-300">Edit</a>
                            <a href="{{ route('store.index', ['sale_preview' => $sale->id]) }}" target="_blank" rel="noopener" class="text-dragon-silver hover:text-white">Preview</a>
                            <form action="{{ route('admin.sales.duplicate', $sale) }}" method="POST" class="inline">
                                @csrf
                                <button type="submit" class="text-dragon-silver hover:text-white">Duplicate</button>
                            </form>
                            @if (in_array($sale->status, ['live', 'scheduled']))
                                <form action="{{ route('admin.sales.end', $sale) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="text-yellow-400 hover:text-yellow-300"
                                            onclick="return confirm('{{ $sale->status === 'live' ? 'End this sale now? Prices go back to full price at once.' : 'Switch this sale off?' }}')">
                                        {{ $sale->status === 'live' ? 'End now' : 'Switch off' }}
                                    </button>
                                </form>
                            @endif
                            <form action="{{ route('admin.sales.destroy', $sale) }}" method="POST" class="inline">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="text-red-400 hover:text-red-300" onclick="return confirm('Delete this sale? Orders keep a record of it.')">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-6 py-12 text-center text-dragon-silver-dark">
                            <i class="fas fa-percent text-4xl mb-3 block text-dragon-border"></i>
                            No sales yet. Create one for Black Friday, Christmas or any other time.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
