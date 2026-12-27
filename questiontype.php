<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Question type class for the multi-answer question type.
 *
 * @package    qtype
 * @subpackage clozemix
 * @copyright  1999 onwards Martin Dougiamas {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */


defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/question/type/questiontypebase.php');
require_once($CFG->dirroot . '/question/type/multichoice/question.php');
require_once($CFG->dirroot . '/question/type/numerical/questiontype.php');

/**
 * The multi-answer question type class.
 *
 * @copyright  1999 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_clozemix extends question_type {

    /**
     * Generate a subquestion replacement question class.
     *
     * Due to a bug, subquestions can be lost (see MDL-54724). This class exists to take
     * the place of those lost questions so that the system can keep working and inform
     * the user of the corrupted data.
     *
     * @return question_automatically_gradable The replacement question class.
     */
    public static function deleted_subquestion_replacement(): question_automatically_gradable {
        return new class implements question_automatically_gradable {
            public $qtype;

            public function __construct() {
                $this->qtype = new class() {
                    public function name() {
                        return 'subquestion_replacement';
                    }
                };
            }

            public function is_gradable_response(array $response) {
                return false;
            }

            public function is_complete_response(array $response) {
                return false;
            }

            public function is_same_response(array $prevresponse, array $newresponse) {
                return false;
            }

            public function summarise_response(array $response) {
                return '';
            }

            public function un_summarise_response(string $summary) {
                return [];
            }

            public function classify_response(array $response) {
                return [];
            }

            public function get_validation_error(array $response) {
                return '';
            }

            public function grade_response(array $response) {
                return [];
            }

            public function get_hint($hintnumber, question_attempt $qa) {
                return;
            }

            public function get_right_answer_summary() {
                return null;
            }
        };
    }

    public function can_analyse_responses() {
        return false;
    }

    public function get_question_options($question) {
        global $DB;

        parent::get_question_options($question);
        // Get relevant data indexed by positionkey from the clozemix table.
        $sequence = $DB->get_field('question_clozemix', 'sequence', ['question' => $question->id]);

        if (empty($sequence)) {
            $question->options->questions = [];
            return true;
        }

        $wrappedquestions = $DB->get_records_list('question', 'id',
                explode(',', $sequence), 'id ASC');

        // We want an array with question ids as index and the positions as values.
        $sequence = array_flip(explode(',', $sequence));
        array_walk($sequence, function(&$val) {
            $val++;
        });

        // Due to a bug, questions can be lost (see MDL-54724). So we first fill the question
        // options with this dummy "replacement" type. These are overridden in the loop below
        // leaving behind only those questions which no longer exist. The renderer then looks
        // for this deleted type to display information to the user about the corrupted question
        // data.
        foreach ($sequence as $seq) {
            $question->options->questions[$seq] = (object)[
                'qtype' => 'subquestion_replacement',
                'defaultmark' => 1,
                'options' => (object)[
                    'answers' => []
                ]
            ];
        }

        foreach ($wrappedquestions as $wrapped) {
            question_bank::get_qtype($wrapped->qtype)->get_question_options($wrapped);
            // For wrapped questions the maxgrade is always equal to the defaultmark,
            // there is no entry in the question_instances table for them.
            $wrapped->category = $question->categoryobject->id;
            $question->options->questions[$sequence[$wrapped->id]] = $wrapped;
        }
        $question->hints = $DB->get_records('question_hints',
                array('questionid' => $question->id), 'id ASC');

        return true;
    }

    public function save_question_options($question) {
        global $DB;
        $result = new stdClass();

        // This function needs to be able to handle the case where the existing set of wrapped
        // questions does not match the new set of wrapped questions so that some need to be
        // created, some modified and some deleted.
        // Thanks to versioning, we no longer overwrite existing questions in the sequence
        // by re-using IDs, but instead create a new version of each wrapped question for
        // the new version of the parent.

        // First we get all the existing wrapped questions.
        $oldwrappedquestions = [];
        if (isset($question->oldparent)) {
            if ($oldwrappedids = $DB->get_field('question_clozemix', 'sequence',
                ['question' => $question->oldparent])) {
                $oldwrappedidsarray = explode(',', $oldwrappedids);
                $unorderedquestions = $DB->get_records_list('question', 'id', $oldwrappedidsarray);

                // Keep the order as given in the sequence field.
                foreach ($oldwrappedidsarray as $questionid) {
                    if (isset($unorderedquestions[$questionid])) {
                        $oldwrappedquestions[] = $unorderedquestions[$questionid];
                    }
                }
            }
        }

        $sequence = array();
        foreach ($question->options->questions as $wrapped) {
            if (!empty($wrapped)) {
                // If we still have some old wrapped question ids, reuse the next of them to save
                // the new version against its question bank entry.
                $wrapped->id = 0;
                if (is_array($oldwrappedquestions) &&
                        $oldwrappedquestion = array_shift($oldwrappedquestions)) {
                    $wrapped->oldid = $oldwrappedquestion->id;
                }
            }
            $wrapped->name = $question->name;
            $wrapped->parent = $question->id;
            $previousid = $wrapped->id;
            // Save_question strips this extra bit off the category again.
            $wrapped->category = $question->category . ',1';
            $wrapped = question_bank::get_qtype($wrapped->qtype)->save_question(
                    $wrapped, clone($wrapped));
            $sequence[] = $wrapped->id;
            if ($previousid != 0 && $previousid != $wrapped->id) {
                // For some reasons a new question has been created
                // so delete the old one.
                question_delete_question($previousid);
            }
        }

        // Delete redundant wrapped questions.
        if (is_array($oldwrappedquestions) && count($oldwrappedquestions)) {
            foreach ($oldwrappedquestions as $oldwrappedquestion) {
                question_delete_question($oldwrappedquestion->id);
            }
        }

        if (!empty($sequence)) {
            $clozemix = new stdClass();
            $clozemix->question = $question->id;
            $clozemix->sequence = implode(',', $sequence);
            if ($oldid = $DB->get_field('question_clozemix', 'id',
                    array('question' => $question->id))) {
                $clozemix->id = $oldid;
                $DB->update_record('question_clozemix', $clozemix);
            } else {
                $DB->insert_record('question_clozemix', $clozemix);
            }
        }

        $this->save_hints($question, true);
    }

    public function save_question($authorizedquestion, $form) {
        $question = qtype_clozemix_extract_question($form->questiontext);
        if (isset($authorizedquestion->id)) {
            $question->id = $authorizedquestion->id;
        }

        $question->category = $form->category;
        $form->defaultmark = $question->defaultmark;
        $form->questiontext = $question->questiontext;
        $form->questiontextformat = 0;
        $form->options = clone($question->options);
        unset($question->options);
        return parent::save_question($question, $form);
    }

    protected function make_hint($hint) {
        return question_hint_with_parts::load_from_record($hint);
    }

    public function delete_question($questionid, $contextid) {
        global $DB;
        $DB->delete_records('question_clozemix', array('question' => $questionid));

        parent::delete_question($questionid, $contextid);
    }

    protected function initialise_question_instance(question_definition $question, $questiondata) {
        parent::initialise_question_instance($question, $questiondata);

        $bits = preg_split('/\{#(\d+)\}/', $question->questiontext,
                -1, PREG_SPLIT_DELIM_CAPTURE);
        $question->textfragments[0] = array_shift($bits);
        $i = 1;
        while (!empty($bits)) {
            $question->places[$i] = array_shift($bits);
            $question->textfragments[$i] = array_shift($bits);
            $i += 1;
        }
        foreach ($questiondata->options->questions as $key => $subqdata) {
            if ($subqdata->qtype == 'subquestion_replacement') {
                continue;
            }

            $subqdata->contextid = $questiondata->contextid;
            if ($subqdata->qtype == 'multichoice') {
                $answerregs = array();
                if ($subqdata->options->shuffleanswers == 1 &&  isset($questiondata->options->shuffleanswers)
                    && $questiondata->options->shuffleanswers == 0 ) {
                    $subqdata->options->shuffleanswers = 0;
                }
            }
            $question->subquestions[$key] = question_bank::make_question($subqdata);
            $question->subquestions[$key]->defaultmark = $subqdata->defaultmark;
            // Gap width and placeholder text are read back from the block text.
            $question->gapdisplay[$key] = qtype_clozemix_parse_gap_display($subqdata->questiontext);
            if (isset($subqdata->options->layout)) {
                $question->subquestions[$key]->layout = $subqdata->options->layout;
            }
        }
    }

    public function get_random_guess_score($questiondata) {
        $fractionsum = 0;
        $fractionmax = 0;
        foreach ($questiondata->options->questions as $key => $subqdata) {
            if ($subqdata->qtype == 'subquestion_replacement') {
                continue;
            }
            $fractionmax += $subqdata->defaultmark;
            $fractionsum += question_bank::get_qtype(
                    $subqdata->qtype)->get_random_guess_score($subqdata);
        }
        if ($fractionmax > question_utils::MARK_TOLERANCE) {
            return $fractionsum / $fractionmax;
        } else {
            return null;
        }
    }

    public function move_files($questionid, $oldcontextid, $newcontextid) {
        parent::move_files($questionid, $oldcontextid, $newcontextid);
        $this->move_files_in_hints($questionid, $oldcontextid, $newcontextid);
    }

    protected function delete_files($questionid, $contextid) {
        parent::delete_files($questionid, $contextid);
        $this->delete_files_in_hints($questionid, $contextid);
    }

    /**
     * Import a Cloze mix question from Moodle XML.
     *
     * Core's XML format has no special case for this type, so it hands the
     * question to this method. The question text with its gaps comes from
     * <clozemixquestiontext>, written by export_to_xml(). Files exported
     * before that element existed carry the gaps in <questiontext> instead.
     *
     * @param array $data the question as parsed XML.
     * @param stdClass|null $question not used.
     * @param qformat_xml $format the importer.
     * @param mixed $extra not used.
     * @return stdClass|false the question, or false if it is not a valid Cloze mix question.
     */
    public function import_from_xml($data, $question, qformat_xml $format, $extra = null) {
        if (($data['@']['type'] ?? '') !== 'clozemix') {
            return false;
        }

        // Files and format live on <questiontext>, even when the text itself
        // comes from <clozemixquestiontext>.
        $questiontext = $format->import_text_with_files($data, ['#', 'questiontext', 0]);
        if (isset($data['#']['clozemixquestiontext'][0])) {
            $path = ['#', 'clozemixquestiontext', 0, '#', 'text', 0, '#'];
            $questiontext['text'] = $format->getpath($data, $path, '', true);
        }

        $qo = qtype_clozemix_extract_question($questiontext);
        $errors = qtype_clozemix_validate_question($qo);
        if ($errors) {
            // The importer's own error() is protected, so report the same way.
            $message = get_string('invalidclozemixquestion', 'qtype_clozemix', implode(' ', $errors));
            echo html_writer::div(html_writer::tag('strong', $message), 'importerror');
            $format->importerrors++;
            return false;
        }

        $qo->qtype = 'clozemix';
        if (isset($format->course)) {
            $qo->course = $format->course;
        }
        if (isset($data['#']['name'])) {
            $qo->name = $format->clean_question_name($format->import_text($data['#']['name'][0]['#']['text']));
        } else {
            $default = get_string('questionname', 'question');
            $qo->name = $format->create_default_question_name($qo->questiontext['text'], $default);
        }
        $qo->questiontextformat = $questiontext['format'];
        $qo->questiontext = $qo->questiontext['text'];
        if (!empty($questiontext['itemid'])) {
            $qo->questiontextitemid = $questiontext['itemid'];
        }

        $qo->idnumber = $format->getpath($data, ['#', 'idnumber', 0, '#'], null);

        $textformat = $format->get_format($qo->questiontextformat);
        $generalfeedback = $format->import_text_with_files($data, ['#', 'generalfeedback', 0], '', $textformat);
        $qo->generalfeedback = $generalfeedback['text'];
        $qo->generalfeedbackformat = $generalfeedback['format'];
        if (!empty($generalfeedback['itemid'])) {
            $qo->generalfeedbackitemid = $generalfeedback['itemid'];
        }

        $qo->penalty = $format->getpath($data, ['#', 'penalty', 0, '#'], 0.3333333);
        // Fix problematic rounding from old files.
        if (abs($qo->penalty - 0.3333333) < 0.005) {
            $qo->penalty = 0.3333333;
        }

        $format->import_hints($qo, $data, true, false, $textformat);
        $format->import_question_tags($qo, $data);

        return $qo;
    }

    /**
     * Export the Cloze mix specific part of a question to Moodle XML.
     *
     * Core writes <questiontext> as stored, with {#1}-style placeholders, and
     * a plugin can only add to what follows it. So the text with each gap
     * put back is written as <clozemixquestiontext>, which import_from_xml()
     * reads.
     *
     * @param stdClass $question the question data.
     * @param qformat_xml $format the exporter.
     * @param mixed $extra not used.
     * @return string XML to add inside the <question> element.
     */
    public function export_to_xml($question, qformat_xml $format, $extra = null) {
        $text = $question->questiontext;
        foreach ($question->options->questions as $index => $subq) {
            $text = str_replace('{#' . $index . '}', $subq->questiontext, $text);
        }
        return '    <clozemixquestiontext format="' . $format->get_format($question->questiontextformat) . "\">\n"
                . $format->writetext($text, 3)
                . "    </clozemixquestiontext>\n";
    }
}


