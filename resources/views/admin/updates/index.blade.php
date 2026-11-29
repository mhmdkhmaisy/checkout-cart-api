@extends('admin.layout')

@section('title', 'Updates Management - Aragon RSPS Admin')

@section('header', 'Updates Management')

@section('content')
<div class="mb-6 flex justify-between items-center">
    <h2 class="text-2xl font-bold text-dragon-silver">All Updates</h2>
    <div class="flex gap-3">
        <button onclick="openNotifyModal()" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-colors">
            <i class="fab fa-discord mr-2"></i> Notify Client Update
        </button>
        <button type="button" onclick="openImportModal()" class="px-4 py-2 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg transition-colors">
            <i class="fas fa-file-import mr-2"></i> Import Update
        </button>
        <a href="{{ route('admin.updates.create') }}" class="px-4 py-2 bg-dragon-red hover:bg-dragon-red-bright text-white rounded-lg transition-colors">
            <i class="fas fa-plus mr-2"></i> Create Update
        </a>
    </div>
</div>

@if(session('success'))
    <div class="mb-6 p-4 bg-green-600 text-green-100 rounded-lg flex items-center justify-between">
        <div>
            <i class="fas fa-check-circle mr-2"></i>
            {{ session('success') }}
        </div>
    </div>
@endif

@if(session('error'))
    <div class="mb-6 p-4 bg-red-600 text-red-100 rounded-lg flex items-center justify-between">
        <div>
            <i class="fas fa-exclamation-circle mr-2"></i>
            {{ session('error') }}
        </div>
    </div>
@endif

