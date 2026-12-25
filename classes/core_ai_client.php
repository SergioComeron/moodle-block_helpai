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
 * Thin wrapper around Moodle's core_ai generate_text action.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_helpai;

/**
 * Call the site AI provider configured in Moodle (for example aiprovider_xai).
 */
class core_ai_client {
    /** @var callable|null PHPUnit stand-in for process_action. */
    private static $testhandler = null;

    /**
     * Replace the live core_ai call during PHPUnit.
     *
     * The handler receives contextid, userid and prompttext and must return
     * an array with success, and either response or message.
     *
     * @param callable|null $handler Test handler, or null to restore the live client.
     */
    public static function set_test_handler(?callable $handler): void {
        if (!defined('PHPUNIT_TEST') || !PHPUNIT_TEST) {
            throw new \coding_exception('The core_ai test handler is only available in PHPUnit.');
        }
        self::$testhandler = $handler;
    }

    /**
     * Whether Moodle's AI subsystem classes are present (Moodle 4.5+).
     *
     * @return bool
     */
    public static function is_present(): bool {
        return class_exists('\\core\\di')
            && class_exists('\\core_ai\\manager')
            && class_exists('\\core_ai\\aiactions\\generate_text');
    }

    /**
     * Whether generate_text can run with a configured, enabled provider.
     *
     * @return bool
     */
    public static function is_available(): bool {
        if (self::$testhandler !== null) {
            return true;
        }
        if (!self::is_present()) {
            return false;
        }
        try {
            $manager = \core\di::get(\core_ai\manager::class);
            return self::generate_text_available($manager);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Ask a manager whether generate_text is available.
     *
     * Moodle 4.5 exposes is_action_available() as a static method; 5.0+ uses
     * an instance method. Calling it on the instance works on both.
     *
     * @param object $manager A \core_ai\manager or a test stand-in.
     * @return bool
     */
    public static function generate_text_available(object $manager): bool {
        if (!method_exists($manager, 'is_action_available')) {
            return false;
        }
        return (bool)$manager->is_action_available(\core_ai\aiactions\generate_text::class);
    }

    /**
     * Generate text through core_ai.
     *
     * @param int $contextid Context id for the action (course context).
     * @param int $userid User requesting the action.
     * @param string $prompttext Flattened prompt.
     * @return array{success:bool,response?:string,message?:string}
     */
    public static function generate_text(int $contextid, int $userid, string $prompttext): array {
        if (!self::is_present() && self::$testhandler === null) {
            return [
                'success' => false,
                'message' => get_string('noprovideravailable', 'block_helpai'),
            ];
        }

        $gate = self::request_gate($contextid, $userid);
        if ($gate !== null) {
            return $gate;
        }

        if (self::$testhandler !== null) {
            $result = (self::$testhandler)($contextid, $userid, $prompttext);
            return self::normalise_result(is_array($result) ? $result : []);
        }

        try {
            $manager = \core\di::get(\core_ai\manager::class);

            if (!self::generate_text_available($manager)) {
                return [
                    'success' => false,
                    'message' => get_string('noprovideravailable', 'block_helpai'),
                ];
            }

            $action = new \core_ai\aiactions\generate_text(
                contextid: $contextid,
                userid: $userid,
                prompttext: $prompttext,
            );
            $response = $manager->process_action($action);
        } catch (\Throwable $e) {
            debugging('HelpAI core_ai generate_text failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return [
                'success' => false,
                'message' => get_string('aierror', 'block_helpai'),
            ];
        }

        if (!$response->get_success()) {
            $detail = trim((string)$response->get_errormessage());
            if ($detail === '' && method_exists($response, 'get_error')) {
                $detail = trim((string)$response->get_error());
            }
            debugging('HelpAI core_ai provider error: ' . $detail, DEBUG_DEVELOPER);
            return [
                'success' => false,
                'message' => get_string('aierror', 'block_helpai'),
            ];
        }

        $data = $response->get_response_data();
        $text = isset($data['generatedcontent']) && is_string($data['generatedcontent'])
            ? $data['generatedcontent'] : '';
        if ($text === '') {
            return [
                'success' => false,
                'message' => get_string('invalidairesponse', 'block_helpai'),
            ];
        }

        return [
            'success' => true,
            'response' => $text,
        ];
    }

    /**
     * Whether this user must accept Moodle's AI policy before a core_ai request.
     *
     * @param int $userid User ID.
     * @return bool
     */
    public static function policy_required_and_missing(int $userid): bool {
        if (!self::is_available()) {
            return false;
        }
        if (!method_exists('\\core_ai\\manager', 'get_user_policy_status')) {
            return false;
        }
        return !\core_ai\manager::get_user_policy_status($userid);
    }

    /**
     * Check course AI switches and the user policy before calling a provider.
     *
     * @param int $contextid Context id.
     * @param int $userid User ID.
     * @return array|null Error result, or null when the request may proceed.
     */
    public static function request_gate(int $contextid, int $userid): ?array {
        if (!self::is_present()) {
            return null;
        }

        try {
            $manager = \core\di::get(\core_ai\manager::class);
            $context = \context::instance_by_id($contextid, IGNORE_MISSING);
            if (
                $context && method_exists($manager, 'is_action_enabled_in_context')
                    && !$manager->is_action_enabled_in_context($context, \core_ai\aiactions\generate_text::class)
            ) {
                return [
                    'success' => false,
                    'message' => get_string('aicontextdisabled', 'block_helpai'),
                ];
            }
        } catch (\Throwable $e) {
            debugging('HelpAI core_ai request gate failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return [
                'success' => false,
                'message' => get_string('aierror', 'block_helpai'),
            ];
        }

        if (self::policy_required_and_missing($userid)) {
            return [
                'success' => false,
                'message' => get_string('aiusernotaccepted', 'block_helpai'),
            ];
        }

        return null;
    }

    /**
     * Ensure a test handler result has the expected keys.
     *
     * @param array $result Handler result.
     * @return array{success:bool,response?:string,message?:string}
     */
    private static function normalise_result(array $result): array {
        $success = !empty($result['success']);
        if ($success) {
            $text = isset($result['response']) ? (string)$result['response'] : '';
            if ($text === '') {
                return [
                    'success' => false,
                    'message' => get_string('invalidairesponse', 'block_helpai'),
                ];
            }
            return [
                'success' => true,
                'response' => $text,
            ];
        }
        $message = isset($result['message']) ? (string)$result['message'] : '';
        if ($message === '') {
            $message = get_string('aierror', 'block_helpai');
        }
        return [
            'success' => false,
            'message' => $message,
        ];
    }
}
