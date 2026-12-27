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
 * Modal form for inserting or editing one gap (embedded sub-question) from the
 * CodeMirror source editor, modelled on the tiny_cloze dialogue
 * (srobotta/moodle-tiny_cloze).
 *
 * With the cursor inside a block, the block is parsed into the form and
 * replaced on save; otherwise a new block is inserted, using any selected
 * text as the first answer. Parsing, validation and output live in
 * qtype_clozemix/cloze-block.
 *
 * @module     qtype_clozemix/cloze-dialogue
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalSaveCancel from 'core/modal_save_cancel';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getStrings} from 'core/str';
import {
    findBlockAt, newModel, parseBlock, placeholderApplies, serialiseBlock, sizeApplies, validateModel,
} from './cloze-block';

/** Lang keys used by the dialogue outside the template. */
const KEYS = [
    'clozedlginsertgap', 'clozedlgeditgap', 'clozedlginsert', 'clozedlgupdate', 'clozedlgunreadable',
    'clozedlgtypemc', 'clozedlgtypemr', 'clozedlgtypesa', 'clozedlgtypenum',
    'clozedlglayoutdropdown', 'clozedlglayoutvertical', 'clozedlglayouthorizontal',
    'clozedlgsyntaxsimple', 'clozedlgsyntaxclassic',
    'clozedlgcorrect', 'clozedlghalf', 'clozedlgincorrect', 'clozedlgcustom',
    'clozedlgerrmarks', 'clozedlgerremptyanswer', 'clozedlgerrgrade', 'clozedlgerrnumeric',
    'clozedlgerrtolerance', 'clozedlgerrbrace', 'clozedlgerrnoanswers', 'clozedlgerrtwochoices',
    'clozedlgerrnocorrect', 'clozedlgerrsize', 'clozedlgerrplaceholder', 'clozedlgerrclassicdisplay',
];

/** @type {Promise<Object>|null} Lang strings, loaded once. */
let stringsPromise = null;

/**
 * Load the dialogue strings (keyed without component).
 *
 * @returns {Promise<Object>}
 */
const loadStrings = () => {
    if (!stringsPromise) {
        stringsPromise = getStrings(KEYS.map(key => ({key, component: 'qtype_clozemix'})))
            .then(strings => Object.fromEntries(KEYS.map((key, i) => [key, strings[i]])));
    }
    return stringsPromise;
};

/**
 * Build the template context for the model.
 *
 * @param {Object} model
 * @param {Object} str lang strings.
 * @param {Object|null} validation result of validateModel(), shown when set.
 * @returns {Object}
 */
const buildContext = (model, str, validation) => {
    const option = (value, label, current) => ({value, label, selected: value === current});
    const layouts = model.type === 'mr' ? ['vertical', 'horizontal'] : ['dropdown', 'vertical', 'horizontal'];
    const rows = validation ? validation.rows : {};
    const count = model.answers.length;
    return {
        uniqid: 'clozedlg',
        types: ['mc', 'mr', 'sa', 'num'].map(t => option(t, str['clozedlgtype' + t], model.type)),
        layouts: layouts.map(l => option(l, str['clozedlglayout' + l], model.layout)),
        syntaxes: ['simple', 'classic'].map(s => option(s, str['clozedlgsyntax' + s], model.syntax)),
        marks: model.marks,
        size: model.size,
        placeholder: model.placeholder,
        showsize: sizeApplies(model),
        showplaceholder: placeholderApplies(model),
        sizeerror: !!validation && validation.errors.includes('size'),
        placeholdererror: !!validation && validation.errors.includes('placeholder'),
        ischoice: model.type === 'mc' || model.type === 'mr',
        issa: model.type === 'sa',
        isnum: model.type === 'num',
        shuffle: model.shuffle,
        usecase: model.usecase,
        markserror: !!validation && validation.errors.includes('marks'),
        errors: validation ? validation.errors.map(code => str['clozedlgerr' + code]) : [],
        answers: model.answers.map((row, index) => ({
            ...row,
            index,
            number: index + 1,
            iscustom: row.grade === 'custom',
            grades: [
                option('100', str.clozedlgcorrect, row.grade),
                option('50', str.clozedlghalf, row.grade),
                option('0', str.clozedlgincorrect, row.grade),
                option('custom', str.clozedlgcustom, row.grade),
            ],
            answererror: (rows[index] || []).includes('answer'),
            toleranceerror: (rows[index] || []).includes('tolerance'),
            gradeerror: (rows[index] || []).includes('customgrade'),
            first: index === 0,
            last: index === count - 1,
            single: count === 1,
        })),
        preview: serialiseBlock(model),
    };
};

/**
 * Copy the form values back into the model.
 *
 * @param {HTMLFormElement} form
 * @param {Object} model updated in place.
 */
const readForm = (form, model) => {
    const value = (name) => form.querySelector(`[name="${name}"]`)?.value;
    model.type = value('type') ?? model.type;
    model.layout = value('layout') ?? model.layout;
    model.syntax = value('syntax') ?? model.syntax;
    model.marks = value('marks') ?? model.marks;
    model.size = value('size') ?? model.size;
    model.placeholder = value('placeholder') ?? model.placeholder;
    const shuffle = form.querySelector('[name="shuffle"]');
    if (shuffle) {
        model.shuffle = shuffle.checked;
    }
    const usecase = form.querySelector('[name="usecase"]');
    if (usecase) {
        model.usecase = usecase.checked;
    }
    model.answers = [...form.querySelectorAll('[data-region="answer-row"]')].map((li, i) => {
        const field = (name) => li.querySelector(`[name="${name}"]`)?.value;
        return {
            answer: field('answer') ?? '',
            grade: field('grade') ?? '0',
            customgrade: field('customgrade') ?? '',
            feedback: field('feedback') ?? '',
            tolerance: field('tolerance') ?? model.answers[i]?.tolerance ?? '',
        };
    });
};

