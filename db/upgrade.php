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
 * Upgrade steps.
 *
 * @package    local_customreport
 * @copyright  2026 Ayoze
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Execute local_customreport upgrade from the given old version.
 *
 * The pre-release development steps (2026110401-2026112200) were collapsed before the first public release:
 * db/install.xml and db/install.php describe the complete schema and data of version 2026112200. A site still
 * on an earlier pre-release version is rejected before anything is changed: it must go through version 2026112200
 * (commit ec61c44, which still has those steps) to keep its data, or uninstall and reinstall the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_local_customreport_upgrade($oldversion) {
    global $DB;

    if ($oldversion < 2026112200) {
        throw new moodle_exception('upgradeprerelease', 'local_customreport', '', $oldversion);
    }

    if ($oldversion < 2026122400) {
        // Counters of failed web service authentications.
        $table = new xmldb_table('local_customreport_wsthrottle');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('keyhash', XMLDB_TYPE_CHAR, '64', null, XMLDB_NOTNULL, null, null);
        $table->add_field('scope', XMLDB_TYPE_CHAR, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('ip', XMLDB_TYPE_CHAR, '45', null, XMLDB_NOTNULL, null, null);
        $table->add_field('username', XMLDB_TYPE_CHAR, '100', null, XMLDB_NOTNULL, null, null);
        $table->add_field('failures', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('windowstart', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('lockeduntil', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('keyhash', XMLDB_KEY_UNIQUE, ['keyhash']);
        if (!$DB->get_manager()->table_exists($table)) {
            $DB->get_manager()->create_table($table);
        }
        upgrade_plugin_savepoint(true, 2026122400, 'local', 'customreport');
    }

    if ($oldversion < 2026122402) {
        $dbman = $DB->get_manager();
        // Each administration only reaches its own centre data and actions, optionally from given addresses.
        $field = new xmldb_field('allowedips', XMLDB_TYPE_TEXT, null, null, null, null, null, 'passwordhash');
        $table = new xmldb_table('local_customreport_wscred');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        // What was received before has an owner only when there is no doubt: a single administration.
        $authorities = $DB->get_fieldset_sql('SELECT DISTINCT authority FROM {local_customreport_wscred}');
        $field = new xmldb_field('authority', XMLDB_TYPE_CHAR, '100', null, null, null, null, 'id');
        foreach (['local_customreport_wscenter', 'local_customreport_wsaction'] as $name) {
            $table = new xmldb_table($name);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
                if (count($authorities) === 1) {
                    $DB->set_field($name, 'authority', reset($authorities));
                }
            }
        }
        $table = new xmldb_table('local_customreport_wsaction');
        $dbman->drop_key($table, new xmldb_key('actionkey', XMLDB_KEY_UNIQUE, ['origin', 'code']));
        $dbman->add_key($table, new xmldb_key('actionkey', XMLDB_KEY_UNIQUE, ['authority', 'origin', 'code']));

        // Requests logged so far may hold passwords in clear text.
        $rows = $DB->get_recordset('local_customreport_wslog', null, '', 'id, request');
        foreach ($rows as $row) {
            $request = \local_customreport\sepe\store::redact_text((string) $row->request);
            $DB->set_field('local_customreport_wslog', 'request', $request, ['id' => $row->id]);
        }
        $rows->close();

        // The inspector role no longer inherits write capabilities.
        \local_customreport\local\inspector_role::ensure();
        upgrade_plugin_savepoint(true, 2026122402, 'local', 'customreport');
    }

    return true;
}
