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
 * Pure model logic for the Clozemix sub-question dialogue: locate the block
 * at the cursor, parse it (simple or classic syntax) into an editable model,
 * validate that model and write it back out as block text. No DOM or
 * CodeMirror imports, so it can be exercised in plain Node.
 *
 * Inspired by the tiny_cloze dialogue (srobotta/moodle-tiny_cloze); the
 * parsing rules mirror the server parser in questiontype.php:
 * qtype_clozemix_parse_simple_block() and qtype_clozemix_parse_legacy_block().
 *
 * Text is handled as it appears in the source view: HTML entities are kept
 * as typed (the server decodes them), only the separators are escaped.
 *
 * @module     qtype_clozemix/cloze-block
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {isMlangTag, readKeywordPrefix} from './cloze-context';

/** Simple-syntax keywords the server accepts. */
const SIMPLE_KEYWORDS = ['case', 'checkboxes', 'dropdown', 'horizontal', 'mc', 'num', 'sa', 'shuffled', 'vertical'];

/** Classic type codes mapped to the dialogue model fields. */
const CLASSIC_CODES = {
    NUMERICAL: {type: 'num'},
    NM: {type: 'num'},
    SHORTANSWER: {type: 'sa'},
    SA: {type: 'sa'},
    MW: {type: 'sa'},
    SHORTANSWER_C: {type: 'sa', usecase: true},
    SAC: {type: 'sa', usecase: true},
    MWC: {type: 'sa', usecase: true},
    MULTICHOICE: {type: 'mc', layout: 'dropdown'},
    MC: {type: 'mc', layout: 'dropdown'},
    MULTICHOICE_V: {type: 'mc', layout: 'vertical'},
    MCV: {type: 'mc', layout: 'vertical'},
    MULTICHOICE_H: {type: 'mc', layout: 'horizontal'},
    MCH: {type: 'mc', layout: 'horizontal'},
    MULTICHOICE_S: {type: 'mc', layout: 'dropdown', shuffle: true},
    MCS: {type: 'mc', layout: 'dropdown', shuffle: true},
    MULTICHOICE_VS: {type: 'mc', layout: 'vertical', shuffle: true},
    MCVS: {type: 'mc', layout: 'vertical', shuffle: true},
    MULTICHOICE_HS: {type: 'mc', layout: 'horizontal', shuffle: true},
    MCHS: {type: 'mc', layout: 'horizontal', shuffle: true},
    MULTIRESPONSE: {type: 'mr', layout: 'vertical'},
    MR: {type: 'mr', layout: 'vertical'},
    MULTIRESPONSE_H: {type: 'mr', layout: 'horizontal'},
    MRH: {type: 'mr', layout: 'horizontal'},
    MULTIRESPONSE_S: {type: 'mr', layout: 'vertical', shuffle: true},
    MRS: {type: 'mr', layout: 'vertical', shuffle: true},
    MULTIRESPONSE_HS: {type: 'mr', layout: 'horizontal', shuffle: true},
    MRHS: {type: 'mr', layout: 'horizontal', shuffle: true},
};

/** Grades offered in the drop-down; anything else is a custom percentage. */
const PRESET_GRADES = ['100', '50', '0'];

/** Number shape accepted by the server (CLOZEMIX_NUMBER_REGEX). */
const NUMBER = /^-?(([0-9]+[.,]?[0-9]*|[.,][0-9]+)([eE][-+]?[0-9]+)?)$/;

/** Simple-syntax tolerance suffix: "42 ±0.5" or "42 +-0.5". */
const SIMPLE_TOLERANCE = /^([\s\S]+)\s+(?:±|\+-)\s*([0-9]+(?:[.,][0-9]*)?)$/u;

/** Fraction prefix shared by both syntaxes: "=" or "%NN%". */
const FRACTION_PREFIX = /^(=|%(-?[0-9]+(?:[.,][0-9]*)?)%)([\s\S]*)$/;

/**
 * Is the character at a position escaped by an odd run of backslashes?
 *
 * @param {string} text
 * @param {number} i
 * @returns {boolean}
 */
const isEscaped = (text, i) => {
    let backslashes = 0;
    for (let j = i - 1; j >= 0 && text[j] === '\\'; j--) {
        backslashes++;
    }
    return backslashes % 2 === 1;
};

/**
 * Split on an unescaped separator character.
 *
 * @param {string} text
 * @param {string} separator single character.
 * @returns {Array<string>}
 */
