<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Upgrade steps for mod_sociogram.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Upgrade the plugin.
 *
 * @param int $oldversion
 * @return bool
 */
function xmldb_sociogram_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026121300) {
        // The column "rank" is a reserved word in MySQL 8 / MariaDB, rename it.
        $table = new xmldb_table('sociogram_choice');
        $field = new xmldb_field('rank', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '1', 'chosenid');
        if ($dbman->field_exists($table, $field)) {
            $dbman->rename_field($table, $field, 'choicerank');
        }
        upgrade_mod_savepoint(true, 2026121300, 'sociogram');
    }

    if ($oldversion < 2026121305) {
        // Rooms with versions of the table arrangement, shared by all groups; own rules per group.
        $table = new xmldb_table('sociogram_room');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sociogramid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('sociogramid', XMLDB_KEY_FOREIGN, ['sociogramid'], 'sociogram', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('sociogram_layout');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sociogramid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('roomid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('data', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('sociogramid', XMLDB_KEY_FOREIGN, ['sociogramid'], 'sociogram', ['id']);
        $table->add_key('roomid', XMLDB_KEY_FOREIGN, ['roomid'], 'sociogram_room', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('sociogram_grouprules');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sociogramid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('data', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('sociogramid', XMLDB_KEY_FOREIGN, ['sociogramid'], 'sociogram', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        $table->add_index('sociogroup', XMLDB_INDEX_UNIQUE, ['sociogramid', 'groupid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('sociogram_seating');
        $field = new xmldb_field('layoutid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'groupid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $key = new xmldb_key('layoutid', XMLDB_KEY_FOREIGN, ['layoutid'], 'sociogram_layout', ['id']);
        $dbman->add_key($table, $key);

        // Move the existing plans: one room per activity, one version per different table arrangement.
        $now = time();
        $plans = $DB->get_records('sociogram_seating', ['layoutid' => 0], 'sociogramid, timemodified ASC');
        $rooms = [];
        $layouts = [];
        $usedby = [];
        $rules = [];
        foreach ($plans as $plan) {
            $data = json_decode($plan->data, true);
            if (!is_array($data)) {
                $data = [];
            }
            $seats = array_values(array_map('strval', $data['seats'] ?? []));
            sort($seats);
            $room = ['rows' => (int)($data['rows'] ?? 5), 'cols' => (int)($data['cols'] ?? 8), 'seats' => $seats];
            if (!isset($rooms[$plan->sociogramid])) {
                $rooms[$plan->sociogramid] = $DB->insert_record('sociogram_room', (object)[
                    'sociogramid' => $plan->sociogramid,
                    'name' => get_string('defaultroomname', 'sociogram'),
                    'timecreated' => $now, 'timemodified' => $now,
                ]);
            }
            $key = $plan->sociogramid . '|' . json_encode($room);
            $layoutid = $layouts[$key] ?? 0;
            if (!$layoutid || isset($usedby[$layoutid][$plan->groupid])) {
                $layoutid = $DB->insert_record('sociogram_layout', (object)[
                    'sociogramid' => $plan->sociogramid,
                    'roomid' => $rooms[$plan->sociogramid],
                    'name' => $plan->name,
                    'data' => json_encode($room),
                    'usermodified' => $plan->usermodified,
                    'timecreated' => $plan->timecreated, 'timemodified' => $plan->timemodified,
                ]);
                $layouts[$key] = $layoutid;
            }
            $usedby[$layoutid][$plan->groupid] = true;
            $DB->update_record('sociogram_seating', (object)[
                'id' => $plan->id,
                'layoutid' => $layoutid,
                'data' => json_encode(['assign' => $data['assign'] ?? new stdClass(), 'locked' => $data['locked'] ?? []]),
            ]);
            // Plans are in time order, so the newest plan's rules win.
            $rules[$plan->sociogramid . '|' . $plan->groupid] = [
                'sociogramid' => $plan->sociogramid, 'groupid' => $plan->groupid, 'usermodified' => $plan->usermodified,
                'data' => json_encode(['rules' => $data['rules'] ?? [], 'weights' => $data['weights'] ?? new stdClass()]),
            ];
        }
        foreach ($rules as $r) {
            if (!$DB->record_exists('sociogram_grouprules', ['sociogramid' => $r['sociogramid'], 'groupid' => $r['groupid']])) {
                $r['timemodified'] = $now;
                $DB->insert_record('sociogram_grouprules', (object)$r);
            }
        }

        upgrade_mod_savepoint(true, 2026121305, 'sociogram');
    }

    if ($oldversion < 2026121500) {
        // Own opening and closing time per group.
        $table = new xmldb_table('sociogram_groupaccess');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sociogramid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeopen', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timeclose', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timemodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('sociogramid', XMLDB_KEY_FOREIGN, ['sociogramid'], 'sociogram', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        $table->add_index('sociogroup', XMLDB_INDEX_UNIQUE, ['sociogramid', 'groupid']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }
        upgrade_mod_savepoint(true, 2026121500, 'sociogram');
    }

    if ($oldversion < 2026121600) {
        // Measurements (afnames) and question sets.
        $table = new xmldb_table('sociogram_round');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('sociogramid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('usermodified', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('sociogramid', XMLDB_KEY_FOREIGN, ['sociogramid'], 'sociogram', ['id']);
        $table->add_key('usermodified', XMLDB_KEY_FOREIGN, ['usermodified'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('sociogram_template');
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null);
        $table->add_field('questions', XMLDB_TYPE_TEXT, null, null, XMLDB_NOTNULL, null, null);
        $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);
        }

        $table = new xmldb_table('sociogram_submission');
        $field = new xmldb_field('roundid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'sociogramid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('sociogroupuser', XMLDB_INDEX_UNIQUE, ['sociogramid', 'groupid', 'userid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $index = new xmldb_index('sociorounduser', XMLDB_INDEX_UNIQUE, ['sociogramid', 'roundid', 'groupid', 'userid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        $table = new xmldb_table('sociogram_choice');
        $field = new xmldb_field('roundid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'questionid');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        $index = new xmldb_index('sociogroup', XMLDB_INDEX_NOTUNIQUE, ['sociogramid', 'groupid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $index = new xmldb_index('socioroundgroup', XMLDB_INDEX_NOTUNIQUE, ['sociogramid', 'roundid', 'groupid']);
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // The answers so far become the first measurement of each activity.
        $ids = $DB->get_fieldset_sql("SELECT DISTINCT sociogramid FROM {sociogram_submission}
                                      UNION SELECT DISTINCT sociogramid FROM {sociogram_choice}");
        foreach ($ids as $sid) {
            $first = (int)$DB->get_field_sql(
                'SELECT MIN(timecreated) FROM {sociogram_submission} WHERE sociogramid = ?',
                [$sid]
            );
            $first = $first ?: time();
            $roundid = $DB->insert_record('sociogram_round', (object)['sociogramid' => $sid,
                'name' => get_string('roundname', 'sociogram', userdate($first, get_string('strftimedate', 'langconfig'))),
                'usermodified' => 0, 'timecreated' => $first]);
            $DB->set_field('sociogram_submission', 'roundid', $roundid, ['sociogramid' => $sid]);
            $DB->set_field('sociogram_choice', 'roundid', $roundid, ['sociogramid' => $sid]);
        }
        upgrade_mod_savepoint(true, 2026121600, 'sociogram');
    }

    if ($oldversion < 2026121602) {
        $table = new xmldb_table('sociogram');
        $field = new xmldb_field('completionsubmit', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'timeclose');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }
        upgrade_mod_savepoint(true, 2026121602, 'sociogram');
    }

    return true;
}
