// Floating UI of the visual editor: the link popover (search pages, monsters, items, or a web address), the
// bubble over a link under the cursor, and the data block popover.
import { h, icon, place, getJSON } from './ui.js';
import { applyLink, removeLink, linkAt } from './commands.js';
import { wikiTargetLabel } from './schema.js';
import { blockSource } from './nodeviews.js';

const cfg = () => window.WikiEditor || {};

/** Closes on outside click and Escape; one popover open at a time. */
class Popover {
    constructor(host, cls) {
        this.host = host;
        this.el = h('div.wk-vpop.' + cls, { role: 'dialog' });
        this.el.hidden = true;
        host.appendChild(this.el);
        this.onDown = (e) => { if (!this.suspended && !this.el.hidden && !this.el.contains(e.target)) this.close(); };
        this.onKey = (e) => { if (!this.suspended && !this.el.hidden && e.key === 'Escape') { e.preventDefault(); this.close(true); } };
        document.addEventListener('mousedown', this.onDown);
        document.addEventListener('keydown', this.onKey, true);
    }
    show(rect) {
        Popover.current && Popover.current !== this && Popover.current.close();
        Popover.current = this;
        this.el.hidden = false;
        place(this.el, this.host, rect);
    }
    close(refocus) {
        if (this.el.hidden) return;
        this.el.hidden = true;
        if (Popover.current === this) Popover.current = null;
        if (refocus && this.view) this.view.focus();
    }
    get open() { return !this.el.hidden; }
}

const looksLikeUrl = (s) => /^https?:\/\/\S+\.\S+$/i.test(s) || /^www\.\S+\.\S+$/i.test(s);

