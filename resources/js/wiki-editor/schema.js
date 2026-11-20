// Document schema of the wiki's visual editor. It only holds what wiki markup can express
// (App\Services\Wiki\WikiMarkup), so every document saves to markup and back without loss.
import { Schema } from 'prosemirror-model';
import { tableNodes } from 'prosemirror-tables';

export const CALLOUT_STYLES = ['note', 'tip', 'warning'];

const tables = tableNodes({
    tableGroup: 'block',
    cellContent: 'inline*',
    cellAttributes: {},
});
// Cells are one line of text in markup: no merged cells.
for (const name of ['table_cell', 'table_header']) {
    tables[name].attrs = { colspan: { default: 1 }, rowspan: { default: 1 }, colwidth: { default: null } };
}

export const schema = new Schema({
    nodes: {
        doc: { content: 'block+' },

        paragraph: {
            content: 'inline*',
            group: 'block',
            parseDOM: [{ tag: 'p' }],
            toDOM: () => ['p', 0],
        },

        heading: {
            attrs: { level: { default: 2 } },
            content: 'inline*',
            group: 'block',
            defining: true,
            parseDOM: [
                { tag: 'h1', attrs: { level: 2 } },
                { tag: 'h2', attrs: { level: 2 } },
                { tag: 'h3', attrs: { level: 3 } },
                { tag: 'h4', attrs: { level: 4 } },
                { tag: 'h5', attrs: { level: 4 } },
                { tag: 'h6', attrs: { level: 4 } },
            ],
            toDOM: (node) => ['h' + node.attrs.level, 0],
        },

        callout: {
            attrs: { style: { default: 'note' } },
            content: 'inline*',
            group: 'block',
            defining: true,
            parseDOM: [
                {
                    tag: 'div.wk-callout',
                    getAttrs: (dom) => ({ style: CALLOUT_STYLES.find((s) => dom.classList.contains('wk-callout-' + s)) || 'note' }),
                },
                { tag: 'blockquote', attrs: { style: 'note' } },
            ],
            toDOM: (node) => ['div', { class: 'wk-callout wk-callout-' + node.attrs.style }, 0],
        },

        horizontal_rule: {
            group: 'block',
            parseDOM: [{ tag: 'hr' }],
            toDOM: () => ['hr'],
        },

        bullet_list: {
            content: 'list_item+',
            group: 'block',
            parseDOM: [{ tag: 'ul' }],
            toDOM: () => ['ul', 0],
        },

        ordered_list: {
            content: 'list_item+',
            group: 'block',
            parseDOM: [{ tag: 'ol' }],
            toDOM: () => ['ol', 0],
        },

        // One line of text, then optional nested lists (markup: "- text", nested by 2 spaces).
        list_item: {
            content: 'paragraph (bullet_list | ordered_list)*',
            defining: true,
            parseDOM: [{ tag: 'li' }],
            toDOM: () => ['li', 0],
        },

        // Image lines with no blank line between them: one row of pictures.
        gallery: {
            content: 'image+',
            group: 'block',
            parseDOM: [{ tag: 'div.wk-gallery' }],
            toDOM: () => ['div', { class: 'wk-gallery' }, 0],
        },

        // ![caption](src): an uploaded /assets/wiki-uploads/... file, a /assets/wiki/images/... file or an https address.
        image: {
            attrs: { src: { default: '' }, caption: { default: '' } },
            group: 'block',
            atom: true,
            draggable: true,
            parseDOM: [
                {
                    tag: 'img[src]',
                    getAttrs: (dom) => {
                        const src = dom.getAttribute('src') || '';
                        return imageAllowed(src) ? { src: normaliseImageSrc(src), caption: dom.getAttribute('alt') || '' } : false;
                    },
                },
            ],
            toDOM: (node) => ['figure', { class: 'wk-figure' }, ['img', { src: imageUrl(node.attrs.src), alt: node.attrs.caption }]],
        },

        // {{name key=value ...}}: a block of game data, drawn by the server (App\Services\Wiki\WikiBlocks).
        wiki_block: {
            attrs: { name: {}, args: { default: '' } },
            group: 'block',
            atom: true,
            draggable: true,
            selectable: true,
            parseDOM: [{ tag: 'div[data-wiki-block]', getAttrs: (dom) => ({ name: dom.dataset.name, args: dom.dataset.args || '' }) }],
            toDOM: (node) => ['div', { 'data-wiki-block': '', 'data-name': node.attrs.name, 'data-args': node.attrs.args }],
        },

        ...tables,

        text: { group: 'inline' },

        hard_break: {
            inline: true,
            group: 'inline',
            selectable: false,
            parseDOM: [{ tag: 'br' }],
            toDOM: () => ['br'],
        },
    },

    marks: {
        // kind "wiki": [[target|text]] (a page title, npc:ID or item:ID); kind "ext": [text](https://...).
        // shown: for a wiki link written without its own text, the text it shows; when the text still equals it,
        // the link saves without "|text".
        link: {
            attrs: { kind: { default: 'wiki' }, target: {}, shown: { default: null } },
            inclusive: false,
            parseDOM: [
                {
                    tag: 'a[href]',
                    getAttrs: (dom) => {
                        const href = dom.getAttribute('href') || '';
                        if (/^https?:\/\//i.test(href) && !isOwnWikiUrl(href)) return { kind: 'ext', target: href };
                        const page = wikiTargetFromHref(href);
                        return page ? { kind: 'wiki', target: page } : false;
                    },
                },
            ],
            toDOM: (mark) => ['a', {
                class: mark.attrs.kind === 'ext' ? 'wk-extlink' : 'wk-link',
                href: mark.attrs.kind === 'ext' ? mark.attrs.target : '#',
                'data-target': mark.attrs.target,
                title: mark.attrs.kind === 'ext' ? mark.attrs.target : wikiTargetLabel(mark.attrs.target),
                rel: 'nofollow noopener',
            }, 0],
        },

        strong: {
            parseDOM: [
                { tag: 'strong' },
                { tag: 'b', getAttrs: (node) => node.style.fontWeight !== 'normal' && null },
                { style: 'font-weight', getAttrs: (value) => /^(bold(er)?|[6-9]\d{2,})$/.test(value) && null },
            ],
            toDOM: () => ['strong', 0],
        },

        em: {
            parseDOM: [{ tag: 'i' }, { tag: 'em' }, { style: 'font-style=italic' }],
            toDOM: () => ['em', 0],
        },

        code: {
            excludes: '_',
            parseDOM: [{ tag: 'code' }],
            toDOM: () => ['code', 0],
        },
    },
});

/** Same rule as WikiMarkup::image: uploads, the wiki's own images, or https. */
export function imageAllowed(src) {
    return ((src.startsWith('/assets/wiki-uploads/') || src.startsWith('/assets/wiki/images/')) && !src.includes('..'))
        || /^https:\/\/[^\s"<>]+$/i.test(src)
        || (typeof location !== 'undefined' && src.startsWith(location.origin) && src.includes('/assets/wiki-uploads/'));
}

/** Absolute URLs of our own uploads become the site-relative form the markup stores. */
export function normaliseImageSrc(src) {
    const i = src.indexOf('/assets/wiki-uploads/');
    return i > 0 && !/^https:\/\/(?!localhost)/i.test(src.slice(0, i)) ? src.slice(i) : src;
}

/** Where to load an image from in the editor (uploads are site-relative; the site may live in a subfolder). */
export function imageUrl(src) {
    if (src.startsWith('/assets/') && typeof window !== 'undefined' && window.WikiEditor && window.WikiEditor.assetBase) {
        return window.WikiEditor.assetBase.replace(/\/$/, '') + src;
    }
    return src;
}

export function wikiTargetLabel(target) {
    const m = /^(npc|item)\s*:\s*(\d+)$/i.exec(target);
    return m ? (m[1].toLowerCase() === 'npc' ? 'Monster ' : 'Item ') + m[2] : 'Wiki page: ' + target;
}

function isOwnWikiUrl(href) {
    return typeof location !== 'undefined' && href.startsWith(location.origin) && /\/wiki\//.test(href);
}

/** A pasted link to one of our wiki pages becomes a wiki link (npc/item pages by id, written pages by slug). */
function wikiTargetFromHref(href) {
    let m = /\/wiki\/(npc|item)\/(\d+)(?:[?#]|$)/.exec(href);
    if (m) return m[1] + ':' + m[2];
    m = /\/wiki\/([a-z0-9]+(?:-[a-z0-9]+)*)(?:[?#]|$)/.exec(href);
    if (m && !['search', 'manage', 'category', 'list', 'random'].includes(m[1])) return m[1].replace(/-/g, ' ');
    return null;
}
