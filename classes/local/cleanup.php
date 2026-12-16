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
 * End of the school year: remove the data about students (answers, seats, own rules), but keep the activities,
 * questions, rooms and table arrangements.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup {
    /**
     * The most recent end of the school year on or before a moment.
     *
     * @param int $now
     * @return int|null timestamp, null when switched off
     */
    public static function last_end(int $now): ?int {
        if (!get_config('mod_sociogram', 'cleanupenabled')) {
            return null;
        }
        $day = max(1, min(31, (int)(get_config('mod_sociogram', 'cleanupday') ?: 31)));
        $month = max(1, min(12, (int)(get_config('mod_sociogram', 'cleanupmonth') ?: 7)));
        $tz = \core_date::get_server_timezone();
        $year = (int)userdate($now, '%Y', $tz);
        $make = function (int $y) use ($day, $month, $tz) {
            $d = min($day, (int)date('t', gmmktime(12, 0, 0, $month, 1, $y)));
            // The end of that day.
            return make_timestamp($y, $month, $d, 23, 59, 59, $tz);
        };
        $end = $make($year);
        return $end <= $now ? $end : $make($year - 1);
    }

    /**
     * Remove the data once after each end of the school year.
     *
     * @param int $now
     * @return array|null ['cutoff' => int, 'counts' => array] when something was done
     */
    public static function run(int $now): ?array {
        global $DB;
        $cutoff = self::last_end($now);
        if ($cutoff === null || (int)get_config('mod_sociogram', 'lastcleanup') >= $cutoff) {
            return null;
        }
        $counts = [];
        $transaction = $DB->start_delegated_transaction();
        foreach (
            [
            'sociogram_choice' => 'timecreated',
            'sociogram_submission' => 'timemodified',
            'sociogram_seating' => 'timemodified',
            'sociogram_grouprules' => 'timemodified',
            'sociogram_groupaccess' => 'timemodified',
            ] as $table => $field
        ) {
            $counts[$table] = $DB->count_records_select($table, "$field <= ?", [$cutoff]);
            $DB->delete_records_select($table, "$field <= ?", [$cutoff]);
        }
        // Measurements of last year without answers left.
        $counts['sociogram_round'] = $DB->count_records_select('sociogram_round', 'timecreated <= ?
            AND NOT EXISTS (SELECT 1 FROM {sociogram_submission} s WHERE s.roundid = {sociogram_round}.id)', [$cutoff]);
        $DB->delete_records_select('sociogram_round', 'timecreated <= ?
            AND NOT EXISTS (SELECT 1 FROM {sociogram_submission} s WHERE s.roundid = {sociogram_round}.id)', [$cutoff]);
        $transaction->allow_commit();
        set_config('lastcleanup', $now, 'mod_sociogram');
        return ['cutoff' => $cutoff, 'counts' => $counts];
    }
}
