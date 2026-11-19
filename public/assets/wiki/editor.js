/*
 * Aragon wiki page editor (resources/views/wiki/manage/edit.blade.php): toolbar, live preview, link and data block
 * pickers, image upload, unsaved-changes warning, Ctrl+S to save. Settings come from window.WikiEditor.
 */
(function () {
    'use strict';

    var cfg = window.WikiEditor || {};
    var form = document.getElementById('wkEditorForm');
    var area = document.getElementById('wkContent');
    if (!form || !area) return;

    var preview = document.getElementById('wkPreview');
    var previewState = document.getElementById('wkPreviewState');
    var dirty = false;
    var submitting = false;

    // ---- text helpers -------------------------------------------------------------------------------------
    function insertAt(text, selectInside) {
        var start = area.selectionStart, end = area.selectionEnd;
        area.setRangeText(text, start, end, 'end');
        if (selectInside) {
            area.selectionStart = start + selectInside[0];
            area.selectionEnd = start + selectInside[1];
        }
        area.focus();
        changed();
    }

    /** Puts text on its own line(s) at the cursor. */
    function insertBlock(text) {
        var before = area.value.slice(0, area.selectionStart);
        var after = area.value.slice(area.selectionEnd);
        var pre = before === '' || before.endsWith('\n\n') ? '' : (before.endsWith('\n') ? '\n' : '\n\n');
        var post = after.startsWith('\n') ? '\n' : '\n\n';
        insertAt(pre + text + post);
    }

    /** "**|**": wraps the selection (or places the cursor) where | is. Line markers like "## |" apply per line. */
    function wrap(pattern) {
        var parts = pattern.split('|');
        var start = area.selectionStart, end = area.selectionEnd;
        var selected = area.value.slice(start, end);
        if (parts[1] === '' && /^[#>\-]/.test(parts[0])) {
            // line prefix: apply at the start of each selected line
            var lineStart = area.value.lastIndexOf('\n', start - 1) + 1;
            var block = area.value.slice(lineStart, end);
            var replaced = block.split('\n').map(function (l) { return parts[0] + l; }).join('\n');
            area.setRangeText(replaced, lineStart, end, 'end');
            area.focus();
            changed();
            return;
        }
        insertAt(parts[0] + selected + parts[1], [parts[0].length, parts[0].length + selected.length]);
    }

    // ---- preview ----------------------------------------------------------------------------------------
    var timer = null;
    var seq = 0;

    function refreshPreview() {
        var mine = ++seq;
        previewState.textContent = 'updating…';
        fetch(cfg.previewUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf },
            body: JSON.stringify({ content: area.value }),
            credentials: 'same-origin'
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        }).then(function (data) {
            if (mine !== seq) return;
            // Server-rendered: every typed character is escaped by App\Services\Wiki\WikiMarkup.
            preview.innerHTML = data.html || '<p class="wk-empty">Nothing to show yet.</p>';
            previewState.textContent = data.missing && data.missing.length
                ? data.missing.length + ' link(s) to pages that don\'t exist yet'
                : '';
        }).catch(function () {
            if (mine === seq) previewState.textContent = 'preview unavailable (are you still signed in?)';
        });
    }

    function changed() {
        dirty = true;
        clearTimeout(timer);
        timer = setTimeout(refreshPreview, 450);
    }

    area.addEventListener('input', changed);
    form.addEventListener('input', function (e) { if (e.target !== area) dirty = true; });
    form.addEventListener('submit', function () { submitting = true; });
    window.addEventListener('beforeunload', function (e) {
        if (dirty && !submitting) { e.preventDefault(); e.returnValue = ''; }
    });
    area.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); form.requestSubmit(); }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'b') { e.preventDefault(); wrap('**|**'); }
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'i') { e.preventDefault(); wrap('*|*'); }
    });

    // ---- toolbar ----------------------------------------------------------------------------------------
    document.querySelectorAll('.wk-toolbar [data-wrap]').forEach(function (b) {
        b.addEventListener('click', function () { wrap(b.dataset.wrap); });
    });
    document.querySelectorAll('.wk-toolbar [data-insert]').forEach(function (b) {
        b.addEventListener('click', function () { insertBlock(b.dataset.insert); });
    });
    var help = document.getElementById('wkHelp');
    document.querySelector('.wk-toolbar [data-help]').addEventListener('click', function () { help.hidden = !help.hidden; });

    // ---- image upload -----------------------------------------------------------------------------------
    var upload = document.getElementById('wkUpload');
    document.querySelector('.wk-toolbar [data-upload]').addEventListener('click', function () { upload.click(); });
    upload.addEventListener('change', function () {
        if (!upload.files.length) return;
        var data = new FormData();
        data.append('image', upload.files[0]);
        previewState.textContent = 'uploading image…';
        fetch(cfg.uploadUrl, {
            method: 'POST', body: data, credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': cfg.csrf }
        }).then(function (r) {
            return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || 'Upload failed'); return j; });
        }).then(function (j) {
            insertBlock(j.markup);
        }).catch(function (err) {
            previewState.textContent = err.message;
        }).finally(function () { upload.value = ''; });
    });

    // ---- pickers ----------------------------------------------------------------------------------------
    var dialog = document.getElementById('wkPicker');
    var search = document.getElementById('wkPickerSearch');
    var results = document.getElementById('wkPickerResults');
    var blockTypes = document.getElementById('wkBlockTypes');
    var mode = 'link';

    function blockType() {
        return (blockTypes.querySelector('input:checked') || {}).value || 'drops';
    }

    function option(label, detail, onPick) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'wk-picker-option';
        b.textContent = label;
        if (detail) {
            var s = document.createElement('small');
            s.textContent = detail;
            b.appendChild(s);
        }
        b.addEventListener('click', function () { onPick(); dialog.close(); });
        results.appendChild(b);
    }

    function heading(text) {
        var h = document.createElement('div');
        h.className = 'wk-picker-heading';
        h.textContent = text;
        results.appendChild(h);
    }

    var lookupTimer = null;
    function lookup() {
        var q = search.value.trim();
        results.textContent = '';
        if (q.length < 2) {
            var hint = document.createElement('p');
            hint.className = 'wk-muted';
            hint.textContent = 'Type at least 2 letters, or an id.';
            results.appendChild(hint);
            return;
        }
        fetch(cfg.lookupUrl + '?q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (search.value.trim() !== q) return;
                results.textContent = '';
                var type = blockType();
                var wantNpc = mode === 'link' || type === 'drops' || type === 'infobox';
                var wantItem = mode === 'link' || type !== 'drops';
                if (mode === 'link' && data.pages.length) {
                    heading('Pages');
                    data.pages.forEach(function (p) {
                        option(p.title, p.draft ? 'draft' : '', function () { insertAt('[[' + p.title + ']]'); });
                    });
                }
                if (wantNpc && data.npcs.length) {
                    heading('Monsters');
                    data.npcs.forEach(function (n) {
                        option(n.name, n.detail + ' · id ' + n.id, function () {
                            mode === 'link' ? insertAt('[[npc:' + n.id + ']]') : insertBlock('{{' + type + ' npc=' + n.id + '}}');
                        });
                    });
                }
                if (wantItem && data.items.length) {
                    heading('Items');
                    data.items.forEach(function (i) {
                        option(i.name, (i.detail ? i.detail + ' · ' : '') + 'id ' + i.id, function () {
                            mode === 'link' ? insertAt('[[item:' + i.id + ']]') : insertBlock('{{' + type + ' item=' + i.id + '}}');
                        });
                    });
                }
                if (!results.children.length) {
                    var none = document.createElement('p');
                    none.className = 'wk-muted';
                    none.textContent = mode === 'link'
                        ? 'Nothing found. You can still type [[Any title]]: it becomes a red link until that page exists.'
                        : 'Nothing found.';
                    results.appendChild(none);
                }
            });
    }

    search.addEventListener('input', function () { clearTimeout(lookupTimer); lookupTimer = setTimeout(lookup, 250); });
    blockTypes.addEventListener('change', lookup);

    document.querySelectorAll('.wk-toolbar [data-picker]').forEach(function (b) {
        b.addEventListener('click', function () {
            mode = b.dataset.picker;
            document.getElementById('wkPickerTitle').textContent = mode === 'link' ? 'Insert a link' : 'Insert a game data block';
            blockTypes.hidden = mode !== 'block';
            search.value = area.value.slice(area.selectionStart, area.selectionEnd).trim();
            dialog.showModal();
            search.focus();
            lookup();
        });
    });

    refreshPreview();
})();
