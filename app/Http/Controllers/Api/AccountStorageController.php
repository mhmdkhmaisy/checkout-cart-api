<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountStorageItem;
use App\Models\AccountStorageSyncStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * POST /api/storage/sync (claim.auth): the game server's periodic Account Storage call (docs/account-storage-plan.md).
 *
 * One request does both jobs: it reports what the server gave (and could not give) since the last call, and fetches
 * the pending rows of the players online now. Reports are applied first, in the same transaction, so a row reported
 * as delivered is never handed out again in the same answer. Rows handed out stay "pending" until reported, so a lost
 * response loses nothing; the game server keeps the ids it gave in the player's save, so a resent row isn't given twice.
 */
class AccountStorageController extends Controller
{
    /** Most rows returned per call; "more": true tells the server to call again on its next tick. */
    public const BATCH_LIMIT = 500;

    /** The game server is told to wait this many seconds before the next call (it clamps to 10..300). */
    public const NEXT_SYNC = 30;

    private const MAX_BODY_BYTES = 262144;
    private const MAX_NAMES = 2000;
    private const MAX_REPORTS = 2000;

    public function sync(Request $request): JsonResponse
    {
        if (strlen($request->getContent()) > self::MAX_BODY_BYTES) {
            return response()->json(['success' => false, 'message' => 'Request body too large'], 413);
        }

        $validator = Validator::make($request->all(), [
            'server_id' => 'nullable|string|max:50',
            'online' => 'present|array|max:' . self::MAX_NAMES,
            'online.*' => 'string|max:50',
            'delivered' => 'nullable|array|max:' . self::MAX_REPORTS,
            'delivered.*.id' => 'required|integer|min:1',
            'delivered.*.username' => 'required|string|max:50',
            'deferred' => 'nullable|array|max:' . self::MAX_REPORTS,
            'deferred.*.id' => 'required|integer|min:1',
            'deferred.*.username' => 'required|string|max:50',
            'deferred.*.reason' => 'nullable|string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid request: ' . $validator->errors()->first(),
            ], 422);
        }

        $data = $validator->validated();
        $world = $data['server_id'] ?? null;
        $delivered = $data['delivered'] ?? [];
        $deferred = $data['deferred'] ?? [];
        $onlineKeys = array_values(array_unique(array_filter(array_map(
            fn ($name) => AccountStorageItem::key((string) $name),
            $data['online']
        ))));

        try {
            $result = DB::transaction(function () use ($delivered, $deferred, $onlineKeys, $world) {
                $acked = array_merge(
                    $this->applyDelivered($delivered, $world),
                    $this->applyDeferred($deferred)
                );

                $rows = $onlineKeys
                    ? AccountStorageItem::pending()
                        ->whereIn('username_key', $onlineKeys)
                        ->orderBy('id')
                        ->limit(self::BATCH_LIMIT + 1)
                        ->lockForUpdate()
                        ->get(['id', 'username', 'item_id', 'amount', 'note'])
                    : collect();

                $more = $rows->count() > self::BATCH_LIMIT;
                $rows = $rows->take(self::BATCH_LIMIT);

                if ($rows->isNotEmpty()) {
                    AccountStorageItem::whereIn('id', $rows->pluck('id'))->update([
                        'sent_count' => DB::raw('sent_count + 1'),
                        'last_sent_at' => now(),
                    ]);
                }

                return [
                    'acked' => array_values(array_unique($acked)),
                    'items' => $rows->map(fn (AccountStorageItem $row) => [
                        'id' => $row->id,
                        'username' => $row->username,
                        'item_id' => $row->item_id,
                        'amount' => $row->amount,
                        'note' => $row->note,
                    ])->values()->all(),
                    'more' => $more,
                ];
            });
        } catch (\Throwable $e) {
            Log::error('Account Storage sync failed: ' . $e->getMessage());

            return response()->json(['success' => false, 'message' => 'Sync failed'], 500);
        }