<div class="bg-dragon-surface border border-dragon-border rounded-lg shadow-lg overflow-hidden">
    @if($updates->count() > 0)
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-dragon-black border-b border-dragon-border">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-dragon-red uppercase tracking-wider">ID</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-dragon-red uppercase tracking-wider">Title</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-dragon-red uppercase tracking-wider">Status</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-dragon-red uppercase tracking-wider">Type</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-dragon-red uppercase tracking-wider">Published</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold text-dragon-red uppercase tracking-wider">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-dragon-border">
                    @foreach($updates as $update)
                        <tr class="hover:bg-dragon-black transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-dragon-silver">{{ $update->id }}</td>
                            <td class="px-6 py-4 text-sm text-dragon-silver">
                                {{ $update->title }}
                                @if($update->attached_to_update_id)
                                    <br><span class="text-xs text-dragon-silver-dark">
                                        <i class="fas fa-link"></i> Attached to: {{ $update->attachedToUpdate->title ?? 'Unknown' }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <div class="flex flex-wrap gap-1">
                                    @if($update->is_pinned)
                                        <span class="px-2 py-1 bg-red-600 text-white rounded text-xs font-semibold">
                                            <i class="fas fa-thumbtack"></i> Pinned
                                        </span>
                                    @endif
                                    @if($update->is_featured)
                                        <span class="px-2 py-1 bg-yellow-600 text-white rounded text-xs font-semibold">
                                            <i class="fas fa-star"></i> Featured
                                        </span>
                                    @endif
                                    @if(!$update->is_published)
                                        <span class="px-2 py-1 bg-gray-600 text-white rounded text-xs font-semibold">
                                            <i class="fas fa-file"></i> Draft
                                        </span>
                                    @endif
                                    @if($update->discordPosts->isNotEmpty())
                                        @php $lastPost = $update->discordPosts->sortByDesc('last_sent_at')->first(); @endphp
                                        <span class="px-2 py-1 bg-indigo-600 text-white rounded text-xs font-semibold"
                                              title="{{ $update->discordPosts->map(fn ($p) => ($p->webhook->name ?? 'Webhook') . ': ' . $p->last_sent_at->format('M d, Y H:i'))->implode(' | ') }}">
                                            <i class="fab fa-discord"></i> {{ $lastPost->last_sent_at->format('M d') }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                @if($update->attached_to_update_id)
                                    <span class="px-2 py-1 bg-purple-600 text-white rounded text-xs font-semibold">Hotfix</span>
                                @elseif($update->client_update)
                                    <span class="px-2 py-1 bg-blue-600 text-white rounded text-xs font-semibold">Client Update</span>
                                @else
                                    <span class="px-2 py-1 bg-green-600 text-white rounded text-xs font-semibold">Regular</span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-dragon-silver-dark">
                                {{ $update->created_at->format('M d, Y H:i') }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('updates.show', $update->slug) }}" 
                                       target="_blank"
                                       class="px-3 py-1 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-red hover:text-white rounded transition-colors"
                                       title="View">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <a href="{{ route('admin.updates.edit', $update) }}" 
                                       class="px-3 py-1 bg-blue-600 hover:bg-blue-700 text-white rounded transition-colors"
                                       title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <div class="inline-flex">
                                        <form action="{{ route('admin.updates.send-to-discord', $update) }}"
                                              method="POST"
                                              class="inline"
                                              id="discordLiveForm-{{ $update->id }}"
                                              data-posted="{{ $update->discordPosts->isNotEmpty() ? $update->discordPosts->sortByDesc('last_sent_at')->first()->last_sent_at->format('M d, Y H:i') : '' }}"
                                              data-update-title="{{ $update->title }}"
                                              onsubmit="return handleLiveSend(this);">
                                            @csrf
                                            <input type="hidden" name="mode" value="new">
                                            <button type="submit"
                                                    class="px-3 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-l transition-colors"
                                                    title="Send to Discord (live webhooks)">
                                                <i class="fab fa-discord"></i>
                                            </button>
                                        </form>
                                        <button type="button"
                                                class="px-2 py-1 bg-indigo-700 hover:bg-indigo-800 text-white rounded-r border-l border-indigo-900 transition-colors"
                                                title="More Discord options"
                                                data-update-id="{{ $update->id }}"
                                                data-update-title="{{ $update->title }}"
                                                onclick="openDiscordMenu(this)">
                                            <i class="fas fa-caret-down text-xs"></i>
                                        </button>
                                    </div>
                                    <form action="{{ route('admin.updates.destroy', $update) }}" 
                                          method="POST" 
                                          class="inline" 
                                          onsubmit="return confirm('Are you sure you want to delete this update?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" 
                                                class="px-3 py-1 bg-red-600 hover:bg-red-700 text-white rounded transition-colors"
                                                title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if($updates->hasPages())
            <div class="px-6 py-4 border-t border-dragon-border">
                {{ $updates->links() }}
            </div>
        @endif
    @else
        <div class="p-12 text-center">
            <i class="fas fa-newspaper text-6xl text-dragon-border mb-4"></i>
            <p class="text-dragon-silver-dark text-lg">No updates created yet.</p>
            <a href="{{ route('admin.updates.create') }}" class="mt-4 inline-block px-6 py-2 bg-dragon-red hover:bg-dragon-red-bright text-white rounded-lg transition-colors">
                <i class="fas fa-plus mr-2"></i> Create Your First Update
            </a>
        </div>
    @endif
</div>

<div id="notifyModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center">
    <div class="bg-dragon-surface border border-dragon-border rounded-lg shadow-xl max-w-md w-full mx-4">
        <div class="px-6 py-4 border-b border-dragon-border">
            <h3 class="text-xl font-bold text-dragon-silver">
                <i class="fab fa-discord text-indigo-400 mr-2"></i>
                Notify Client Update
            </h3>
        </div>
        <form id="notifyForm" method="POST" action="">
            @csrf
            <div class="px-6 py-4">
                <p class="text-dragon-silver-dark mb-4">
                    Send a Discord notification to remind players to update their client or refresh their launcher.
                </p>
                <div class="mb-4">
                    <label for="role_id" class="block text-sm font-medium text-dragon-silver mb-2">
                        Discord Role ID (Optional)
                    </label>
                    <input type="text" 
                           name="role_id" 
                           id="role_id" 
                           class="w-full px-4 py-2 bg-dragon-black border border-dragon-border rounded-lg text-dragon-silver focus:border-dragon-red focus:outline-none"
                           placeholder="e.g., 123456789012345678">
                    <p class="text-xs text-dragon-silver-dark mt-1">
                        Enter a role ID to mention that role. Leave empty for no ping.
                    </p>
                </div>
                <div class="p-3 bg-dragon-black rounded-lg border border-dragon-border">
                    <p class="text-sm text-dragon-silver-dark mb-2">Preview:</p>
                    <p class="text-sm text-dragon-silver">
                        <strong>Client Update Available!</strong><br>
                        Please make sure to download the new client or refresh your launcher to be able to see the latest content added to Aragon.
                        <span id="rolePreview" class="text-indigo-400"></span>
                    </p>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-dragon-border flex justify-end gap-3">
                <button type="button" onclick="closeNotifyModal()" class="px-4 py-2 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-colors">
                    <i class="fab fa-discord mr-2"></i> Send Notification
                </button>
            </div>
        </form>
    </div>
</div>

<div id="discordMenu" class="hidden fixed z-50 w-60 bg-dragon-surface border border-dragon-border rounded-lg shadow-xl py-1">
    <a id="discordMenuPreview" href="#" target="_blank" onclick="closeDiscordMenu()" class="block w-full text-left px-4 py-2 text-sm text-dragon-silver hover:bg-dragon-black">
        <i class="fas fa-eye text-dragon-silver-dark mr-2"></i> Preview Discord post
    </a>
    <button type="button" onclick="discordMenuSendLive()" class="w-full text-left px-4 py-2 text-sm text-dragon-silver hover:bg-dragon-black">
        <i class="fab fa-discord text-indigo-400 mr-2"></i> Send to live webhooks
    </button>
    <button type="button" onclick="openTestWebhookModal()" class="w-full text-left px-4 py-2 text-sm text-dragon-silver hover:bg-dragon-black">
        <i class="fas fa-vial text-yellow-400 mr-2"></i> Send to test webhook…
    </button>
    <div class="border-t border-dragon-border my-1"></div>
    <a id="discordMenuExport" href="#" onclick="closeDiscordMenu()" class="block w-full text-left px-4 py-2 text-sm text-dragon-silver hover:bg-dragon-black">
        <i class="fas fa-file-export text-green-400 mr-2"></i> Export as JSON
    </a>
</div>

<div id="resendModal" class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center">
    <div class="bg-dragon-surface border border-dragon-border rounded-lg shadow-xl max-w-lg w-full mx-4">
        <div class="px-6 py-4 border-b border-dragon-border">
            <h3 class="text-xl font-bold text-dragon-silver">
                <i class="fab fa-discord text-indigo-400 mr-2"></i>
                Already posted to Discord
            </h3>
            <p class="text-sm text-dragon-silver-dark mt-1">
                <span id="resendTitle" class="text-dragon-silver"></span> was last posted on <span id="resendDate" class="text-dragon-silver"></span>.
            </p>
        </div>
        <div class="px-6 py-4 space-y-3">
            <label class="flex items-start gap-3 p-3 rounded-lg border border-dragon-border hover:bg-dragon-black cursor-pointer">
                <input type="radio" name="resend_mode" value="edit" checked class="mt-1">
                <span>
                    <span class="block text-dragon-silver font-semibold">Update the existing post <span class="text-xs text-green-400 font-normal">recommended</span></span>
                    <span class="block text-sm text-dragon-silver-dark">Edits the messages already in the channel; the post stays where it is and keeps its reactions. If the new version needs more messages than before, it is deleted and re-posted instead.</span>
                </span>
            </label>
            <label class="flex items-start gap-3 p-3 rounded-lg border border-dragon-border hover:bg-dragon-black cursor-pointer">
                <input type="radio" name="resend_mode" value="repost" class="mt-1">
                <span>
                    <span class="block text-dragon-silver font-semibold">Delete and re-post</span>
                    <span class="block text-sm text-dragon-silver-dark">Removes the old messages and posts fresh ones at the bottom of the channel. Reactions on the old post are lost.</span>
                </span>
            </label>
            <label class="flex items-start gap-3 p-3 rounded-lg border border-dragon-border hover:bg-dragon-black cursor-pointer">
                <input type="radio" name="resend_mode" value="new" class="mt-1">
                <span>
                    <span class="block text-dragon-silver font-semibold">Post a new copy</span>
                    <span class="block text-sm text-dragon-silver-dark">Leaves the old post as it is and posts another one. The old post can no longer be edited from here.</span>
                </span>
            </label>
        </div>
        <div class="px-6 py-4 border-t border-dragon-border flex justify-between items-center gap-3">
            <a id="resendPreview" href="#" target="_blank" class="text-sm text-indigo-400 hover:underline"><i class="fas fa-eye mr-1"></i> Preview</a>
            <div class="flex gap-3">
                <button type="button" onclick="closeResendModal()" class="px-4 py-2 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="button" onclick="confirmResend()" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-colors">
                    <i class="fab fa-discord mr-2"></i> Send
                </button>
            </div>
        </div>
    </div>
</div>

<div id="testWebhookModal"class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center">
    <div class="bg-dragon-surface border border-dragon-border rounded-lg shadow-xl max-w-lg w-full mx-4">
        <div class="px-6 py-4 border-b border-dragon-border">
            <h3 class="text-xl font-bold text-dragon-silver">
                <i class="fas fa-vial text-yellow-400 mr-2"></i>
                Send to Test Webhook
            </h3>
            <p class="text-sm text-dragon-silver-dark mt-1">Update: <span id="testWebhookUpdateTitle" class="text-dragon-silver"></span></p>
        </div>
        <form id="testWebhookForm" method="POST" action="">
            @csrf
            <input type="hidden" name="test_update_id" id="testWebhookUpdateId" value="{{ old('test_update_id') }}">
            <input type="hidden" id="testWebhookUpdateTitleOld" value="{{ old('test_update_title') }}" name="test_update_title">
            <div class="px-6 py-4">
                <p class="text-dragon-silver-dark text-sm mb-4">
                    Sends this update exactly as the live button would, but only to the webhook below.
                    The saved live webhooks are not used, and the URL is not saved on the server.
                </p>

                @error('webhook_url')
                    <div class="mb-3 p-3 bg-red-600 text-red-100 rounded-lg text-sm">
                        <i class="fas fa-exclamation-circle mr-1"></i> {{ $message }}
                    </div>
                @enderror

                <label for="testWebhookUrl" class="block text-sm font-medium text-dragon-silver mb-2">Discord webhook URL</label>
                <input type="url"
                       name="webhook_url"
                       id="testWebhookUrl"
                       value="{{ old('webhook_url') }}"
                       required
                       autocomplete="off"
                       spellcheck="false"
                       class="w-full px-4 py-2 bg-dragon-black border border-dragon-border rounded-lg text-dragon-silver font-mono text-xs focus:border-dragon-red focus:outline-none"
                       placeholder="https://discord.com/api/webhooks/123456789/abcdef...">

                <label class="flex items-center mt-3 text-sm text-dragon-silver-dark">
                    <input type="checkbox" id="testWebhookRemember" class="mr-2 rounded bg-dragon-black border-dragon-border">
                    Remember this webhook in this browser
                </label>
            </div>
            <div class="px-6 py-4 border-t border-dragon-border flex justify-end gap-3">
                <button type="button" onclick="closeTestWebhookModal()" class="px-4 py-2 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 bg-yellow-600 hover:bg-yellow-700 text-white rounded-lg transition-colors">
                    <i class="fas fa-paper-plane mr-2"></i> Send test
                </button>
            </div>
        </form>
    </div>
</div>

<div id="importModal"class="fixed inset-0 bg-black bg-opacity-50 z-50 hidden flex items-center justify-center">
    <div class="bg-dragon-surface border border-dragon-border rounded-lg shadow-xl max-w-3xl w-full mx-4 max-h-[90vh] flex flex-col">
        <div class="px-6 py-4 border-b border-dragon-border flex items-center justify-between">
            <h3 class="text-xl font-bold text-dragon-silver">
                <i class="fas fa-file-import text-dragon-red mr-2"></i>
                Import Update from JSON
            </h3>
            <button type="button" onclick="closeImportModal()" class="text-dragon-silver-dark hover:text-dragon-silver" title="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <form id="importForm" method="POST" action="{{ route('admin.updates.import') }}" class="flex flex-col min-h-0">
            @csrf
            <div class="px-6 py-4 overflow-y-auto">
                <p class="text-dragon-silver-dark text-sm mb-3">
                    Paste an update as JSON with a <code class="text-dragon-red">title</code> and a <code class="text-dragon-red">blocks</code> array
                    (or <code class="text-dragon-red">content: { blocks: [...] }</code>). See <strong>UPDATE_SYSTEM_GUIDE.md</strong> for the format.
                    Imports are saved as a <strong>draft</strong> unless the JSON sets <code class="text-dragon-red">"is_published": true</code>.
                </p>

                <div id="importError" class="mb-3 p-3 bg-red-600 text-red-100 rounded-lg text-sm {{ session('import_error') ? '' : 'hidden' }}">
                    <i class="fas fa-exclamation-circle mr-1"></i>
                    <span id="importErrorText">{{ session('import_error') }}</span>
                </div>

                <div class="flex flex-wrap items-center gap-3 mb-3">
                    <label class="px-3 py-1.5 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg text-sm cursor-pointer transition-colors">
                        <i class="fas fa-folder-open mr-1"></i> Load .json file
                        <input type="file" id="importFile" accept=".json,application/json" class="hidden">
                    </label>
                    <button type="button" onclick="insertImportExample()" class="px-3 py-1.5 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg text-sm transition-colors">
                        <i class="fas fa-code mr-1"></i> Insert example
                    </button>
                    <button type="button" onclick="formatImportJson()" class="px-3 py-1.5 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg text-sm transition-colors">
                        <i class="fas fa-align-left mr-1"></i> Format
                    </button>
                    <span id="importSummary" class="text-xs text-dragon-silver-dark"></span>
                </div>

                <textarea name="import_json"
                          id="importJson"
                          rows="18"
                          spellcheck="false"
                          class="w-full px-4 py-3 bg-dragon-black border border-dragon-border rounded-lg text-dragon-silver font-mono text-xs focus:border-dragon-red focus:outline-none"
                          placeholder='{ "title": "My Update", "blocks": [ ... ] }'>{{ old('import_json') }}</textarea>
            </div>
            <div class="px-6 py-4 border-t border-dragon-border flex justify-end gap-3">
                <button type="button" onclick="closeImportModal()" class="px-4 py-2 bg-dragon-black border border-dragon-border text-dragon-silver hover:bg-dragon-border rounded-lg transition-colors">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 bg-dragon-red hover:bg-dragon-red-bright text-white rounded-lg transition-colors">
                    <i class="fas fa-file-import mr-2"></i> Import
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function openNotifyModal() {
    @if($updates->count() > 0)
        const latestUpdate = @json($updates->first());
        document.getElementById('notifyForm').action = '{{ url("admin/updates") }}/' + latestUpdate.id + '/notify-client-update';
    @else
        alert('No updates available to notify about.');
        return;
    @endif
    document.getElementById('notifyModal').classList.remove('hidden');
}

function closeNotifyModal() {
    document.getElementById('notifyModal').classList.add('hidden');
    document.getElementById('role_id').value = '';
    document.getElementById('rolePreview').textContent = '';
}

document.getElementById('role_id').addEventListener('input', function() {
    const roleId = this.value.trim();
    const preview = document.getElementById('rolePreview');
    if (roleId) {
        preview.textContent = ' @Role';
    } else {
        preview.textContent = '';
    }
});

document.getElementById('notifyModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeNotifyModal();
    }
});

