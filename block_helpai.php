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
 * HelpAI block main class.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * HelpAI course block.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class block_helpai extends block_base {
    /**
     * Initialize the block.
     */
    public function init() {
        $this->title = get_string('pluginname', 'block_helpai');
    }

    /**
     * Returns the block content.
     *
     * @return stdClass The block content.
     */
    public function get_content() {
        global $USER;

        if ($this->content !== null) {
            return $this->content;
        }

        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';

        // Get the course context.
        $context = $this->page->context;

        // Only show in course context.
        if ($context->contextlevel != CONTEXT_COURSE) {
            $this->content->text = get_string('notincourse', 'block_helpai');
            return $this->content;
        }

        if (!isloggedin() || isguestuser()) {
            $this->content->text = get_string('loginrequired', 'block_helpai');
            return $this->content;
        }

        if (!has_capability('block/helpai:askquestion', $context)) {
            $this->content->text = get_string('noaskpermission', 'block_helpai');
            return $this->content;
        }

        // Get courseid from context.
        $courseid = $context->instanceid;

        $jsconfig = [
            'courseid' => (int)$courseid,
            'contextid' => (int)$this->context->id,
            'blockinstanceid' => (int)$this->instance->id,
            'userid' => (int)$USER->id,
            'requirepolicy' => \block_helpai\ai_handler::uses_core_ai(),
            'canregenerate' => has_capability('block/helpai:viewhistory', $context),
            'uniqid' => 'helpai-' . (int)$this->instance->id,
        ];

        // Initialize JavaScript modules.
        $this->page->requires->js_call_amd('block_helpai/chat', 'init', [$jsconfig]);
        $this->page->requires->js_call_amd('block_helpai/schemas', 'init', [$jsconfig]);

        $renderable = new \block_helpai\output\main(
            (int)$courseid,
            (int)$this->instance->id,
            has_capability('block/helpai:viewhistory', $context)
        );
        $this->content->text = $this->page->get_renderer('block_helpai')->render($renderable);

        return $this->content;
    }

    /**
     * Locations where the block can be displayed.
     *
     * @return array
     */
    public function applicable_formats() {
        return [
            'course-view' => true,
            'mod' => false,
            'my' => false,
        ];
    }

    /**
     * Allow multiple instances of this block.
     *
     * @return bool
     */
    public function instance_allow_multiple() {
        return false;
    }

    /**
     * Does this block have global settings?
     *
     * @return bool
     */
    public function has_config() {
        return true;
    }
}
