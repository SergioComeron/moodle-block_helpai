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

use PHPUnit\Framework\Attributes\CoversClass;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests for the Moodle core_ai generate_text client.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(core_ai_client::class)]
final class core_ai_client_test extends \advanced_testcase {
    /**
     * Clear the test handler after each test.
     */
    protected function tearDown(): void {
        core_ai_client::set_test_handler(null);
        parent::tearDown();
    }

    /**
     * Moodle 5.3 ships the core_ai classes HelpAI needs.
     */
    public function test_core_ai_classes_are_present(): void {
        $this->assertTrue(core_ai_client::is_present());
    }

    /**
     * Availability follows the manager, not a guessed provider list.
     */
    public function test_generate_text_available_asks_manager(): void {
        $manager = new class {
            /** @var array Action classes that were queried. */
            public array $asked = [];
            /** @var bool Value returned to the client. */
            public bool $answer = true;
            /**
             * Record the action class and return the stubbed answer.
             *
             * @param string $actionclass Action class name.
             * @return bool
             */
            public function is_action_available(string $actionclass): bool {
                $this->asked[] = $actionclass;
                return $this->answer;
            }
        };

        $this->assertTrue(core_ai_client::generate_text_available($manager));
        $this->assertSame(['core_ai\\aiactions\\generate_text'], $manager->asked);

        $manager->answer = false;
        $this->assertFalse(core_ai_client::generate_text_available($manager));
        $this->assertFalse(core_ai_client::generate_text_available(new \stdClass()));
    }

    /**
     * A fresh Moodle site has no configured generate_text provider.
     */
    public function test_is_available_without_provider(): void {
        $this->resetAfterTest();
        $this->assertFalse(core_ai_client::is_available());
    }

    /**
     * The test handler can stand in for process_action.
     */
    public function test_generate_text_uses_test_handler(): void {
        $this->resetAfterTest();
        \core_ai\manager::user_policy_accepted(2, \context_system::instance()->id);
        core_ai_client::set_test_handler(function (int $contextid, int $userid, string $prompttext) {
            $this->assertSame('Hello tutor', $prompttext);
            $this->assertGreaterThan(0, $contextid);
            $this->assertGreaterThan(0, $userid);
            return ['success' => true, 'response' => 'Hint: read the first PDF.'];
        });

        $this->assertTrue(core_ai_client::is_available());
        $result = core_ai_client::generate_text(
            \context_system::instance()->id,
            2,
            'Hello tutor'
        );
        $this->assertTrue($result['success']);
        $this->assertSame('Hint: read the first PDF.', $result['response']);
    }

    /**
     * Empty generated text is treated as an invalid provider response.
     */
    public function test_generate_text_rejects_empty_handler_response(): void {
        $this->resetAfterTest();
        \core_ai\manager::user_policy_accepted(2, \context_system::instance()->id);
        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => ''];
        });
        $result = core_ai_client::generate_text(1, 2, 'Question');
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('invalidairesponse', 'block_helpai'), $result['message']);
    }

    /**
     * Handler failures keep the supplied error message.
     */
    public function test_generate_text_handler_error(): void {
        $this->resetAfterTest();
        \core_ai\manager::user_policy_accepted(2, \context_system::instance()->id);
        core_ai_client::set_test_handler(function () {
            return ['success' => false, 'message' => 'Provider refused the request'];
        });
        $result = core_ai_client::generate_text(1, 2, 'Question');
        $this->assertFalse($result['success']);
        $this->assertSame('Provider refused the request', $result['message']);
    }

    /**
     * Without a provider, the live client returns a clear configuration error.
     */
    public function test_generate_text_without_provider(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $result = core_ai_client::generate_text(
            \context_system::instance()->id,
            2,
            'Question'
        );
        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['message']);
    }

    /**
     * A user who has not accepted the AI policy cannot generate text.
     */
    public function test_generate_text_requires_policy_acceptance(): void {
        $this->resetAfterTest();
        $user = $this->getDataGenerator()->create_user();
        $this->setUser($user);
        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => 'Should not be called'];
        });

        $result = core_ai_client::generate_text(
            \context_system::instance()->id,
            (int)$user->id,
            'Question'
        );
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('aiusernotaccepted', 'block_helpai'), $result['message']);
    }

    /**
     * Generate text is refused when AI tools are disabled in the course.
     */
    public function test_generate_text_respects_disabled_course_ai(): void {
        global $DB;
        $dbman = $DB->get_manager();
        $table = new \xmldb_table('course');
        $field = new \xmldb_field('enableaitools');
        if (
            !$dbman->field_exists($table, $field)
                || !method_exists(\core_ai\manager::class, 'is_action_enabled_in_context')
        ) {
            $this->markTestSkipped('Course AI tool switches require Moodle 5.1 or later.');
        }
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $DB->set_field('course', 'enableaitools', 0, ['id' => $course->id]);
        \core_ai\manager::user_policy_accepted(2, \context_course::instance($course->id)->id);
        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => 'Should not be called'];
        });

        $result = core_ai_client::generate_text(
            \context_course::instance($course->id)->id,
            2,
            'Question'
        );
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('aicontextdisabled', 'block_helpai'), $result['message']);
    }
}
