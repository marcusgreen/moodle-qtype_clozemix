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
 * Pure context logic for Clozemix IntelliSense: block-segment detection,
 * completion option builders and lightweight diagnostics. No CodeMirror
 * imports here so the logic can be unit-tested in plain Node/Jest; the
 * editor module wires these into CodeMirror and resolves the lang-string
 * glosses (`glossKey` on every option/diagnostic).
 *
 * The rules mirror the server parser in questiontype.php:
 * qtype_clozemix_parse_simple_block() and qtype_clozemix_parse_legacy_block().
 *
 * @module     qtype_clozemix/cloze-context
 * @copyright  2026 Marcus Green
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/** Simple-syntax keywords (canonical lowercase form; matching is case-insensitive). */
export const KEYWORDS = [
    {kw: 'sa', glossKey: 'clozekwsa'},
    {kw: 'num', glossKey: 'clozekwnum'},
    {kw: 'mc', glossKey: 'clozekwmc'},
    {kw: 'case', glossKey: 'clozekwcase'},
    {kw: 'shuffled', glossKey: 'clozekwshuffled'},
    {kw: 'dropdown', glossKey: 'clozekwdropdown'},
    {kw: 'vertical', glossKey: 'clozekwvertical'},
    {kw: 'horizontal', glossKey: 'clozekwhorizontal'},
    {kw: 'checkboxes', glossKey: 'clozekwcheckboxes'},
];

/** Keywords that take a value: the gap width and the placeholder text. */
export const VALUE_KEYWORDS = [
    {kw: 'size', glossKey: 'clozekwsize', snippet: 'size ${1:20}: '},
    {kw: 'placeholder', glossKey: 'clozekwplaceholder', snippet: 'placeholder "${1:one word}": '},
];

/**
 * Is this block content a tag of the multilang2 filter ({mlang en},
 * {mlang other}, {mlang})? Mirrors qtype_clozemix_is_mlang_tag(): such
 * tags are literal text, never gaps.
 *
 * @param {string} content block content without the braces.
 * @returns {boolean}
 */
export const isMlangTag = (content) => /^\s*mlang(?:\s+[a-z0-9_,\-\s]+)?\s*$/i.test(content);

/** Simple-syntax keywords as a set, for lookups. */
const KNOWN_WORDS = new Set(KEYWORDS.map(k => k.kw));

/** Canonical classic type codes offered in a `{digits:` prefix. */
export const TYPE_CODES = [
    {code: 'NUMERICAL', glossKey: 'clozetypenumerical'},
    {code: 'SA', glossKey: 'clozetypesa'},
    {code: 'SAC', glossKey: 'clozetypesac'},
    {code: 'MC', glossKey: 'clozetypemc'},
    {code: 'MCV', glossKey: 'clozetypemcv'},
    {code: 'MCH', glossKey: 'clozetypemch'},
    {code: 'MCS', glossKey: 'clozetypemcs'},
    {code: 'MCVS', glossKey: 'clozetypemcvs'},
    {code: 'MCHS', glossKey: 'clozetypemchs'},
    {code: 'MR', glossKey: 'clozetypemr'},
    {code: 'MRH', glossKey: 'clozetypemrh'},
    {code: 'MRS', glossKey: 'clozetypemrs'},
    {code: 'MRHS', glossKey: 'clozetypemrhs'},
];

/** Every classic code spelling the server accepts (for diagnostics). */
const ALL_TYPE_CODES = new Set([
    'NUMERICAL', 'NM', 'MULTICHOICE', 'MC', 'MULTICHOICE_V', 'MCV', 'MULTICHOICE_H', 'MCH',
    'SHORTANSWER', 'SA', 'MW', 'SHORTANSWER_C', 'SAC', 'MWC', 'MULTICHOICE_S', 'MCS',
    'MULTICHOICE_VS', 'MCVS', 'MULTICHOICE_HS', 'MCHS', 'MULTIRESPONSE', 'MR',
    'MULTIRESPONSE_H', 'MRH', 'MULTIRESPONSE_S', 'MRS', 'MULTIRESPONSE_HS', 'MRHS',
]);

