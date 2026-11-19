// Aragon wiki visual editor (built into public/assets/wiki/visual-editor.js by `npm run build:wiki-editor`).
//
// The page is still saved as wiki markup: the visual editor parses the text field into a ProseMirror document
// and writes markup back into it (after a short idle delay, and always before saving or switching to the text
// editor). Text mode is the existing editor (editor.js); window.WikiEditorText links the two.
import { EditorState, Plugin } from 'prosemirror-state';
import { EditorView } from 'prosemirror-view';
import { history, undo, redo } from 'prosemirror-history';
import { keymap } from 'prosemirror-keymap';
import { baseKeymap, chainCommands } from 'prosemirror-commands';
import { splitListItem } from 'prosemirror-schema-list';
import { dropCursor } from 'prosemirror-dropcursor';
import { gapCursor } from 'prosemirror-gapcursor';
import { tableEditing, goToNextCell } from 'prosemirror-tables';
import { schema } from './schema.js';
import { parseMarkup, serializeMarkup } from './markup.js';
import { h, icon, idle } from './ui.js';
import * as C from './commands.js';
import { WikiBlockView, ImageView, CalloutView } from './nodeviews.js';
import { typingRules, resolvePlugin, uploadPlugin, startUpload, clipboardTextParser, placeholderPlugin, slashPlugin, slashKey } from './plugins.js';
import { LinkPopover, LinkBubble, BlockPopover } from './popovers.js';
import { buildToolbar } from './toolbar.js';

const { nodes } = schema;
const MODE_KEY = 'aragon-wiki-editor-mode';

