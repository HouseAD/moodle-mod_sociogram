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
 * Open and close the questionnaire per group, by hand or on a date and time.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_sociogram\local\access;
use mod_sociogram\local\progress;
use mod_sociogram\local\rounds;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'sociogram');
$sociogram = $DB->get_record('sociogram', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/sociogram:manageaccess', $context);

$url = new moodle_url('/mod/sociogram/access.php', ['id' => $cm->id]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($sociogram->name) . ': ' . get_string('manageaccess', 'sociogram'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($sociogram);

$groups = access::manageable_groups($cm);

// Measurements: start a new one, or delete one.
if ($action === 'startround' || $action === 'deleteround') {
    require_sesskey();
    if ($action === 'startround') {
        rounds::start($sociogram, optional_param('roundname', '', PARAM_TEXT));
        $msg = 'roundstarted';
    } else {
        rounds::delete($sociogram, required_param('round', PARAM_INT));
        $msg = 'rounddeleted';
    }
    $completion = new completion_info($course);
    if ($completion->is_enabled($cm) && $sociogram->completionsubmit) {
        // Everybody has to fill in the new measurement again.
        $completion->reset_all_state($cm);
    }
    redirect(
        new moodle_url($url, [], 'rounds'),
        get_string($msg, 'sociogram'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Open, close or reset by hand.
if ($action !== '') {
    require_sesskey();
    $group = required_param('group', PARAM_INT);
    $returnto = optional_param('returnto', 'access', PARAM_ALPHA);
    $targets = ($group === -1) ? array_keys($groups) : [$group];
    foreach ($targets as $gid) {
        if (!array_key_exists($gid, $groups)) {
            throw new moodle_exception('invalidgroupid');
        }
        match ($action) {
            'open' => access::open_now($sociogram, $gid),
            'close' => access::close_now($sociogram, $gid),
            'reset' => access::reset($sociogram, $gid),
            default => throw new moodle_exception('invalidaction'),
        };
    }
    $back = ($returnto === 'view') ? new moodle_url('/mod/sociogram/view.php', ['id' => $cm->id]) : $url;
    $msg = ['open' => 'openeddone', 'close' => 'closeddone', 'reset' => 'resetdone'][$action];
    redirect($back, get_string($msg, 'sociogram'), null, \core\output\notification::NOTIFY_SUCCESS);
}

// Schedule.
$editgroup = optional_param('group', null, PARAM_INT);
$form = new \mod_sociogram\form\access_form($url, ['id' => $cm->id, 'groups' => $groups]);
if ($form->is_cancelled()) {
    redirect($url);
}
if ($data = $form->get_data()) {
    foreach ($form->get_groupids($data) as $gid) {
        access::set_times($sociogram, $gid, (int)($data->timeopen ?? 0), (int)($data->timeclose ?? 0));
    }
    redirect($url, get_string('schedulesaved', 'sociogram'), null, \core\output\notification::NOTIFY_SUCCESS);
}
if ($editgroup !== null && array_key_exists($editgroup, $groups)) {
    [$o, $c] = access::get_times($sociogram, $editgroup);
    $form->set_data(['groups' => [$editgroup => 1], 'timeopen' => $o, 'timeclose' => $c]);
}

echo $OUTPUT->header();

echo $OUTPUT->heading(get_string('manageaccess', 'sociogram'), 3);
echo html_writer::tag('p', get_string('manageaccessintro', 'sociogram'));

$records = access::get_group_records($sociogram->id);
$counts = progress::counts($context, $sociogram->id, array_keys($groups));

$button = function (string $action, int $gid, string $label, string $style = 'secondary') use ($url): string {
    $form = html_writer::input_hidden_params(new moodle_url($url, ['action' => $action, 'group' => $gid,
        'sesskey' => sesskey()]));
    return html_writer::tag(
        'form',
        $form . html_writer::tag(
            'button',
            $label,
            ['type' => 'submit', 'class' => "btn btn-sm btn-$style"]
        ),
        ['method' => 'post', 'action' => $url->out_omit_querystring(), 'class' => 'd-inline-block me-1 mb-1']
    );
};

$table = new html_table();
$table->attributes['class'] = 'generaltable sociogram-accesstable';
$table->head = [get_string('group'), get_string('status'), get_string('progress', 'sociogram'),
    get_string('times', 'sociogram'), ''];
foreach ($groups as $gid => $name) {
    $rec = $records[$gid] ?? null;
    [$open, $close, $own] = access::get_times($sociogram, $gid, $rec);
    $state = access::state($open, $close);
    [$done, $total] = $counts[$gid];
    $viewparams = $gid ? ['id' => $cm->id, 'group' => $gid] : ['id' => $cm->id];
    $link = html_writer::link(new moodle_url('/mod/sociogram/view.php', $viewparams), $name);
    $times = s(access::describe($open, $close));
    $times .= html_writer::div(
        $own ? get_string('ownschedule', 'sociogram') : get_string('activityschedule', 'sociogram'),
        'small text-muted'
    );
    $actions = ($state === access::OPEN)
        ? $button('close', $gid, get_string('closenow', 'sociogram'), 'danger')
        : $button('open', $gid, get_string('opennow', 'sociogram'), 'success');
    $actions .= html_writer::link(
        new moodle_url($url, ['group' => $gid], 'schedule'),
        get_string('editschedule', 'sociogram'),
        ['class' => 'btn btn-sm btn-outline-secondary me-1 mb-1']
    );
    if ($own) {
        $actions .= $button('reset', $gid, get_string('resetschedule', 'sociogram'), 'link');
    }
    $table->data[] = [
        $link,
        access::state_badge($state),
        html_writer::div(progress::bar($done, $total), 'sociogram-minibar') .
            html_writer::div(get_string('donecount', 'sociogram', ['done' => $done, 'total' => $total]), 'small'),
        $times,
        $actions,
    ];
}
echo html_writer::table($table);

if (count($groups) > 1) {
    echo html_writer::div(
        $button('open', -1, get_string('openall', 'sociogram'), 'outline-success') .
        $button('close', -1, get_string('closeall', 'sociogram'), 'outline-danger'),
        'mt-2 mb-4'
    );
}

echo html_writer::tag('p', get_string(
    'activitytimes',
    'sociogram',
    s(access::describe((int)$sociogram->timeopen, (int)$sociogram->timeclose))
), ['class' => 'text-muted small']);

echo html_writer::tag('h4', get_string('scheduleheading', 'sociogram'), ['id' => 'schedule', 'class' => 'mt-4']);
echo html_writer::tag('p', get_string('scheduleintro', 'sociogram'));
$form->display();

// Measurements.
echo html_writer::tag('h4', get_string('rounds', 'sociogram'), ['id' => 'rounds', 'class' => 'mt-5']);
echo html_writer::tag('p', get_string('roundsintro', 'sociogram'));
rounds::current($sociogram);
$all = rounds::all($sociogram->id);
$rcounts = rounds::counts($sociogram->id);
$current = array_key_last($all);
$rt = new html_table();
$rt->attributes['class'] = 'generaltable';
$rt->head = [get_string('round', 'sociogram'), get_string('roundstarted_col', 'sociogram'),
    get_string('roundanswers', 'sociogram'), ''];
foreach ($all as $r) {
    $name = format_string($r->name);
    if ($r->id == $current) {
        $name .= ' ' . html_writer::span(get_string('roundcurrent', 'sociogram'), 'badge bg-success ms-1');
    }
    $del = '';
    if (count($all) > 1) {
        $delurl = new moodle_url($url, ['action' => 'deleteround', 'round' => $r->id, 'sesskey' => sesskey()]);
        $del = html_writer::start_tag('details') .
            html_writer::tag('summary', get_string('delete'), ['class' => 'text-danger small']) .
            html_writer::tag(
                'form',
                html_writer::input_hidden_params($delurl) .
                html_writer::tag('p', get_string('rounddeletehelp', 'sociogram'), ['class' => 'small mb-1']) .
                html_writer::tag(
                    'button',
                    get_string('rounddeleteconfirm', 'sociogram', format_string($r->name)),
                    ['type' => 'submit', 'class' => 'btn btn-sm btn-danger']
                ),
                ['method' => 'post', 'action' => $url->out_omit_querystring()]
            ) .
            html_writer::end_tag('details');
    }
    $rt->data[] = [$name, userdate($r->timecreated, get_string('strftimedatetime', 'langconfig')),
        $rcounts[$r->id] ?? 0, $del];
}
echo html_writer::table($rt);
$starturl = new moodle_url($url, ['action' => 'startround', 'sesskey' => sesskey()]);
echo html_writer::tag(
    'form',
    html_writer::input_hidden_params($starturl) .
    html_writer::tag('label', get_string('newroundname', 'sociogram'), ['for' => 'sociogram-roundname', 'class' => 'me-2']) .
    html_writer::empty_tag('input', ['type' => 'text', 'name' => 'roundname', 'id' => 'sociogram-roundname',
        'class' => 'form-control d-inline-block w-auto me-2', 'maxlength' => 255, 'value' => rounds::default_name()]) .
    html_writer::tag('button', get_string('startround', 'sociogram'), ['type' => 'submit', 'class' => 'btn btn-primary']),
    ['method' => 'post', 'action' => $url->out_omit_querystring(), 'class' => 'mb-2']
);
echo html_writer::div(get_string('startroundhelp', 'sociogram'), 'small text-muted mb-4');

echo $OUTPUT->footer();
