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
 * Withdrawals of a training action and their causes. Only managers can change them; the rest of the staff can read.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_customreport\local\access;
use local_customreport\local\action_manager;
use local_customreport\local\cause_manager;
use local_customreport\report\presenter;

$courseid = required_param('id', PARAM_INT);
$groupid = optional_param('groupid', 0, PARAM_INT);

$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
if (!access::can_view_groups($context)) {
    throw new required_capability_exception($context, 'local/customreport:viewgroupreports', 'nopermissions', '');
}
$action = action_manager::get($courseid, $groupid);
if (!$action) {
    throw new moodle_exception('noaction', 'local_customreport');
}

$url = new moodle_url('/local/customreport/withdrawals.php', ['id' => $courseid, 'groupid' => $groupid]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('withdrawals', 'local_customreport'));
$PAGE->set_heading($course->fullname);

$learners = access::visible_learners($action);
if (optional_param('save', 0, PARAM_BOOL)) {
    require_sesskey();
    require_capability('local/customreport:manage', context_system::instance());
    $causes = optional_param_array('cause', [], PARAM_INT);
    $saved = count(cause_manager::assign_many($courseid, array_intersect_key($causes, array_flip($learners))));
    if ($saved < count($causes)) {
        \core\notification::warning(get_string('causesnotsaved', 'local_customreport', count($causes) - $saved));
    }
    redirect(
        $url,
        get_string('causessaved', 'local_customreport', $saved),
        null,
        $saved ? \core\output\notification::NOTIFY_SUCCESS : \core\output\notification::NOTIFY_INFO
    );
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('withdrawals', 'local_customreport'));
echo html_writer::div(html_writer::link(
    new moodle_url('/local/customreport/report.php', ['id' => $courseid, 'groupid' => $groupid]),
    get_string('followupreport', 'local_customreport')
), 'mb-3');
echo $OUTPUT->render_from_template(
    'local_customreport/withdrawals',
    presenter::withdrawals_context($action, $learners, access::can_assign_causes(), $url)
);
echo $OUTPUT->footer();
