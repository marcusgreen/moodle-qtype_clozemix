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

namespace qtype_clozemix;

use PHPUnit\Framework\Attributes\DataProvider;
use qtype_clozemix;
use qtype_clozemix_edit_form;
use qtype_multichoice_base;
use question_bank;
use stdClass;
use test_question_maker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/clozemix/questiontype.php');
require_once($CFG->dirroot . '/question/type/edit_question_form.php');
require_once($CFG->dirroot . '/question/type/clozemix/edit_clozemix_form.php');


/**
 * Unit tests for the clozemix question definition class.
 *
 * @package   qtype_clozemix
 * @copyright 2011 The Open University
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_clozemix
 * @covers \qtype_clozemix::get_question_options
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\qtype_clozemix::class)]
#[\PHPUnit\Framework\Attributes\CoversMethod(\qtype_clozemix::class, 'get_question_options')]
final class question_type_test extends \advanced_testcase {
    /** @var qtype_clozemix instance of the question type class to test. */
    protected $qtype;

    protected function setUp(): void {
        parent::setUp();
        $this->qtype = new qtype_clozemix();
    }

    protected function tearDown(): void {
        $this->qtype = null;
        parent::tearDown();
    }

    protected function get_test_question_data() {
        global $USER;
        $q = new \stdClass();
        $q->id = 0;
        $q->name = 'Simple clozemix';
        $q->category = 0;
        $q->contextid = 0;
        $q->parent = 0;
        $q->questiontext =
                'Complete this opening line of verse: "The {#1} and the {#2} went to sea".';
        $q->questiontextformat = FORMAT_HTML;
        $q->generalfeedback = 'Generalfeedback: It\'s from "The Owl and the Pussy-cat" by Lear: ' .
                '"The owl and the pussycat went to see';
        $q->generalfeedbackformat = FORMAT_HTML;
        $q->defaultmark = 2;
        $q->penalty = 0.3333333;
        $q->status = \core_question\local\bank\question_version_status::QUESTION_STATUS_READY;
        $q->versionid = 0;
        $q->version = 1;
        $q->questionbankentryid = 0;
        $q->length = 1;
        $q->stamp = make_unique_id_code();
        $q->timecreated = time();
        $q->timemodified = time();
        $q->createdby = $USER->id;
        $q->modifiedby = $USER->id;
        $q->options = new stdClass();

        $sadata = new \stdClass();
        $sadata->id = 1;
        $sadata->qtype = 'shortanswer';
        $sadata->defaultmark = 1;
        $sadata->options = new stdClass();
        $sadata->options->usecase = true;
        $sadata->options->answers[1] = (object) array('answer' => 'Bow-wow', 'fraction' => 0);
        $sadata->options->answers[2] = (object) array('answer' => 'Wiggly worm', 'fraction' => 0);
        $sadata->options->answers[3] = (object) array('answer' => 'Pussy-cat', 'fraction' => 1);

        $mcdata = new \stdClass();
        $mcdata->id = 1;
        $mcdata->qtype = 'multichoice';
        $mcdata->defaultmark = 1;
        $mcdata->options = new stdClass();
        $mcdata->options->single = true;
        $mcdata->options->answers[1] = (object) array('answer' => 'Dog', 'fraction' => 0);
        $mcdata->options->answers[2] = (object) array('answer' => 'Owl', 'fraction' => 1);
        $mcdata->options->answers[3] = (object) array('answer' => '*', 'fraction' => 0);

        $q->options->questions = array(
            1 => $sadata,
            2 => $mcdata,
        );

        return $q;
    }

    public function test_name(): void {
        $this->assertEquals($this->qtype->name(), 'clozemix');
    }

    public function test_can_analyse_responses(): void {
        $this->assertFalse($this->qtype->can_analyse_responses());
    }

    public function test_get_random_guess_score(): void {
        $q = test_question_maker::get_question_data('clozemix', 'twosubq');
        $this->assertEqualsWithDelta(0.1666667, $this->qtype->get_random_guess_score($q), 0.0000001);
    }

    public function test_get_random_guess_score_with_missing_subquestion(): void {
        global $DB;
        $this->resetAfterTest();

        // Create a question referring to a subquesion that has got lost (which happens some time).
        /** @var \core_question_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category();
        $question = $generator->create_question('clozemix', 'twosubq', ['category' => $category->id]);
        // Add a non-existent subquestion id to the list.
        $sequence = $DB->get_field('question_clozemix', 'sequence', ['question' => $question->id], MUST_EXIST);
        $DB->set_field('question_clozemix', 'sequence', $sequence . ',-1', ['question' => $question->id]);

        // Verify that computing the random guess score does not give an error.
        $questiondata = question_bank::load_question_data($question->id);
        $this->assertEqualsWithDelta(0.1666667, $this->qtype->get_random_guess_score($questiondata), 0.0000001);
    }

    public function test_get_random_guess_score_with_all_missing_subquestions(): void {
        $this->resetAfterTest();

        // Create a question where all subquestions are missing.
        $questiondata = test_question_maker::get_question_data('clozemix', 'twosubq');
        foreach ($questiondata->options->questions as $subq) {
            $subq->qtype = 'subquestion_replacement';
        }

        // Verify that computing the random guess score does not give an error.
        $this->assertNull($this->qtype->get_random_guess_score($questiondata));
    }

    public function test_load_question(): void {
        $this->resetAfterTest();

        $syscontext = \context_system::instance();
        /** @var \core_question_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $syscontext->id]);

        $fromform = \test_question_maker::get_question_form_data('clozemix');
        $fromform->category = $category->id . ',' . $syscontext->id;

        $question = new \stdClass();
        $question->category = $category->id;
        $question->qtype = 'clozemix';
        $question->createdby = 0;

        // Note, $question gets modified during save because of the way subquestions
        // are extracted.
        $question = $this->qtype->save_question($question, $fromform);

        $questiondata = question_bank::load_question_data($question->id);

        $this->assertEquals(['id', 'category', 'parent', 'name', 'questiontext', 'questiontextformat',
                'generalfeedback', 'generalfeedbackformat', 'defaultmark', 'penalty', 'qtype',
                'length', 'stamp', 'timecreated', 'timemodified', 'createdby', 'modifiedby', 'idnumber', 'contextid',
                'status', 'versionid', 'version', 'questionbankentryid', 'categoryobject', 'options', 'hints'],
                array_keys(get_object_vars($questiondata)));
        $this->assertEquals($category->id, $questiondata->category);
        $this->assertEquals(0, $questiondata->parent);
        $this->assertEquals($fromform->name, $questiondata->name);
        $this->assertEquals($fromform->questiontext, $questiondata->questiontext);
        $this->assertEquals($fromform->questiontextformat, $questiondata->questiontextformat);
        $this->assertEquals($fromform->generalfeedback['text'], $questiondata->generalfeedback);
        $this->assertEquals($fromform->generalfeedback['format'], $questiondata->generalfeedbackformat);
        $this->assertEquals($fromform->defaultmark, $questiondata->defaultmark);
        $this->assertEquals(0, $questiondata->penalty);
        $this->assertEquals('clozemix', $questiondata->qtype);
        $this->assertEquals(1, $questiondata->length);
        $this->assertEquals(\core_question\local\bank\question_version_status::QUESTION_STATUS_READY, $questiondata->status);
        $this->assertEquals($question->createdby, $questiondata->createdby);
        $this->assertEquals($question->createdby, $questiondata->modifiedby);
        $this->assertEquals('', $questiondata->idnumber);
        $this->assertEquals($category->contextid, $questiondata->contextid);

        // Build the expected hint base.
        $hintbase = [
            'questionid' => $questiondata->id,
            'shownumcorrect' => 0,
            'clearwrong' => 0,
            'options' => null];
        $expectedhints = [];
        foreach ($fromform->hint as $key => $value) {
            $hint = $hintbase + [
                'hint' => $value['text'],
                'hintformat' => $value['format'],
            ];
            $expectedhints[] = (object)$hint;
        }
        // Need to get rid of ids.
        $gothints = array_map(function($hint) {
            unset($hint->id);
            return $hint;
        }, $questiondata->hints);
        // Compare hints.
        $this->assertEquals($expectedhints, array_values($gothints));

        // Options.
        $this->assertEquals(['answers', 'questions'], array_keys(get_object_vars($questiondata->options)));
        $this->assertEquals(count($fromform->options->questions), count($questiondata->options->questions));

        // Option answers.
        $this->assertEquals([], $questiondata->options->answers);

        // Build the expected questions. We aren't going deeper to subquestion answers, options... that's another qtype job.
        $expectedquestions = [];
        foreach ($fromform->options->questions as $key => $value) {
            $question = [
                'id' => $value->id,
                'category' => $category->id,
                'parent' => $questiondata->id,
                'name' => $value->name,
                'questiontext' => $value->questiontext,
                'questiontextformat' => $value->questiontextformat,
                'generalfeedback' => $value->generalfeedback,
                'generalfeedbackformat' => $value->generalfeedbackformat,
                'defaultmark' => (float) $value->defaultmark,
                'penalty' => (float)$value->penalty,
                'qtype' => $value->qtype,
                'length' => $value->length,
                'stamp' => $value->stamp,
                'timecreated' => $value->timecreated,
                'timemodified' => $value->timemodified,
                'createdby' => $value->createdby,
                'modifiedby' => $value->modifiedby,
            ];
            $expectedquestions[] = (object)$question;
        }
        // Need to get rid of (version, idnumber, options, hints, maxmark). They are missing @ fromform.
        $gotquestions = array_map(function($question) {
                $question->id = (int) $question->id;
                $question->category = (int) $question->category;
                $question->defaultmark = (float) $question->defaultmark;
                $question->penalty = (float) $question->penalty;
                $question->length = (int) $question->length;
                $question->timecreated = (int) $question->timecreated;
                $question->timemodified = (int) $question->timemodified;
                $question->createdby = (int) $question->createdby;
                $question->modifiedby = (int) $question->modifiedby;
                unset($question->idnumber);
                unset($question->options);
                unset($question->hints);
                unset($question->maxmark);
                return $question;
        }, $questiondata->options->questions);
        // Compare questions.
        $this->assertEquals($expectedquestions, array_values($gotquestions));
    }

    public function test_question_saving_twosubq(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        $questiondata = \test_question_maker::get_question_data('clozemix');

        $formdata = \test_question_maker::get_question_form_data('clozemix');

        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $generator->create_question_category(array());

        $formdata->category = "{$cat->id},{$cat->contextid}";
        qtype_clozemix_edit_form::mock_submit((array)$formdata);

        $form = \qtype_clozemix_test_helper::get_question_editing_form($cat, $questiondata);

        $this->assertTrue($form->is_validated());

        $fromform = $form->get_data();
        // Create a new question version with the form submission.
        unset($questiondata->id);
        $returnedfromsave = $this->qtype->save_question($questiondata, $fromform);
        $actualquestionsdata = question_load_questions(array($returnedfromsave->id));
        $actualquestiondata = end($actualquestionsdata);

        foreach ($questiondata as $property => $value) {
            if (!in_array($property, ['id', 'timemodified', 'timecreated', 'options', 'hints', 'stamp',
                'idnumber', 'version', 'versionid', 'questionbankentryid', 'contextid', 'category', 'status'])) {
                $this->assertEquals($value, $actualquestiondata->$property);
            }
        }

        foreach ($questiondata->options as $optionname => $value) {
            if ($optionname != 'questions') {
                $this->assertEquals($value, $actualquestiondata->options->$optionname);
            }
        }

        foreach ($questiondata->hints as $hint) {
            $actualhint = array_shift($actualquestiondata->hints);
            foreach ($hint as $property => $value) {
                if (!in_array($property, array('id', 'questionid', 'options'))) {
                    $this->assertEquals($value, $actualhint->$property);
                }
            }
        }

        $this->assertObjectHasProperty('questions', $actualquestiondata->options);

        $subqpropstoignore =
            ['id', 'category', 'parent', 'contextid', 'question', 'options', 'stamp', 'timemodified',
                'timecreated', 'status', 'idnumber', 'version', 'versionid', 'questionbankentryid'];
        foreach ($questiondata->options->questions as $subqno => $subq) {
            $actualsubq = $actualquestiondata->options->questions[$subqno];
            foreach ($subq as $subqproperty => $subqvalue) {
                if (!in_array($subqproperty, $subqpropstoignore)) {
                    $this->assertEquals($subqvalue, $actualsubq->$subqproperty);
                }
            }
            foreach ($subq->options as $optionname => $value) {
                if (!in_array($optionname, array('answers'))) {
                    $this->assertEquals($value, $actualsubq->options->$optionname);
                }
            }
            foreach ($subq->options->answers as $answer) {
                $actualanswer = array_shift($actualsubq->options->answers);
                foreach ($answer as $ansproperty => $ansvalue) {
                    // These questions do not use 'answerformat', will ignore it.
                    if (!in_array($ansproperty, array('id', 'question', 'answerformat'))) {
                        $this->assertEquals($ansvalue, $actualanswer->$ansproperty);
                    }
                }
            }
        }
    }

    /**
     *  Verify that the multiplechoice variants parameters are correctly interpreted from
     *  the question text
     */
    public function test_questiontext_extraction_of_multiplechoice_subquestions_variants(): void {
        $questiontext = array();
        $questiontext['format'] = FORMAT_HTML;
        $questiontext['itemid'] = '';
        $questiontext['text'] = '<p>Match the following cities with the correct state:</p>
            <ul>
            <li>1 San Francisco:{1:MULTICHOICE:=California#OK~%33.33333%Ohio#Not really~Arizona#Wrong}</li>
            <li>2 Tucson:{1:MC:%0%California#Wrong~%33,33333%Ohio#Not really~=Arizona#OK}</li>
            <li>3 Los Angeles:{1:MULTICHOICE_S:=California#OK~%33.33333%Ohio#Not really~Arizona#Wrong}</li>
            <li>4 Phoenix:{1:MCS:%0%California#Wrong~%33,33333%Ohio#Not really~=Arizona#OK}</li>
            <li>5 San Francisco:{1:MULTICHOICE_H:=California#OK~%33.33333%Ohio#Not really~Arizona#Wrong}</li>
            <li>6 Tucson:{1:MCH:%0%California#Wrong~%33,33333%Ohio#Not really~=Arizona#OK}</li>
            <li>7 Los Angeles:{1:MULTICHOICE_HS:=California#OK~%33.33333%Ohio#Not really~Arizona#Wrong}</li>
            <li>8 Phoenix:{1:MCHS:%0%California#Wrong~%33,33333%Ohio#Not really~=Arizona#OK}</li>
            <li>9 San Francisco:{1:MULTICHOICE_V:=California#OK~%33.33333%Ohio#Not really~Arizona#Wrong}</li>
            <li>10 Tucson:{1:MCV:%0%California#Wrong~%33,33333%Ohio#Not really~=Arizona#OK}</li>
            <li>11 Los Angeles:{1:MULTICHOICE_VS:=California#OK~%33.33333%Ohio#Not really~Arizona#Wrong}</li>
            <li>12 Phoenix:{1:MCVS:%0%California#Wrong~%33,33333%Ohio#Not really~=Arizona#OK}</li>
            </ul>';

        $q = qtype_clozemix_extract_question($questiontext);
        foreach ($q->options->questions as $key => $sub) {
            $this->assertSame($sub->qtype, 'multichoice');
            if ($key == 1 || $key == 2 || $key == 5 || $key == 6 || $key == 9 || $key == 10) {
                $this->assertSame($sub->shuffleanswers, 0);
            } else {
                $this->assertSame($sub->shuffleanswers, 1);
            }
            if ($key == 1 || $key == 2 || $key == 3 || $key == 4) {
                $this->assertSame($sub->layout, qtype_multichoice_base::LAYOUT_DROPDOWN);
            } else if ($key == 5 || $key == 6 || $key == 7 || $key == 8) {
                $this->assertSame($sub->layout, qtype_multichoice_base::LAYOUT_HORIZONTAL);
            } else if ($key == 9 || $key == 10 || $key == 11 || $key == 12) {
                $this->assertSame($sub->layout, qtype_multichoice_base::LAYOUT_VERTICAL);
            }
            foreach ($sub->feedback as $key => $feedback) {
                if ($feedback['text'] === 'OK') {
                    $this->assertEquals(1, $sub->fraction[$key]);
                } else if ($feedback['text'] === 'Wrong') {
                    $this->assertEquals(0, $sub->fraction[$key]);
                } else {
                    $this->assertEquals('Not really', $feedback['text']);
                    $this->assertEquals(0.3333333, $sub->fraction[$key]);
                }
            }
        }
    }

    /**
     * Run asserts for each cloze question.
     *
     * @dataProvider provider_qtype_clozemix_extract_questions
     * @param string $text
     * @param int $format
     * @param array $answers
     * @param array $fractions
     * @param array $feedback
     * @param array $tolerance
     */
    #[DataProvider('provider_qtype_clozemix_extract_questions')]
    public function test_qtype_clozemix_extract_question(
        string $text,
        int $format,
        array $answers,
        array $fractions,
        array $feedback,
        array $tolerance
    ): void {
        $textskeleton = 'Test sentence for cloze question #no #cloze in a question.';
        $questiontext = [
            'format' => $format ?? FORMAT_MOODLE,
            'id' => '',
            'text' => str_replace('#cloze', $text, $textskeleton),
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $sub = reset($q->options->questions);
        $this->assertEquals(count($sub->answer), count($answers));
        foreach ($sub->answer as $k => $answer) {
            // All questions with selections have an answer array with text, format, id.
            // The shorttext question type has the plain answer value and no array.
            $answertext = is_array($answer) ? $answer['text'] : $answer;
            $this->assertEquals($answertext, $answers[$k]);
            $this->assertEquals($sub->fraction[$k], $fractions[$k]);
        }
        if (!empty($feedback)) {
            foreach ($feedback as $k => $feedbackitem) {
                $this->assertEquals($feedbackitem, $sub->feedback[$k]['text']);
            }
        }
        if (!empty($tolerance)) {
            foreach ($tolerance as $k => $toleranceitem) {
                $this->assertEquals($toleranceitem, $sub->tolerance[$k]);
            }
        }
    }

    /**
     * Test data for various cloze questions.
     * @return \Generator
     */
    public static function provider_qtype_clozemix_extract_questions(): \Generator {
        yield '#1' => [
            'text' => '{1:MULTIRESPONSE:=&&~|~=||}',
            'format' => (int)FORMAT_MOODLE,
            'answers' => ['&&', '|', '||'],
            'fractions' => [0.5, -0.5, 0.5],
            'feedback' => [],
            'tolerance' => [],
        ];
        yield '#2' => [
            'text' => '{1:MULTICHOICE_V:=\\(\\frac{1\\}{2\\}\\)~\\(\\frac{2\\}{3\\}\\)}',
            'format' => (int)FORMAT_MOODLE,
            'answers' => ['\\(\\frac{1}{2}\\)', '\\(\\frac{2}{3}\\)'],
            'fractions' => [1, 0],
            'feedback' => [],
            'tolerance' => [],
        ];
        yield '#3' => [
            'text' => '{1:MULTICHOICE:Wrong answer#Feedback for this wrong answer'
                        . '~Another wrong answer#Feedback for the other wrong answer'
                        . '~=Correct answer#Feedback for correct answer'
                        . '~%50%Answer that gives half the credit#Feedback for half credit answer}',
            'format' => (int)FORMAT_MOODLE,
            'answers' => ['Wrong answer', 'Another wrong answer', 'Correct answer', 'Answer that gives half the credit'],
            'fractions' => [0, 0, 1, 0.5],
            'feedback' => [
                'Feedback for this wrong answer',
                'Feedback for the other wrong answer',
                'Feedback for correct answer',
                'Feedback for half credit answer',
            ],
            'tolerance' => [],
        ];
        yield '#4' => [
            'text' =>
                '{1:MCV:&nbsp; <img src="https://moodleformulas.org/pluginfile.php/11393/'
                . 'mod_folder/content/0/Public%20domain%20-%20Tunisia%20-%20200x114.jpg">&nbsp; Sousse, Tunisia &nbsp;'
                . '#That was the second'
                . '~&nbsp; <img src="https://moodleformulas.org/pluginfile.php/11393/'
                . 'mod_folder/content/0/Public%20domain%20-%20California%20-%20200x114.jpg">&nbsp; California, USA &nbsp;'
                . '#That was the third'
                . '~=&nbsp; <img src="https://moodleformulas.org/pluginfile.php/11393/'
                . 'mod_folder/content/0/Public%20domain%20-%20Crete%20-%20200x114.jpg">&nbsp; Crete, Greece &nbsp;'
                . '#Correct!'
                . '~%50%&nbsp; <img src="https://moodleformulas.org/pluginfile.php/11393/'
                . 'mod_folder/content/0/Public%20domain%20-%20Greece%20-%20200x114.jpg">&nbsp; Greece &nbsp;'
                . '#Yes but not close enough so you only get half the credit.}',
            'format' => (int)FORMAT_HTML,
            'answers' => [
                "\u{00A0} <img src=\"https://moodleformulas.org/pluginfile.php/11393/"
                    . 'mod_folder/content/0/Public%20domain%20-%20Tunisia%20-%20200x114.jpg">'
                    . "\u{00A0} Sousse, Tunisia \u{00A0}",
                "\u{00A0} <img src=\"https://moodleformulas.org/pluginfile.php/11393/"
                    . 'mod_folder/content/0/Public%20domain%20-%20California%20-%20200x114.jpg">'
                    . "\u{00A0} California, USA \u{00A0}",
                "\u{00A0} <img src=\"https://moodleformulas.org/pluginfile.php/11393/"
                    . "mod_folder/content/0/Public%20domain%20-%20Crete%20-%20200x114.jpg\">\u{00A0} Crete, Greece \u{00A0}",
                "\u{00A0} <img src=\"https://moodleformulas.org/pluginfile.php/11393/"
                    . "mod_folder/content/0/Public%20domain%20-%20Greece%20-%20200x114.jpg\">\u{00A0} Greece \u{00A0}",
            ],
            'fractions' => [0, 0, 1, 0.5],
            'feedback' => [
                'That was the second',
                'That was the third',
                'Correct!',
                'Yes but not close enough so you only get half the credit.',
            ],
            'tolerance' => [],
        ];
        yield '#5' => [
            'text' => '{1:SHORTANSWER:%100%4Zn + 10HNO₃ → 4Zn²⁺ + NH₄⁺ + 3H₂O~*}',
            'format' => (int)FORMAT_MOODLE,
            'answers' => ['4Zn + 10HNO₃ → 4Zn²⁺ + NH₄⁺ + 3H₂O', '*'],
            'fractions' => [1, 0],
            'feedback' => [],
            'tolerance' => [],
        ];
        yield '#6' => [
            'text' => '{5:NM:=703.7:0.1#Feedback for correct answer}',
            'format' => (int)FORMAT_MOODLE,
            'answers' => [703.7],
            'fractions' => [1],
            'feedback' => ['Feedback for correct answer'],
            'tolerance' => [0.1],
        ];
        yield '#7' => [
            'text' => '{1:SHORTANSWER:=C&#35;~*}',
            'format' => (int)FORMAT_MOODLE,
            'answers' => ['C#', '*'],
            'fractions' => [1, 0],
            'feedback' => [],
            'tolerance' => [],
        ];
        yield '#8' => [
            'text' => '{1:SHORTANSWER:=A#B~*}',
            'format' => (int)FORMAT_MOODLE,
            'answers' => ['A', '*'],
            'fractions' => [1, 0],
            'feedback' => ['B'],
            'tolerance' => [],
        ];
    }

    /**
     * Run asserts for each cloze question written with the simple syntax.
     *
     * @param string $text the block text
     * @param string $qtype expected sub-question type
     * @param int $defaultmark expected defaultmark
     * @param array $answers expected answers (strings, or arrays with a text key for multichoice)
     * @param array $fractions expected fractions
     * @param array $feedback expected feedback texts
     * @param array $tolerance expected tolerances
     * @param int|null $layout expected multichoice layout
     * @param int|null $single expected multichoice single setting
     * @param int|null $shuffleanswers expected multichoice shuffleanswers setting
     * @param int|null $usecase expected shortanswer case-sensitivity setting
     *
     * @dataProvider provider_qtype_clozemix_extract_questions_simple
     */
    #[DataProvider('provider_qtype_clozemix_extract_questions_simple')]
    public function test_qtype_clozemix_extract_question_simple(
        string $text,
        string $qtype,
        int $defaultmark,
        array $answers,
        array $fractions,
        array $feedback,
        array $tolerance = [],
        ?int $layout = null,
        ?int $single = null,
        ?int $shuffleanswers = null,
        ?int $usecase = null
    ): void {
        $textskeleton = 'Test sentence for cloze question #no #cloze in a question.';
        $questiontext = [
            'format' => (int)FORMAT_MOODLE,
            'id' => '',
            'text' => str_replace('#cloze', $text, $textskeleton),
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $this->assertEmpty($q->parseerrors);
        $sub = reset($q->options->questions);
        $this->assertSame($qtype, $sub->qtype);
        $this->assertEquals($defaultmark, $sub->defaultmark);
        $this->assertCount(count($answers), $sub->answer);
        foreach ($sub->answer as $k => $answer) {
            if (is_array($answer)) {
                $this->assertSame($answers[$k]['text'], $answer['text']);
            } else {
                $this->assertEquals($answers[$k], $answer);
            }
            $this->assertEquals($fractions[$k], $sub->fraction[$k]);
        }
        foreach ($sub->feedback as $k => $feedbackitem) {
            $this->assertSame($feedback[$k], $feedbackitem['text']);
        }
        if (!empty($tolerance)) {
            foreach ($tolerance as $k => $toleranceitem) {
                $this->assertEquals($toleranceitem, $sub->tolerance[$k]);
            }
        }
        if ($layout !== null) {
            $this->assertSame($layout, $sub->layout);
        }
        if ($single !== null) {
            $this->assertEquals($single, $sub->single);
        }
        if ($shuffleanswers !== null) {
            $this->assertEquals($shuffleanswers, $sub->shuffleanswers);
        }
        if ($usecase !== null) {
            $this->assertEquals($usecase, $sub->usecase);
        }
        // The parent question text contains the placeholder, the sub-question keeps the block verbatim.
        $this->assertStringContainsString('{#1}', $q->questiontext['text']);
        $this->assertSame($text, $sub->questiontext['text']);
    }

    /**
     * Test data for various cloze questions written with the simple syntax.
     * @return \Generator
     */
    public static function provider_qtype_clozemix_extract_questions_simple(): \Generator {
        yield '#1 single shortanswer' => [
            'text' => '{Paris}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['Paris'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [],
            'usecase' => 0,
        ];
        yield '#2 single numerical' => [
            'text' => '{42}',
            'qtype' => 'numerical',
            'defaultmark' => 1,
            'answers' => ['42'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [0],
        ];
        yield '#3 numerical with ± tolerance' => [
            'text' => '{42 ±0.5}',
            'qtype' => 'numerical',
            'defaultmark' => 1,
            'answers' => ['42'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [0.5],
        ];
        yield '#4 numerical with +- tolerance' => [
            'text' => '{42 +-0.5}',
            'qtype' => 'numerical',
            'defaultmark' => 1,
            'answers' => ['42'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [0.5],
        ];
        yield '#5 multichoice dropdown, first correct' => [
            'text' => '{Paris | Berlin | Madrid}',
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'answers' => [['text' => 'Paris'], ['text' => 'Berlin'], ['text' => 'Madrid']],
            'fractions' => [1, 0, 0],
            'feedback' => ['', '', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_DROPDOWN,
            'single' => 1,
            'shuffleanswers' => 0,
        ];
        yield '#6 with mark' => [
            'text' => '{2 pts: Paris | Berlin}',
            'qtype' => 'multichoice',
            'defaultmark' => 2,
            'answers' => [['text' => 'Paris'], ['text' => 'Berlin']],
            'fractions' => [1, 0],
            'feedback' => ['', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_DROPDOWN,
            'single' => 1,
            'shuffleanswers' => 0,
        ];
        yield '#7 points synonym without colon' => [
            'text' => '{3 points Paris | Berlin}',
            'qtype' => 'multichoice',
            'defaultmark' => 3,
            'answers' => [['text' => 'Paris'], ['text' => 'Berlin']],
            'fractions' => [1, 0],
            'feedback' => ['', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_DROPDOWN,
            'single' => 1,
            'shuffleanswers' => 0,
        ];
        yield '#8 sa keyword, all answers correct' => [
            'text' => '{sa: Paris | Vienna}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['Paris', 'Vienna'],
            'fractions' => [1, 1],
            'feedback' => ['', ''],
            'tolerance' => [],
            'usecase' => 0,
        ];
        yield '#9 case sensitive' => [
            'text' => '{case: Paris}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['Paris'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [],
            'usecase' => 1,
        ];
        yield '#10 mark and case' => [
            'text' => '{2 pts sa case: Paris | berlin}',
            'qtype' => 'shortanswer',
            'defaultmark' => 2,
            'answers' => ['Paris', 'berlin'],
            'fractions' => [1, 1],
            'feedback' => ['', ''],
            'tolerance' => [],
            'usecase' => 1,
        ];
        yield '#11 shuffled vertical multichoice' => [
            'text' => '{shuffled vertical: A | B | C}',
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'answers' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']],
            'fractions' => [1, 0, 0],
            'feedback' => ['', '', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_VERTICAL,
            'single' => 1,
            'shuffleanswers' => 1,
        ];
        yield '#12 horizontal multichoice' => [
            'text' => '{horizontal: A | B | C}',
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'answers' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']],
            'fractions' => [1, 0, 0],
            'feedback' => ['', '', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_HORIZONTAL,
            'single' => 1,
            'shuffleanswers' => 0,
        ];
        yield '#13 multiresponse, all correct by default' => [
            'text' => '{2 pts checkboxes: Apple | Banana | Cherry}',
            'qtype' => 'multichoice',
            'defaultmark' => 2,
            'answers' => [['text' => 'Apple'], ['text' => 'Banana'], ['text' => 'Cherry']],
            'fractions' => [1 / 3, 1 / 3, 1 / 3],
            'feedback' => ['', '', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_VERTICAL,
            'single' => 0,
            'shuffleanswers' => 0,
        ];
        yield '#14 multiresponse with explicit fractions' => [
            'text' => '{checkboxes: =Apple | Banana}',
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'answers' => [['text' => 'Apple'], ['text' => 'Banana']],
            'fractions' => [1, -1],
            'feedback' => ['', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_VERTICAL,
            'single' => 0,
            'shuffleanswers' => 0,
        ];
        yield '#15 multiresponse with explicit percentages' => [
            'text' => '{checkboxes: %50%Apple | %50%Banana | Cherry}',
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'answers' => [['text' => 'Apple'], ['text' => 'Banana'], ['text' => 'Cherry']],
            'fractions' => [0.5, 0.5, 0],
            'feedback' => ['', '', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_VERTICAL,
            'single' => 0,
            'shuffleanswers' => 0,
        ];
        yield '#16 time answer stays a shortanswer' => [
            'text' => '{10:30}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['10:30'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [],
            'usecase' => 0,
        ];
        yield '#17 feedback' => [
            'text' => '{Paris #the capital}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['Paris'],
            'fractions' => [1],
            'feedback' => ['the capital'],
            'tolerance' => [],
        ];
        yield '#18 partial credit with sa keyword' => [
            'text' => '{sa: %-25%Wrong #no | =Right}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['Wrong', 'Right'],
            'fractions' => [-0.25, 1],
            'feedback' => ['no', ''],
            'tolerance' => [],
        ];
        yield '#19 escaped pipe' => [
            'text' => '{rock\|roll | plain}',
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'answers' => [['text' => 'rock|roll'], ['text' => 'plain']],
            'fractions' => [1, 0],
            'feedback' => ['', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_DROPDOWN,
            'single' => 1,
            'shuffleanswers' => 0,
        ];
        yield '#20 escaped hash' => [
            'text' => '{A\#B}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['A#B'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [],
        ];
        yield '#21 wildcard catch-all with sa keyword' => [
            'text' => '{sa: Paris | *}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['Paris', '*'],
            'fractions' => [1, 0],
            'feedback' => ['', ''],
            'tolerance' => [],
        ];
        yield '#22 numerical with two correct answers' => [
            'text' => '{42 | 43}',
            'qtype' => 'numerical',
            'defaultmark' => 1,
            'answers' => ['42', '43'],
            'fractions' => [1, 1],
            'feedback' => ['', ''],
            'tolerance' => [0, 0],
        ];
        yield '#23 num keyword' => [
            'text' => '{num: 1.5}',
            'qtype' => 'numerical',
            'defaultmark' => 1,
            'answers' => ['1.5'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [0],
        ];
        yield '#24 html entity in answer' => [
            'text' => '{C&#35;}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['C#'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [],
        ];
        yield '#25 uppercase SA keyword' => [
            'text' => '{SA: Paris | Vienna}',
            'qtype' => 'shortanswer',
            'defaultmark' => 1,
            'answers' => ['Paris', 'Vienna'],
            'fractions' => [1, 1],
            'feedback' => ['', ''],
            'tolerance' => [],
            'usecase' => 0,
        ];
        yield '#26 mixed-case mark and keywords' => [
            'text' => '{2 Pts Sa Case: Paris}',
            'qtype' => 'shortanswer',
            'defaultmark' => 2,
            'answers' => ['Paris'],
            'fractions' => [1],
            'feedback' => [''],
            'tolerance' => [],
            'usecase' => 1,
        ];
        yield '#27 uppercase shuffled vertical keywords' => [
            'text' => '{SHUFFLED VERTICAL: A | B}',
            'qtype' => 'multichoice',
            'defaultmark' => 1,
            'answers' => [['text' => 'A'], ['text' => 'B']],
            'fractions' => [1, 0],
            'feedback' => ['', ''],
            'tolerance' => [],
            'layout' => qtype_multichoice_base::LAYOUT_VERTICAL,
            'single' => 1,
            'shuffleanswers' => 1,
        ];
    }

    /**
     * A block written with the classic syntax is parsed as such, even when its
     * answers contain characters of the simple syntax.
     */
    public function test_classic_syntax_precedence(): void {
        $questiontext = [
            'format' => (int)FORMAT_MOODLE,
            'id' => '',
            'text' => 'X {1:MC:Paris|Berlin} Y',
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $sub = reset($q->options->questions);
        $this->assertSame('multichoice', $sub->qtype);
        $this->assertCount(1, $sub->answer);
        $this->assertSame('Paris|Berlin', $sub->answer[0]['text']);
    }

    /**
     * Both syntaxes may be mixed in a single question text; sub-questions are
     * numbered in order of appearance.
     */
    public function test_mixed_syntax(): void {
        $questiontext = [
            'format' => (int)FORMAT_MOODLE,
            'id' => '',
            'text' => 'A {1:SA:=Apple} B {2 pts: Rome | Athens | Cairo} C {42} D',
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(3, $q->options->questions);
        $this->assertSame('A {#1} B {#2} C {#3} D', $q->questiontext['text']);
        $this->assertSame('shortanswer', $q->options->questions[1]->qtype);
        $this->assertSame('multichoice', $q->options->questions[2]->qtype);
        $this->assertEquals(2, $q->options->questions[2]->defaultmark);
        $this->assertSame('numerical', $q->options->questions[3]->qtype);
        $this->assertEquals(4, $q->defaultmark);
    }

    /**
     * Stray braces keep their legacy behaviour.
     */
    public function test_stray_braces(): void {
        // A stray "{" before a classic block: the block inside is still found.
        $questiontext = [
            'format' => (int)FORMAT_MOODLE,
            'id' => '',
            'text' => '{stray {1:SA:x}',
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $this->assertSame('shortanswer', $q->options->questions[1]->qtype);
        $this->assertSame('{stray {#1}', $q->questiontext['text']);

        // A closing brace right after a classic block stays literal.
        $questiontext['text'] = 'a {1:SA:a}b} c';
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $this->assertSame('a {#1}b} c', $q->questiontext['text']);

        // A literal placeholder in the text is not treated as an answer.
        $questiontext['text'] = 'a {#1} b';
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(0, $q->options->questions);
        $this->assertEmpty($q->parseerrors);
        $this->assertSame('a {#1} b', $q->questiontext['text']);

        // An unclosed "{" does not hide a classic block that follows.
        $questiontext['text'] = 'a { b {1:SA:x}';
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $this->assertSame('a { b {#1}', $q->questiontext['text']);
    }

    /**
     * Blocks using the gap width and placeholder keywords.
     *
     * @return array block => [expected qtype or null if invalid, size, placeholder, error fragment]
     */
    public static function gap_display_provider(): array {
        return [
            'placeholder' => ['{placeholder "one word": Paris}', 'shortanswer', null, 'one word', ''],
            'size' => ['{size 20: Paris}', 'shortanswer', 20, null, ''],
            'both with mark' => ['{2 pts size 8 placeholder "2 d.p.": 3.14 ±0.005}', 'numerical', 8, '2 d.p.', ''],
            'colon in text' => ['{placeholder "Time: hh:mm": 10:30}', 'shortanswer', null, 'Time: hh:mm', ''],
            'escaped quote' => ['{placeholder "say \"hi\"": hi}', 'shortanswer', null, 'say "hi"', ''],
            'curly quotes' => ['{placeholder “curly”: Paris}', 'shortanswer', null, 'curly', ''],
            'html entity quotes' => ['{placeholder &quot;ent&quot;: Paris}', 'shortanswer', null, 'ent', ''],
            'drop-down' => ['{placeholder "Choose": Paris | Berlin}', 'multichoice', null, 'Choose', ''],
            'old answer starting Size' => ['{Size: Large | Small}', 'multichoice', null, null, ''],
            'size 0' => ['{size 0: Paris}', null, null, null, 'from 1 to 100'],
            'size 101' => ['{size 101: Paris}', null, null, null, 'from 1 to 100'],
            'empty placeholder' => ['{placeholder "": Paris}', null, null, null, 'double quotes'],
            'unclosed placeholder' => ['{placeholder "abc: Paris}', null, null, null, 'double quotes'],
            'size on choices' => ['{size 5: Paris | Berlin}', null, null, null, 'size, mc'],
            'placeholder on radio buttons' => ['{vertical placeholder "x": A | B}', null, null, null, 'placeholder, vertical'],
            'placeholder on checkboxes' => ['{checkboxes placeholder "x": =A | B}', null, null, null, 'placeholder, checkboxes'],
            'size twice' => ['{size 5 size 6: x}', null, null, null, 'size, size'],
            'size without number' => ['{sa size: x}', null, null, null, 'Unknown keyword "size"'],
        ];
    }

    /**
     * The gap width and placeholder keywords are parsed and validated.
     *
     * @param string $block the block.
     * @param string|null $qtype expected sub-question type, or null if the block is invalid.
     * @param int|null $size expected width.
     * @param string|null $placeholder expected placeholder text.
     * @param string $error expected fragment of the error message.
     */
    #[DataProvider('gap_display_provider')]
    public function test_gap_display_keywords(
        string $block,
        ?string $qtype,
        ?int $size,
        ?string $placeholder,
        string $error
    ): void {
        $ok = qtype_clozemix_parse_simple_block($block, $wrapped, $message);
        if ($qtype === null) {
            $this->assertFalse($ok);
            $this->assertStringContainsString($error, (string)$message);
            return;
        }
        $this->assertTrue($ok, (string)$message);
        $this->assertSame($qtype, $wrapped->qtype);
        $this->assertSame(['size' => $size, 'placeholder' => $placeholder], qtype_clozemix_parse_gap_display($block));
    }

    /**
     * Gap width and placeholder text are read back from the saved block text
     * when the question is loaded.
     */
    public function test_gap_display_loaded_with_question(): void {
        $this->resetAfterTest();
        /** @var \core_question_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category([]);
        $saved = $generator->create_question('clozemix', 'twosubq', [
            'category' => $category->id,
            'questiontext' => ['text' => 'City: {size 12 placeholder "one word": Paris}, pick: '
                . '{placeholder "Choose": Rome | Oslo} and {1:SA:=Owl}.', 'format' => FORMAT_HTML],
        ]);

        $question = question_bank::load_question($saved->id);

        $this->assertSame([
            1 => ['size' => 12, 'placeholder' => 'one word'],
            2 => ['size' => null, 'placeholder' => 'Choose'],
            3 => ['size' => null, 'placeholder' => null],
        ], $question->gapdisplay);
    }

    /**
     * Tags of the multilang2 filter ({mlang en} ... {mlang}) are literal text,
     * not gaps, both in the question text and inside classic answers.
     */
    public function test_mlang_tags_are_not_gaps(): void {
        $questiontext = [
            'format' => (int)FORMAT_HTML,
            'id' => '',
            'text' => '<p>{mlang en}The capital is{mlang}{mlang de_ch}Die Hauptstadt ist{mlang}'
                . '{mlang other}?{mlang} {Paris | Berlin}.</p>',
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $this->assertSame('multichoice', $q->options->questions[1]->qtype);
        $this->assertSame('<p>{mlang en}The capital is{mlang}{mlang de_ch}Die Hauptstadt ist{mlang}'
            . '{mlang other}?{mlang} {#1}.</p>', $q->questiontext['text']);

        // Inside classic answers, escaped tags stay part of the answer text.
        $questiontext['text'] = 'Shape: {1:MC:={mlang de\}Zylinder{mlang\}~{mlang de\}Quader{mlang\}}';
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $this->assertSame('{mlang de}Zylinder{mlang}', $q->options->questions[1]->answer[0]['text']);
    }

    /**
     * The simple syntax is switched off with the plugin setting.
     */
    public function test_simple_syntax_setting_off(): void {
        $this->resetAfterTest();
        set_config('simple_syntax', 0, 'qtype_clozemix');

        $questiontext = [
            'format' => (int)FORMAT_MOODLE,
            'id' => '',
            'text' => 'The capital is {Paris | Berlin}.',
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(0, $q->options->questions);
        $this->assertSame('The capital is {Paris | Berlin}.', $q->questiontext['text']);

        // The classic syntax still works.
        $questiontext['text'] = 'The capital is {1:MC:=Paris~Berlin}.';
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);

        set_config('simple_syntax', 1, 'qtype_clozemix');

        $questiontext['text'] = 'The capital is {Paris | Berlin}.';
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
    }

    /**
     * Invalid simple syntax blocks are reported as validation errors.
     */
    public function test_simple_syntax_errors(): void {
        $cases = [
            // Unknown keyword mixed with a known one.
            ['x {case frobnicate: y} z', 'Unknown keyword "frobnicate"'],
            // Keywords are case-insensitive, so this is the same error.
            ['x {CASE FROBNICATE: y} z', 'Unknown keyword "frobnicate"'],
            // Conflicting layout keywords.
            ['x {vertical horizontal: A | B} z', 'cannot be combined'],
            // Conflicting type hints.
            ['x {sa num: 42} z', 'cannot be combined'],
            // Case keyword with a multichoice.
            ['x {case mc: A | B} z', 'cannot be combined'],
            // Empty item in a list of answers.
            ['x {Paris || Berlin} z', 'not a valid embedded answer'],
        ];
        foreach ($cases as $case) {
            $questiontext = [
                'format' => (int)FORMAT_MOODLE,
                'id' => '',
                'text' => $case[0],
            ];
            $q = qtype_clozemix_extract_question($questiontext);
            $errors = qtype_clozemix_validate_question($q);
            $this->assertStringContainsString($case[1], $errors['questiontext'], $case[0]);
        }
    }

    /**
     * Forcing the numerical type with non-numeric answers is a validation error.
     */
    public function test_simple_num_keyword_non_numeric(): void {
        $questiontext = [
            'format' => (int)FORMAT_MOODLE,
            'id' => '',
            'text' => 'x {num: hello} z',
        ];
        $q = qtype_clozemix_extract_question($questiontext);
        $this->assertCount(1, $q->options->questions);
        $sub = reset($q->options->questions);
        $this->assertSame('numerical', $sub->qtype);
        $errors = qtype_clozemix_validate_question($q);
        $this->assertArrayHasKey('sub_1_answer[0]', $errors);
    }

    /**
     * Saving a question written with the simple syntax and loading it back.
     */
    public function test_save_and_load_simple_syntax_question(): void {
        $this->resetAfterTest();

        $syscontext = \context_system::instance();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $syscontext->id]);

        $fromform = test_question_maker::get_question_form_data('clozemix', 'twosubq');
        $fromform->category = $category->id . ',' . $syscontext->id;
        $fromform->questiontext = [
            'text' => 'The {2 pts: Paris | Vienna | Berlin} and {42 ±0.5} went to sea.',
            'format' => FORMAT_HTML,
        ];

        $question = new \stdClass();
        $question->category = $category->id;
        $question->qtype = 'clozemix';
        $question->createdby = 0;

        $question = $this->qtype->save_question($question, $fromform);
        $this->assertNotEmpty($question->id);

        $questiondata = question_bank::load_question_data($question->id);
        $this->assertCount(2, $questiondata->options->questions);
        $sub1 = $questiondata->options->questions[1];
        $sub2 = $questiondata->options->questions[2];
        $this->assertSame('multichoice', $sub1->qtype);
        $this->assertEquals(2, $sub1->defaultmark);
        // The sub-question keeps the author's block verbatim.
        $this->assertSame('{2 pts: Paris | Vienna | Berlin}', $sub1->questiontext);
        $this->assertSame('numerical', $sub2->qtype);
        $this->assertEquals(3, $questiondata->defaultmark);
    }

    /**
     * Test get_question_options.
     */
    public function test_get_question_options(): void {
        global $DB;

        $this->resetAfterTest(true);

        $syscontext = \context_system::instance();
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $generator->create_question_category(['contextid' => $syscontext->id]);

        $fromform = test_question_maker::get_question_form_data('clozemix', 'twosubq');
        $fromform->category = $category->id . ',' . $syscontext->id;

        $question = new \stdClass();
        $question->category = $category->id;
        $question->qtype = 'clozemix';
        $question->createdby = 0;

        $question = $this->qtype->save_question($question, $fromform);
        $questiondata = question_bank::load_question_data($question->id);

        $questiontodeletekey = array_keys($questiondata->options->questions)[0];
        $questiontodelete = $questiondata->options->questions[$questiontodeletekey];

        $this->assertCount(2, $questiondata->options->questions);
        $this->assertEquals('shortanswer', $questiondata->options->questions[$questiontodeletekey]->qtype);

        // Forcibly delete a subquestion to ensure get_question_options replaces it.
        $DB->delete_records('question', ['id' => $questiontodelete->id]);
        $this->qtype->get_question_options($questiondata);

        $this->assertCount(2, $questiondata->options->questions);
        $this->assertEquals('subquestion_replacement', $questiondata->options->questions[$questiontodeletekey]->qtype);
    }

    /**
     * Saving a new version of the question should retain the original subquestion versions, with their own qtype data.
     */
    public function test_save_question_options(): void {
        global $DB;
        $this->resetAfterTest(true);
        $this->setAdminUser();

        /** @var \core_question_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $generator->create_question_category([]);
        $question = $generator->create_question('clozemix', 'twosubq', ['category' => $cat->id]);

        get_question_options($question);
        $originalsubq1 = reset($question->options->questions);
        $originalsubq2 = next($question->options->questions);

        // Assert that the original subquestions are the expected types, and they have options records.
        $this->assertEquals('shortanswer', $originalsubq1->qtype);
        $this->assertTrue($DB->record_exists('qtype_shortanswer_options', ['questionid' => $originalsubq1->id]));
        $this->assertEquals('multichoice', $originalsubq2->qtype);
        $this->assertTrue($DB->record_exists('qtype_multichoice_options', ['questionid' => $originalsubq2->id]));

        // Edit the question, replacing the subquestions with two new questions of different types.
        $editedquestion = test_question_maker::get_question_data('clozemix', 'twosubq');
        $editedquestion->id = $question->id;
        $editedquestion->category = $cat->id;
        $editedquestion->context = \context_helper::instance_by_id($cat->contextid);
        $editedsubq1 = test_question_maker::get_question_form_data('multichoice', 'one_of_four');
        $editedsubq1->id = $originalsubq1->id;
        $editedsubq1->qtype = 'multichoice';
        $editedsubq2 = test_question_maker::get_question_form_data('shortanswer', 'frogtoad');
        $editedsubq2->id = $originalsubq2->id;
        $editedsubq2->qtype = 'shortanswer';
        $editedquestion->options->questions = [$editedsubq1, $editedsubq2];
        $this->qtype->save_question_options($editedquestion);

        $newquestion = $DB->get_record('question', ['id' => $question->id]);
        get_question_options($newquestion);
        $newsubq1 = reset($newquestion->options->questions);
        $newsubq2 = next($newquestion->options->questions);

        // The new subquestions are different types, and did not re-use IDs from the original subquestions.
        $this->assertEquals('multichoice', $newsubq1->qtype);
        $this->assertFalse(in_array($newsubq1->id, [$originalsubq1->id, $originalsubq2->id]));
        $this->assertEquals('shortanswer', $newsubq2->qtype);
        $this->assertFalse(in_array($newsubq2->id, [$originalsubq1->id, $originalsubq2->id]));

        // The original questions and option records still exist.
        $this->assertTrue($DB->record_exists('question', ['id' => $originalsubq1->id]));
        $this->assertTrue($DB->record_exists('qtype_shortanswer_options', ['questionid' => $originalsubq1->id]));
        $this->assertTrue($DB->record_exists('question', ['id' => $originalsubq2->id]));
        $this->assertTrue($DB->record_exists('qtype_multichoice_options', ['questionid' => $originalsubq2->id]));
    }

    /**
     * Test saving numerical cloze questions with various syntaxes do not throw errors.
     */
    public function test_numerical_cloze_questions_save_cleanly(): void {
        $this->resetAfterTest(true);
        $this->setAdminUser();

        /** @var \core_question_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('core_question');
        $cat = $generator->create_question_category([]);

        // Questions with cloze syntax mixed in.
        $testcases = [
            'Valid numerical with wildcard feedback' =>
                'What is 2+2? {1:NUMERICAL:=4:0~*#Try again}',
            'Nonsensical but accepted syntax' =>
                'What is 2+2? {1:NUMERICAL:*#Nonsense~=4:0#Correct}',
        ];

        foreach ($testcases as $label => $questiontext) {
            $fromform = (object)[
                'category' => $cat->id . ',' . $cat->contextid,
                'name' => 'Test cloze question',
                'questiontext' => [
                    'text' => $questiontext,
                    'format' => FORMAT_HTML,
                ],
                'defaultmark' => 1,
            ];
            $question = new stdClass();
            $question->qtype = 'clozemix';

            // Capture errors during save (warnings and deprecations only).
            $capturedwarnings = [];
            set_error_handler(function($errno, $errstr) use (&$capturedwarnings) {
                if ($errno === E_WARNING || $errno === E_DEPRECATED) {
                    $capturedwarnings[] = $errstr;
                }
                return true;
            }, E_WARNING | E_DEPRECATED);

            try {
                $savedquestion = $this->qtype->save_question($question, $fromform);
            } finally {
                restore_error_handler();
            }

            $this->assertEmpty(
                $capturedwarnings,
                "PHP error triggered for case '{$label}'"
            );

            $this->assertNotEmpty(
                $savedquestion->id,
                "Question not saved for case '{$label}'"
            );
        }
    }
}
