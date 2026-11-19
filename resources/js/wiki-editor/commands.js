// Editing commands of the visual editor. Each is a ProseMirror command: (state, dispatch?, view?) => boolean,
// so the toolbar can also ask "would this work here?" (dispatch omitted) to enable or disable a button.
import { setBlockType, toggleMark, lift } from 'prosemirror-commands';
import { wrapInList, liftListItem, sinkListItem } from 'prosemirror-schema-list';
import { TextSelection, NodeSelection } from 'prosemirror-state';
import { addRowAfter, addRowBefore, addColumnAfter, addColumnBefore, deleteRow, deleteColumn, deleteTable,
    toggleHeaderRow, isInTable } from 'prosemirror-tables';
import { schema } from './schema.js';

const { nodes, marks } = schema;

export const toggleStrong = toggleMark(marks.strong);
export const toggleEm = toggleMark(marks.em);
export const toggleCode = toggleMark(marks.code);

export function markActive(state, type) {
    const { from, $from, to, empty } = state.selection;
    if (empty) return !!type.isInSet(state.storedMarks || $from.marks());
    return state.doc.rangeHasMark(from, to, type);
}

/** The textblock the cursor is in: {node, depth}. */
export function currentTextblock(state) {
    const { $from } = state.selection;
    for (let d = $from.depth; d > 0; d--) {
        if ($from.node(d).isTextblock) return { node: $from.node(d), depth: d };
    }
    return null;
}

/** "paragraph" | "h2" | "h3" | "h4" | "callout" | null */
export function blockStyle(state) {
    if (state.selection instanceof NodeSelection) return null;
    const tb = currentTextblock(state);
    if (!tb) return null;
    if (tb.node.type === nodes.heading) return 'h' + tb.node.attrs.level;
    return tb.node.type.name;
}

export const setParagraph = setBlockType(nodes.paragraph);
export const setHeading = (level) => setBlockType(nodes.heading, { level });

/** Turns textblocks into a note box of a style, changes the style, or (same style again) back into text. */
export function toggleCallout(style) {
    return (state, dispatch) => {
        const tb = currentTextblock(state);
        if (tb && tb.node.type === nodes.callout) {
            if (tb.node.attrs.style === style) return setParagraph(state, dispatch);
            if (dispatch) {
                dispatch(state.tr.setNodeMarkup(state.selection.$from.before(tb.depth), null, { style }));
            }
            return true;
        }
        return setBlockType(nodes.callout, { style })(state, dispatch);
    };
}

/** The list the cursor is directly in: {node, pos} or null. */
export function currentList(state) {
    const { $from } = state.selection;
    for (let d = $from.depth; d > 0; d--) {
        const n = $from.node(d);
        if (n.type === nodes.bullet_list || n.type === nodes.ordered_list) return { node: n, pos: $from.before(d) };
    }
    return null;
}

/** Bullet/numbered list button: wraps in a list, switches the list type, or (same type) lifts out of it. */
export function toggleList(type) {
    return (state, dispatch) => {
        const list = currentList(state);
        if (list) {
            if (list.node.type === type) return liftListItem(nodes.list_item)(state, dispatch);
            if (dispatch) dispatch(state.tr.setNodeMarkup(list.pos, type));
            return true;
        }
        return wrapInList(type)(state, dispatch);
    };
}

export const indentItem = sinkListItem(nodes.list_item);
export const outdentItem = liftListItem(nodes.list_item);

/** Puts a block node (image, data block, divider, table) at the cursor, on its own line. */
export function insertBlock(node, { selectIt = false, enter = false } = {}) {
    return (state, dispatch) => {
        const { $from } = state.selection;
        // Only where a block may go (not inside a table cell or list text).
        let depth = $from.depth;
        while (depth > 0 && !$from.node(depth - 1).type.contentMatch.matchType(node.type)) depth--;
        if (depth === 0 && !state.doc.type.contentMatch.matchType(node.type)) return false;
        if ($from.node(depth > 0 ? depth - 1 : 0).type.spec.tableRole) return false;
        if (!dispatch) return true;

        let tr = state.tr;
        const tb = currentTextblock(state);
        let insertPos;
        if (tb && tb.node.content.size === 0 && tb.node.type === nodes.paragraph && tb.depth === depth) {
            // An empty paragraph: replace it.
            const start = $from.before(tb.depth);
            tr = tr.replaceWith(start, start + tb.node.nodeSize, node);
            insertPos = start;
        } else {
            const after = depth > 0 ? $from.after(depth) : state.selection.to;
            tr = tr.insert(after, node);
            insertPos = after;
        }
        // Keep a paragraph after it so the writer can carry on typing.
        const end = insertPos + node.nodeSize;
        const $end = tr.doc.resolve(end);
        if (!$end.nodeAfter || !$end.nodeAfter.isTextblock) tr = tr.insert(end, nodes.paragraph.create());
        if (selectIt) tr = tr.setSelection(NodeSelection.create(tr.doc, insertPos));
        else if (enter) tr = tr.setSelection(TextSelection.near(tr.doc.resolve(insertPos + 1)));
        else tr = tr.setSelection(TextSelection.near(tr.doc.resolve(end + 1)));
        dispatch(tr.scrollIntoView());
        return true;
    };
}

export const insertDivider = insertBlock(nodes.horizontal_rule.create());

