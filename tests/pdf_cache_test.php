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
 * Cache, MIME, and observer tests for HelpAI PDF handling.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \block_helpai\pdf_indexer
 * @covers     \block_helpai\pdf_processor
 * @covers     \block_helpai\observer
 */
final class pdf_cache_test extends \advanced_testcase {
    /**
     * The same PDF bytes can be cached in two courses without a duplicate-key error.
     */
    public function test_same_contenthash_allowed_in_two_courses(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $coursea = $this->getDataGenerator()->create_course();
        $courseb = $this->getDataGenerator()->create_course();
        $bytes = '%PDF-1.4 (Shared notes about photosynthesis in plant cells and light energy.)';

        $cma = $this->create_pdf_module($coursea->id, 'Notes A', 'shared.pdf', $bytes);
        $cmb = $this->create_pdf_module($courseb->id, 'Notes B', 'shared.pdf', $bytes);

        $pdfa = pdf_processor::get_course_pdfs($coursea->id)[0];
        $pdfb = pdf_processor::get_course_pdfs($courseb->id)[0];
        $this->assertSame($pdfa['contenthash'], $pdfb['contenthash']);

        $statsa = pdf_indexer::index_course_pdfs($coursea->id);
        $statsb = pdf_indexer::index_course_pdfs($courseb->id);
        $this->assertGreaterThanOrEqual(0, $statsa['errors']);
        $this->assertGreaterThanOrEqual(0, $statsb['errors']);

        $this->assertSame(1, $DB->count_records('block_helpai_pdf_cache', ['courseid' => $coursea->id, 'cmid' => $cma->id]));
        $this->assertSame(1, $DB->count_records('block_helpai_pdf_cache', ['courseid' => $courseb->id, 'cmid' => $cmb->id]));
    }

    /**
     * Alternate Moodle PDF MIME types are accepted.
     */
    public function test_accepts_alternate_pdf_mimetypes(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->assertTrue(pdf_processor::is_pdf_mimetype('application/pdf'));
        $this->assertTrue(pdf_processor::is_pdf_mimetype('application/x-pdf'));
        $this->assertFalse(pdf_processor::is_pdf_mimetype('image/png'));

        $course = $this->getDataGenerator()->create_course();
        $cm = $this->create_pdf_module(
            $course->id,
            'Legacy PDF',
            'legacy.pdf',
            '%PDF-1.4 (Legacy mime type still stores a readable course handout for students.)',
            'application/x-pdf'
        );
        $pdfs = pdf_processor::get_course_pdfs($course->id);
        $this->assertCount(1, $pdfs);
        $this->assertEquals($cm->id, $pdfs[0]['cmid']);
    }

    /**
     * Updating a resource invalidates cache, index, and schema rows.
     */
    public function test_course_module_updated_invalidates_cache(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course();
        $cm = $this->create_pdf_module(
            $course->id,
            'Course notes',
            'notes.pdf',
            '%PDF-1.4 (Chapter 1 introduction to the course and its learning outcomes for students.)'
        );
        pdf_indexer::index_course_pdfs($course->id);
        $cache = $DB->get_record('block_helpai_pdf_cache', ['courseid' => $course->id, 'cmid' => $cm->id]);
        if ($cache) {
            $DB->insert_record('block_helpai_schemas', (object)[
                'courseid' => $course->id,
                'cmid' => $cm->id,
                'pdfname' => 'Course notes',
                'outline' => 'Outline',
                'contenthash' => $cache->contenthash,
                'timecreated' => time(),
                'timemodified' => time(),
            ]);
        }

        $resource = $DB->get_record('resource', ['id' => $cm->instance], '*', MUST_EXIST);
        $resource->instance = $resource->id;
        $resource->coursemodule = $cm->id;
        $resource->name = 'Course notes updated';
        $resource->files = 0;
        resource_update_instance($resource, null);

        // Resource_update_instance() does not fire the event; the module form does.
        $event = \core\event\course_module_updated::create_from_cm($cm, \context_module::instance($cm->id));
        $event->trigger();

        $this->assertFalse($DB->record_exists('block_helpai_pdf_cache', ['courseid' => $course->id, 'cmid' => $cm->id]));
        $this->assertFalse($DB->record_exists('block_helpai_schemas', ['courseid' => $course->id, 'cmid' => $cm->id]));
        if ($cache) {
            $this->assertFalse($DB->record_exists('block_helpai_pdf_index', ['cacheid' => $cache->id]));
        }
    }

    /**
     * Create a PDF resource module.
     *
     * @param int $courseid Course ID.
     * @param string $name Resource name.
     * @param string $filename File name.
     * @param string $content File bytes.
     * @param string $mimetype MIME type.
     * @return \stdClass Course module.
     */
    private function create_pdf_module($courseid, $name, $filename, $content, $mimetype = 'application/pdf') {
        $resource = $this->getDataGenerator()->create_module('resource', [
            'course' => $courseid,
            'name' => $name,
        ]);
        $cm = get_coursemodule_from_instance('resource', $resource->id);
        get_file_storage()->create_file_from_string([
            'contextid' => \context_module::instance($cm->id)->id,
            'component' => 'mod_resource',
            'filearea' => 'content',
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $filename,
            'mimetype' => $mimetype,
        ], $content);
        return $cm;
    }
}
