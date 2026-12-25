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
 * External service for processing questions.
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
use block_helpai\ai_handler;
use block_helpai\core_ai_client;
use block_helpai\question_log;

/**
 * External service to process user questions.
 */
class process_question extends external_api {
    /**
     * Returns description of method parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters() {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'question' => new external_value(PARAM_RAW, 'User question'),
            'blockinstanceid' => new external_value(
                PARAM_INT,
                'HelpAI block instance ID',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Process a question and return AI response.
     *
     * @param int $courseid Course ID.
     * @param string $question User question.
     * @param int $blockinstanceid Active HelpAI block instance id, or 0.
     * @return array Response data.
     */
    public static function execute($courseid, $question, $blockinstanceid = 0) {
        global $USER, $DB;

        // Validate parameters. Do not log the question text.
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'question' => $question,
            'blockinstanceid' => $blockinstanceid,
        ]);

        if (\core_text::strlen($params['question']) > ai_handler::MAX_QUESTION_CHARS) {
            throw new \invalid_parameter_exception(get_string('questiontoolong', 'block_helpai'));
        }

        // Check capabilities.
        $context = \context_course::instance($params['courseid']);
        self::validate_context($context);
        require_capability('block/helpai:askquestion', $context);

        // Ask for Moodle's AI policy before storing history or calling core_ai.
        if (ai_handler::uses_core_ai() && core_ai_client::policy_required_and_missing((int)$USER->id)) {
            return [
                'success' => false,
                'message' => get_string('aiusernotaccepted', 'block_helpai'),
                'pdfs' => [],
            ];
        }

        $lock = question_log::acquire_daily_lock($USER->id, $params['courseid']);
        if (!$lock) {
            return [
                'success' => false,
                'message' => get_string('aierror', 'block_helpai'),
                'pdfs' => [],
            ];
        }

        try {
            // Enforce the student daily cap before calling the AI provider.
            if (question_log::has_reached_daily_limit($USER->id, $params['courseid'], $context)) {
                $limit = question_log::get_daily_limit();
                $message = get_string('dailylimitreached', 'block_helpai', $limit);
                question_log::log(
                    $USER->id,
                    $params['courseid'],
                    $params['question'],
                    $message,
                    false,
                    question_log::OUTCOME_LIMIT_HIT
                );
                return [
                    'success' => false,
                    'message' => $message,
                    'pdfs' => [],
                ];
            }

            // Save user question to personal chat history.
            $userhistory = new \stdClass();
            $userhistory->userid = $USER->id;
            $userhistory->courseid = $params['courseid'];
            $userhistory->role = 'user';
            $userhistory->message = $params['question'];
            $userhistory->timecreated = time();
            $DB->insert_record('block_helpai_history', $userhistory);

            // Process the question.
            $result = ai_handler::process_question(
                $params['question'],
                $params['courseid'],
                $USER->id,
                false,
                (int)$params['blockinstanceid']
            );

            // Ensure required fields are present and properly typed.
            if (!isset($result['success'])) {
                $result['success'] = false;
            }
            if (!isset($result['message'])) {
                $result['message'] = '';
            }
            if (!isset($result['pdfs'])) {
                $result['pdfs'] = [];
            }
            $result['success'] = (bool)$result['success'];

            $outcome = question_log::outcome_from_result($result);
            $aiused = !empty($result['aiused']);

            question_log::log(
                $USER->id,
                $params['courseid'],
                $params['question'],
                $result['message'],
                $aiused,
                $outcome
            );

            // Save assistant response to personal chat history.
            if (!empty($result['message'])) {
                $assistanthistory = new \stdClass();
                $assistanthistory->userid = $USER->id;
                $assistanthistory->courseid = $params['courseid'];
                $assistanthistory->role = 'assistant';
                $assistanthistory->message = $result['message'];
                $assistanthistory->timecreated = time();
                $DB->insert_record('block_helpai_history', $assistanthistory);
            }

            // Do not leak internal flags through the webservice return.
            unset($result['aiused'], $result['outcome']);

            return $result;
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
            'message' => new external_value(PARAM_RAW, 'Response message'),
            'pdfs' => new external_multiple_structure(
                new external_single_structure([
                    'name' => new external_value(PARAM_TEXT, 'PDF name'),
                    'filename' => new external_value(PARAM_TEXT, 'PDF filename'),
                    'cmid' => new external_value(PARAM_INT, 'Course module ID'),
                ]),
                'Referenced PDFs',
                VALUE_OPTIONAL
            ),
        ]);
    }
}