        // For the admin page: countdown to the next sync, "not syncing" warning, online tags. One small upsert; a
        // failure here must not fail the sync (the reports above are already saved).
        try {
            AccountStorageSyncStatus::record($world, self::NEXT_SYNC, $onlineKeys, count($result['items']), count($delivered));
        } catch (\Throwable $e) {
            Log::warning('Account Storage: could not record the sync status: ' . $e->getMessage());
        }

        if ($delivered || $deferred || $result['items']) {
            Log::info('Account Storage sync', [
                'world' => $world,
                'online' => count($onlineKeys),
                'delivered' => count($delivered),
                'deferred' => count($deferred),
                'sent' => count($result['items']),
            ]);
        }

        return response()->json([
            'success' => true,
            'acked' => $result['acked'],
            'items' => $result['items'],
            'more' => $result['more'],
            'next_sync' => self::NEXT_SYNC,
        ]);
    }

    /**
     * Marks reported rows delivered. A cancelled row becomes delivered too (the player really got it; its cancel
     * fields stay, so the admin page shows "delivered after cancel"). Every reported id is acked, also unknown or
     * already delivered ones, so the game server stops resending it; a name that doesn't match the row is logged.
     *
     * @return int[] acked ids
     */
    private function applyDelivered(array $reports, ?string $world): array
    {
        if (!$reports) {
            return [];
        }

        $ids = array_map(fn ($r) => (int) $r['id'], $reports);
        $rows = AccountStorageItem::whereIn('id', $ids)->lockForUpdate()->get(['id', 'username_key', 'status', 'cancelled_at'])->keyBy('id');
        $toMark = [];

        foreach ($reports as $report) {
            $id = (int) $report['id'];
            $row = $rows->get($id);

            if (!$row) {
                Log::warning('Account Storage: delivered report for an unknown row', ['id' => $id, 'username' => $report['username']]);
                continue;
            }
            if ($row->username_key !== AccountStorageItem::key($report['username'])) {
                Log::warning('Account Storage: delivered report with a different player', [
                    'id' => $id, 'row_player' => $row->username_key, 'reported' => $report['username'],
                ]);
                continue;
            }
            if ($row->status === AccountStorageItem::STATUS_DELIVERED) {
                continue; // a resent report; already recorded
            }
            if ($row->status === AccountStorageItem::STATUS_CANCELLED) {
                Log::warning('Account Storage: row delivered after it was cancelled', ['id' => $id, 'username' => $report['username']]);
            }
            $toMark[] = $id;
        }

        if ($toMark) {
            AccountStorageItem::whereIn('id', $toMark)
                ->whereIn('status', [AccountStorageItem::STATUS_PENDING, AccountStorageItem::STATUS_CANCELLED])
                ->update([
                    'status' => AccountStorageItem::STATUS_DELIVERED,
                    'delivered_at' => now(),
                    'delivered_world' => $world,
                    'deferred_reason' => null,
                ]);
        }

        return $ids;
    }

    /**
     * Records why the game server could not give rows (e.g. "full": no inventory or bank space). They stay pending
     * and come back on the next sync.
     *
     * @return int[] acked ids
     */
    private function applyDeferred(array $reports): array
    {
        if (!$reports) {
            return [];
        }

        $byReason = [];
        foreach ($reports as $report) {
            $reason = substr((string) ($report['reason'] ?? 'unknown'), 0, 50) ?: 'unknown';
            $byReason[$reason][(int) $report['id']] = AccountStorageItem::key($report['username']);
        }

        foreach ($byReason as $reason => $rows) {
            foreach (array_unique($rows) as $key) {
                $ids = array_keys(array_filter($rows, fn ($k) => $k === $key));
                AccountStorageItem::pending()
                    ->whereIn('id', $ids)
                    ->where('username_key', $key)
                    ->update(['deferred_reason' => $reason, 'deferred_at' => now()]);
            }
        }

        return array_map(fn ($r) => (int) $r['id'], $reports);
    }
}