function boot() {
    const form = document.getElementById('wkEditorForm');
    const area = document.getElementById('wkContent');
    const textEditor = form && form.querySelector('.wk-editor');
    const api = window.WikiEditorText;
    if (!form || !area || !textEditor || !api) return;

    // ---- DOM ------------------------------------------------------------------------------------------------
    const surface = h('div.wk-prose.wk-vsurface');
    const statusMsg = h('span.wk-vstatus-msg', { 'aria-live': 'polite' });
    const words = h('span.wk-vstatus-words');
    const help = h('div.wk-vhelp', {}, helpContent());
    help.hidden = true;
    const fileInput = h('input', { type: 'file', accept: 'image/png,image/jpeg,image/gif,image/webp', hidden: true, multiple: true });
    const visual = h('div.wk-visual');
    const tabVisual = h('button.wk-vmode', { type: 'button', role: 'tab' }, [icon('wand-magic-sparkles'), ' Visual']);
    const tabText = h('button.wk-vmode', { type: 'button', role: 'tab' }, [icon('code'), ' Wiki text']);
    const modes = h('div.wk-vmodes', { role: 'tablist', 'aria-label': 'Editor' }, [tabVisual, tabText, h('span.wk-vmodes-hint', { text: 'Both edit the same page; switch any time.' })]);

    // ---- context shared with plugins, popovers and node views -------------------------------------------------
    let view = null;
    let statusTimer = null;
    const ctx = {
        host: visual,
        known: { pages: new Map(), names: new Map() },
        get view() { return view; },
        openLink: () => { slashClose(); linkPop.openFor(view); },
        openSlash: (group) => { view.dispatch(view.state.tr.setMeta(slashKey, { active: true, from: null, query: '', group: group || null })); },
        openBlock: (pos, attrs) => { slashClose(); blockPop.openFor(view, pos, attrs); },
        editBlock: (pos) => { const n = view.state.doc.nodeAt(pos); if (n) blockPop.openFor(view, pos, n.attrs); },
        putBlock: (pos, attrs) => {
            if (pos === null) C.insertBlock(nodes.wiki_block.create(attrs))(view.state, view.dispatch);
            else view.dispatch(view.state.tr.setNodeMarkup(pos, null, attrs));
        },
        pickImage: () => fileInput.click(),
        toggleHelp: () => { help.hidden = !help.hidden; },
        status: (msg, isError) => {
            statusMsg.textContent = msg;
            statusMsg.classList.toggle('is-error', !!isError);
            clearTimeout(statusTimer);
            statusTimer = setTimeout(() => { statusMsg.textContent = ''; }, isError ? 8000 : 3000);
        },
        items: () => ITEMS,
    };
    const slashClose = () => { if (view && slashKey.getState(view.state).active) view.dispatch(view.state.tr.setMeta(slashKey, { active: false })); };

    const ITEMS = insertItems(ctx);
    const toolbar = buildToolbar(ctx);
    visual.append(toolbar.bar, toolbar.tableBar, help, surface, h('div.wk-vstatus', {}, [words, statusMsg]), fileInput);
    textEditor.before(modes, visual);

    const linkPop = new LinkPopover(visual, ctx);
    const bubble = new LinkBubble(visual, ctx);
    const blockPop = new BlockPopover(visual, ctx);

    fileInput.addEventListener('change', () => {
        [...fileInput.files].forEach((f) => startUpload(view, f, ctx));
        fileInput.value = '';
    });

    // ---- markup <-> document ---------------------------------------------------------------------------------
    let synced = area.value; // markup the document was last read from or written to
    let edited = false; // the writer changed the document since it was last read from the text field

    const writeBack = () => {
        if (!edited) return;
        synced = serializeMarkup(view.state.doc);
        area.value = synced;
    };
    const countWords = () => {
        const n = (view.state.doc.textBetween(0, view.state.doc.content.size, ' ', ' ').match(/\S+/g) || []).length;
        words.textContent = n + (n === 1 ? ' word' : ' words');
    };
    const background = idle(() => { if (!view.isDestroyed) { writeBack(); countWords(); } }, 400);

    const readIn = () => {
        if (area.value === synced && view) return;
        const doc = parseMarkup(area.value);
        synced = area.value;
        edited = false;
        if (!view) return doc;
        // replace the content in one step, so Undo can bring back what was there before the switch
        const tr = view.state.tr.replaceWith(0, view.state.doc.content.size, doc.content);
        view.dispatch(tr.setMeta('wkReadIn', true));
        edited = false;
        countWords();
        return null;
    };

    // ---- UI refresh (once per frame, after the editor changes) ---------------------------------------------------
    let frame = 0;
    const uiPlugin = new Plugin({
        view: () => ({
            update: () => {
                if (frame) return;
                frame = requestAnimationFrame(() => {
                    frame = 0;
                    if (!view || view.isDestroyed) return;
                    toolbar.update(view.state);
                    bubble.update(view, linkPop.open || blockPop.open);
                });
            },
        }),
    });

    // ---- keys ---------------------------------------------------------------------------------------------------
    const keys = keymap({
        'Mod-b': C.toggleStrong,
        'Mod-i': C.toggleEm,
        'Mod-e': C.toggleCode,
        'Mod-k': (s, d) => { if (d) ctx.openLink(); return true; },
        'Mod-z': undo,
        'Mod-y': redo,
        'Shift-Mod-z': redo,
        'Mod-s': (s, d) => { if (d) { background.flush(); api.save(); } return true; },
        'Mod-Alt-0': C.setParagraph,
        'Mod-Alt-1': C.setHeading(2),
        'Mod-Alt-2': C.setHeading(3),
        'Mod-Alt-3': C.setHeading(4),
        'Shift-Enter': C.hardBreak,
        'Enter': chainCommands(C.calloutEnter, splitListItem(nodes.list_item)),
        // in a list, Tab never leaves the editor (the first item cannot move in)
        'Tab': chainCommands(goToNextCell(1), C.indentItem, (s) => !!C.currentList(s)),
        'Shift-Tab': chainCommands(goToNextCell(-1), C.outdentItem, (s) => !!C.currentList(s)),
        'Backspace': C.resetBlockAtStart,
        'Mod-/': (s, d) => { if (d) ctx.openSlash(null); return true; },
    });

    const state = EditorState.create({
        doc: readIn(),
        plugins: [
            slashPlugin(ctx), // before the keymaps: it takes the arrows and Enter while its menu is open
            typingRules(ctx),
            keys,
            keymap(baseKeymap),
            history(),
            dropCursor({ class: 'wk-vdrop' }),
            gapCursor(),
            tableEditing(),
            resolvePlugin(ctx),
            uploadPlugin(ctx),
            placeholderPlugin('Start writing, or type / to insert a heading, table, image or game data…'),
            uiPlugin,
        ],
    });

    view = new EditorView(surface, {
        state,
        attributes: { class: 'wk-vdoc', spellcheck: 'true', 'aria-label': 'Page text', role: 'textbox', 'aria-multiline': 'true' },
        nodeViews: {
            wiki_block: (node, v, getPos) => new WikiBlockView(node, v, getPos, ctx),
            image: (node, v, getPos) => new ImageView(node, v, getPos),
            callout: (node, v, getPos) => new CalloutView(node, v, getPos),
        },
        clipboardTextParser: (text, $context, plain) => (plain ? null : clipboardTextParser(text)),
        clipboardTextSerializer: (slice) => {
            // copying gives wiki markup, so it can be pasted into the text editor (or another page) as is
            try {
                const content = slice.content.firstChild && slice.content.firstChild.isInline ? nodes.paragraph.create(null, slice.content) : slice.content;
                return serializeMarkup(schema.topNodeType.create(null, content)).replace(/\n$/, '');
            } catch (e) {
                return slice.content.textBetween(0, slice.content.size, '\n\n');
            }
        },
        handleDoubleClickOn: (v, pos, node, nodePos, event, direct) => {
            if (direct && node.type === nodes.wiki_block) { ctx.editBlock(nodePos); return true; }
            return false;
        },
        dispatchTransaction(tr) {
            const next = view.state.apply(tr);
            view.updateState(next);
            if (tr.docChanged && !tr.getMeta('wkReadIn') && tr.getMeta('addToHistory') !== false) {
                edited = true;
                api.markDirty();
            }
            if (tr.docChanged) background();
        },
    });
    countWords();

    // ---- modes ---------------------------------------------------------------------------------------------------
    let mode = null;
    const setMode = (next, { focus = true, remember = true } = {}) => {
        if (next === mode) return;
        if (next === 'text') {
            background.flush();
            linkPop.close(); blockPop.close(); toolbar.closeMenus(); slashClose();
        } else {
            readIn();
        }
        mode = next;
        api.visual = next === 'visual';
        visual.hidden = next !== 'visual';
        textEditor.hidden = next === 'visual';
        area.required = next !== 'visual'; // a hidden required field would block saving
        tabVisual.setAttribute('aria-selected', String(next === 'visual'));
        tabText.setAttribute('aria-selected', String(next === 'text'));
        tabVisual.classList.toggle('is-active', next === 'visual');
        tabText.classList.toggle('is-active', next === 'text');
        if (remember) try { localStorage.setItem(MODE_KEY, next); } catch (e) { /* private mode */ }
        if (next === 'text') { api.refreshPreview(); if (focus) area.focus(); }
        else { toolbar.update(view.state); if (focus) view.focus(); }
    };
    tabVisual.addEventListener('click', () => setMode('visual'));
    tabText.addEventListener('click', () => setMode('text'));
    let saved = null;
    try { saved = localStorage.getItem(MODE_KEY); } catch (e) { /* private mode */ }
    setMode(saved === 'text' ? 'text' : 'visual', { focus: false, remember: false });

    // The markup must be current before the form is sent (capture: runs before editor.js's submit handler).
    form.addEventListener('submit', () => { if (mode === 'visual') background.flush(); }, true);
    form.addEventListener('formdata', () => { if (mode === 'visual') background.flush(); });

    // The toolbar sticks below the site's own sticky header (its height differs per design and screen width).
    const stickTop = () => {
        let top = 0;
        document.querySelectorAll('body header, body nav, body .rf-topbar').forEach((el) => {
            const cs = getComputedStyle(el);
            if (cs.position !== 'sticky' && cs.position !== 'fixed') return;
            const r = el.getBoundingClientRect();
            if (r.top <= 1 && r.height < window.innerHeight / 3) top = Math.max(top, r.bottom);
        });
        const px = Math.round(top) + 'px';
        if (px !== lastTop) { lastTop = px; visual.style.setProperty('--wk-vtop', px); }
    };
    let lastTop = null, topFrame = 0;
    const stickSoon = () => { if (!topFrame) topFrame = requestAnimationFrame(() => { topFrame = 0; stickTop(); }); };
    stickTop();
    window.addEventListener('resize', stickSoon, { passive: true });
    window.addEventListener('scroll', stickSoon, { passive: true }); // some headers only stick once scrolled

    window.WikiVisualEditor = { view, setMode, markup: () => { background.flush(); return area.value; } };
}

