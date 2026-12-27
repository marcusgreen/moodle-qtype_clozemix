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
 * Strings for component 'qtype_clozemix', language 'en', branch 'MOODLE_20_STABLE'
 *
 * @package    qtype
 * @subpackage clozemix
 * @copyright  1999 onwards Martin Dougiamas  {@link http://moodle.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['clozecatchall'] = 'Catch-all answer (*)';
$string['clozedlgadd'] = 'Add an answer';
$string['clozedlganswer'] = 'Answer {$a}';
$string['clozedlgauto'] = 'Automatic';
$string['clozedlgcorrect'] = 'Correct (100%)';
$string['clozedlgcustom'] = 'Other %';
$string['clozedlgcustomgrade'] = 'Grade in percent (-100 to 100)';
$string['clozedlgeditgap'] = 'Edit gap';
$string['clozedlgerrbrace'] = 'The simple syntax does not allow { in answers or feedback. Choose the classic syntax instead.';
$string['clozedlgerrclassicdisplay'] = 'Gap width and placeholder text need the simple syntax.';
$string['clozedlgerremptyanswer'] = 'An answer with feedback must not be empty.';
$string['clozedlgerrgrade'] = 'A custom grade must be a number between -100 and 100.';
$string['clozedlgerrmarks'] = 'Marks must be a whole number.';
$string['clozedlgerrnoanswers'] = 'Enter at least one answer.';
$string['clozedlgerrnocorrect'] = 'At least one answer must be correct (100%; any positive grade for multiple response).';
$string['clozedlgerrnumeric'] = 'Numerical answers must be a number or *.';
$string['clozedlgerrplaceholder'] = 'Placeholder text can be at most 100 characters and cannot contain { or }.';
$string['clozedlgerrsize'] = 'The gap width must be a whole number from 1 to 100.';
$string['clozedlgerrtolerance'] = 'The tolerance must be a positive number.';
$string['clozedlgerrtwochoices'] = 'Multiple choice and multiple response need at least two answers.';
$string['clozedlggaphelp'] = 'Insert a gap at the cursor, or edit the gap the cursor is in (Alt+Enter)';
$string['clozedlghalf'] = '50%';
$string['clozedlgincorrect'] = 'Incorrect (0%)';
$string['clozedlginsert'] = 'Insert';
$string['clozedlginsertgap'] = 'Insert gap';
$string['clozedlglayout'] = 'Layout';
$string['clozedlglayoutdropdown'] = 'Drop-down menu';
$string['clozedlglayouthorizontal'] = 'Horizontal';
$string['clozedlglayoutvertical'] = 'Vertical';
$string['clozedlgmarks'] = 'Marks';
$string['clozedlgpreview'] = 'Result';
$string['clozedlgsyntax'] = 'Syntax';
$string['clozedlgsyntaxclassic'] = 'Classic ({1:MC:=A~B})';
$string['clozedlgsyntaxsimple'] = 'Simple ({A | B})';
$string['clozedlgtolerance'] = 'Tolerance (±)';
$string['clozedlgtype'] = 'Type';
$string['clozedlgtypemc'] = 'Multiple choice (one answer)';
$string['clozedlgtypemr'] = 'Multiple response (checkboxes)';
$string['clozedlgtypenum'] = 'Numerical';
$string['clozedlgtypesa'] = 'Short answer';
$string['clozedlgunreadable'] = 'The gap at the cursor could not be read. Fix the underlined errors, or edit it by hand.';
$string['clozedlgupdate'] = 'Update';
$string['clozegapwidth'] = 'Gap width';
$string['clozegapwidthchars'] = '{$a} characters';
$string['clozehtmleditor'] = 'Rich-text (HTML) editor';
$string['clozeerrcommas'] = 'Answers look comma-separated. Use | between answers (simple syntax) or ~ (classic syntax).';
$string['clozeerrconflict'] = 'Conflicting or duplicated keywords.';
$string['clozeerremptyanswer'] = 'Empty answer.';
$string['clozeerrplaceholder'] = 'Placeholder text needs closing double quotes and 1 to 100 characters.';
$string['clozeerrsize'] = 'The gap width (size) must be a whole number from 1 to 100.';
$string['clozeerrtypecode'] = 'Unknown classic type code.';
$string['clozeerrunclosed'] = 'Unclosed { — this block has no closing brace.';
$string['clozeerrunknownkw'] = 'Unknown keyword.';
$string['clozefrcorrect'] = 'Fully correct answer (=)';
$string['clozefrnegative'] = 'Negative credit, e.g. -25%';
$string['clozefrpercent'] = 'Partial credit, e.g. 50%';
$string['clozefeedback'] = 'Per-answer feedback (#...)';
$string['clozekwcase'] = 'Case-sensitive short answer';
$string['clozekwcheckboxes'] = 'Multi-response: several answers can be selected';
$string['clozekwdropdown'] = 'Drop-down menu in the text (default)';
$string['clozekwhorizontal'] = 'Horizontal list of choices';
$string['clozekwmc'] = 'Multiple choice, single answer';
$string['clozekwnum'] = 'Numerical answer';
$string['clozekwplaceholder'] = 'Hint text shown in the empty answer box, e.g. placeholder "one word"';
$string['clozekwpts'] = 'Marks for this sub-question (e.g. 2 pts:)';
$string['clozeplaceholder'] = 'Placeholder text';
$string['clozesourceeditor'] = 'Cloze source editor (CodeMirror)';
$string['clozekwsa'] = 'Short answer (all answers correct by default)';
$string['clozekwshuffled'] = 'Shuffle the choices';
$string['clozekwsize'] = 'Width of the answer box in characters, e.g. size 20 (text and numerical gaps)';
$string['clozekwvertical'] = 'Vertical list of choices';
$string['clozetmplclassic'] = 'New block in classic syntax';
$string['clozetmplcheckboxes'] = 'New multi-response block';
$string['clozetmplmc'] = 'New multiple-choice block (first answer correct)';
$string['clozetmplpts'] = 'New block worth 2 marks';
$string['clozetmplsa'] = 'New short-answer block';
$string['clozetolerance'] = 'Accepted error, e.g. ±0.5';
$string['clozetypemc'] = 'Classic: multiple choice drop-down';
$string['clozetypemch'] = 'Classic: multiple choice horizontal';
$string['clozetypemchs'] = 'Classic: multiple choice horizontal shuffled';
$string['clozetypemcv'] = 'Classic: multiple choice vertical';
$string['clozetypemcvs'] = 'Classic: multiple choice vertical shuffled';
$string['clozetypemcs'] = 'Classic: multiple choice shuffled';
$string['clozetypemr'] = 'Classic: multi-response';
$string['clozetypemrh'] = 'Classic: multi-response horizontal';
$string['clozetypemrhs'] = 'Classic: multi-response horizontal shuffled';
$string['clozetypemrs'] = 'Classic: multi-response shuffled';
$string['clozetypenumerical'] = 'Classic: numerical';
$string['clozetypesa'] = 'Classic: short answer';
$string['clozetypesac'] = 'Classic: short answer, case-sensitive';
$string['confirmquestionsaveasedited'] = 'I confirm that I want the question to be saved as edited';
$string['confirmsave'] = 'Confirm then save {$a}';
$string['correctanswer'] = 'Correct answer';
$string['correctanswerandfeedback'] = 'Correct answer and feedback';
$string['corruptedquestion'] = 'This question is corrupted and contains subquestions that are not present in your system.';
$string['decodeverifyquestiontext'] = 'Decode and verify the question text';
$string['invalidclozemixquestion'] = 'Invalid Cloze mix question ({$a}).';
$string['layout'] = 'Layout';
$string['layouthorizontal'] = 'Horizontal row of radio-buttons';
$string['layoutmultiple_horizontal'] = 'Horizontal row of checkboxes';
$string['layoutmultiple_vertical'] = 'Vertical column of checkboxes';
$string['layoutselectinline'] = 'Drop-down menu in-line in the text';
$string['layoutundefined'] = 'Undefined layout';
$string['layoutvertical'] = 'Vertical column of radio buttons';
$string['missingsubquestion'] = 'This subquestion is missing from your system and cannot be displayed.';
$string['multichoicex'] = 'Multiple choice {$a}';
$string['nooptionsforsubquestion'] = 'Unable to get options for question part # {$a->sub} (question->id={$a->id})';
$string['noquestions'] = 'The Cloze mix question "<strong>{$a}</strong>" does not contain any question';
$string['pleaseananswerallparts'] = 'Please answer all parts of the question.';
$string['pluginname'] = 'Cloze mix';
$string['pluginname_help'] = 'Cloze mix questions consist of a passage of text with questions such as multiple-choice and short answer embedded within it.';
$string['pluginname_link'] = 'question/type/clozemix';
$string['pluginnameadding'] = 'Adding a Cloze mix question';
$string['pluginnameediting'] = 'Editing a Cloze mix question';
$string['pluginnamesummary'] = 'Questions of this type are very flexible: a passage of text with embedded multiple-choice, short answer and numerical questions. Each gap is a full sub-question and the question mark is the sum of the sub-question marks.';
$string['privacy:metadata'] = 'The Cloze mix question type plugin does not store any personal data.';
$string['qtypenotrecognized'] = 'Question type {$a} not recognised';
$string['questiondefinition'] = 'Question definition';
$string['questiondeleted'] = 'Question deleted';
$string['questioninquiz'] = '

<ul>
  <li>add or delete questions, </li>
  <li>change the questions order in the text,</li>
  <li>change their question type (numerical, shortanswer, multiple choice). </li></ul>
';
$string['questionsadded'] = 'Question added';
$string['questionsless'] = '{$a} question(s) less than in the Cloze mix question stored in the database';
$string['questionsmissing'] = 'The question text must include at least one embedded answer.';
$string['questionsmore'] = '{$a} question(s) more than in the Cloze mix question stored in the database';
$string['questionnotfound'] = 'Unable to find question of question part #{$a}';
$string['questionsaveasedited'] = 'The question will be saved as edited';
$string['questiontypechanged'] = 'Question type changed';
$string['questiontypechangedcomment'] = 'At least one question type has been changed.<br />Did you add, delete or move a question?<br />Look ahead.';
$string['questionusedinquiz'] = 'This question is used in {$a->nb_of_quiz} quiz(s), total attempt(s) : {$a->nb_of_attempts} ';
$string['questiontext'] = 'Question text';
$string['questiontext_help'] = '
<p>The question text opens in the rich-text (HTML) editor. Use the <strong>Cloze source editor (CodeMirror)</strong> button above the field to switch to the source view — both views edit the same text, and you can switch back at any time. In the source view, type any HTML markup by hand.</p>
<ul>
<li>Type <strong>{</strong> to insert a block template, then press <strong>Tab</strong> to jump from one answer tab-stop to the next.</li>
<li>Inside a block, suggestions offer the <strong>keywords</strong> (sa, num, mc, case, shuffled, vertical, horizontal, dropdown, checkboxes — any letter case), <strong>classic type codes</strong> after {1:, and per-answer <strong>fractions</strong> (=, 50%, -25%), <strong>*</strong> catch-all, <strong>#</strong> feedback and <strong>±</strong> tolerance. Press <strong>Ctrl+Space</strong> to show suggestions and <strong>Tab</strong> to accept.</li>
<li>Hover over a keyword or classic type code (e.g. case, MCVS) to see what it does.</li>
<li>Underlined text is likely a mistake (red for definite syntax errors: unclosed {, unknown or conflicting keywords, empty answer, answers separated by commas instead of |; yellow if it may be intentional) — hover it for details. These checks are advisory; saving still validates on the server.</li>
</ul>';
$string['regradeissuenumsubquestionschanged'] = 'The number of embedded sub-questions in the question has changed.';
$string['simplebadblock'] = 'The text "{$a}" is not a valid embedded answer. Please check the syntax.';
$string['simplebadplaceholder'] = 'Placeholder text must be written in double quotes, for example placeholder "one word", and be 1 to 100 characters long.';
$string['simplebadsize'] = 'The gap width (size) must be a whole number from 1 to 100.';
$string['simpleconflictingkeywords'] = 'The keywords "{$a}" cannot be combined in one embedded answer.';
$string['simpleunknownkeyword'] = 'Unknown keyword "{$a}" in the embedded answer. Valid keywords are: case, checkboxes, dropdown, horizontal, mc, num, sa, shuffled and vertical, plus size N and placeholder "text".';
$string['storedqtype'] = 'Stored question type {$a}';
$string['subqresponse'] = 'part {$a->i}: {$a->response}';
$string['unknownquestiontypeofsubquestion'] = 'Unknown question type: {$a->type} of question part # {$a->sub}';
$string['warningquestionmodified'] = '<b>WARNING</b>';
$string['youshouldnot'] = '<b>YOU SHOULD NOT</b>';