// ── Send to Discord dropdown + test webhook modal ───────────────────
const TEST_WEBHOOK_STORAGE_KEY = 'aragon.updates.testWebhook';
const TEST_WEBHOOK_ACTION = @json(route('admin.updates.send-to-discord-test', ['update' => '__ID__']));
const DISCORD_PREVIEW_URL = @json(route('admin.updates.discord-preview', ['update' => '__ID__']));
const EXPORT_URL = @json(route('admin.updates.export', ['update' => '__ID__']));
let discordMenuUpdate = null;
let resendForm = null;

// Live send: never posted → confirm and post; already posted → ask how to re-send.
function handleLiveSend(form) {
    if (!form.dataset.posted) {
        form.querySelector('input[name="mode"]').value = 'new';
        return confirm('Send this update to all live Discord webhooks?');
    }
    resendForm = form;
    const id = form.id.replace('discordLiveForm-', '');
    document.getElementById('resendTitle').textContent = form.dataset.updateTitle || 'This update';
    document.getElementById('resendDate').textContent = form.dataset.posted;
    document.getElementById('resendPreview').href = DISCORD_PREVIEW_URL.replace('__ID__', id);
    document.querySelector('input[name="resend_mode"][value="edit"]').checked = true;
    document.getElementById('resendModal').classList.remove('hidden');
    return false;
}

