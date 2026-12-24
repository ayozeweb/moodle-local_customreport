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
 * A follow-up report with personal data was downloaded.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport\event;

/**
 * A follow-up report with personal data was downloaded.
 */
class report_exported extends \core\event\base {
    /**
     * Event data.
     */
    protected function init() {
        $this->data['crud'] = 'r';
        $this->data['edulevel'] = self::LEVEL_OTHER;
        $this->data['objecttable'] = 'local_customreport_action';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event_report_exported', 'local_customreport');
    }

    /**
     * Description for the log.
     *
     * @return string
     */
    public function get_description() {
        $text = "The user with id '$this->userid' downloaded the '{$this->other['report']}' follow-up report"
            . " ({$this->other['format']}) of the course with id '$this->courseid'";
        return $text . ($this->relateduserid ? " about the user with id '$this->relateduserid'." : '.');
    }

    /**
     * Page of the event.
     *
     * @return \moodle_url
     */
    public function get_url() {
        $page = $this->other['report'] === 'student' ? 'student' : ($this->other['report'] === 'tutor' ? 'tutor' : 'report');
        $params = ['id' => $this->courseid, 'groupid' => $this->other['groupid']];
        if ($this->relateduserid) {
            $params['userid'] = $this->relateduserid;
        }
        return new \moodle_url('/local/customreport/' . $page . '.php', $params);
    }

    /**
     * Record that the current user gets a report.
     *
     * @param \stdClass $action
     * @param string $report 'followup', 'student' or 'tutor'.
     * @param string $format 'html', 'print', 'csv' or 'xml'.
     * @param int $userid Learner of an individual report.
     */
    public static function log(\stdClass $action, string $report, string $format = 'html', int $userid = 0): void {
        $data = ['context' => \context_course::instance($action->courseid), 'objectid' => $action->id,
            'other' => ['report' => $report, 'format' => $format, 'groupid' => (int) $action->groupid]];
        if ($userid) {
            $data['relateduserid'] = $userid;
        }
        self::create($data)->trigger();
    }
}
