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

namespace block_helpai;

use block_helpai\privacy\provider;
use core_privacy\local\metadata\collection;
use core_privacy\local\metadata\types\database_table;
use core_privacy\local\metadata\types\external_location;

/**
 * Privacy metadata tests for HelpAI.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_helpai\privacy\provider
 */
final class privacy_provider_test extends \core_privacy\tests\provider_testcase {
    /**
     * Local tables and the core_ai / legacy OpenAI external locations are declared.
     */
    public function test_get_metadata_declares_openai(): void {
        $collection = provider::get_metadata(new collection('block_helpai'));
        $items = $collection->get_collection();

        $tables = [];
        $openai = null;
        $coreai = null;
        foreach ($items as $item) {
            if ($item instanceof database_table) {
                $tables[] = $item->get_name();
            }
            if ($item instanceof external_location && $item->get_name() === 'openai') {
                $openai = $item;
            }
            if ($item instanceof external_location && $item->get_name() === 'core_ai') {
                $coreai = $item;
            }
        }

        $this->assertContains('block_helpai_history', $tables);
        $this->assertContains('block_helpai_questions', $tables);
        $this->assertNotNull($coreai, 'Moodle core_ai must be declared as an external location');
        $this->assertNotNull($openai, 'Legacy OpenAI must be declared as an external location');

        $coreaifields = $coreai->get_privacy_fields();
        $this->assertArrayHasKey('prompttext', $coreaifields);
        $this->assertArrayHasKey('userid', $coreaifields);
        $this->assertSame('privacy:metadata:coreai', $coreai->get_summary());

        $fields = $openai->get_privacy_fields();
        $this->assertArrayHasKey('prompttext', $fields);
        $this->assertArrayHasKey('pdfs', $fields);
        $this->assertArrayHasKey('model', $fields);
        $this->assertSame('privacy:metadata:openai', $openai->get_summary());

        // Strings used as identifiers must exist (Moodle debugging flags invalid ones).
        $this->assertNotEmpty(get_string('privacy:metadata:coreai', 'block_helpai'));
        $this->assertNotEmpty(get_string('privacy:metadata:coreai:prompttext', 'block_helpai'));
        $this->assertNotEmpty(get_string('privacy:metadata:coreai:userid', 'block_helpai'));
        $this->assertNotEmpty(get_string('privacy:metadata:openai', 'block_helpai'));
        $this->assertNotEmpty(get_string('privacy:metadata:openai:prompttext', 'block_helpai'));
        $this->assertNotEmpty(get_string('privacy:metadata:openai:pdfs', 'block_helpai'));
        $this->assertNotEmpty(get_string('privacy:metadata:openai:model', 'block_helpai'));
    }

    /**
     * Export includes the student's history and question log for the course.
     */
    public function test_export_user_data(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($user->id, $course->id, 'student');
        $context = \context_course::instance($course->id);

        $DB->insert_record('block_helpai_history', (object)[
            'userid' => $user->id,
            'courseid' => $course->id,
            'role' => 'user',
            'message' => 'Is x<5 true?',
            'timecreated' => time(),
        ]);
        $DB->insert_record('block_helpai_questions', (object)[
            'userid' => $user->id,
            'courseid' => $course->id,
            'question' => 'Is x<5 true?',
            'answer' => 'Yes, when x<5.',
            'aiused' => 1,
            'outcome' => question_log::OUTCOME_ANSWERED,
            'timecreated' => time(),
        ]);

        $contextlist = provider::get_contexts_for_userid($user->id);
        $this->assertContains((int)$context->id, array_map('intval', $contextlist->get_contextids()));

        $approved = new \core_privacy\local\request\approved_contextlist(
            $user,
            'block_helpai',
            [$context->id]
        );
        provider::export_user_data($approved);

        $writer = \core_privacy\local\request\writer::with_context($context);
        $this->assertTrue($writer->has_any_data());
        $exported = $writer->get_data([get_string('pluginname', 'block_helpai')]);
        $this->assertSame('Is x<5 true?', $exported->history[0]->message);
        $this->assertSame('Is x<5 true?', $exported->questions[0]->question);
        $this->assertSame('Yes, when x<5.', $exported->questions[0]->answer);
    }

