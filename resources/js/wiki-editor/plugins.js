// Editor plugins: markdown-style typing shortcuts, red links and game names, image uploads by paste/drop,
// pasting wiki markup, the empty-page placeholder and the "/" command menu.
import { Plugin, PluginKey, TextSelection } from 'prosemirror-state';
import { Decoration, DecorationSet } from 'prosemirror-view';
import { Slice } from 'prosemirror-model';
import { InputRule, inputRules, wrappingInputRule, textblockTypeInputRule } from 'prosemirror-inputrules';
import { schema } from './schema.js';
import { parseMarkup } from './markup.js';
import { h, icon, idle, csrfFetch, place } from './ui.js';

const { nodes, marks } = schema;

// ---- Typing shortcuts -------------------------------------------------------------------------------------

/** "**text**" typed -> bold "text" (match[1] is the text between the markers). */
function markRule(regexp, markType) {
    return new InputRule(regexp, (state, match, start, end) => {
        const inner = match[1];
        const innerStart = start + match[0].lastIndexOf(inner);
        const innerEnd = innerStart + inner.length;
        const tr = state.tr;
        if (innerEnd < end) tr.delete(innerEnd, end); // closing marker (its last character isn't inserted yet)
        if (innerStart > start) tr.delete(start, innerStart); // opening marker
        tr.addMark(start, start + inner.length, markType.create()).removeStoredMark(markType);
        return tr;
    });
}

