// Wiki markup <-> editor document. The parser follows App\Services\Wiki\WikiMarkup line for line (same block
// order, same inline order: code, escapes, [[links]], [text](url), then ***, **, *), so what the visual editor
// shows is what the page will show. The serializer writes markup that WikiMarkup renders back to the same
// document; tests/Unit/wiki-markup-roundtrip.test.mjs checks both directions against the PHP renderer.
import { schema, CALLOUT_STYLES } from './schema.js';

const WS = ' \t\n\r\0\x0B'; // PHP trim()'s default set
const ltrim = (s, chars = WS) => { let i = 0; while (i < s.length && chars.includes(s[i])) i++; return s.slice(i); };
const rtrim = (s, chars = WS) => { let i = s.length; while (i > 0 && chars.includes(s[i - 1])) i--; return s.slice(0, i); };
const trim = (s, chars = WS) => rtrim(ltrim(s, chars), chars);

// ---------------------------------------------------------------------------------------------------------
// Parsing
// ---------------------------------------------------------------------------------------------------------

const BLOCK_RE = /^\{\{\s*([a-z]+)((?:\s+[a-z]+\s*=\s*[^\s}]+)*)\s*\}\}$/i;
const PAIR_RE = /([a-z]+)\s*=\s*([^\s}]+)/gi;

/** Markup -> ProseMirror document. */
export function parseMarkup(markup) {
    return schema.nodeFromJSON(parseToJSON(markup));
}

export function parseToJSON(markup) {
    const lines = String(markup || '').split(/\r\n|\r|\n/);
    const blocks = [];
    let para = [];

    const flush = () => {
        if (para.length) {
            const content = [];
            para.forEach((line, i) => {
                if (i > 0) content.push({ type: 'hard_break' });
                content.push(...parseInline(line));
            });
            blocks.push(node('paragraph', null, content));
            para = [];
        }
    };

    for (let i = 0; i < lines.length; i++) {
        const line = rtrim(lines[i]);
        const t = ltrim(line);

        if (t === '') { flush(); continue; }

        let m = BLOCK_RE.exec(t);
        if (m) {
            flush();
            blocks.push({ type: 'wiki_block', attrs: { name: m[1].toLowerCase(), args: normaliseArgs(m[2]) } });
            continue;
        }

        m = /^(#{1,4})\s+(.+)$/.exec(t);
        if (m) {
            flush();
            const n = m[1].length;
            const level = Math.max(2, Math.min(4, n + (n === 1 ? 1 : 0)));
            blocks.push(node('heading', { level }, parseInline(trim(m[2], ' \t#'))));
            continue;
        }

        if (/^(-{3,}|\*{3,})$/.test(t)) { flush(); blocks.push({ type: 'horizontal_rule' }); continue; }

        m = /^!\[([^\]]*)\]\(([^)\s]+)\)$/.exec(t);
        if (m) {
            flush();
            const figures = [];
            let im;
            while (i < lines.length && (im = /^!\[([^\]]*)\]\(([^)\s]+)\)$/.exec(trim(lines[i])))) {
                figures.push({ type: 'image', attrs: { src: im[2], caption: im[1] } });
                i++;
            }
            i--;
            blocks.push(figures.length > 1 ? { type: 'gallery', content: figures } : figures[0]);
            continue;
        }

        if (/^([-*]|\d+\.)\s+/.test(t)) {
            flush();
            const items = [];
            let lm;
            while (i < lines.length && (lm = /^(\s*)([-*]|\d+\.)\s+(.*)$/.exec(rtrim(lines[i])))) {
                items.push([Math.floor(lm[1].replace(/\t/g, '  ').length / 2), /^\d/.test(lm[2]) ? 'ordered_list' : 'bullet_list', lm[3]]);
                i++;
            }
            i--;
            blocks.push(...buildLists(items));
            continue;
        }

        if (t.startsWith('>')) {
            flush();
            const quote = [];
            while (i < lines.length && ltrim(lines[i]).startsWith('>')) {
                quote.push(ltrim(ltrim(rtrim(lines[i])).slice(1)));
                i++;
            }
            i--;
            let style = 'note';
            const qm = quote.length ? /^\[!(note|tip|warning)\]\s*(.*)$/i.exec(quote[0]) : null;
            if (qm) {
                style = qm[1].toLowerCase();
                quote[0] = qm[2];
                if (quote[0] === '') quote.shift();
            }
            const content = [];
            quote.forEach((l, k) => {
                if (k > 0) content.push({ type: 'hard_break' });
                content.push(...parseInline(l));
            });
            blocks.push(node('callout', { style }, content));
            continue;
        }

        if (t.startsWith('|')) {
            flush();
            const rows = [];
            while (i < lines.length && ltrim(lines[i]).startsWith('|')) { rows.push(trim(lines[i])); i++; }
            i--;
            blocks.push(buildTable(rows));
            continue;
        }

        para.push(t);
    }
    flush();

    return { type: 'doc', content: blocks.length ? blocks : [{ type: 'paragraph' }] };
}

