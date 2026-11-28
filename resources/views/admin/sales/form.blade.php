@extends('admin.layout')

@section('title', ($sale->exists ? 'Edit sale' : 'New sale') . ' - Admin')

@section('content')
@php
    $input = 'w-full px-3 py-2 bg-dragon-black border border-dragon-border rounded-md text-dragon-silver focus:ring-2 focus:ring-dragon-red focus:border-transparent';
    $label = 'block text-sm font-medium text-dragon-silver mb-1';
    $hint = 'text-xs text-dragon-silver-dark mt-1';
    $dt = fn ($d) => $d ? $d->format('Y-m-d\TH:i') : '';
    $currentTheme = old('theme', $sale->theme ?: 'black_friday');
    $useAccent = old('use_accent', $sale->accent_color ? 1 : 0);
@endphp
<div class="space-y-6">
    <div class="flex flex-wrap justify-between items-center gap-4">
        <div>
            <a href="{{ route('admin.sales.index') }}" class="text-sm text-dragon-silver-dark hover:text-dragon-silver"><i class="fas fa-arrow-left mr-1"></i>All sales</a>
            <h2 class="text-3xl font-bold text-dragon-red dragon-text-glow mt-1">{{ $sale->exists ? $sale->name : 'New sale' }}</h2>
            @if ($sale->exists)
                <p class="text-sm text-dragon-silver-dark mt-1">Status: <b class="text-dragon-silver">{{ ucfirst($sale->status) }}</b></p>
            @endif
        </div>
        @if ($sale->exists)
            <a href="{{ route('store.index', ['sale_preview' => $sale->id]) }}" target="_blank" rel="noopener"
               class="px-4 py-2 border border-dragon-border text-dragon-silver rounded-lg hover:border-dragon-red transition-colors">
                <i class="fas fa-eye mr-2"></i>Preview the store with this sale
            </a>
        @endif
    </div>

    @if ($errors->any())
        <div class="rounded-lg border border-red-500 bg-red-900/30 p-4 text-sm text-red-200">
            <p class="font-semibold mb-1">The sale was not saved:</p>
            <ul class="list-disc ml-5 space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form id="sale-form" method="POST" action="{{ $sale->exists ? route('admin.sales.update', $sale) : route('admin.sales.store') }}" class="grid grid-cols-1 xl:grid-cols-5 gap-6">
        @csrf
        @if ($sale->exists) @method('PUT') @endif

        <div class="xl:col-span-3 space-y-6">
            {{-- Basics --}}
            <div class="glass-effect rounded-xl border border-dragon-border p-6 space-y-4">
                <h3 class="text-lg font-semibold text-dragon-red">Sale</h3>
                <div>
                    <label class="{{ $label }}" for="name">Name <span class="text-red-400">*</span></label>
                    <input id="name" name="name" class="{{ $input }}" maxlength="100" required value="{{ old('name', $sale->name) }}" placeholder="Black Friday 2026">
                    <p class="{{ $hint }}">Players see it above the banner headline.</p>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="starts_at">Starts <span class="text-red-400">*</span></label>
                        <input id="starts_at" type="datetime-local" name="starts_at" class="{{ $input }}" required value="{{ old('starts_at', $dt($sale->starts_at)) }}">
                    </div>
                    <div>
                        <label class="{{ $label }}" for="ends_at">Ends <span class="text-red-400">*</span></label>
                        <input id="ends_at" type="datetime-local" name="ends_at" class="{{ $input }}" required value="{{ old('ends_at', $dt($sale->ends_at)) }}">
                    </div>
                </div>
                <p class="{{ $hint }} -mt-2">Times are server time ({{ $timezone }}, now {{ now()->format('M j H:i') }}). Players see the countdown in their own time.</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 items-start">
                    <label class="flex items-center gap-2 text-sm text-dragon-silver pt-6">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" {{ old('is_active', $sale->is_active) ? 'checked' : '' }} class="w-4 h-4">
                        Switched on
                    </label>
                    <label class="flex items-center gap-2 text-sm text-dragon-silver pt-6">
                        <input type="hidden" name="show_countdown" value="0">
                        <input type="checkbox" name="show_countdown" value="1" {{ old('show_countdown', $sale->show_countdown) ? 'checked' : '' }} class="w-4 h-4">
                        Show countdown
                    </label>
                    <div>
                        <label class="{{ $label }}" for="priority">Priority</label>
                        <input id="priority" type="number" name="priority" min="-100" max="100" class="{{ $input }}" value="{{ old('priority', $sale->priority ?? 0) }}">
                        <p class="{{ $hint }}">When two sales run together, the higher one shows its banner.</p>
                    </div>
                </div>
            </div>

            {{-- Theme --}}
            <div class="glass-effect rounded-xl border border-dragon-border p-6 space-y-4">
                <h3 class="text-lg font-semibold text-dragon-red">Theme</h3>
                <div class="grid grid-cols-2 md:grid-cols-4 gap-3" id="theme-grid">
                    @foreach ($themes as $key => $theme)
                        <label class="theme-card cursor-pointer rounded-lg border p-3 flex items-center gap-3 transition-colors {{ $currentTheme === $key ? 'border-dragon-red' : 'border-dragon-border' }}"
                               style="background: linear-gradient(135deg, {{ $theme['bg'] }} 55%, {{ $theme['accent2'] }});">
                            <input type="radio" name="theme" value="{{ $key }}" class="sr-only" {{ $currentTheme === $key ? 'checked' : '' }}
                                   data-headline="{{ $theme['headline'] }}" data-subtitle="{{ $theme['subtitle'] }}" data-accent="{{ $theme['accent'] }}">
                            <span class="w-8 h-8 rounded-full flex items-center justify-center shrink-0" style="background: {{ $theme['accent'] }}; color: {{ $theme['ink'] }};"><i class="fas {{ $theme['icon'] }}"></i></span>
                            <span class="text-sm font-semibold text-white">{{ $theme['label'] }}@if ($theme['effect'])<span class="block text-[10px] font-normal text-white/60">{{ $theme['effect'] }}</span>@endif</span>
                        </label>
                    @endforeach
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="{{ $label }}" for="headline">Headline</label>
                        <input id="headline" name="headline" class="{{ $input }}" maxlength="120" value="{{ old('headline', $sale->headline) }}">
                        <p class="{{ $hint }}">Empty: the theme's headline.</p>
                    </div>
                    <div>
                        <label class="{{ $label }}" for="subtitle">Subtitle</label>
                        <input id="subtitle" name="subtitle" class="{{ $input }}" maxlength="255" value="{{ old('subtitle', $sale->subtitle) }}">
                        <p class="{{ $hint }}">Empty: the theme's line.</p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <label class="flex items-center gap-2 text-sm text-dragon-silver">
                        <input type="hidden" name="use_accent" value="0">
                        <input type="checkbox" id="use_accent" name="use_accent" value="1" {{ $useAccent ? 'checked' : '' }} class="w-4 h-4">
                        Own accent colour
                    </label>
                    <input type="color" id="accent_color" name="accent_color" value="{{ old('accent_color', $sale->accent_color ?: \App\Support\StoreThemes::get($currentTheme)['accent']) }}" class="h-9 w-16 bg-transparent border border-dragon-border rounded">
                    <span class="{{ $hint }} mt-0">Always used by the Custom theme.</span>
                </div>
            </div>

            {{-- Rules --}}
            <div class="glass-effect rounded-xl border border-dragon-border p-6 space-y-4">
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-semibold text-dragon-red">Discounts</h3>
                    <button type="button" id="add-rule" class="px-3 py-1.5 text-sm bg-dragon-red text-dragon-silver rounded-md hover:bg-dragon-red-bright"><i class="fas fa-plus mr-1"></i>Add rule</button>
                </div>
                <p class="text-xs text-dragon-silver-dark">Each product gets the single lowest price its rules give (discounts never add up). "Never discount" products only take rules that name them. At most {{ \App\Services\Store\SalePriceCalculator::MAX_PERCENT }}% off.</p>
                <div id="rules" class="space-y-2"></div>
            </div>

            <div class="flex gap-3">
                <button type="submit" class="px-5 py-2.5 bg-dragon-red text-dragon-silver rounded-lg hover:bg-dragon-red-bright font-semibold"><i class="fas fa-save mr-2"></i>Save sale</button>
                <a href="{{ route('admin.sales.index') }}" class="px-5 py-2.5 border border-dragon-border text-dragon-silver rounded-lg hover:border-dragon-red">Cancel</a>
            </div>
        </div>

        {{-- Live price preview --}}
        <div class="xl:col-span-2">
            <div class="glass-effect rounded-xl border border-dragon-border p-6 space-y-4 xl:sticky xl:top-4">
                <div class="flex justify-between items-center">
                    <h3 class="text-lg font-semibold text-dragon-red">Prices with this sale</h3>
                    <span id="preview-state" class="text-xs text-dragon-silver-dark"></span>
                </div>
                <p id="preview-summary" class="text-sm text-dragon-silver"></p>
                <ul id="preview-errors" class="text-sm text-red-300 space-y-1"></ul>
                <ul id="preview-warnings" class="text-sm text-yellow-300 space-y-1"></ul>
                <div class="max-h-[60vh] overflow-y-auto border border-dragon-border rounded-md">
                    <table class="w-full text-sm">
                        <thead class="bg-dragon-surface text-dragon-silver-dark text-xs uppercase sticky top-0">
                            <tr><th class="px-3 py-2 text-left">Product</th><th class="px-3 py-2 text-right">Full</th><th class="px-3 py-2 text-right">Sale</th></tr>
                        </thead>
                        <tbody id="preview-rows"></tbody>
                    </table>
                </div>
                <p class="text-xs text-dragon-silver-dark">This sale only. Other sales running at the same time can still give a lower price.</p>
            </div>
        </div>
    </form>