export function typingRules(ctx) {
    const rules = [
        textblockTypeInputRule(/^(#{1,4})\s$/, nodes.heading, (m) => ({ level: Math.max(2, Math.min(4, m[1].length === 1 ? 2 : m[1].length)) })),
        wrappingInputRule(/^\s*([-*])\s$/, nodes.bullet_list),
        wrappingInputRule(/^(\d+)\.\s$/, nodes.ordered_list),
        textblockTypeInputRule(/^>\s?\[!(note|tip|warning)\]\s$/i, nodes.callout, (m) => ({ style: m[1].toLowerCase() })),
        textblockTypeInputRule(/^>\s$/, nodes.callout, { style: 'note' }),
        // "> " has already made a note box, so "[!tip] " at its start picks the style
        new InputRule(/^\[!(note|tip|warning)\]\s$/i, (state, match, start, end) => {
            const $start = state.doc.resolve(start);
            if ($start.parent.type !== nodes.callout) return null;
            return state.tr.delete(start, end).setNodeMarkup($start.before(), null, { style: match[1].toLowerCase() });
        }),
        new InputRule(/^(?:---|\*\*\*)$/, (state, match, start, end) => {
            const $start = state.doc.resolve(start);
            if ($start.parent.type !== nodes.paragraph || $start.depth !== 1) return null;
            const from = $start.before(), to = $start.after();
            const tr = state.tr.replaceWith(from, to, [nodes.horizontal_rule.create(), nodes.paragraph.create()]);
            return tr.setSelection(TextSelection.create(tr.doc, from + 2));
        }),
        markRule(/\*\*((?:[^*]+))\*\*$/, marks.strong),
        markRule(/(?<![*\w])\*([^*\s](?:[^*]*[^*\s])?)\*$/, marks.em),
        markRule(/`([^`]+)`$/, marks.code),
        // "[[" opens the link search, "{{" the data block menu
        new InputRule(/\[\[$/, (state, match, start, end) => {
            setTimeout(() => ctx.openLink(), 0);
            return state.tr.delete(start, end);
        }),
        new InputRule(/\{\{$/, (state, match, start, end) => {
            setTimeout(() => ctx.openSlash('data'), 0);
            return state.tr.delete(start, end);
        }),
    ];
    return inputRules({ rules });
}

// ---- Red links and game names -------------------------------------------------------------------------------

export const resolveKey = new PluginKey('wkResolve');

/** Every run of wiki link text in the document: [{from, to, attrs, text}] */
export function wikiLinks(doc) {
    const out = [];
    doc.descendants((node, pos) => {
        if (!node.isText) return;
        const m = marks.link.isInSet(node.marks);
        if (!m || m.attrs.kind !== 'wiki') return;
        const last = out[out.length - 1];
        if (last && last.to === pos && last.attrs.target === m.attrs.target && last.attrs.shown === m.attrs.shown) {
            last.to = pos + node.nodeSize;
            last.text += node.text;
        } else {
            out.push({ from: pos, to: pos + node.nodeSize, attrs: m.attrs, text: node.text });
        }
    });
    return out;
}

export function resolvePlugin(ctx) {
    const pages = ctx.known.pages; // target -> {exists, draft}
    const names = ctx.known.names; // "npc:1" -> name|null
    const inFlight = new Set();

    const decorate = (doc) => {
        const decos = [];
        for (const l of wikiLinks(doc)) {
            const t = l.attrs.target;
            let cls = null;
            if (/^(npc|item)\s*:/i.test(t)) { if (names.has(t) && names.get(t) === null) cls = 'wk-link-gone'; }
            else if (pages.has(t)) cls = pages.get(t).exists ? (pages.get(t).draft ? 'is-draft' : null) : 'wk-link-missing';
            if (cls) decos.push(Decoration.inline(l.from, l.to, { class: cls }));
        }
        return DecorationSet.create(doc, decos);
    };

    const refresh = (view) => {
        const links = wikiLinks(view.state.doc);
        const missing = [...new Set(links.map((l) => l.attrs.target))].filter((t) => !(pages.has(t) || names.has(t)) && !inFlight.has(t));
        const finish = () => {
            const state = view.state;
            let tr = state.tr;
            // [[npc:1]] written without text shows the game's name.
            for (const l of wikiLinks(state.doc)) {
                const name = names.get(l.attrs.target);
                if (name && l.attrs.shown === l.attrs.target && l.text === l.attrs.target) {
                    const from = tr.mapping.map(l.from), to = tr.mapping.map(l.to);
                    const keep = state.doc.resolve(l.from + 1).marks().filter((m) => m.type !== marks.link);
                    tr = tr.replaceWith(from, to, schema.text(name, [...keep, marks.link.create({ ...l.attrs, shown: name })]));
                }
            }
            tr.setMeta(resolveKey, decorate(tr.doc)).setMeta('addToHistory', false);
            view.dispatch(tr);
        };
        if (!missing.length) { finish(); return; }
        missing.forEach((t) => inFlight.add(t));
        const cfg = window.WikiEditor || {};
        csrfFetch(cfg.resolveUrl, { targets: missing.slice(0, 300) }).then((j) => {
            Object.entries(j.pages || {}).forEach(([t, v]) => pages.set(t, v));
            Object.entries(j.names || {}).forEach(([t, v]) => names.set(t, v));
        }).catch(() => {}).finally(() => {
            missing.forEach((t) => inFlight.delete(t));
            if (!view.isDestroyed) finish();
        });
    };

    return new Plugin({
        key: resolveKey,
        state: {
            init: () => DecorationSet.empty,
            apply: (tr, set) => tr.getMeta(resolveKey) || set.map(tr.mapping, tr.doc),
        },
        props: { decorations: (state) => resolveKey.getState(state) },
        view(view) {
            const run = idle(() => { if (!view.isDestroyed) refresh(view); }, 450);
            setTimeout(() => { if (!view.isDestroyed) refresh(view); }, 0); // first look-up straight away
            return {
                update(v, prev) { if (v.state.doc !== prev.doc && !v.state.tr.getMeta(resolveKey)) run(); },
                destroy() { run.cancel(); },
            };
        },
    });
}

// ---- Image uploads (button, paste, drop) ------------------------------------------------------------------

export const uploadKey = new PluginKey('wkUpload');

export function uploadPlugin(ctx) {
    const images = (list) => Array.from(list || []).filter((f) => /^image\/(png|jpeg|gif|webp)$/.test(f.type));
    return new Plugin({
        key: uploadKey,
        state: {
            init: () => DecorationSet.empty,
            apply(tr, set) {
                set = set.map(tr.mapping, tr.doc);
                const action = tr.getMeta(uploadKey);
                if (action && action.add) {
                    const widget = h('div.wk-vuploading', {}, [icon('spinner'), ' Uploading ' + action.add.name + '…']);
                    set = set.add(tr.doc, [Decoration.widget(action.add.pos, widget, { id: action.add.id })]);
                } else if (action && action.remove) {
                    set = set.remove(set.find(null, null, (spec) => spec.id === action.remove.id));
                }
                return set;
            },
        },
        props: {
            decorations: (state) => uploadKey.getState(state),
            handlePaste(view, event) {
                const files = images(event.clipboardData && event.clipboardData.files);
                if (!files.length) return false;
                files.forEach((f) => startUpload(view, f, ctx));
                return true;
            },
            handleDrop(view, event, slice, moved) {
                const files = images(event.dataTransfer && event.dataTransfer.files);
                if (moved || !files.length) return false;
                const at = view.posAtCoords({ left: event.clientX, top: event.clientY });
                files.forEach((f) => startUpload(view, f, ctx, at ? at.pos : null));
                event.preventDefault();
                return true;
            },
        },
    });
}

/** Top-level position after the block holding pos (where an image can go). */
function blockBoundary(doc, pos) {
    const $pos = doc.resolve(Math.max(0, Math.min(pos, doc.content.size)));
    return $pos.depth === 0 ? $pos.pos : $pos.after(1);
}

export function startUpload(view, file, ctx, pos = null) {
    const id = {};
    const at = blockBoundary(view.state.doc, pos === null ? view.state.selection.from : pos);
    view.dispatch(view.state.tr.setMeta(uploadKey, { add: { id, pos: at, name: file.name || 'image' } }));
    window.WikiEditorText.upload(file).then((j) => {
        const found = uploadKey.getState(view.state).find(null, null, (spec) => spec.id === id);
        if (!found.length) return;
        const where = found[0].from;
        const image = nodes.image.create({ src: j.url, caption: j.caption || '' });
        view.dispatch(view.state.tr.insert(where, image).setMeta(uploadKey, { remove: { id } }));
        ctx.status('Image uploaded.');
    }).catch((err) => {
        view.dispatch(view.state.tr.setMeta(uploadKey, { remove: { id } }));
        ctx.status('Upload failed: ' + err.message, true);
    });
}

// ---- Pasting wiki markup ------------------------------------------------------------------------------------

const MARKUP_HINT = /(^|\n)\s*(#{1,4}\s|[-*]\s|\d+\.\s|>\s|\|.*\||\{\{)|\[\[[^\]]+\]\]|\*\*[^*\n]+\*\*/;

/** Text pasted from a markup page (or the text editor) arrives formatted. */
export function clipboardTextParser(text) {
    if (!MARKUP_HINT.test(text)) return null;
    const doc = parseMarkup(text);
    return Slice.maxOpen(doc.content);
}

// ---- Placeholder ------------------------------------------------------------------------------------------

export function placeholderPlugin(text) {
    return new Plugin({
        props: {
            decorations(state) {
                const doc = state.doc;
                if (doc.childCount !== 1 || !doc.firstChild.isTextblock || doc.firstChild.content.size) return null;
                return DecorationSet.create(doc, [Decoration.node(0, doc.firstChild.nodeSize, { class: 'wk-vempty', 'data-placeholder': text })]);
            },
        },
    });
}

// ---- "/" command menu ----------------------------------------------------------------------------------------

export const slashKey = new PluginKey('wkSlash');

/**
 * Typing "/" at the start of an empty line opens a menu of everything that can be inserted; typing filters it,
 * arrows choose, Enter runs. ctx.items() gives [{label, hint, icon, keywords, group, run(view)}].
 */
export function slashPlugin(ctx) {
    let menu = null, list = null, index = 0, shown = [];

    const close = (view) => {
        if (slashKey.getState(view.state).active) view.dispatch(view.state.tr.setMeta(slashKey, { active: false }));
    };
    const run = (view, item) => {
        const st = slashKey.getState(view.state);
        let tr = view.state.tr.setMeta(slashKey, { active: false });
        if (st.from !== null) tr = tr.delete(st.from, view.state.selection.from);
        view.dispatch(tr);
        item.run(view);
        view.focus();
    };

    return new Plugin({
        key: slashKey,
        state: {
            init: () => ({ active: false, from: null, query: '', group: null }),
            apply(tr, prev, oldState, newState) {
                const meta = tr.getMeta(slashKey);
                if (meta) return { ...prev, ...meta, query: meta.query ?? '' };
                if (!prev.active) return prev;
                if (prev.from === null) return prev; // opened from "{{" or a button: no typed query
                const from = tr.mapping.map(prev.from);
                const { $from, empty } = newState.selection;
                if (!empty || $from.pos <= from) return { active: false, from: null, query: '' };
                const typed = newState.doc.textBetween(from, $from.pos, '\n', '\n');
                if (!typed.startsWith('/') || typed.includes('\n') || /\s\s/.test(typed) || typed.length > 30) return { active: false, from: null, query: '' };
                return { ...prev, from, query: typed.slice(1) };
            },
        },
        props: {
            handleTextInput(view, from, to, text) {
                if (text[0] !== '/' || text.length > 30 || /\s/.test(text)) return false;
                const $from = view.state.doc.resolve(from);
                if (!$from.parent.isTextblock || $from.parent.content.size !== 0 || $from.parent.type.spec.tableRole) return false;
                const tr = view.state.tr.insertText(text, from, to).setMeta(slashKey, { active: true, from, query: text.slice(1), group: null });
                view.dispatch(tr);
                return true;
            },
            handleKeyDown(view, e) {
                const st = slashKey.getState(view.state);
                if (!st.active) return false;
                if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                    if (!shown.length) return true;
                    index = (index + (e.key === 'ArrowDown' ? 1 : -1) + shown.length) % shown.length;
                    highlight();
                    return true;
                }
                if (e.key === 'Enter' || e.key === 'Tab') {
                    if (!shown.length) { close(view); return e.key === 'Tab'; }
                    run(view, shown[index]);
                    return true;
                }
                if (e.key === 'Escape') { close(view); return true; }
                return false;
            },
        },
        view(view) {
            menu = h('div.wk-vpop.wk-vslash', { role: 'listbox', 'aria-label': 'Insert' });
            menu.hidden = true;
            ctx.host.appendChild(menu);
            const onDocDown = (e) => { if (!menu.hidden && !menu.contains(e.target)) close(view); };
            document.addEventListener('mousedown', onDocDown);
            return {
                update(v) {
                    const st = slashKey.getState(v.state);
                    if (!st.active) { menu.hidden = true; return; }
                    const q = st.query.toLowerCase().trim();
                    shown = ctx.items().filter((it) => (!st.group || it.group === st.group)
                        && (!q || (it.label + ' ' + (it.keywords || '')).toLowerCase().includes(q)));
                    index = Math.min(index, Math.max(0, shown.length - 1));
                    if (st.query === '' && !st.group) index = 0;
                    list = h('div.wk-vslash-list');
                    let lastGroup = null;
                    shown.forEach((it, i) => {
                        if (it.group !== lastGroup) { list.appendChild(h('div.wk-vslash-group', { text: it.groupLabel || it.group })); lastGroup = it.group; }
                        list.appendChild(h('button.wk-vslash-item', {
                            type: 'button', role: 'option', 'data-i': String(i),
                            onmousedown: (e) => { e.preventDefault(); run(v, it); },
                            onmousemove: () => { if (index !== i) { index = i; highlight(); } },
                        }, [icon(it.icon), h('span', {}, [h('b', { text: it.label }), it.hint ? h('small', { text: it.hint }) : null])]));
                    });
                    if (!shown.length) list.appendChild(h('div.wk-vslash-none', { text: 'Nothing matches "' + st.query + '"' }));
                    menu.replaceChildren(list);
                    menu.hidden = false;
                    highlight();
                    const pos = st.from !== null ? st.from : v.state.selection.from;
                    const c = v.coordsAtPos(pos);
                    place(menu, ctx.host, { left: c.left, right: c.right, top: c.top, bottom: c.bottom });
                },
                destroy() { document.removeEventListener('mousedown', onDocDown); menu.remove(); },
            };
        },
    });

    function highlight() {
        if (!list) return;
        list.querySelectorAll('.wk-vslash-item').forEach((b) => {
            const on = Number(b.dataset.i) === index;
            b.classList.toggle('is-active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            if (on) { // scroll inside the menu only (scrollIntoView would also scroll the page)
                if (b.offsetTop < menu.scrollTop) menu.scrollTop = b.offsetTop - 4;
                else if (b.offsetTop + b.offsetHeight > menu.scrollTop + menu.clientHeight) menu.scrollTop = b.offsetTop + b.offsetHeight - menu.clientHeight + 4;
            }
        });
    }
}