function node(type, attrs, content) {
    const n = { type };
    if (attrs) n.attrs = attrs;
    if (content && content.length) n.content = content;
    return n;
}

function normaliseArgs(raw) {
    const out = [];
    for (const p of raw.matchAll(PAIR_RE)) out.push(p[1].toLowerCase() + '=' + p[2]);
    return out.join(' ');
}

/** Same stack walk as WikiMarkup::lists (levels never skip; a type change at a level starts a new list). */
function buildLists(items) {
    const roots = [];
    const stack = []; // { type, list }
    for (let [level, type, text] of items) {
        level = Math.min(level, stack.length);
        while (stack.length > level + 1) stack.pop();
        if (stack.length === level + 1 && stack[stack.length - 1].type !== type) stack.pop();
        const item = { type: 'list_item', content: [node('paragraph', null, parseInline(text))] };
        if (stack.length === level + 1) {
            stack[stack.length - 1].list.content.push(item);
        } else {
            const list = { type, content: [item] };
            if (stack.length === 0) {
                roots.push(list);
            } else {
                const parentItems = stack[stack.length - 1].list.content;
                parentItems[parentItems.length - 1].content.push(list);
            }
            stack.push({ type, list });
        }
    }
    return roots;
}

/**
 * Table cells: split on "|", except an escaped "\|" and the "|" of a [[target|text]] link (same as
 * WikiMarkup::splitCells). A row with an unclosed "[[" splits on every unescaped "|".
 */
function splitCells(row) {
    const s = trim(trim(row), '|');
    const cells = [];
    let cur = '', inLink = false;
    for (let i = 0; i < s.length; i++) {
        const c = s[i];
        if (c === '\\' && i + 1 < s.length) { cur += c + s[++i]; }
        else if (!inLink && s.startsWith('[[', i)) { inLink = true; cur += '[['; i++; }
        else if (inLink && s.startsWith(']]', i)) { inLink = false; cur += ']]'; i++; }
        else if (c === '|' && !inLink) { cells.push(cur); cur = ''; }
        else cur += c;
    }
    if (inLink) return s.split(/(?<!\\)\|/).map((x) => trim(x));
    cells.push(cur);
    return cells.map((x) => trim(x));
}
const SEPARATOR_RE = /^\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)*\|?$/;

function buildTable(rows) {
    let head = null;
    if (rows.length >= 2 && SEPARATOR_RE.test(rows[1])) {
        head = splitCells(rows[0]);
        rows = rows.slice(2);
    }
    const body = rows.map(splitCells);
    const width = Math.max(head ? head.length : 0, ...body.map((r) => r.length), 1);
    const row = (cells, cellType) => ({
        type: 'table_row',
        content: Array.from({ length: width }, (_, k) => node(cellType, null, parseInline(cells[k] ?? ''))),
    });
    const content = [];
    if (head) content.push(row(head, 'table_header'));
    body.forEach((r) => content.push(row(r, 'table_cell')));
    if (!content.length) content.push(row([], 'table_cell'));
    return { type: 'table', content };
}

// Placeholders (Unicode private use area) for cut-out pieces and emphasis markers.
const TOKEN_BASE = 0xE000;
const OPEN_BOTH = '', CLOSE_BOTH = '', OPEN_STRONG = '', CLOSE_STRONG = '', OPEN_EM = '', CLOSE_EM = '';

