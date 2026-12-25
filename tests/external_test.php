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

use block_helpai\external\generate_schema;
use block_helpai\external\get_history;
use block_helpai\external\get_schema;
use block_helpai\external\process_question;

/**
 * External service tests for visibility, regeneration, PARAM_RAW, and limits.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_helpai\external\get_schema
 * @covers     \block_helpai\external\generate_schema
 * @covers     \block_helpai\external\process_question
 * @covers     \block_helpai\external\get_history
 */
final class external_test extends \advanced_testcase {
    /**
     * Clear the core_ai test handler after each test.
     */
    protected function tearDown(): void {
        core_ai_client::set_test_handler(null);
        parent::tearDown();
    }

    /**
     * Hidden or restricted PDFs must not leak a saved schema.
     */
    public function test_get_schema_denies_hidden_pdf(): void {
        $this->resetAfterTest();
        [$course, $student, $cm, $pdf] = $this->create_course_with_pdf();
        $this->insert_schema($course->id, $cm->id, $pdf['contenthash'], 'Secret outline');

        $this->setUser($student);
        $visible = get_schema::execute($course->id, $cm->id);
        $this->assertTrue($visible['success']);
        $this->assertSame('Secret outline', $visible['outline']);

        set_coursemodule_visible($cm->id, 0);
        get_fast_modinfo($course->id, 0, true);

        $hidden = get_schema::execute($course->id, $cm->id);
        $this->assertFalse($hidden['success']);
        $this->assertSame('', $hidden['outline']);
    }

