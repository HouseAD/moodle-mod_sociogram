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
 * Library of functions for mod_sociogram.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Features supported by this module.
 *
 * @param string $feature FEATURE_xx constant
 * @return mixed
 */
function sociogram_supports($feature) {
    return match ($feature) {
        FEATURE_GROUPS => true,
        FEATURE_GROUPINGS => true,
        FEATURE_MOD_INTRO => true,
        FEATURE_SHOW_DESCRIPTION => true,
        FEATURE_COMPLETION_TRACKS_VIEWS => true,
        FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_GRADE_HAS_GRADE => false,
        FEATURE_GRADE_OUTCOMES => false,
        FEATURE_BACKUP_MOODLE2 => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_COLLABORATION,
        default => null,
    };
}

/**
 * Save the questions coming from the settings form.
 *
 * @param stdClass $data form data
 * @param int $sociogramid
 */
function sociogram_save_questions(stdClass $data, int $sociogramid): void {
    global $DB;
    if (!isset($data->questiontext) || !is_array($data->questiontext)) {
        return;
    }
    $existing = $DB->get_records('sociogram_question', ['sociogramid' => $sociogramid], 'sortorder ASC');
    $keep = [];
    $sort = 0;
    foreach ($data->questiontext as $i => $text) {
        $text = trim((string)$text);
        if ($text === '') {
            continue;
        }
        $qtype = $data->qtype[$i] ?? 'otherpos';
        if (!in_array($qtype, \mod_sociogram\local\templates::allowed_qtypes())) {
            $qtype = 'otherpos';
        }
        $qid = (int)($data->questionid[$i] ?? 0);
        $record = (object)[
            'sociogramid' => $sociogramid,
            'sortorder' => $sort++,
            'qtype' => $qtype,
            'questiontext' => $text,
        ];
        if ($qid && isset($existing[$qid])) {
            $record->id = $qid;
            $DB->update_record('sociogram_question', $record);
            $keep[$qid] = true;
        } else {
            $keep[$DB->insert_record('sociogram_question', $record)] = true;
        }
    }
    foreach ($existing as $q) {
        if (empty($keep[$q->id])) {
            $DB->delete_records('sociogram_choice', ['questionid' => $q->id]);
            $DB->delete_records('sociogram_question', ['id' => $q->id]);
        }
    }
}

/**
 * Save the questions of the form as a question set for the whole site, when the teacher gave a name.
 *
 * @param stdClass $data form data
 */
function sociogram_save_template(stdClass $data): void {
    $name = trim((string)($data->savetemplate ?? ''));
    if ($name === '' || !isset($data->questiontext) || !is_array($data->questiontext)) {
        return;
    }
    $questions = [];
    foreach ($data->questiontext as $i => $text) {
        $questions[] = ['qtype' => (string)($data->qtype[$i] ?? 'otherpos'), 'text' => trim((string)$text)];
    }
    \mod_sociogram\local\templates::save($name, $questions);
}

/**
 * Add a new instance.
 *
 * @param stdClass $data
 * @param mod_sociogram_mod_form|null $mform
 * @return int new instance id
 */
function sociogram_add_instance($data, $mform = null) {
    global $DB;
    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    $data->id = $DB->insert_record('sociogram', $data);
    sociogram_save_questions($data, $data->id);
    sociogram_save_template($data);
    return $data->id;
}

/**
 * Update an instance.
 *
 * @param stdClass $data
 * @param mod_sociogram_mod_form|null $mform
 * @return bool
 */
function sociogram_update_instance($data, $mform = null) {
    global $DB;
    $data->timemodified = time();
    $data->id = $data->instance;
    $DB->update_record('sociogram', $data);
    sociogram_save_questions($data, $data->id);
    sociogram_save_template($data);
    return true;
}

/**
 * Delete an instance and all its data.
 *
 * @param int $id
 * @return bool
 */