const splitUnescaped = (text, separator) => {
    const parts = [];
    let start = 0;
    for (let i = 0; i < text.length; i++) {
        if (text[i] === separator && !isEscaped(text, i)) {
            parts.push(text.slice(start, i));
            start = i + 1;
        }
    }
    parts.push(text.slice(start));
    return parts;
};

/**
 * Split an item into answer and feedback at the first "#" that is neither
 * escaped nor part of an HTML entity ("&#39;").
 *
 * @param {string} item
 * @returns {Array<string>} [answer, feedback]
 */
const splitFeedback = (item) => {
    for (let i = 0; i < item.length; i++) {
        if (item[i] === '#' && !isEscaped(item, i) && item[i - 1] !== '&') {
            return [item.slice(0, i), item.slice(i + 1)];
        }
    }
    return [item, ''];
};

/**
 * Undo separator escapes.
 *
 * @param {string} text
 * @returns {string}
 */
const unescape = (text) => text.replace(/\\([|~#}])/g, '$1');

/**
 * Escape the characters that would end an answer or start its feedback.
 *
 * @param {string} text
 * @param {string} separator '|' (simple) or '~' (classic).
 * @returns {string}
 */
const escapeText = (text, separator) => text
    .replace(new RegExp('[}' + (separator === '|' ? '|' : '~') + ']', 'g'), '\\$&')
    .replace(/(?<!&)#/g, '\\#');

/**
 * Is the answer a number (or the "*" catch-all), as the server sees it?
 *
 * @param {string} answer
 * @returns {boolean}
 */
export const isNumericAnswer = (answer) => answer === '*' || NUMBER.test(answer);

/**
 * Turn a percentage into the grade fields of an answer row.
 *
 * @param {number} percent
 * @returns {Object} {grade, customgrade}
 */
const gradeFields = (percent) => {
    const value = String(Math.round(percent * 100000) / 100000);
    return PRESET_GRADES.includes(value) ? {grade: value, customgrade: ''} : {grade: 'custom', customgrade: value};
};

/**
 * Percentage for an answer row (NaN if the custom grade is not a number).
 *
 * @param {Object} row
 * @returns {number}
 */
const rowPercent = (row) => (row.grade === 'custom'
    ? (String(row.customgrade).trim() === '' ? NaN : Number(String(row.customgrade).replace(',', '.')))
    : Number(row.grade));

/**
 * Find the block that contains the selection.
 *
 * Mirrors the server scanner: a block runs from the last unescaped `{`
 * before the first unescaped `}`. A cursor just after the closing brace
 * still counts as inside, so a block can be re-opened right after typing it.
 *
 * @param {string} text full document text.
 * @param {number} from selection start.
 * @param {number} to selection end.
 * @returns {Object|null} {from, to} of the block (to is exclusive) or null.
 */
export const findBlockAt = (text, from, to) => {
    let open = -1;
    for (let i = 0; i < text.length && (open !== -1 || i < to); i++) {
        if (isEscaped(text, i)) {
            continue;
        }
        if (text[i] === '{') {
            open = i;
        } else if (text[i] === '}' && open !== -1) {
            // A multilang2 tag ({mlang en}) is text, not a gap.
            if (from >= open && to <= i + 1 && to > open && !isMlangTag(text.slice(open + 1, i))) {
                return {from: open, to: i + 1};
            }
            open = -1;
        }
    }
    return null;
};

/**
 * A fresh model for a new sub-question.
 *
 * @param {string} firstAnswer text to put in the first answer (e.g. the selection).
 * @returns {Object}
 */
export const newModel = (firstAnswer = '') => ({
    syntax: 'simple',
    type: 'mc',
    layout: 'dropdown',
    shuffle: false,
    usecase: false,
    marks: '1',
    size: '',
    placeholder: '',
    answers: [
        {answer: firstAnswer, grade: '100', customgrade: '', feedback: '', tolerance: ''},
        {answer: '', grade: '0', customgrade: '', feedback: '', tolerance: ''},
        {answer: '', grade: '0', customgrade: '', feedback: '', tolerance: ''},
    ],
});

/**
 * Parse a classic-syntax block body.
 *
 * @param {Object} classic regex match [all, marks, code, answers].
 * @returns {Object|null}
 */
const parseClassic = (classic) => {
    const code = CLASSIC_CODES[classic[2]];
    if (!code) {
        return null;
    }
    const model = {
        syntax: 'classic',
        type: code.type,
        layout: code.layout || 'dropdown',
        shuffle: !!code.shuffle,
        usecase: !!code.usecase,
        marks: classic[1] === '' ? '1' : classic[1],
        size: '',
        placeholder: '',
        answers: [],
    };
    for (const item of splitUnescaped(classic[3], '~')) {
        let percent = 0;
        let rest = item;
        const prefix = item.match(FRACTION_PREFIX);
        if (prefix) {
            percent = prefix[1] === '=' ? 100 : Number(prefix[2].replace(',', '.'));
            rest = prefix[3];
        }
        let [answer, feedback] = splitFeedback(rest);
        let tolerance = '';
        if (model.type === 'num') {
            const num = answer.match(/^([^:]*):([\s\S]*)$/);
            if (num) {
                answer = num[1];
                tolerance = num[2].trim();
            }
        }
        model.answers.push({
            answer: unescape(answer).trim(),
            ...gradeFields(percent),
            feedback: unescape(feedback).trim(),
            tolerance,
        });
    }
    return model;
};

/**
 * Parse a simple-syntax block body, applying the server's type detection
 * and default fractions so every answer gets an explicit grade.
 *
 * @param {string} content text between the braces.
 * @returns {Object|null}
 */
const parseSimple = (content) => {
    content = content.trim();
    if (content === '' || content.includes('{')) {
        return null;
    }
    let marks = '1';
    const mark = content.match(/^(\d+)\s+(?:pts|points)(?:\s*:\s*)?/i);
    if (mark) {
        marks = mark[1];
        content = content.slice(mark[0].length).trim();
    }
    let keywords = [];
    let size = '';
    let placeholder = '';
    const prefix = readKeywordPrefix(content);
    if (prefix) {
        const words = prefix.words.map(w => w.word);
        if (prefix.error || words.some(w => !SIMPLE_KEYWORDS.includes(w)) || new Set(words).size !== words.length) {
            return null;
        }
        keywords = words;
        size = prefix.size ? String(prefix.size.value) : '';
        placeholder = prefix.placeholder ? prefix.placeholder.text : '';
        content = content.slice(prefix.restOffset).trim();
    }
    const items = splitUnescaped(content, '|').map(item => item.trim());
    if (items.some(item => item === '')) {
        return null;
    }

    const rows = items.map(item => {
        let explicit = null;
        let rest = item;
        const prefix = item.match(FRACTION_PREFIX);
        if (prefix) {
            explicit = prefix[1] === '=' ? 100 : Number(prefix[2].replace(',', '.'));
            rest = prefix[3];
        }
        const [answer, feedback] = splitFeedback(rest);
        return {answer: unescape(answer).trim(), feedback: unescape(feedback).trim(), explicit};
    });

    // Numbers (with an optional tolerance) decide the auto-detected type.
    const numbers = rows.map(row => {
        const tol = row.answer.match(SIMPLE_TOLERANCE);
        const core = tol ? tol[1].trim() : row.answer;
        return isNumericAnswer(core) ? {core, tolerance: tol ? tol[2] : ''} : null;
    });
    const allNumeric = numbers.every(n => n !== null);
    const has = (word) => keywords.includes(word);
    let type;
    if (has('num')) {
        type = 'num';
    } else if (has('sa')) {
        type = 'sa';
    } else if (has('checkboxes')) {
        type = 'mr';
    } else if (has('mc')) {
        type = 'mc';
    } else if (allNumeric) {
        type = 'num';
    } else {
        type = rows.length > 1 ? 'mc' : 'sa';
    }

    const anyExplicit = rows.some(row => row.explicit !== null);
    const answers = rows.map((row, i) => {
        let percent = row.explicit;
        if (percent === null) {
            if (type === 'mc') {
                percent = i === 0 ? 100 : 0;
            } else if (type === 'mr') {
                percent = anyExplicit ? 0 : 100;
            } else {
                percent = row.answer === '*' ? 0 : 100;
            }
        }
        let answer = row.answer;
        let tolerance = '';
        if (type === 'num' && numbers[i]) {
            answer = numbers[i].core;
            tolerance = numbers[i].tolerance;
        }
        return {answer, ...gradeFields(percent), feedback: row.feedback, tolerance};
    });

    let layout = type === 'mr' ? 'vertical' : 'dropdown';
    if (has('vertical')) {
        layout = 'vertical';
    } else if (has('horizontal')) {
        layout = 'horizontal';
    }
    return {
        syntax: 'simple',
        type,
        layout,
        shuffle: has('shuffled'),
        usecase: has('case'),
        marks,
        size,
        placeholder,
        answers,
    };
};

/**
 * Parse a whole block ("{...}") into a dialogue model.
 *
 * @param {string} block block text including the braces.
 * @returns {Object|null} model, or null if the block cannot be read.
 */
export const parseBlock = (block) => {
    if (!block.startsWith('{') || !block.endsWith('}')) {
        return null;
    }
    const content = block.slice(1, -1);
    if (isMlangTag(content)) {
        return null;
    }
    const classic = content.match(/^(\d*):([A-Z_]+):([\s\S]*)$/);
    if (classic && CLASSIC_CODES[classic[2]]) {
        return parseClassic(classic);
    }
    return parseSimple(content);
};

/**
 * Answer rows that will be written out (blank rows are dropped).
 *
 * @param {Object} model
 * @returns {Array<Object>}
 */
const usedAnswers = (model) => model.answers.filter(row => row.answer.trim() !== '' || row.feedback.trim() !== '');

/**
 * Does the gap width apply to this gap? Only text boxes have a width.
 *
 * @param {Object} model
 * @returns {boolean}
 */
export const sizeApplies = (model) => model.type === 'sa' || model.type === 'num';

/**
 * Does placeholder text apply to this gap? Text boxes, and drop-downs (as
 * the label of the empty option); not radio buttons or checkboxes.
 *
 * @param {Object} model
 * @returns {boolean}
 */
export const placeholderApplies = (model) => sizeApplies(model) || (model.type === 'mc' && model.layout === 'dropdown');

/**
 * Check a model. Error codes map to lang strings `clozedlgerr<code>`.
 *
 * @param {Object} model
 * @returns {Object} {errors: Array<string>, rows: Object} rows maps answer
 *     index to the list of invalid field names in that row.
 */
export const validateModel = (model) => {
    const errors = new Set();
    const rows = {};
    const flag = (index, field, code) => {
        (rows[index] = rows[index] || []).push(field);
        errors.add(code);
    };

    if (!/^\d+$/.test(String(model.marks).trim())) {
        errors.add('marks');
    }
    const size = sizeApplies(model) ? String(model.size ?? '').trim() : '';
    const placeholder = placeholderApplies(model) ? String(model.placeholder ?? '').trim() : '';
    if (size !== '' && !(/^\d+$/.test(size) && Number(size) >= 1 && Number(size) <= 100)) {
        errors.add('size');
    }
    if (placeholder !== '' && ([...placeholder].length > 100 || /[{}]/.test(placeholder))) {
        errors.add('placeholder');
    }
    if (model.syntax === 'classic' && (size !== '' || placeholder !== '')) {
        errors.add('classicdisplay');
    }
    let used = 0;
    let correct = 0;
    model.answers.forEach((row, i) => {
        const answer = row.answer.trim();
        if (answer === '' && row.feedback.trim() === '') {
            return;
        }
        used++;
        if (answer === '') {
            flag(i, 'answer', 'emptyanswer');
        }
        const percent = rowPercent(row);
        if (row.grade === 'custom' && (isNaN(percent) || percent < -100 || percent > 100)) {
            flag(i, 'customgrade', 'grade');
        }
        if (answer !== '' && (model.type === 'mr' ? percent > 0 : percent === 100)) {
            correct++;
        }
        if (model.type === 'num' && answer !== '') {
            if (!isNumericAnswer(answer)) {
                flag(i, 'answer', 'numeric');
            }
            const tolerance = String(row.tolerance).trim();
            if (tolerance !== '' && !/^[0-9]+(?:[.,][0-9]*)?$/.test(tolerance)) {
                flag(i, 'tolerance', 'tolerance');
            }
        }
        if (model.syntax === 'simple' && (row.answer + row.feedback).includes('{')) {
            flag(i, 'answer', 'brace');
        }
    });
    if (used === 0) {
        errors.add('noanswers');
    } else if ((model.type === 'mc' || model.type === 'mr') && used < 2) {
        errors.add('twochoices');
    }
    if (used > 0 && correct === 0) {
        errors.add('nocorrect');
    }
    return {errors: [...errors], rows};
};

/**
 * Fraction prefix for a percentage ("=" for 100).
 *
 * @param {number} percent
 * @returns {string}
 */
const fractionPrefix = (percent) => (percent === 100 ? '=' : '%' + percent + '%');

/**
 * Write the model as a simple-syntax block, emitting only the keywords and
 * fraction prefixes the server's auto-detection and defaults need.
 *
 * @param {Object} model
 * @param {Array<Object>} rows answer rows to write.
 * @returns {string}
 */
const serialiseSimple = (model, rows) => {
    const allNumeric = rows.every(row => isNumericAnswer(row.answer.trim()));
    const keywords = [];
    if (model.type === 'sa') {
        if (rows.length !== 1 || allNumeric) {
            keywords.push('sa');
        }
        if (model.usecase) {
            keywords.push('case');
        }
    } else if (model.type === 'num') {
        if (!allNumeric) {
            keywords.push('num');
        }
    } else {
        if (model.type === 'mr') {
            keywords.push('checkboxes');
        } else if (rows.length < 2 || allNumeric) {
            keywords.push('mc');
        }
        if (model.shuffle) {
            keywords.push('shuffled');
        }
        if (model.layout === 'horizontal' || (model.layout === 'vertical' && model.type === 'mc')) {
            keywords.push(model.layout);
        }
    }

    const percents = rows.map(rowPercent);
    const allCorrect = percents.every(p => p === 100);
    const items = rows.map((row, i) => {
        const answer = row.answer.trim();
        let fallback;
        if (model.type === 'mc') {
            fallback = i === 0 ? 100 : 0;
        } else if (model.type === 'mr') {
            fallback = allCorrect ? 100 : 0;
        } else {
            fallback = answer === '*' ? 0 : 100;
        }
        let item = percents[i] === fallback ? '' : fractionPrefix(percents[i]);
        item += escapeText(answer, '|');
        const tolerance = String(row.tolerance).trim();
        if (model.type === 'num' && answer !== '*' && tolerance !== '' && Number(tolerance.replace(',', '.')) !== 0) {
            item += ' ±' + tolerance;
        }
        if (row.feedback.trim() !== '') {
            item += ' #' + escapeText(row.feedback.trim(), '|');
        }
        return item;
    });

    const marks = String(model.marks).trim();
    const head = [];
    if (marks !== '1') {
        head.push(marks + ' pts');
    }
    head.push(...keywords);
    const size = String(model.size ?? '').trim();
    if (sizeApplies(model) && size !== '') {
        head.push('size ' + size);
    }
    const placeholder = String(model.placeholder ?? '').trim();
    if (placeholderApplies(model) && placeholder !== '') {
        head.push('placeholder "' + placeholder.replace(/"/g, '\\"') + '"');
    }
    return '{' + (head.length ? head.join(' ') + ': ' : '') + items.join(' | ') + '}';
};

/**
 * Classic type code for the model.
 *
 * @param {Object} model
 * @returns {string}
 */
const classicCode = (model) => {
    if (model.type === 'num') {
        return 'NUMERICAL';
    }
    if (model.type === 'sa') {
        return model.usecase ? 'SAC' : 'SA';
    }
    let code = model.type === 'mr' ? 'MR' : 'MC';
    if (model.layout === 'horizontal') {
        code += 'H';
    } else if (model.layout === 'vertical' && model.type === 'mc') {
        code += 'V';
    }
    return code + (model.shuffle ? 'S' : '');
};

/**
 * Write the model as a classic-syntax block.
 *
 * @param {Object} model
 * @param {Array<Object>} rows answer rows to write.
 * @returns {string}
 */
const serialiseClassic = (model, rows) => {
    const items = rows.map(row => {
        const answer = row.answer.trim();
        const percent = rowPercent(row);
        let item = percent === 0 ? '' : fractionPrefix(percent);
        item += escapeText(answer, '~');
        const tolerance = String(row.tolerance).trim();
        if (model.type === 'num' && answer !== '*' && tolerance !== '') {
            item += ':' + tolerance;
        }
        if (row.feedback.trim() !== '') {
            item += '#' + escapeText(row.feedback.trim(), '~');
        }
        return item;
    });
    return '{' + String(model.marks).trim() + ':' + classicCode(model) + ':' + items.join('~') + '}';
};

/**
 * Write the model back out as block text in its chosen syntax.
 *
 * @param {Object} model
 * @returns {string}
 */
export const serialiseBlock = (model) => {
    const rows = usedAnswers(model);
    return model.syntax === 'classic' ? serialiseClassic(model, rows) : serialiseSimple(model, rows);
};