// CLOZEMIX_ANSWER_ALTERNATIVE regexes.
define('CLOZEMIX_ANSWER_ALTERNATIVE_FRACTION_REGEX', '=|%(-?[0-9]+(?:[.,][0-9]*)?)%');
// For the syntax '(?<!' see http://www.perl.com/doc/manual/html/pod/perlre.html#item_C.
define('CLOZEMIX_ANSWER_ALTERNATIVE_ANSWER_REGEX', '.+?(?<!\\\\)(?=[~}]|(?<!&)#|$)');
define('CLOZEMIX_ANSWER_ALTERNATIVE_FEEDBACK_REGEX', '.*?(?<!\\\\)(?=[~}]|$)');
define(
    'CLOZEMIX_ANSWER_ALTERNATIVE_REGEX',
    '(' . CLOZEMIX_ANSWER_ALTERNATIVE_FRACTION_REGEX . ')?'
    . '(' . CLOZEMIX_ANSWER_ALTERNATIVE_ANSWER_REGEX . ')'
    . '(#(' . CLOZEMIX_ANSWER_ALTERNATIVE_FEEDBACK_REGEX . '))?'
);

// Keywords accepted by the simple (author friendly) syntax (compared case-insensitively).
define('CLOZEMIX_SIMPLE_KEYWORDS', ['case', 'checkboxes', 'dropdown', 'horizontal', 'mc', 'num', 'sa', 'shuffled', 'vertical']);

