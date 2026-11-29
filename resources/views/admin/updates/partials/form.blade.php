{{--
    Update editor, shared by create.blade.php and edit.blade.php.
    $update: the Update being edited, or null when creating.
--}}
@php
    $editing = $update !== null;
    // After a failed save, show what was submitted (blocks included), not the saved version.
    $hasOld = !empty(session()->getOldInput());
    $checked = fn (string $key, bool $default) => $hasOld ? (bool) old($key) : $default;
    $initialContent = null;
    if (old('content')) {
        $initialContent = json_decode(old('content'), true);
    } elseif ($editing) {
        $initialContent = json_decode($update->content, true);
    }
    $hotfixTargets = \App\Models\Update::whereNull('attached_to_update_id')
        ->when($editing, fn ($q) => $q->where('id', '!=', $update->id))
        ->orderBy('created_at', 'desc')->take(50)->get();
    $field = 'w-full bg-dragon-black border border-dragon-border text-dragon-silver rounded-lg px-4 py-2 focus:border-dragon-red focus:ring-1 focus:ring-dragon-red';
@endphp

<div class="mb-6">
    <a href="{{ route('admin.updates.index') }}" class="inline-flex items-center px-4 py-2 bg-dragon-surface border border-dragon-border text-dragon-silver rounded-lg hover:bg-dragon-red hover:text-white transition-colors">
        <i class="fas fa-arrow-left mr-2"></i> Back to Updates
    </a>
</div>

<div class="bg-dragon-surface border border-dragon-border rounded-lg shadow-lg">
    <div class="p-6">
        <form id="updateForm" action="{{ $editing ? route('admin.updates.update', $update) : route('admin.updates.store') }}" method="POST">
            @csrf
            @if($editing)
                @method('PUT')
            @endif

            <div class="mb-6">
                <label for="title" class="block text-dragon-silver font-semibold mb-2">
                    Title <span class="text-dragon-red">*</span>
                </label>
                <input type="text" class="{{ $field }} @error('title') border-red-500 @enderror"
                       id="title" name="title" value="{{ old('title', $update?->title) }}" required>
                @if($editing)
                    <p class="text-sm text-dragon-silver-dark mt-1">Slug: <code class="text-dragon-red">{{ $update->slug }}</code> (auto-generated)</p>
                @else
                    <p class="text-sm text-dragon-silver-dark mt-1">The slug will be auto-generated from the title</p>
                @endif
                @error('title')
                    <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="mb-6">
                <label class="block text-dragon-silver font-semibold mb-2">
                    Content Blocks <span class="text-dragon-red">*</span>
                </label>
                <p class="text-sm text-dragon-silver-dark mb-3">
                    Drag a block by its <i class="fas fa-grip-vertical"></i> handle, or use <i class="fas fa-arrow-up"></i> <i class="fas fa-arrow-down"></i>.
                    <i class="fas fa-plus"></i> inserts a block right below. Paste an image (Ctrl+V) or drop image files to add them below the selected block.
                </p>

                <div id="blockEditor" class="space-y-3 block-container"></div>

                <div id="addBlockButtons" class="mt-4 flex flex-wrap gap-2">
                    @foreach([
                        ['header', 'fa-heading', 'Header'], ['paragraph', 'fa-paragraph', 'Paragraph'], ['list', 'fa-list', 'List'],
                        ['code', 'fa-code', 'Code'], ['alert', 'fa-exclamation-triangle', 'Alert'], ['image', 'fa-image', 'Image'],
                        ['callout', 'fa-lightbulb', 'Callout'], ['table', 'fa-table', 'Table'], ['separator', 'fa-minus', 'Separator'],
                        ['osrs_header', 'fa-font', 'OSRS Header'], ['patch_notes_section', 'fa-wrench', 'Patch Notes Section'],
                        ['custom_section', 'fa-folder-open', 'Custom Section'],
                    ] as [$type, $icon, $label])
                        <button type="button" onclick="rootEditor?.addBlock('{{ $type }}', null, null, true)" class="px-3 py-2 bg-dragon-red hover:bg-dragon-red-bright text-white rounded-lg text-sm transition-colors">
                            <i class="fas {{ $icon }} mr-1"></i> Add {{ $label }}
                        </button>
                    @endforeach
                    <button type="button" onclick="pickImages(rootEditor, null)" class="px-3 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm transition-colors">
                        <i class="fas fa-images mr-1"></i> Add Images (several)
                    </button>
                    <button type="button" onclick="openAutoFillModal()" class="px-3 py-2 bg-green-600 hover:bg-green-700 text-white rounded-lg text-sm transition-colors">
                        <i class="fas fa-magic mr-1"></i> Auto-Fill from Text
                    </button>
                </div>

                <textarea name="content" id="contentJson" class="hidden"></textarea>
                @error('content')
                    <p class="text-red-500 text-sm mt-2">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                <div>
                    <label for="excerpt" class="block text-dragon-silver font-semibold mb-2">Excerpt (Optional)</label>
                    <textarea class="{{ $field }} @error('excerpt') border-red-500 @enderror" id="excerpt" name="excerpt" rows="3" maxlength="500">{{ old('excerpt', $update?->excerpt) }}</textarea>
                    <p class="text-sm text-dragon-silver-dark mt-1">Short summary (max 500 chars). Auto-generated if empty.</p>
                    @error('excerpt')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="meta_description" class="block text-dragon-silver font-semibold mb-2">SEO Meta Description (Optional)</label>
                    <textarea class="{{ $field }} @error('meta_description') border-red-500 @enderror" id="meta_description" name="meta_description" rows="3" maxlength="160">{{ old('meta_description', $update?->meta_description) }}</textarea>
                    <p class="text-sm text-dragon-silver-dark mt-1">For search engines (max 160 chars)</p>
                    @error('meta_description')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
                <div>
                    <label for="featured_image" class="block text-dragon-silver font-semibold mb-2">Featured Image URL (Optional)</label>
                    <input type="text" class="{{ $field }} @error('featured_image') border-red-500 @enderror" id="featured_image" name="featured_image" value="{{ old('featured_image', $update?->featured_image) }}">
                    <p class="text-sm text-dragon-silver-dark mt-1">Image for preview cards</p>
                    @error('featured_image')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="category" class="block text-dragon-silver font-semibold mb-2">Category (Optional)</label>
                    <input type="text" class="{{ $field }} @error('category') border-red-500 @enderror" id="category" name="category" value="{{ old('category', $update?->category) }}" placeholder="e.g., Game Update, Bugfix, Event">
                    @error('category')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="author" class="block text-dragon-silver font-semibold mb-2">Author (Optional)</label>
                    <input type="text" class="{{ $field }} @error('author') border-red-500 @enderror" id="author" name="author" value="{{ old('author', $update?->author) }}" placeholder="e.g., Admin Team">
                    @error('author')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="border-t border-dragon-border pt-6 mb-6">
                <h3 class="text-lg font-semibold text-dragon-silver mb-4">Update Type</h3>
                <div class="mb-6">
                    <label for="attached_to_update_id" class="block text-dragon-silver font-semibold mb-2">Hotfix - Attach to Existing Update (Optional)</label>
                    <select class="{{ $field }} @error('attached_to_update_id') border-red-500 @enderror" id="attached_to_update_id" name="attached_to_update_id">
                        <option value="">None - Regular Update</option>
                        @foreach($hotfixTargets as $target)
                            <option value="{{ $target->id }}" {{ old('attached_to_update_id', $update?->attached_to_update_id) == $target->id ? 'selected' : '' }}>{{ $target->title }}</option>
                        @endforeach
                    </select>
                    <p class="text-sm text-dragon-silver-dark mt-1">If this is a hotfix, select the update to attach it to. The hotfix will appear at the end of that update's page.</p>
                    @error('attached_to_update_id')
                        <p class="text-red-500 text-sm mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="border-t border-dragon-border pt-6 mb-6">
                <h3 class="text-lg font-semibold text-dragon-silver mb-4">Publishing Options</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach([
                        ['is_published', 'Publish immediately', 'Uncheck to save as draft', $editing ? $update->is_published : true, true],
                        ['client_update', 'Requires client update', 'Check if users need to download new client', $editing ? $update->client_update : false, false],
                        ['is_featured', 'Featured update', 'Highlight in listings', $editing ? $update->is_featured : false, false],
                        ['is_pinned', 'Pin to top', 'Always show first in list', $editing ? $update->is_pinned : false, false],
                    ] as [$name, $label, $help, $default, $bold])
                        <div>
                            <label class="flex items-center">
                                <input type="checkbox" class="w-5 h-5 text-dragon-red bg-dragon-black border-dragon-border rounded focus:ring-dragon-red"
                                       id="{{ $name }}" name="{{ $name }}" value="1" {{ $checked($name, (bool) $default) ? 'checked' : '' }}>
                                <span class="ml-2 text-dragon-silver {{ $bold ? 'font-semibold' : '' }}">{{ $label }}</span>
                            </label>
                            <p class="text-sm text-dragon-silver-dark mt-1 ml-7">{{ $help }}</p>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="px-6 py-2 bg-dragon-red hover:bg-dragon-red-bright text-white rounded-lg transition-colors">
                    <i class="fas fa-save mr-2"></i> {{ $editing ? 'Update' : 'Create Update' }}
                </button>
                <a href="{{ route('admin.updates.index') }}" class="px-6 py-2 bg-dragon-black border border-dragon-border text-dragon-silver rounded-lg hover:bg-dragon-surface transition-colors">Cancel</a>
                @if($editing)
                    <a href="{{ route('updates.show', $update->slug) }}" target="_blank" class="px-6 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition-colors">
                        <i class="fas fa-eye mr-2"></i> Preview
                    </a>
                    <a href="{{ route('admin.updates.discord-preview', $update) }}" target="_blank" class="px-6 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg transition-colors" title="Shows the saved version">
                        <i class="fab fa-discord mr-2"></i> Discord preview
                    </a>
                    <a href="{{ route('admin.updates.export', $update) }}" class="px-6 py-2 bg-dragon-black border border-dragon-border text-dragon-silver rounded-lg hover:bg-dragon-surface transition-colors" title="Downloads the saved version in the import format">
                        <i class="fas fa-file-export mr-2"></i> Export JSON
                    </a>
                @endif
            </div>
        </form>
    </div>
