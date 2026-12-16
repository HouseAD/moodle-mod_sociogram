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
 * Backup structure for mod_sociogram.
 *
 * Questions, rooms, layouts and per-group opening times are always included.
 * Measurements, answers, seating plans and group rules hold student data and
 * are only included when user data is backed up.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_sociogram_activity_structure_step extends backup_activity_structure_step {
    /**
     * Define the structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $sociogram = new backup_nested_element('sociogram', ['id'], [
            'name', 'intro', 'introformat', 'maxchoices', 'weighted', 'timeopen', 'timeclose',
            'completionsubmit', 'timecreated', 'timemodified']);

        $questions = new backup_nested_element('questions');
        $question = new backup_nested_element('question', ['id'], ['sortorder', 'qtype', 'questiontext']);

        $rooms = new backup_nested_element('rooms');
        $room = new backup_nested_element('room', ['id'], ['name', 'timecreated', 'timemodified']);

        $layouts = new backup_nested_element('layouts');
        $layout = new backup_nested_element('layout', ['id'], ['roomid', 'name', 'data', 'usermodified',
            'timecreated', 'timemodified']);

        $accesses = new backup_nested_element('groupaccesses');
        $access = new backup_nested_element('groupaccess', ['id'], ['groupid', 'timeopen', 'timeclose',
            'usermodified', 'timemodified']);

        $rounds = new backup_nested_element('rounds');
        $round = new backup_nested_element('round', ['id'], ['name', 'usermodified', 'timecreated']);

        $submissions = new backup_nested_element('submissions');
        $submission = new backup_nested_element('submission', ['id'], ['roundid', 'groupid', 'userid',
            'timecreated', 'timemodified']);

        $choices = new backup_nested_element('choices');
        $choice = new backup_nested_element('choice', ['id'], ['questionid', 'roundid', 'groupid', 'userid',
            'chosenid', 'choicerank', 'timecreated']);

        $seatings = new backup_nested_element('seatings');
        $seating = new backup_nested_element('seating', ['id'], ['groupid', 'layoutid', 'name', 'data',
            'usermodified', 'timecreated', 'timemodified']);

        $grouprules = new backup_nested_element('grouprules');
        $grouprule = new backup_nested_element('grouprule', ['id'], ['groupid', 'data', 'usermodified',
            'timemodified']);

        $sociogram->add_child($questions);
        $questions->add_child($question);
        $sociogram->add_child($rooms);
        $rooms->add_child($room);
        $sociogram->add_child($layouts);
        $layouts->add_child($layout);
        $sociogram->add_child($accesses);
        $accesses->add_child($access);
        $sociogram->add_child($rounds);
        $rounds->add_child($round);
        $sociogram->add_child($submissions);
        $submissions->add_child($submission);
        $sociogram->add_child($choices);
        $choices->add_child($choice);
        $sociogram->add_child($seatings);
        $seatings->add_child($seating);
        $sociogram->add_child($grouprules);
        $grouprules->add_child($grouprule);

        $sociogram->set_source_table('sociogram', ['id' => backup::VAR_ACTIVITYID]);
        $question->set_source_table('sociogram_question', ['sociogramid' => backup::VAR_PARENTID], 'sortorder ASC');
        $room->set_source_table('sociogram_room', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');
        $layout->set_source_table('sociogram_layout', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');
        $access->set_source_table('sociogram_groupaccess', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');

        if ($userinfo) {
            $round->set_source_table('sociogram_round', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');
            $submission->set_source_table('sociogram_submission', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');
            $choice->set_source_table('sociogram_choice', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');
            $seating->set_source_table('sociogram_seating', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');
            $grouprule->set_source_table('sociogram_grouprules', ['sociogramid' => backup::VAR_PARENTID], 'id ASC');
        }

        $layout->annotate_ids('user', 'usermodified');
        $access->annotate_ids('group', 'groupid');
        $access->annotate_ids('user', 'usermodified');
        $round->annotate_ids('user', 'usermodified');
        $submission->annotate_ids('group', 'groupid');
        $submission->annotate_ids('user', 'userid');
        $choice->annotate_ids('group', 'groupid');
        $choice->annotate_ids('user', 'userid');
        $choice->annotate_ids('user', 'chosenid');
        $seating->annotate_ids('group', 'groupid');
        $seating->annotate_ids('user', 'usermodified');
        $grouprule->annotate_ids('group', 'groupid');
        $grouprule->annotate_ids('user', 'usermodified');

        $sociogram->annotate_files('mod_sociogram', 'intro', null);

        return $this->prepare_activity_structure($sociogram);
    }
}
