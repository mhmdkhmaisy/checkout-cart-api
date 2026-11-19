// Toolbar of the visual editor. Buttons run commands; their pressed/disabled state is refreshed once per
// animation frame after the editor changes (cheap checks only, no document walks).
import { undo, redo, undoDepth, redoDepth } from 'prosemirror-history';
import { h, icon } from './ui.js';
import { schema } from './schema.js';
import * as C from './commands.js';

const { nodes, marks } = schema;

const isMac = typeof navigator !== 'undefined' && /Mac|iP(hone|ad)/.test(navigator.platform);
const mod = isMac ? '⌘' : 'Ctrl+';

/** A small dropdown menu attached to a toolbar button. */
class Menu {
    constructor(button, buildItems, onOpen, host) {
        this.button = button;
        this.build = buildItems;
        this.onOpen = onOpen;
        this.el = h('div.wk-vmenu', { role: 'menu' });
        this.el.hidden = true;
        host.appendChild(this.el); // not inside the toolbar: its scrolling and edge fade would clip the menu
        button.setAttribute('aria-haspopup', 'true');
        button.setAttribute('aria-expanded', 'false');
        button.addEventListener('mousedown', (e) => e.preventDefault());
        button.addEventListener('click', () => (this.el.hidden ? this.open() : this.close()));
        document.addEventListener('mousedown', (e) => { if (!this.el.hidden && !this.el.contains(e.target) && e.target !== button && !button.contains(e.target)) this.close(); });
        window.addEventListener('scroll', (e) => { if (!this.el.hidden && !this.el.contains(e.target)) this.close(); }, { passive: true, capture: true });
        this.el.addEventListener('keydown', (e) => {
            const items = [...this.el.querySelectorAll('button:not([disabled])')];
            const i = items.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') { e.preventDefault(); (items[i + 1] || items[0]).focus(); }
            if (e.key === 'ArrowUp') { e.preventDefault(); (items[i - 1] || items[items.length - 1]).focus(); }
            if (e.key === 'Escape') { e.preventDefault(); this.close(); button.focus(); }
        });
    }
    open() {
        this.el.replaceChildren(...this.build().map((it) => it.heading
            ? h('div.wk-vmenu-head', { text: it.heading })
            : h('button.wk-vmenu-item' + (it.active ? '.is-active' : ''), {
                type: 'button', role: 'menuitem', disabled: it.disabled ? true : null,
                onmousedown: (e) => e.preventDefault(),
                onclick: () => { this.close(); it.run(); },
            }, [icon(it.icon), h('span', { text: it.label }), it.keys ? h('kbd', { text: it.keys }) : null])));
        this.el.hidden = false;
        // fixed, so the scrolling toolbar does not clip it
        const r = this.button.getBoundingClientRect();
        this.el.style.left = Math.max(8, Math.min(r.left, window.innerWidth - this.el.offsetWidth - 8)) + 'px';
        this.el.style.top = (r.bottom + 4) + 'px';
        this.el.style.maxHeight = Math.max(160, window.innerHeight - r.bottom - 12) + 'px';
        this.button.setAttribute('aria-expanded', 'true');
        const first = this.el.querySelector('button:not([disabled])');
        if (first && this.onOpen) this.onOpen(first);
    }
    close() {
        this.el.hidden = true;
        this.button.setAttribute('aria-expanded', 'false');
    }
}