export class LinkPopover extends Popover {
    constructor(host, ctx) {
        super(host, 'wk-vlinkpop');
        this.ctx = ctx;
        this.search = h('input.wk-input', { type: 'search', placeholder: 'Search pages, monsters, items, or paste a web address', 'aria-label': 'Link to', autocomplete: 'off' });
        this.text = h('input.wk-input', { type: 'text', placeholder: 'Text to show', 'aria-label': 'Text to show' });
        this.textRow = h('label.wk-vfield', {}, [h('span', { text: 'Text' }), this.text]);
        this.results = h('div.wk-vresults', { role: 'listbox' });
        this.unlink = h('button.wk-btn.wk-btn-ghost.wk-btn-sm', { type: 'button', onclick: () => { removeLink(this.view.state, this.view.dispatch); this.close(true); } }, [icon('link-slash'), ' Remove link']);
        this.el.append(
            h('div.wk-vpop-title', {}, [icon('link'), ' Link']),
            this.search, this.textRow, this.results,
            h('div.wk-vpop-foot', {}, [this.unlink, h('button.wk-btn.wk-btn-ghost.wk-btn-sm', { type: 'button', onclick: () => this.close(true) }, ['Cancel'])]),
        );
        let timer = null;
        this.search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(() => this.lookup(), 200); this.lookup(true); });
        this.search.addEventListener('keydown', (e) => this.keys(e));
        this.text.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); this.choose(this.active); } });
        this.options = [];
        this.active = 0;
        this.seq = 0;
    }

    openFor(view) {
        this.view = view;
        const state = view.state;
        const existing = linkAt(state);
        const { from, to, empty } = state.selection;
        this.existing = existing;
        const selected = empty ? '' : state.doc.textBetween(from, to, ' ');
        this.search.value = existing ? (existing.attrs.kind === 'ext' ? existing.attrs.target : existing.attrs.target) : selected.trim();
        this.text.value = existing ? existing.text : selected;
        this.textRow.hidden = !existing && !empty ? true : false;
        this.unlink.hidden = !existing;
        const at = view.coordsAtPos(existing ? existing.from : from);
        const end = view.coordsAtPos(existing ? existing.to : to);
        this.show({ left: at.left, top: at.top, bottom: Math.max(at.bottom, end.bottom) });
        this.search.focus();
        this.search.select();
        this.lookup(true);
        this.lookup();
    }

    /** quick: only the options that need no server answer (web address, new page). */
    lookup(quick = false) {
        const q = this.search.value.trim();
        const mine = ++this.seq;
        const base = [];
        if (looksLikeUrl(q)) {
            const url = /^www\./i.test(q) ? 'https://' + q : q;
            base.push({ icon: 'arrow-up-right-from-square', label: 'Web address', detail: url, attrs: { kind: 'ext', target: url, shown: null }, text: url });
        }
        if (quick || q.length < 2 || looksLikeUrl(q)) {
            if (q.length >= 1 && !looksLikeUrl(q)) base.push(this.newPageOption(q));
            this.render(base, q.length < 2 && !base.length ? 'Type a page title, a monster or item name, an id, or a web address.' : null);
            return;
        }
        getJSON(cfg().lookupUrl + '?q=' + encodeURIComponent(q)).then((data) => {
            if (mine !== this.seq) return;
            const opts = [...base];
            (data.pages || []).forEach((p) => opts.push({ icon: 'file-lines', label: p.title, detail: p.draft ? 'page (draft)' : 'page', attrs: { kind: 'wiki', target: p.title, shown: p.title }, text: p.title }));
            (data.npcs || []).forEach((n) => opts.push({ icon: 'skull', label: n.name, detail: 'monster · ' + n.detail + ' · id ' + n.id, attrs: { kind: 'wiki', target: 'npc:' + n.id, shown: n.name }, text: n.name, name: n.name, key: 'npc:' + n.id }));
            (data.items || []).forEach((i) => opts.push({ icon: 'cube', label: i.name, detail: 'item' + (i.detail ? ' · ' + i.detail : '') + ' · id ' + i.id, attrs: { kind: 'wiki', target: 'item:' + i.id, shown: i.name }, text: i.name, name: i.name, key: 'item:' + i.id }));
            if (!(data.pages || []).some((p) => p.title.toLowerCase() === q.toLowerCase())) opts.push(this.newPageOption(q));
            this.render(opts);
        }).catch(() => { if (mine === this.seq) this.render(base, 'Search unavailable (are you still signed in?).'); });
    }

    newPageOption(q) {
        return { icon: 'file-circle-plus', label: q, detail: 'page that does not exist yet (red link)', attrs: { kind: 'wiki', target: q, shown: q }, text: q, missing: true };
    }

    render(opts, hint) {
        this.options = opts;
        this.active = Math.min(this.active, Math.max(0, opts.length - 1));
        this.results.replaceChildren(...opts.map((o, i) => h('button.wk-vresult' + (o.missing ? '.is-missing' : ''), {
            type: 'button', role: 'option', 'data-i': String(i),
            onmousedown: (e) => e.preventDefault(),
            onclick: () => this.choose(i),
            onmousemove: () => { this.active = i; this.highlight(); },
        }, [icon(o.icon), h('span', {}, [h('b', { text: o.label }), h('small', { text: o.detail })])])));
        if (hint) this.results.appendChild(h('p.wk-muted', { text: hint }));
        this.highlight();
    }

    highlight() {
        this.results.querySelectorAll('.wk-vresult').forEach((b) => b.classList.toggle('is-active', Number(b.dataset.i) === this.active));
    }

    keys(e) {
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (!this.options.length) return;
            this.active = (this.active + (e.key === 'ArrowDown' ? 1 : -1) + this.options.length) % this.options.length;
            this.highlight();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            this.choose(this.active);
        }
    }

    choose(i) {
        const o = this.options[i];
        if (!o) return;
        const view = this.view;
        const state = view.state;
        const textWanted = this.textRow.hidden ? null : this.text.value.trim();
        const attrs = { ...o.attrs };
        if (o.key && o.name) this.ctx.known.names.set(o.key, o.name);
        if (o.attrs.kind === 'wiki' && !/^(npc|item):/.test(o.attrs.target)) this.ctx.known.pages.set(o.attrs.target, { exists: !o.missing, draft: /draft/.test(o.detail) });
        let text = textWanted || null;
        if (!text && state.selection.empty && !this.existing) text = o.text;
        applyLink(attrs, text)(state, view.dispatch);
        this.close(true);
    }
}

/** Shown under a link the cursor is in: where it goes, Edit, Remove, Open. */
export class LinkBubble {
    constructor(host, ctx) {
        this.host = host;
        this.ctx = ctx;
        this.label = h('span.wk-vbubble-label');
        this.openBtn = h('a.wk-vbubble-btn', { target: '_blank', rel: 'noopener', title: 'Open in a new tab' }, [icon('arrow-up-right-from-square')]);
        this.el = h('div.wk-vbubble', { role: 'toolbar', 'aria-label': 'Link' }, [
            icon('link'), this.label,
            h('button.wk-vbubble-btn', { type: 'button', title: 'Edit link (Ctrl+K)', onmousedown: (e) => e.preventDefault(), onclick: () => this.ctx.openLink() }, [icon('pen')]),
            h('button.wk-vbubble-btn', { type: 'button', title: 'Remove link', onmousedown: (e) => e.preventDefault(), onclick: () => { removeLink(this.view.state, this.view.dispatch); this.view.focus(); } }, [icon('link-slash')]),
            this.openBtn,
        ]);
        this.el.hidden = true;
        host.appendChild(this.el);
    }