/**
 * Open the dialogue for the block at the cursor (or a new block) and write
 * the result back into the editor on save.
 *
 * @param {EditorView} view CodeMirror view.
 * @returns {Promise<void>}
 */
export const openDialogue = async(view) => {
    const str = await loadStrings();
    const doc = view.state.doc.toString();
    const sel = view.state.selection.main;

    let from = sel.from;
    let to = sel.to;
    let lead = '';
    let trail = '';
    let model;
    const block = findBlockAt(doc, from, to);
    if (block) {
        model = parseBlock(doc.slice(block.from, block.to));
        if (!model) {
            await Notification.alert(str.clozedlgeditgap, str.clozedlgunreadable);
            return;
        }
        ({from, to} = block);
    } else {
        let selected = doc.slice(from, to);
        if (/[{}\n]/.test(selected)) {
            // Selection spans braces or lines: insert after it instead.
            from = to;
            selected = '';
        }
        // Keep the whitespace around the selection outside the new block.
        lead = selected.match(/^\s*/)[0];
        trail = selected.trim() === '' ? '' : selected.match(/\s*$/)[0];
        model = newModel(selected.trim());
    }

    const modal = await ModalSaveCancel.create({
        title: block ? str.clozedlgeditgap : str.clozedlginsertgap,
        body: '',
        large: true,
        removeOnClose: true,
        buttons: {save: block ? str.clozedlgupdate : str.clozedlginsert},
    });
    const body = modal.getBody()[0];

    /**
     * Re-render the form from the model, then restore focus.
     *
     * @param {Object|null} validation
     * @param {string|null} focusSelector element to focus after rendering.
     * @returns {Promise<void>}
     */
    const render = async(validation = null, focusSelector = null) => {
        const {html, js} = await Templates.renderForPromise('qtype_clozemix/cloze_dialogue',
            buildContext(model, str, validation));
        Templates.replaceNodeContents(body, html, js);
        const target = (focusSelector && body.querySelector(focusSelector)) || body.querySelector('.is-invalid');
        target?.focus();
    };
    const form = () => body.querySelector('form');
    const updatePreview = () => {
        readForm(form(), model);
        body.querySelector('[data-region="preview"]').textContent = serialiseBlock(model);
    };

    body.addEventListener('input', updatePreview);
    body.addEventListener('change', (e) => {
        const name = e.target.name;
        if (name === 'type' || name === 'layout') {
            readForm(form(), model);
            if (model.type === 'mr' && model.layout === 'dropdown') {
                model.layout = 'vertical';
            }
            render(null, `[name="${name}"]`);
        } else if (name === 'grade') {
            const custom = e.target.closest('[data-region="answer-row"]').querySelector('[name="customgrade"]');
            custom.classList.toggle('d-none', e.target.value !== 'custom');
            if (e.target.value === 'custom') {
                custom.focus();
            }
            updatePreview();
        } else {
            updatePreview();
        }
    });
    body.addEventListener('click', (e) => {
        const button = e.target.closest('button[data-action]');
        if (!button) {
            return;
        }
        e.preventDefault();
        readForm(form(), model);
        const row = button.closest('[data-region="answer-row"]');
        const index = row ? Number(row.dataset.index) : -1;
        let focus = null;
        switch (button.dataset.action) {
            case 'add':
                model.answers.push({answer: '', grade: model.type === 'mr' || model.type === 'mc' ? '0' : '100',
                    customgrade: '', feedback: '', tolerance: ''});
                focus = `[data-index="${model.answers.length - 1}"] [name="answer"]`;
                break;
            case 'delete':
                model.answers.splice(index, 1);
                focus = `[data-index="${Math.min(index, model.answers.length - 1)}"] [name="answer"]`;
                break;
            case 'up':
            case 'down': {
                const other = button.dataset.action === 'up' ? index - 1 : index + 1;
                [model.answers[index], model.answers[other]] = [model.answers[other], model.answers[index]];
                focus = `[data-index="${other}"] [data-action="${button.dataset.action}"]:not([disabled])`
                    + `, [data-index="${other}"] [name="answer"]`;
                break;
            }
        }
        render(null, focus);
    });
    // Enter in a text field saves, as in a one-line form.
    body.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.target.matches('input[type="text"]')) {
            e.preventDefault();
            modal.getRoot().find('[data-action="save"]').trigger('click');
        }
    });

    modal.getRoot().on(ModalEvents.save, (e) => {
        readForm(form(), model);
        const validation = validateModel(model);
        if (validation.errors.length) {
            e.preventDefault();
            render(validation);
            return;
        }
        const insert = lead + serialiseBlock(model) + trail;
        view.dispatch({
            changes: {from, to, insert},
            selection: {anchor: from + insert.length - trail.length},
            scrollIntoView: true,
        });
    });
    modal.getRoot().on(ModalEvents.shown, () => body.querySelector('[name="answer"]')?.focus());
    modal.getRoot().on(ModalEvents.hidden, () => view.focus());

    await render();
    modal.show();
};