    /**
     * Deleting a course context removes personal rows and course caches.
     */
    public function test_delete_data_for_all_users_in_context_clears_course_caches(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $context = \context_course::instance($course->id);

        $DB->insert_record('block_helpai_history', (object)[
            'userid' => $user->id,
            'courseid' => $course->id,
            'role' => 'user',
            'message' => 'Hello',
            'timecreated' => time(),
        ]);
        $DB->insert_record('block_helpai_questions', (object)[
            'userid' => $user->id,
            'courseid' => $course->id,
            'question' => 'Hello',
            'answer' => 'Hi',
            'aiused' => 0,
            'outcome' => question_log::OUTCOME_ANSWERED,
            'timecreated' => time(),
        ]);
        $cacheid = $DB->insert_record('block_helpai_pdf_cache', (object)[
            'courseid' => $course->id,
            'cmid' => 101,
            'contenthash' => sha1('course-pdf'),
            'filename' => 'notes.pdf',
            'pdfname' => 'Notes',
            'content' => 'Cached extract',
            'filesize' => 12,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $DB->insert_record('block_helpai_pdf_index', (object)[
            'cacheid' => $cacheid,
            'word' => 'cached',
            'frequency' => 2,
        ]);
        $DB->insert_record('block_helpai_schemas', (object)[
            'courseid' => $course->id,
            'cmid' => 101,
            'pdfname' => 'Notes',
            'outline' => 'Outline',
            'contenthash' => sha1('course-pdf'),
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
        $othercache = $DB->insert_record('block_helpai_pdf_cache', (object)[
            'courseid' => $other->id,
            'cmid' => 202,
            'contenthash' => sha1('course-pdf'),
            'filename' => 'notes.pdf',
            'pdfname' => 'Notes',
            'content' => 'Other course extract',
            'filesize' => 12,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);

        provider::delete_data_for_all_users_in_context($context);

        $this->assertSame(0, $DB->count_records('block_helpai_history', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('block_helpai_questions', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('block_helpai_schemas', ['courseid' => $course->id]));
        $this->assertSame(0, $DB->count_records('block_helpai_pdf_cache', ['courseid' => $course->id]));
        $this->assertFalse($DB->record_exists('block_helpai_pdf_index', ['cacheid' => $cacheid]));
        $this->assertTrue($DB->record_exists('block_helpai_pdf_cache', ['id' => $othercache]));
    }

    /**
     * Deleting one user leaves the other student's rows in the course.
     */
    public function test_delete_data_for_user(): void {
        global $DB;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $context = \context_course::instance($course->id);

        foreach ([$user, $other] as $account) {
            $DB->insert_record('block_helpai_history', (object)[
                'userid' => $account->id,
                'courseid' => $course->id,
                'role' => 'user',
                'message' => 'Question from ' . $account->id,
                'timecreated' => time(),
            ]);
            $DB->insert_record('block_helpai_questions', (object)[
                'userid' => $account->id,
                'courseid' => $course->id,
                'question' => 'Question from ' . $account->id,
                'answer' => 'Answer',
                'aiused' => 0,
                'outcome' => question_log::OUTCOME_ANSWERED,
                'timecreated' => time(),
            ]);
        }

        $approved = new \core_privacy\local\request\approved_contextlist(
            $user,
            'block_helpai',
            [$context->id]
        );
        provider::delete_data_for_user($approved);

        $this->assertSame(0, $DB->count_records('block_helpai_history', ['userid' => $user->id]));
        $this->assertSame(0, $DB->count_records('block_helpai_questions', ['userid' => $user->id]));
        $this->assertSame(1, $DB->count_records('block_helpai_history', ['userid' => $other->id]));
        $this->assertSame(1, $DB->count_records('block_helpai_questions', ['userid' => $other->id]));
    }
}
