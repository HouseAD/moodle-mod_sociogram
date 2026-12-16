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
 * Main page: questionnaire for students, overview for teachers.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_sociogram\local\access;
use mod_sociogram\local\analysis;
use mod_sociogram\local\helper;
use mod_sociogram\local\progress;

$id = required_param('id', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'sociogram');
$sociogram = $DB->get_record('sociogram', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/sociogram:view', $context);

$url = new moodle_url('/mod/sociogram/view.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($sociogram->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($sociogram);

$event = \mod_sociogram\event\course_module_viewed::create([
    'objectid' => $sociogram->id,
    'context' => $context,
]);
$event->add_record_snapshot('course', $course);
$event->add_record_snapshot('sociogram', $sociogram);
$event->trigger();
$completion = new completion_info($course);
$completion->set_module_viewed($cm);

$canmanageaccess = has_capability('mod/sociogram:manageaccess', $context);
$isteacher = has_capability('mod/sociogram:viewresults', $context) || has_capability('mod/sociogram:manageseating', $context)
    || $canmanageaccess;
$cansubmit = has_capability('mod/sociogram:submit', $context, null, false);
$groupid = helper::current_group($cm);
$allowedqtypes = \mod_sociogram\local\templates::allowed_qtypes();
$questions = array_filter(
    $DB->get_records('sociogram_question', ['sociogramid' => $sociogram->id], 'sortorder ASC'),
    fn($q) => in_array($q->qtype, $allowedqtypes)
);

// Opening and closing time of this group (or of the activity when the group has no own times).
[$timeopen, $timeclose] = access::get_times($sociogram, max(0, $groupid));
$state = access::state($timeopen, $timeclose);
// Students always answer in the newest measurement.
$roundid = \mod_sociogram\local\rounds::current_id($sociogram);
$isopen = ($state === access::OPEN);

// Student form handling must happen before output.
$form = null;
$saved = false;
if ($cansubmit && $groupid >= 0 && $isopen && $questions) {
    $members = analysis::get_members($context, max(0, $groupid));
    if (isset($members[$USER->id]) && ($groupid == 0 || groups_is_member($groupid, $USER->id))) {
        $names = [];
        foreach ($members as $m) {
            if ($m->id != $USER->id) {
                $names[$m->id] = fullname($m);
            }
        }
        core_collator::asort($names);
        $form = new \mod_sociogram\form\answer_form($url, [
            'questions' => $questions,
            'options' => $names,
            'maxchoices' => (int)$sociogram->maxchoices,
            'weighted' => (bool)$sociogram->weighted,
            'id' => $cm->id,
            'group' => $groupid,
        ]);
        if ($data = $form->get_data()) {
            helper::save_answers($sociogram->id, $groupid, $USER->id, $form->get_answers($data), $roundid);
            if ($completion->is_enabled($cm) && $sociogram->completionsubmit) {
                $completion->update_state($cm, COMPLETION_COMPLETE);
            }
            redirect($url, get_string('answerssaved', 'sociogram'), null, \core\output\notification::NOTIFY_SUCCESS);
        }
        $form->set_answers(helper::load_answers($sociogram->id, $groupid, $USER->id, $roundid));
    }
}

echo $OUTPUT->header();

echo helper::group_menu($cm, $url);

if (!$isteacher && $groupid >= 0 && ($timeopen || $timeclose)) {
    echo html_writer::div(s(access::describe($timeopen, $timeclose)), 'mb-3 text-muted');
}

if ($isteacher) {
    if ($groupid < 0) {
        echo $OUTPUT->notification(get_string('nogroupsavailable', 'sociogram'), 'warning');
    } else {
        // Is the questionnaire open for this group?
        echo $OUTPUT->heading(get_string('accessheading', 'sociogram') . ': ' .
            format_string(\mod_sociogram\local\rounds::current($sociogram)->name), 3);
        $statushtml = access::state_badge($state) . ' ' .
            html_writer::span(s(access::describe($timeopen, $timeclose)), 'ms-1');
        if ($canmanageaccess) {
            $accessurl = new moodle_url('/mod/sociogram/access.php', ['id' => $cm->id]);
            $act = $isopen ? 'close' : 'open';
            $label = get_string($isopen ? 'closenow' : 'opennow', 'sociogram');
            $hidden = html_writer::input_hidden_params(new moodle_url($accessurl, ['action' => $act,
                'group' => max(0, $groupid), 'returnto' => 'view', 'sesskey' => sesskey()]));
            $statushtml .= html_writer::tag(
                'form',
                $hidden . html_writer::tag(
                    'button',
                    $label,
                    ['type' => 'submit', 'class' => 'btn btn-sm ' . ($isopen ? 'btn-danger' : 'btn-success')]
                ),
                ['method' => 'post', 'action' => $accessurl->out_omit_querystring(), 'class' => 'd-inline-block ms-3']
            );
            $statushtml .= html_writer::link(
                $accessurl,
                get_string('manageaccesslink', 'sociogram'),
                ['class' => 'ms-3']
            );
        }
        echo html_writer::div($statushtml, 'sociogram-accessstatus d-flex flex-wrap align-items-center mb-4');

        // Who is finished and who is not, refreshed while the questionnaire is open.
        echo $OUTPUT->heading(get_string('progress', 'sociogram'), 3);
        echo html_writer::div(progress::render($context, $sociogram, $groupid), '', ['id' => 'sociogram-progress']);
        if ($isopen) {
            echo html_writer::div(get_string('autorefresh', 'sociogram'), 'small text-muted mb-3');
            $refreshurl = new moodle_url('/mod/sociogram/progress.php', ['id' => $cm->id, 'group' => $groupid]);
            $PAGE->requires->js_amd_inline('
                (function() {
                    var el = document.getElementById("sociogram-progress");
                    if (!el || !window.fetch) {
                        return;
                    }
                    setInterval(function() {
                        if (document.hidden) {
                            return;
                        }
                        fetch(' . json_encode($refreshurl->out(false)) . ', {credentials: "same-origin"})
                            .then(function(r) { return r.ok ? r.json() : null; })
                            .then(function(d) { if (d && typeof d.html === "string") { el.innerHTML = d.html; } })
                            .catch(function() {});
                    }, 30000);
                })();');
        }
        $buttons = '';
        if (has_capability('mod/sociogram:viewresults', $context)) {
            $buttons .= $OUTPUT->single_button(
                new moodle_url('/mod/sociogram/results.php', ['id' => $cm->id]),
                get_string('viewresults', 'sociogram'),
                'get',
                ['type' => 'primary']
            );
        }
        if (has_capability('mod/sociogram:manageseating', $context)) {
            $buttons .= ' ' . $OUTPUT->single_button(
                new moodle_url('/mod/sociogram/seating.php', ['id' => $cm->id]),
                get_string('makeseating', 'sociogram'),
                'get'
            );
        }
        echo html_writer::div($buttons, 'd-flex gap-2 mb-4');
        echo html_writer::div(get_string('privacynote', 'sociogram'), 'alert alert-info');
    }
}

if ($cansubmit && !$isteacher) {
    if (!$questions) {
        echo $OUTPUT->notification(get_string('noquestions', 'sociogram'), 'info');
    } else if ($groupid >= 0 && !$isopen) {
        $key = ($state === access::NOTYET) ? 'notopenyet' : 'closed';
        echo $OUTPUT->notification(get_string($key, 'sociogram'), 'info');
    } else if ($groupid < 0 || !$form) {
        echo $OUTPUT->notification(get_string('notingroup', 'sociogram'), 'warning');
    } else {
        $hassubmitted = $DB->record_exists(
            'sociogram_submission',
            ['sociogramid' => $sociogram->id, 'roundid' => $roundid, 'groupid' => $groupid, 'userid' => $USER->id]
        );
        if ($hassubmitted) {
            echo $OUTPUT->notification(get_string('alreadyanswered', 'sociogram'), 'success');
        }
        echo html_writer::div(get_string('studentintro', 'sociogram'), 'alert alert-secondary');
        $form->display();
    }
}

echo $OUTPUT->footer();