/** Everything the Insert menu and the "/" menu offer. */
function insertItems(ctx) {
    const cmd = (c) => (view) => c(view.state, view.dispatch, view);
    const block = (name) => () => ctx.openBlock(null, { name, args: '' });
    return [
        { group: 'text', groupLabel: 'Text', label: 'Heading', hint: 'Big section title', icon: 'heading', keywords: 'h2 title section', run: cmd(C.setHeading(2)) },
        { group: 'text', groupLabel: 'Text', label: 'Subheading', hint: 'Smaller title', icon: 'heading', keywords: 'h3', run: cmd(C.setHeading(3)) },
        { group: 'text', groupLabel: 'Text', label: 'Minor heading', icon: 'heading', keywords: 'h4', run: cmd(C.setHeading(4)) },
        { group: 'text', groupLabel: 'Text', label: 'Bulleted list', icon: 'list-ul', keywords: 'bullet ul points', run: cmd(C.toggleList(schema.nodes.bullet_list)) },
        { group: 'text', groupLabel: 'Text', label: 'Numbered list', icon: 'list-ol', keywords: 'ordered ol steps', run: cmd(C.toggleList(schema.nodes.ordered_list)) },
        { group: 'text', groupLabel: 'Text', label: 'Note', hint: 'Box with extra information', icon: 'circle-info', keywords: 'callout info box', run: cmd(C.toggleCallout('note')) },
        { group: 'text', groupLabel: 'Text', label: 'Tip', icon: 'lightbulb', keywords: 'callout hint box', run: cmd(C.toggleCallout('tip')) },
        { group: 'text', groupLabel: 'Text', label: 'Warning', icon: 'triangle-exclamation', keywords: 'callout danger box', run: cmd(C.toggleCallout('warning')) },
        { group: 'insert', groupLabel: 'Insert', label: 'Link', hint: 'Page, monster, item or website', icon: 'link', keywords: 'url page', run: () => ctx.openLink() },
        { group: 'insert', groupLabel: 'Insert', label: 'Image', hint: 'Upload (or paste / drop one)', icon: 'image', keywords: 'picture photo upload screenshot', run: () => ctx.pickImage() },
        { group: 'insert', groupLabel: 'Insert', label: 'Table', icon: 'table', keywords: 'grid columns rows', run: cmd(C.insertTable) },
        { group: 'insert', groupLabel: 'Insert', label: 'Divider', icon: 'minus', keywords: 'line rule hr separator', run: cmd(C.insertDivider) },
        { group: 'data', groupLabel: 'Game data', label: 'Drop table', hint: 'A monster\'s drops', icon: 'sack-dollar', keywords: 'drops loot npc monster', run: block('drops') },
        { group: 'data', groupLabel: 'Game data', label: 'Infobox', hint: 'Monster or item summary', icon: 'id-card', keywords: 'info npc item', run: block('infobox') },
        { group: 'data', groupLabel: 'Game data', label: 'Item stats', hint: 'Bonuses of an item', icon: 'shield-halved', keywords: 'bonuses equipment', run: block('stats') },
        { group: 'data', groupLabel: 'Game data', label: 'Dropped by', hint: 'Monsters that drop an item', icon: 'skull', keywords: 'sources droppedby', run: block('droppedby') },
        { group: 'data', groupLabel: 'Game data', label: 'List', hint: 'Pets, slayer, equipment by slot…', icon: 'list', keywords: 'pets slayer teleports bonds rare elite slot', run: block('list') },
    ];
}