</div>

<!-- Insert-below menu (shared) -->
<div id="blockInsertMenu" class="hidden fixed z-50 w-56 max-h-80 overflow-y-auto bg-dragon-surface border border-dragon-border rounded-lg shadow-xl py-1"></div>

<!-- Multi-image picker (shared) -->
<input type="file" id="multiImageInput" accept="image/*" multiple class="hidden">

<!-- Auto-Fill Modal -->
<div id="autoFillModal" class="fixed inset-0 bg-black bg-opacity-75 flex items-center justify-center z-50 hidden">
    <div class="bg-dragon-surface border border-dragon-border rounded-lg shadow-2xl max-w-3xl w-full mx-4 max-h-[90vh] overflow-hidden flex flex-col">
        <div class="p-6 border-b border-dragon-border">
            <h3 class="text-xl font-bold text-dragon-silver">Auto-Fill from Text</h3>
            <p class="text-sm text-dragon-silver-dark mt-1">Paste formatted text with headers and items to automatically create blocks</p>
        </div>
        <div class="p-6 overflow-y-auto flex-1">
            <label class="block text-dragon-silver font-semibold mb-2">Paste Your Text</label>
            <textarea id="autoFillInput" class="w-full bg-dragon-black border border-dragon-border text-dragon-silver rounded-lg px-4 py-3 focus:border-dragon-red focus:ring-1 focus:ring-dragon-red font-mono text-sm" rows="15"
                      placeholder="**Yippe:**&#10;* Bonereaper Helm -> 100000&#10;* Bonereaper Body -> 100000&#10;&#10;---&#10;&#10;**Emerald Crab:**&#10;* Corrupt Helmet -> 110000&#10;* Corrupt Platebody -> 110000"></textarea>
            <div id="autoFillError" class="hidden mt-3 p-3 bg-red-900 bg-opacity-30 border border-red-700 rounded text-red-400 text-sm"></div>
            <div class="mt-3 p-3 bg-blue-900 bg-opacity-30 border border-blue-700 rounded text-blue-300 text-sm">
                <strong>Format Guide:</strong><br>
                • Headers: Start with <code>**</code> (e.g., <code>**Boss Name:**</code>)<br>
                • Items: Start with <code>*</code> or <code>-</code> (e.g., <code>* Item Name -> Price</code>)<br>
                • Separators: Use <code>---</code> between sections<br>
                • Price format: <code>Item Name -> 12345</code> (optional)
            </div>
        </div>
        <div class="p-6 border-t border-dragon-border flex gap-3">
            <button type="button" onclick="processAutoFill()" class="px-6 py-2 bg-dragon-red hover:bg-dragon-red-bright text-white rounded-lg transition-colors">
                <i class="fas fa-check mr-2"></i> Create Blocks
            </button>
            <button type="button" onclick="closeAutoFillModal()" class="px-6 py-2 bg-dragon-black border border-dragon-border text-dragon-silver rounded-lg hover:bg-dragon-surface transition-colors">Cancel</button>
        </div>
    </div>
