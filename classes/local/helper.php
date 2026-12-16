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
 * Shared page helpers (group selection, saving answers).
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /**
     * Determine the group to work with. In group mode a real group is always returned when one is available,
     * because a sociogram only makes sense inside one group.
     *
     * @param \cm_info|\stdClass $cm
     * @return int group id, 0 when the activity is not in group mode, -1 when the user has no group
     */
    public static function current_group($cm): int {
        $groupmode = groups_get_activity_groupmode($cm);
        if ($groupmode == NOGROUPS) {
            return 0;
        }
        $groupid = (int)groups_get_activity_group($cm, true);
        if ($groupid > 0) {
            return $groupid;
        }
        $allowed = groups_get_activity_allowed_groups($cm);
        if (!empty($allowed)) {
            $first = reset($allowed);
            global $SESSION;
            // Remember so that the group menu shows the same group.
            $SESSION->activegroup[$cm->course][$groupmode][$cm->groupingid] = $first->id;
            return (int)$first->id;
        }
        return -1;
    }

    /**
     * Print the group selector without the "All participants" option being useful.
     *
     * @param \cm_info|\stdClass $cm
     * @param \moodle_url $url
     * @return string
     */
    public static function group_menu($cm, \moodle_url $url): string {
        if (groups_get_activity_groupmode($cm) == NOGROUPS) {
            return '';
        }
        return groups_print_activity_menu($cm, $url, true, true);
    }

    /**
     * Load the existing answers of one user.
     *
     * @param int $sociogramid
     * @param int $groupid
     * @param int $userid
     * @param int $roundid measurement
     * @return array questionid => ordered list of user ids
     */
    public static function load_answers(int $sociogramid, int $groupid, int $userid, int $roundid): array {
        global $DB;
        $records = $DB->get_records('sociogram_choice', ['sociogramid' => $sociogramid, 'roundid' => $roundid,
            'groupid' => $groupid, 'userid' => $userid], 'questionid, choicerank');
        $answers = [];
        foreach ($records as $r) {
            $answers[$r->questionid][] = (int)$r->chosenid;
        }
        return $answers;
    }

    /**
     * Replace the answers of one user.
     *
     * @param int $sociogramid
     * @param int $groupid
     * @param int $userid
     * @param array $answers questionid => ordered list of user ids
     * @param int $roundid measurement
     */
    public static function save_answers(int $sociogramid, int $groupid, int $userid, array $answers, int $roundid): void {
        global $DB;
        $now = time();
        $transaction = $DB->start_delegated_transaction();
        $DB->delete_records('sociogram_choice', ['sociogramid' => $sociogramid, 'roundid' => $roundid,
            'groupid' => $groupid, 'userid' => $userid]);
        $records = [];
        foreach ($answers as $qid => $list) {
            $rank = 1;
            foreach ($list as $chosen) {
                $records[] = (object)[
                    'sociogramid' => $sociogramid,
                    'roundid' => $roundid,
                    'questionid' => $qid,
                    'groupid' => $groupid,
                    'userid' => $userid,
                    'chosenid' => $chosen,
                    'choicerank' => $rank++,
                    'timecreated' => $now,
                ];
            }
        }
        if ($records) {
            $DB->insert_records('sociogram_choice', $records);
        }
        $sub = $DB->get_record(
            'sociogram_submission',
            ['sociogramid' => $sociogramid, 'roundid' => $roundid, 'groupid' => $groupid, 'userid' => $userid]
        );
        if ($sub) {
            $sub->timemodified = $now;
            $DB->update_record('sociogram_submission', $sub);
        } else {
            $DB->insert_record('sociogram_submission', (object)[
                'sociogramid' => $sociogramid, 'roundid' => $roundid, 'groupid' => $groupid, 'userid' => $userid,
                'timecreated' => $now, 'timemodified' => $now,
            ]);
        }
        $transaction->allow_commit();
    }
}