/** One line of inline markup -> text nodes with marks (and nothing else; line breaks are handled by callers). */
export function parseInline(text) {
    const tokens = [];
    const cut = (tok) => { tokens.push(tok); return String.fromCharCode(TOKEN_BASE + tokens.length - 1); };

    let s = text.replace(/[-]/g, ''); // never let typed private-use characters act as tokens
    s = s.replace(/`([^`]+)`/g, (_, c) => cut({ kind: 'code', text: c }));
    s = s.replace(/\\([!-/:-@[-`{-~])/g, (_, c) => cut({ kind: 'lit', text: c }));
    s = s.replace(/\[\[([^\]|]+)(?:\|([^\]]+))?\]\]/g, (_, target, label) => cut({ kind: 'wiki', target: trim(target), label: label === undefined ? null : trim(label) }));
    s = s.replace(/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/gi, (_, label, url) => cut({ kind: 'ext', target: url, label }));

    s = s.replace(/\*\*\*(.+?)\*\*\*(?!\*)/g, OPEN_BOTH + '$1' + CLOSE_BOTH);
    s = s.replace(/\*\*(.+?)\*\*(?!\*)/g, OPEN_STRONG + '$1' + CLOSE_STRONG);
    s = s.replace(/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/g, OPEN_EM + '$1' + CLOSE_EM);

    const out = [];
    let strong = 0, em = 0, buf = '';
    const marks = (extra) => {
        const list = [];
        if (extra && extra.link) list.push(extra.link);
        if (strong > 0) list.push({ type: 'strong' });
        if (em > 0) list.push({ type: 'em' });
        if (extra && extra.code) list.push({ type: 'code' });
        return list;
    };
    const push = (str, extra) => {
        if (!str) return;
        const m = marks(extra);
        const last = out[out.length - 1];
        if (last && sameMarks(last.marks || [], m)) { last.text += str; return; }
        const n = { type: 'text', text: str };
        if (m.length) n.marks = m;
        out.push(n);
    };
    const flushBuf = () => { push(buf); buf = ''; };
    const expand = (str) => str.replace(/[-]/g, (ch) => {
        const tok = tokens[ch.charCodeAt(0) - TOKEN_BASE];
        return tok ? (tok.kind === 'lit' || tok.kind === 'code' ? tok.text : '') : '';
    });

    for (const ch of s) {
        const code = ch.charCodeAt(0);
        if (ch === OPEN_BOTH) { flushBuf(); strong++; em++; continue; }
        if (ch === CLOSE_BOTH) { flushBuf(); strong--; em--; continue; }
        if (ch === OPEN_STRONG) { flushBuf(); strong++; continue; }
        if (ch === CLOSE_STRONG) { flushBuf(); strong--; continue; }
        if (ch === OPEN_EM) { flushBuf(); em++; continue; }
        if (ch === CLOSE_EM) { flushBuf(); em--; continue; }
        if (code >= TOKEN_BASE && code < TOKEN_BASE + tokens.length) {
            const tok = tokens[code - TOKEN_BASE];
            if (tok.kind === 'lit') { buf += tok.text; continue; }
            flushBuf();
            if (tok.kind === 'code') {
                push(tok.text, { code: true });
            } else if (tok.kind === 'wiki') {
                const shown = tok.label === null ? tok.target : null;
                const label = tok.label === null ? tok.target : expand(tok.label);
                push(label, { link: { type: 'link', attrs: { kind: 'wiki', target: tok.target, shown } } });
            } else {
                push(expand(tok.label), { link: { type: 'link', attrs: { kind: 'ext', target: tok.target, shown: null } } });
            }
            continue;
        }
        buf += ch;
    }
    flushBuf();
    return out;
}

function sameMarks(a, b) {
    return a.length === b.length && a.every((m, i) => m.type === b[i].type && JSON.stringify(m.attrs || null) === JSON.stringify(b[i].attrs || null));
}

// ---------------------------------------------------------------------------------------------------------
// Serializing
// ---------------------------------------------------------------------------------------------------------

