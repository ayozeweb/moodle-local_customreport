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
 * People taking part in training actions.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport\local;

/**
 * Who takes part in the configured training actions. Nothing is kept about anybody else.
 */
class participants {
    /**
     * SQL with the ids of the users enrolled now or before in a course with a training action.
     *
     * @return string Without parameters.
     */
    public static function sql(): string {
        return "SELECT ue.userid
                  FROM {user_enrolments} ue
                  JOIN {enrol} e ON e.id = ue.enrolid
                  JOIN {local_customreport_action} a ON a.courseid = e.courseid
                 UNION
                SELECT en.userid
                  FROM {local_customreport_enrol} en
                 UNION
                SELECT p.userid
                  FROM {local_customreport_progress} p";
    }

    /**
     * Ids of the participants.
     *
     * @return array userid => userid
     */
    public static function ids(): array {
        global $DB;
        $ids = array_map('intval', $DB->get_fieldset_sql(self::sql()));
        return array_combine($ids, $ids);
    }

    /**
     * Learners and tutors whose identity document the web service may need.
     *
     * @return int[]
     */
    public static function with_identity(): array {
        global $DB;
        $ids = [];
        $courses = [];
        foreach ($DB->get_records('local_customreport_action') as $action) {
            // The configuration of a deleted course is kept during the control period.
            $courses[$action->courseid] = $courses[$action->courseid]
                ?? $DB->record_exists('course', ['id' => $action->courseid]);
            if ($courses[$action->courseid]) {
                $ids = array_merge(
                    $ids,
                    \local_customreport\sepe\builder::learners_of($action),
                    \local_customreport\sepe\builder::tutors_of($action)
                );
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Delete what was stored about people who do not take part in any training action.
     *
     * @return int Number of identity documents deleted.
     */
    public static function purge_others(): int {
        global $DB;
        $participants = self::sql();
        $DB->delete_records_select('local_customreport_usage', "courseid = 0 AND userid NOT IN ($participants)");
        $DB->delete_records_select('local_customreport_cursor', "isopen = 0 AND userid NOT IN ($participants)");
        $tutors = array_flip(self::with_identity());
        $deleted = 0;
        $others = $DB->get_fieldset_select('local_customreport_idoc', 'userid', "userid NOT IN ($participants)");
        foreach ($others as $userid) {
            if (!isset($tutors[$userid])) {
                $DB->delete_records('local_customreport_idoc', ['userid' => $userid]);
                $deleted++;
            }
        }
        return $deleted;
    }
}