function closeResendModal() {
    document.getElementById('resendModal').classList.add('hidden');
}

function confirmResend() {
    if (!resendForm) return;
    const mode = document.querySelector('input[name="resend_mode"]:checked').value;
    resendForm.querySelector('input[name="mode"]').value = mode;
    closeResendModal();
    resendForm.submit(); // submit() skips onsubmit, so the dialog does not open again
}

document.getElementById('resendModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closeResendModal();
    }
});

function openDiscordMenu(button) {
    const menu = document.getElementById('discordMenu');
    if (!menu.classList.contains('hidden') && discordMenuUpdate && discordMenuUpdate.button === button) {
        closeDiscordMenu();
        return;
    }
    discordMenuUpdate = { id: button.dataset.updateId, title: button.dataset.updateTitle, button: button };
    document.getElementById('discordMenuPreview').href = DISCORD_PREVIEW_URL.replace('__ID__', button.dataset.updateId);
    document.getElementById('discordMenuExport').href = EXPORT_URL.replace('__ID__', button.dataset.updateId);

    // Fixed position next to the arrow, so the table's horizontal scroll cannot clip it.
    menu.classList.remove('hidden');
    const rect = button.getBoundingClientRect();
    const left = Math.min(rect.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8);
    let top = rect.bottom + 4;
    if (top + menu.offsetHeight > window.innerHeight - 8) {
        top = rect.top - menu.offsetHeight - 4;
    }
    menu.style.left = Math.max(8, left) + 'px';
    menu.style.top = top + 'px';
}

