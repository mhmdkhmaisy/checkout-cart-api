<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Update;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use App\Helpers\UpdateRenderer;
use App\Services\DiscordWebhookService;

class UpdateController extends Controller
{
    protected $discordWebhook;

    public function __construct(DiscordWebhookService $discordWebhook)
    {
        $this->discordWebhook = $discordWebhook;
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
        $updates = $query->with(['attachedToUpdate'])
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

        return redirect()->route('admin.updates.edit', $update)
            ->with('success', "Update \"{$update->title}\" imported successfully" . ($update->is_published ? '.' : ' as a draft. Review it, then publish.'));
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

    public function sendToDiscord(Update $update)
    {
        $webhooks = $this->discordWebhook->getActiveWebhooks('update.published');
        
        if ($webhooks->isEmpty()) {
            return redirect()->back()->with('error', 'No active Discord webhooks configured for update notifications. Please add a webhook in the Webhook Management section.');
        }

        try {
            $content = json_decode($update->content, true);
            $updateUrl = route('updates.show', $update->slug);
            
            $headerMessage = "📢 **New Update: {$update->title}**\n";
            
            if ($update->category) {
                $headerMessage .= "**Category:** {$update->category}\n";
            }
            
            if ($update->author) {
                $headerMessage .= "**Author:** {$update->author}\n";
            }
            
            $sentCount = 0;
            $errors = [];
            
            foreach ($webhooks as $webhook) {
                try {
                    $headerSent = $this->sendDiscordMessageWithRetry($webhook->url, ['content' => $headerMessage]);
                    if (!$headerSent) {
                        throw new \Exception('Failed to send header message');
                    }
                    
                    $contentSent = $this->sendContentBlocksToDiscord($content, $webhook->url);
                    if (!$contentSent) {
                        throw new \Exception('Failed to send content blocks - footer not sent to maintain order');
                    }
                    
                    $footerMessage = "🔗 **Read full update:** {$updateUrl}";
                    $footerSent = $this->sendDiscordMessageWithRetry($webhook->url, ['content' => $footerMessage]);
                    if (!$footerSent) {
                        throw new \Exception('Failed to send footer message');
                    }
                    
                    $sentCount++;
                } catch (\Exception $e) {
                    $errors[] = "Failed to send to {$webhook->name}: " . $e->getMessage();
                }
            }
            
            if ($sentCount > 0) {
                $message = "Update sent to {$sentCount} Discord webhook(s) successfully!";
                if (!empty($errors)) {
                    $message .= " Some webhooks failed: " . implode(', ', $errors);
                }
                return redirect()->back()->with('success', $message);
            } else {
                return redirect()->back()->with('error', 'Failed to send to all webhooks: ' . implode(', ', $errors));
            }
            
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Failed to send to Discord: ' . $e->getMessage());
        }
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
                    
                    $success = $this->sendDiscordMessageWithRetry($webhook->url, $payload);
                    if (!$success) {
                        throw new \Exception('Failed to send notification after retries');
                    }
                    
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

    private function sendContentBlocksToDiscord($content, $webhookUrl, &$textBuffer = ''): bool
    {
        if (!$content || !isset($content['blocks'])) {
            return true;
        }

        foreach ($content['blocks'] as $block) {
            $success = $this->processBlockForDiscord($block, $webhookUrl, $textBuffer);
            if (!$success) {
                return false;
            }
        }
        
        // Send any remaining text
        if (trim($textBuffer)) {
            $messages = $this->splitDiscordMessage($textBuffer);
            foreach ($messages as $msg) {
                $success = $this->sendDiscordMessageWithRetry($webhookUrl, ['content' => $msg]);
                if (!$success) {
                    return false;
                }
            }
            $textBuffer = '';
        }
        
        return true;
    }

    private function sendDiscordMessageWithRetry($webhookUrl, $payload, $maxRetries = 3)
    {
        $attempt = 0;
        
        while ($attempt < $maxRetries) {
            $attempt++;
            
            try {
                $response = Http::timeout(10)->post($webhookUrl, $payload);
                
                if ($response->successful()) {
                    usleep(350000);
                    return true;
                }
                
                if ($response->status() === 429) {
                    $retryAfter = $response->header('Retry-After');
                    $waitTime = $retryAfter ? (float)$retryAfter * 1000000 : 1000000;
                    usleep((int)min($waitTime, 5000000));
                    continue;
                }
                
                usleep(500000);
            } catch (\Exception $e) {
                usleep(500000);
            }
        }
        
        return false;
    }

    private function processBlockForDiscord($block, $webhookUrl, &$textBuffer): bool
    {
        $type = $block['type'] ?? 'paragraph';
        $data = $block['data'] ?? [];
        
        // Handle blocks with nested children (custom_section, patch_notes_section) as embeds
        if (in_array($type, ['custom_section', 'patch_notes_section'])) {
            // Flush any accumulated text before sending the embed
            if (trim($textBuffer)) {
                $messages = $this->splitDiscordMessage($textBuffer);
                foreach ($messages as $msg) {
                    $success = $this->sendDiscordMessageWithRetry($webhookUrl, ['content' => $msg]);
                    if (!$success) {
                        return false;
                    }
                }
                $textBuffer = '';
            }
            
            // Create and send section as embed
            return $this->sendSectionAsEmbed($block, $webhookUrl);
        }
        
        // Handle images - flush buffer first, then send image
        if ($type === 'image') {
            // Send accumulated text
            if (trim($textBuffer)) {
                $messages = $this->splitDiscordMessage($textBuffer);
                foreach ($messages as $msg) {
                    $success = $this->sendDiscordMessageWithRetry($webhookUrl, ['content' => $msg]);
                    if (!$success) {
                        return false;
                    }
                }
                $textBuffer = '';
            }
            
            // Send image
            $imageUrl = $data['url'] ?? $data['file']['url'] ?? '';
            if ($imageUrl) {
                if (!str_starts_with($imageUrl, 'http')) {
                    $imageUrl = url($imageUrl);
                }
                $caption = $data['caption'] ?? '';
                $imageMessage = $imageUrl;
                if ($caption) {
                    $imageMessage .= "\n*" . strip_tags($caption) . "*";
                }
                return $this->sendDiscordMessageWithRetry($webhookUrl, ['content' => $imageMessage]);
            }
            return true;
        }
        
        // Handle tables - send as separate message
        if ($type === 'table') {
            // Send accumulated text first
            if (trim($textBuffer)) {
                $messages = $this->splitDiscordMessage($textBuffer);
                foreach ($messages as $msg) {
                    $success = $this->sendDiscordMessageWithRetry($webhookUrl, ['content' => $msg]);
                    if (!$success) {
                        return false;
                    }
                }
                $textBuffer = '';
            }
            
            // Send table
            $tableText = $this->formatTableForDiscord($data);
            if ($tableText) {
                return $this->sendDiscordMessageWithRetry($webhookUrl, ['content' => $tableText]);
            }
            return true;
        }
        
        // All other blocks - accumulate as text
        $blockText = $this->convertBlockToDiscord($block);
        if ($blockText) {
            $textBuffer .= ($textBuffer ? "\n\n" : '') . $blockText;
        }
        return true;
    }

    private function sendSectionAsEmbed($block, $webhookUrl): bool
    {
        $type = $block['type'] ?? 'paragraph';
        $data = $block['data'] ?? [];
        
        // Determine section title and color
        if ($type === 'custom_section') {
            $title = $data['title'] ?? 'Section';
            $tag = $data['tag'] ?? '';
            $sectionTitle = $tag ? "[$tag] $title" : $title;
            $color = 5814783; // Blue color
        } else {
            $sectionTitle = "🔧 PATCH NOTES";
            $color = 15158332; // Red color
        }
        
        $children = $data['children'] ?? [];
        $description = '';
        $currentFieldContent = '';
        $images = [];
        
        foreach ($children as $child) {
            $childType = $child['type'] ?? 'paragraph';
            $childData = $child['data'] ?? [];
            
            // Collect images to display in embeds
            if ($childType === 'image') {
                // Flush current field content
                if (trim($currentFieldContent)) {
                    $description .= ($description ? "\n\n" : '') . trim($currentFieldContent);
                    $currentFieldContent = '';
                }
                
                // Store image for later
                $imageUrl = $childData['url'] ?? $childData['file']['url'] ?? '';
                if ($imageUrl && !str_starts_with($imageUrl, 'http')) {
                    $imageUrl = url($imageUrl);
                }
                if ($imageUrl) {
                    $caption = $childData['caption'] ?? '';
                    $images[] = [
                        'url' => $imageUrl,
                        'caption' => $caption
                    ];
                }
                continue;
            }
            
            // Handle tables in embeds
            if ($childType === 'table') {
                // Flush current content
                if (trim($currentFieldContent)) {
                    $description .= ($description ? "\n\n" : '') . trim($currentFieldContent);
                    $currentFieldContent = '';
                }
                
                // Add table as field
                $tableContent = $this->formatTableForEmbed($childData);
                if ($tableContent && strlen($description . $tableContent) < 4000) {
                    $description .= ($description ? "\n\n" : '') . $tableContent;
                }
                continue;
            }
            
            // Regular text content
            $childText = $this->convertBlockToDiscord($child);
            if ($childText) {
                $currentFieldContent .= ($currentFieldContent ? "\n\n" : '') . $childText;
            }
        }
        
        // Add remaining content to description
        if (trim($currentFieldContent)) {
            $description .= ($description ? "\n\n" : '') . trim($currentFieldContent);
        }
        
        // Truncate description if too long
        if (strlen($description) > 4000) {
            $description = substr($description, 0, 3997) . '...';
        }
        
        // Send main embed with first image
        $embed = [
            'title' => $sectionTitle,
            'description' => $description ?: 'No content',
            'color' => $color
        ];
        
        // Add first image to the main embed
        if (!empty($images)) {
            $firstImage = array_shift($images);
            $embed['image'] = ['url' => $firstImage['url']];
            if ($firstImage['caption']) {
                $embed['footer'] = ['text' => strip_tags($firstImage['caption'])];
            }
        }
        
        $success = $this->sendDiscordMessageWithRetry($webhookUrl, ['embeds' => [$embed]]);
        if (!$success) {
            return false;
        }
        
        // Send additional images as separate embeds
        foreach ($images as $img) {
            $imageEmbed = [
                'color' => $color,
                'image' => ['url' => $img['url']]
            ];
            if ($img['caption']) {
                $imageEmbed['description'] = '*' . strip_tags($img['caption']) . '*';
            }
            $success = $this->sendDiscordMessageWithRetry($webhookUrl, ['embeds' => [$imageEmbed]]);
            if (!$success) {
                return false;
            }
        }
        
        return true;
    }

    private function formatTableForEmbed($data)
    {
        $content = $data['content'] ?? [];
        $withHeadings = $data['withHeadings'] ?? false;
        
        if (empty($content)) {
            return '';
        }
        
        $tableText = "```\n";
        
        foreach ($content as $rowIndex => $row) {
            $cells = array_map(function($cell) {
                return str_pad(strip_tags($cell ?? ''), 15);
            }, $row);
            
            $tableText .= implode(' | ', $cells) . "\n";
            
            if ($withHeadings && $rowIndex === 0) {
                $tableText .= str_repeat('-', count($row) * 18) . "\n";
            }
        }
        
        $tableText .= "```";
        return $tableText;
    }

    private function formatTableForDiscord($data)
    {
        $content = $data['content'] ?? [];
        $withHeadings = $data['withHeadings'] ?? false;
        
        if (empty($content)) {
            return '';
        }
        
        $tableText = "📊 **Table:**\n```\n";
        
        foreach ($content as $rowIndex => $row) {
            $cells = array_map(function($cell) {
                return str_pad(strip_tags($cell ?? ''), 20);
            }, $row);
            
            $tableText .= implode(' | ', $cells) . "\n";
            
            if ($withHeadings && $rowIndex === 0) {
                $tableText .= str_repeat('-', count($row) * 23) . "\n";
            }
        }
        
        $tableText .= "```";
        return $tableText;
    }


    private function splitDiscordMessage($message, $limit = 1900)
    {
        if (strlen($message) <= $limit) {
            return [$message];
        }
        
        $messages = [];
        $lines = explode("\n", $message);
        $current = '';
        
        foreach ($lines as $line) {
            if (strlen($current . "\n" . $line) > $limit) {
                if ($current) {
                    $messages[] = $current;
                    $current = $line;
                } else {
                    // Single line is too long, split it
                    $messages[] = substr($line, 0, $limit);
                    $current = substr($line, $limit);
                }
            } else {
                $current .= ($current ? "\n" : '') . $line;
            }
        }
        
        if ($current) {
            $messages[] = $current;
        }
        
        return $messages;
    }

    private function convertContentToDiscord($content)
    {
        if (!$content || !isset($content['blocks'])) {
            return '';
        }

        $output = [];
        
        foreach ($content['blocks'] as $block) {
            $blockText = $this->convertBlockToDiscord($block);
            if ($blockText) {
                $output[] = $blockText;
            }
        }

        return implode("\n\n", $output);
    }

    private function formatParagraphForDiscord($text)
    {
        if (empty($text)) {
            return '';
        }

        $lines = explode("\n", $text);
        $output = [];
        $listStack = [];

        foreach ($lines as $line) {
            $trimmedLine = ltrim($line);
            $indentLevel = (strlen($line) - strlen($trimmedLine)) / 2; // Assuming 2 spaces per indent

            // Check for markdown heading (# H1, ## H2, ### H3)
            if (preg_match('/^(#{1,3})\s+(.+)$/', $trimmedLine, $matches)) {
                // Flush any pending list items
                if (!empty($listStack)) {
                    $output[] = implode("\n", $listStack);
                    $listStack = [];
                }

                $level = strlen($matches[1]);
                $headingText = $matches[2];
                $prefix = str_repeat('#', $level);
                $output[] = "$prefix **$headingText**";
            }
            // Check for list items (- or *)
            elseif (preg_match('/^([-*])\s+(.*)$/', $trimmedLine, $matches)) {
                $itemContent = $matches[2];


                // Add proper indentation for nested items
                $prefix = str_repeat('  ', (int)$indentLevel) . '• ';
                $listStack[] = $prefix . $itemContent;
            } else {
                // Flush any pending list items
                if (!empty($listStack)) {
                    $output[] = implode("\n", $listStack);
                    $listStack = [];
                }

                // Regular line
                if (trim($line) !== '') {
                    $output[] = $line;
                }
            }
        }

        // Flush remaining list items
        if (!empty($listStack)) {
            $output[] = implode("\n", $listStack);
        }

        return implode("\n\n", $output);
    }

    private function convertBlockToDiscord($block)
    {
        $type = $block['type'] ?? 'paragraph';
        $data = $block['data'] ?? [];

        switch($type) {
            case 'header':
                $level = $data['level'] ?? 2;
                $text = $data['text'] ?? '';
                $prefix = str_repeat('#', min($level, 3));
                return "$prefix **$text**";

            case 'paragraph':
                $text = $data['text'] ?? '';
                return $this->formatParagraphForDiscord($text);

            case 'list':
                $items = $data['items'] ?? [];
                $style = $data['style'] ?? 'unordered';
                $listText = [];
                foreach ($items as $index => $item) {
                    if ($style === 'ordered') {
                        $listText[] = ($index + 1) . ". $item";
                    } else {
                        $listText[] = "• $item";
                    }
                }
                return implode("\n", $listText);

            case 'code':
                $code = $data['code'] ?? '';
                return "```\n$code\n```";

            case 'alert':
                $type = $data['type'] ?? 'info';
                $message = $data['message'] ?? '';
                $icons = [
                    'info' => 'ℹ️',
                    'warning' => '⚠️',
                    'success' => '✅',
                    'danger' => '❌'
                ];
                $icon = $icons[$type] ?? 'ℹ️';
                return "$icon **Alert:** $message";

            case 'callout':
                $title = $data['title'] ?? '';
                $message = $data['message'] ?? '';
                $type = $data['type'] ?? 'info';
                $icons = [
                    'info' => 'ℹ️',
                    'tip' => '💡',
                    'warning' => '⚠️',
                    'important' => '❗',
                    'new' => '✨'
                ];
                $icon = $icons[$type] ?? 'ℹ️';
                return "$icon **$title**\n$message";

            case 'osrs_header':
                $header = $data['header'] ?? '';
                $subheader = $data['subheader'] ?? '';
                $text = "**>>> $header**";
                if ($subheader) {
                    $text .= "\n*$subheader*";
                }
                return $text;

            case 'patch_notes_section':
            case 'custom_section':
                // Sections with children are handled recursively in processBlockForDiscord
                return '';

            case 'separator':
                // Return empty for separators - they're handled contextually
                return '';

            case 'image':
                // Images are handled separately in processBlockForDiscord
                return '';

            case 'table':
                // Tables are handled separately in processBlockForDiscord
                return '';

            case 'quote':
                $text = $data['text'] ?? '';
                $caption = $data['caption'] ?? '';
                $alignment = $data['alignment'] ?? 'left';
                
                $quoteText = "> " . str_replace("\n", "\n> ", $text);
                if ($caption) {
                    $quoteText .= "\n— *$caption*";
                }
                return $quoteText;

            case 'delimiter':
                return "✦ ✦ ✦";

            case 'raw':
                return $data['html'] ?? '';

            default:
                return '';
        }
    }
}