// Parenthesis positions for CLOZEMIX_ANSWER_ALTERNATIVE_REGEX.
define('CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_PERCENTILE_FRACTION', 2);
define('CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_FRACTION', 1);
define('CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_ANSWER', 3);
define('CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_FEEDBACK', 5);

// CLOZEMIX_NUMBER_FORMATED_ALTERNATIVE_ANSWER_REGEX is used
// for identifying numerical answers in CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_ANSWER.
define('CLOZEMIX_NUMBER_REGEX',
        '-?(([0-9]+[.,]?[0-9]*|[.,][0-9]+)([eE][-+]?[0-9]+)?)');
define('CLOZEMIX_NUMERICAL_ALTERNATIVE_REGEX',
        '^(' . CLOZEMIX_NUMBER_REGEX . ')(:' . CLOZEMIX_NUMBER_REGEX . ')?$');

// Parenthesis positions for CLOZEMIX_NUMERICAL_FORMATED_ALTERNATIVE_ANSWER_REGEX.
define('CLOZEMIX_NUMERICAL_CORRECT_ANSWER', 1);
define('CLOZEMIX_NUMERICAL_ABS_ERROR_MARGIN', 6);

// Remaining CLOZEMIX_ANSWER regexes.
define('CLOZEMIX_ANSWER_TYPE_DEF_REGEX',
        '(NUMERICAL|NM)|(MULTICHOICE|MC)|(MULTICHOICE_V|MCV)|(MULTICHOICE_H|MCH)|' .
        '(SHORTANSWER|SA|MW)|(SHORTANSWER_C|SAC|MWC)|' .
        '(MULTICHOICE_S|MCS)|(MULTICHOICE_VS|MCVS)|(MULTICHOICE_HS|MCHS)|'.
        '(MULTIRESPONSE|MR)|(MULTIRESPONSE_H|MRH)|(MULTIRESPONSE_S|MRS)|(MULTIRESPONSE_HS|MRHS)');
define('CLOZEMIX_ANSWER_START_REGEX',
       '\{([0-9]*):(' . CLOZEMIX_ANSWER_TYPE_DEF_REGEX . '):');

define('CLOZEMIX_ANSWER_REGEX',
        CLOZEMIX_ANSWER_START_REGEX
        . '(' . CLOZEMIX_ANSWER_ALTERNATIVE_REGEX
        . '(~'
        . CLOZEMIX_ANSWER_ALTERNATIVE_REGEX
        . ')*)\}');

// Parenthesis positions for singulars in CLOZEMIX_ANSWER_REGEX.
define('CLOZEMIX_ANSWER_REGEX_NORM', 1);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_NUMERICAL', 3);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE', 4);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_REGULAR', 5);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_HORIZONTAL', 6);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_SHORTANSWER', 7);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_SHORTANSWER_C', 8);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_SHUFFLED', 9);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_REGULAR_SHUFFLED', 10);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_HORIZONTAL_SHUFFLED', 11);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE', 12);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE_HORIZONTAL', 13);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE_SHUFFLED', 14);
define('CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE_HORIZONTAL_SHUFFLED', 15);
define('CLOZEMIX_ANSWER_REGEX_ALTERNATIVES', 16);

/**
 * Initialise subquestion fields that are constant across all MULTICHOICE
 * types.
 *
 * @param object $wrapped  The subquestion to initialise
 *
 */
function qtype_clozemix_initialise_multichoice_subquestion($wrapped) {
    $wrapped->qtype = 'multichoice';
    $wrapped->single = 1;
    $wrapped->answernumbering = 0;
    $wrapped->correctfeedback['text'] = '';
    $wrapped->correctfeedback['format'] = FORMAT_HTML;
    $wrapped->correctfeedback['itemid'] = '';
    $wrapped->partiallycorrectfeedback['text'] = '';
    $wrapped->partiallycorrectfeedback['format'] = FORMAT_HTML;
    $wrapped->partiallycorrectfeedback['itemid'] = '';
    $wrapped->incorrectfeedback['text'] = '';
    $wrapped->incorrectfeedback['format'] = FORMAT_HTML;
    $wrapped->incorrectfeedback['itemid'] = '';
}