</div>

<template id="rule-template">
    <div class="rule-row flex flex-wrap gap-2 items-center bg-dragon-black/50 border border-dragon-border rounded-md p-2">
        <div class="w-36 shrink-0">
            <select data-field="scope" class="{{ $input }}">
                <option value="store">Whole store</option>
                <option value="category">Category</option>
                <option value="product">Product</option>
            </select>
        </div>
        <div class="flex-1 min-w-[12rem]">
            <select data-field="target_id" class="{{ $input }}"></select>
        </div>
        <div class="w-32 shrink-0">
            <select data-field="type" class="{{ $input }}">
                <option value="percent">% off</option>
                <option value="fixed_price">Sale price</option>
                <option value="exclude">Exclude</option>
            </select>
        </div>
        <div class="w-28 shrink-0 relative">
            <input data-field="value" type="number" step="0.01" min="0" class="{{ $input }} pr-7">
            <span data-unit class="absolute right-2 top-1/2 -translate-y-1/2 text-dragon-silver-dark text-sm"></span>
        </div>
        <button type="button" data-remove class="w-8 shrink-0 text-red-400 hover:text-red-300" title="Remove"><i class="fas fa-trash"></i></button>
    </div>
</template>
@endsection

@push('scripts')
<script>
(function () {
    @php
        $jsCategories = $categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name . ($c->is_active ? '' : ' (hidden)')])->values();
        $jsProducts = $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->product_name . ' ($' . number_format($p->price, 2) . ')' . ($p->is_active ? '' : ' (not for sale)') . ($p->no_sale ? ' [never discount]' : '')])->values();
        $jsRules = array_values($rules ?: [['scope' => 'store', 'target_id' => null, 'type' => 'percent', 'value' => 20]]);
    @endphp
    const categories = @json($jsCategories);
    const products = @json($jsProducts);
    const initialRules = @json($jsRules);
    const previewUrl = @json(route('admin.sales.preview'));
    const saleId = @json($sale->id);
    const csrf = document.querySelector('meta[name=csrf-token]').content;
    const rulesBox = document.getElementById('rules');
    const template = document.getElementById('rule-template');

    function options(list, selected) {
        return '<option value="">Choose...</option>' + list.map(o =>
            `<option value="${o.id}" ${String(o.id) === String(selected) ? 'selected' : ''}>${escapeHtml(o.name)}</option>`).join('');
    }
    function escapeHtml(s) {
        return String(s).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
    }

    // Which types make sense for a scope: the whole store only takes % off; a sale price is for one product.
    const allowed = {store: ['percent'], category: ['percent', 'exclude'], product: ['percent', 'fixed_price', 'exclude']};

    function syncRow(row) {
        const scope = row.querySelector('[data-field=scope]');
        const target = row.querySelector('[data-field=target_id]');
        const type = row.querySelector('[data-field=type]');
        const value = row.querySelector('[data-field=value]');
        const unit = row.querySelector('[data-unit]');
        target.style.visibility = scope.value === 'store' ? 'hidden' : 'visible';
        if (scope.value === 'store') {
            target.innerHTML = '';
            target.dataset.scope = 'store';
        } else if (target.dataset.scope !== scope.value) {
            // keep the saved choice on first draw only: a category id means nothing in the product list
            const current = target.dataset.scope ? '' : (target.dataset.initial || '');
            target.innerHTML = options(scope.value === 'category' ? categories : products, current);
            target.dataset.scope = scope.value;
        }
        [...type.options].forEach(o => { o.disabled = !allowed[scope.value].includes(o.value); });
        if (!allowed[scope.value].includes(type.value)) { type.value = allowed[scope.value][0]; }

        value.style.visibility = type.value === 'exclude' ? 'hidden' : 'visible';
        unit.textContent = type.value === 'percent' ? '%' : (type.value === 'fixed_price' ? '$' : '');
        value.max = type.value === 'percent' ? '{{ \App\Services\Store\SalePriceCalculator::MAX_PERCENT }}' : '';
        value.step = type.value === 'percent' ? '1' : '0.01';
    }

    function renumber() {
        [...rulesBox.querySelectorAll('.rule-row')].forEach((row, i) => {
            row.querySelectorAll('[data-field]').forEach(el => { el.name = `rules[${i}][${el.dataset.field}]`; });
        });
    }

    function addRule(rule) {
        const row = template.content.firstElementChild.cloneNode(true);
        row.querySelector('[data-field=scope]').value = rule.scope || 'store';
        row.querySelector('[data-field=type]').value = rule.type || 'percent';
        row.querySelector('[data-field=target_id]').dataset.initial = rule.target_id ?? '';
        row.querySelector('[data-field=value]').value = rule.value ?? '';
        row.addEventListener('change', () => { syncRow(row); schedulePreview(); });
        row.addEventListener('input', schedulePreview);
        row.querySelector('[data-remove]').addEventListener('click', () => { row.remove(); renumber(); schedulePreview(); });
        rulesBox.appendChild(row);
        syncRow(row);
        renumber();
    }

    document.getElementById('add-rule').addEventListener('click', () => { addRule({scope: 'product', type: 'percent'}); schedulePreview(); });
    initialRules.forEach(addRule);

    // Theme cards, headline placeholders and the accent colour
    const headline = document.getElementById('headline'), subtitle = document.getElementById('subtitle');
    const accent = document.getElementById('accent_color'), useAccent = document.getElementById('use_accent');
    function syncTheme() {
        const checked = document.querySelector('input[name=theme]:checked');
        document.querySelectorAll('.theme-card').forEach(card => {
            const on = card.querySelector('input') === checked;
            card.classList.toggle('border-dragon-red', on);
            card.classList.toggle('border-dragon-border', !on);
        });
        if (!checked) { return; }
        headline.placeholder = checked.dataset.headline;
        subtitle.placeholder = checked.dataset.subtitle;
        if (!useAccent.checked) { accent.value = checked.dataset.accent; }
        const custom = checked.value === 'custom';
        useAccent.disabled = custom;
        if (custom) { useAccent.checked = true; }
        accent.disabled = !useAccent.checked;
    }
    document.querySelectorAll('input[name=theme]').forEach(r => r.addEventListener('change', syncTheme));
    useAccent.addEventListener('change', syncTheme);
    syncTheme();
    // a disabled checkbox is not sent: keep the Custom theme's colour
    document.getElementById('sale-form').addEventListener('submit', () => { useAccent.disabled = false; accent.disabled = false; });

    // Live price preview
    let timer = null, seq = 0;
    function schedulePreview() { clearTimeout(timer); timer = setTimeout(runPreview, 300); }
    ['starts_at', 'ends_at'].forEach(id => document.getElementById(id).addEventListener('change', schedulePreview));

    async function runPreview() {
        const mine = ++seq;
        const form = new FormData(document.getElementById('sale-form'));
        form.delete('_method');
        if (saleId) { form.append('sale_id', saleId); }
        document.getElementById('preview-state').textContent = 'Updating...';
        try {
            const res = await fetch(previewUrl, {method: 'POST', headers: {'X-CSRF-TOKEN': csrf, 'Accept': 'application/json'}, body: form});
            const data = await res.json();
            if (mine !== seq) { return; }
            renderPreview(data);
            document.getElementById('preview-state').textContent = '';
        } catch (e) {
            document.getElementById('preview-state').textContent = 'Preview failed';
        }
    }

    function renderPreview(data) {
        document.getElementById('preview-summary').innerHTML = data.summary.discounted
            ? `<b>${data.summary.discounted}</b> product(s) for sale are discounted, up to <b>${data.summary.up_to}%</b> off.`
            : 'No product for sale is discounted yet.';
        document.getElementById('preview-errors').innerHTML = data.errors.map(e => `<li><i class="fas fa-circle-xmark mr-1"></i>${escapeHtml(e)}</li>`).join('');
        document.getElementById('preview-warnings').innerHTML = data.warnings.map(w => `<li><i class="fas fa-triangle-exclamation mr-1"></i>${escapeHtml(w)}</li>`).join('');
        document.getElementById('preview-rows').innerHTML = data.rows.map(r => `
            <tr class="border-t border-dragon-border ${r.active ? '' : 'opacity-50'}">
                <td class="px-3 py-1.5 text-dragon-silver">${escapeHtml(r.name)}
                    <span class="block text-[11px] text-dragon-silver-dark">${escapeHtml(r.category || 'No category')}${r.active ? '' : ' · not for sale'}${r.no_sale ? ' · never discount' : ''}${r.rule ? ' · ' + escapeHtml(r.rule.replace('_', ' ')) : ''}</span></td>
                <td class="px-3 py-1.5 text-right ${r.sale_price !== null ? 'line-through text-dragon-silver-dark' : 'text-dragon-silver'}">$${r.price.toFixed(2)}</td>
                <td class="px-3 py-1.5 text-right">${r.sale_price !== null
                    ? `<b class="${r.percent_off > 70 ? 'text-yellow-300' : 'text-green-400'}">$${r.sale_price.toFixed(2)}</b> <span class="text-xs text-dragon-silver-dark">-${r.percent_off}%</span>`
                    : '<span class="text-dragon-silver-dark">–</span>'}</td>
            </tr>`).join('');
    }

    runPreview();
})();
</script>
@endpush
