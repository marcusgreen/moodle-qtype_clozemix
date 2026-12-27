// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, or agreed to in writing, software
// distributed under the License is distributed on an "AS IS" BASIS,
// WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
// See the GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle. If not, see <https://www.gnu.org/licenses/>.

/**
 * CodeMirror 6 source editor with Clozemix IntelliSense (completion,
 * hover docs and lint) for the question text field.
 *
 * Pattern follows report_sql/editor: the editor replaces a textarea,
 * mirrors every change back into it (so form submit is unchanged), and
 * any failure before/during build leaves the plain textarea usable.
 *
 * @module     qtype_clozemix/editor
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {
    EditorState,
    EditorView,
    keymap,
    hoverTooltip,
    lineNumbers,
    highlightActiveLine,
    highlightActiveLineGutter,
    drawSelection,
    dropCursor,
    rectangularSelection,
    crosshairCursor,
    highlightSpecialChars,
    foldGutter,
    bracketMatching,
    indentOnInput,
    acceptCompletion,
    autocompletion,
    completionKeymap,
    closeBrackets,
    closeBracketsKeymap,
    snippet,
    history,
    historyKeymap,
    defaultKeymap,
    linter,
    lintGutter,
} from './codemirror-lazy';
import {getStrings} from 'core/str';
import {getCompletions, diagnose, hoverInfo, GLOSS_KEYS} from './cloze-context';
import {openDialogue} from './cloze-dialogue';
import {findBlockAt} from './cloze-block';

/** Diagnostic lang keys (resolved like the gloss keys). */
const DIAG_KEYS = [
    'clozeerrunclosed', 'clozeerrtypecode', 'clozeerrunknownkw',
    'clozeerrconflict', 'clozeerremptyanswer', 'clozeerrcommas',
    'clozeerrsize', 'clozeerrplaceholder',
];

/** English fallbacks, used if the lang strings cannot be loaded. */
const FALLBACKS = {
    clozekwsa: 'Short answer (all answers correct by default)',
    clozekwnum: 'Numerical answer',
    clozekwmc: 'Multiple choice, single answer',
    clozekwcase: 'Case-sensitive short answer',
    clozekwshuffled: 'Shuffle the choices',
    clozekwdropdown: 'Drop-down menu in the text (default)',
    clozekwvertical: 'Vertical list of choices',
    clozekwhorizontal: 'Horizontal list of choices',
    clozekwcheckboxes: 'Multi-response: several answers can be selected',
    clozekwpts: 'Marks for this sub-question (e.g. 2 pts:)',
    clozekwsize: 'Width of the answer box in characters, e.g. size 20 (text and numerical gaps)',
    clozekwplaceholder: 'Hint text shown in the empty answer box, e.g. placeholder "one word"',
    clozetypenumerical: 'Classic: numerical',
    clozetypesa: 'Classic: short answer',
    clozetypesac: 'Classic: short answer, case-sensitive',
    clozetypemc: 'Classic: multiple choice drop-down',
    clozetypemcv: 'Classic: multiple choice vertical',
    clozetypemch: 'Classic: multiple choice horizontal',
    clozetypemcs: 'Classic: multiple choice shuffled',
    clozetypemcvs: 'Classic: multiple choice vertical shuffled',
    clozetypemchs: 'Classic: multiple choice horizontal shuffled',
    clozetypemr: 'Classic: multi-response',
    clozetypemrh: 'Classic: multi-response horizontal',
    clozetypemrs: 'Classic: multi-response shuffled',
    clozetypemrhs: 'Classic: multi-response horizontal shuffled',
    clozetmplsa: 'New short-answer block',
    clozetmplmc: 'New multiple-choice block (first answer correct)',
    clozetmplpts: 'New block worth 2 marks',
    clozetmplcheckboxes: 'New multi-response block',
    clozetmplclassic: 'New block in classic syntax',
    clozefrcorrect: 'Fully correct answer (=)',
    clozefrpercent: 'Partial credit, e.g. 50%',
    clozefrnegative: 'Negative credit, e.g. -25%',
    clozecatchall: 'Catch-all answer (*)',
    clozefeedback: 'Per-answer feedback (#...)',
    clozetolerance: 'Accepted error, e.g. ±0.5',
    clozeerrunclosed: 'Unclosed { — this block has no closing brace.',
    clozeerrtypecode: 'Unknown classic type code.',
    clozeerrunknownkw: 'Unknown keyword.',
    clozeerrcommas: 'Answers look comma-separated. Use | between answers (simple syntax) '
        + 'or ~ (classic syntax).',
    clozeerrconflict: 'Conflicting or duplicated keywords.',
    clozeerremptyanswer: 'Empty answer.',
    clozeerrsize: 'The gap width (size) must be a whole number from 1 to 100.',
    clozeerrplaceholder: 'Placeholder text needs closing double quotes and 1 to 100 characters.',
    clozesourceeditor: 'Cloze source editor (CodeMirror)',
    clozehtmleditor: 'Rich-text (HTML) editor',
    clozedlginsertgap: 'Insert gap',
    clozedlgeditgap: 'Edit gap',
    clozedlggaphelp: 'Insert a gap at the cursor, or edit the gap the cursor is in (Alt+Enter)',
};