/** Snippet templates offered outside any block. */
export const TEMPLATES = [
    {label: '{…} short answer', snippet: '{${1:Paris}}', glossKey: 'clozetmplsa'},
    {label: '{… | …} multiple choice', snippet: '{${1:Paris} | ${2:Berlin}}', glossKey: 'clozetmplmc'},
    {label: '{2 pts: …}', snippet: '{2 pts: ${1:Paris} | ${2:Berlin}}', glossKey: 'clozetmplpts'},
    {label: '{checkboxes: …}', snippet: '{checkboxes: =${1:Apple} | ${2:Cherry}}', glossKey: 'clozetmplcheckboxes'},
    {label: '{1:MC:=…~…} classic', snippet: '{1:MC:=${1:Paris}~${2:Berlin}}', glossKey: 'clozetmplclassic'},
];

/** Answer-zone options (fractions etc). */
const ANSWER_OPTIONS = [
    {label: '= correct', insert: '=', glossKey: 'clozefrcorrect'},
    {label: '50%', insert: '%50%', caret: 3, glossKey: 'clozefrpercent'},
    {label: '-25%', insert: '%-25%', caret: 4, glossKey: 'clozefrnegative'},
    {label: '* catch-all', insert: '*', glossKey: 'clozecatchall'},
    {label: '# feedback', insert: '#', caret: 1, glossKey: 'clozefeedback'},
    {label: '± tolerance', insert: ' ±', caret: 2, glossKey: 'clozetolerance'},
];

/** All gloss keys the editor should resolve from lang strings. */
export const GLOSS_KEYS = [
    ...KEYWORDS.map(k => k.glossKey),
    ...TYPE_CODES.map(c => c.glossKey),
    ...TEMPLATES.map(t => t.glossKey),
    ...ANSWER_OPTIONS.map(o => o.glossKey),
    ...VALUE_KEYWORDS.map(k => k.glossKey),
    'clozekwpts',
];

/**
 * Is the character at a position escaped by an odd run of backslashes?
 *
 * @param {string} text full document text.
 * @param {number} i offset to check.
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
 * Classify the cursor position within a clozemix block.
 *
 * Mirrors the server scanner: a block runs from an unescaped `{` to the
 * first unescaped `}`. Returns null inside an HTML tag (answers may carry
 * markup, where suggestions would be noise).
 *
 * @param {string} text full document text.
 * @param {number} pos cursor offset.
 * @returns {Object|null} {segment: 'outside'|'prefix'|'classic-type'|'answers', open, prefix}
 */