/** ProseMirror document -> markup. */
export function serializeMarkup(doc) {
    const out = [];
    doc.forEach((block) => {
        const text = serializeBlock(block, 0);
        if (text !== null && text !== '') out.push(text);
    });
    return out.join('\n\n') + (out.length ? '\n' : '');
}

function serializeBlock(block, depth) {
    switch (block.type.name) {
        case 'paragraph': {
            const lines = inlineLines(block).map(escapeLineStart).filter((l) => l.trim() !== '');
            return lines.join('\n');
        }
        case 'heading': {
            const text = inlineLines(block).join(' ').trim();
            return text === '' ? null : '#'.repeat(block.attrs.level) + ' ' + text;
        }
        case 'horizontal_rule':
            return '---';
        case 'image': {
            const caption = block.attrs.caption.replace(/[\][\r\n]/g, '').trim();
            const src = block.attrs.src.replace(/[\s)]/g, '');
            return src ? '![' + caption + '](' + src + ')' : null;
        }
        case 'gallery': {
            const lines = [];
            block.forEach((img) => { const l = serializeBlock(img, depth); if (l) lines.push(l); });
            return lines.length ? lines.join('\n') : null;
        }
        case 'wiki_block':
            return '{{' + block.attrs.name + (block.attrs.args ? ' ' + block.attrs.args : '') + '}}';
        case 'callout': {
            const lines = inlineLines(block).filter((l) => l.trim() !== '');
            const out = lines.map((l) => '> ' + l);
            if (block.attrs.style !== 'note' && CALLOUT_STYLES.includes(block.attrs.style)) {
                // "> [!tip] first line" (the renderer takes the rest of that line as text)
                if (out.length) out[0] = '> [!' + block.attrs.style + '] ' + lines[0];
                else out.push('> [!' + block.attrs.style + ']');
            }
            if (!out.length) out.push('>');
            return out.join('\n');
        }
        case 'bullet_list':
        case 'ordered_list':
            return serializeList(block, depth).join('\n');
        case 'table':
            return serializeTable(block);
        default:
            return null;
    }
}

function serializeList(list, depth) {
    const lines = [];
    let n = 1;
    list.forEach((item) => {
        const marker = list.type.name === 'ordered_list' ? (n++) + '.' : '-';
        let first = true;
        item.forEach((child) => {
            if (child.type.name === 'paragraph') {
                const text = inlineLines(child).join(' ').trim();
                if (first) {
                    // An empty item still needs text after the marker, or the line stops being a list item.
                    lines.push('  '.repeat(depth) + marker + ' ' + (text === '' ? ' ' : text));
                    first = false;
                } else if (text !== '') {
                    lines.push('  '.repeat(depth + 1) + '- ' + text);
                }
            } else {
                if (first) { lines.push('  '.repeat(depth) + marker + '  '); first = false; }
                lines.push(...serializeList(child, depth + 1));
            }
        });
    });
    return lines;
}

function serializeTable(table) {
    const rows = [];
    let headerDone = false;
    table.forEach((row, _o, index) => {
        const cells = [];
        let allHeaders = true;
        row.forEach((cell) => {
            if (cell.type.name !== 'table_header') allHeaders = false;
            let text = inlineLines(cell, { table: true }).join(' ').trim();
            if (/^:?-{2,}:?$/.test(text)) text = '\\' + text; // a cell of dashes would read as the header line
            cells.push(text);
        });
        rows.push('| ' + cells.join(' | ') + ' |');
        if (index === 0 && allHeaders && !headerDone) {
            rows.push('|' + cells.map(() => '---|').join(''));
            headerDone = true;
        }
    });
    return rows.join('\n');
}