/**
 * Load every gloss/diagnostic string once, falling back to English.
 *
 * @returns {Promise<Object>} map of lang key to string.
 */
/** Toggle button labels, loaded alongside the gloss keys. */
const EXTRA_KEYS = ['clozesourceeditor', 'clozehtmleditor', 'clozedlginsertgap', 'clozedlgeditgap', 'clozedlggaphelp'];

const loadStrings = () => getStrings(
    [...GLOSS_KEYS, ...DIAG_KEYS, ...EXTRA_KEYS].map(key => ({key, component: 'qtype_clozemix'}))
).then(strings => {
    const map = {...FALLBACKS};
    [...GLOSS_KEYS, ...DIAG_KEYS, ...EXTRA_KEYS].forEach((key, i) => {
        if (strings[i]) {
            map[key] = strings[i];
        }
    });
    return map;
}).catch(() => ({...FALLBACKS}));

/**
 * Find the rich-text editor's root element wrapping the textarea.
 *
 * @param {HTMLTextAreaElement} textarea
 * @returns {Element}
 */
const findEditorRoot = (textarea) => document.getElementById(textarea.id + '_editorwrapper')
    || document.getElementById(textarea.id + '_editor')
    || textarea.closest('.editor_atto_wrap')
    || textarea.parentElement;

/**
 * Read the current content from whichever rich editor owns the textarea
 * (TinyMCE instance, Atto contenteditable), falling back to the textarea.
 *
 * @param {HTMLTextAreaElement} textarea
 * @param {Element} root
 * @returns {string}
 */
const getRichValue = (textarea, root) => {
    const tiny = window.tinymce?.get?.(textarea.id);
    if (tiny) {
        return tiny.getContent() ?? textarea.value;
    }
    const editable = root.querySelector?.('[contenteditable="true"]');
    return editable ? editable.innerHTML : textarea.value;
};

/**
 * Write content back into the rich editor (and the textarea), so toggling
 * back — and the editor's own submit-time sync — sees the fresh text.
 *
 * @param {HTMLTextAreaElement} textarea
 * @param {Element} root
 * @param {string} value
 */
const setRichValue = (textarea, root, value) => {
    const tiny = window.tinymce?.get?.(textarea.id);
    if (tiny) {
        tiny.setContent(value);
    } else {
        const editable = root.querySelector?.('[contenteditable="true"]');
        if (editable) {
            editable.innerHTML = value;
            editable.dispatchEvent(new InputEvent('input', {bubbles: true}));
        }
    }
    textarea.value = value;
};

