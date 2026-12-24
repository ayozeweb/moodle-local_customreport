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
 * Tests for the upgrade baseline.
 *
 * @package    local_customreport
 * @category   test
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_customreport;

/**
 * Tests for db/upgrade.php.
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('xmldb_local_customreport_upgrade')]
final class upgrade_test extends \advanced_testcase {
    /**
     * Load the upgrade function.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        require_once($CFG->libdir . '/upgradelib.php');
        require_once($CFG->dirroot . '/local/customreport/db/upgrade.php');
    }

    /**
     * A site on the baseline version upgrades.
     */
    public function test_baseline_is_accepted(): void {
        global $DB;
        $this->resetAfterTest();
        // The savepoints refuse to go back from the installed version.
        $DB->set_field('config_plugins', 'value', 2026112200, ['plugin' => 'local_customreport', 'name' => 'version']);
        $this->assertTrue(xmldb_local_customreport_upgrade(2026112200));
        $this->assertGreaterThanOrEqual(2026122400, (int) get_config('local_customreport', 'version'));
    }

    /**
     * A site before the baseline is rejected with instructions.
     */
    public function test_earlier_version_is_rejected(): void {
        $this->expectException(\core\exception\moodle_exception::class);
        $this->expectExceptionMessage(get_string('upgradeprerelease', 'local_customreport', 2026110409));
        xmldb_local_customreport_upgrade(2026110409);
    }
}
