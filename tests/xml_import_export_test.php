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

use qformat_xml;
use test_question_maker;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/format/xml/format.php');
require_once($CFG->dirroot . '/question/engine/tests/helpers.php');
require_once($CFG->dirroot . '/question/type/clozemix/questiontype.php');

/**
 * Moodle XML import and export of Cloze mix questions through the
 * question type's own hooks, with no changes to core's XML format.
 *
 * @package   qtype_clozemix
 * @copyright 2026 Marcus Green
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 *
 * @covers \qtype_clozemix::import_from_xml
 * @covers \qtype_clozemix::export_to_xml
 */
final class xml_import_export_test extends \advanced_testcase {
    /** @var string the twosubq question text with its gaps in place. */
    const FULLTEXT = 'Complete this opening line of verse: "The '
            . '{1:SHORTANSWER:Dog#Wrong, silly!~=Owl#Well done!~*#Wrong answer} and the '
            . '{1:MULTICHOICE:Bow-wow#You seem to have a dog obsessions!~Wiggly worm#Now you are just being ridiculous!'
            . '~=Pussy-cat#Well done!} went to sea".';

    /**
     * Import questions from a Moodle XML string.
     *
     * @param string $xml one or more <question> elements.
     * @return array the imported question objects.
     */
    protected function import(string $xml): array {
        $importer = new qformat_xml();
        ob_start();
        $questions = $importer->readquestions(explode("\n", "<quiz>\n" . $xml . "\n</quiz>"));
        $output = ob_get_clean();
        $this->assertSame('', $output, 'The import printed an error.');
        return $questions;
    }

    public function test_export_writes_text_with_gaps(): void {
        $this->resetAfterTest();
        $qdata = test_question_maker::get_question_data('clozemix', 'twosubq');
        $qdata->contextid = \context_system::instance()->id;

        $xml = (new qformat_xml())->writequestion($qdata);

        $this->assertStringContainsString('<question type="clozemix">', $xml);
        $this->assertStringContainsString('<clozemixquestiontext format="html">', $xml);
        $this->assertStringContainsString('<text><![CDATA[' . self::FULLTEXT . ']]></text>', $xml);
    }

    public function test_import_new_format(): void {
        $this->resetAfterTest();
        $questions = $this->import('  <question type="clozemix">
    <name><text>Simple clozemix</text></name>
    <questiontext format="html"><text>Placeholder text {#1} {#2}</text></questiontext>
    <generalfeedback format="html"><text>General feedback</text></generalfeedback>
    <penalty>0.5</penalty>
    <idnumber>id-101</idnumber>
    <hint format="html"><text>Hint 1</text></hint>
    <clozemixquestiontext format="html"><text><![CDATA[' . self::FULLTEXT . ']]></text></clozemixquestiontext>
  </question>');

        $this->assertCount(1, $questions);
        $q = $questions[0];
        $this->assertSame('clozemix', $q->qtype);
        $this->assertSame('Simple clozemix', $q->name);
        $this->assertSame('id-101', $q->idnumber);
        $this->assertEquals(0.5, $q->penalty);
        $this->assertSame(
            'Complete this opening line of verse: "The {#1} and the {#2} went to sea".',
            $q->questiontext
        );
        $this->assertCount(2, $q->options->questions);
        $this->assertSame('shortanswer', $q->options->questions[1]->qtype);
        $this->assertSame('multichoice', $q->options->questions[2]->qtype);
        $this->assertSame('Hint 1', $q->hint[0]['text']);
    }

    public function test_import_legacy_format_with_gaps_in_questiontext(): void {
        $this->resetAfterTest();
        $questions = $this->import('  <question type="clozemix">
    <name><text>Old export</text></name>
    <questiontext format="html"><text><![CDATA[The capital of France is {Paris | Berlin}.]]></text></questiontext>
    <generalfeedback format="html"><text></text></generalfeedback>
  </question>');

        $this->assertCount(1, $questions);
        $this->assertSame('The capital of France is {#1}.', $questions[0]->questiontext);
        $this->assertSame('multichoice', $questions[0]->options->questions[1]->qtype);
    }

    public function test_import_invalid_question_reports_error(): void {
        $this->resetAfterTest();
        $importer = new qformat_xml();
        ob_start();
        $questions = $importer->readquestions(explode("\n", '<quiz>
  <question type="clozemix">
    <name><text>No gaps</text></name>
    <questiontext format="html"><text>There are no gaps here.</text></questiontext>
  </question>
</quiz>'));
        $output = ob_get_clean();

        $this->assertSame([], $questions);
        $this->assertStringContainsString('importerror', $output);
        $this->assertGreaterThan(0, $importer->importerrors);
    }

    public function test_round_trip(): void {
        $this->resetAfterTest();
        $qdata = test_question_maker::get_question_data('clozemix', 'twosubq');
        $qdata->contextid = \context_system::instance()->id;
        $xml = (new qformat_xml())->writequestion($qdata);

        $questions = $this->import($xml);

        $this->assertCount(1, $questions);
        $this->assertSame($qdata->questiontext, $questions[0]->questiontext);
        $this->assertSame(
            '{1:SHORTANSWER:Dog#Wrong, silly!~=Owl#Well done!~*#Wrong answer}',
            $questions[0]->options->questions[1]->questiontext['text']
        );
    }
}