    update(view, popoverOpen) {
        this.view = view;
        const state = view.state;
        const link = !popoverOpen && view.hasFocus() && state.selection.empty ? linkAt(state) : null;
        if (!link) { this.el.hidden = true; return; }
        const { kind, target } = link.attrs;
        const c = cfg();
        let label, href;
        if (kind === 'ext') {
            label = target;
            href = target;
        } else {
            const m = /^(npc|item)\s*:\s*(\d+)$/i.exec(target);
            const page = this.ctx.known.pages.get(target);
            label = m ? wikiTargetLabel(target) + (this.ctx.known.names.get(target) ? ': ' + this.ctx.known.names.get(target) : '') : (page && !page.exists ? target + ' (no page yet)' : target);
            href = m ? c.wikiBase + '/' + m[1].toLowerCase() + '/' + m[2] : c.wikiBase + '/search?q=' + encodeURIComponent(target);
        }
        this.label.textContent = label;
        this.label.title = label;
        this.openBtn.href = href;
        this.el.hidden = false;
        const a = view.coordsAtPos(link.from);
        place(this.el, this.host, { left: a.left, top: a.top, bottom: a.bottom });
    }
}

/** Change a data block: type, what it shows (picked from the game data, or a list), or its raw {{...}} text. */
export class BlockPopover extends Popover {
    constructor(host, ctx) {
        super(host, 'wk-vblockpop');
        this.ctx = ctx;
        const c = cfg();
        this.type = h('select.wk-input', { 'aria-label': 'Block type' }, [
            ['drops', 'Drop table (monster)'], ['infobox', 'Infobox (monster or item)'], ['stats', 'Item stats'],
            ['droppedby', 'Dropped by (item)'], ['loot', 'Loot table (box or chest key)'], ['list', 'List from the game data'],
            ['log', 'Collection log (monster, box or key)'], ['recipe', 'Upgrade recipe (edit as wiki text)'],
        ].map(([v, l]) => h('option', { value: v, text: l })));
        this.listName = h('select.wk-input', { 'aria-label': 'List' }, [
            ...Object.entries(c.lists || {}).map(([v, l]) => h('option', { value: 'name=' + v, text: l })),
            ...(c.slots || []).map((s) => h('option', { value: 'slot=' + s.toLowerCase().replace(/_/g, '-'), text: 'Equipment: ' + s.toLowerCase().replace(/_/g, ' ') })),
        ]);
        this.subject = h('span.wk-vblock-subject');
        this.pick = h('button.wk-btn.wk-btn-ghost.wk-btn-sm', { type: 'button', onclick: () => this.pickSubject() }, [icon('magnifying-glass'), ' Choose…']);
        this.raw = h('input.wk-input.wk-vraw', { type: 'text', spellcheck: 'false', 'aria-label': 'Block as wiki text' });
        this.subjectRow = h('div.wk-vfield', {}, [h('span', { text: 'Shows' }), h('div.wk-vrow', {}, [this.subject, this.pick])]);
        this.listRow = h('label.wk-vfield', {}, [h('span', { text: 'List' }), this.listName]);
        this.el.append(
            h('div.wk-vpop-title', {}, [icon('cube'), ' Game data block']),
            h('label.wk-vfield', {}, [h('span', { text: 'Block' }), this.type]),
            this.subjectRow, this.listRow,
            h('label.wk-vfield', {}, [h('span', { text: 'As wiki text' }), this.raw]),
            h('div.wk-vpop-foot', {}, [
                h('button.wk-btn.wk-btn-sm', { type: 'button', onclick: () => this.apply() }, [icon('check'), ' Apply']),
                h('button.wk-btn.wk-btn-ghost.wk-btn-sm', { type: 'button', onclick: () => this.close(true) }, ['Cancel']),
            ]),
        );
        this.type.addEventListener('change', () => { this.syncRows(); this.toRaw(); });
        this.listName.addEventListener('change', () => this.toRaw());
        this.raw.addEventListener('input', () => this.fromRaw());
        this.raw.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); this.apply(); } });
    }

    /** pos: the block's position (editing) or null (inserting); attrs: starting values. */
    openFor(view, pos, attrs) {
        this.view = view;
        this.pos = pos;
        this.attrs = { name: attrs.name, args: attrs.args || '' };
        this.type.value = this.attrs.name in { drops: 1, infobox: 1, stats: 1, droppedby: 1, loot: 1, list: 1, recipe: 1, log: 1 } ? this.attrs.name : 'drops';
        if (this.attrs.name === 'list' && this.attrs.args) {
            const opt = [...this.listName.options].find((o) => this.attrs.args.split(' ').includes(o.value));
            if (opt) this.listName.value = opt.value;
        }
        this.syncRows();
        this.raw.value = blockSource(this.attrs);
        const rect = pos !== null && view.nodeDOM(pos) ? view.nodeDOM(pos).getBoundingClientRect() : view.coordsAtPos(view.state.selection.from);
        this.show({ left: rect.left, top: rect.top, bottom: pos !== null ? rect.top + 40 : rect.bottom });
        this.type.focus();
        this.subjectName = '';
        // Inserting a new drops/infobox/... block: picking the monster or item inserts it straight away.
        this.autoApply = pos === null && attrs.name !== 'list' && attrs.name !== 'recipe' && !/(npc|item)=/.test(this.attrs.args);
        if (this.autoApply) this.pickSubject();
    }

    syncRows() {
        const isList = this.type.value === 'list';
        this.listRow.hidden = !isList;
        this.subjectRow.hidden = isList || this.type.value === 'recipe';
        const m = /(npc|item)=(\d+)/.exec(this.attrs.args);
        const key = /key=(\S+)/.exec(this.attrs.args);
        this.subject.textContent = key ? 'Log ' + key[1] : m ? (m[1] === 'npc' ? 'Monster ' : 'Item ') + m[2] + (this.subjectName ? ' (' + this.subjectName + ')' : '') : 'nothing chosen yet';
    }

    toRaw() {
        if (this.type.value === 'list') {
            this.attrs = { name: 'list', args: this.listName.value };
        } else if (this.type.value === 'recipe') {
            // made=, needs=, lost=, rate= are typed in the wiki text field
            this.attrs = { name: 'recipe', args: this.attrs.name === 'recipe' ? this.attrs.args : 'make= needs=' };
        } else if (this.type.value === 'log' && /key=\S+/.test(this.attrs.args)) {
            // a log picked by its key (a minigame or event log) is edited as wiki text
            this.attrs = { name: 'log', args: /key=\S+/.exec(this.attrs.args)[0] };
        } else {
            const m = /(npc|item)=(\d+)/.exec(this.attrs.args);
            this.attrs = { name: this.type.value, args: m ? m[1] + '=' + m[2] : '' };
        }
        this.raw.value = blockSource(this.attrs);
        this.syncRows();
    }

    fromRaw() {
        const m = /^\{\{\s*([a-z]+)((?:\s+[a-z]+\s*=\s*[^\s}]+)*)\s*\}\}$/i.exec(this.raw.value.trim());
        this.raw.classList.toggle('is-invalid', !m);
        if (!m) return;
        const args = [...m[2].matchAll(/([a-z]+)\s*=\s*([^\s}]+)/gi)].map((p) => p[1].toLowerCase() + '=' + p[2]).join(' ');
        this.attrs = { name: m[1].toLowerCase(), args };
        if ([...this.type.options].some((o) => o.value === this.attrs.name)) this.type.value = this.attrs.name;
        this.syncRows();
    }

    pickSubject() {
        const type = this.type.value === 'list' ? 'drops' : this.type.value;
        // the shared picker dialog (editor.js); this popover stays open behind it
        this.suspended = true;
        const dialog = document.getElementById('wkPicker');
        if (dialog) dialog.addEventListener('close', () => setTimeout(() => { this.suspended = false; }, 0), { once: true });
        window.WikiEditorText.openPicker('block', '', (picked) => {
            const t = picked.blockType || type;
            this.type.value = t;
            this.subjectName = picked.name || '';
            this.attrs = { name: t, args: picked.kind + '=' + picked.id };
            this.raw.value = blockSource(this.attrs);
            this.syncRows();
            if (this.autoApply) { this.autoApply = false; this.apply(); }
        }, type);
    }

    apply() {
        if (this.raw.classList.contains('is-invalid')) return;
        if (this.attrs.name === 'recipe') {
            const ok = /(^| )make=\d+/.test(this.attrs.args) && /(^| )needs=\d/.test(this.attrs.args);
            this.raw.classList.toggle('is-invalid', !ok);
            if (!ok) return;
        } else if (this.attrs.name !== 'list' && !/(npc|item)=\d+/.test(this.attrs.args)) {
            this.subject.textContent = 'choose a monster or item first';
            this.subject.classList.add('is-invalid');
            return;
        }
        this.subject.classList.remove('is-invalid');
        this.ctx.putBlock(this.pos, { ...this.attrs });
        this.close(true);
    }
}

export { Popover };
