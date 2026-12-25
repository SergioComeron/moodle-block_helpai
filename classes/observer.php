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
 * Event observers that keep HelpAI caches in sync with course resources.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_helpai;

/**
 * Invalidate cached PDF text, search index rows, and schemas when resources change.
 */
class observer {
    /**
     * Drop cached data when a course resource is updated.
     *
     * @param \core\event\course_module_updated $event The event.
     */
    public static function course_module_updated(\core\event\course_module_updated $event): void {
        self::invalidate_resource_module($event);
    }

    /**
     * Drop cached data when a course resource is deleted.
     *
     * @param \core\event\course_module_deleted $event The event.
     */
    public static function course_module_deleted(\core\event\course_module_deleted $event): void {
        self::invalidate_resource_module($event);
    }

    /**
     * Drop all HelpAI course caches when a course is deleted.
     *
     * @param \core\event\course_deleted $event The event.
     */
    public static function course_deleted(\core\event\course_deleted $event): void {
        pdf_indexer::clear_course_cache((int)$event->objectid);
    }

    /**
     * Invalidate one resource module when the event belongs to mod_resource.
     *
     * @param \core\event\base $event Module event.
     */
    private static function invalidate_resource_module(\core\event\base $event): void {
        $modulename = $event->other['modulename'] ?? '';
        if ($modulename !== 'resource') {
            return;
        }
        pdf_indexer::invalidate_cmid((int)$event->courseid, (int)$event->contextinstanceid);
    }
}