/**
 * Extract the embedded sub-questions from a clozemix question text.
 *
 * The text may contain blocks written with the classic syntax
 * ("{1:MC:=A~B}") and/or with the simple syntax ("{2 pts: A | B}"); both are
 * replaced by "{#N}" placeholders, numbered in order of appearance.
 *
 * @param array $text the question text as [text][format][itemid].
 * @return stdClass the extracted question, with options->questions set.
 */
function qtype_clozemix_extract_question($text) {
    // Variable $text is an array [text][format][itemid]. A plain string (e.g.
    // from a textarea form element) is also accepted.
    if (is_string($text)) {
        $text = ['text' => $text, 'format' => FORMAT_HTML, 'itemid' => ''];
    }
    $question = new stdClass();
    $question->qtype = 'clozemix';
    $question->questiontext = $text;
    $question->generalfeedback['text'] = '';
    $question->generalfeedback['format'] = FORMAT_HTML;
    $question->generalfeedback['itemid'] = '';

    $question->options = new stdClass();
    $question->options->questions = [];
    $question->defaultmark = 0; // Will be increased for each answer norm.

    // Errors for blocks that clearly attempt to define an answer but are
    // invalid; qtype_clozemix_validate_question() turns them into form errors.
    $question->parseerrors = [];

    $simplesyntax = qtype_clozemix_simple_syntax_enabled();

    $text = $question->questiontext['text'];
    $positionkey = 1;
    $offset = 0;
    while (($openpos = strpos($text, '{', $offset)) !== false) {
        $endpos = qtype_clozemix_find_block_end($text, $openpos);
        if ($endpos === false) {
            // No closing brace anywhere after this one, nothing more to parse.
            break;
        }

        $block = substr($text, $openpos, $endpos - $openpos + 1);
        $wrapped = null;
        $error = null;
        // The classic syntax is tried first so that questions written with it
        // are parsed exactly as before, even where a block could also be read
        // as the simple syntax.
        $parsed = qtype_clozemix_parse_legacy_block($block, $wrapped, $error);
        if (!$parsed && $simplesyntax) {
            $parsed = qtype_clozemix_parse_simple_block($block, $wrapped, $error);
        }
        if (!$parsed) {
            if ($error !== null) {
                $question->parseerrors[] = $error;
            }
            // Not an answer block: keep the opening brace as literal text and
            // continue scanning right after it (the block content may still
            // contain answer blocks).
            $offset = $openpos + 1;
            continue;
        }

        $question->defaultmark += $wrapped->defaultmark;
        $question->options->questions[$positionkey] = clone($wrapped);
        $placeholder = '{#' . $positionkey . '}';
        $text = substr_replace($text, $placeholder, $openpos, strlen($block));
        $offset = $openpos + strlen($placeholder);
        $positionkey++;
    }
    $question->questiontext['text'] = $text;

    return $question;
}

/**
 * Whether the simple (author friendly) syntax is enabled.
 *
 * The setting defaults to enabled. When it is turned off, only the classic
 * syntax is parsed and the behaviour is identical to the parser that shipped
 * before the simple syntax was introduced.
 *
 * @return bool
 */
function qtype_clozemix_simple_syntax_enabled(): bool {
    // An unset setting is treated as enabled (get_config() returns false).
    $setting = get_config('qtype_clozemix', 'simple_syntax');
    if ($setting === false || $setting === null || $setting === '') {
        return true;
    }
    return (int)$setting !== 0;
}

/**
 * Find the position of the closing brace of an embedded answer block.
 *
 * A "}" counts as the block end unless it is escaped with a backslash, which
 * mirrors the escaping rules of both the classic and the simple syntax.
 *
 * @param string $text the question text.
 * @param int $openpos position of the opening brace.
 * @return int|false position of the closing brace, or false when there is none.
 */
function qtype_clozemix_find_block_end(string $text, int $openpos) {
    $length = strlen($text);
    for ($i = $openpos + 1; $i < $length; $i++) {
        if ($text[$i] === '}' && $text[$i - 1] !== '\\') {
            return $i;
        }
    }
    return false;
}

/**
 * Parse a block using the classic (legacy) clozemix syntax.
 *
 * @param string $block the candidate block, including the surrounding braces.
 * @param stdClass|null $wrapped set to the parsed sub-question data on success.
 * @param string|null $error set to an error message when the block is invalid.
 * @return bool true when the block is a valid classic syntax block.
 */
