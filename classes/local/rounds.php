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

namespace mod_sociogram\local;

/**
 * Measurements (afnames). Students always answer in the newest one; older ones stay for comparison.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rounds {
    /**
     * All measurements of an activity, oldest first.
     *
     * @param int $sociogramid
     * @return \stdClass[] keyed by id
     */
    public static function all(int $sociogramid): array {
        global $DB;
        return $DB->get_records('sociogram_round', ['sociogramid' => $sociogramid], 'timecreated ASC, id ASC');
    }

    /**
     * The newest measurement. One is made when there is none yet.
     *
     * @param \stdClass $sociogram
     * @return \stdClass
     */
    public static function current(\stdClass $sociogram): \stdClass {
        global $DB;
        $all = self::all($sociogram->id);
        if ($all) {
            return end($all);
        }
        $id = $DB->insert_record('sociogram_round', (object)['sociogramid' => $sociogram->id,
            'name' => self::default_name(), 'usermodified' => 0, 'timecreated' => time()]);
        return $DB->get_record('sociogram_round', ['id' => $id]);
    }

    /**
     * Id of the newest measurement.
     *
     * @param \stdClass $sociogram
     * @return int
     */
    public static function current_id(\stdClass $sociogram): int {
        return (int)self::current($sociogram)->id;
    }

    /**
     * A measurement chosen on a page, or the newest one.
     *
     * @param \stdClass $sociogram
     * @param int $roundid 0 for the newest
     * @return \stdClass
     */
    public static function get(\stdClass $sociogram, int $roundid): \stdClass {
        $all = self::all($sociogram->id);
        if ($roundid && isset($all[$roundid])) {
            return $all[$roundid];
        }
        return self::current($sociogram);
    }

    /**
     * Name for a new measurement, such as "Afname 15 december 2026".
     *
     * @return string
     */
    public static function default_name(): string {
        return get_string('roundname', 'sociogram', userdate(time(), get_string('strftimedate', 'langconfig')));
    }

    /**
     * Start a new measurement. From now on students answer in this one.
     *
     * @param \stdClass $sociogram
     * @param string $name
     * @return int id
     */
    public static function start(\stdClass $sociogram, string $name): int {
        global $DB, $USER;
        $name = trim($name);
        return $DB->insert_record('sociogram_round', (object)['sociogramid' => $sociogram->id,
            'name' => $name !== '' ? \core_text::substr($name, 0, 255) : self::default_name(),
            'usermodified' => $USER->id, 'timecreated' => time()]);
    }

    /**
     * Delete a measurement with all its answers.
     *
     * @param \stdClass $sociogram
     * @param int $roundid
     */
    public static function delete(\stdClass $sociogram, int $roundid): void {
        global $DB;
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('sociogram_choice', ['sociogramid' => $sociogram->id, 'roundid' => $roundid]);
        $DB->delete_records('sociogram_submission', ['sociogramid' => $sociogram->id, 'roundid' => $roundid]);
        $DB->delete_records('sociogram_round', ['sociogramid' => $sociogram->id, 'id' => $roundid]);
        $transaction->allow_commit();
    }

    /**
     * Number of students who answered, per measurement.
     *
     * @param int $sociogramid
     * @param int|null $groupid only this group
     * @return int[] roundid => count
     */
    public static function counts(int $sociogramid, ?int $groupid = null): array {
        global $DB;
        $params = ['sid' => $sociogramid];
        $where = '';
        if ($groupid !== null) {
            $where = ' AND groupid = :gid';
            $params['gid'] = $groupid;
        }
        return array_map('intval', $DB->get_records_sql_menu("SELECT roundid, COUNT(1)
                                                                FROM {sociogram_submission}
                                                               WHERE sociogramid = :sid $where
                                                            GROUP BY roundid", $params));
    }

    /**
     * A select to choose the measurement on a page.
     *
     * @param \stdClass $sociogram
     * @param \moodle_url $url
     * @param int $selected
     * @param string $param
     * @param string $label
     * @return string HTML, empty when there is only one measurement
     */
    public static function selector(
        \stdClass $sociogram,
        \moodle_url $url,
        int $selected,
        string $param = 'round',
        string $label = ''
    ): string {
        global $OUTPUT;
        $all = self::all($sociogram->id);
        if (count($all) < 2) {
            return '';
        }
        $opts = [];
        $last = array_key_last($all);
        foreach ($all as $r) {
            $opts[$r->id] = format_string($r->name) . ($r->id == $last ? ' (' . get_string('newest', 'sociogram') . ')' : '');
        }
        return $OUTPUT->single_select(
            $url,
            $param,
            $opts,
            $selected,
            null,
            null,
            ['label' => $label ?: get_string('round', 'sociogram')]
        );
    }
}