</div>

<style>
.block-item { transition: box-shadow 0.2s ease, opacity 0.2s ease; }
.block-item:hover { box-shadow: 0 4px 12px rgba(212, 0, 0, 0.25); }
.block-item.dragging { opacity: 0.4; }
.block-item.is-selected { outline: 1px solid rgba(212, 0, 0, 0.6); }
.drag-handle { cursor: grab; padding: 0 2px; }
.drag-handle:active { cursor: grabbing; }
.drag-handle:hover { color: #d40000; }
.block-tool { color: #8b8f98; padding: 2px 5px; border-radius: 4px; }
.block-tool:hover { color: #fff; background: rgba(255, 255, 255, 0.08); }
.block-tool:disabled { opacity: 0.25; cursor: default; background: none; }
.block-container.file-over { outline: 2px dashed #6366f1; outline-offset: 4px; border-radius: 8px; }
.block-container > .empty-hint:not(:only-child) { display: none; }
.osrs-tag { font-family: 'Courier New', monospace; font-weight: bold; letter-spacing: 1px; image-rendering: pixelated; font-size: 11px; background: #1a1a1a; border: 2px solid #8b7355; padding: 2px 6px; color: #ff9040; text-shadow: 1px 1px 0px #000; }
</style>

<script>
// ── Helpers ─────────────────────────────────────────────────────────
// Escapes text for HTML text and attribute values (quotes included).
function escapeHtml(text) {
    return String(text ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

const SECTION_TYPES = ['patch_notes_section', 'custom_section'];
const BLOCK_TYPES = [
    { type: 'header', icon: 'fa-heading', label: 'Header' },
    { type: 'paragraph', icon: 'fa-paragraph', label: 'Paragraph' },
    { type: 'list', icon: 'fa-list', label: 'List' },
    { type: 'image', icon: 'fa-image', label: 'Image' },
    { type: 'table', icon: 'fa-table', label: 'Table' },
    { type: 'code', icon: 'fa-code', label: 'Code' },
    { type: 'callout', icon: 'fa-lightbulb', label: 'Callout' },
    { type: 'alert', icon: 'fa-exclamation-triangle', label: 'Alert' },
    { type: 'separator', icon: 'fa-minus', label: 'Separator' },
    { type: 'osrs_header', icon: 'fa-font', label: 'OSRS Header' },
    { type: 'patch_notes_section', icon: 'fa-wrench', label: 'Patch Notes Section' },
    { type: 'custom_section', icon: 'fa-folder-open', label: 'Custom Section' },
];
const UPLOAD_URL = @json(route('admin.updates.upload-image'));
const CSRF_TOKEN = @json(csrf_token());
const INITIAL_CONTENT = @json($initialContent);
const IS_NEW_UPDATE = @json(!$editing);

// Nested editors of sections, by section block id
const nestedEditors = new Map();
let rootEditor;
let draggingBlock = null;

function editorFor(blockEl) {
    return blockEl.dataset.context === 'root' ? rootEditor : nestedEditors.get(blockEl.dataset.context);
}

function blockEl(id) {
    return document.querySelector(`.block-item[data-id="${CSS.escape(id)}"]`);
}

// ── Block editor (root and one per section) ────────────────────────
class BlockEditor {
    constructor(containerId, contextId = 'root', allowSections = true) {
        this.containerId = containerId;
        this.contextId = contextId;
        this.allowSections = allowSections; // sections cannot be nested in sections
        this.blockCounter = 0;
        this.container = document.getElementById(containerId);

        if (contextId !== 'root') {
            nestedEditors.set(contextId, this);
        }
        this.setupContainer();
    }

    getBlockId() {
        return `${this.contextId}__block-${this.blockCounter++}`;
    }

    /** Direct blocks of this editor, in order (not the blocks inside its sections). */
    blocks() {
        return [...this.container.querySelectorAll(':scope > .block-item')];
    }

    /**
     * Adds a block after `afterEl` (or at the end) and returns its id.
     * focus: put the cursor in the new block's first field.
     */
    addBlock(type, data = null, afterEl = null, focus = false) {
        if (!this.allowSections && SECTION_TYPES.includes(type)) {
            alert('Sections cannot be nested inside other sections');
            return null;
        }

        const id = this.getBlockId();
        const blockDiv = document.createElement('div');
        blockDiv.className = 'block-item bg-dragon-black border border-dragon-border rounded-lg p-4';
        blockDiv.dataset.id = id;
        blockDiv.dataset.type = type;
        blockDiv.dataset.context = this.contextId;
        blockDiv.innerHTML = this.generateBlockHtml(id, type, data);

        if (afterEl && afterEl.parentElement === this.container) {
            afterEl.after(blockDiv);
        } else {
            this.container.appendChild(blockDiv);
        }

        this.setupDrag(blockDiv);

        if (SECTION_TYPES.includes(type)) {
            this.initializeNestedEditor(id, data?.children || []);
        }

        refreshMoveButtons();
        if (focus) {
            blockDiv.querySelector('input:not([type=file]), textarea, select')?.focus();
            blockDiv.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
        return id;
    }

    generateBlockHtml(id, type, data) {
        const label = (BLOCK_TYPES.find(t => t.type === type)?.label || type.replace(/_/g, ' '));
        return `
            <div class="flex items-start gap-3">
                <div class="drag-handle text-dragon-silver-dark pt-1" title="Drag to move">
                    <i class="fas fa-grip-vertical"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-dragon-red font-semibold uppercase text-sm">${escapeHtml(label)}</span>
                        <div class="flex items-center gap-1">
                            <button type="button" class="block-tool" data-move="up" title="Move up" onclick="moveBlock('${id}', -1)"><i class="fas fa-arrow-up"></i></button>
                            <button type="button" class="block-tool" data-move="down" title="Move down" onclick="moveBlock('${id}', 1)"><i class="fas fa-arrow-down"></i></button>
                            <button type="button" class="block-tool" title="Insert a block below" onclick="openInsertMenu(this, '${id}')"><i class="fas fa-plus"></i></button>
                            <button type="button" class="block-tool" title="Duplicate" onclick="duplicateBlock('${id}')"><i class="far fa-copy"></i></button>
                            <button type="button" class="block-tool hover:text-red-500" title="Remove" onclick="removeBlock('${id}')"><i class="fas fa-times"></i></button>
                        </div>
                    </div>
                    ${this.getBlockFields(id, type, data)}
                </div>
            </div>
        `;
    }

    sectionButtons(id, buttonClass) {
        const types = BLOCK_TYPES.filter(t => !SECTION_TYPES.includes(t.type));
        return types.map(t => `
            <button type="button" onclick="nestedEditors.get('${id}')?.addBlock('${t.type}', null, null, true)" class="px-2 py-1 ${buttonClass} text-white rounded text-xs">
                <i class="fas ${t.icon}"></i> ${t.label}
            </button>`).join('') + `
            <button type="button" onclick="pickImages(nestedEditors.get('${id}'), null)" class="px-2 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded text-xs">
                <i class="fas fa-images"></i> Images
            </button>
            <button type="button" onclick="openAutoFillModal('${id}')" class="px-2 py-1 bg-green-600 hover:bg-green-700 text-white rounded text-xs">
                <i class="fas fa-magic"></i> Auto-Fill
            </button>`;
    }

    getBlockFields(id, type, data) {
        const input = 'w-full bg-dragon-surface border border-dragon-border text-dragon-silver rounded px-3 py-2';
        switch (type) {
            case 'header':
                return `
                    <select id="${id}-level" class="${input} mb-2">
                        <option value="2" ${data?.level == 2 ? 'selected' : ''}>H2</option>
                        <option value="3" ${data?.level == 3 ? 'selected' : ''}>H3</option>
                        <option value="4" ${data?.level == 4 ? 'selected' : ''}>H4</option>
                    </select>
                    <input type="text" id="${id}-text" placeholder="Header text" value="${escapeHtml(data?.text)}" class="${input}">
                `;
            case 'paragraph':
                return `
                    <textarea id="${id}-text" rows="5" class="${input}"
                              placeholder="Paragraph text&#10;## Heading&#10;This is **bold** and *italic* text with \`highlight\`.&#10;- List item&#10;  - Nested item&#10;> Quoted line">${escapeHtml(data?.text)}</textarea>
                    <p class="text-xs text-dragon-silver-dark mt-1">Supports: # ## ### headings, **bold**, *italic*, \`highlight\`, - or * lists (2 spaces to nest), &gt; quotes, &gt;&gt;&gt; quote the rest</p>
                `;
            case 'list': {
                const items = data?.items?.length ? data.items : [''];
                return `
                    <select id="${id}-style" class="${input} mb-2">
                        <option value="unordered" ${data?.style !== 'ordered' ? 'selected' : ''}>Bullet List</option>
                        <option value="ordered" ${data?.style === 'ordered' ? 'selected' : ''}>Numbered List</option>
                    </select>
                    <div id="${id}-items" class="space-y-2">
                        ${items.map(item => listItemHtml(typeof item === 'object' ? item?.content : item)).join('')}
                    </div>
                    <button type="button" onclick="addListItem('${id}')" class="mt-2 text-dragon-red hover:text-dragon-red-bright text-sm">
                        <i class="fas fa-plus-circle mr-1"></i> Add Item
                    </button>
                `;
            }
            case 'code':
                return `<textarea id="${id}-code" placeholder="Code snippet" rows="4" class="${input} font-mono text-sm">${escapeHtml(data?.code)}</textarea>`;
            case 'alert':
                return `
                    <select id="${id}-alertType" class="${input} mb-2">
                        ${['info', 'warning', 'success', 'danger'].map(v => `<option value="${v}" ${data?.type === v ? 'selected' : ''}>${v[0].toUpperCase() + v.slice(1)}</option>`).join('')}
                    </select>
                    <textarea id="${id}-message" placeholder="Alert message" rows="2" class="${input}">${escapeHtml(data?.message)}</textarea>
                `;
            case 'image': {
                const url = data?.url || data?.file?.url || '';
                return `
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Image URL or Upload</label>
                        <input type="text" id="${id}-url" placeholder="Image URL" value="${escapeHtml(url)}" class="${input}"
                               oninput="updateImagePreview('${id}')">
                    </div>
                    <div class="mb-2 flex items-center gap-2">
                        <span class="text-dragon-silver-dark text-sm">OR</span>
                        <input type="file" id="${id}-file" accept="image/*" class="flex-1 ${input} text-sm" onchange="handleImageUpload('${id}', this)">
                    </div>
                    <div id="${id}-preview" class="mb-2 ${url ? '' : 'hidden'}">
                        <img src="${escapeHtml(url)}" alt="" class="max-w-full h-auto max-h-48 rounded border border-dragon-border">
                    </div>
                    <input type="text" id="${id}-caption" placeholder="Caption (optional)" value="${escapeHtml(data?.caption)}" class="${input}">
                `;
            }
            case 'callout':
                return `
                    <select id="${id}-calloutType" class="${input} mb-2">
                        <option value="info" ${data?.type === 'info' ? 'selected' : ''}>Info (Blue)</option>
                        <option value="tip" ${data?.type === 'tip' ? 'selected' : ''}>Tip (Green)</option>
                        <option value="warning" ${data?.type === 'warning' ? 'selected' : ''}>Warning (Yellow)</option>
                        <option value="important" ${data?.type === 'important' ? 'selected' : ''}>Important (Red)</option>
                        <option value="new" ${data?.type === 'new' ? 'selected' : ''}>New Feature (Purple)</option>
                    </select>
                    <input type="text" id="${id}-title" placeholder="Callout title (e.g., 'New Feature')" value="${escapeHtml(data?.title)}" class="${input} mb-2">
                    <textarea id="${id}-message" placeholder="Callout message" rows="3" class="${input}">${escapeHtml(data?.message)}</textarea>
                `;
            case 'table': {
                const rows = data?.data || data?.content || [['Header 1', 'Header 2'], ['Row 1 Col 1', 'Row 1 Col 2']];
                return `
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Table Content (first row = headings)</label>
                        <div id="${id}-table-container" class="space-y-2">
                            ${rows.map((row, rowIdx) => tableRowHtml(row, rowIdx === 0)).join('')}
                        </div>
                        <div class="mt-2 flex gap-2">
                            <button type="button" onclick="addTableRow('${id}')" class="text-dragon-red hover:text-dragon-red-bright text-sm"><i class="fas fa-plus mr-1"></i> Add Row</button>
                            <button type="button" onclick="addTableColumn('${id}')" class="text-dragon-red hover:text-dragon-red-bright text-sm"><i class="fas fa-plus mr-1"></i> Add Column</button>
                        </div>
                    </div>
                `;
            }
            case 'separator':
                return `<div class="text-center text-dragon-silver-dark py-4"><i class="fas fa-minus"></i> Horizontal separator line</div>`;
            case 'osrs_header':
                return `
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Main Header</label>
                        <input type="text" id="${id}-header" placeholder="Main header text" value="${escapeHtml(data?.header)}" class="${input} mb-2">
                    </div>
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Subheader (optional)</label>
                        <input type="text" id="${id}-subheader" placeholder="Subheader text" value="${escapeHtml(data?.subheader)}" class="${input}">
                    </div>
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Color Scheme</label>
                        <select id="${id}-color" class="${input}">
                            <option value="gold" ${data?.color === 'gold' ? 'selected' : ''}>Gold (Classic OSRS)</option>
                            <option value="red" ${data?.color === 'red' ? 'selected' : ''}>Red (Dragon Theme)</option>
                            <option value="cyan" ${data?.color === 'cyan' ? 'selected' : ''}>Cyan (Quest)</option>
                            <option value="green" ${data?.color === 'green' ? 'selected' : ''}>Green (Success)</option>
                            <option value="white" ${data?.color === 'white' ? 'selected' : ''}>White (Standard)</option>
                        </select>
                    </div>
                `;
            case 'patch_notes_section':
                return `
                    <div class="bg-dragon-surface rounded-lg p-4 border-2 border-red-900">
                        <h4 class="text-red-500 font-semibold flex items-center gap-2 mb-3"><i class="fas fa-wrench"></i> Patch Notes Content</h4>
                        <div id="${id}-children" class="block-container space-y-3 mb-3 min-h-[100px] bg-dragon-black/30 rounded p-3">
                            <p class="empty-hint text-dragon-silver-dark text-sm text-center py-4">No blocks yet. Add blocks below, or drop images here.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">${this.sectionButtons(id, 'bg-red-900 hover:bg-red-800')}</div>
                    </div>
                `;
            case 'custom_section': {
                const colors = [['primary', 'Primary (Red)'], ['gold', 'Gold'], ['blue', 'Blue'], ['green', 'Green'], ['purple', 'Purple'], ['orange', 'Orange']];
                return `
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Section Title</label>
                        <input type="text" id="${id}-title" placeholder="Section title" value="${escapeHtml(data?.title)}" class="${input} mb-2">
                    </div>
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Section Tag</label>
                        <input type="text" id="${id}-tag" placeholder="Tag text (e.g., SECTION, UPDATE, INFO)" value="${escapeHtml(data?.tag ?? 'SECTION')}" class="${input} mb-2"
                               oninput="document.getElementById('${id}-tag-label').textContent = this.value || 'SECTION'">
                    </div>
                    <div class="mb-2">
                        <label class="text-dragon-silver-dark text-sm mb-1 block">Color Scheme</label>
                        <select id="${id}-color" class="${input} mb-2">
                            ${colors.map(([v, l]) => `<option value="${v}" ${data?.color === v ? 'selected' : ''}>${l}</option>`).join('')}
                        </select>
                    </div>
                    <div class="bg-dragon-surface rounded-lg p-4 border-2 border-dragon-border">
                        <h4 class="text-dragon-silver font-semibold flex items-center gap-2 mb-3">
                            <span class="osrs-tag" id="${id}-tag-label">${escapeHtml(data?.tag || 'SECTION')}</span> Section Content
                        </h4>
                        <div id="${id}-children" class="block-container space-y-3 mb-3 min-h-[100px] bg-dragon-black/30 rounded p-3">
                            <p class="empty-hint text-dragon-silver-dark text-sm text-center py-4">No blocks yet. Add blocks below, or drop images here.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">${this.sectionButtons(id, 'bg-dragon-red hover:bg-dragon-red-bright')}</div>
                    </div>
                `;
            }
            default:
                return `<p class="text-dragon-silver-dark text-sm">Unknown block type "${escapeHtml(type)}"; it is kept as it is.</p>
                        <textarea id="${id}-raw" class="hidden">${escapeHtml(JSON.stringify(data ?? {}))}</textarea>`;
        }
    }

    initializeNestedEditor(sectionId, children = []) {
        const nested = new BlockEditor(sectionId + '-children', sectionId, false);
        (children || []).forEach(child => nested.addBlock(child.type, child.data));
    }

    removeBlock(blockId) {
        const block = blockEl(blockId);
        if (!block) return;
        if (SECTION_TYPES.includes(block.dataset.type)) {
            nestedEditors.delete(blockId);
        }
        block.remove();
        refreshMoveButtons();
    }

    // Only the grip starts a drag, so text in the fields can be selected normally.
    setupDrag(blockDiv) {
        const handle = blockDiv.querySelector(':scope > div > .drag-handle');
        handle.addEventListener('mousedown', () => { blockDiv.draggable = true; });
        handle.addEventListener('mouseup', () => { blockDiv.draggable = false; });

        blockDiv.addEventListener('dragstart', (e) => {
            if (e.target !== blockDiv) return; // a block inside a section started this drag
            draggingBlock = blockDiv;
            blockDiv.classList.add('dragging');
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', blockDiv.dataset.id);
        });
        blockDiv.addEventListener('dragend', (e) => {
            if (e.target !== blockDiv) return;
            blockDiv.classList.remove('dragging');
            blockDiv.draggable = false;
            draggingBlock = null;
            refreshMoveButtons();
        });
    }

    // Drag and drop on the container: moving blocks of this editor, and dropping image files.
    setupContainer() {
        const isFileDrag = (e) => !draggingBlock && [...(e.dataTransfer?.types || [])].includes('Files');

        this.container.addEventListener('dragover', (e) => {
            if (draggingBlock) {
                // Blocks only move within their own editor; let the parent editor handle its blocks.
                if (draggingBlock.dataset.context !== this.contextId) return;
                e.preventDefault();
                e.stopPropagation();
                const after = this.getDragAfterElement(e.clientY);
                if (after == null) {
                    this.container.appendChild(draggingBlock);
                } else if (after !== draggingBlock) {
                    this.container.insertBefore(draggingBlock, after);
                }
                return;
            }
            if (isFileDrag(e)) {
                e.preventDefault();
                e.stopPropagation();
                document.querySelectorAll('.block-container.file-over').forEach(c => c !== this.container && c.classList.remove('file-over'));
                this.container.classList.add('file-over');
            }
        });

        this.container.addEventListener('dragleave', (e) => {
            if (!this.container.contains(e.relatedTarget)) {
                this.container.classList.remove('file-over');
            }
        });

        this.container.addEventListener('drop', (e) => {
            if (draggingBlock) {
                if (draggingBlock.dataset.context === this.contextId) {
                    e.preventDefault();
                    e.stopPropagation();
                }
                return;
            }
            const files = [...(e.dataTransfer?.files || [])].filter(f => f.type.startsWith('image/'));
            if (!files.length) return;
            e.preventDefault();
            e.stopPropagation();
            this.container.classList.remove('file-over');
            const before = this.getDragAfterElement(e.clientY);
            const after = before ? before.previousElementSibling?.classList.contains('block-item') ? before.previousElementSibling : 'start' : null;
            insertImages(files, this, after);
        });
    }

    getDragAfterElement(y) {
        const candidates = this.blocks().filter(el => el !== draggingBlock);
        return candidates.reduce((closest, child) => {
            const box = child.getBoundingClientRect();
            const offset = y - box.top - box.height / 2;
            return offset < 0 && offset > closest.offset ? { offset, element: child } : closest;
        }, { offset: Number.NEGATIVE_INFINITY }).element;
    }

    serialize() {
        return this.blocks().map(block => {
            const blockData = { type: block.dataset.type, data: {} };
            this.serializeBlockData(blockData, block.dataset.id, block.dataset.type);
            return blockData;
        });
    }

    serializeBlockData(blockData, id, type) {
        const val = (suffix, fallback = '') => document.getElementById(`${id}-${suffix}`)?.value ?? fallback;
        switch (type) {
            case 'header':
                blockData.data.level = parseInt(val('level', 2), 10);
                blockData.data.text = val('text');
                break;
            case 'paragraph':
                blockData.data.text = val('text');
                break;
            case 'list':
                blockData.data.style = val('style', 'unordered');
                blockData.data.items = [...document.querySelectorAll(`#${CSS.escape(id)}-items input`)].map(i => i.value).filter(v => v.trim());
                break;
            case 'code':
                blockData.data.code = val('code');
                break;
            case 'alert':
                blockData.data.type = val('alertType', 'info');
                blockData.data.message = val('message');
                break;
            case 'image':
                blockData.data.url = val('url');
                blockData.data.caption = val('caption');
                break;
            case 'callout':
                blockData.data.type = val('calloutType', 'info');
                blockData.data.title = val('title');
                blockData.data.message = val('message');
                break;
            case 'table': {
                const container = document.getElementById(`${id}-table-container`);
                blockData.data.data = container
                    ? [...container.querySelectorAll(':scope > .table-row')].map(row => [...row.querySelectorAll('input')].map(c => c.value))
                    : [];
                break;
            }
            case 'separator':
                break;
            case 'osrs_header':
                blockData.data.header = val('header');
                blockData.data.subheader = val('subheader');
                blockData.data.color = val('color', 'gold');
                break;
            case 'patch_notes_section':
                blockData.data.children = nestedEditors.get(id)?.serialize() || [];
                break;
            case 'custom_section':
                blockData.data.title = val('title');
                blockData.data.tag = val('tag', 'SECTION');
                blockData.data.color = val('color', 'primary');
                blockData.data.children = nestedEditors.get(id)?.serialize() || [];
                break;
            default:
                try { blockData.data = JSON.parse(val('raw', '{}')); } catch (e) { blockData.data = {}; }
        }
    }
}

// ── Block toolbar actions ───────────────────────────────────────────
function moveBlock(id, direction) {
    const block = blockEl(id);
    if (!block) return;
    const siblings = editorFor(block).blocks();
    const index = siblings.indexOf(block);
    const target = siblings[index + direction];
    if (!target) return;
    if (direction < 0) target.before(block); else target.after(block);
    refreshMoveButtons();
    block.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
}

function removeBlock(id) {
    const block = blockEl(id);
    if (!block) return;
    if (SECTION_TYPES.includes(block.dataset.type) && nestedEditors.get(id)?.blocks().length
        && !confirm('Remove this section and everything in it?')) {
        return;
    }
    editorFor(block)?.removeBlock(id);
}

function duplicateBlock(id) {
    const block = blockEl(id);
    if (!block) return;
    const editor = editorFor(block);
    const copy = { type: block.dataset.type, data: {} };
    editor.serializeBlockData(copy, id, copy.type);
    editor.addBlock(copy.type, copy.data, block, true);
}

// Disables ↑ on the first and ↓ on the last block of each list.
function refreshMoveButtons() {
    document.querySelectorAll('.block-container').forEach(container => {
        const blocks = [...container.querySelectorAll(':scope > .block-item')];
        blocks.forEach((b, i) => {
            const bar = b.querySelector(':scope > div > div > div');
            bar?.querySelector('[data-move="up"]')?.toggleAttribute('disabled', i === 0);
            bar?.querySelector('[data-move="down"]')?.toggleAttribute('disabled', i === blocks.length - 1);
        });
    });
}

// ── Insert-below menu ──────────────────────────────────────────────
let insertMenuTarget = null;

function openInsertMenu(button, id) {
    const menu = document.getElementById('blockInsertMenu');
    if (!menu.classList.contains('hidden') && insertMenuTarget === id) {
        closeInsertMenu();
        return;
    }
    insertMenuTarget = id;
    const editor = editorFor(blockEl(id));
    const types = BLOCK_TYPES.filter(t => editor.allowSections || !SECTION_TYPES.includes(t.type));
    menu.innerHTML = types.map(t => `
        <button type="button" class="w-full text-left px-4 py-2 text-sm text-dragon-silver hover:bg-dragon-black" onclick="insertBelow('${t.type}')">
            <i class="fas ${t.icon} w-5 text-dragon-silver-dark"></i> ${t.label}
        </button>`).join('') + `
        <button type="button" class="w-full text-left px-4 py-2 text-sm text-dragon-silver hover:bg-dragon-black border-t border-dragon-border" onclick="insertBelow('images')">
            <i class="fas fa-images w-5 text-indigo-400"></i> Images (upload several)
        </button>`;

    menu.classList.remove('hidden');
    const rect = button.getBoundingClientRect();
    let top = rect.bottom + 4;
    if (top + menu.offsetHeight > window.innerHeight - 8) top = Math.max(8, rect.top - menu.offsetHeight - 4);
    menu.style.top = top + 'px';
    menu.style.left = Math.max(8, Math.min(rect.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8)) + 'px';
}

function closeInsertMenu() {
    document.getElementById('blockInsertMenu').classList.add('hidden');
    insertMenuTarget = null;
}

function insertBelow(type) {
    const block = insertMenuTarget && blockEl(insertMenuTarget);
    closeInsertMenu();
    if (!block) return;
    if (type === 'images') {
        pickImages(editorFor(block), block);
    } else {
        editorFor(block).addBlock(type, null, block, true);
    }
}

document.addEventListener('click', (e) => {
    const menu = document.getElementById('blockInsertMenu');
    if (!menu.classList.contains('hidden') && !menu.contains(e.target) && !e.target.closest('[onclick^="openInsertMenu"]')) {
        closeInsertMenu();
    }
});
window.addEventListener('scroll', closeInsertMenu, true);
document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeInsertMenu(); });

// Remember the last block clicked or typed in, for pasting images below it.
let selectedBlock = null;
document.addEventListener('focusin', (e) => {
    const block = e.target.closest?.('.block-item');
    if (block) selectBlock(block);
});
document.addEventListener('mousedown', (e) => {
    const block = e.target.closest?.('.block-item');
    if (block) selectBlock(block);
});
function selectBlock(block) {
    // The innermost block (a block inside a section rather than the section itself)
    if (selectedBlock === block) return;
    selectedBlock?.classList.remove('is-selected');
    selectedBlock = block;
    block.classList.add('is-selected');
}

// ── Lists and tables ───────────────────────────────────────────────
function listItemHtml(value) {
    return `
        <div class="flex gap-2">
            <input type="text" value="${escapeHtml(value)}" placeholder="List item" class="flex-1 bg-dragon-surface border border-dragon-border text-dragon-silver rounded px-3 py-2">
            <button type="button" onclick="this.parentElement.remove()" class="text-red-500 hover:text-red-400" title="Remove item"><i class="fas fa-minus-circle"></i></button>
        </div>`;
}

function addListItem(blockId) {
    const container = document.getElementById(`${blockId}-items`);
    container.insertAdjacentHTML('beforeend', listItemHtml(''));
    container.lastElementChild.querySelector('input').focus();
}

function tableRowHtml(cells, isHeading) {
    return `
        <div class="table-row flex gap-2">
            ${cells.map(cell => `<input type="text" value="${escapeHtml(cell)}" placeholder="${isHeading ? 'Header' : 'Cell'}"
                class="flex-1 min-w-0 bg-dragon-surface border border-dragon-border text-dragon-silver rounded px-3 py-2 text-sm ${isHeading ? 'font-semibold' : ''}">`).join('')}
            <button type="button" onclick="removeTableRow(this)" class="text-red-500 hover:text-red-400 ${isHeading ? 'invisible' : ''}" title="Remove row"><i class="fas fa-times"></i></button>
        </div>`;
}

function addTableRow(blockId) {
    const container = document.getElementById(`${blockId}-table-container`);
    const cols = container.querySelector('.table-row')?.querySelectorAll('input').length || 2;
    container.insertAdjacentHTML('beforeend', tableRowHtml(Array(cols).fill(''), false));
}

function addTableColumn(blockId) {
    const container = document.getElementById(`${blockId}-table-container`);
    container.querySelectorAll(':scope > .table-row').forEach((row, rowIdx) => {
        const cell = document.createElement('input');
        cell.type = 'text';
        cell.placeholder = rowIdx === 0 ? 'Header' : 'Cell';
        cell.className = `flex-1 min-w-0 bg-dragon-surface border border-dragon-border text-dragon-silver rounded px-3 py-2 text-sm ${rowIdx === 0 ? 'font-semibold' : ''}`;
        row.insertBefore(cell, row.querySelector('button'));
    });
}

// Removes the row the button is in (the heading row and the last body row stay).
function removeTableRow(button) {
    const row = button.closest('.table-row');
    const container = row.parentElement;
    if (container.querySelectorAll(':scope > .table-row').length > 2) {
        row.remove();
    }
}

// ── Images ─────────────────────────────────────────────────────────
async function uploadImageFile(file) {
    const formData = new FormData();
    formData.append('image', file, file.name || 'pasted-image.png');
    const response = await fetch(UPLOAD_URL, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
        body: formData,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok || !data.success) {
        const message = data.errors?.image?.[0] || data.message || `HTTP ${response.status}`;
        throw new Error(message);
    }
    return data.url;
}

function updateImagePreview(blockId) {
    const url = document.getElementById(`${blockId}-url`).value.trim();
    const preview = document.getElementById(`${blockId}-preview`);
    preview.querySelector('img').src = url;
    preview.classList.toggle('hidden', !url);
}

async function uploadIntoBlock(blockId, file) {
    const urlInput = document.getElementById(`${blockId}-url`);
    if (!urlInput) return;
    const previous = urlInput.value;
    urlInput.value = 'Uploading…';
    urlInput.disabled = true;
    try {
        urlInput.value = await uploadImageFile(file);
    } catch (error) {
        urlInput.value = previous;
        alert(`Upload of ${file.name || 'image'} failed: ${error.message}`);
    } finally {
        urlInput.disabled = false;
        updateImagePreview(blockId);
    }
}

async function handleImageUpload(blockId, input) {
    if (input.files?.[0]) {
        await uploadIntoBlock(blockId, input.files[0]);
    }
}

/**
 * Adds one image block per file, in order, after `after` (a block element), at the start
 * of the editor ('start'), or at the end (null), then uploads them one by one.
 * An empty image block given as `after` is filled with the first file instead.
 */
async function insertImages(files, editor, after = null) {
    if (!editor || !files.length) return;
    const ids = [];
    let anchor = after;
    let queue = [...files];

    if (anchor instanceof Element && anchor.dataset.type === 'image' && !document.getElementById(`${anchor.dataset.id}-url`)?.value.trim()) {
        ids.push([anchor.dataset.id, queue.shift()]);
    }
    for (const file of queue) {
        let id;
        if (anchor === 'start') {
            id = editor.addBlock('image', {}, null);
            editor.container.insertBefore(blockEl(id), editor.blocks()[0]);
        } else {
            id = editor.addBlock('image', {}, anchor instanceof Element ? anchor : null);
        }
        anchor = blockEl(id);
        ids.push([id, file]);
    }
    refreshMoveButtons();
    blockEl(ids[ids.length - 1][0])?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    for (const [id, file] of ids) {
        await uploadIntoBlock(id, file);
    }
}

let pickTarget = null;
function pickImages(editor, after) {
    if (!editor) return;
    pickTarget = { editor, after };
    const input = document.getElementById('multiImageInput');
    input.value = '';
    input.click();
}
document.getElementById('multiImageInput').addEventListener('change', function () {
    if (pickTarget && this.files.length) {
        insertImages([...this.files], pickTarget.editor, pickTarget.after);
    }
    pickTarget = null;
});

// Ctrl+V with an image: add it below the selected block (or at the end).
document.addEventListener('paste', (e) => {
    const files = [...(e.clipboardData?.files || [])].filter(f => f.type.startsWith('image/'));
    if (!files.length) return;
    const active = document.activeElement;
    const inEditor = active === document.body || document.getElementById('blockEditor').contains(active);
    if (!inEditor) return;
    e.preventDefault();
    const block = (active?.closest?.('.block-item')) || (selectedBlock && document.body.contains(selectedBlock) ? selectedBlock : null);
    if (block) {
        insertImages(files, editorFor(block), block);
    } else {
        insertImages(files, rootEditor, null);
    }
});

// ── Auto-Fill ──────────────────────────────────────────────────────
let currentAutoFillContext = 'root';

function openAutoFillModal(contextId = 'root') {
    currentAutoFillContext = contextId;
    document.getElementById('autoFillModal').classList.remove('hidden');
    document.getElementById('autoFillInput').value = '';
    document.getElementById('autoFillError').classList.add('hidden');
}

function closeAutoFillModal() {
    document.getElementById('autoFillModal').classList.add('hidden');
    currentAutoFillContext = 'root';
}

function parseAutoFillText(text) {
    const lines = text.split('\n').map(line => line.trim());
    const sections = [];
    let current = null;
    for (const line of lines) {
        if (!line || line === '---') continue;
        const isHeader = line.startsWith('**') || (line.endsWith(':') && !line.startsWith('*') && !line.startsWith('-'));
        const isItem = line.startsWith('*') || line.startsWith('-');
        if (isHeader) {
            if (current && current.items.length) sections.push(current);
            current = { header: line.replace(/^\*\*\s*/, '').replace(/\*\*$/, '').trim(), items: [] };
        } else if (isItem) {
            const item = line.replace(/^[*\-]\s*/, '').trim();
            if (!current) current = { header: 'Items', items: [] };
            if (item) current.items.push(item);
        }
    }
    if (current && current.items.length) sections.push(current);
    return sections;
}

function processAutoFill() {
    const input = document.getElementById('autoFillInput').value;
    const errorDiv = document.getElementById('autoFillError');
    errorDiv.classList.add('hidden');
    if (!input.trim()) {
        errorDiv.textContent = 'Please paste some text to parse.';
        errorDiv.classList.remove('hidden');
        return;
    }
    const sections = parseAutoFillText(input);
    if (!sections.length) {
        errorDiv.textContent = 'No valid sections found. Make sure you have headers (starting with **) and items (starting with * or -).';
        errorDiv.classList.remove('hidden');
        return;
    }
    const editor = currentAutoFillContext === 'root' ? rootEditor : nestedEditors.get(currentAutoFillContext);
    if (!editor) {
        errorDiv.textContent = 'Block editor not found.';
        errorDiv.classList.remove('hidden');
        return;
    }
    sections.forEach(section => {
        editor.addBlock('header', { level: 3, text: section.header });
        editor.addBlock('list', { style: 'unordered', items: section.items });
    });
    const where = currentAutoFillContext === 'root' ? 'main content' : 'section';
    closeAutoFillModal();
    alert(`Created ${sections.length * 2} blocks from ${sections.length} section(s) in the ${where}.`);
}

// ── Start ──────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    rootEditor = new BlockEditor('blockEditor', 'root', true);
    const blocks = INITIAL_CONTENT && Array.isArray(INITIAL_CONTENT.blocks) ? INITIAL_CONTENT.blocks : [];
    if (blocks.length) {
        blocks.forEach(block => rootEditor.addBlock(block.type, block.data));
    } else if (IS_NEW_UPDATE) {
        rootEditor.addBlock('header', { text: 'Update Title', level: 2 });
    }
    refreshMoveButtons();
});

document.getElementById('updateForm').addEventListener('submit', function () {
    document.getElementById('contentJson').value = JSON.stringify({ blocks: rootEditor.serialize() }, null, 2);
});
</script>