function qtype_clozemix_parse_legacy_block(string $block, ?stdClass &$wrapped, ?string &$error): bool {
    $error = null;
    $wrapped = null;

    if (!preg_match('/\A' . CLOZEMIX_ANSWER_REGEX . '\z/s', $block, $answerregs)) {
        return false;
    }

    $wrapped = new stdClass();
    $wrapped->generalfeedback['text'] = '';
    $wrapped->generalfeedback['format'] = FORMAT_HTML;
    $wrapped->generalfeedback['itemid'] = '';
    if (isset($answerregs[CLOZEMIX_ANSWER_REGEX_NORM]) && $answerregs[CLOZEMIX_ANSWER_REGEX_NORM] !== '') {
        $wrapped->defaultmark = $answerregs[CLOZEMIX_ANSWER_REGEX_NORM];
    } else {
        $wrapped->defaultmark = '1';
    }
    if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_NUMERICAL])) {
        $wrapped->qtype = 'numerical';
        $wrapped->multiplier = array();
        $wrapped->units      = array();
        $wrapped->instructions['text'] = '';
        $wrapped->instructions['format'] = FORMAT_HTML;
        $wrapped->instructions['itemid'] = '';
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_SHORTANSWER])) {
        $wrapped->qtype = 'shortanswer';
        $wrapped->usecase = 0;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_SHORTANSWER_C])) {
        $wrapped->qtype = 'shortanswer';
        $wrapped->usecase = 1;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->shuffleanswers = 0;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_DROPDOWN;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_SHUFFLED])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->shuffleanswers = 1;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_DROPDOWN;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_REGULAR])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->shuffleanswers = 0;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_VERTICAL;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_REGULAR_SHUFFLED])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->shuffleanswers = 1;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_VERTICAL;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_HORIZONTAL])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->shuffleanswers = 0;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_HORIZONTAL;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTICHOICE_HORIZONTAL_SHUFFLED])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->shuffleanswers = 1;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_HORIZONTAL;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->single = 0;
        $wrapped->shuffleanswers = 0;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_VERTICAL;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE_HORIZONTAL])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->single = 0;
        $wrapped->shuffleanswers = 0;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_HORIZONTAL;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE_SHUFFLED])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->single = 0;
        $wrapped->shuffleanswers = 1;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_VERTICAL;
    } else if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_MULTIRESPONSE_HORIZONTAL_SHUFFLED])) {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->single = 0;
        $wrapped->shuffleanswers = 1;
        $wrapped->layout = qtype_multichoice_base::LAYOUT_HORIZONTAL;
    } else {
        throw new \moodle_exception('unknownquestiontype', 'question', '', $answerregs[2]);
    }

    // Each $wrapped simulates a $form that can be processed by the
    // respective save_question and save_question_options methods of the
    // wrapped questiontypes.
    $wrapped->answer   = array();
    $wrapped->fraction = array();
    $wrapped->feedback = array();
    $wrapped->questiontext['text'] = $answerregs[0];
    $wrapped->questiontext['format'] = FORMAT_HTML;
    $wrapped->questiontext['itemid'] = '';
    $answerindex = 0;

    $hasspecificfraction = false;
    $remainingalts = $answerregs[CLOZEMIX_ANSWER_REGEX_ALTERNATIVES];
    while (preg_match('/~?'.CLOZEMIX_ANSWER_ALTERNATIVE_REGEX.'/s', $remainingalts, $altregs)) {
        if ('=' == $altregs[CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_FRACTION]) {
            $wrapped->fraction["{$answerindex}"] = '1';
        } else if ($percentile = $altregs[CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_PERCENTILE_FRACTION]) {
            // Accept either decimal place character.
            $wrapped->fraction["{$answerindex}"] = .01 * str_replace(',', '.', $percentile);
            $hasspecificfraction = true;
        } else {
            $wrapped->fraction["{$answerindex}"] = '0';
        }
        if (isset($altregs[CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_FEEDBACK])) {
            $feedback = html_entity_decode(
                    $altregs[CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_FEEDBACK], ENT_QUOTES, 'UTF-8');
            $feedback = str_replace('\}', '}', $feedback);
            $wrapped->feedback["{$answerindex}"]['text'] = str_replace('\#', '#', $feedback);
            $wrapped->feedback["{$answerindex}"]['format'] = FORMAT_HTML;
            $wrapped->feedback["{$answerindex}"]['itemid'] = '';
        } else {
            $wrapped->feedback["{$answerindex}"]['text'] = '';
            $wrapped->feedback["{$answerindex}"]['format'] = FORMAT_HTML;
            $wrapped->feedback["{$answerindex}"]['itemid'] = '';

        }
        if (!empty($answerregs[CLOZEMIX_ANSWER_REGEX_ANSWER_TYPE_NUMERICAL])
                && preg_match('~'.CLOZEMIX_NUMERICAL_ALTERNATIVE_REGEX.'~s',
                        $altregs[CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_ANSWER], $numregs)) {
            $wrapped->answer[] = $numregs[CLOZEMIX_NUMERICAL_CORRECT_ANSWER];
            if (array_key_exists(CLOZEMIX_NUMERICAL_ABS_ERROR_MARGIN, $numregs)) {
                $wrapped->tolerance["{$answerindex}"] =
                $numregs[CLOZEMIX_NUMERICAL_ABS_ERROR_MARGIN];
            } else {
                $wrapped->tolerance["{$answerindex}"] = 0;
            }
        } else { // Tolerance can stay undefined for non numerical questions.
            // Undo quoting done by the HTML editor.
            $answer = html_entity_decode(
                    $altregs[CLOZEMIX_ANSWER_ALTERNATIVE_REGEX_ANSWER], ENT_QUOTES, 'UTF-8');
            $answer = str_replace('\}', '}', $answer);
            $wrapped->answer["{$answerindex}"] = str_replace('\#', '#', $answer);
            if ($wrapped->qtype == 'multichoice') {
                $wrapped->answer["{$answerindex}"] = array(
                        'text' => $wrapped->answer["{$answerindex}"],
                        'format' => FORMAT_HTML,
                        'itemid' => '');
            }
        }
        $tmp = explode($altregs[0], $remainingalts, 2);
        $remainingalts = $tmp[1];
        $answerindex++;
    }

    // Fix the score for multichoice_multi questions (as positive scores should add up to 1, not have a maximum of 1).
    if (isset($wrapped->single) && $wrapped->single == 0) {
        $total = 0;
        foreach ($wrapped->fraction as $idx => $fraction) {
            if ($fraction > 0) {
                $total += $fraction;
            }
        }
        if ($total) {
            foreach ($wrapped->fraction as $idx => $fraction) {
                if ($fraction > 0) {
                    $wrapped->fraction[$idx] = $fraction / $total;
                } else if (!$hasspecificfraction) {
                    // If no specific fractions are given, set incorrect answers to each cancel out one correct answer.
                    $wrapped->fraction[$idx] = -(1.0 / $total);
                }
            }
        }
    }

    return true;
}

/**
 * Parse a block using the simple (author friendly) clozemix syntax.
 *
 * A simple block looks like "{2 pts case: Paris | Vienna}": an optional mark
 * ("N pts"), optional keywords (case-insensitive) and a list of answers separated by
 * "|". The question type is auto-detected when no type keyword is given.
 *
 * @param string $block the candidate block, including the surrounding braces.
 * @param stdClass|null $wrapped set to the parsed sub-question data on success.
 * @param string|null $error set to an error message when the block is invalid.
 * @return bool true when the block is a valid simple syntax block.
 */
