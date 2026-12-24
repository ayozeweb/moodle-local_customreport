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
 * Catalogue of withdrawal causes.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport\local;

/**
 * Configurable catalogue of withdrawal causes and their assignment to withdrawals.
 */
class cause_manager {
    /** @var string[] Default cause codes. */
    const DEFAULTS = ['placement', 'work', 'personal', 'health', 'content', 'technical', 'other'];

    /**
     * Insert the default causes that do not exist.
     */
    public static function install_defaults(): void {
        global $DB;
        foreach (self::DEFAULTS as $i => $code) {
            if (!$DB->record_exists('local_customreport_cause', ['code' => $code])) {
                $DB->insert_record('local_customreport_cause', (object) [
                    'code' => $code,
                    'name' => get_string('cause_' . $code, 'local_customreport'),
                    'sortorder' => $i + 1,
                    'enabled' => 1,
                ]);
            }
        }
    }

    /**
     * Enabled causes indexed by id.
     *
     * @return string[]
     */
    public static function get_menu(): array {
        global $DB;
        return $DB->get_records_menu('local_customreport_cause', ['enabled' => 1], 'sortorder', 'id, name');
    }

    /**
     * Name of a cause as plain text (multilang filters applied, not escaped).
     *
     * @param string $name
     * @return string
     */
    public static function format_name(string $name): string {
        return format_string($name, true, ['context' => \context_system::instance(), 'escape' => false]);
    }

    /**
     * Add a custom cause.
     *
     * @param string $code
     * @param string $name
     * @return int
     */
    public static function add(string $code, string $name): int {
        global $DB;
        $order = (int) $DB->get_field_sql('SELECT COALESCE(MAX(sortorder), 0) FROM {local_customreport_cause}') + 1;
        return (int) $DB->insert_record(
            'local_customreport_cause',
            (object) ['code' => $code, 'name' => $name, 'sortorder' => $order, 'enabled' => 1]
        );
    }

    /**
     * Learners of a course whose latest enrolment event is a withdrawal. Someone who enrolled again is not included.
     *
     * @param int $courseid
     * @return \stdClass[] userid => enrolment event (id, userid, eventtype, eventtime, causeid)
     */
    public static function withdrawals(int $courseid): array {
        global $DB;
        $last = [];
        $events = $DB->get_recordset(
            'local_customreport_enrol',
            ['courseid' => $courseid],
            'eventtime, id',
            'id, userid, eventtype, eventtime, causeid'
        );
        foreach ($events as $event) {
            $last[(int) $event->userid] = $event;
        }
        $events->close();
        return array_filter($last, fn($event) => $event->eventtype === 'delete');
    }

    /**
     * Assign, change or clear the cause of the current withdrawal of a learner.
     *
     * @param int $courseid
     * @param int $userid
     * @param int $causeid 0 clears the cause.
     * @return bool False when the user is not withdrawn or the cause cannot be used.
     */
    public static function assign(int $courseid, int $userid, int $causeid): bool {
        return self::assign_many($courseid, [$userid => $causeid]) === [$userid];
    }

    /**
     * Assign causes to the current withdrawals of several learners. Learners who are not withdrawn and causes that
     * do not exist or are disabled are ignored; a disabled cause that is already assigned can be kept.
     *
     * @param int $courseid
     * @param int[] $causes userid => cause id (0 clears the cause).
     * @return int[] Ids of the learners whose cause was accepted.
     */
    public static function assign_many(int $courseid, array $causes): array {
        global $DB;
        $menu = self::get_menu();
        $withdrawals = self::withdrawals($courseid);
        $accepted = [];
        foreach ($causes as $userid => $causeid) {
            $event = $withdrawals[$userid] ?? null;
            $causeid = (int) $causeid;
            if (!$event) {
                continue;
            }
            if ($causeid !== (int) $event->causeid) {
                if ($causeid && !isset($menu[$causeid])) {
                    continue;
                }
                $DB->set_field('local_customreport_enrol', 'causeid', $causeid, ['id' => $event->id]);
            }
            $accepted[] = (int) $userid;
        }
        return $accepted;
    }
}
