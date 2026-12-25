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
 * Ad-hoc task that indexes PDFs for one course.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_helpai\task;

use block_helpai\pdf_indexer;

/**
 * Index course PDFs outside the student request path.
 */
class index_course_pdfs extends \core\task\adhoc_task {
    /**
     * Task name shown in the admin task log.
     *
     * @return string
     */
    public function get_name() {
        return get_string('taskindexcoursepdfs', 'block_helpai');
    }

    /**
     * Index PDFs for the course stored in custom data.
     */
    public function execute() {
        $data = $this->get_custom_data();
        $courseid = (int)($data->courseid ?? 0);
        if ($courseid <= 1) {
            return;
        }
        pdf_indexer::index_course_pdfs($courseid);
    }

    /**
     * Queue indexing for a course if a matching ad-hoc task is not already waiting.
     *
     * @param int $courseid Course ID.
     */
    public static function queue_for_course(int $courseid): void {
        if ($courseid <= 1) {
            return;
        }
        $task = new self();
        $task->set_custom_data((object)['courseid' => $courseid]);
        $task->set_component('block_helpai');
        \core\task\manager::queue_adhoc_task($task, true);
    }
}