function sociogram_delete_instance($id) {
    global $DB;
    if (!$DB->record_exists('sociogram', ['id' => $id])) {
        return false;
    }
    $DB->delete_records('sociogram_choice', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_submission', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_seating', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_grouprules', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_layout', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_room', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_groupaccess', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_round', ['sociogramid' => $id]);
    $DB->delete_records('sociogram_question', ['sociogramid' => $id]);
    $DB->delete_records('sociogram', ['id' => $id]);
    return true;
}

/**
 * Add the teacher pages to the activity navigation.
 *
 * @param settings_navigation $settingsnav
 * @param navigation_node $node
 */
function sociogram_extend_settings_navigation(settings_navigation $settingsnav, navigation_node $node) {
    $cm = $settingsnav->get_page()->cm;
    if (!$cm) {
        return;
    }
    $context = context_module::instance($cm->id);
    if (has_capability('mod/sociogram:viewresults', $context)) {
        $node->add(
            get_string('results', 'sociogram'),
            new moodle_url('/mod/sociogram/results.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'sociogramresults'
        );
    }
    if (has_capability('mod/sociogram:manageaccess', $context)) {
        $node->add(
            get_string('manageaccess', 'sociogram'),
            new moodle_url('/mod/sociogram/access.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'sociogramaccess'
        );
    }
    if (has_capability('mod/sociogram:manageseating', $context)) {
        $node->add(
            get_string('seating', 'sociogram'),
            new moodle_url('/mod/sociogram/seating.php', ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            'sociogramseating'
        );
    }
}

/**
 * Reset course user data.
 *
 * @param stdClass $data
 * @return array
 */
function sociogram_reset_userdata($data) {
    global $DB;
    $status = [];
    if (!empty($data->reset_sociogram)) {
        $ids = $DB->get_fieldset_select('sociogram', 'id', 'course = ?', [$data->courseid]);
        foreach ($ids as $id) {
            $DB->delete_records('sociogram_choice', ['sociogramid' => $id]);
            $DB->delete_records('sociogram_submission', ['sociogramid' => $id]);
            $DB->delete_records('sociogram_seating', ['sociogramid' => $id]);
            $DB->delete_records('sociogram_grouprules', ['sociogramid' => $id]);
            $DB->delete_records('sociogram_groupaccess', ['sociogramid' => $id]);
            $DB->delete_records('sociogram_round', ['sociogramid' => $id]);
        }
        $status[] = ['component' => get_string('modulenameplural', 'sociogram'),
            'item' => get_string('resetanswers', 'sociogram'), 'error' => false];
    }
    return $status;
}

/**
 * Course reset form elements.
 *
 * @param MoodleQuickForm $mform
 */
function sociogram_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'sociogramheader', get_string('modulenameplural', 'sociogram'));
    $mform->addElement('advcheckbox', 'reset_sociogram', get_string('resetanswers', 'sociogram'));
}

/**
 * Course reset defaults.
 *
 * @param stdClass $course
 * @return array
 */
function sociogram_reset_course_form_defaults($course) {
    return ['reset_sociogram' => 1];
}

/**
 * Display choices of the seating plan editor, remembered per teacher.
 *
 * @return array
 */
function mod_sociogram_user_preferences(): array {
    $own = [core_user::class, 'is_current_user'];
    return [
        'mod_sociogram_photos' => ['type' => PARAM_INT, 'null' => NULL_NOT_ALLOWED, 'default' => 1,
            'choices' => [0, 1], 'permissioncallback' => $own],
        'mod_sociogram_printphotos' => ['type' => PARAM_INT, 'null' => NULL_NOT_ALLOWED, 'default' => 1,
            'choices' => [0, 1], 'permissioncallback' => $own],
        'mod_sociogram_photosize' => ['type' => PARAM_ALPHA, 'null' => NULL_NOT_ALLOWED, 'default' => 'm',
            'choices' => ['s', 'm', 'l'], 'permissioncallback' => $own],
        'mod_sociogram_namestyle' => ['type' => PARAM_ALPHA, 'null' => NULL_NOT_ALLOWED, 'default' => 'short',
            'choices' => ['first', 'short', 'full'], 'permissioncallback' => $own],
    ];
}

/**
 * Course module info, including the custom completion rules.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function sociogram_get_coursemodule_info($coursemodule) {
    global $DB;
    $sociogram = $DB->get_record(
        'sociogram',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionsubmit'
    );
    if (!$sociogram) {
        return false;
    }
    $result = new cached_cm_info();
    $result->name = $sociogram->name;
    if ($coursemodule->showdescription) {
        $result->content = format_module_intro('sociogram', $sociogram, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $result->customdata['customcompletionrules']['completionsubmit'] = $sociogram->completionsubmit;
    }
    return $result;
}

/**
 * Descriptions of the active custom completion rules.
 *
 * @param cm_info|stdClass $cm
 * @return array
 */
function mod_sociogram_get_completion_active_rule_descriptions($cm) {
    if (empty($cm->customdata['customcompletionrules']) || $cm->completion != COMPLETION_TRACKING_AUTOMATIC) {
        return [];
    }
    $descriptions = [];
    if (!empty($cm->customdata['customcompletionrules']['completionsubmit'])) {
        $descriptions[] = get_string('completionsubmit', 'sociogram');
    }
    return $descriptions;
}