    /**
     * generate_schema also refuses a PDF the student cannot see.
     */
    public function test_generate_schema_denies_hidden_pdf(): void {
        $this->resetAfterTest();
        [$course, $student, $cm] = $this->create_course_with_pdf();
        $this->accept_policy($student, $course);
        $this->install_schema_handler();

        set_coursemodule_visible($cm->id, 0);
        get_fast_modinfo($course->id, 0, true);
        $this->setUser($student);

        $result = generate_schema::execute($course->id, $cm->id);
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('nopdfsavailable', 'block_helpai'), $result['error']);
    }

    /**
     * A replaced PDF invalidates the saved schema and regenerates it.
     */
    public function test_generate_schema_invalidates_changed_contenthash(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $student, $cm, $pdf] = $this->create_course_with_pdf();
        $this->accept_policy($student, $course);
        $this->setUser($student);

        $calls = 0;
        core_ai_client::set_test_handler(function () use (&$calls) {
            $calls++;
            return ['success' => true, 'response' => 'Outline version ' . $calls];
        });

        $first = generate_schema::execute($course->id, $cm->id);
        $this->assertTrue($first['success'], $first['error'] ?? '');
        $this->assertSame(1, $calls);
        $stored = $DB->get_record('block_helpai_schemas', ['courseid' => $course->id, 'cmid' => $cm->id]);
        $this->assertSame($pdf['contenthash'], $stored->contenthash);

        $this->replace_pdf_file(
            $cm,
            'notes.pdf',
            '%PDF-1.4 (Updated chapter about fractions, inequalities, and classroom exercises for students.)'
        );
        $updated = pdf_processor::get_visible_pdf($course->id, $cm->id, $student->id);
        $this->assertNotSame($pdf['contenthash'], $updated['contenthash']);

        $second = generate_schema::execute($course->id, $cm->id);
        $this->assertTrue($second['success'], $second['error'] ?? '');
        $this->assertSame(2, $calls);
        $this->assertSame('Outline version 2', $second['outline']);
        $stored = $DB->get_record('block_helpai_schemas', ['courseid' => $course->id, 'cmid' => $cm->id]);
        $this->assertSame($updated['contenthash'], $stored->contenthash);
    }

    /**
     * Forced regeneration is limited to users with viewhistory.
     */
    public function test_regenerate_requires_viewhistory(): void {
        $this->resetAfterTest();
        [$course, $student, $cm] = $this->create_course_with_pdf();
        $teacher = $this->getDataGenerator()->create_user();
        $this->getDataGenerator()->enrol_user($teacher->id, $course->id, 'editingteacher');
        $this->accept_policy($student, $course);
        $this->accept_policy($teacher, $course);

        $calls = 0;
        core_ai_client::set_test_handler(function () use (&$calls) {
            $calls++;
            return ['success' => true, 'response' => 'Forced outline ' . $calls];
        });

        $this->setUser($student);
        $created = generate_schema::execute($course->id, $cm->id);
        $this->assertTrue($created['success'], $created['error'] ?? '');
        $this->assertSame(1, $calls);

        $denied = generate_schema::execute($course->id, $cm->id, true);
        $this->assertFalse($denied['success']);
        $this->assertSame(get_string('regeneratenotallowed', 'block_helpai'), $denied['error']);
        $this->assertSame(1, $calls);

        $this->setUser($teacher);
        $forced = generate_schema::execute($course->id, $cm->id, true);
        $this->assertTrue($forced['success'], $forced['error'] ?? '');
        $this->assertSame(2, $calls);
        $this->assertSame('Forced outline 2', $forced['outline']);
    }

    /**
     * PARAM_RAW keeps STEM characters such as x<5 in questions, answers, and history.
     */
    public function test_process_question_preserves_less_than_sign(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->create_course_with_pdf();
        $this->accept_policy($student, $course);
        $this->setUser($student);
        set_config('searchmode', 'aionly', 'block_helpai');

        $captured = '';
        core_ai_client::set_test_handler(function (int $contextid, int $userid, string $prompttext) use (&$captured) {
            $captured = $prompttext;
            return ['success' => true, 'response' => 'When x<5 the inequality holds.'];
        });

        $result = process_question::execute($course->id, 'Is x<5 true?');
        $this->assertTrue($result['success']);
        $this->assertSame('When x<5 the inequality holds.', $result['message']);
        $this->assertStringContainsString('Is x<5 true?', $captured);

        $history = get_history::execute($course->id);
        $messages = array_column($history['history'], 'message');
        $this->assertContains('Is x<5 true?', $messages);
        $this->assertContains('When x<5 the inequality holds.', $messages);
        $this->assertFalse($history['hasmore']);
    }

    /**
     * History pages return the most recent turns first and report older pages.
     */
    public function test_get_history_paginates_recent_turns_first(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $student] = $this->create_course_with_pdf();
        $this->setUser($student);

        $base = time() - 100;
        for ($i = 1; $i <= 25; $i++) {
            $DB->insert_record('block_helpai_history', (object)[
                'userid' => $student->id,
                'courseid' => $course->id,
                'role' => ($i % 2 === 1) ? 'user' : 'assistant',
                'message' => 'Turn ' . $i,
                'timecreated' => $base + $i,
            ]);
        }

        $first = get_history::execute($course->id, 10, 0);
        $this->assertCount(10, $first['history']);
        $this->assertTrue($first['hasmore']);
        $this->assertSame('Turn 16', $first['history'][0]['message']);
        $this->assertSame('Turn 25', $first['history'][9]['message']);

        $second = get_history::execute($course->id, 10, 10);
        $this->assertCount(10, $second['history']);
        $this->assertTrue($second['hasmore']);
        $this->assertSame('Turn 6', $second['history'][0]['message']);
        $this->assertSame('Turn 15', $second['history'][9]['message']);

        $third = get_history::execute($course->id, 10, 20);
        $this->assertCount(5, $third['history']);
        $this->assertFalse($third['hasmore']);
        $this->assertSame('Turn 1', $third['history'][0]['message']);
        $this->assertSame('Turn 5', $third['history'][4]['message']);
    }

    /**
     * Limit is capped and a missing/zero limit falls back to the default page size.
     */
    public function test_get_history_limit_defaults_and_cap(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $student] = $this->create_course_with_pdf();
        $this->setUser($student);

        $base = time() - 200;
        for ($i = 1; $i <= 30; $i++) {
            $DB->insert_record('block_helpai_history', (object)[
                'userid' => $student->id,
                'courseid' => $course->id,
                'role' => 'user',
                'message' => 'Msg ' . $i,
                'timecreated' => $base + $i,
            ]);
        }

        $defaultpage = get_history::execute($course->id);
        $this->assertCount(get_history::DEFAULT_LIMIT, $defaultpage['history']);
        $this->assertTrue($defaultpage['hasmore']);
        $this->assertSame('Msg 11', $defaultpage['history'][0]['message']);
        $this->assertSame('Msg 30', $defaultpage['history'][19]['message']);

        $zerolimit = get_history::execute($course->id, 0, 0);
        $this->assertCount(get_history::DEFAULT_LIMIT, $zerolimit['history']);

        $capped = get_history::execute($course->id, 500, 0);
        $this->assertCount(30, $capped['history']);
        $this->assertFalse($capped['hasmore']);
    }

    /**
     * Errors and missing-PDF replies do not consume the daily allowance.
     */
    public function test_daily_limit_ignores_errors(): void {
        $this->resetAfterTest();
        set_config('dailylimit', 1, 'block_helpai');
        set_config('searchmode', 'aionly', 'block_helpai');
        [$course, $student] = $this->create_course_with_pdf();
        $this->accept_policy($student, $course);
        $this->setUser($student);

        core_ai_client::set_test_handler(function () {
            return ['success' => false, 'message' => get_string('noprovideravailable', 'block_helpai')];
        });
        $failed = process_question::execute($course->id, 'What is in the notes?');
        $this->assertFalse($failed['success']);
        $this->assertSame(0, question_log::count_today($student->id, $course->id));

        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => 'See Course notes.'];
        });
        $ok = process_question::execute($course->id, 'What is in the notes?');
        $this->assertTrue($ok['success']);
        $this->assertSame(1, question_log::count_today($student->id, $course->id));

        $blocked = process_question::execute($course->id, 'And the next chapter?');
        $this->assertFalse($blocked['success']);
        $this->assertSame(get_string('dailylimitreached', 'block_helpai', 1), $blocked['message']);
    }

    /**
     * Follow-up questions include a bounded window of earlier turns.
     */
    public function test_history_window_is_passed_to_ai(): void {
        global $DB;
        $this->resetAfterTest();
        [$course, $student] = $this->create_course_with_pdf();
        $this->accept_policy($student, $course);
        $this->setUser($student);
        set_config('searchmode', 'aionly', 'block_helpai');

        $DB->insert_record('block_helpai_history', (object)[
            'userid' => $student->id,
            'courseid' => $course->id,
            'role' => 'user',
            'message' => 'What is photosynthesis?',
            'timecreated' => time() - 20,
        ]);
        $DB->insert_record('block_helpai_history', (object)[
            'userid' => $student->id,
            'courseid' => $course->id,
            'role' => 'assistant',
            'message' => 'Photosynthesis converts light into chemical energy.',
            'timecreated' => time() - 10,
        ]);

        $captured = '';
        core_ai_client::set_test_handler(function (int $contextid, int $userid, string $prompttext) use (&$captured) {
            $captured = $prompttext;
            return ['success' => true, 'response' => 'The first step is light absorption.'];
        });

        $result = process_question::execute($course->id, 'Explain that more');
        $this->assertTrue($result['success']);
        $this->assertStringContainsString('BEGIN UNTRUSTED CONVERSATION HISTORY', $captured);
        $this->assertStringContainsString('What is photosynthesis?', $captured);
        $this->assertStringContainsString('Photosynthesis converts light into chemical energy.', $captured);
        $this->assertStringContainsString('Explain that more', $captured);
        $this->assertStringContainsString('[System instructions]', $captured);
        $this->assertGreaterThan(
            strpos($captured, 'Explain that more'),
            strpos($captured, '[System instructions]')
        );
    }

    /**
     * Create a course, enrolled student, and one visible PDF resource.
     *
     * @return array{0:\stdClass,1:\stdClass,2:\stdClass,3:array}
     */
    private function create_course_with_pdf(): array {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');

        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'Course notes',
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        $this->replace_pdf_file(
            $cm,
            'notes.pdf',
            '%PDF-1.4 (Chapter 1 introduction to the course and its learning outcomes for students.)'
        );
        $pdf = pdf_processor::get_visible_pdf($course->id, $cm->id, $student->id);
        $this->assertNotEmpty($pdf);

        return [$course, $student, $cm, $pdf];
    }

    /**
     * Replace the PDF bytes stored on a resource module.
     *
     * @param \stdClass $cm Course module.
     * @param string $filename File name.
     * @param string $content File contents.
     */
    private function replace_pdf_file($cm, string $filename, string $content): void {
        $fs = get_file_storage();
        $context = \context_module::instance($cm->id);
        $fs->delete_area_files($context->id, 'mod_resource', 'content');
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
            'mimetype' => 'application/pdf',
        ], $content);
    }

    /**
     * Insert a saved schema row.
     *
     * @param int $courseid Course ID.
     * @param int $cmid Course module ID.
     * @param string $contenthash PDF content hash.
     * @param string $outline Saved outline.
     */
    private function insert_schema($courseid, $cmid, $contenthash, $outline): void {
        global $DB;
        $DB->insert_record('block_helpai_schemas', (object)[
            'courseid' => $courseid,
            'cmid' => $cmid,
            'pdfname' => 'Course notes',
            'outline' => $outline,
            'contenthash' => $contenthash,
            'timecreated' => time(),
            'timemodified' => time(),
        ]);
    }

    /**
     * Accept Moodle's AI policy for a user in a course.
     *
     * @param \stdClass $user User.
     * @param \stdClass $course Course.
     */
    private function accept_policy($user, $course): void {
        if (class_exists('\\core_ai\\manager') && method_exists('\\core_ai\\manager', 'user_policy_accepted')) {
            \core_ai\manager::user_policy_accepted($user->id, \context_course::instance($course->id)->id);
        }
        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => 'unused'];
        });
    }

    /**
     * Install a handler that returns a short outline.
     */
    private function install_schema_handler(): void {
        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => "## Course notes\n\n1. Introduction"];
        });
    }
}
