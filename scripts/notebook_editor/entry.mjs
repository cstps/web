/*
 * Notebook 코드 편집기.
 * 다시 만들 때: npm ci && npm run build
 */
import { EditorState, Compartment, Prec } from "@codemirror/state";
import {
    EditorView, keymap, lineNumbers, highlightActiveLine, drawSelection, highlightSpecialChars
} from "@codemirror/view";
import {
    defaultKeymap, history, historyKeymap, indentMore, indentLess, undo, redo
} from "@codemirror/commands";
import {
    indentUnit, bracketMatching, indentOnInput, syntaxHighlighting, defaultHighlightStyle
} from "@codemirror/language";
import { python } from "@codemirror/lang-python";
import { closeBrackets, closeBracketsKeymap } from "@codemirror/autocomplete";

const STRAIGHT = { "\u201c": "\"", "\u201d": "\"", "\u2018": "'", "\u2019": "'" };

// 휴대기기 자판이 넣는 둥근 따옴표를 Python 따옴표로 바꾼다. 붙여넣은 글은 바꾸지 않는다.
const straightQuotes = EditorView.inputHandler.of(function (view, from, to, text) {
    if (!Object.prototype.hasOwnProperty.call(STRAIGHT, text)) return false;
    const quote = STRAIGHT[text];
    view.dispatch(view.state.update({
        changes: { from: from, to: to, insert: quote },
        selection: { anchor: from + 1 },
        userEvent: "input.type", scrollIntoView: true
    }));
    return true;
});

window.NotebookEditor = {
    create: function (options) {
        const access = new Compartment();
        const locked = function (value) {
            return [EditorState.readOnly.of(value), EditorView.editable.of(!value)];
        };
        const command = function (callback) {
            return function () { callback(); return true; };
        };

        const view = new EditorView({
            parent: options.parent,
            state: EditorState.create({
                doc: options.doc || "",
                extensions: [
                    Prec.highest(keymap.of([
                        { key: "Shift-Enter", run: command(options.onRunNext) },
                        { key: "Mod-Enter", run: command(options.onRun) }
                    ])),
                    lineNumbers(), history(), drawSelection(), highlightSpecialChars(),
                    highlightActiveLine(), indentOnInput(), bracketMatching(), closeBrackets(),
                    straightQuotes, python(), indentUnit.of("    "), EditorState.tabSize.of(4),
                    syntaxHighlighting(defaultHighlightStyle),
                    keymap.of([
                        ...closeBracketsKeymap, ...defaultKeymap, ...historyKeymap,
                        // Esc를 누른 뒤 Tab을 누르면 편집기 밖으로 이동한다.
                        { key: "Tab", run: indentMore, shift: indentLess }
                    ]),
                    EditorView.contentAttributes.of({ "aria-label": options.label || "Python 코드" }),
                    EditorView.updateListener.of(function (update) {
                        if (update.docChanged) options.onChange(update.state.doc.toString());
                        if (update.focusChanged) options.onFocus(update.view.hasFocus);
                    }),
                    access.of(locked(options.readOnly === true))
                ]
            })
        });

        return {
            focus: function () { view.focus(); },
            getValue: function () { return view.state.doc.toString(); },
            setReadOnly: function (value) {
                view.dispatch({ effects: access.reconfigure(locked(value === true)) });
            },
            insert: function (text, back) {
                view.dispatch(view.state.replaceSelection(text));
                if (back) {
                    view.dispatch({ selection: { anchor: view.state.selection.main.head - back } });
                }
                view.focus();
            },
            indent: function () { indentMore(view); view.focus(); },
            outdent: function () { indentLess(view); view.focus(); },
            undo: function () { undo(view); view.focus(); },
            redo: function () { redo(view); view.focus(); },
            refresh: function () { view.requestMeasure(); },
            destroy: function () { view.destroy(); }
        };
    }
};
