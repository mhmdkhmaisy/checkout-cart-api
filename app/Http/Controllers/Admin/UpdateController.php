<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Update;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use App\Helpers\UpdateRenderer;
use App\Services\DiscordWebhookService;
use App\Services\Updates\DiscordUpdateFormatter;
use App\Services\Updates\DiscordWebhookSender;
use App\Services\Updates\UpdateDiscordPublisher;

class UpdateController extends Controller
{
    protected $discordWebhook;
    protected DiscordWebhookSender $discordSender;

    public function __construct(DiscordWebhookService $discordWebhook, DiscordWebhookSender $discordSender)
    {
        $this->discordWebhook = $discordWebhook;
        $this->discordSender = $discordSender;
    }
    public function index(Request $request)
    {
        $query = Update::query();
        
        // Search
        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('content', 'like', "%{$search}%")
                  ->orWhere('excerpt', 'like', "%{$search}%");
            });
        }
        
        // Filter by status
        if ($request->filled('status')) {
            $status = $request->input('status');
            if ($status === 'published') {
                $query->where('is_published', true);
            } elseif ($status === 'draft') {
                $query->where('is_published', false);
            } elseif ($status === 'featured') {
                $query->where('is_featured', true);
            } elseif ($status === 'pinned') {
                $query->where('is_pinned', true);
            }
        }
        
        // Filter by category
        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }
        
        // Sort by pinned first, then created_at
        $updates = $query->with(['attachedToUpdate', 'discordPosts.webhook'])
                         ->orderBy('is_pinned', 'desc')
                         ->orderBy('created_at', 'desc')
                         ->paginate(20);
        
        // Get statistics
        $stats = [
            'total' => Update::count(),
            'published' => Update::where('is_published', true)->count(),
            'draft' => Update::where('is_published', false)->count(),
            'featured' => Update::where('is_featured', true)->count(),
            'pinned' => Update::where('is_pinned', true)->count(),
        ];
        
        // Get categories for filter
        $categories = Update::whereNotNull('category')
                            ->distinct()
                            ->pluck('category')
                            ->filter();
        
        return view('admin.updates.index', compact('updates', 'stats', 'categories'));
    }

    public function create()
    {
        return view('admin.updates.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'excerpt' => 'nullable|string|max:500',
            'featured_image' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
            'author' => 'nullable|string|max:100',
            'meta_description' => 'nullable|string|max:160',
            'client_update' => 'boolean',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'is_pinned' => 'boolean',
            'published_at' => 'nullable|date',
            'attached_to_update_id' => 'nullable|exists:updates,id',
        ]);

        $validated['client_update'] = $request->has('client_update');
        $validated['is_published'] = $request->has('is_published');
        $validated['is_featured'] = $request->has('is_featured');
        $validated['is_pinned'] = $request->has('is_pinned');

        $update = Update::create($validated);

        return redirect()->route('admin.updates.index')
            ->with('success', 'Update created successfully.');
    }

    /**
     * Block types the editor/renderer understand. Sections may only appear at the top level.
     */
    private const IMPORT_BLOCK_TYPES = [
        'header', 'paragraph', 'list', 'code', 'image', 'alert', 'callout', 'table',
        'separator', 'osrs_header', 'quote', 'delimiter', 'raw',
        'patch_notes_section', 'custom_section',
    ];

    private const IMPORT_SECTION_TYPES = ['patch_notes_section', 'custom_section'];

    /**
     * Import an update from pasted JSON.
     *
     * Accepted shape:
     * {
     *   "title": "Required",
     *   "excerpt" | "category" | "author" | "featured_image" | "meta_description": optional strings,
     *   "client_update" | "is_published" | "is_featured" | "is_pinned": optional booleans (is_published defaults to false),
     *   "published_at": optional date,
     *   "blocks": [ ... ]            // or "content": { "blocks": [ ... ] }
     * }
     */
    public function import(Request $request)
    {
        $request->validate([
            'import_json' => 'required|string',
        ]);

        $fail = fn (string $message) => redirect()->route('admin.updates.index')
            ->withInput()
            ->with('import_error', $message);

        $payload = json_decode($request->input('import_json'), true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($payload) || array_is_list($payload)) {
            return $fail('Invalid JSON: ' . (json_last_error() !== JSON_ERROR_NONE ? json_last_error_msg() : 'expected a JSON object.'));
        }

        // Accept "blocks" at the root, or "content" as an object / JSON string containing "blocks".
        $blocks = $payload['blocks'] ?? null;
        if ($blocks === null && isset($payload['content'])) {
            $content = is_string($payload['content']) ? json_decode($payload['content'], true) : $payload['content'];
            $blocks = is_array($content) ? ($content['blocks'] ?? null) : null;
        }

        $validator = \Illuminate\Support\Facades\Validator::make($payload, [
            'title' => 'required|string|max:255',
            'excerpt' => 'nullable|string|max:500',
            'featured_image' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
            'author' => 'nullable|string|max:100',
            'meta_description' => 'nullable|string|max:160',
            'client_update' => 'nullable|boolean',
            'is_published' => 'nullable|boolean',
            'is_featured' => 'nullable|boolean',
            'is_pinned' => 'nullable|boolean',
            'published_at' => 'nullable|date',
        ]);

        if ($validator->fails()) {
            return $fail(implode(' ', $validator->errors()->all()));
        }

        if (!is_array($blocks) || empty($blocks) || !array_is_list($blocks)) {
            return $fail('The JSON must contain a non-empty "blocks" array (or "content": { "blocks": [...] }).');
        }

        $blockError = $this->validateImportBlocks($blocks, 'blocks', true);
        if ($blockError) {
            return $fail($blockError);
        }

        $update = Update::create([
            'title' => $payload['title'],
            'content' => json_encode(['blocks' => $blocks], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'excerpt' => $payload['excerpt'] ?? null,
            'featured_image' => $payload['featured_image'] ?? null,
            'category' => $payload['category'] ?? null,
            'author' => $payload['author'] ?? null,
            'meta_description' => $payload['meta_description'] ?? null,
            'client_update' => (bool) ($payload['client_update'] ?? false),
            'is_published' => (bool) ($payload['is_published'] ?? false),
            'is_featured' => (bool) ($payload['is_featured'] ?? false),
            'is_pinned' => (bool) ($payload['is_pinned'] ?? false),
            'published_at' => $payload['published_at'] ?? null,
        ]);

        return redirect()->route('admin.updates.index')
            ->with('success', "Update \"{$update->title}\" imported successfully" . ($update->is_published ? '.' : ' as a draft. Review it, then publish.'));
    }

    /**
     * Download an update as JSON in the import format, so it can be re-imported (here or on another site).
     * is_published is always false and published_at is left out, so a re-import lands as an undated draft
     * instead of a second live copy.
     */
    public function export(Update $update)
    {
        $content = json_decode($update->content ?? '', true);
        $blocks = is_array($content) && isset($content['blocks']) && is_array($content['blocks']) ? $content['blocks'] : [];

        $payload = [
            'title' => $update->title,
            'excerpt' => $update->excerpt,
            'category' => $update->category,
            'author' => $update->author,
            'featured_image' => $update->featured_image,
            'meta_description' => $update->meta_description,
            'client_update' => (bool) $update->client_update,
            'is_published' => false,
            'is_featured' => (bool) $update->is_featured,
            'is_pinned' => (bool) $update->is_pinned,
            'blocks' => $blocks,
        ];

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $filename = ($update->slug ?: 'update-' . $update->id) . '.json';

        return response($json, 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Returns an error message for the first invalid block, or null if all blocks are valid.
     */
    private function validateImportBlocks(array $blocks, string $path, bool $allowSections): ?string
    {
        foreach ($blocks as $i => $block) {
            $at = "{$path}[{$i}]";

            if (!is_array($block) || !isset($block['type']) || !is_string($block['type'])) {
                return "{$at} must be an object with a \"type\" string.";
            }

            $type = $block['type'];
            if (!in_array($type, self::IMPORT_BLOCK_TYPES, true)) {
                return "{$at} has unknown type \"{$type}\". Allowed: " . implode(', ', self::IMPORT_BLOCK_TYPES) . '.';
            }

            if (isset($block['data']) && !is_array($block['data'])) {
                return "{$at}.data must be an object.";
            }

            if (in_array($type, self::IMPORT_SECTION_TYPES, true)) {
                if (!$allowSections) {
                    return "{$at}: sections cannot be nested inside other sections.";
                }

                $children = $block['data']['children'] ?? [];
                if (!is_array($children) || !array_is_list($children)) {
                    return "{$at}.data.children must be an array of blocks.";
                }

                $childError = $this->validateImportBlocks($children, "{$at}.data.children", false);
                if ($childError) {
                    return $childError;
                }
            }
        }

        return null;
    }

    public function edit(Update $update)
    {
        return view('admin.updates.edit', compact('update'));
    }

    public function update(Request $request, Update $update)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'excerpt' => 'nullable|string|max:500',
            'featured_image' => 'nullable|string|max:500',
            'category' => 'nullable|string|max:100',
            'author' => 'nullable|string|max:100',
            'meta_description' => 'nullable|string|max:160',
            'client_update' => 'boolean',
            'is_published' => 'boolean',
            'is_featured' => 'boolean',
            'is_pinned' => 'boolean',
            'published_at' => 'nullable|date',
            'attached_to_update_id' => 'nullable|exists:updates,id',
        ]);

        $validated['client_update'] = $request->has('client_update');
        $validated['is_published'] = $request->has('is_published');
        $validated['is_featured'] = $request->has('is_featured');
        $validated['is_pinned'] = $request->has('is_pinned');

        $update->update($validated);

        return redirect()->route('admin.updates.index')
            ->with('success', 'Update updated successfully.');
    }

    public function destroy(Update $update)
    {
        $update->delete();

        return redirect()->route('admin.updates.index')
            ->with('success', 'Update deleted successfully.');
    }
    
    public function togglePublish(Update $update)
    {
        $update->is_published = !$update->is_published;
        if ($update->is_published && empty($update->published_at)) {
            $update->published_at = now();
        }
        $update->save();
        
        $status = $update->is_published ? 'published' : 'unpublished';
        return redirect()->back()->with('success', "Update {$status} successfully.");
    }
    
    public function toggleFeatured(Update $update)
    {
        $update->is_featured = !$update->is_featured;
        $update->save();
        
        $status = $update->is_featured ? 'marked as featured' : 'unmarked as featured';
        return redirect()->back()->with('success', "Update {$status} successfully.");
    }
    
    public function togglePinned(Update $update)
    {
        $update->is_pinned = !$update->is_pinned;
        $update->save();
        
        $status = $update->is_pinned ? 'pinned' : 'unpinned';
        return redirect()->back()->with('success', "Update {$status} successfully.");
    }
    
    public function uploadImage(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120'
        ]);
        
        $file = $request->file('image');
        $filename = time() . '_' . uniqid() . '.' . $file->getClientOriginalExtension();
        
        $uploadsPath = public_path('assets/updates');
        if (!file_exists($uploadsPath)) {
            mkdir($uploadsPath, 0755, true);
        }
        
        $file->move($uploadsPath, $filename);
        
        $url = '/assets/updates/' . $filename;
        
        return response()->json([
            'success' => true,
            'url' => $url
        ]);
    }

    /**
     * Sends the update to one webhook typed in the admin (for testing), not the saved live webhooks.
     * The URL is not stored or logged.
     */
    public function sendToDiscordTest(Request $request, Update $update)
    {
        $request->validate([
            'webhook_url' => [
                'required',
                'string',
                'max:300',
                'regex:#^https://(?:(?:ptb|canary)\.)?discord(?:app)?\.com/api/(?:v\d+/)?webhooks/\d+/[\w-]+$#',
            ],
        ], [
            'webhook_url.regex' => 'That is not a Discord webhook URL (https://discord.com/api/webhooks/<id>/<token>).',
        ]);

        try {
            $messages = $this->buildDiscordMessages($update);
            @set_time_limit(300);

            $sent = 0;
            try {
                foreach ($messages as $payload) {
                    $this->discordSender->send($request->input('webhook_url'), $payload);
                    $sent++;
                }
            } catch (\Exception $e) {
                return redirect()->back()->with('error', "Test webhook failed after {$sent} of " . count($messages) . " message(s): " . $e->getMessage());
            }

            return redirect()->back()->with('success', "Update sent to the test webhook (" . count($messages) . " message(s)). The live webhooks were not used.");
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to send to the test webhook: ' . $e->getMessage());
        }
    }

    /**
     * Sends the update to every live webhook. mode: new (post a copy), edit (change the earlier
     * post in place) or repost (delete the earlier post and post again); see UpdateDiscordPublisher.
     */
    public function sendToDiscord(Request $request, Update $update, UpdateDiscordPublisher $publisher)
    {
        $mode = $request->input('mode', 'new');
        if (!in_array($mode, UpdateDiscordPublisher::MODES, true)) {
            return redirect()->back()->with('error', 'Unknown send mode.');
        }

        $webhooks = $this->discordWebhook->getActiveWebhooks('update.published');

        if ($webhooks->isEmpty()) {
            return redirect()->back()->with('error', 'No active Discord webhooks configured for update notifications. Please add a webhook in the Webhook Management section.');
        }

        try {
            $messages = $this->buildDiscordMessages($update);

            // A long post with many images can take a while to send one message at a time.
            @set_time_limit(300);

            $done = [];
            $errors = [];
            $verbs = ['sent' => 'posted', 'edited' => 'edited in place', 'reposted' => 're-posted'];

            foreach ($webhooks as $webhook) {
                try {
                    $result = $publisher->publish($update, $webhook, $messages, $mode);
                    $line = "{$webhook->name}: {$verbs[$result['action']]} ({$result['messages']} message(s))";
                    if ($result['notes']) {
                        $line .= ', ' . implode('; ', $result['notes']);
                    }
                    $done[] = $line;
                } catch (\Exception $e) {
                    $errors[] = "{$webhook->name}: " . $e->getMessage();
                }
            }

            if ($done) {
                $message = 'Discord: ' . implode(' | ', $done) . '.';
                if ($errors) {
                    $message .= ' Failed: ' . implode(' | ', $errors);
                }
                return redirect()->back()->with('success', $message);
            }

            return redirect()->back()->with('error', 'Failed to send to all webhooks: ' . implode(' | ', $errors));
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to send to Discord: ' . $e->getMessage());
        }
    }

    /**
     * Shows the Discord messages the saved version of an update would be sent as. Sends nothing.
     */
    public function discordPreview(Update $update)
    {
        $messages = $this->buildDiscordMessages($update);
        $posts = $update->discordPosts()->with('webhook')->get();

        return view('admin.updates.discord-preview', compact('update', 'messages', 'posts'));
    }

    public function notifyClientUpdate(Request $request, Update $update)
    {
        $request->validate([
            'role_id' => 'nullable|string|max:50'
        ]);

        $webhooks = $this->discordWebhook->getActiveWebhooks('update.published');
        
        if ($webhooks->isEmpty()) {
            return redirect()->back()->with('error', 'No active Discord webhooks configured. Please add a webhook in the Webhook Management section.');
        }

        try {
            $roleId = $request->input('role_id');
            $roleMention = $roleId ? "<@&{$roleId}>" : '';
            
            $message = "🔔 **Client Update Available!**\n\n";
            $message .= "Please make sure to download the new client or refresh your launcher to be able to see the latest content added to Aragon.";
            
            if ($roleMention) {
                $message .= "\n\n{$roleMention}";
            }
            
            $sentCount = 0;
            $errors = [];
            
            foreach ($webhooks as $webhook) {
                try {
                    $payload = [
                        'content' => $message,
                    ];
                    
                    if ($roleId) {
                        $payload['allowed_mentions'] = [
                            'parse' => [],
                            'roles' => [$roleId]
                        ];
                    } else {
                        $payload['allowed_mentions'] = [
                            'parse' => []
                        ];
                    }
                    
                    $this->discordSender->send($webhook->url, $payload);
                    $sentCount++;
                } catch (\Exception $e) {
                    $errors[] = "Failed to send to {$webhook->name}: " . $e->getMessage();
                }
            }
            
            if ($sentCount > 0) {
                $message = "Client update notification sent to {$sentCount} Discord webhook(s) successfully!";
                if (!empty($errors)) {
                    $message .= " Some webhooks failed: " . implode(', ', $errors);
                }
                return redirect()->back()->with('success', $message);
            } else {
                return redirect()->back()->with('error', 'Failed to send to all webhooks: ' . implode(', ', $errors));
            }
            
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to send notification: ' . $e->getMessage());
        }
    }

    /**
     * The ordered webhook payloads for an update (see DiscordUpdateFormatter).
     */
    private function buildDiscordMessages(Update $update): array
    {
        $content = json_decode($update->content, true);
        $blocks = is_array($content) && is_array($content['blocks'] ?? null) ? $content['blocks'] : [];

        return (new DiscordUpdateFormatter())->build($blocks, [
            'title' => $update->title,
            'category' => $update->category,
            'author' => $update->author,
            'url' => route('updates.show', $update->slug),
            'base_url' => url('/'),
        ]);
    }
}
