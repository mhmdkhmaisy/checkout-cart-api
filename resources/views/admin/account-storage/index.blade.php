@extends('admin.layout')

@section('title', 'Account Storage - Admin')

@php
    $input = 'mt-1 w-full px-3 py-2 rounded-lg bg-dragon-surface border border-dragon-border text-dragon-silver';
    $oldItems = old('items', [['item_id' => '', 'amount' => 1]]);
    $badge = [
        'pending' => 'bg-yellow-600/30 text-yellow-200',
        'delivered' => 'bg-green-600/30 text-green-200',
        'cancelled' => 'bg-gray-600/40 text-gray-300',
    ];
@endphp

@section('content')
<div class="space-y-6">
    <div>
        <h2 class="text-3xl font-bold text-dragon-red dragon-text-glow">Account Storage</h2>
        <p class="text-dragon-silver-dark mt-1">
            Give a player items by item id. The game server checks every 30 seconds and gives pending items to players
            who are online (inventory first, then bank). An item only shows as delivered once the game server reports it
            gave it. If the player has no space, it stays pending and they're told to make room.
        </p>
    </div>

    @if($errors->any())
        <div class="p-4 bg-red-600 text-red-100 rounded-lg">
            @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <div class="glass-effect rounded-xl border border-dragon-border p-4">
            <div class="text-xs uppercase text-dragon-silver-dark">Pending items</div>
            <div class="text-2xl font-bold text-dragon-silver">{{ number_format($stats['pending']) }}</div>
            <div class="text-xs text-dragon-silver-dark">for {{ $stats['players'] }} {{ Str::plural('player', $stats['players']) }}</div>
        </div>
        <div class="glass-effect rounded-xl border border-dragon-border p-4">
            <div class="text-xs uppercase text-dragon-silver-dark">Oldest pending</div>
            <div class="text-2xl font-bold text-dragon-silver">{{ $stats['oldest'] ? \Carbon\Carbon::parse($stats['oldest'])->diffForHumans(null, true) : '—' }}</div>
            <div class="text-xs text-dragon-silver-dark">days old usually means a typo or a full bank</div>
        </div>
        <div class="glass-effect rounded-xl border border-dragon-border p-4">
            <div class="text-xs uppercase text-dragon-silver-dark">Waiting for space</div>
            <div class="text-2xl font-bold {{ $stats['deferred'] ? 'text-yellow-300' : 'text-dragon-silver' }}">{{ number_format($stats['deferred']) }}</div>
            <div class="text-xs text-dragon-silver-dark">the game server couldn't give these yet</div>
        </div>
        {{-- Filled and counted down by the script from $sync (AccountStorageSyncStatus::forPage). --}}
        <div id="as-sync" class="glass-effect rounded-xl border border-dragon-border p-4">
            <div class="text-xs uppercase text-dragon-silver-dark">Next delivery check</div>
            <div id="as-sync-main" class="text-2xl font-bold text-dragon-silver">&mdash;</div>
            <div id="as-sync-sub" class="text-xs text-dragon-silver-dark">&nbsp;</div>
        </div>
    </div>

    <div id="as-changed" class="hidden p-3 rounded-lg border border-green-500/60 bg-green-500/10 text-sm text-dragon-silver flex items-center justify-between gap-3">
        <span id="as-changed-text">The game server delivered items since this page loaded.</span>
        <a href="{{ request()->fullUrl() }}" class="px-3 py-1 rounded-lg bg-dragon-red text-dragon-silver hover:bg-dragon-red-bright whitespace-nowrap">Reload</a>
    </div>

    {{-- Give items --}}
    <div class="glass-effect rounded-xl border border-dragon-border p-5">
        <h3 class="text-lg font-semibold text-dragon-silver mb-3">Give items</h3>
        <form method="POST" action="{{ route('admin.account-storage.store') }}" id="as-form" class="space-y-4">
            @csrf
            <div class="grid md:grid-cols-2 gap-3">
                <label class="block">
                    <span class="text-sm text-dragon-silver-dark">Game username</span>
                    <input name="username" value="{{ old('username', $username) }}" required maxlength="50" autocomplete="off" class="{{ $input }}">
                </label>
                <label class="block">
                    <span class="text-sm text-dragon-silver-dark">Note (optional, shown to the player and in history)</span>
                    <input name="note" value="{{ old('note') }}" maxlength="255" autocomplete="off" placeholder="e.g. Event prize" class="{{ $input }}">
                </label>
            </div>

            <div>
                <div class="grid grid-cols-12 gap-3 text-sm text-dragon-silver-dark">
                    <div class="col-span-3">Item id</div>
                    <div class="col-span-6">Item</div>
                    <div class="col-span-2">Amount</div>
                </div>
                <div id="as-rows" class="space-y-2 mt-1">
                    @foreach($oldItems as $i => $row)
                        <div class="as-row grid grid-cols-12 gap-3 items-center">
                            <input name="items[{{ $i }}][item_id]" value="{{ $row['item_id'] ?? '' }}" type="number" min="0" required
                                   class="as-id col-span-3 px-3 py-2 rounded-lg bg-dragon-surface border border-dragon-border text-dragon-silver">
                            <div class="as-name col-span-6 flex items-center gap-2 text-dragon-silver-dark text-sm min-h-[2.5rem]">—</div>
                            <input name="items[{{ $i }}][amount]" value="{{ $row['amount'] ?? 1 }}" type="number" min="1" max="2147483647" required
                                   class="col-span-2 px-3 py-2 rounded-lg bg-dragon-surface border border-dragon-border text-dragon-silver">
                            <button type="button" class="as-remove col-span-1 text-red-400 hover:text-red-300" title="Remove row"><i class="fas fa-xmark"></i></button>
                        </div>
                    @endforeach
                </div>
                <button type="button" id="as-add" class="mt-2 text-sm text-dragon-silver hover:text-dragon-red"><i class="fas fa-plus mr-1"></i>Add another item</button>
            </div>

            <div class="relative">
                <label class="block">
                    <span class="text-sm text-dragon-silver-dark">Find an item id by name</span>
                    <input id="as-search" autocomplete="off" placeholder="{{ $hasWikiData ? 'Type 2+ letters, click a result to add it' : 'No published wiki data: type ids by hand' }}"
                           {{ $hasWikiData ? '' : 'disabled' }} class="{{ $input }}">
                </label>
                <div id="as-results" class="hidden absolute z-10 mt-1 w-full max-h-72 overflow-y-auto rounded-lg border border-dragon-border bg-dragon-surface shadow-lg"></div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3">
                <label class="flex items-center gap-2 text-sm text-dragon-silver-dark">
                    <input type="checkbox" name="allow_unknown" value="1" {{ old('allow_unknown') ? 'checked' : '' }}>
                    Give ids that aren't in the wiki data (the wiki only lists obtainable items)
                </label>
                <button id="as-give" class="px-4 py-2 bg-dragon-red text-dragon-silver rounded-lg hover:bg-dragon-red-bright">
                    <i class="fas fa-gift mr-1"></i> Give items
                </button>
            </div>

            {{-- Shown by the script instead of a browser confirm() box (some browsers block those). --}}
            <div id="as-confirm" class="hidden rounded-lg border border-yellow-500/60 bg-yellow-500/10 p-4">
                <div class="text-dragon-silver font-semibold mb-2" id="as-confirm-title"></div>
                <ul id="as-confirm-list" class="text-sm text-dragon-silver space-y-1 mb-3"></ul>
                <p class="text-xs text-dragon-silver-dark mb-3">They are delivered in game automatically the next time the player is online.</p>
                <div class="flex gap-3">
                    <button type="button" id="as-confirm-yes" class="px-4 py-2 bg-dragon-red text-dragon-silver rounded-lg hover:bg-dragon-red-bright">
                        <i class="fas fa-check mr-1"></i> Yes, give them
                    </button>
                    <button type="button" id="as-confirm-no" class="px-4 py-2 border border-dragon-border text-dragon-silver rounded-lg hover:border-dragon-red">Back</button>
                </div>
            </div>
        </form>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('admin.account-storage.index') }}" class="flex flex-wrap items-end gap-3">
        <label class="block">
            <span class="text-sm text-dragon-silver-dark">Player</span>
            <input name="username" value="{{ $username }}" maxlength="50" placeholder="All players" class="{{ $input }}">
        </label>
        <label class="block">
            <span class="text-sm text-dragon-silver-dark">History</span>
            <select name="status" class="{{ $input }}">
                <option value="all" @selected($status === 'all')>Delivered and cancelled</option>
                <option value="delivered" @selected($status === 'delivered')>Delivered</option>
                <option value="cancelled" @selected($status === 'cancelled')>Cancelled</option>
            </select>
        </label>
        <button class="px-4 py-2 border border-dragon-border text-dragon-silver rounded-lg hover:border-dragon-red">Filter</button>
        @if($username !== '' || $status !== 'all')
            <a href="{{ route('admin.account-storage.index') }}" class="px-2 py-2 text-sm text-dragon-silver-dark hover:text-dragon-silver">Clear</a>
        @endif
    </form>

    {{-- Pending --}}
    <div class="glass-effect rounded-xl border border-dragon-border overflow-hidden">
        <div class="px-4 py-3 border-b border-dragon-border flex items-center justify-between">
            <h3 class="text-lg font-semibold text-dragon-silver">Pending{{ $username !== '' ? " for {$username}" : '' }}</h3>
            <span class="text-xs text-dragon-silver-dark">An item already on its way to the game can still arrive after you cancel it.</span>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-dragon-surface border-b border-dragon-border text-dragon-silver-dark uppercase text-xs">
                    <th class="px-4 py-3">Player</th>
                    <th class="px-4 py-3">Item</th>
                    <th class="px-4 py-3 text-right">Amount</th>
                    <th class="px-4 py-3">Note</th>
                    <th class="px-4 py-3">Added</th>
                    <th class="px-4 py-3">Game server</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($pending as $row)
                    @php
                        $batchSize = $pending->where('batch_id', $row->batch_id)->count();
                        $isOnline = isset($online[$row->username_key]);
                    @endphp
                    <tr class="border-b border-dragon-border bg-dragon-surface/50">
                        <td class="px-4 py-3 text-dragon-silver">
                            <a href="{{ route('admin.account-storage.index', ['username' => $row->username]) }}" class="hover:text-dragon-red">{{ $row->username }}</a>
                            @if($sync['synced'] && $sync['state'] !== 'down')
                                <div class="text-xs mt-1 {{ $isOnline ? 'text-green-300' : 'text-dragon-silver-dark' }}" title="As of the game server's last sync">
                                    <i class="fas fa-circle align-middle mr-1" style="font-size: 0.5rem"></i>{{ $isOnline ? 'online' : 'offline' }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @include('admin.account-storage.partials.item', ['row' => $row])
                        </td>
                        <td class="px-4 py-3 text-right text-dragon-silver">{{ number_format($row->amount) }}</td>
                        <td class="px-4 py-3 text-dragon-silver-dark">{{ $row->note }}</td>
                        <td class="px-4 py-3 text-dragon-silver-dark whitespace-nowrap" title="{{ $row->created_at }}">
                            {{ $row->created_at->diffForHumans() }}<br><span class="text-xs">by {{ $row->creator->username ?? 'unknown' }}</span>
                        </td>
                        <td class="px-4 py-3 text-dragon-silver-dark text-xs">
                            @if($row->sent_count)
                                Sent {{ $row->sent_count }}×, last {{ $row->last_sent_at?->diffForHumans() }}
                            @else
                                Waiting for the player to be online
                            @endif
                            @if($row->deferred_reason)
                                <div class="text-yellow-300">Not given: {{ $row->deferred_reason === 'full' ? 'inventory and bank full' : $row->deferred_reason }} ({{ $row->deferred_at?->diffForHumans() }})</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <form method="POST" action="{{ route('admin.account-storage.cancel', $row) }}" class="inline" data-confirm>
                                @csrf
                                <button class="text-red-400 hover:text-red-300">Cancel</button>
                            </form>
                            @if($batchSize > 1)
                                <form method="POST" action="{{ route('admin.account-storage.cancel-batch', $row->batch_id) }}" class="inline ml-2" data-confirm>
                                    @csrf
                                    <button class="text-red-400/80 hover:text-red-300 text-xs">all {{ $batchSize }}</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-4 text-center text-dragon-silver-dark">Nothing pending.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </div>

    {{-- History --}}
    <div class="glass-effect rounded-xl border border-dragon-border overflow-hidden">
        <div class="px-4 py-3 border-b border-dragon-border">
            <h3 class="text-lg font-semibold text-dragon-silver">History{{ $username !== '' ? " for {$username}" : '' }}</h3>
        </div>
        <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-sm">
            <thead>
                <tr class="bg-dragon-surface border-b border-dragon-border text-dragon-silver-dark uppercase text-xs">
                    <th class="px-4 py-3">Player</th>
                    <th class="px-4 py-3">Item</th>
                    <th class="px-4 py-3 text-right">Amount</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Note</th>
                    <th class="px-4 py-3">Added</th>
                    <th class="px-4 py-3">Done</th>
                </tr>
            </thead>
            <tbody>
                @forelse($history as $row)
                    <tr class="border-b border-dragon-border bg-dragon-surface/50">
                        <td class="px-4 py-3 text-dragon-silver">
                            <a href="{{ route('admin.account-storage.index', ['username' => $row->username]) }}" class="hover:text-dragon-red">{{ $row->username }}</a>
                        </td>
                        <td class="px-4 py-3">@include('admin.account-storage.partials.item', ['row' => $row])</td>
                        <td class="px-4 py-3 text-right text-dragon-silver">{{ number_format($row->amount) }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-1 rounded text-xs {{ $badge[$row->status] ?? '' }}">{{ ucfirst($row->status) }}</span>
                            @if($row->deliveredAfterCancel())
                                <div class="text-xs text-yellow-300 mt-1">delivered after {{ $row->canceller->username ?? 'an owner' }} cancelled it</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-dragon-silver-dark">{{ $row->note }}</td>
                        <td class="px-4 py-3 text-dragon-silver-dark whitespace-nowrap" title="{{ $row->created_at }}">
                            {{ $row->created_at->format('M j, Y H:i') }}<br><span class="text-xs">by {{ $row->creator->username ?? 'unknown' }}</span>
                        </td>
                        <td class="px-4 py-3 text-dragon-silver-dark whitespace-nowrap">
                            @if($row->status === 'delivered')
                                {{ $row->delivered_at?->format('M j, Y H:i') }}
                                @if($row->delivered_world)<br><span class="text-xs">{{ $row->delivered_world }}</span>@endif
                            @else
                                {{ $row->cancelled_at?->format('M j, Y H:i') }}<br><span class="text-xs">by {{ $row->canceller->username ?? 'unknown' }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-4 text-center text-dragon-silver-dark">No history yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        </div>
        @if($history->hasPages())
            <div class="px-4 py-3">{{ $history->links() }}</div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const itemsUrl = @json(route('admin.account-storage.items'));
    const statusUrl = @json(route('admin.account-storage.status'));
    const rows = document.getElementById('as-rows');
    const names = {}; // item id -> {name, icon} or null (not in the wiki data)
    let nextIndex = rows.children.length;

    function esc(s) { const d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function showName(row) {
        const id = row.querySelector('.as-id').value.trim();
        const cell = row.querySelector('.as-name');
        if (id === '') { cell.innerHTML = '—'; return; }
        const item = names[id];
        if (item === undefined) { cell.innerHTML = '…'; return; }
        cell.innerHTML = item
            ? (item.icon ? '<img src="' + esc(item.icon) + '" alt="" class="w-8 h-8 object-contain" style="image-rendering:pixelated">' : '')
              + '<span class="text-dragon-silver">' + esc(item.name) + '</span>'
            : '<span class="text-yellow-300">Not in the wiki data</span>';
    }

    let lookupTimer = null;
    function lookup() {
        clearTimeout(lookupTimer);
        lookupTimer = setTimeout(async () => {
            const ids = [...rows.querySelectorAll('.as-id')].map(i => i.value.trim()).filter(v => v !== '' && !(v in names));
            if (ids.length) {
                try {
                    const res = await fetch(itemsUrl + '?ids=' + encodeURIComponent(ids.join(',')), {headers: {Accept: 'application/json'}});
                    const data = await res.json();
                    ids.forEach(id => { names[id] = null; });
                    data.items.forEach(i => { names[String(i.id)] = i; });
                } catch (e) { ids.forEach(id => { delete names[id]; }); }
            }
            rows.querySelectorAll('.as-row').forEach(showName);
        }, 250);
    }

    function addRow(id, amount) {
        const first = rows.querySelector('.as-row');
        const row = first.cloneNode(true);
        const inputs = row.querySelectorAll('input');
        inputs[0].name = 'items[' + nextIndex + '][item_id]';
        inputs[1].name = 'items[' + nextIndex + '][amount]';
        inputs[0].value = id ?? '';
        inputs[1].value = amount ?? 1;
        nextIndex++;
        rows.appendChild(row);
        lookup();
        return row;
    }

    document.getElementById('as-add').addEventListener('click', () => addRow().querySelector('.as-id').focus());
    rows.addEventListener('input', e => { if (e.target.classList.contains('as-id')) lookup(); });
    rows.addEventListener('click', e => {
        const btn = e.target.closest('.as-remove');
        if (!btn) return;
        const row = btn.closest('.as-row');
        if (rows.children.length > 1) { row.remove(); }
        else { row.querySelector('.as-id').value = ''; row.querySelectorAll('input')[1].value = 1; showName(row); }
    });

    const search = document.getElementById('as-search');
    const results = document.getElementById('as-results');
    let searchTimer = null;
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const q = search.value.trim();
        if (q.length < 2) { results.classList.add('hidden'); return; }
        searchTimer = setTimeout(async () => {
            const res = await fetch(itemsUrl + '?q=' + encodeURIComponent(q), {headers: {Accept: 'application/json'}});
            const data = await res.json();
            results.innerHTML = data.items.length
                ? data.items.map(i => '<button type="button" data-id="' + i.id + '" class="w-full flex items-center gap-2 px-3 py-2 text-left text-sm text-dragon-silver hover:bg-dragon-border/40">'
                    + (i.icon ? '<img src="' + esc(i.icon) + '" alt="" class="w-6 h-6 object-contain" style="image-rendering:pixelated">' : '<span class="w-6"></span>')
                    + '<span>' + esc(i.name) + '</span><span class="ml-auto text-dragon-silver-dark">' + i.id + '</span></button>').join('')
                : '<div class="px-3 py-2 text-sm text-dragon-silver-dark">No items found</div>';
            data.items.forEach(i => { names[String(i.id)] = i; });
            results.classList.remove('hidden');
        }, 250);
    });
    results.addEventListener('click', e => {
        const btn = e.target.closest('button[data-id]');
        if (!btn) return;
        const empty = [...rows.querySelectorAll('.as-row')].find(r => r.querySelector('.as-id').value.trim() === '');
        if (empty) { empty.querySelector('.as-id').value = btn.dataset.id; lookup(); }
        else { addRow(btn.dataset.id, 1); }
        results.classList.add('hidden');
        search.value = '';
    });
    document.addEventListener('click', e => { if (!results.contains(e.target) && e.target !== search) results.classList.add('hidden'); });

    // Give: first submit shows a summary to confirm on the page; "Yes" submits for real.
    const form = document.getElementById('as-form');
    const confirmBox = document.getElementById('as-confirm');
    const giveBtn = document.getElementById('as-give');
    let confirmed = false;
    form.addEventListener('submit', e => {
        if (confirmed) return;
        e.preventDefault();
        const list = [...rows.querySelectorAll('.as-row')].map(r => {
            const inputs = r.querySelectorAll('input');
            const item = names[inputs[0].value.trim()];
            return Number(inputs[1].value).toLocaleString() + ' x ' + (item ? item.name + ' (' + inputs[0].value.trim() + ')' : 'item ' + inputs[0].value.trim());
        });
        document.getElementById('as-confirm-title').textContent = 'Give ' + list.length + (list.length === 1 ? ' item' : ' items') + ' to ' + form.username.value.trim() + '?';
        document.getElementById('as-confirm-list').innerHTML = list.map(l => '<li>' + esc(l) + '</li>').join('');
        confirmBox.classList.remove('hidden');
        giveBtn.classList.add('hidden');
        confirmBox.scrollIntoView({block: 'nearest'});
    });
    document.getElementById('as-confirm-yes').addEventListener('click', () => {
        confirmed = true;
        document.getElementById('as-confirm-yes').disabled = true;
        form.requestSubmit();
    });
    document.getElementById('as-confirm-no').addEventListener('click', () => {
        confirmBox.classList.add('hidden');
        giveBtn.classList.remove('hidden');
    });
    // Editing the form after the summary was shown hides it again, so what is confirmed is what is sent.
    form.addEventListener('input', () => { if (!confirmed) { confirmBox.classList.add('hidden'); giveBtn.classList.remove('hidden'); } });

    // Cancel buttons: the first click asks "Sure?" on the button itself, a second click within 4 s submits.
    document.querySelectorAll('form[data-confirm]').forEach(f => {
        const btn = f.querySelector('button');
        const label = btn.textContent.trim();
        let timer = null;
        f.addEventListener('submit', e => {
            if (f.dataset.armed === '1') return;
            e.preventDefault();
            f.dataset.armed = '1';
            btn.textContent = 'Sure? Click again';
            clearTimeout(timer);
            timer = setTimeout(() => { f.dataset.armed = ''; btn.textContent = label; }, 4000);
        });
    });

    lookup();

    // Next delivery check: counts down to the game server's expected next sync (last sync + the interval the site told
    // it), on the server's clock. When it runs out the page asks /status; if items were delivered or picked up
    // meanwhile, it offers a reload (never reloads by itself, so a half-filled form is kept).
    let sync = @json($sync);
    const loaded = {pending: sync.pending, delivered: sync.delivered_total};
    let offset = sync.now - Date.now() / 1000;
    let polling = false, lastPoll = Date.now();
    const main = document.getElementById('as-sync-main');
    const sub = document.getElementById('as-sync-sub');
    const card = document.getElementById('as-sync');

    function ago(sec) {
        sec = Math.max(0, Math.round(sec));
        if (sec < 90) return sec + ' s ago';
        if (sec < 5400) return Math.round(sec / 60) + ' min ago';
        if (sec < 172800) return Math.round(sec / 3600) + ' h ago';
        return Math.round(sec / 86400) + ' days ago';
    }

    function tick() {
        const now = Date.now() / 1000 + offset;
        card.classList.remove('border-yellow-500/60', 'border-red-500/70');
        if (!sync.synced) {
            main.textContent = 'not yet';
            sub.textContent = 'The game server has not synced yet (its update is not live).';
            if (!polling && Date.now() - lastPoll > 30000) poll();
            return;
        }
        const remaining = Math.round(sync.next_at - now);
        const since = now - sync.last_sync_at;
        const info = 'last sync ' + ago(since) + ' \u00b7 every ' + sync.next_sync + ' s \u00b7 ' + sync.online_count + ' online';
        const down = sync.state === 'down' || remaining < -(2 * sync.next_sync + 15);
        if (down) {
            card.classList.add('border-red-500/70');
            main.innerHTML = '<span class="text-red-300">not syncing</span>';
            sub.textContent = 'Last sync ' + ago(since) + '. Items wait until the game server is back.';
        } else if (remaining > 0) {
            main.textContent = 'in ' + remaining + ' s';
            sub.textContent = info;
        } else if (remaining > -15) {
            main.textContent = 'any moment';
            sub.textContent = info;
        } else {
            card.classList.add('border-yellow-500/60');
            main.innerHTML = '<span class="text-yellow-300">late</span>';
            sub.textContent = info;
        }
        // Fresh status once the expected sync should have happened: every 5 s while due, every 30 s when down.
        const every = down ? 30 : 5;
        if (remaining <= -3 && !polling && Date.now() - lastPoll > every * 1000) poll();
    }

    async function poll() {
        polling = true; lastPoll = Date.now();
        try {
            const res = await fetch(statusUrl, {headers: {Accept: 'application/json'}});
            if (res.ok) {
                sync = await res.json();
                offset = sync.now - Date.now() / 1000;
                const delivered = sync.delivered_total - loaded.delivered;
                if (delivered > 0 || sync.pending !== loaded.pending) {
                    document.getElementById('as-changed-text').textContent = delivered > 0
                        ? delivered + (delivered === 1 ? ' item was' : ' items were') + ' delivered since this page loaded.'
                        : 'Pending items changed since this page loaded.';
                    document.getElementById('as-changed').classList.remove('hidden');
                }
            }
        } catch (e) { /* keep counting; the next poll retries */ }
        polling = false;
    }

    tick();
    setInterval(tick, 1000);
})();
</script>
@endpush
