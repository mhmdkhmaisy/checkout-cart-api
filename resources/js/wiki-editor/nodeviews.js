// Custom renderings inside the visual editor: game data blocks (drawn by the server, like the real page),
// images with an editable caption, and note boxes with a style switch.
import { NodeSelection } from 'prosemirror-state';
import { h, icon, csrfFetch } from './ui.js';
import { imageAllowed, imageUrl, CALLOUT_STYLES } from './schema.js';

// ---- Data blocks --------------------------------------------------------------------------------------------

export const blockSource = (attrs) => '{{' + attrs.name + (attrs.args ? ' ' + attrs.args : '') + '}}';

const BLOCK_LABELS = { infobox: 'Infobox', drops: 'Drop table', stats: 'Item stats', droppedby: 'Dropped by', loot: 'Loot table', log: 'Collection log', list: 'List', recipe: 'Upgrade recipe' };

export function describeBlock(attrs) {
    const args = Object.fromEntries(attrs.args.split(' ').filter(Boolean).map((p) => p.split('=')));
    const what = args.npc ? 'monster ' + args.npc : args.item ? 'item ' + args.item : args.make ? 'makes item ' + args.make : args.name ? args.name.replace(/-/g, ' ')
        : args.slot ? args.slot.replace(/-/g, ' ') + ' slot' : '';
    return (BLOCK_LABELS[attrs.name] || attrs.name) + (what ? ' · ' + what : '');
}

// One request per distinct block, shared by every copy of it and kept for the page's lifetime.
const previews = new Map();
function preview(source) {
    if (!previews.has(source)) {
        const cfg = window.WikiEditor || {};
        previews.set(source, csrfFetch(cfg.previewUrl, { content: source }).then((j) => j.html || '').catch((e) => {
            previews.delete(source);
            throw e;
        }));
    }
    return previews.get(source);
}

// Previews load when they scroll near the screen, so long pages with many blocks open instantly.
let observer = null;
function whenVisible(el, load) {
    if (!('IntersectionObserver' in window)) { load(); return; }
    observer = observer || new IntersectionObserver((entries) => {
        entries.forEach((e) => {
            if (e.isIntersecting) { observer.unobserve(e.target); e.target.__load && e.target.__load(); }
        });
    }, { rootMargin: '300px 0px' });
    el.__load = load;
    observer.observe(el);
}

export class WikiBlockView {
    constructor(node, view, getPos, ctx) {
        this.node = node;
        this.view = view;
        this.getPos = getPos;
        this.ctx = ctx;
        this.label = h('span.wk-vblock-label');
        this.body = h('div.wk-vblock-body');
        this.dom = h('div.wk-vblock', { contenteditable: 'false', 'data-drag-handle': '' }, [
            h('div.wk-vblock-head', {}, [
                icon('cube'), this.label,
                h('span.wk-vblock-actions', {}, [
                    h('button.wk-vbtn-mini', { type: 'button', title: 'Change this block', onclick: () => this.ctx.editBlock(this.getPos()) }, [icon('pen'), ' Change']),
                    h('button.wk-vbtn-mini', { type: 'button', title: 'Remove this block', onclick: () => this.remove() }, [icon('trash')]),
                ]),
            ]),
            this.body,
        ]);
        this.render();
    }

    render() {
        const source = blockSource(this.node.attrs);
        this.source = source;
        this.label.textContent = describeBlock(this.node.attrs);
        this.label.title = source;
        this.body.replaceChildren(h('div.wk-vblock-loading', {}, [icon('spinner'), ' Loading preview…']));
        whenVisible(this.body, () => {
            preview(source).then((html) => {
                if (this.source !== source) return;
                this.body.innerHTML = html; // our own server's rendering (WikiBlocks escapes all data)
            }).catch(() => {
                if (this.source !== source) return;
                this.body.replaceChildren(h('div.wk-problem', { text: 'Preview unavailable (are you still signed in?). The block is kept: ' + source }));
            });
        });
    }

    remove() {
        const pos = this.getPos();
        this.view.dispatch(this.view.state.tr.delete(pos, pos + this.node.nodeSize));
        this.view.focus();
    }

