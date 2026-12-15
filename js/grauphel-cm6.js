import { EditorState, RangeSetBuilder } from './cm-state.js';
import { EditorView, Decoration, ViewPlugin, keymap } from './cm-view.js';
import { defaultKeymap, history, historyKeymap } from './cm-commands.js';

function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function buildLiveDecorations(view, noteTitles) {
    const builder = new RangeSetBuilder();
    const decorations = [];
    const sel = view.state.selection.main;

    const sortedTitles = [...noteTitles]
        .filter(t => t && t.trim().length > 0)
        .sort((a, b) => b.length - a.length);

    const titleRegex = sortedTitles.length > 0
        ? new RegExp(`(?<![\\p{L}\\p{N}_])(${sortedTitles.map(escapeRegex).join('|')})(?![\\p{L}\\p{N}_])`, 'giu')
        : null;

    for (const { from, to } of view.visibleRanges) {
        let pos = from;
        while (pos <= to) {
            const line = view.state.doc.lineAt(pos);
            const text = line.text;

            if (line.number === 1 && text.length > 0) {
                decorations.push({ from: line.from, to: line.to, deco: Decoration.mark({ class: 'cm-tb-title' }) });
            } else {
                const bulletMatch = text.match(/^(\s*-\s+)/);
                if (bulletMatch) {
                    decorations.push({ from: line.from, to: line.from + bulletMatch[1].length, deco: Decoration.mark({ class: 'cm-tb-bullet' }) });
                }

                const inlineRegex = /(`[^`\n]+`|==[^=\n]+==|\*[^\*\n]+\*|_[^_\n]+_|~[^~\n]+~)/g;
                let m;
                while ((m = inlineRegex.exec(text)) !== null) {
                    const token = m[0];
                    const start = line.from + m.index;
                    const end = start + token.length;
                    let delimLen = 1;
                    let cls = '';

                    if (token.startsWith('`')) { delimLen = 1; cls = 'cm-tb-mono'; }
                    else if (token.startsWith('==')) { delimLen = 2; cls = 'cm-tb-highlight'; }
                    else if (token.startsWith('*')) { delimLen = 1; cls = 'cm-tb-bold'; }
                    else if (token.startsWith('_')) { delimLen = 1; cls = 'cm-tb-italic'; }
                    else if (token.startsWith('~')) { delimLen = 1; cls = 'cm-tb-strike'; }

                    decorations.push({ from: start, to: end, deco: Decoration.mark({ class: cls }) });

                    const cursorInside = sel.from <= end && sel.to >= start;
                    if (!cursorInside) {
                        decorations.push({ from: start, to: start + delimLen, deco: Decoration.replace({}) });
                        decorations.push({ from: end - delimLen, to: end, deco: Decoration.replace({}) });
                    }
                }

                if (titleRegex) {
                    titleRegex.lastIndex = 0;
                    let tm;
                    while ((tm = titleRegex.exec(text)) !== null) {
                        const lStart = line.from + tm.index;
                        const lEnd = lStart + tm[0].length;
                        decorations.push({ from: lStart, to: lEnd, deco: Decoration.mark({ class: 'cm-tb-link' }) });
                    }
                }
            }
            pos = line.to + 1;
        }
    }

    decorations.sort((a, b) => a.from - b.from || a.to - b.to);
    for (const d of decorations) {
        if (d.from < d.to) builder.add(d.from, d.to, d.deco);
    }
    return builder.finish();
}

function handleEnterBullet(view) {
    const sel = view.state.selection.main;
    if (!sel.empty) return false;

    const line = view.state.doc.lineAt(sel.head);
    const beforeCursor = line.text.slice(0, sel.head - line.from);

    // Empty bullet ("- " or "  - ") -> remove bullet and exit list
    const emptyBullet = beforeCursor.match(/^(\s*-\s*)$/);
    if (emptyBullet && sel.head === line.to) {
        view.dispatch({
            changes: { from: line.from, to: line.to, insert: '' },
            selection: { anchor: line.from }
        });
        return true;
    }

    // Non-empty bullet ("- item" or "  - item") -> continue with same indent
    const bulletMatch = beforeCursor.match(/^(\s*-\s+)/);
    if (bulletMatch) {
        const prefix = '\n' + bulletMatch[1];
        view.dispatch({
            changes: { from: sel.head, to: sel.head, insert: prefix },
            selection: { anchor: sel.head + prefix.length }
        });
        return true;
    }

    return false;
}

function indentBullet(view) {
    const sel = view.state.selection.main;
    const line = view.state.doc.lineAt(sel.head);
    if (!/^\s*-\s/.test(line.text)) return false;

    view.dispatch({
        changes: { from: line.from, to: line.from, insert: '  ' },
        selection: { anchor: sel.anchor + 2, head: sel.head + 2 }
    });
    return true;
}

function outdentBullet(view) {
    const sel = view.state.selection.main;
    const line = view.state.doc.lineAt(sel.head);
    const match = line.text.match(/^( {1,2}|\t)(?=\s*-\s)/);
    if (!match) return false;

    const removeLen = match[1].length;
    view.dispatch({
        changes: { from: line.from, to: line.from + removeLen, insert: '' },
        selection: {
            anchor: Math.max(line.from, sel.anchor - removeLen),
            head: Math.max(line.from, sel.head - removeLen)
        }
    });
    return true;
}

export function createEditor(parentEl, initialDoc, noteTitles) {
    const livePlugin = ViewPlugin.fromClass(
        class {
            constructor(view) { this.decorations = buildLiveDecorations(view, noteTitles); }
            update(update) {
                if (update.docChanged || update.viewportChanged || update.selectionSet) {
                    this.decorations = buildLiveDecorations(update.view, noteTitles);
                }
            }
        },
        { decorations: v => v.decorations }
    );

    const state = EditorState.create({
        doc: initialDoc,
        extensions: [history(),
            keymap.of([
                { key: 'Enter', run: handleEnterBullet },
                { key: 'Tab', run: indentBullet },
                { key: 'Shift-Tab', run: outdentBullet },
                ...defaultKeymap,
                ...historyKeymap
            ]),
            EditorView.lineWrapping,
            livePlugin],
    });

    return new EditorView({ state, parent: parentEl });
}