function qtype_clozemix_parse_simple_block(string $block, ?stdClass &$wrapped, ?string &$error): bool {
    $error = null;
    $wrapped = null;

    $content = trim(substr($block, 1, strlen($block) - 2));
    // A "{" inside a simple-syntax answer is not allowed. This keeps the
    // hybrid scanner unambiguous: blocks containing "{" are reserved for the
    // classic syntax.
    if ($content === '' || strpos($content, '{') !== false) {
        return false;
    }
    // Multi-language tags of the multilang2 filter ({mlang en}, {mlang other},
    // {mlang}) are literal text for the filter, never answers.
    if (qtype_clozemix_is_mlang_tag($content)) {
        return false;
    }

    // Optional mark: "N pts" or "N points" (optionally followed by ":") at the
    // very start of the block. The word is required so that answers that start
    // with digits and a colon (for instance a time like "10:30") are never
    // misread as marks.
    $defaultmark = 1;
    if (preg_match('/^(\d+)\s+(?:pts|points)(?:\s*:\s*)?/i', $content, $match)) {
        $defaultmark = (int)$match[1];
        $content = trim(substr($content, strlen($match[0])));
    }

    // Optional keywords: one or more keywords followed by ":". Keywords are
    // matched case-insensitively, so {SA: ...}, {Sa: ...} and {sa: ...} are
    // equivalent. "size N" and "placeholder "..."" are keywords with values.
    $keywords = [];
    $display = ['size' => null, 'placeholder' => null];
    $prefix = qtype_clozemix_read_keyword_prefix($content, $error);
    if ($error !== null) {
        return false;
    }
    if ($prefix !== null) {
        $words = $prefix['words'];
        // The prefix contains at least one known keyword, so it is a
        // keyword attempt; unknown words are a syntax error (silently
        // treating it as a plain answer would change the question).
        $unknown = array_diff($words, CLOZEMIX_SIMPLE_KEYWORDS);
        if (!empty($unknown)) {
            $error = get_string('simpleunknownkeyword', 'qtype_clozemix', reset($unknown));
            return false;
        }
        if (count(array_unique($words)) !== count($words)) {
            $error = get_string('simpleconflictingkeywords', 'qtype_clozemix', implode(', ', $words));
            return false;
        }
        $keywords = $words;
        $display = ['size' => $prefix['size'], 'placeholder' => $prefix['placeholder']];
        $content = trim($prefix['rest']);
    }
    if ($content === '') {
        $error = get_string('simplebadblock', 'qtype_clozemix', $block);
        return false;
    }

    // Split the answers on unescaped "|".
    $items = preg_split('/(?<!\\\\)\|/', $content);
    foreach ($items as $item) {
        if (trim($item) === '') {
            if (count($items) > 1) {
                // A list of answers was clearly intended but one of them is empty.
                $error = get_string('simplebadblock', 'qtype_clozemix', $block);
                return false;
            }
            // A single empty item (for example a literal "{ }" in the text) is
            // not an answer block.
            return false;
        }
    }

    $answers = [];
    $fractions = [];
    $fractionexplicit = [];
    $feedbacks = [];
    $hasspecificfraction = false;
    foreach ($items as $item) {
        $item = trim($item);
        // Optional fraction prefix, same value syntax as the classic syntax.
        $fraction = 0;
        $explicit = false;
        if (preg_match('/^(=|%(-?[0-9]+(?:[.,][0-9]*)?)%)(.*)$/s', $item, $match)) {
            if ($match[1] === '=') {
                $fraction = 1;
            } else {
                // Accept either decimal place character.
                $fraction = .01 * str_replace(',', '.', $match[2]);
                $hasspecificfraction = true;
            }
            $explicit = true;
            $item = $match[3];
        }
        // Optional feedback: starts at the first "#" that is neither escaped
        // ("\#") nor part of an HTML entity ("&#...").
        $parts = preg_split('/(?<!\\\\)(?<!&)#/', $item, 2);
        $answerraw = $parts[0];
        $feedbackraw = isset($parts[1]) ? $parts[1] : '';
        // Undo quoting done by the HTML editor, then unescape.
        $answer = html_entity_decode($answerraw, ENT_QUOTES, 'UTF-8');
        $answer = str_replace(['\|', '\#', '\}'], ['|', '#', '}'], trim($answer));
        $feedback = html_entity_decode($feedbackraw, ENT_QUOTES, 'UTF-8');
        $feedback = str_replace(['\|', '\#', '\}'], ['|', '#', '}'], trim($feedback));
        if ($answer === '') {
            if (count($items) === 1 && $parts[0] === '') {
                // Only feedback, no answer: most likely literal text such as a
                // "{#1}" placeholder, not an answer block.
                return false;
            }
            $error = get_string('simplebadblock', 'qtype_clozemix', $block);
            return false;
        }
        $answers[] = $answer;
        $fractions[] = $fraction;
        $fractionexplicit[] = $explicit;
        $feedbacks[] = $feedback;
    }

    // Determine the question type, auto-detecting it when no type keyword is
    // given.
    $nums = [];
    $numcount = 0;
    foreach ($answers as $answer) {
        $num = qtype_clozemix_simple_parse_number($answer);
        $nums[] = $num;
        if ($num !== null) {
            $numcount++;
        }
    }
    $allnumeric = ($numcount === count($answers));
    $haskeyword = static function (string $keyword) use ($keywords): bool {
        return in_array($keyword, $keywords, true);
    };

    if ($haskeyword('num')) {
        $qtype = 'numerical';
    } else if ($haskeyword('sa')) {
        $qtype = 'shortanswer';
    } else if ($haskeyword('mc') || $haskeyword('checkboxes')) {
        $qtype = 'multichoice';
    } else if ($allnumeric) {
        $qtype = 'numerical';
    } else if (count($answers) > 1) {
        $qtype = 'multichoice';
    } else {
        $qtype = 'shortanswer';
    }

    // Validate the keywords against the resulting question type.
    $layoutcount = count(array_intersect($keywords, ['dropdown', 'vertical', 'horizontal']));
    $typehints = array_intersect($keywords, ['sa', 'num', 'mc']);
    $noboxwords = ['vertical', 'horizontal', 'checkboxes'];
    $conflict = null;
    if (count($typehints) > 1) {
        $conflict = implode(', ', $typehints);
    } else if ($layoutcount > 1) {
        $conflict = implode(', ', array_intersect($keywords, ['dropdown', 'vertical', 'horizontal']));
    } else if ($haskeyword('mc') && $haskeyword('checkboxes')) {
        $conflict = 'mc, checkboxes';
    } else if ($haskeyword('case') && $qtype !== 'shortanswer') {
        $conflict = 'case';
    } else if (($haskeyword('shuffled') || $layoutcount > 0 || $haskeyword('checkboxes')) && $qtype !== 'multichoice') {
        $conflict = implode(', ', array_intersect($keywords, ['shuffled', 'dropdown', 'vertical', 'horizontal', 'checkboxes']));
    } else if ($display['size'] !== null && $qtype === 'multichoice') {
        // Width applies to text boxes only.
        $conflict = implode(', ', array_merge(['size'], $typehints ?: ['mc']));
    } else if ($display['placeholder'] !== null && $qtype === 'multichoice' && ($nobox = array_intersect($keywords, $noboxwords))) {
        // Radio buttons and checkboxes have no box to show the text in.
        $conflict = implode(', ', array_merge(['placeholder'], $nobox));
    }
    if ($conflict !== null) {
        $error = get_string('simpleconflictingkeywords', 'qtype_clozemix', $conflict);
        return false;
    }

    $wrapped = new stdClass();
    $wrapped->generalfeedback['text'] = '';
    $wrapped->generalfeedback['format'] = FORMAT_HTML;
    $wrapped->generalfeedback['itemid'] = '';
    $wrapped->defaultmark = $defaultmark;

    if ($qtype === 'numerical') {
        $wrapped->qtype = 'numerical';
        $wrapped->multiplier = [];
        $wrapped->units      = [];
        $wrapped->instructions['text'] = '';
        $wrapped->instructions['format'] = FORMAT_HTML;
        $wrapped->instructions['itemid'] = '';
    } else if ($qtype === 'shortanswer') {
        $wrapped->qtype = 'shortanswer';
        $wrapped->usecase = $haskeyword('case') ? 1 : 0;
    } else {
        qtype_clozemix_initialise_multichoice_subquestion($wrapped);
        $wrapped->single = $haskeyword('checkboxes') ? 0 : 1;
        $wrapped->shuffleanswers = $haskeyword('shuffled') ? 1 : 0;
        if ($haskeyword('horizontal')) {
            $wrapped->layout = qtype_multichoice_base::LAYOUT_HORIZONTAL;
        } else if ($haskeyword('vertical') || $wrapped->single == 0) {
            $wrapped->layout = qtype_multichoice_base::LAYOUT_VERTICAL;
        } else {
            $wrapped->layout = qtype_multichoice_base::LAYOUT_DROPDOWN;
        }
    }

    // Each $wrapped simulates a $form that can be processed by the
    // respective save_question and save_question_options methods of the
    // wrapped questiontypes.
    $wrapped->answer   = [];
    $wrapped->fraction = [];
    $wrapped->feedback = [];
    // Store the author's block verbatim, as the classic syntax does.
    $wrapped->questiontext['text'] = $block;
    $wrapped->questiontext['format'] = FORMAT_HTML;
    $wrapped->questiontext['itemid'] = '';

    $anyexplicit = (bool)array_sum($fractionexplicit);
    foreach ($answers as $i => $answer) {
        if ($qtype === 'multichoice' && $wrapped->single == 1) {
            // The first choice is correct by default.
            $default = ($i == 0) ? 1 : 0;
        } else if ($qtype === 'multichoice') {
            // Multi-response: everything is correct when no explicit fractions
            // are given, otherwise unmarked answers are worth nothing.
            $default = $anyexplicit ? 0 : 1;
        } else if ($answer === '*') {
            // The catch-all is worth nothing by default.
            $default = 0;
        } else {
            $default = 1;
        }
        $wrapped->fraction[$i] = $fractionexplicit[$i] ? $fractions[$i] : $default;
        $wrapped->feedback[$i]['text'] = $feedbacks[$i];
        $wrapped->feedback[$i]['format'] = FORMAT_HTML;
        $wrapped->feedback[$i]['itemid'] = '';
        if ($qtype === 'numerical') {
            if ($nums[$i] !== null) {
                [$num, $tolerance] = $nums[$i];
                $wrapped->answer[] = $num;
                $wrapped->tolerance[$i] = $tolerance;
            } else {
                // Not a number; qtype_clozemix_validate_question() reports it.
                $wrapped->answer[] = $answer;
                $wrapped->tolerance[$i] = 0;
            }
        } else if ($qtype === 'multichoice') {
            $wrapped->answer[$i] = [
                    'text' => $answer,
                    'format' => FORMAT_HTML,
                    'itemid' => ''];
        } else {
            $wrapped->answer[$i] = $answer;
        }
    }

    // Fix the score for multichoice_multi questions (as positive scores should
    // add up to 1, not have a maximum of 1).
    if (isset($wrapped->single) && $wrapped->single == 0) {
        $total = 0;
        foreach ($wrapped->fraction as $idx => $fraction) {
            if ($fraction > 0) {
                $total += $fraction;
            }
        }
        if ($total) {
            foreach ($wrapped->fraction as $idx => $fraction) {
                if ($fraction > 0) {
                    $wrapped->fraction[$idx] = $fraction / $total;
                } else if (!$hasspecificfraction) {
                    // If no specific fractions are given, set incorrect answers
                    // to each cancel out one correct answer.
                    $wrapped->fraction[$idx] = -(1.0 / $total);
                }
            }
        }
    }

    return true;
}

