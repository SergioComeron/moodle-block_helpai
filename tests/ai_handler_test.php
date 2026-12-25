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
 * Tests for AI-only PDF attachment helpers.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_helpai\ai_handler
 */
final class ai_handler_test extends \advanced_testcase {
    /**
     * GPT-4o family accepts native PDF parts; 3.5 does not.
     */
    public function test_model_supports_pdf_files(): void {
        $this->assertTrue(ai_handler::model_supports_pdf_files('gpt-4o'));
        $this->assertTrue(ai_handler::model_supports_pdf_files('gpt-4-turbo'));
        $this->assertFalse(ai_handler::model_supports_pdf_files('gpt-3.5-turbo'));
        $this->assertFalse(ai_handler::model_supports_pdf_files('gpt-4'));
    }

    /**
     * Size caps keep a single request under the OpenAI file budget.
     */
    public function test_can_attach_pdf(): void {
        $this->assertFalse(ai_handler::can_attach_pdf(0, 0));
        $this->assertTrue(ai_handler::can_attach_pdf(10890, 0));
        $this->assertFalse(ai_handler::can_attach_pdf(ai_handler::MAX_PDF_BYTES + 1, 0));
        $this->assertFalse(ai_handler::can_attach_pdf(100, ai_handler::MAX_PDF_TOTAL_BYTES));
    }

    /**
     * File parts use the Chat Completions data-URL shape.
     */
    public function test_make_pdf_file_part(): void {
        $binary = '%PDF-1.4 test';
        $part = ai_handler::make_pdf_file_part('demo.pdf', $binary);
        $this->assertSame('file', $part['type']);
        $this->assertSame('demo.pdf', $part['file']['filename']);
        $prefix = 'data:' . ('application/' . 'pdf') . ';base64,';
        $this->assertStringStartsWith($prefix, $part['file']['file_data']);
        $this->assertSame(
            base64_encode($binary),
            substr($part['file']['file_data'], strlen($prefix))
        );
    }

    /**
     * Only file-input API errors trigger the text-only retry.
     */
    public function test_file_input_rejected(): void {
        $this->assertTrue(ai_handler::file_input_rejected("invalid 'file_data'"));
        $this->assertTrue(ai_handler::file_input_rejected('unsupported file type'));
        $this->assertFalse(ai_handler::file_input_rejected('Incorrect API key provided'));
    }

    /**
     * OpenAI calls must have a connect timeout shorter than the request timeout.
     */
    public function test_openai_curl_timeouts(): void {
        $options = ai_handler::openai_curl_options();
        $this->assertSame(ai_handler::CONNECT_TIMEOUT, $options['CURLOPT_CONNECTTIMEOUT']);
        $this->assertSame(ai_handler::REQUEST_TIMEOUT, $options['CURLOPT_TIMEOUT']);
        $this->assertGreaterThan($options['CURLOPT_CONNECTTIMEOUT'], $options['CURLOPT_TIMEOUT']);
    }

    /**
     * Asking is a write: it stores history and calls a paid API.
     */
    public function test_process_question_webservice_is_write(): void {
        global $CFG;
        $functions = [];
        require($CFG->dirroot . '/blocks/helpai/db/services.php');
        $this->assertSame('write', $functions['block_helpai_process_question']['type']);
        $this->assertSame('write', $functions['block_helpai_generate_schema']['type']);
        $this->assertSame('write', $functions['block_helpai_clear_history']['type']);
    }