function helpContent() {
    const mac = /Mac|iP(hone|ad)/.test(navigator.platform);
    const m = mac ? '⌘' : 'Ctrl';
    const rows = [
        [m + '+B / ' + m + '+I / ' + m + '+E', 'Bold, italic, code'],
        [m + '+K', 'Link (or type [[ )'],
        ['/', 'On an empty line: insert anything (headings, tables, images, game data)'],
        ['{{', 'Insert a game data block'],
        ['## + space', 'Heading (### subheading, #### minor)'],
        ['- + space, 1. + space', 'Bulleted or numbered list; Tab / Shift+Tab move items in and out'],
        ['> + space', 'Note box (click its label to change the style)'],
        ['---', 'Divider'],
        ['Shift+Enter', 'New line in the same paragraph'],
        [m + '+Z / ' + m + '+Y', 'Undo / redo'],
        [m + '+S', 'Save'],
    ];
    return [
        h('table.wk-table.wk-table-text', {}, [h('tbody', {}, rows.map(([k, v]) => h('tr', {}, [h('td', {}, [h('kbd', { text: k })]), h('td', { text: v })])))]),
        h('p.wk-muted', { text: 'Paste or drop images to upload them. Copied text keeps its wiki markup, so it pastes into the Wiki text editor too. Red links point to pages that do not exist yet.' }),
    ];
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
else boot();
