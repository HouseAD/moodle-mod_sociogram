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
 * Question sets: view the ready-made sets and the sets saved by colleagues, delete your own.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_sociogram\local\templates;

$courseid = required_param('course', PARAM_INT);
$delete = optional_param('delete', 0, PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($course->id);
require_capability('mod/sociogram:addinstance', $context);

$url = new moodle_url('/mod/sociogram/templates.php', ['course' => $course->id]);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('managetemplates', 'sociogram'));
$PAGE->set_heading(format_string($course->fullname));

$isadmin = has_capability('moodle/site:config', context_system::instance());
if ($delete) {
    require_sesskey();
    $t = $DB->get_record('sociogram_template', ['id' => $delete], '*', MUST_EXIST);
    if ($t->userid != $USER->id && !$isadmin) {
        throw new required_capability_exception(context_system::instance(), 'moodle/site:config', 'nopermissions', '');
    }
    $DB->delete_records('sociogram_template', ['id' => $t->id]);
    redirect($url, get_string('templatedeleted', 'sociogram'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managetemplates', 'sociogram'));
echo html_writer::tag('p', get_string('managetemplatesintro', 'sociogram'));

$saved = $DB->get_records('sociogram_template', null, 'name ASC');
$authors = $saved ? user_get_users_by_id(array_unique(array_column($saved, 'userid'))) : [];
foreach (templates::options() as $key => $name) {
    $questions = templates::get($key);
    $meta = '';
    $actions = '';
    if (str_starts_with($key, 't:')) {
        $t = $saved[(int)substr($key, 2)];
        $meta = isset($authors[$t->userid]) ? get_string(
            'templateby',
            'sociogram',
            ['name' => fullname($authors[$t->userid]),
                'date' => userdate($t->timecreated, get_string('strftimedate', 'langconfig'))]
        ) : '';
        if ($t->userid == $USER->id || $isadmin) {
            $del = new moodle_url($url, ['delete' => $t->id, 'sesskey' => sesskey()]);
            $actions = html_writer::start_tag('details', ['class' => 'mt-2']) .
                html_writer::tag('summary', get_string('delete'), ['class' => 'text-danger small']) .
                html_writer::tag(
                    'form',
                    html_writer::input_hidden_params($del) .
                    html_writer::tag(
                        'button',
                        get_string('templatedeleteconfirm', 'sociogram', format_string($t->name)),
                        ['type' => 'submit', 'class' => 'btn btn-sm btn-danger mt-1']
                    ),
                    ['method' => 'post', 'action' => $url->out_omit_querystring()]
                ) .
                html_writer::end_tag('details');
        }
    } else {
        $meta = get_string('templatebuiltin', 'sociogram');
    }
    $items = '';
    foreach ($questions as $q) {
        $items .= html_writer::tag('li', s($q['text']) . ' ' .
            html_writer::span(get_string('qtype_' . $q['qtype'], 'sociogram'), 'badge bg-light text-dark border ms-1'));
    }
    $body = html_writer::tag('h5', s($name), ['class' => 'card-title mb-1']) .
        html_writer::div(s($meta), 'small text-muted mb-2') . html_writer::tag('ol', $items, ['class' => 'mb-0']) . $actions;
    echo html_writer::div(html_writer::div($body, 'card-body'), 'card mb-3');
}

echo $OUTPUT->footer();