function closeDiscordMenu() {
    document.getElementById('discordMenu').classList.add('hidden');
}

function discordMenuSendLive() {
    closeDiscordMenu();
    const form = discordMenuUpdate && document.getElementById('discordLiveForm-' + discordMenuUpdate.id);
    if (form && handleLiveSend(form)) {
        form.submit();
    }
}

function openTestWebhookModal(updateId, updateTitle) {
    closeDiscordMenu();
    const id = updateId || (discordMenuUpdate && discordMenuUpdate.id);
    const title = updateTitle || (discordMenuUpdate && discordMenuUpdate.title) || '';
    if (!id) return;

    document.getElementById('testWebhookForm').action = TEST_WEBHOOK_ACTION.replace('__ID__', id);
    document.getElementById('testWebhookUpdateId').value = id;
    document.getElementById('testWebhookUpdateTitleOld').value = title;
    document.getElementById('testWebhookUpdateTitle').textContent = title;

    const input = document.getElementById('testWebhookUrl');
    const saved = localStorage.getItem(TEST_WEBHOOK_STORAGE_KEY);
    if (!input.value && saved) {
        input.value = saved;
    }
    document.getElementById('testWebhookRemember').checked = !!saved;

    document.getElementById('testWebhookModal').classList.remove('hidden');
    input.focus();
    input.select();
}