    update(node) {
        if (node.type !== this.node.type) return false;
        const changed = node.attrs.name !== this.node.attrs.name || node.attrs.args !== this.node.attrs.args;
        this.node = node;
        if (changed) this.render();
        return true;
    }

    selectNode() { this.dom.classList.add('is-selected'); }
    deselectNode() { this.dom.classList.remove('is-selected'); }
    stopEvent(e) { return !!e.target.closest && !!e.target.closest('.wk-vblock-actions'); }
    ignoreMutation() { return true; }
    destroy() { if (observer) observer.unobserve(this.body); }
}

// ---- Images -------------------------------------------------------------------------------------------------

export class ImageView {
    constructor(node, view, getPos) {
        this.node = node;
        this.view = view;
        this.getPos = getPos;
        this.img = h('img', { alt: '', draggable: 'false', loading: 'lazy' });
        this.warn = h('div.wk-problem', { text: 'Images must be uploaded or use an https:// address; this one will not show on the page.' });
        this.caption = h('input.wk-vimage-caption', { type: 'text', placeholder: 'Add a caption (optional)', maxlength: '200', 'aria-label': 'Image caption' });
        this.caption.addEventListener('change', () => this.saveCaption());
        this.caption.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); this.saveCaption(); this.view.focus(); }
            if (e.key === 'Escape') { this.caption.value = this.node.attrs.caption; this.view.focus(); }
        });
        this.dom = h('figure.wk-figure.wk-vimage', { contenteditable: 'false' }, [this.img, this.warn, this.caption]);
        this.render();
    }

    render() {
        const { src, caption } = this.node.attrs;
        this.img.src = imageUrl(src);
        this.img.alt = caption;
        this.warn.hidden = imageAllowed(src);
        if (document.activeElement !== this.caption) this.caption.value = caption;
    }

    saveCaption() {
        const caption = this.caption.value.replace(/[\][\r\n]/g, '').trim();
        if (caption === this.node.attrs.caption) return;
        this.view.dispatch(this.view.state.tr.setNodeMarkup(this.getPos(), null, { ...this.node.attrs, caption }));
    }

    update(node) {
        if (node.type !== this.node.type) return false;
        this.node = node;
        this.render();
        return true;
    }

    selectNode() { this.dom.classList.add('is-selected'); }
    deselectNode() { this.dom.classList.remove('is-selected'); }
    stopEvent(e) { return e.target === this.caption; }
    ignoreMutation() { return true; }
}

// ---- Note boxes ---------------------------------------------------------------------------------------------

const STYLE_LABELS = { note: 'Note', tip: 'Tip', warning: 'Warning' };
const STYLE_ICONS = { note: 'circle-info', tip: 'lightbulb', warning: 'triangle-exclamation' };

export class CalloutView {
    constructor(node, view, getPos) {
        this.node = node;
        this.view = view;
        this.getPos = getPos;
        this.badge = h('button.wk-vcallout-style', { type: 'button', contenteditable: 'false', title: 'Change the box style' });
        this.badge.addEventListener('mousedown', (e) => e.preventDefault());
        this.badge.addEventListener('click', () => this.cycle());
        this.contentDOM = h('div.wk-vcallout-text');
        this.dom = h('div', {}, [this.badge, this.contentDOM]);
        this.render();
    }

    render() {
        const style = this.node.attrs.style;
        this.dom.className = 'wk-callout wk-callout-' + style + ' wk-vcallout';
        this.badge.replaceChildren(icon(STYLE_ICONS[style] || 'circle-info'), ' ' + (STYLE_LABELS[style] || style));
    }

    cycle() {
        const styles = CALLOUT_STYLES;
        const next = styles[(styles.indexOf(this.node.attrs.style) + 1) % styles.length];
        this.view.dispatch(this.view.state.tr.setNodeMarkup(this.getPos(), null, { style: next }));
    }

    update(node) {
        if (node.type !== this.node.type) return false;
        this.node = node;
        this.render();
        return true;
    }

    stopEvent(e) { return this.badge.contains(e.target); }
    ignoreMutation(m) { return m.type !== 'selection' && this.badge.contains(m.target); }
}

export function selectNodeAt(view, pos) {
    view.dispatch(view.state.tr.setSelection(NodeSelection.create(view.state.doc, pos)));
}
