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
 * Restore structure for mod_sociogram.
 *
 * Student ids inside the seating plans and group rules (stored as JSON) are mapped
 * to the restored users. Answers about students who are not restored are left out.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_sociogram_activity_structure_step extends restore_activity_structure_step {
    /**
     * Define the paths to process.
     *
     * @return array
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');
        $paths = [
            new restore_path_element('sociogram', '/activity/sociogram'),
            new restore_path_element('sociogram_question', '/activity/sociogram/questions/question'),
            new restore_path_element('sociogram_room', '/activity/sociogram/rooms/room'),
            new restore_path_element('sociogram_layout', '/activity/sociogram/layouts/layout'),
            new restore_path_element('sociogram_groupaccess', '/activity/sociogram/groupaccesses/groupaccess'),
        ];
        if ($userinfo) {
            $paths[] = new restore_path_element('sociogram_round', '/activity/sociogram/rounds/round');
            $paths[] = new restore_path_element('sociogram_submission', '/activity/sociogram/submissions/submission');
            $paths[] = new restore_path_element('sociogram_choice', '/activity/sociogram/choices/choice');
            $paths[] = new restore_path_element('sociogram_seating', '/activity/sociogram/seatings/seating');
            $paths[] = new restore_path_element('sociogram_grouprule', '/activity/sociogram/grouprules/grouprule');
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * Group id in the restored course (0 stays 0).
     *
     * @param int $groupid
     * @return int|false
     */
    protected function map_group($groupid) {
        if (!$groupid) {
            return 0;
        }
        $new = $this->get_mappingid('group', $groupid);
        return $new ? (int)$new : false;
    }

    /**
     * Modifier of a record: the restored user, or the person restoring.
     *
     * @param int $userid
     * @return int
     */
    protected function map_modifier($userid) {
        return (int)($this->get_mappingid('user', $userid) ?: $this->task->get_userid());
    }

    /**
     * The activity.
     *
     * @param array $data
     */
    protected function process_sociogram($data) {
        global $DB;
        $data = (object)$data;
        $data->course = $this->get_courseid();
        $data->timeopen = $this->apply_date_offset($data->timeopen);
        $data->timeclose = $this->apply_date_offset($data->timeclose);
        $newid = $DB->insert_record('sociogram', $data);
        $this->apply_activity_instance($newid);
    }

    /**
     * A question.
     *
     * @param array $data
     */
    protected function process_sociogram_question($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $newid = $DB->insert_record('sociogram_question', $data);
        $this->set_mapping('sociogram_question', $oldid, $newid);
    }

    /**
     * A room.
     *
     * @param array $data
     */
    protected function process_sociogram_room($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $newid = $DB->insert_record('sociogram_room', $data);
        $this->set_mapping('sociogram_room', $oldid, $newid);
    }

    /**
     * A table layout (version) of a room.
     *
     * @param array $data
     */
    protected function process_sociogram_layout($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $data->roomid = (int)$this->get_mappingid('sociogram_room', $data->roomid);
        if (!$data->roomid) {
            return;
        }
        $data->usermodified = $this->map_modifier($data->usermodified);
        $newid = $DB->insert_record('sociogram_layout', $data);
        $this->set_mapping('sociogram_layout', $oldid, $newid);
    }

    /**
     * Opening times of a group.
     *
     * @param array $data
     */
    protected function process_sociogram_groupaccess($data) {
        global $DB;
        $data = (object)$data;
        $groupid = $this->map_group($data->groupid);
        if ($groupid === false) {
            return;
        }
        $data->groupid = $groupid;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $data->timeopen = $this->apply_date_offset($data->timeopen);
        $data->timeclose = $this->apply_date_offset($data->timeclose);
        $data->usermodified = $this->map_modifier($data->usermodified);
        $DB->insert_record('sociogram_groupaccess', $data);
    }

    /**
     * A measurement.
     *
     * @param array $data
     */
    protected function process_sociogram_round($data) {
        global $DB;
        $data = (object)$data;
        $oldid = $data->id;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $data->usermodified = $this->map_modifier($data->usermodified);
        $newid = $DB->insert_record('sociogram_round', $data);
        $this->set_mapping('sociogram_round', $oldid, $newid);
    }

    /**
     * A submission.
     *
     * @param array $data
     */
    protected function process_sociogram_submission($data) {
        global $DB;
        $data = (object)$data;
        $data->userid = (int)$this->get_mappingid('user', $data->userid);
        $data->roundid = (int)$this->get_mappingid('sociogram_round', $data->roundid);
        $groupid = $this->map_group($data->groupid);
        if (!$data->userid || !$data->roundid || $groupid === false) {
            return;
        }
        $data->groupid = $groupid;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $DB->insert_record('sociogram_submission', $data);
    }

    /**
     * A choice.
     *
     * @param array $data
     */
    protected function process_sociogram_choice($data) {
        global $DB;
        $data = (object)$data;
        $data->userid = (int)$this->get_mappingid('user', $data->userid);
        $data->chosenid = (int)$this->get_mappingid('user', $data->chosenid);
        $data->questionid = (int)$this->get_mappingid('sociogram_question', $data->questionid);
        $data->roundid = (int)$this->get_mappingid('sociogram_round', $data->roundid);
        $groupid = $this->map_group($data->groupid);
        if (!$data->userid || !$data->chosenid || !$data->questionid || !$data->roundid || $groupid === false) {
            return;
        }
        $data->groupid = $groupid;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $DB->insert_record('sociogram_choice', $data);
    }

    /**
     * A seating plan of one group in one layout.
     *
     * @param array $data
     */
    protected function process_sociogram_seating($data) {
        global $DB;
        $data = (object)$data;
        $data->layoutid = (int)$this->get_mappingid('sociogram_layout', $data->layoutid);
        $groupid = $this->map_group($data->groupid);
        if (!$data->layoutid || $groupid === false) {
            return;
        }
        $plan = json_decode($data->data, true);
        if (is_array($plan)) {
            $assign = [];
            foreach ((array)($plan['assign'] ?? []) as $seat => $userid) {
                if ($new = $this->get_mappingid('user', $userid)) {
                    $assign[$seat] = (int)$new;
                }
            }
            $plan['assign'] = (object)$assign;
            $data->data = json_encode($plan);
        }
        $data->groupid = $groupid;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $data->usermodified = $this->map_modifier($data->usermodified);
        $DB->insert_record('sociogram_seating', $data);
    }

    /**
     * Seating rules and goals of one group.
     *
     * @param array $data
     */
    protected function process_sociogram_grouprule($data) {
        global $DB;
        $data = (object)$data;
        $groupid = $this->map_group($data->groupid);
        if ($groupid === false) {
            return;
        }
        $rules = json_decode($data->data, true);
        if (is_array($rules)) {
            $mapids = function ($ids) {
                $out = [];
                foreach ((array)$ids as $id) {
                    if ($new = $this->get_mappingid('user', $id)) {
                        $out[] = (int)$new;
                    }
                }
                return $out;
            };
            $kept = [];
            foreach ((array)($rules['rules'] ?? []) as $rule) {
                $rule['a'] = $mapids($rule['a'] ?? []);
                if (array_key_exists('b', $rule)) {
                    $rule['b'] = $mapids($rule['b']);
                }
                if ($rule['a']) {
                    $kept[] = $rule;
                }
            }
            $rules['rules'] = $kept;
            $rules['weights'] = (object)($rules['weights'] ?? []);
            $data->data = json_encode($rules);
        }
        $data->groupid = $groupid;
        $data->sociogramid = $this->get_new_parentid('sociogram');
        $data->usermodified = $this->map_modifier($data->usermodified);
        $DB->insert_record('sociogram_grouprules', $data);
    }

    /**
     * Files of the intro.
     */
    protected function after_execute() {
        $this->add_related_files('mod_sociogram', 'intro', null);
    }
}