/**
 * Initialise the Clozemix source-editor toggle on the textarea with the
 * given id. The rich-text editor stays the default view; the toggle
 * switches to the CodeMirror source view (built lazily on first use)
 * and back, both sharing the same textarea.
 *
 * @param {string} targetid - The id of the textarea element to enhance.
 */
export const init = (targetid) => {
    const textarea = document.getElementById(targetid);
    if (!textarea || textarea.dataset.clozeEnhanced) {
        return;
    }
    textarea.dataset.clozeEnhanced = '1';
    loadStrings().then(glosses => setupToggle(textarea, glosses)).catch(() => setupToggle(textarea, {...FALLBACKS}));
};

/**
 * Add the HTML/source toggle button and wire up mode switching.
 *
 * @param {HTMLTextAreaElement} textarea
 * @param {Object} glosses
 */
const setupToggle = (textarea, glosses) => {
    const root = findEditorRoot(textarea);
    if (!root || !root.parentNode) {
        return;
    }

    const bar = document.createElement('div');
    bar.className = 'mb-1 text-end';
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-outline-secondary btn-sm';
    button.id = 'cloze-editor-toggle';
    button.textContent = glosses.clozesourceeditor || FALLBACKS.clozesourceeditor;
    // Gap dialogue button, only shown in source mode. Its label follows the
    // cursor: "Edit gap" inside a {...} block, "Insert gap" elsewhere.
    const dialogueButton = document.createElement('button');
    dialogueButton.type = 'button';
    dialogueButton.className = 'btn btn-outline-secondary btn-sm me-2';
    dialogueButton.id = 'cloze-dialogue-button';
    dialogueButton.title = glosses.clozedlggaphelp || FALLBACKS.clozedlggaphelp;
    dialogueButton.hidden = true;
    const icon = document.createElement('span');
    icon.className = 'font-monospace fw-bold me-1';
    icon.setAttribute('aria-hidden', 'true');
    icon.textContent = '{ }';
    const label = document.createElement('span');
    label.textContent = glosses.clozedlginsertgap || FALLBACKS.clozedlginsertgap;
    dialogueButton.append(icon, label);
    bar.appendChild(dialogueButton);
    bar.appendChild(button);
    root.parentNode.insertBefore(bar, root);

    let view = null;
    let container = null;
    let sourceMode = false;

    // If the form is submitted while in source mode, push the CodeMirror
    // text into the rich editor first (capture phase), so Atto/Tiny's own
    // submit-time sync copies the fresh content rather than stale HTML.
    if (textarea.form) {
        textarea.form.addEventListener('submit', () => {
            if (sourceMode && view) {
                setRichValue(textarea, root, view.state.doc.toString());
            }
        }, true);
    }

    let inGap = false;
    const updateGapLabel = (state) => {
        const sel = state.selection.main;
        const found = findBlockAt(state.doc.toString(), sel.from, sel.to) !== null;
        if (found !== inGap) {
            inGap = found;
            label.textContent = inGap
                ? glosses.clozedlgeditgap || FALLBACKS.clozedlgeditgap
                : glosses.clozedlginsertgap || FALLBACKS.clozedlginsertgap;
        }
    };

    dialogueButton.addEventListener('click', () => {
        if (view) {
            openDialogue(view);
        }
    });

    button.addEventListener('click', () => {
        if (!sourceMode) {
            const value = getRichValue(textarea, root);
            if (!view) {
                ({view, container} = buildEditor(textarea, glosses, root, value, updateGapLabel));
            } else {
                view.dispatch({changes: {from: 0, to: view.state.doc.length, insert: value}});
            }
            root.style.display = 'none';
            window.tinymce?.get?.(textarea.id)?.hide();
            container.style.display = '';
            button.textContent = glosses.clozehtmleditor || FALLBACKS.clozehtmleditor;
            dialogueButton.hidden = false;
            updateGapLabel(view.state);
            sourceMode = true;
            view.focus();
        } else {
            const value = view.state.doc.toString();
            setRichValue(textarea, root, value);
            root.style.display = '';
            window.tinymce?.get?.(textarea.id)?.show();
            container.style.display = 'none';
            button.textContent = glosses.clozesourceeditor || FALLBACKS.clozesourceeditor;
            dialogueButton.hidden = true;
            sourceMode = false;
        }
    });
};