/**
 * Is this block content a tag of the multilang2 filter, such as "mlang en",
 * "mlang en_us", "mlang other" or the closing "mlang"?
 *
 * @param string $content block content without the braces.
 * @return bool
 */
function qtype_clozemix_is_mlang_tag(string $content): bool {
    return (bool)preg_match('/^\s*mlang(?:\s+[a-z0-9_,\-\s]+)?\s*$/i', $content);
}

/**
 * Read the keyword prefix of a simple-syntax block: the words before the ":"
 * that ends it, including the value keywords "size N" and "placeholder "...""
 * (the text may also be in curly quotes or &quot;).
 *
 * "size" and "placeholder" only count as keywords when they are followed by
 * a number or quoted text, so older answers such as {Size: Large | Small}
 * still read as plain answers.
 *
 * @param string $content block content after the optional mark.
 * @param string|null $error set when the prefix is clearly a keyword attempt
 *     but a value is invalid.
 * @return array|null ['words' => string[], 'size' => ?int, 'placeholder' => ?string, 'rest' => string],
 *     or null when the content has no keyword prefix.
 */
function qtype_clozemix_read_keyword_prefix(string $content, ?string &$error): ?array {
    $error = null;
    $words = [];
    $sizes = [];
    $placeholders = [];
    $rest = ltrim($content);
    while (true) {
        if (preg_match('/^size\s+(\d+)\b/i', $rest, $match)) {
            $sizes[] = (int)$match[1];
        } else if (preg_match('/^placeholder\s*(?:"((?:[^"\\\\]|\\\\.)*)"|“([^”]*)”|&quot;(.*?)&quot;)/isu', $rest, $match)) {
            $raw = ($match[1] ?? '') . ($match[2] ?? '') . ($match[3] ?? '');
            $placeholders[] = str_replace('\"', '"', $raw);
        } else if (preg_match('/^placeholder\s*(?:"|“|&quot;)/iu', $rest)) {
            $error = get_string('simplebadplaceholder', 'qtype_clozemix');
            return null;
        } else if (preg_match('/^[a-z]+/i', $rest, $match)) {
            $words[] = strtolower($match[0]);
        } else {
            return null;
        }
        $rest = ltrim(substr($rest, strlen($match[0])));
        if ($rest === '') {
            return null;
        }
        if ($rest[0] === ':') {
            $rest = substr($rest, 1);
            break;
        }
    }

    if (!$sizes && !$placeholders && !array_intersect($words, CLOZEMIX_SIMPLE_KEYWORDS)) {
        // Not a keyword attempt: the whole content is an answer such as "Note: x".
        return null;
    }
    if (count($sizes) > 1 || count($placeholders) > 1) {
        $repeated = count($sizes) > 1 ? 'size, size' : 'placeholder, placeholder';
        $error = get_string('simpleconflictingkeywords', 'qtype_clozemix', $repeated);
        return null;
    }

    $size = $sizes[0] ?? null;
    if ($size !== null && ($size < 1 || $size > 100)) {
        $error = get_string('simplebadsize', 'qtype_clozemix');
        return null;
    }
    $placeholder = null;
    if ($placeholders) {
        $placeholder = html_entity_decode(strip_tags($placeholders[0]), ENT_QUOTES, 'UTF-8');
        $placeholder = trim(preg_replace('/\s+/u', ' ', $placeholder));
        if ($placeholder === '' || core_text::strlen($placeholder) > 100) {
            $error = get_string('simplebadplaceholder', 'qtype_clozemix');
            return null;
        }
    }
    return ['words' => $words, 'size' => $size, 'placeholder' => $placeholder, 'rest' => $rest];
}