function closeTestWebhookModal() {
    document.getElementById('testWebhookModal').classList.add('hidden');
}

document.getElementById('testWebhookForm').addEventListener('submit', function () {
    const url = document.getElementById('testWebhookUrl').value.trim();
    if (document.getElementById('testWebhookRemember').checked) {
        localStorage.setItem(TEST_WEBHOOK_STORAGE_KEY, url);
    } else {
        localStorage.removeItem(TEST_WEBHOOK_STORAGE_KEY);
    }
});

document.getElementById('testWebhookModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closeTestWebhookModal();
    }
});

document.addEventListener('click', function (e) {
    const menu = document.getElementById('discordMenu');
    if (!menu.classList.contains('hidden') && !menu.contains(e.target) && !e.target.closest('[data-update-id]')) {
        closeDiscordMenu();
    }
});
window.addEventListener('scroll', closeDiscordMenu, true);
window.addEventListener('resize', closeDiscordMenu);
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
        closeDiscordMenu();
        closeTestWebhookModal();
        closeResendModal();
    }
});

@if($errors->has('webhook_url') && old('test_update_id'))
    openTestWebhookModal(@json(old('test_update_id')), @json(old('test_update_title')));
@endif

// ── Import Update modal ─────────────────────────────────────────────
const IMPORT_EXAMPLE = {
    title: "Example Update",
    category: "Game Update",
    author: "Aragon Team",
    excerpt: "A short summary shown on cards and the API.",
    is_published: false,
    blocks: [
        {
            type: "custom_section",
            data: {
                title: "New Content",
                tag: "NEW",
                color: "orange",
                children: [
                    { type: "paragraph", data: { text: "## Highlights\n- **Bold** item\n- Item with `code`\n  - Nested item\nA closing line in *italics*." } },
                    { type: "image", data: { url: "/assets/updates/example.png", caption: "Image caption" } }
                ]
            }
        }
    ]
};

