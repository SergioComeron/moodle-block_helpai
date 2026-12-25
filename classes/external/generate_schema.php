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
 * External service for generating PDF schema/outline.
 *
 * Forced regeneration is limited to users with block/helpai:viewhistory.
 * That capability is already granted to teachers, editing teachers, and
 * managers, and is the same course-level check used for the question log
 * and the daily-cap exemption. block/helpai:addinstance is a block-context
 * capability for placing the block, so it is the wrong gate for this
 * course webservice.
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
use block_helpai\ai_handler;
use block_helpai\core_ai_client;
use block_helpai\pdf_processor;
use block_helpai\question_log;

/**
 * External service to generate schema for a PDF.
 */
class generate_schema extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'cmid' => new external_value(PARAM_INT, 'Course module ID'),
            'regenerate' => new external_value(
                PARAM_BOOL,
                'Force regeneration of an existing schema',
                VALUE_DEFAULT,
                false
            ),
        ]);
    }

    /**
     * Generate schema/outline for a PDF.
     *
     * @param int $courseid Course ID.
     * @param int $cmid Course module ID.
     * @param bool $regenerate Force regeneration when the caller is allowed.
     * @return array Schema data.
     */
    public static function execute($courseid, $cmid, $regenerate = false) {
        global $DB, $USER;

        // Validate parameters.
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'cmid' => $cmid,
            'regenerate' => $regenerate,
        ]);

        // Check capabilities.
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('block/helpai:askquestion', $context);

        $pdf = pdf_processor::get_visible_pdf($params['courseid'], $params['cmid'], $USER->id);
        if (!$pdf) {
            return [
                'success' => false,
                'outline' => '',
                'pdfname' => '',
                'timecreated' => 0,
                'error' => get_string('nopdfsavailable', 'block_helpai'),
            ];
        }

        if (!empty($params['regenerate']) && !has_capability('block/helpai:viewhistory', $context)) {
            return [
                'success' => false,
                'outline' => '',
                'pdfname' => '',
                'timecreated' => 0,
                'error' => get_string('regeneratenotallowed', 'block_helpai'),
            ];
        }

        if (ai_handler::uses_core_ai() && core_ai_client::policy_required_and_missing((int)$USER->id)) {
            return [
                'success' => false,
                'outline' => '',
                'pdfname' => '',
                'timecreated' => 0,
                'error' => get_string('aiusernotaccepted', 'block_helpai'),
            ];
        }

        $lock = question_log::acquire_daily_lock($USER->id, $params['courseid']);
        if (!$lock) {
            return [
                'success' => false,
                'outline' => '',
                'pdfname' => '',
                'timecreated' => 0,
                'error' => get_string('aierror', 'block_helpai'),
            ];
        }

        try {
            // Check if schema already exists and still matches the current PDF bytes.
            $existing = $DB->get_record('block_helpai_schemas', [
                'courseid' => $params['courseid'],
                'cmid' => $params['cmid'],
            ]);

            $stale = $existing && (empty($existing->contenthash) || $existing->contenthash !== $pdf['contenthash']);
            $forceregenerate = !empty($params['regenerate']);

            if ($existing && !$stale && !$forceregenerate) {
                return [
                    'success' => true,
                    'outline' => $existing->outline,
                    'pdfname' => $existing->pdfname,
                    'timecreated' => $existing->timecreated,
                ];
            }

            if (question_log::has_reached_daily_limit($USER->id, $params['courseid'], $context)) {
                $limit = question_log::get_daily_limit();
                $message = get_string('dailylimitreached', 'block_helpai', $limit);
                question_log::log(
                    $USER->id,
                    $params['courseid'],
                    get_string('schemalogquestion', 'block_helpai', $pdf['name']),
                    $message,
                    false,
                    question_log::OUTCOME_LIMIT_HIT
                );
                return [
                    'success' => false,
                    'outline' => '',
                    'pdfname' => '',
                    'timecreated' => 0,
                    'error' => $message,
                ];
            }

            // Generate new schema using AI.
            $result = ai_handler::generate_pdf_schema($params['cmid'], $params['courseid']);
            $logquestion = get_string('schemalogquestion', 'block_helpai', $pdf['name']);

            if ($result['success']) {
                $now = time();
                if ($existing) {
                    $existing->pdfname = $result['pdfname'];
                    $existing->outline = $result['outline'];
                    $existing->contenthash = $result['contenthash'] ?? $pdf['contenthash'];
                    $existing->timemodified = $now;
                    $DB->update_record('block_helpai_schemas', $existing);
                    $timecreated = $existing->timecreated;
                } else {
                    $record = new \stdClass();
                    $record->courseid = $params['courseid'];
                    $record->cmid = $params['cmid'];
                    $record->pdfname = $result['pdfname'];
                    $record->outline = $result['outline'];
                    $record->contenthash = $result['contenthash'] ?? $pdf['contenthash'];
                    $record->timecreated = $now;
                    $record->timemodified = $now;
                    $DB->insert_record('block_helpai_schemas', $record);
                    $timecreated = $now;
                }

                question_log::log(
                    $USER->id,
                    $params['courseid'],
                    $logquestion,
                    $result['outline'],
                    true,
                    question_log::OUTCOME_ANSWERED
                );

                return [
                    'success' => true,
                    'outline' => $result['outline'],
                    'pdfname' => $result['pdfname'],
                    'timecreated' => $timecreated,
                ];
            }

            $errormessage = $result['message'] ?? get_string('aierror', 'block_helpai');
            question_log::log(
                $USER->id,
                $params['courseid'],
                $logquestion,
                $errormessage,
                true,
                question_log::OUTCOME_ERROR
            );

            return [
                'success' => false,
                'outline' => '',
                'pdfname' => '',
                'timecreated' => 0,
                'error' => $errormessage,
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns() {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success status'),
            'outline' => new external_value(PARAM_RAW, 'Generated outline/schema'),
            'pdfname' => new external_value(PARAM_TEXT, 'PDF name'),
            'timecreated' => new external_value(PARAM_INT, 'Creation timestamp'),
            'error' => new external_value(PARAM_TEXT, 'Error message', VALUE_OPTIONAL),
        ]);
    }
}
