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

/** Diagnostic lang keys (resolved like the gloss keys). */
const DIAG_KEYS = [
    'clozeerrunclosed', 'clozeerrtypecode', 'clozeerrunknownkw',
    'clozeerrconflict', 'clozeerremptyanswer',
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
    clozeerrconflict: 'Conflicting or duplicated keywords.',
    clozeerremptyanswer: 'Empty answer.',
};

/**
 * Load every gloss/diagnostic string once, falling back to English.
 *
 * @returns {Promise<Object>} map of lang key to string.
 */
const loadStrings = () => getStrings(
    [...GLOSS_KEYS, ...DIAG_KEYS].map(key => ({key, component: 'qtype_clozemix'}))
).then(strings => {
    const map = {...FALLBACKS};
    [...GLOSS_KEYS, ...DIAG_KEYS].forEach((key, i) => {
        if (strings[i]) {
            map[key] = strings[i];
        }
    });
    return map;
}).catch(() => ({...FALLBACKS}));

/**
 * Initialise the Clozemix source editor on the textarea with the given id.
 *
 * @param {string} targetid - The id of the textarea element to enhance.
 */
export const init = (targetid) => {
    const textarea = document.getElementById(targetid);
    if (!textarea || textarea.dataset.clozeEnhanced) {
        return;
    }
    textarea.dataset.clozeEnhanced = '1';
    loadStrings().then(glosses => buildEditor(textarea, glosses)).catch(() => buildEditor(textarea, {...FALLBACKS}));
};

/**
 * Build the CodeMirror editor over the textarea.
 *
 * @param {HTMLTextAreaElement} textarea - The element to enhance (kept as the
 *     form-submission source of truth; CodeMirror mirrors into it).
 * @param {Object} glosses - Lang key to string map.
 */
const buildEditor = (textarea, glosses) => {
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
        severity: 'warning',
        message: glosses[d.key] || d.key,
    })));

    const heightTheme = EditorView.theme({
        '&': {minHeight: '220px'},
        '.cm-scroller': {overflow: 'auto'},
    });

    const state = EditorState.create({
        doc: textarea.value,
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
            }),
        ],
    });

    const container = document.createElement('div');
    container.className = 'codemirror-cloze-editor';
    container.style.width = '100%';
    textarea.parentNode.insertBefore(container, textarea);
    textarea.style.display = 'none';

    // EditorView is created for its side effects; the update listener above
    // keeps the hidden textarea (the submitted value) in sync.
    new EditorView({state, parent: container});
};
