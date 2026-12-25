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
 * Renderable for the HelpAI block interface.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace block_helpai\output;

use renderable;
use renderer_base;
use templatable;

/**
 * Template context for the HelpAI chat and schemas UI.
 *
 * @package    block_helpai
 * @copyright  2025–2026 Sergio Comerón
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class main implements renderable, templatable {
    /** @var int Course ID. */
    private $courseid;

    /** @var int Block instance ID. */
    private $instanceid;

    /** @var bool Whether the current user can open the teacher question log. */
    private $canviewhistory;

    /**
     * Constructor.
     *
     * @param int $courseid Course ID.
     * @param int $instanceid Block instance ID.
     * @param bool $canviewhistory Whether the question log link should be shown.
     */
    public function __construct(int $courseid, int $instanceid, bool $canviewhistory) {
        $this->courseid = $courseid;
        $this->instanceid = $instanceid;
        $this->canviewhistory = $canviewhistory;
    }

    /**
     * Export data for the Mustache template.
     *
     * @param renderer_base $output Renderer.
     * @return array Template context.
     */
    public function export_for_template(renderer_base $output): array {
        $uniqid = 'helpai-' . $this->instanceid;
        $reporturl = '';
        if ($this->canviewhistory) {
            $reporturl = (new \moodle_url('/blocks/helpai/report.php', ['id' => $this->courseid]))->out(false);
        }

        $quickactions = [];
        foreach (['quickaction1', 'quickaction2', 'quickaction3'] as $key) {
            $text = get_string($key, 'block_helpai');
            $quickactions[] = [
                'text' => $text,
                'question' => $text,
            ];
        }

        return [
            'uniqid' => $uniqid,
            'courseid' => $this->courseid,
            'instanceid' => $this->instanceid,
            'canviewhistory' => $this->canviewhistory,
            'reporturl' => $reporturl,
            'tablistlabel' => get_string('tablistlabel', 'block_helpai'),
            'chatlabel' => get_string('chat', 'block_helpai'),
            'schemaslabel' => get_string('schemas', 'block_helpai'),
            'viewquestionlog' => get_string('viewquestionlog', 'block_helpai'),
            'clearhistory' => get_string('clearhistory', 'block_helpai'),
            'quickactions' => $quickactions,
            'quickactionslabel' => get_string('quickactions', 'block_helpai'),
            'loadoldermessages' => get_string('loadoldermessages', 'block_helpai'),
            'welcomemessage' => get_string('welcomemessage', 'block_helpai'),
            'questionlabel' => get_string('questionlabel', 'block_helpai'),
            'askquestion' => get_string('askquestion', 'block_helpai'),
            'send' => get_string('send', 'block_helpai'),
            'schemasdescription' => get_string('schemas_description', 'block_helpai'),
            'loadingpdfs' => get_string('loading_pdfs', 'block_helpai'),
            'closeschema' => get_string('close_schema', 'block_helpai'),
        ];
    }
}
