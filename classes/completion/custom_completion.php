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

namespace mod_sociogram\completion;

use core_completion\activity_custom_completion;

/**
 * Custom completion rules for mod_sociogram.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * Completion state for a rule.
     *
     * @param string $rule
     * @return int
     */
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        // Only the current measurement counts: a new measurement means the student has to fill it in again.
        $rounds = $DB->get_records(
            'sociogram_round',
            ['sociogramid' => $this->cm->instance],
            'timecreated DESC, id DESC',
            'id',
            0,
            1
        );
        $roundid = $rounds ? (int)reset($rounds)->id : 0;
        $done = $DB->record_exists('sociogram_submission', ['sociogramid' => $this->cm->instance,
            'roundid' => $roundid, 'userid' => $this->userid]);
        return $done ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Rules defined by this module.
     *
     * @return array
     */
    public static function get_defined_custom_rules(): array {
        return ['completionsubmit'];
    }

    /**
     * Descriptions of the rules.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        return ['completionsubmit' => get_string('completiondetail:submit', 'sociogram')];
    }

    /**
     * Order in which rules are shown.
     *
     * @return array
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionsubmit'];
    }
}