/**
 * Build the (hidden) CodeMirror editor for source mode.
 *
 * @param {HTMLTextAreaElement} textarea - Kept as the form-submission source
 *     of truth; CodeMirror mirrors into it on every change.
 * @param {Object} glosses - Lang key to string map.
 * @param {Element} root - The rich editor root the container is inserted before.
 * @param {string} initialText - Initial document text (from the rich editor).
 * @param {Function} onCursor - Called with the new state when the text or selection changes.
 * @returns {Object} {view, container}
 */
const buildEditor = (textarea, glosses, root, initialText, onCursor) => {
    const completionSource = (context) => {
        const result = getCompletions(context.state.doc.toString(), context.pos);
        if (!result) {
            return null;
        }
        const options = result.options.map(opt => {
            const option = {label: opt.label, type: opt.type, detail: glosses[opt.glossKey] || opt.label};
            if (opt.snippet) {
                option.apply = (view, completion, from, to) => snippet(opt.snippet)(view, completion, from, to);
            } else if (opt.insert !== undefined) {
                const insert = opt.insert;
                const caret = opt.caret;
                option.apply = (view, completion, from, to) => {
                    view.dispatch({
                        changes: {from, to, insert},
                        selection: caret !== undefined ? {anchor: from + caret} : undefined,
                    });
                };
            }
            return option;
        });
        return {from: result.from, options, validFor: /^\S*$/};
    };

    const hover = hoverTooltip((view, pos) => {
        const info = hoverInfo(view.state.doc.toString(), pos);
        if (!info) {
            return null;
        }
        return {
            pos: info.from,
            end: info.to,
            above: true,
            create() {
                const dom = document.createElement('div');
                dom.className = 'cloze-hover';
                dom.textContent = glosses[info.glossKey] || '';
                dom.style.maxWidth = '20rem';
                return {dom};
            },
        };
    });

    const lint = linter(view => diagnose(view.state.doc.toString()).map(d => ({
        from: d.from,
        to: Math.max(d.to, d.from + 1),
        severity: d.severity || 'error',
        message: glosses[d.key] || d.key,
    })));

    const heightTheme = EditorView.theme({
        '&': {minHeight: '220px'},
        '.cm-scroller': {overflow: 'auto'},
    });

    const state = EditorState.create({
        doc: initialText,
        extensions: [
            lineNumbers(),
            highlightActiveLineGutter(),
            highlightSpecialChars(),
            history(),
            foldGutter(),
            drawSelection(),
            dropCursor(),
            EditorState.allowMultipleSelections.of(true),
            indentOnInput(),
            bracketMatching(),
            closeBrackets(),
            autocompletion({override: [completionSource]}),
            rectangularSelection(),
            crosshairCursor(),
            highlightActiveLine(),
            keymap.of([
                ...defaultKeymap,
                ...historyKeymap,
                ...completionKeymap,
                ...closeBracketsKeymap,
                {key: 'Tab', run: acceptCompletion},
                {key: 'Alt-Enter', run: (view) => {
                    openDialogue(view);
                    return true;
                }},
            ]),
            lintGutter(),
            lint,
            hover,
            EditorView.lineWrapping,
            heightTheme,
            EditorView.updateListener.of((update) => {
                if (update.docChanged) {
                    textarea.value = update.state.doc.toString();
                }
                if (update.docChanged || update.selectionSet) {
                    onCursor(update.state);
                }
            }),
        ],
    });

    const container = document.createElement('div');
    container.className = 'codemirror-cloze-editor';
    container.style.width = '100%';
    container.style.display = 'none';
    root.parentNode.insertBefore(container, root);

    const view = new EditorView({state, parent: container});
    return {view, container};
};
