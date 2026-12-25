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

/**
 * Block rendering capability and login gating tests.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_helpai\output\main
 */
final class block_render_test extends \advanced_testcase {
    /**
     * Enrolled students with askquestion see the chat UI.
     */
    public function test_student_sees_chat_interface(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->create_course_with_student();
        $this->setUser($student);

        $html = $this->render_block($course);
        $this->assertStringContainsString('block-helpai-container', $html);
        $this->assertStringContainsString('id="block-helpai-input"', $html);
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('aria-live="polite"', $html);
        $this->assertStringContainsString(get_string('questionlabel', 'block_helpai'), $html);
    }

    /**
     * Guests do not get the interactive chat UI.
     */
    public function test_guest_does_not_see_chat_interface(): void {
        $this->resetAfterTest();
        [$course] = $this->create_course_with_student();
        $this->setGuestUser();

        $html = $this->render_block($course);
        $this->assertStringNotContainsString('block-helpai-container', $html);
        $this->assertStringNotContainsString('id="block-helpai-input"', $html);
        $this->assertStringContainsString(get_string('loginrequired', 'block_helpai'), $html);
    }

    /**
     * Logged-out visitors do not get the interactive chat UI.
     */
    public function test_logged_out_user_does_not_see_chat_interface(): void {
        $this->resetAfterTest();
        [$course] = $this->create_course_with_student();
        $this->setUser(null);

        $html = $this->render_block($course);
        $this->assertStringNotContainsString('block-helpai-container', $html);
        $this->assertStringContainsString(get_string('loginrequired', 'block_helpai'), $html);
    }

    /**
     * Users without askquestion see a notice instead of a broken AJAX chat.
     */
    public function test_user_without_capability_does_not_see_chat_interface(): void {
        $this->resetAfterTest();
        [$course, $student] = $this->create_course_with_student();
        $context = \context_course::instance($course->id);
        $studentrole = $this->get_student_role_id();
        assign_capability('block/helpai:askquestion', CAP_PROHIBIT, $studentrole, $context->id, true);
        $this->setUser($student);

        $html = $this->render_block($course);
        $this->assertStringNotContainsString('block-helpai-container', $html);
        $this->assertStringNotContainsString('id="block-helpai-input"', $html);
        $this->assertStringContainsString(get_string('noaskpermission', 'block_helpai'), $html);
    }

    /**
     * Create a course and enrolled student.
     *
     * @return array{0:\stdClass,1:\stdClass}
     */
    private function create_course_with_student(): array {
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_user();
        $generator->enrol_user($student->id, $course->id, 'student');
        return [$course, $student];
    }

    /**
     * Return the student archetype role id.
     *
     * @return int
     */
    private function get_student_role_id(): int {
        global $DB;
        return (int)$DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
    }

    /**
     * Render the HelpAI block on a course page.
     *
     * @param \stdClass $course Course.
     * @return string Block HTML.
     */
    private function render_block($course): string {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/blocks/moodleblock.class.php');
        require_once($CFG->dirroot . '/blocks/helpai/block_helpai.php');

        $context = \context_course::instance($course->id);
        $page = new \moodle_page();
        $page->set_course($course);
        $page->set_url('/course/view.php', ['id' => $course->id]);
        $page->set_pagelayout('course');
        $page->set_context($context);

        $instance = (object)[
            'blockname' => 'helpai',
            'parentcontextid' => $context->id,
            'showinsubcontexts' => 0,
            'pagetypepattern' => 'course-view-*',
            'subpagepattern' => null,
            'defaultregion' => 'side-pre',
            'defaultweight' => 0,
            'configdata' => '',
            'timecreated' => time(),
            'timemodified' => time(),
        ];
        $instance->id = $DB->insert_record('block_instances', $instance);
        \context_block::instance($instance->id);

        $block = new \block_helpai();
        $block->init();
        $block->_load_instance($instance, $page);
        $content = $block->get_content();
        return (string)$content->text;
    }
}