/**
 * The display options (gap width and placeholder text) written in a gap's
 * block. Classic blocks and blocks without these keywords give nulls.
 *
 * @param string $block the block, including the surrounding braces.
 * @return array ['size' => ?int, 'placeholder' => ?string]
 */
function qtype_clozemix_parse_gap_display(string $block): array {
    $none = ['size' => null, 'placeholder' => null];
    $content = trim(substr($block, 1, -1));
    if ($content === '' || preg_match('/^\d*:[A-Z_]+:/', $content)) {
        return $none;
    }
    $content = preg_replace('/^\d+\s+(?:pts|points)(?:\s*:\s*)?/i', '', $content);
    $prefix = qtype_clozemix_read_keyword_prefix($content, $error);
    if ($prefix === null) {
        return $none;
    }
    return ['size' => $prefix['size'], 'placeholder' => $prefix['placeholder']];
}

/**
 * Try to interpret an answer of the simple syntax as a numerical answer.
 *
 * A numerical answer is a number, optionally followed by a tolerance written
 * as "±n" (or the ASCII form "+-n"). The catch-all "*" is accepted as well.
 *
 * @param string $answer the answer text.
 * @return array|null array of [number, tolerance] or null when not numerical.
 */
function qtype_clozemix_simple_parse_number(string $answer) {
    if ($answer === '*') {
        return ['*', 0];
    }
    $tolerance = 0;
    if (preg_match('/^(.+)\s+(?:[±]|\+-)\s*([0-9]+(?:[.,][0-9]*)?)$/su', $answer, $match)) {
        $core = $match[1];
        $tolerance = (float)str_replace(',', '.', $match[2]);
    } else {
        $core = $answer;
    }
    if (preg_match('/^' . CLOZEMIX_NUMBER_REGEX . '$/', $core)) {
        return [$core, $tolerance];
    }
    return null;
}

/**
 * Validate a clozemix question.
 *
 * @param stdClass $question The clozemix question to validate as returned by qtype_clozemix_extract_question
 * @return array Array of error messages with questions field names as keys.
 */
function qtype_clozemix_validate_question(stdClass $question): array {
    $errors = array();
    if (!isset($question->options->questions)) {
        $errors['questiontext'] = get_string('questionsmissing', 'qtype_clozemix');
    } else {
        $subquestions = fullclone($question->options->questions);
        if (count($subquestions)) {
            $sub = 1;
            foreach ($subquestions as $subquestion) {
                $prefix = 'sub_'.$sub.'_';
                $answercount = 0;
                $maxgrade = false;
                $maxfraction = -1;

                foreach ($subquestion->answer as $key => $answer) {
                    if (is_array($answer)) {
                        $answer = $answer['text'];
                    }
                    $trimmedanswer = trim($answer);
                    if ($trimmedanswer !== '') {
                        $answercount++;
                        if ($subquestion->qtype == 'numerical' &&
                                !(qtype_numerical::is_valid_number($trimmedanswer) || $trimmedanswer == '*')) {
                            $errors[$prefix.'answer['.$key.']'] =
                                    get_string('answermustbenumberorstar', 'qtype_numerical');
                        }
                        if ($subquestion->fraction[$key] == 1) {
                            $maxgrade = true;
                        }
                        if ($subquestion->fraction[$key] > $maxfraction) {
                            $maxfraction = $subquestion->fraction[$key];
                        }
                        // For 'multiresponse' we are OK if there is at least one fraction > 0.
                        if ($subquestion->qtype == 'multichoice' && $subquestion->single == 0 &&
                            $subquestion->fraction[$key] > 0) {
                            $maxgrade = true;
                        }
                    }
                }
                if ($subquestion->qtype == 'multichoice' && $answercount < 2) {
                    $errors[$prefix.'answer[0]'] = get_string('notenoughanswers', 'qtype_multichoice', 2);
                } else if ($answercount == 0) {
                    $errors[$prefix.'answer[0]'] = get_string('notenoughanswers', 'question', 1);
                }
                if ($maxgrade == false) {
                    $errors[$prefix.'fraction[0]'] = get_string('fractionsnomax', 'question');
                }
                $sub++;
            }
        } else {
            $errors['questiontext'] = get_string('questionsmissing', 'qtype_clozemix');
        }
    }
    // Surface the errors collected by the parser for blocks that clearly try
    // to define an answer but are invalid.
    if (!empty($question->parseerrors)) {
        $parseerror = implode(' ', $question->parseerrors);
        if (isset($errors['questiontext'])) {
            $errors['questiontext'] .= ' ' . $parseerror;
        } else {
            $errors['questiontext'] = $parseerror;
        }
    }
    return $errors;
}