export function createTable(rows = 3, cols = 3) {
    const cell = (type) => nodes[type].create();
    const row = (type) => nodes.table_row.create(null, Array.from({ length: cols }, () => cell(type)));
    return nodes.table.create(null, [row('table_header'), ...Array.from({ length: rows - 1 }, () => row('table_cell'))]);
}

export function insertTable(state, dispatch) {
    if (isInTable(state)) return false;
    return insertBlock(createTable(), { enter: true })(state, dispatch);
}

export const table = { addRowBefore, addRowAfter, addColumnBefore, addColumnAfter, deleteRow, deleteColumn, deleteTable, toggleHeaderRow, isInTable };

/** The link around the cursor: {from, to, attrs, text} or null. */
export function linkAt(state, pos = state.selection.from) {
    const $pos = state.doc.resolve(pos);
    const parent = $pos.parent;
    if (!parent.inlineContent) return null;
    const start = $pos.start();
    let found = null;
    let runFrom = null, runTo = null, runAttrs = null;
    parent.forEach((child, offset) => {
        const m = marks.link.isInSet(child.marks);
        const from = start + offset, to = from + child.nodeSize;
        if (m && runAttrs && JSON.stringify(m.attrs) === JSON.stringify(runAttrs) && from === runTo) {
            runTo = to;
        } else if (m) {
            runFrom = from; runTo = to; runAttrs = m.attrs;
        } else {
            runFrom = runTo = runAttrs = null;
        }
        if (runAttrs && pos >= runFrom && pos <= runTo && (pos > runFrom || pos < runTo || runFrom === runTo)) {
            found = { from: runFrom, to: runTo, attrs: runAttrs };
        }
    });
    if (found) found.text = state.doc.textBetween(found.from, found.to);
    return found;
}

/** Sets a link on the selection, or inserts `text` as a link when nothing is selected. */
export function applyLink(attrs, text) {
    return (state, dispatch) => {
        if (!dispatch) return true;
        const mark = marks.link.create(attrs);
        let { from, to, empty } = state.selection;
        const existing = linkAt(state);
        if (empty && existing) { from = existing.from; to = existing.to; empty = false; }
        let tr = state.tr;
        if (empty || (text && text !== state.doc.textBetween(from, to))) {
            const label = text || attrs.shown || attrs.target;
            const keep = state.doc.resolve(from).marks().filter((m) => m.type !== marks.link);
            tr = tr.replaceWith(from, to, schema.text(label, [...keep, mark]));
            to = from + label.length;
        } else {
            tr = tr.removeMark(from, to, marks.link).addMark(from, to, mark);
        }
        tr = tr.setSelection(TextSelection.create(tr.doc, to)).removeStoredMark(marks.link);
        dispatch(tr.scrollIntoView());
        return true;
    };
}

export function removeLink(state, dispatch) {
    const link = linkAt(state);
    const { from, to, empty } = state.selection;
    if (!link && (empty || !state.doc.rangeHasMark(from, to, marks.link))) return false;
    if (dispatch) {
        const range = link && empty ? link : { from, to };
        dispatch(state.tr.removeMark(range.from, range.to, marks.link));
    }
    return true;
}

/** Backspace at the start of a heading or note box turns it back into a paragraph. */
export function resetBlockAtStart(state, dispatch) {
    const { $cursor } = state.selection;
    if (!$cursor || $cursor.parentOffset > 0) return false;
    const type = $cursor.parent.type;
    if (type !== nodes.heading && type !== nodes.callout) return false;
    return setParagraph(state, dispatch);
}

/**
 * Enter in a note box: a new line in the box; Enter on an empty last line leaves the box (markup notes are lines
 * of one "> " block, so they hold line breaks, not paragraphs).
 */
export function calloutEnter(state, dispatch) {
    const { $cursor } = state.selection;
    if (!$cursor || $cursor.parent.type !== nodes.callout) return false;
    if (!dispatch) return true;
    const parent = $cursor.parent;
    const atEnd = $cursor.parentOffset === parent.content.size;
    const before = $cursor.nodeBefore;
    if (atEnd && (parent.content.size === 0 || (before && before.type === nodes.hard_break))) {
        let tr = state.tr;
        if (before && before.type === nodes.hard_break) tr = tr.delete($cursor.pos - 1, $cursor.pos);
        const after = tr.mapping.map($cursor.after());
        tr = tr.insert(after, nodes.paragraph.create());
        tr = tr.setSelection(TextSelection.create(tr.doc, after + 1));
        dispatch(tr.scrollIntoView());
        return true;
    }
    dispatch(state.tr.replaceSelectionWith(nodes.hard_break.create()).scrollIntoView());
    return true;
}

export function hardBreak(state, dispatch) {
    const { $from } = state.selection;
    if (!$from.parent.inlineContent || $from.parent.type.spec.tableRole) {
        if ($from.parent.type.spec.tableRole && dispatch) dispatch(state.tr.insertText(' '));
        return !!$from.parent.type.spec.tableRole;
    }
    // A list item or heading is one line in markup.
    for (let d = $from.depth; d > 0; d--) {
        const n = $from.node(d);
        if (n.type === nodes.heading || n.type === nodes.list_item) return false;
    }
    if (dispatch) dispatch(state.tr.replaceSelectionWith(nodes.hard_break.create()).scrollIntoView());
    return true;
}

export { lift };