    /**
     * AI-only messages attach stored PDFs, not just their titles.
     */
    public function test_build_direct_ai_messages_attaches_files(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');

        $fs = get_file_storage();
        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'La conquista de América',
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        $context = \context_module::instance($cm->id);
        $fs->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'conquista_america.pdf',
            'mimetype' => 'application/pdf',
        ], '%PDF-1.4 fake-conquista');

        $pdfs = pdf_processor::get_course_pdfs($course->id, $user->id);
        $this->assertCount(1, $pdfs);
        $this->assertArrayHasKey('fileid', $pdfs[0]);
        $this->assertGreaterThan(0, $pdfs[0]['fileid']);

        $messages = ai_handler::build_direct_ai_messages('quién descubrió America?', $pdfs, $pdfs, true);
        $parts = $messages[0]['content'];
        $files = array_values(array_filter($parts, static function ($part) {
            return ($part['type'] ?? '') === 'file';
        }));
        $this->assertCount(1, $files);
        $this->assertSame('conquista_america.pdf', $files[0]['file']['filename']);
        $this->assertStringContainsString('quién descubrió America?', $parts[count($parts) - 1]['text']);
        $this->assertSame('system', $messages[1]['role']);
    }

    /**
     * Schema generation attaches the PDF file instead of requiring extracted text.
     */
    public function test_build_schema_messages_attaches_file(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');

        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'La conquista de América',
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'conquista_america.pdf',
            'mimetype' => 'application/pdf',
        ], '%PDF-1.4 fake-conquista');

        $pdfs = pdf_processor::get_course_pdfs($course->id, $user->id);
        $this->assertCount(1, $pdfs);

        $built = ai_handler::build_schema_messages($pdfs[0], true);
        $this->assertTrue($built['usable']);
        $this->assertSame('system', $built['messages'][1]['role']);
        $this->assertStringContainsString('same language as the document', $built['messages'][1]['content']);
        $this->assertStringNotContainsString('Eres un asistente', $built['messages'][1]['content']);
        $parts = $built['messages'][0]['content'];
        $files = array_values(array_filter($parts, static function ($part) {
            return ($part['type'] ?? '') === 'file';
        }));
        $this->assertCount(1, $files);
        $this->assertSame('conquista_america.pdf', $files[0]['file']['filename']);
    }

    /**
     * Schema generation refuses a course-module the user cannot see.
     */
    public function test_generate_pdf_schema_requires_visible_pdf(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('openai_apikey', 'sk-test', 'block_helpai');
        $course = $this->getDataGenerator()->create_course();
        $result = ai_handler::generate_pdf_schema(99999, $course->id);
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('nopdfs', 'block_helpai'), $result['message']);
    }

    /**
     * Clear the core_ai test handler after tests that install one.
     */
    protected function tearDown(): void {
        core_ai_client::set_test_handler(null);
        parent::tearDown();
    }

    /**
     * Without core_ai or a legacy key, asking returns a clear configuration error.
     */
    public function test_process_question_requires_configured_ai(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('openai_apikey', 'block_helpai');
        $course = $this->getDataGenerator()->create_course();
        $result = ai_handler::process_question('What is in the PDFs?', $course->id, 2);
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('ainotconfigured', 'block_helpai'), $result['message']);
        $this->assertSame(question_log::OUTCOME_ERROR, $result['outcome']);
        $this->assertFalse(ai_handler::is_ai_configured());
    }

    /**
     * Socratic Tutor Mode adds grounding, hints, and off-syllabus rules.
     */
    public function test_socratic_system_prompt(): void {
        $this->resetAfterTest();
        set_config('socratictutor', 0, 'block_helpai');
        $plain = ai_handler::get_system_prompt();
        $this->assertStringNotContainsString('SOCRATIC TUTOR MODE', $plain);
        $this->assertStringContainsString('REFUSED', $plain);

        set_config('socratictutor', 1, 'block_helpai');
        $socratic = ai_handler::get_system_prompt();
        $this->assertStringContainsString('SOCRATIC TUTOR MODE', $socratic);
        $this->assertStringContainsString('Ground all guidance strictly', $socratic);
        $this->assertStringContainsString('progressive hints', $socratic);
        $this->assertStringContainsString('direct final answers', $socratic);
        $this->assertStringContainsString('off-syllabus', $socratic);
        $this->assertTrue(ai_handler::is_socratic_enabled());
    }

    /**
     * A block instance can override the site Socratic Tutor Mode default.
     */
    public function test_socratic_instance_override(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('socratictutor', 0, 'block_helpai');

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $this->assertFalse(ai_handler::is_socratic_enabled($course->id));

        $this->getDataGenerator()->create_block('helpai', [
            'parentcontextid' => $context->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object)['socratictutor' => '1'])),
        ]);
        $this->assertTrue(ai_handler::is_socratic_enabled($course->id));
        $this->assertStringContainsString('SOCRATIC TUTOR MODE', ai_handler::get_system_prompt($course->id));

        set_config('socratictutor', 1, 'block_helpai');
        $course2 = $this->getDataGenerator()->create_course();
        $context2 = \context_course::instance($course2->id);
        $this->getDataGenerator()->create_block('helpai', [
            'parentcontextid' => $context2->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object)['socratictutor' => '0'])),
        ]);
        $this->assertFalse(ai_handler::is_socratic_enabled($course2->id));
    }

    /**
     * Chat messages flatten to a single core_ai prompt; file parts are dropped.
     */
    public function test_flatten_messages_for_core_ai(): void {
        $prompt = ai_handler::flatten_messages([
            ['role' => 'system', 'content' => 'Stay in the course.'],
            ['role' => 'user', 'content' => [
                ['type' => 'text', 'text' => 'Catalogue of PDFs'],
                ['type' => 'file', 'file' => ['filename' => 'notes.pdf']],
                ['type' => 'text', 'text' => 'Question: What is photosynthesis?'],
            ]],
        ]);
        $this->assertStringContainsString('[System instructions]', $prompt);
        $this->assertStringContainsString('Stay in the course.', $prompt);
        $this->assertStringContainsString('Question: What is photosynthesis?', $prompt);
        $this->assertStringNotContainsString('notes.pdf', $prompt);
        $this->assertStringEndsWith('Assistant:', $prompt);
    }

    /**
     * When core_ai is available, process_question uses generate_text and the Socratic prompt.
     */
    public function test_process_question_uses_core_ai(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('openai_apikey', 'block_helpai');
        set_config('socratictutor', 1, 'block_helpai');
        set_config('searchmode', 'aionly', 'block_helpai');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        \core_ai\manager::user_policy_accepted($user->id, \context_course::instance($course->id)->id);

        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'Photosynthesis notes',
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'photosynthesis.pdf',
            'mimetype' => 'application/pdf',
        ], '%PDF-1.4 (Photosynthesis converts light into chemical energy in plant cells.)');

        $captured = [];
        core_ai_client::set_test_handler(function (int $contextid, int $userid, string $prompttext) use (&$captured) {
            $captured = [
                'contextid' => $contextid,
                'userid' => $userid,
                'prompttext' => $prompttext,
            ];
            return [
                'success' => true,
                'response' => 'Look at Photosynthesis notes and explain the first step in your own words.',
            ];
        });

        $this->assertTrue(ai_handler::uses_core_ai());
        $this->assertTrue(ai_handler::is_ai_configured());

        $result = ai_handler::process_question('What is photosynthesis?', $course->id, $user->id);
        $this->assertTrue($result['success']);
        $this->assertTrue($result['aiused']);
        $this->assertSame(question_log::OUTCOME_ANSWERED, $result['outcome']);
        $this->assertStringContainsString('Photosynthesis notes', $result['message']);
        $this->assertSame((int)$user->id, $captured['userid']);
        $this->assertSame(\context_course::instance($course->id)->id, $captured['contextid']);
        $this->assertStringContainsString('SOCRATIC TUTOR MODE', $captured['prompttext']);
        $this->assertStringContainsString('What is photosynthesis?', $captured['prompttext']);
        $this->assertStringContainsString('Photosynthesis notes', $captured['prompttext']);
    }

    /**
     * A failed core_ai call is returned as a clear error.
     */
    public function test_process_question_core_ai_error(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('openai_apikey', 'block_helpai');
        set_config('searchmode', 'aionly', 'block_helpai');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        \core_ai\manager::user_policy_accepted($user->id, \context_course::instance($course->id)->id);

        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'Course notes',
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'notes.pdf',
            'mimetype' => 'application/pdf',
        ], '%PDF-1.4 (Chapter 1 introduction to the course and its learning outcomes for students.)');

        core_ai_client::set_test_handler(function () {
            return [
                'success' => false,
                'message' => get_string('noprovideravailable', 'block_helpai'),
            ];
        });

        $result = ai_handler::process_question('Where is chapter 1?', $course->id, $user->id);
        $this->assertFalse($result['success']);
        $this->assertTrue($result['aiused']);
        $this->assertSame(question_log::OUTCOME_ERROR, $result['outcome']);
        $this->assertSame(get_string('noprovideravailable', 'block_helpai'), $result['message']);
    }

    /**
     * Schema generation also goes through core_ai when it is available.
     */
    public function test_generate_pdf_schema_uses_core_ai(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        unset_config('openai_apikey', 'block_helpai');

        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        \core_ai\manager::user_policy_accepted(2, \context_course::instance($course->id)->id);
        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'Course notes',
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        $context = \context_module::instance($cm->id);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'notes.pdf',
            'mimetype' => 'application/pdf',
        ], '%PDF-1.4 (Chapter 1 introduction to the course and its learning outcomes for students.)');

        core_ai_client::set_test_handler(function (int $contextid, int $userid, string $prompttext) {
            return [
                'success' => true,
                'response' => "## Course notes\n\n1. Introduction",
            ];
        });

        $result = ai_handler::generate_pdf_schema($cm->id, $course->id);
        $this->assertTrue($result['success'], $result['message'] ?? '');
        $this->assertSame('Course notes', $result['pdfname']);
        $this->assertStringContainsString('Introduction', $result['outline']);
    }

    /**
     * Use site default inherits the plugin Socratic Tutor Mode setting.
     */
    public function test_socratic_instance_uses_site_default(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('socratictutor', 1, 'block_helpai');

        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $instance = $this->getDataGenerator()->create_block('helpai', [
            'parentcontextid' => $context->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object)['socratictutor' => 'default'])),
        ]);

        $this->assertTrue(ai_handler::is_socratic_enabled($course->id, $instance->id));

        set_config('socratictutor', 0, 'block_helpai');
        $this->assertFalse(ai_handler::is_socratic_enabled($course->id, $instance->id));
    }

    /**
     * A sticky HelpAI block is resolved by instance id, not only course context.
     */
    public function test_socratic_sticky_block_resolved_by_instanceid(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('socratictutor', 0, 'block_helpai');

        $category = $this->getDataGenerator()->create_category();
        $course = $this->getDataGenerator()->create_course(['category' => $category->id]);
        $instance = $this->getDataGenerator()->create_block('helpai', [
            'parentcontextid' => \context_coursecat::instance($category->id)->id,
            'showinsubcontexts' => 1,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object)['socratictutor' => '1'])),
        ]);

        $this->assertFalse(ai_handler::is_socratic_enabled($course->id));
        $this->assertTrue(ai_handler::is_socratic_enabled($course->id, $instance->id));
        $this->assertStringContainsString(
            'SOCRATIC TUTOR MODE',
            ai_handler::get_system_prompt($course->id, $instance->id)
        );
    }

    /**
     * A block instance from another course cannot override this course's Socratic setting.
     */
    public function test_socratic_rejects_blockinstanceid_from_another_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        set_config('socratictutor', 0, 'block_helpai');

        $coursea = $this->getDataGenerator()->create_course();
        $courseb = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_block('helpai', [
            'parentcontextid' => \context_course::instance($coursea->id)->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object)['socratictutor' => '0'])),
        ]);
        $foreign = $this->getDataGenerator()->create_block('helpai', [
            'parentcontextid' => \context_course::instance($courseb->id)->id,
            'pagetypepattern' => 'course-view-*',
            'configdata' => base64_encode(serialize((object)['socratictutor' => '1'])),
        ]);

        $this->assertFalse(ai_handler::is_socratic_enabled($coursea->id, $foreign->id));
        $this->assertStringNotContainsString(
            'SOCRATIC TUTOR MODE',
            ai_handler::get_system_prompt($coursea->id, $foreign->id)
        );
        $this->assertTrue(ai_handler::is_socratic_enabled($courseb->id, $foreign->id));
    }

    /**
     * Asking without accepting the AI policy returns the fallback error.
     */
    public function test_process_question_requires_ai_policy(): void {
        $this->resetAfterTest();
        unset_config('openai_apikey', 'block_helpai');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => 'Should not be called'];
        });

        $result = ai_handler::process_question('What is in the notes?', $course->id, $user->id);
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('aiusernotaccepted', 'block_helpai'), $result['message']);
    }

    /**
     * Asking is refused when AI tools are disabled in the course.
     */
    public function test_process_question_respects_disabled_course_ai(): void {
        global $DB;
        $this->skip_unless_course_ai_switch_available();
        $this->resetAfterTest();
        unset_config('openai_apikey', 'block_helpai');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $DB->set_field('course', 'enableaitools', 0, ['id' => $course->id]);
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        \core_ai\manager::user_policy_accepted($user->id, \context_course::instance($course->id)->id);
        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => 'Should not be called'];
        });

        $result = ai_handler::process_question('What is in the notes?', $course->id, $user->id);
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('aicontextdisabled', 'block_helpai'), $result['message']);
    }

    /**
     * core_ai text mode fails clearly when selected PDFs have no readable text.
     */
    public function test_process_question_core_ai_requires_readable_pdf_text(): void {
        $this->resetAfterTest();
        unset_config('openai_apikey', 'block_helpai');
        set_config('searchmode', 'aionly', 'block_helpai');
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $user = $generator->create_user();
        $generator->enrol_user($user->id, $course->id, 'student');
        $this->setUser($user);
        \core_ai\manager::user_policy_accepted($user->id, \context_course::instance($course->id)->id);

        $resource = $generator->create_module('resource', [
            'course' => $course->id,
            'name' => 'Scan',
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($cm->id)->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => 'scan.pdf',
            'mimetype' => 'application/pdf',
        ], '%PDF-1.4 binary-scan');

        core_ai_client::set_test_handler(function () {
            return ['success' => true, 'response' => 'Should not be called'];
        });

        $result = ai_handler::process_question('What is on the scan?', $course->id, $user->id);
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('nopdftextreadable', 'block_helpai'), $result['message']);

        $withfile = ai_handler::format_extracted_text(['name' => 'Scan'], '', true);
        $textonly = ai_handler::format_extracted_text(['name' => 'Scan'], '', false);
        $this->assertStringContainsString('attached file', $withfile);
        $this->assertStringNotContainsString('attached file', $textonly);
        $this->assertStringContainsString('No readable text could be extracted', $textonly);
    }

    /**
     * A legacy OpenAI key is enough when core_ai has no generate_text provider.
     */
    public function test_legacy_openai_key_used_when_core_ai_unavailable(): void {
        $this->resetAfterTest();
        core_ai_client::set_test_handler(null);
        unset_config('openai_apikey', 'block_helpai');
        $this->assertFalse(ai_handler::uses_core_ai());
        $this->assertFalse(ai_handler::is_ai_configured());

        set_config('openai_apikey', 'sk-test', 'block_helpai');
        $this->assertTrue(ai_handler::has_legacy_openai_key());
        $this->assertFalse(ai_handler::uses_core_ai());
        $this->assertTrue(ai_handler::is_ai_configured());
    }

    /**
     * Skip course AI switch tests on Moodle versions without enableaitools.
     */
    private function skip_unless_course_ai_switch_available(): void {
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
    }
}
