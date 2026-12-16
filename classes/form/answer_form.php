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
 * Questionnaire form for students.
 *
 * Custom data: questions (stdClass[]), options (userid => name), maxchoices (int), weighted (bool), id (cmid), group.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class answer_form extends \moodleform {
    /**
     * Whether a question uses ranked dropdowns.
     *
     * @return bool
     */
    protected function ranked(): bool {
        return !empty($this->_customdata['weighted']) && !empty($this->_customdata['maxchoices']);
    }

    /**
     * Definition.
     */
    public function definition() {
        $mform = $this->_form;
        $questions = $this->_customdata['questions'];
        $options = $this->_customdata['options'];
        $max = (int)$this->_customdata['maxchoices'];

        $mform->addElement('hidden', 'id', $this->_customdata['id']);
        $mform->setType('id', PARAM_INT);
        $mform->addElement('hidden', 'group', $this->_customdata['group']);
        $mform->setType('group', PARAM_INT);

        if ($max) {
            $mform->addElement('static', 'answerhelp', '', get_string('answerhelpmax', 'sociogram', $max));
        } else {
            $mform->addElement('static', 'answerhelp', '', get_string('answerhelp', 'sociogram'));
        }

        $n = 0;
        foreach ($questions as $q) {
            $n++;
            $label = \html_writer::tag('strong', $n . '. ' . s($q->questiontext));
            if ($this->ranked()) {
                $mform->addElement('static', 'qlabel' . $q->id, $label);
                $choices = [0 => get_string('nochoice', 'sociogram')] + $options;
                for ($r = 1; $r <= $max; $r++) {
                    $mform->addElement(
                        'select',
                        'q' . $q->id . '_' . $r,
                        get_string('rankchoice', 'sociogram', $r),
                        $choices
                    );
                    $mform->setType('q' . $q->id . '_' . $r, PARAM_INT);
                }
            } else {
                $mform->addElement('autocomplete', 'q' . $q->id, $label, $options, [
                    'multiple' => true,
                    'noselectionstring' => get_string('nochoice', 'sociogram'),
                    'placeholder' => get_string('typename', 'sociogram'),
                ]);
                $mform->setType('q' . $q->id, PARAM_INT);
            }
        }
        $this->add_action_buttons(false, get_string('saveanswers', 'sociogram'));
    }

    /**
     * Turn the submitted data into questionid => ordered list of chosen user ids.
     *
     * @param \stdClass $data
     * @return array
     */
    public function get_answers(\stdClass $data): array {
        $answers = [];
        $max = (int)$this->_customdata['maxchoices'];
        foreach ($this->_customdata['questions'] as $q) {
            $list = [];
            if ($this->ranked()) {
                for ($r = 1; $r <= $max; $r++) {
                    $v = (int)($data->{'q' . $q->id . '_' . $r} ?? 0);
                    if ($v) {
                        $list[] = $v;
                    }
                }
            } else {
                $list = array_map('intval', (array)($data->{'q' . $q->id} ?? []));
            }
            $answers[$q->id] = array_values(array_unique(array_filter($list)));
        }
        return $answers;
    }

    /**
     * Fill the form with existing answers.
     *
     * @param array $answers questionid => ordered user ids
     */
    public function set_answers(array $answers): void {
        $defaults = [];
        foreach ($answers as $qid => $list) {
            if ($this->ranked()) {
                foreach (array_values($list) as $i => $uid) {
                    $defaults['q' . $qid . '_' . ($i + 1)] = $uid;
                }
            } else {
                $defaults['q' . $qid] = array_values($list);
            }
        }
        $this->set_data($defaults);
    }

    /**
     * Validation: limits, duplicates and only classmates.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $max = (int)$this->_customdata['maxchoices'];
        $options = $this->_customdata['options'];
        foreach ($this->_customdata['questions'] as $q) {
            if ($this->ranked()) {
                $seen = [];
                for ($r = 1; $r <= $max; $r++) {
                    $v = (int)($data['q' . $q->id . '_' . $r] ?? 0);
                    if (!$v) {
                        continue;
                    }
                    if (!isset($options[$v])) {
                        $errors['q' . $q->id . '_' . $r] = get_string('errorinvalidchoice', 'sociogram');
                    } else if (isset($seen[$v])) {
                        $errors['q' . $q->id . '_' . $r] = get_string('errorduplicate', 'sociogram');
                    }
                    $seen[$v] = true;
                }
            } else {
                $list = (array)($data['q' . $q->id] ?? []);
                if ($max && count($list) > $max) {
                    $errors['q' . $q->id] = get_string('errortoomany', 'sociogram', $max);
                }
                foreach ($list as $v) {
                    if (!isset($options[(int)$v])) {
                        $errors['q' . $q->id] = get_string('errorinvalidchoice', 'sociogram');
                    }
                }
            }
        }
        return $errors;
    }
}
