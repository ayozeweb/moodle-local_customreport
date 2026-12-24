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
 * Tests for the withdrawals of an action and their causes.
 *
 * @package    local_customreport
 * @category   test
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport;

use local_customreport\export\csv;
use local_customreport\export\xml;
use local_customreport\local\access;
use local_customreport\local\action_manager;
use local_customreport\local\cause_manager;
use local_customreport\local\inspector_role;
use local_customreport\local\profile_manager;
use local_customreport\local\progress_calculator;
use local_customreport\local\structure_manager;
use local_customreport\local\usage_aggregator;
use local_customreport\report\followup;
use local_customreport\report\presenter;
use local_customreport\sepe\builder;

/**
 * Tests for the withdrawals of an action and their causes.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(cause_manager::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(access::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(presenter::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(followup::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(csv::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(xml::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(profile_manager::class)]
final class withdrawals_test extends \advanced_testcase {
    /** @var int Last log id used by the enrolment events. */
    private $logid = 0;

    /**
     * Course with an action and three learners: Ana (enrolled), Bea and Eva (withdrawn).
     *
     * @return array
     */
    private function build(): array {
        $this->resetAfterTest();
        $g = $this->getDataGenerator();
        $course = $g->create_course(['numsections' => 1]);
        $users = [];
        foreach (['Ana', 'Bea', 'Eva'] as $name) {
            $users[$name] = $g->create_and_enrol($course, 'student', ['firstname' => $name, 'lastname' => 'X']);
            $this->event($course->id, $users[$name]->id, 'create', 1000);
        }
        action_manager::save((object) ['courseid' => $course->id, 'groupid' => 0, 'name' => 'Action', 'actioncode' => 'A1',
            'profile' => 'sepe_sce_tms369']);
        progress_calculator::update_course($course->id);
        $this->event($course->id, $users['Bea']->id, 'delete', 2000);
        $this->event($course->id, $users['Eva']->id, 'delete', 3000);
        return [$course, action_manager::get($course->id), $users];
    }

    /**
     * Store an enrolment event.
     *
     * @param int $courseid
     * @param int $userid
     * @param string $type
     * @param int $time
     */
    private function event(int $courseid, int $userid, string $type, int $time): void {
        global $DB;
        $DB->insert_record('local_customreport_enrol', (object) ['courseid' => $courseid, 'userid' => $userid,
            'eventtype' => $type, 'eventtime' => $time, 'logid' => ++$this->logid, 'causeid' => 0]);
    }

    /**
     * Id of a cause.
     *
     * @param string $code
     * @return int
     */
    private function cause(string $code): int {
        global $DB;
        return (int) $DB->get_field('local_customreport_cause', 'id', ['code' => $code], MUST_EXIST);
    }

    /**
     * Only learners whose latest event is a withdrawal are listed.
     */
    public function test_withdrawals(): void {
        [$course, , $users] = $this->build();
        $this->assertEqualsCanonicalizing(
            [$users['Bea']->id, $users['Eva']->id],
            array_keys(cause_manager::withdrawals($course->id))
        );
        // Bea enrols again and leaves the list; her past withdrawal cannot be changed any more.
        $this->event($course->id, $users['Bea']->id, 'create', 4000);
        $this->assertEquals([$users['Eva']->id], array_keys(cause_manager::withdrawals($course->id)));
        $this->assertFalse(cause_manager::assign($course->id, $users['Bea']->id, $this->cause('work')));
        $this->assertSame([], cause_manager::withdrawals($course->id + 1));
    }

    /**
     * Causes can be assigned, changed and cleared; invalid ones are rejected.
     */
    public function test_assign(): void {
        global $DB;
        [$course, , $users] = $this->build();
        $bea = (int) $users['Bea']->id;
        $current = fn() => (int) cause_manager::withdrawals($course->id)[$bea]->causeid;
        $work = $this->cause('work');
        $placement = $this->cause('placement');

        $this->assertTrue(cause_manager::assign($course->id, $bea, $work));
        $this->assertSame($work, $current());
        $this->assertTrue(cause_manager::assign($course->id, $bea, $placement));
        $this->assertSame($placement, $current());
        $this->assertFalse(cause_manager::assign($course->id, $bea, 999999));
        $this->assertSame($placement, $current());

        // A disabled cause can be kept but not newly assigned.
        $DB->set_field('local_customreport_cause', 'enabled', 0, ['id' => $placement]);
        $accepted = cause_manager::assign_many($course->id, [$bea => $placement, $users['Eva']->id => $placement,
            $users['Ana']->id => $work]);
        $this->assertSame([$bea], $accepted);

        $this->assertTrue(cause_manager::assign($course->id, $bea, 0));
        $this->assertSame(0, $current());
    }

    /**
     * The date and cause reach the report, the CSV and the XML.
     */
    public function test_cause_in_report_and_exports(): void {
        global $PAGE;
        [$course, $action, $users] = $this->build();
        cause_manager::assign($course->id, $users['Bea']->id, $this->cause('placement'));
        $name = get_string('cause_placement', 'local_customreport');
        $data = followup::build($action, array_column($users, 'id'));

        $byid = array_column($data['learners'], null, 'userid');
        $this->assertSame('', $byid[$users['Ana']->id]['causecode']);
        $this->assertSame(0, $byid[$users['Ana']->id]['withdrawn']);
        $this->assertSame('placement', $byid[$users['Bea']->id]['causecode']);
        $this->assertSame(2000, $byid[$users['Bea']->id]['withdrawn']);
        $this->assertSame([['code' => '', 'name' => '', 'count' => 1, 'percent' => 50.0],
            ['code' => 'placement', 'name' => $name, 'count' => 1, 'percent' => 50.0]], $data['causes']);

        $output = $PAGE->get_renderer('core');
        $html = $output->render_from_template('local_customreport/report', presenter::context($data, $output));
        $this->assertStringContainsString(get_string('withdrawalsbycause', 'local_customreport'), $html);
        $this->assertStringContainsString(': ' . $name . '</td>', $html);

        $lines = explode("\n", trim(substr(csv::render($data), 3)));
        $header = str_getcsv($lines[0], ';', '"', '\\');
        $index = array_search(get_string('col_withdrawalcause', 'local_customreport'), $header, true);
        $this->assertNotFalse($index);
        $rows = array_map(fn($line) => str_getcsv($line, ';', '"', '\\'), array_slice($lines, 1));
        $this->assertSame(
            [fullname($users['Ana']) => '', fullname($users['Bea']) => $name, fullname($users['Eva']) => ''],
            array_column($rows, $index, 0)
        );

        $doc = new \DOMDocument();
        $doc->loadXML(xml::render($data));
        $this->assertTrue($doc->schemaValidate(__DIR__ . '/../docs/followup.xsd'));
        $xpath = new \DOMXPath($doc);
        $xpath->registerNamespace('f', xml::NS);
        $learner = "//f:learner[@id='" . $users['Bea']->id . "']";
        $this->assertSame($name, $xpath->evaluate("string($learner/f:withdrawalcause[@code='placement'])"));
        $this->assertSame('2000', $xpath->evaluate("string($learner/f:withdrawn)"));
        $this->assertSame('1', $xpath->evaluate("string(//f:withdrawalcauses/f:cause[@code='placement']/f:count)"));
    }

    /**
     * Managers get labelled selectors; without permission the list is plain text.
     */
    public function test_page_template(): void {
        global $PAGE;
        [$course, $action, $users] = $this->build();
        $this->setAdminUser();
        cause_manager::assign($course->id, $users['Bea']->id, $this->cause('work'));
        $url = new \moodle_url('/local/customreport/withdrawals.php', ['id' => $course->id]);
        $output = $PAGE->get_renderer('core');
        $render = fn($canedit) => $output->render_from_template(
            'local_customreport/withdrawals',
            presenter::withdrawals_context($action, access::visible_learners($action), $canedit, $url)
        );

        $html = $render(true);
        $this->assertStringContainsString('name="cause[' . $users['Bea']->id . ']"', $html);
        $this->assertStringContainsString('for="cr-cause-' . $users['Bea']->id . '"', $html);
        $this->assertStringContainsString('value="' . $this->cause('work') . '" selected', $html);
        $this->assertStringContainsString(sesskey(), $html);
        $this->assertStringNotContainsString(fullname($users['Ana']), $html);

        $html = $render(false);
        $this->assertStringContainsString(get_string('cause_work', 'local_customreport'), $html);
        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringNotContainsString('<select', $html);
        $this->assertStringNotContainsString(sesskey(), $html);
    }

    /**
     * The inspector sees the withdrawals but can never assign a cause; nor can a tutor.
     */
    public function test_permissions(): void {
        [$course, $action, $users] = $this->build();
        $g = $this->getDataGenerator();
        $inspector = $g->create_user();
        role_assign(inspector_role::ensure(), $inspector->id, \context_system::instance());
        $tutor = $g->create_and_enrol($course, 'editingteacher');
        $manager = $g->create_user();
        $g->role_assign('manager', $manager->id);
        $context = \context_course::instance($course->id);

        foreach ([[$inspector, true, false], [$tutor, true, false], [$manager, true, true], [$users['Ana'], false, false]] as $c) {
            [$user, $canview, $canassign] = $c;
            $this->setUser($user);
            $this->assertSame($canview, access::can_view_groups($context));
            $this->assertSame($canassign, access::can_assign_causes());
        }
        $this->setUser($inspector);
        $this->assertContains((int) $users['Bea']->id, access::visible_learners($action));
    }

    /**
     * A learner who is unenrolled loses the group membership but stays in the report of the group action.
     */
    public function test_group_action_keeps_withdrawn_learners(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        set_config('enabled_stores', 'logstore_standard', 'tool_log');
        set_config('buffersize', 0, 'logstore_standard');
        get_log_manager(true);
        $this->setAdminUser();
        $g = $this->getDataGenerator();
        $course = $g->create_course(['numsections' => 1, 'groupmode' => SEPARATEGROUPS, 'groupmodeforce' => 1]);
        $group = $g->create_group(['courseid' => $course->id]);
        $other = $g->create_group(['courseid' => $course->id]);
        $sections = array_keys(structure_manager::course_section_menu($course->id));
        foreach ([$group, $other] as $i => $one) {
            $actionid = action_manager::save((object) ['courseid' => $course->id, 'groupid' => $one->id, 'name' => 'G' . $i]);
            structure_manager::add($actionid, 'MF', 'MF' . $i, 'Module', 10, 0, [$sections[1]]);
        }
        $bea = $g->create_and_enrol($course, 'student');
        $g->create_group_member(['groupid' => $group->id, 'userid' => $bea->id]);
        $tutor = $g->create_and_enrol($course, 'teacher');
        $g->create_group_member(['groupid' => $group->id, 'userid' => $tutor->id]);
        progress_calculator::update_course($course->id);

        $instance = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->unenrol_user($instance, $bea->id);
        (new usage_aggregator())->run(time() + DAYSECS);
        $this->assertFalse(groups_is_member($group->id, $bea->id));

        $action = action_manager::get($course->id, $group->id);
        $this->assertContains((int) $bea->id, access::action_learners($action));
        $this->assertContains((int) $bea->id, builder::learners_of($action));
        $this->assertNotContains((int) $bea->id, access::action_learners(action_manager::get($course->id, $other->id)));
        $this->setUser($tutor);
        $this->assertContains((int) $bea->id, access::visible_learners($action));
        $this->assertSame('dropped', followup::build($action, [$bea->id])['learners'][0]['status']);
    }

    /**
     * New columns are added to a stored profile and the customised values are kept.
     */
    public function test_add_columns_keeps_customised_profile(): void {
        $this->resetAfterTest();
        $profile = profile_manager::get('generico');
        $profile->weights = (object) ['process' => 0.4, 'final' => 0.6];
        $profile->columns = ['fullname', 'status'];
        $profile->version = 7;
        profile_manager::import_json(json_encode($profile));

        profile_manager::add_columns('generico', ['status', 'withdrawalcause'], 2);
        $stored = profile_manager::get('generico');
        $this->assertSame(['fullname', 'status', 'withdrawalcause'], $stored->columns);
        $this->assertSame(7, $stored->version);
        $this->assertEqualsWithDelta(0.4, $stored->weights->process, 0.0001);
        $this->assertSame([], profile_manager::validate($stored));
        profile_manager::add_columns('missing', ['status'], 1);
        $this->assertNull(profile_manager::get('missing'));
    }
}