export const getBlockContext = (text, pos) => {
    // Bail out inside an HTML tag: a '<' with no later '>' before the cursor.
    const lastLt = text.lastIndexOf('<', pos - 1);
    const lastGt = text.lastIndexOf('>', pos - 1);
    if (lastLt > lastGt && lastLt !== -1) {
        return null;
    }

    let open = -1;
    for (let i = 0; i < pos; i++) {
        if (isEscaped(text, i)) {
            continue;
        }
        if (text[i] === '{') {
            open = i;
        } else if (text[i] === '}' && open !== -1) {
            open = -1;
        }
    }
    if (open === -1) {
        return {segment: 'outside', open: -1, prefix: ''};
    }

    const prefix = text.slice(open + 1, pos);
    // Inside a multilang2 tag such as {mlang en}, or typing one: not a gap.
    const close = text.indexOf('}', pos);
    if (/^\s*mlang\b/i.test(prefix) || (close !== -1 && isMlangTag(text.slice(open + 1, close)))) {
        return null;
    }
    // Classic shape: digits (optional) + ':' + optional partial type code.
    if (/^\d*:[A-Za-z]*$/.test(prefix)) {
        return {segment: 'classic-type', open, prefix};
    }
    // Placeholder text may contain ':' or '|', so judge the prefix without
    // it. While the cursor is inside the quotes, no suggestions apply.
    const bare = prefix.replace(/placeholder\s*(?:"(?:[^"\\]|\\.)*"|“[^”]*”)/gi, 'placeholder');
    if (/placeholder\s*(?:"|“)/i.test(bare)) {
        return null;
    }
    // Any other ':' means the mark/keyword segment is finished (or an answer
    // such as a time 10:30 contains one) — the cursor is in the answers.
    // A separator also means answers have begun (bare '{Paris | …' blocks
    // have no keyword segment at all).
    if (bare.includes(':') || /(?<!\\)[|~]/.test(bare)) {
        return {segment: 'answers', open, prefix};
    }
    return {segment: 'prefix', open, prefix};
};

/**
 * Start index of the trailing [A-Za-z0-9]* run ending at pos.
 *
 * @param {string} text full document text.
 * @param {number} pos cursor offset.
 * @param {number} open offset of the enclosing opening brace.
 * @returns {number}
 */
const wordStart = (text, pos, open) => {
    let i = pos;
    while (i > open + 1 && /[A-Za-z0-9]/.test(text[i - 1])) {
        i--;
    }
    return i;
};

/**
 * Build completion options for the cursor position.
 *
 * @param {string} text full document text.
 * @param {number} pos cursor offset.
 * @returns {Object|null} {from, options} or null when no completion applies.
 *   Options carry {label, type, glossKey, insert?, caret?, snippet?}.
 */
export const getCompletions = (text, pos) => {
    const ctx = getBlockContext(text, pos);
    if (!ctx) {
        return null;
    }

    if (ctx.segment === 'outside') {
        return {
            from: pos,
            options: TEMPLATES.map(t => ({
                label: t.label, type: 'snippet', glossKey: t.glossKey, snippet: t.snippet,
            })),
        };
    }

    if (ctx.segment === 'classic-type') {
        const from = wordStart(text, pos, ctx.open);
        return {
            from,
            options: TYPE_CODES.map(c => ({
                label: c.code, type: 'keyword', glossKey: c.glossKey, insert: c.code + ': ',
            })),
        };
    }

    if (ctx.segment === 'prefix') {
        const from = wordStart(text, pos, ctx.open);
        return {
            from,
            options: [
                {label: '2 pts:', type: 'text', glossKey: 'clozekwpts', insert: '2 pts: '},
                ...KEYWORDS.map(k => ({
                    label: k.kw, type: 'keyword', glossKey: k.glossKey, insert: k.kw + ': ',
                })),
                ...VALUE_KEYWORDS.map(k => ({
                    label: k.kw, type: 'keyword', glossKey: k.glossKey, snippet: k.snippet,
                })),
            ],
        };
    }

    // answers segment: current token is what follows the last separator
    // (| or ~), the segment colon, or the opening brace — with no spaces.
    let segStart = ctx.open + 1;
    for (let i = segStart; i < pos; i++) {
        if ((text[i] === '|' || text[i] === '~') && !isEscaped(text, i)) {
            segStart = i + 1;
        }
    }
    while (segStart < pos && text[segStart] === ' ') {
        segStart++;
    }
    const token = text.slice(segStart, pos);
    if (/\s/.test(token)) {
        return null;
    }
    return {
        from: segStart,
        options: ANSWER_OPTIONS.map(o => ({...o, type: 'text'})),
    };
};

/**
 * Hover info for the word at a position (simple keyword or classic code).
 *
 * @param {string} text full document text.
 * @param {number} pos offset.
 * @returns {Object|null} {from, to, glossKey} or null.
 */
export const hoverInfo = (text, pos) => {
    let start = pos;
    while (start > 0 && /[A-Za-z0-9]/.test(text[start - 1])) {
        start--;
    }
    let end = pos;
    while (end < text.length && /[A-Za-z0-9]/.test(text[end])) {
        end++;
    }
    if (start === end) {
        return null;
    }
    const word = text.slice(start, end);
    if (word === 'pts' || word === 'points') {
        return {from: start, to: end, glossKey: 'clozekwpts'};
    }
    const kw = [...KEYWORDS, ...VALUE_KEYWORDS].find(k => k.kw === word.toLowerCase());
    if (kw) {
        return {from: start, to: end, glossKey: kw.glossKey};
    }
    const code = TYPE_CODES.find(c => c.code === word);
    if (code) {
        return {from: start, to: end, glossKey: code.glossKey};
    }
    return null;
};

/**
 * Read the keyword prefix of a simple block: the words before the ":" that
 * ends it, including "size N" and "placeholder "..."". Mirrors the server's
 * qtype_clozemix_read_keyword_prefix(), and also records where each part is
 * so diagnostics can underline it.
 *
 * @param {string} content block content after the optional mark.
 * @returns {Object|null} null when there is no keyword prefix; otherwise
 *     {words: [{word, from, to}], size: {value, from, to}|null,
 *     placeholder: {text, from, to}|null, restOffset, error: {key, from, to}|null}.
 */
export const readKeywordPrefix = (content) => {
    const words = [];
    const sizes = [];
    const placeholders = [];
    let pos = content.match(/^\s*/)[0].length;
    for (;;) {
        const rest = content.slice(pos);
        let m;
        if ((m = rest.match(/^size\s+(\d+)\b/i))) {
            sizes.push({value: Number(m[1]), from: pos, to: pos + m[0].length});
        } else if ((m = rest.match(/^placeholder\s*(?:"((?:[^"\\]|\\.)*)"|“([^”]*)”|&quot;([\s\S]*?)&quot;)/i))) {
            const raw = (m[1] ?? '') + (m[2] ?? '') + (m[3] ?? '');
            placeholders.push({text: raw.replace(/\\"/g, '"'), from: pos, to: pos + m[0].length});
        } else if ((m = rest.match(/^placeholder\s*(?:"|“|&quot;)/i))) {
            return {words, size: null, placeholder: null, restOffset: content.length,
                error: {key: 'clozeerrplaceholder', from: pos, to: content.length}};
        } else if ((m = rest.match(/^[a-z]+/i))) {
            words.push({word: m[0].toLowerCase(), from: pos, to: pos + m[0].length});
        } else {
            return null;
        }
        pos += m[0].length;
        pos += content.slice(pos).match(/^\s*/)[0].length;
        if (pos >= content.length) {
            return null;
        }
        if (content[pos] === ':') {
            pos++;
            break;
        }
    }
    if (!sizes.length && !placeholders.length && !words.some(w => KNOWN_WORDS.has(w.word))) {
        return null;
    }
    let error = null;
    if (sizes.length > 1 || placeholders.length > 1) {
        const second = sizes.length > 1 ? sizes[1] : placeholders[1];
        error = {key: 'clozeerrconflict', from: second.from, to: second.to};
    } else if (sizes.length && (sizes[0].value < 1 || sizes[0].value > 100)) {
        error = {key: 'clozeerrsize', from: sizes[0].from, to: sizes[0].to};
    } else if (placeholders.length) {
        const text = placeholders[0].text.replace(/<[^>]*>/g, '').trim();
        if (text === '' || [...text].length > 100) {
            error = {key: 'clozeerrplaceholder', from: placeholders[0].from, to: placeholders[0].to};
        }
    }
    return {words, size: sizes[0] || null, placeholder: placeholders[0] || null, restOffset: pos, error};
};

/**
 * Lightweight diagnostics mirroring the obvious server-side rejections.
 * Conservative by design: nested-brace content (LaTeX, HTML) is skipped,
 * and only blocks that look like answer attempts are diagnosed.
 *
 * @param {string} text full document text.
 * @returns {Array<Object>} [{from, to, key}] with lang-string keys.
 */
export const diagnose = (text) => {
    const diags = [];
    const known = new Set(KEYWORDS.map(k => k.kw));

    for (let i = 0; i < text.length; i++) {
        if (text[i] !== '{' || isEscaped(text, i)) {
            continue;
        }
        // Find the first unescaped '}' (mirrors the server block end).
        let end = -1;
        for (let j = i + 1; j < text.length; j++) {
            if (text[j] === '}' && !isEscaped(text, j)) {
                end = j;
                break;
            }
        }
        if (end === -1) {
            const rest = text.slice(i + 1, i + 201);
            if (/^\d*\s*:|^\d+\s+(pts|points)\b|^[A-Za-z][^}]*:/i.test(rest)) {
                diags.push({from: i, to: i + 1, key: 'clozeerrunclosed', severity: 'error'});
            }
            break;
        }

        const content = text.slice(i + 1, end);
        if (!content.includes('{') && !isMlangTag(content)) {
            diagnoseBlock(content, i + 1, diags, known);
        }
        i = end;
    }
    return diags;
};

/**
 * Diagnose one block's content (text between the braces).
 *
 * @param {string} content text between the braces.
 * @param {number} base offset of content[0] in the document.
 * @param {Array} diags diagnostics array to push into.
 * @param {Set} known set of known simple-syntax keywords (lowercase).
 */
const diagnoseBlock = (content, base, diags, known) => {
    let answersPart = content;
    let answersOffset = 0;
    let separator = '|';

    const classic = content.match(/^(\d*):([A-Za-z]+):([\s\S]*)$/);
    if (classic && !/^\d+\s+(pts|points)/i.test(content)) {
        separator = '~';
        const codeStart = base + classic[1].length + 1;
        if (!ALL_TYPE_CODES.has(classic[2])) {
            diags.push({from: codeStart, to: codeStart + classic[2].length, key: 'clozeerrtypecode',
                severity: 'error'});
            return;
        }
        answersOffset = classic[1].length + 1 + classic[2].length + 1;
        answersPart = classic[3];
    } else {
        // Optional mark, then an optional keyword prefix (only treated as
        // keywords when at least one known keyword is present — same
        // heuristic as the server parser).
        let rest = content;
        let offset = 0;
        const lead = rest.match(/^\s+/);
        if (lead) {
            offset += lead[0].length;
            rest = rest.slice(lead[0].length);
        }
        const mark = rest.match(/^\d+\s+(?:pts|points)(?:\s*:\s*)?/i);
        if (mark) {
            offset += mark[0].length;
            rest = rest.slice(mark[0].length);
        }
        const prefix = readKeywordPrefix(rest);
        if (prefix && prefix.error) {
            diags.push({from: base + offset + prefix.error.from, to: base + offset + prefix.error.to,
                key: prefix.error.key, severity: 'error'});
            return;
        }
        if (prefix) {
            const at = (part) => ({from: base + offset + part.from, to: base + offset + part.to});
            const words = prefix.words.map(w => w.word);
            const unknown = prefix.words.find(w => !known.has(w.word));
            if (unknown) {
                diags.push({...at(unknown), key: 'clozeerrunknownkw', severity: 'error'});
            }
            const dup = words.length !== new Set(words).size;
            const layouts = words.filter(w => ['dropdown', 'vertical', 'horizontal'].includes(w)).length;
            const typeHints = words.filter(w => ['sa', 'num', 'mc'].includes(w)).length;
            if (dup || layouts > 1 || typeHints > 1 || (words.includes('mc') && words.includes('checkboxes'))) {
                diags.push({from: base + offset, to: base + offset + prefix.restOffset - 1,
                    key: 'clozeerrconflict', severity: 'error'});
            }
            // Width only applies to text boxes; placeholder text needs a box
            // or a drop-down, so not radio buttons or checkboxes.
            const choice = ['mc', 'checkboxes', 'dropdown', 'vertical', 'horizontal', 'shuffled'];
            if (prefix.size && words.some(w => choice.includes(w))) {
                diags.push({...at(prefix.size), key: 'clozeerrconflict', severity: 'error'});
            }
            if (prefix.placeholder && words.some(w => ['vertical', 'horizontal', 'checkboxes'].includes(w))) {
                diags.push({...at(prefix.placeholder), key: 'clozeerrconflict', severity: 'error'});
            }
            answersOffset = offset + prefix.restOffset;
            answersPart = rest.slice(prefix.restOffset);
        }
    }

    // Empty answer items (consecutive/leading/trailing separators).
    const parts = answersPart.split(/(?<!\\)[|~]/);
    if (parts.length > 1 || answersPart.trim() === '') {
        let cursor = answersOffset;
        for (let p = 0; p < parts.length; p++) {
            if (parts[p].trim() === '') {
                diags.push({from: base + cursor, to: base + cursor + parts[p].length,
                    key: 'clozeerremptyanswer', severity: 'error'});
            }
            cursor += parts[p].length + 1;
        }
    }

    // Answers that look comma-separated ("London,Paris,Berlin") are almost
    // certainly a mistaken separator: the server would read the whole run
    // as a single answer. Only runs of word characters joined by bare
    // commas are flagged, so commas inside answers ("New York, USA",
    // "1,000") are left alone. Three-or-more-item lists are errors,
    // a single comma is a warning.
    if (!answersPart.includes(separator)) {
        for (const match of answersPart.matchAll(/[A-Za-z]+(?:,[A-Za-z]+)+/g)) {
            const commas = (match[0].match(/,/g) || []).length;
            diags.push({
                from: base + answersOffset + match.index,
                to: base + answersOffset + match.index + match[0].length,
                key: 'clozeerrcommas',
                severity: commas >= 2 ? 'error' : 'warning',
            });
        }
    }
};
