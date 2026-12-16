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
 * Activity settings form.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Settings form for mod_sociogram.
 */
class mod_sociogram_mod_form extends moodleform_mod {
    /**
     * Form definition.
     */
    public function definition() {
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => '64']);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'questionnaire', get_string('questionnaire', 'sociogram'));
        $mform->setExpanded('questionnaire');
        $mform->addElement('static', 'questionhelp', '', get_string('questionhelp', 'sociogram'));

        // Ready-made and saved question sets.
        $tplgroup = [
            $mform->createElement('select', 'template', '', \mod_sociogram\local\templates::options()),
            $mform->createElement('submit', 'loadtemplate', get_string('loadtemplate', 'sociogram')),
        ];
        $mform->addGroup($tplgroup, 'templategroup', get_string('template', 'sociogram'), ' ', false);
        $mform->registerNoSubmitButton('loadtemplate');
        $mform->addHelpButton('templategroup', 'template', 'sociogram');
        global $COURSE;
        $mform->addElement('static', 'templatemanage', '', html_writer::link(
            new moodle_url('/mod/sociogram/templates.php', ['course' => $COURSE->id]),
            get_string('managetemplates', 'sociogram')
        ));

        $options = [0 => get_string('unlimited', 'sociogram')];
        for ($i = 1; $i <= 10; $i++) {
            $options[$i] = $i;
        }
        $mform->addElement('select', 'maxchoices', get_string('maxchoices', 'sociogram'), $options);
        $mform->setDefault('maxchoices', 3);
        $mform->addHelpButton('maxchoices', 'maxchoices', 'sociogram');

        $mform->addElement('advcheckbox', 'weighted', get_string('weighted', 'sociogram'));
        $mform->addHelpButton('weighted', 'weighted', 'sociogram');

        $qtypes = [];
        foreach (\mod_sociogram\local\templates::allowed_qtypes() as $qt) {
            $qtypes[$qt] = get_string('qtype_' . $qt, 'sociogram');
        }
        $repeat = [];
        $repeat[] = $mform->createElement(
            'textarea',
            'questiontext',
            get_string('questionno', 'sociogram'),
            ['rows' => 2, 'cols' => 60]
        );
        $repeat[] = $mform->createElement('select', 'qtype', get_string('qtype', 'sociogram'), $qtypes);
        $repeat[] = $mform->createElement('hidden', 'questionid', 0);

        $count = 6;
        if (!empty($this->_instance)) {
            global $DB;
            $count = max(1, $DB->count_records('sociogram_question', ['sociogramid' => $this->_instance]));
        }
        // When a question set is loaded, make room for all its questions.
        if ($this->optional_param('loadtemplate', '', PARAM_RAW) !== '') {
            $this->loaded = \mod_sociogram\local\templates::get($this->optional_param('template', '', PARAM_RAW_TRIMMED));
            if ($this->loaded) {
                $_POST['questionrepeats'] = count($this->loaded);
            }
        }
        $this->repeat_elements($repeat, $count, [
            'questiontext' => ['type' => PARAM_TEXT],
            'questionid' => ['type' => PARAM_INT],
            'qtype' => ['helpbutton' => ['qtype', 'sociogram']],
        ], 'questionrepeats', 'questionadd', 1, get_string('addquestion', 'sociogram'), true);

        $mform->addElement('text', 'savetemplate', get_string('savetemplate', 'sociogram'), ['size' => 40]);
        $mform->setType('savetemplate', PARAM_TEXT);
        $mform->addHelpButton('savetemplate', 'savetemplate', 'sociogram');

        $mform->addElement('header', 'availability', get_string('availability'));
        $mform->addElement('date_time_selector', 'timeopen', get_string('timeopen', 'sociogram'), ['optional' => true]);
        $mform->addHelpButton('timeopen', 'timeopen', 'sociogram');
        $mform->addElement('date_time_selector', 'timeclose', get_string('timeclose', 'sociogram'), ['optional' => true]);

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Custom completion rule: the student has filled in the sociogram.
     *
     * @return array
     */
    public function add_completion_rules() {
        $mform = $this->_form;
        $el = 'completionsubmit' . $this->get_suffix();
        $mform->addElement('advcheckbox', $el, '', get_string('completionsubmit', 'sociogram'));
        $mform->addHelpButton($el, 'completionsubmit', 'sociogram');
        $mform->setDefault($el, 1);
        return [$el];
    }

    /**
     * Whether the custom rule is switched on.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled($data) {
        return !empty($data['completionsubmit' . $this->get_suffix()]);
    }

    /** @var array|null questions of a set that was just loaded */
    protected $loaded = null;

    /**
     * Put the questions of a loaded set in the fields. Existing questions with the same text and type keep their answers.
     */
    public function definition_after_data() {
        parent::definition_after_data();
        if (!$this->loaded) {
            return;
        }
        global $DB;
        $mform = $this->_form;
        $existing = [];
        if (!empty($this->_instance)) {
            foreach ($DB->get_records('sociogram_question', ['sociogramid' => $this->_instance]) as $q) {
                $existing[$q->qtype . '|' . trim($q->questiontext)] = $q->id;
            }
        }
        foreach ($this->loaded as $i => $q) {
            foreach (
                ['questiontext' => $q['text'], 'qtype' => $q['qtype'],
                    'questionid' => $existing[$q['qtype'] . '|' . trim($q['text'])] ?? 0] as $field => $value
            ) {
                if ($mform->elementExists($field . '[' . $i . ']')) {
                    $mform->getElement($field . '[' . $i . ']')->setValue($value);
                }
            }
        }
    }

    /**
     * Load questions (or the default questions for a new activity).
     *
     * @param array $defaultvalues
     */
    public function data_preprocessing(&$defaultvalues) {
        global $DB;
        $questions = [];
        if (!empty($this->_instance)) {
            $allowed = \mod_sociogram\local\templates::allowed_qtypes();
            $questions = array_values(array_filter($DB->get_records(
                'sociogram_question',
                ['sociogramid' => $this->_instance],
                'sortorder ASC'
            ), fn($q) => in_array($q->qtype, $allowed)));
        } else {
            foreach (\mod_sociogram\local\templates::get('b:standard') as $q) {
                $questions[] = (object)['id' => 0, 'qtype' => $q['qtype'], 'questiontext' => $q['text']];
            }
        }
        foreach ($questions as $i => $q) {
            $defaultvalues['questiontext[' . $i . ']'] = $q->questiontext;
            $defaultvalues['qtype[' . $i . ']'] = $q->qtype;
            $defaultvalues['questionid[' . $i . ']'] = $q->id;
        }
        if (empty($this->_instance)) {
            $defaultvalues['groupmode'] = SEPARATEGROUPS;
        }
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
        $hasquestion = false;
        foreach ($data['questiontext'] ?? [] as $text) {
            if (trim((string)$text) !== '') {
                $hasquestion = true;
            }
        }
        if (!$hasquestion) {
            $errors['questiontext[0]'] = get_string('errornoquestions', 'sociogram');
        }
        if (!empty($data['timeopen']) && !empty($data['timeclose']) && $data['timeclose'] <= $data['timeopen']) {
            $errors['timeclose'] = get_string('errorclosebeforeopen', 'sociogram');
        }
        return $errors;
    }
}
