<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountStorageItem;
use App\Models\AccountStorageSyncStatus;
use App\Models\Order;
use App\Models\Vote;
use App\Models\WikiItem;
use App\Services\Wiki\WikiData;
use App\Services\Wiki\WikiFormat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Account Storage (docs/account-storage-plan.md): owners give a player items; the game server delivers them to the
 * player the next time it syncs while they are online (POST /api/storage/sync). Here: give, pending list, cancel,
 * history.
 */
class AccountStorageController extends Controller
{
    public const MAX_ROWS = 50;

    public function index(Request $request, WikiData $wiki)
    {
        $filters = $request->validate([
            'username' => 'nullable|string|max:50',
            'status' => 'nullable|in:delivered,cancelled,all',
        ]);
        $username = trim($filters['username'] ?? '');
        $status = $filters['status'] ?? 'all';

        $pending = AccountStorageItem::pending()
            ->when($username !== '', fn ($q) => $q->forPlayer($username))
            ->with('creator:id,username')
            ->orderBy('id')
            ->get();

        $history = AccountStorageItem::where('status', '!=', AccountStorageItem::STATUS_PENDING)
            ->when($username !== '', fn ($q) => $q->forPlayer($username))
            ->when($status !== 'all', fn ($q) => $q->where('status', $status))
            ->with(['creator:id,username', 'canceller:id,username'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        $stats = [
            'pending' => AccountStorageItem::pending()->count(),
            'players' => AccountStorageItem::pending()->distinct()->count('username_key'),
            'oldest' => AccountStorageItem::pending()->min('created_at'),
            'deferred' => AccountStorageItem::pending()->whereNotNull('deferred_reason')->count(),
        ];

        $icons = [];
        foreach ($pending->concat($history->getCollection())->pluck('item_id')->unique() as $id) {
            $icons[$id] = WikiFormat::icon($id) ?? WikiFormat::smallRender($id);
        }

        return view('admin.account-storage.index', [
            'pending' => $pending,
            'history' => $history,
            'stats' => $stats,
            'icons' => $icons,
            'username' => $username,
            'status' => $status,
            'hasWikiData' => $wiki->importId() !== null,
            'sync' => AccountStorageSyncStatus::forPage(),
            'online' => array_flip(AccountStorageSyncStatus::onlineKeys()),
        ]);
    }

    public function store(Request $request, WikiData $wiki)
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9 _+-]+$/'],
            'note' => 'nullable|string|max:255',
            'items' => 'required|array|min:1|max:' . self::MAX_ROWS,
            'items.*.item_id' => 'required|integer|min:0|max:' . AccountStorageItem::MAX_AMOUNT,
            'items.*.amount' => 'required|integer|min:1|max:' . AccountStorageItem::MAX_AMOUNT,
            'allow_unknown' => 'nullable|boolean',
        ], [
            'username.regex' => 'Game names only use letters, numbers, spaces, - and _.',
            'items.*.item_id.required' => 'Every row needs an item id.',
            'items.*.amount.min' => 'Amounts start at 1.',
            'items.*.amount.max' => 'The game holds at most 2,147,483,647 of an item in one stack.',
        ]);

        $username = trim(preg_replace('/\s+/', ' ', str_replace(['+', '_'], ' ', $validated['username'])));
        $rows = array_values($validated['items']);
        $names = $wiki->items(array_map(fn ($r) => (int) $r['item_id'], $rows));

        $unknown = collect($rows)->pluck('item_id')->map(fn ($id) => (int) $id)->unique()
            ->reject(fn ($id) => $names->has($id))->values();
        if ($unknown->isNotEmpty() && !$request->boolean('allow_unknown')) {
            return back()->withInput()->with('error',
                'Not in the wiki item data: ' . $unknown->implode(', ') . '. The wiki only lists obtainable items; '
                . 'check the id, then tick "Give ids that aren\'t in the wiki data" to give it anyway.');
        }

        $batch = (string) Str::uuid();
        $now = now();
        $insert = array_map(fn ($r) => [
            'username' => $username,
            'username_key' => AccountStorageItem::key($username),
            'item_id' => (int) $r['item_id'],
            'amount' => (int) $r['amount'],
            'item_name' => optional($names->get((int) $r['item_id']))->name,
            'batch_id' => $batch,
            'note' => $validated['note'] ?? null,
            'status' => AccountStorageItem::STATUS_PENDING,
            'created_by' => $request->user()->id,
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows);

        DB::transaction(fn () => AccountStorageItem::insert($insert));

        Log::info('Account Storage: items given', [
            'username' => $username, 'rows' => count($insert), 'batch' => $batch, 'by' => $request->user()->username,
        ]);

        $message = 'Added ' . count($insert) . ' ' . Str::plural('item', count($insert)) . " for {$username}. "
            . 'The game server gives them the next time it syncs while they are online.';
        if (!$this->knownPlayer($username)) {
            $message .= " Note: {$username} has no orders or votes on the site yet; check the spelling.";
        }

        return redirect()->route('admin.account-storage.index', ['username' => $username])->with('success', $message);
    }

    public function cancel(Request $request, AccountStorageItem $item)
    {
        $cancelled = AccountStorageItem::whereKey($item->id)->pending()->update([
            'status' => AccountStorageItem::STATUS_CANCELLED,
            'cancelled_by' => $request->user()->id,
            'cancelled_at' => now(),
        ]);

        if (!$cancelled) {
            return back()->with('error', "That item is no longer pending (it is {$item->fresh()->status}).");
        }

        Log::info('Account Storage: item cancelled', ['id' => $item->id, 'username' => $item->username, 'by' => $request->user()->username]);

        return back()->with('success', "Cancelled {$this->label($item)} for {$item->username}.");
    }

    public function cancelBatch(Request $request, string $batch)
    {
        $count = AccountStorageItem::where('batch_id', $batch)->pending()->update([
            'status' => AccountStorageItem::STATUS_CANCELLED,
            'cancelled_by' => $request->user()->id,
            'cancelled_at' => now(),
        ]);

        Log::info('Account Storage: batch cancelled', ['batch' => $batch, 'rows' => $count, 'by' => $request->user()->username]);

        return back()->with($count ? 'success' : 'error', $count
            ? "Cancelled {$count} pending " . Str::plural('item', $count) . '.'
            : 'Nothing in that group is pending any more.');
    }

    /** Polled by the admin page when its countdown runs out: when the game server last synced and what changed. */
    public function status(): JsonResponse
    {
        return response()->json(AccountStorageSyncStatus::forPage())->header('Cache-Control', 'no-store');
    }

    /** Item names for the give form: ?ids=1,2,3 (names of those ids) or ?q=text (search by name, 20 results). */
    public function items(Request $request, WikiData $wiki): JsonResponse
    {
        $importId = $wiki->importId();
        if (!$importId) {
            return response()->json(['items' => []]);
        }

        if ($request->filled('ids')) {
            $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($id) => (int) $id)->filter(fn ($id) => $id >= 0)->take(100)->all();
            $items = $wiki->items($ids)->values();
        } else {
            $q = trim((string) $request->query('q', ''));
            if (mb_strlen($q) < 2) {
                return response()->json(['items' => []]);
            }
            $items = WikiItem::where('import_id', $importId)
                ->where(fn ($w) => $w->where('name', 'like', '%' . addcslashes($q, '%_\\') . '%')
                    ->orWhere('item_id', ctype_digit($q) ? (int) $q : -1))
                ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [addcslashes($q, '%_\\') . '%'])
                ->orderBy('name')
                ->limit(20)
                ->get();
        }

        return response()->json(['items' => $items->map(fn ($i) => [
            'id' => (int) $i->item_id,
            'name' => $i->name,
            'stackable' => (bool) $i->stackable,
            'icon' => WikiFormat::icon((int) $i->item_id) ?? WikiFormat::smallRender((int) $i->item_id),
        ])->values()]);
    }

    private function knownPlayer(string $username): bool
    {
        return Order::where('username', $username)->exists() || Vote::where('username', $username)->exists()
            || AccountStorageItem::forPlayer($username)->where('status', AccountStorageItem::STATUS_DELIVERED)->exists();
    }

    private function label(AccountStorageItem $item): string
    {
        return ($item->item_name ?: "item {$item->item_id}") . ' x' . number_format($item->amount);
    }
}