export function buildToolbar(ctx) {
    const view = () => ctx.view;
    const run = (cmd) => () => { const v = view(); cmd(v.state, v.dispatch, v); v.focus(); };
    const buttons = [];
    const btn = (iconName, title, cmd, { active, label, keys } = {}) => {
        const b = h('button.wk-vbtn', { type: 'button', title: title + (keys ? ' (' + keys + ')' : ''), 'aria-label': title },
            [icon(iconName), label ? h('span.wk-vbtn-label', { text: label }) : null]);
        b.addEventListener('mousedown', (e) => e.preventDefault()); // keep the editor's selection
        b.addEventListener('click', run(cmd));
        buttons.push({ el: b, cmd, active });
        return b;
    };
    const sep = () => h('span.wk-vsep', { 'aria-hidden': 'true' });

    // Text style
    const style = h('select.wk-vstyle', { 'aria-label': 'Text style', title: 'Text style' }, [
        h('option', { value: 'paragraph', text: 'Text' }),
        h('option', { value: 'h2', text: 'Heading' }),
        h('option', { value: 'h3', text: 'Subheading' }),
        h('option', { value: 'h4', text: 'Minor heading' }),
        h('option', { value: 'callout', text: 'Note box', disabled: true }),
        h('option', { value: '', text: '—', disabled: true }),
    ]);
    style.addEventListener('change', () => {
        const v = view();
        const cmd = style.value === 'paragraph' ? C.setParagraph : C.setHeading(Number(style.value.slice(1)));
        cmd(v.state, v.dispatch);
        v.focus();
    });

    const noteBtn = h('button.wk-vbtn', { type: 'button', title: 'Note box', 'aria-label': 'Note box' }, [icon('lightbulb'), h('i.fas.fa-caret-down.wk-vcaret')]);
    const insertBtn = h('button.wk-vbtn.wk-vbtn-insert', { type: 'button', title: 'Insert (or type / on an empty line)', 'aria-label': 'Insert' }, [icon('plus'), h('span.wk-vbtn-label', { text: 'Insert' }), h('i.fas.fa-caret-down.wk-vcaret')]);
    const helpBtn = h('button.wk-vbtn', { type: 'button', title: 'Keyboard shortcuts and tips', 'aria-label': 'Help' }, [icon('circle-question')]);
    helpBtn.addEventListener('click', () => ctx.toggleHelp());

    const bar = h('div.wk-vtoolbar', { role: 'toolbar', 'aria-label': 'Formatting' }, [
        h('div.wk-vgroup', {}, [
            btn('rotate-left', 'Undo', undo, { keys: mod + 'Z' }),
            btn('rotate-right', 'Redo', redo, { keys: isMac ? '⇧⌘Z' : 'Ctrl+Y' }),
        ]),
        sep(),
        h('div.wk-vgroup', {}, [style]),
        sep(),
        h('div.wk-vgroup', {}, [
            btn('bold', 'Bold', C.toggleStrong, { active: (s) => C.markActive(s, marks.strong), keys: mod + 'B' }),
            btn('italic', 'Italic', C.toggleEm, { active: (s) => C.markActive(s, marks.em), keys: mod + 'I' }),
            btn('code', 'Code', C.toggleCode, { active: (s) => C.markActive(s, marks.code), keys: mod + 'E' }),
            btn('link', 'Link', (s, d) => { if (d) ctx.openLink(); return true; }, { active: (s) => !!C.linkAt(s), keys: mod + 'K' }),
        ]),
        sep(),
        h('div.wk-vgroup', {}, [
            btn('list-ul', 'Bulleted list', C.toggleList(nodes.bullet_list), { active: (s) => (C.currentList(s) || {}).node?.type === nodes.bullet_list }),
            btn('list-ol', 'Numbered list', C.toggleList(nodes.ordered_list), { active: (s) => (C.currentList(s) || {}).node?.type === nodes.ordered_list }),
            btn('outdent', 'Move out (Shift+Tab)', C.outdentItem),
            btn('indent', 'Move in (Tab)', C.indentItem),
        ]),
        sep(),
        h('div.wk-vgroup', {}, [
            noteBtn,
            btn('image', 'Image (upload, or paste/drop one)', (s, d) => { if (d) ctx.pickImage(); return true; }),
            btn('table', 'Table', C.insertTable),
            btn('cube', 'Game data block (drops, infobox, stats, lists)', (s, d) => { if (d) ctx.openBlock(null, { name: 'drops', args: '' }); return true; }),
            insertBtn,
        ]),
        h('div.wk-vgroup.wk-vgroup-end', {}, [helpBtn]),
    ]);

    const noteMenu = new Menu(noteBtn, () => {
        const s = view().state;
        const tb = C.currentTextblock(s);
        const cur = tb && tb.node.type === nodes.callout ? tb.node.attrs.style : null;
        return [
            { icon: 'circle-info', label: 'Note', active: cur === 'note', run: run(C.toggleCallout('note')) },
            { icon: 'lightbulb', label: 'Tip', active: cur === 'tip', run: run(C.toggleCallout('tip')) },
            { icon: 'triangle-exclamation', label: 'Warning', active: cur === 'warning', run: run(C.toggleCallout('warning')) },
            ...(cur ? [{ icon: 'xmark', label: 'Back to plain text', run: run(C.setParagraph) }] : []),
        ];
    }, (first) => first.focus(), ctx.host);

    const insertMenu = new Menu(insertBtn, () => {
        const out = [];
        let group = null;
        ctx.items().filter((it) => it.inMenu !== false).forEach((it) => {
            if (it.group !== group) { out.push({ heading: it.groupLabel }); group = it.group; }
            out.push({ icon: it.icon, label: it.label, run: () => { it.run(view()); view().focus(); } });
        });
        return out;
    }, (first) => first.focus(), ctx.host);

    // Table bar: only while the cursor is in a table.
    const tbtn = (iconName, title, cmd, label) => {
        const b = h('button.wk-vbtn.wk-vbtn-sm', { type: 'button', title, 'aria-label': title }, [icon(iconName), label ? h('span.wk-vbtn-label', { text: label }) : null]);
        b.addEventListener('mousedown', (e) => e.preventDefault());
        b.addEventListener('click', run(cmd));
        buttons.push({ el: b, cmd });
        return b;
    };
    const T = C.table;
    const tableBar = h('div.wk-vtablebar', { role: 'toolbar', 'aria-label': 'Table' }, [
        h('span.wk-vtablebar-title', {}, [icon('table'), ' Table']),
        tbtn('arrow-up', 'Add a row above', T.addRowBefore, 'Row above'),
        tbtn('arrow-down', 'Add a row below', T.addRowAfter, 'Row below'),
        tbtn('arrow-left', 'Add a column to the left', T.addColumnBefore, 'Column left'),
        tbtn('arrow-right', 'Add a column to the right', T.addColumnAfter, 'Column right'),
        tbtn('minus', 'Delete this row', T.deleteRow, 'Row'),
        tbtn('minus', 'Delete this column', T.deleteColumn, 'Column'),
        tbtn('heading', 'Header row on/off', T.toggleHeaderRow, 'Header'),
        tbtn('trash', 'Delete the table', T.deleteTable),
    ]);
    tableBar.hidden = true;

    function update(state) {
        for (const b of buttons) {
            const enabled = b.cmd === undo ? undoDepth(state) > 0 : b.cmd === redo ? redoDepth(state) > 0 : safe(() => b.cmd(state, null, ctx.view));
            b.el.disabled = !enabled && !b.active;
            if (b.active) {
                const on = safe(() => b.active(state));
                b.el.classList.toggle('is-active', on);
                b.el.setAttribute('aria-pressed', on ? 'true' : 'false');
            }
        }
        const st = C.blockStyle(state);
        style.value = st && [...style.options].some((o) => o.value === st) ? st : '';
        style.disabled = st === null || st === 'callout' || C.table.isInTable(state);
        const tb = C.currentTextblock(state);
        noteBtn.classList.toggle('is-active', !!(tb && tb.node.type === nodes.callout));
        tableBar.hidden = !C.table.isInTable(state);
    }

    return { bar, tableBar, update, closeMenus: () => { noteMenu.close(); insertMenu.close(); } };
}

function safe(fn) {
    try { return !!fn(); } catch (e) { return false; }
}
