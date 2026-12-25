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
 * External service for getting chat history.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_helpai\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_value;
use core_external\external_single_structure;
use core_external\external_multiple_structure;

/**
 * External service to get chat history.
 */
class get_history extends external_api {
    /** Default number of recent messages returned when limit is omitted. */
    const DEFAULT_LIMIT = 20;

    /** Hard cap for a single history page. */
    const MAX_LIMIT = 100;

    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'limit' => new external_value(
                PARAM_INT,
                'Maximum number of recent messages to return',
                VALUE_DEFAULT,
                self::DEFAULT_LIMIT
            ),
            'offset' => new external_value(
                PARAM_INT,
                'Number of newer messages to skip when loading older pages',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Get chat history for the current user in a course.
     *
     * Messages are returned in chronological order. Offset 0 is the most
     * recent page so the UI can load older turns on demand.
     *
     * @param int $courseid Course ID.
     * @param int $limit Maximum messages to return.
     * @param int $offset Number of newer messages to skip.
     * @return array History data.
     */
    public static function execute($courseid, $limit = self::DEFAULT_LIMIT, $offset = 0) {
        global $USER, $DB;

        // Validate parameters.
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'limit' => $limit,
            'offset' => $offset,
        ]);

        $limit = (int)$params['limit'];
        if ($limit < 1) {
            $limit = self::DEFAULT_LIMIT;
        }
        if ($limit > self::MAX_LIMIT) {
            $limit = self::MAX_LIMIT;
        }
        $offset = max(0, (int)$params['offset']);

        // Check capabilities.
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('block/helpai:askquestion', $context);

        $conditions = [
            'userid' => $USER->id,
            'courseid' => $params['courseid'],
        ];
        $total = $DB->count_records('block_helpai_history', $conditions);

        // Fetch newest first, then reverse so the page is chronological.
        $history = $DB->get_records(
            'block_helpai_history',
            $conditions,
            'timecreated DESC, id DESC',
            '*',
            $offset,
            $limit
        );
        $history = array_reverse($history);

        $result = [];
        foreach ($history as $record) {
            $result[] = [
                'role' => $record->role,
                'message' => $record->message,
                'timecreated' => $record->timecreated,
            ];
        }

        return [
            'history' => $result,
            'hasmore' => ($offset + count($result)) < $total,
        ];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'history' => new external_multiple_structure(
                new external_single_structure([
                    'role' => new external_value(PARAM_TEXT, 'Message role (user or assistant)'),
                    'message' => new external_value(PARAM_RAW, 'Message content'),
                    'timecreated' => new external_value(PARAM_INT, 'Timestamp'),
                ])
            ),
            'hasmore' => new external_value(PARAM_BOOL, 'Whether older messages remain'),
        ]);
    }
}
