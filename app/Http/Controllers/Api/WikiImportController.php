<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Wiki\WikiImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/wiki/import: the game's wiki data export script sends its bundle here (spec in the remaster repo,
 * docs/wiki/api/wiki-data-export.md). The bundle is stored as a draft; an owner publishes it in
 * /admin/wiki/imports.
 */
class WikiImportController extends Controller
{
    public function store(Request $request, WikiImporter $importer): JsonResponse
    {
        $token = (string) config('wiki.import_token');
        $given = (string) $request->bearerToken();
        if ($token === '' || $given === '' || !hash_equals($token, $given)) {
            Log::warning('Wiki import refused: missing or wrong token', ['ip' => $request->ip()]);

            return response()->json(['error' => 'Unauthorized'], 401);
        }

        $max = (int) config('wiki.max_bundle_bytes');
        $body = $request->getContent();
        if ($body === '') {
            // Also what PHP leaves when the body is over post_max_size.
            return response()->json(['errors' => ['The body is empty (or larger than the server\'s post_max_size).']], 422);
        }

        if (str_contains(strtolower((string) $request->header('Content-Encoding')), 'gzip')) {
            $body = @gzdecode($body, $max + 1);
            if ($body === false) {
                return response()->json(['errors' => ['The body is not valid gzip, or is larger than ' . $this->mb($max) . ' uncompressed.']], 422);
            }
        }
        if (strlen($body) > $max) {
            return response()->json(['errors' => ['The bundle is larger than ' . $this->mb($max) . '.']], 422);
        }

        $result = $importer->import($body, 'api');

        return match ($result['status']) {
            'invalid' => response()->json(['errors' => $result['errors']], 422),
            'unchanged' => response()->json(['importId' => $result['import']->id, 'status' => 'unchanged'], 200),
            default => response()->json([
                'importId' => $result['import']->id,
                'status' => 'draft',
                'changes' => $result['changes'],
            ], 201),
        };
    }

    private function mb(int $bytes): string
    {
        return round($bytes / 1048576) . ' MB';
    }
}