/** A line that would start a block (heading, list, note, table, image, block, divider) gets a backslash. */
function escapeLineStart(line) {
    if (/^\d+\.\s/.test(line)) return line.replace(/^(\d+)\./, '$1\\.');
    if (/^(#|>|\||!\[|\{\{|-\s|\+\s)/.test(line) || /^-{3,}\s*$/.test(line)) return '\\' + line;
    return line;
}

const ESCAPE_RE = /[\\`*[\]{}]/g;
const escapeText = (s, table) => {
    let out = s.replace(ESCAPE_RE, '\\$&');
    if (table) out = out.replace(/\|/g, '\\|');
    return out;
};

/**
 * The inline content of a textblock as markup lines (split at hard breaks). Emphasis is written with strong
 * outside em, closed before whitespace at the edges, and never across a line break.
 */
function inlineLines(block, opts = {}) {
    const units = [];
    block.forEach((child) => {
        if (child.type.name === 'hard_break') { units.push({ br: true }); return; }
        if (!child.isText) return;
        const has = (name) => child.marks.find((m) => m.type.name === name);
        const link = has('link');
        units.push({ text: child.text, strong: !!has('strong'), em: !!has('em'), code: !!has('code'), link: link ? link.attrs : null });
    });

    // Merge neighbouring pieces of one link into a single [[...]] / [...](...).
    const merged = [];
    for (const u of units) {
        const prev = merged[merged.length - 1];
        if (u.link && prev && prev.link && !prev.br && sameLink(prev.link, u.link) && prev.strong === u.strong && prev.em === u.em) {
            prev.text += u.text; // formatting inside a link's text isn't expressible in markup
            continue;
        }
        merged.push({ ...u });
    }

    const lines = [];
    let line = '';
    let stack = []; // open emphasis, outermost first: 'strong', 'em'
    const close = (to) => { while (stack.length > to) line += stack.pop() === 'strong' ? '**' : '*'; };
    const open = (name) => { stack.push(name); line += name === 'strong' ? '**' : '*'; };

    // Whitespace at the edge of a styled piece goes outside the markers that close or open there (italic can't
    // start or end with a space in markup), but stays inside markers that continue.
    let pending = '';
    const isSpace = (u) => !u.br && u.text.trim() === '';
    // Italic may stay outside bold ("*a **b** c*") only when the italic goes on after the bold ends; otherwise
    // the markers would collide ("***") and the renderer would nest them wrongly, so bold goes outside.
    const emOuterOk = (from) => {
        for (let j = from + 1; j < merged.length; j++) {
            const v = merged[j];
            if (v.br) return false;
            if (isSpace(v)) continue;
            if (!v.strong) return v.em;
        }
        return false;
    };
    for (let idx = 0; idx < merged.length; idx++) {
        const u = merged[idx];
        if (u.br) { close(0); pending = ''; lines.push(line); line = ''; continue; }

        let core = u.text, lead = '', tail = '';
        const lm = /^\s+/.exec(core); if (lm) { lead = lm[0]; core = core.slice(lead.length); }
        const tm = /\s+$/.exec(core); if (tm) { tail = tm[0]; core = core.slice(0, -tail.length); }

        let want = [];
        if (core !== '') {
            if (u.strong) want.push('strong');
            if (u.em) want.push('em');
            if (want.length === 2 && stack[0] === 'em' && emOuterOk(idx)) want = ['em', 'strong'];
        } else {
            // only whitespace: keep whatever is open, it continues around it
            pending += lead + tail;
            continue;
        }
        let same = 0;
        while (same < stack.length && same < want.length && stack[same] === want[same]) same++;
        close(same);
        line += pending + lead;
        pending = '';
        want.slice(same).forEach(open);

        line += renderPiece(u, core, opts);
        pending = tail;
    }
    close(0);
    line += pending;
    lines.push(line);
    return lines;
}

function sameLink(a, b) {
    return a.kind === b.kind && a.target === b.target && a.shown === b.shown;
}

function renderPiece(u, text, opts) {
    if (u.link) {
        const label = text.replace(/[\r\n]/g, ' ');
        if (u.link.kind === 'ext') {
            const url = u.link.target.replace(/[\s)]/g, '');
            return '[' + (escapeText(label, opts.table) || url) + '](' + url + ')';
        }
        const target = u.link.target.replace(/[\]|\r\n]/g, '').trim();
        if (u.link.shown !== null && label === u.link.shown) return '[[' + target + ']]';
        if (label === target) return '[[' + target + ']]';
        return '[[' + target + '|' + escapeText(label, opts.table) + ']]';
    }
    if (u.code && !text.includes('`') && !(opts.table && text.includes('|'))) return '`' + text + '`';
    return escapeText(text, opts.table);
}