function openImportModal() {
    document.getElementById('importModal').classList.remove('hidden');
    updateImportSummary();
    document.getElementById('importJson').focus();
}

function closeImportModal() {
    document.getElementById('importModal').classList.add('hidden');
}

function showImportError(message) {
    document.getElementById('importErrorText').textContent = message;
    document.getElementById('importError').classList.toggle('hidden', !message);
}

function insertImportExample() {
    const textarea = document.getElementById('importJson');
    if (textarea.value.trim() && !confirm('Replace the current JSON with the example?')) {
        return;
    }
    textarea.value = JSON.stringify(IMPORT_EXAMPLE, null, 2);
    showImportError('');
    updateImportSummary();
}

function formatImportJson() {
    const textarea = document.getElementById('importJson');
    try {
        textarea.value = JSON.stringify(JSON.parse(textarea.value), null, 2);
        showImportError('');
    } catch (err) {
        showImportError('Invalid JSON: ' + err.message);
    }
}

function updateImportSummary() {
    const summary = document.getElementById('importSummary');
    const raw = document.getElementById('importJson').value.trim();
    if (!raw) { summary.textContent = ''; return; }
    try {
        const data = JSON.parse(raw);
        const blocks = data.blocks || (data.content && data.content.blocks) || [];
        const sections = blocks.filter(b => b && (b.type === 'custom_section' || b.type === 'patch_notes_section')).length;
        summary.textContent = `✔ "${data.title || '(no title)'}" — ${blocks.length} block(s), ${sections} section(s)`;
        summary.className = 'text-xs text-green-400';
    } catch (err) {
        summary.textContent = '✖ Not valid JSON yet';
        summary.className = 'text-xs text-red-400';
    }
}

document.getElementById('importJson').addEventListener('input', updateImportSummary);

document.getElementById('importFile').addEventListener('change', function () {
    const file = this.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = function (e) {
        document.getElementById('importJson').value = e.target.result;
        showImportError('');
        formatImportJson();
        updateImportSummary();
    };
    reader.readAsText(file);
    this.value = '';
});

document.getElementById('importForm').addEventListener('submit', function (e) {
    let data;
    try {
        data = JSON.parse(document.getElementById('importJson').value);
    } catch (err) {
        e.preventDefault();
        showImportError('Invalid JSON: ' + err.message);
        return;
    }
    if (!data || typeof data !== 'object' || Array.isArray(data) || !data.title) {
        e.preventDefault();
        showImportError('The JSON must be an object with a "title".');
        return;
    }
    const blocks = data.blocks || (data.content && data.content.blocks);
    if (!Array.isArray(blocks) || blocks.length === 0) {
        e.preventDefault();
        showImportError('The JSON must contain a non-empty "blocks" array.');
    }
});

document.getElementById('importModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closeImportModal();
    }
});

@if(session('import_error'))
    openImportModal();
@endif
</script>
@endpush
