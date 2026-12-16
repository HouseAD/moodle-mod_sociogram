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

namespace mod_sociogram\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Plan the opening and closing time for one or more groups.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access_form extends \moodleform {
    /**
     * Form definition.
     */
    protected function definition() {
        $mform = $this->_form;
        $groups = $this->_customdata['groups'];

        $mform->addElement('hidden', 'id', $this->_customdata['id']);
        $mform->setType('id', PARAM_INT);

        if (count($groups) > 1 || array_key_first($groups) !== 0) {
            $boxes = [];
            foreach ($groups as $gid => $name) {
                $boxes[] = $mform->createElement('advcheckbox', $gid, '', $name, ['group' => 1], [0, 1]);
            }
            $mform->addGroup($boxes, 'groups', get_string('forgroups', 'sociogram'), '<br>', true);
            if (count($groups) > 1) {
                $this->add_checkbox_controller(1);
            }
        } else {
            $mform->addElement('hidden', 'groups[0]', 1);
            $mform->setType('groups[0]', PARAM_INT);
        }

        $mform->addElement('date_time_selector', 'timeopen', get_string('timeopen', 'sociogram'), ['optional' => true]);
        $mform->addHelpButton('timeopen', 'timeopen', 'sociogram');
        $mform->addElement('date_time_selector', 'timeclose', get_string('timeclose', 'sociogram'), ['optional' => true]);

        $this->add_action_buttons(false, get_string('saveschedule', 'sociogram'));
    }

    /**
     * Validation.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (!array_filter($data['groups'] ?? [])) {
            $errors['groups'] = get_string('errornogroups', 'sociogram');
        }
        if (!empty($data['timeopen']) && !empty($data['timeclose']) && $data['timeclose'] <= $data['timeopen']) {
            $errors['timeclose'] = get_string('errorclosebeforeopen', 'sociogram');
        }
        return $errors;
    }

    /**
     * Chosen group ids.
     *
     * @param \stdClass $data
     * @return int[]
     */
    public function get_groupids(\stdClass $data): array {
        $ids = [];
        foreach ((array)($data->groups ?? []) as $gid => $on) {
            if ($on && array_key_exists((int)$gid, $this->_customdata['groups'])) {
                $ids[] = (int)$gid;
            }
        }
        return $ids;
    }
}
