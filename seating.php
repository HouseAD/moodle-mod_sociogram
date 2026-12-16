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
 * Seating plan editor: rooms with versions of the table arrangement, shared by all groups.
 * Own rules and goals are stored per group and used in every room.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_sociogram\local\analysis;
use mod_sociogram\local\helper;

$id = required_param('id', PARAM_INT);
$layoutid = optional_param('layout', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'sociogram');
$sociogram = $DB->get_record('sociogram', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/sociogram:manageseating', $context);

$url = new moodle_url('/mod/sociogram/seating.php', ['id' => $cm->id]);
$PAGE->set_url(new moodle_url($url, $layoutid ? ['layout' => $layoutid] : []));
$PAGE->set_title(format_string($sociogram->name) . ': ' . get_string('seating', 'sociogram'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($sociogram);

$groupid = helper::current_group($cm);
$now = time();
// Answers of the newest measurement, unless the teacher chose another one.
$round = \mod_sociogram\local\rounds::get($sociogram, optional_param('round', 0, PARAM_INT));
if (optional_param('round', 0, PARAM_INT)) {
    $url->param('round', $round->id);
}

// Clean a short name typed by the teacher.
$cleanname = function (string $name, string $default): string {
    $name = trim(clean_param($name, PARAM_TEXT));
    return $name !== '' ? core_text::substr($name, 0, 255) : $default;
};

// Get a layout of this activity or fail.
$getlayout = function (int $lid) use ($DB, $sociogram) {
    return $DB->get_record('sociogram_layout', ['id' => $lid, 'sociogramid' => $sociogram->id], '*', MUST_EXIST);
};

// Store the seats of one group in one version.
$saveseating = function (int $lid, array $assign, array $locked) use ($DB, $sociogram, $groupid, $USER, $now) {
    $data = json_encode(['assign' => (object)clean_param_array($assign, PARAM_INT, true),
        'locked' => array_values(clean_param_array($locked, PARAM_RAW_TRIMMED, true))]);
    $rec = $DB->get_record('sociogram_seating', ['sociogramid' => $sociogram->id, 'groupid' => $groupid, 'layoutid' => $lid]);
    if ($rec) {
        $rec->data = $data;
        $rec->usermodified = $USER->id;
        $rec->timemodified = $now;
        $DB->update_record('sociogram_seating', $rec);
    } else {
        $DB->insert_record('sociogram_seating', (object)['sociogramid' => $sociogram->id, 'groupid' => $groupid,
            'layoutid' => $lid, 'name' => '', 'data' => $data, 'usermodified' => $USER->id,
            'timecreated' => $now, 'timemodified' => $now]);
    }
};

if ($action && $groupid >= 0) {
    require_sesskey();
    if ($action === 'save') {
        $layout = $getlayout($layoutid);
        $decoded = json_decode(required_param('data', PARAM_RAW), true);
        if (!is_array($decoded)) {
            throw new moodle_exception('errorinvaliddata', 'sociogram');
        }
        $transaction = $DB->start_delegated_transaction();
        // Tables of this version (shared with other groups).
        $layout->name = $cleanname($decoded['layoutname'] ?? '', $layout->name);
        $layout->data = json_encode([
            'rows' => max(1, min(30, (int)($decoded['rows'] ?? 5))),
            'cols' => max(1, min(30, (int)($decoded['cols'] ?? 8))),
            'seats' => array_values(clean_param_array((array)($decoded['seats'] ?? []), PARAM_RAW_TRIMMED, true)),
            'board' => in_array($decoded['board'] ?? '', ['top', 'bottom', 'left', 'right']) ? $decoded['board'] : 'top',
        ]);
        $layout->usermodified = $USER->id;
        $layout->timemodified = $now;
        $DB->update_record('sociogram_layout', $layout);
        $room = $DB->get_record('sociogram_room', ['id' => $layout->roomid], '*', MUST_EXIST);
        $room->name = $cleanname($decoded['roomname'] ?? '', $room->name);
        $room->timemodified = $now;
        $DB->update_record('sociogram_room', $room);
        // Rules and goals of this group.
        $ids = fn($v) => array_values(array_filter(array_map('intval', is_array($v) ? $v : [$v])));
        $rules = [];
        foreach ((array)($decoded['rules'] ?? []) as $r) {
            if (!is_array($r) || !($a = $ids($r['a'] ?? []))) {
                continue;
            }
            $rule = ['type' => clean_param($r['type'] ?? '', PARAM_ALPHA), 'a' => $a];
            if (array_key_exists('pos', $r)) {
                $rule['pos'] = clean_param($r['pos'], PARAM_ALPHA);
            }
            if (array_key_exists('b', $r)) {
                $rule['b'] = $ids($r['b']);
            }
            $rules[] = $rule;
        }
        $weights = array_map('intval', clean_param_array((array)($decoded['weights'] ?? []), PARAM_INT, true));
        $rulesdata = json_encode(['rules' => $rules, 'weights' => (object)$weights]);
        $gr = $DB->get_record('sociogram_grouprules', ['sociogramid' => $sociogram->id, 'groupid' => $groupid]);
        if ($gr) {
            $gr->data = $rulesdata;
            $gr->usermodified = $USER->id;
            $gr->timemodified = $now;
            $DB->update_record('sociogram_grouprules', $gr);
        } else {
            $DB->insert_record('sociogram_grouprules', (object)['sociogramid' => $sociogram->id, 'groupid' => $groupid,
                'data' => $rulesdata, 'usermodified' => $USER->id, 'timemodified' => $now]);
        }
        // Seats of this group in this version, and in other versions when calculated for all rooms.
        $saveseating($layout->id, (array)($decoded['assign'] ?? []), (array)($decoded['locked'] ?? []));
        foreach ((array)($decoded['others'] ?? []) as $olid => $o) {
            $other = $DB->get_record('sociogram_layout', ['id' => (int)$olid, 'sociogramid' => $sociogram->id]);
            if ($other && is_array($o)) {
                $saveseating($other->id, (array)($o['assign'] ?? []), (array)($o['locked'] ?? []));
            }
        }
        $transaction->allow_commit();
        redirect(
            new moodle_url($url, ['layout' => $layout->id]),
            get_string('plansaved', 'sociogram'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    } else if ($action === 'addroom') {
        $roomid = $DB->insert_record('sociogram_room', (object)['sociogramid' => $sociogram->id,
            'name' => $cleanname(optional_param('name', '', PARAM_TEXT), get_string('defaultroomname', 'sociogram')),
            'timecreated' => $now, 'timemodified' => $now]);
        $newid = $DB->insert_record('sociogram_layout', (object)['sociogramid' => $sociogram->id, 'roomid' => $roomid,
            'name' => get_string('defaultlayoutname', 'sociogram'), 'data' => '{}', 'usermodified' => $USER->id,
            'timecreated' => $now, 'timemodified' => $now]);
        redirect(new moodle_url($url, ['layout' => $newid]));
    } else if ($action === 'addversion') {
        $from = $getlayout(required_param('from', PARAM_INT));
        $copy = optional_param('copy', 1, PARAM_BOOL);
        $newid = $DB->insert_record('sociogram_layout', (object)['sociogramid' => $sociogram->id, 'roomid' => $from->roomid,
            'name' => $cleanname(optional_param('name', '', PARAM_TEXT), get_string('defaultlayoutname', 'sociogram')),
            'data' => $copy ? $from->data : '{}', 'usermodified' => $USER->id,
            'timecreated' => $now, 'timemodified' => $now]);
        if (
            $copy && ($seat = $DB->get_record(
                'sociogram_seating',
                ['sociogramid' => $sociogram->id, 'groupid' => $groupid, 'layoutid' => $from->id]
            ))
        ) {
            $d = json_decode($seat->data, true) ?: [];
            $saveseating($newid, (array)($d['assign'] ?? []), (array)($d['locked'] ?? []));
        }
        redirect(new moodle_url($url, ['layout' => $newid]));
    } else if ($action === 'deletelayout') {
        $layout = $getlayout($layoutid);
        $DB->delete_records('sociogram_seating', ['sociogramid' => $sociogram->id, 'layoutid' => $layout->id]);
        $DB->delete_records('sociogram_layout', ['id' => $layout->id]);
        if (!$DB->record_exists('sociogram_layout', ['roomid' => $layout->roomid])) {
            $DB->delete_records('sociogram_room', ['id' => $layout->roomid]);
        }
        redirect($url, get_string('plandeleted', 'sociogram'), null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

echo $OUTPUT->header();
$crosslink = has_capability('mod/sociogram:viewresults', $context) ? $OUTPUT->single_button(
    new moodle_url('/mod/sociogram/results.php', ['id' => $cm->id]),
    get_string('viewresults', 'sociogram'),
    'get'
) : '';
$roundselect = \mod_sociogram\local\rounds::selector(
    $sociogram,
    new moodle_url($url),
    (int)$round->id,
    'round',
    get_string('roundforseating', 'sociogram')
);
echo html_writer::div(
    html_writer::div(helper::group_menu($cm, $url) . $roundselect, 'd-flex flex-wrap gap-3') . $crosslink,
    'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 d-print-none sociogram-topbar'
);

if ($groupid < 0) {
    echo $OUTPUT->notification(get_string('nogroupsavailable', 'sociogram'), 'warning');
    echo $OUTPUT->footer();
    die;
}

$members = analysis::get_members($context, $groupid);
if (!$members) {
    echo $OUTPUT->notification(get_string('nostudents', 'sociogram'), 'info');
    echo $OUTPUT->footer();
    die;
}
$an = new analysis($sociogram, $groupid, $members, (int)$round->id);
$names = analysis::short_names($members);

// Rooms and their versions. Start with one empty room the first time.
$rooms = $DB->get_records('sociogram_room', ['sociogramid' => $sociogram->id], 'name ASC, id ASC');
if (!$rooms) {
    $rid = $DB->insert_record('sociogram_room', (object)['sociogramid' => $sociogram->id,
        'name' => get_string('defaultroomname', 'sociogram'), 'timecreated' => $now, 'timemodified' => $now]);
    $DB->insert_record('sociogram_layout', (object)['sociogramid' => $sociogram->id, 'roomid' => $rid,
        'name' => get_string('defaultlayoutname', 'sociogram'), 'data' => '{}', 'usermodified' => $USER->id,
        'timecreated' => $now, 'timemodified' => $now]);
    $rooms = $DB->get_records('sociogram_room', ['sociogramid' => $sociogram->id], 'name ASC, id ASC');
}
$layouts = $DB->get_records('sociogram_layout', ['sociogramid' => $sociogram->id], 'id ASC');
$seatings = $DB->get_records(
    'sociogram_seating',
    ['sociogramid' => $sociogram->id],
    'timemodified DESC',
    'id, groupid, layoutid, data, timemodified'
);
$mine = [];
$usedby = [];
foreach ($seatings as $s) {
    $usedby[$s->layoutid][$s->groupid] = true;
    if ($s->groupid == $groupid && !isset($mine[$s->layoutid])) {
        $mine[$s->layoutid] = $s;
    }
}
// Room without versions (should not happen): give it one.
foreach ($rooms as $room) {
    $has = array_filter($layouts, fn($l) => $l->roomid == $room->id);
    if (!$has) {
        $lid = $DB->insert_record('sociogram_layout', (object)['sociogramid' => $sociogram->id, 'roomid' => $room->id,
            'name' => get_string('defaultlayoutname', 'sociogram'), 'data' => '{}', 'usermodified' => $USER->id,
            'timecreated' => $now, 'timemodified' => $now]);
        $layouts[$lid] = $DB->get_record('sociogram_layout', ['id' => $lid]);
    }
}
if (!$layoutid || !isset($layouts[$layoutid])) {
    // The version this group used last, otherwise the first one.
    $layoutid = $mine ? (int)array_key_first($mine) : 0;
    if (!$layoutid || !isset($layouts[$layoutid])) {
        $layoutid = (int)array_key_first($layouts);
    }
}
$layout = $layouts[$layoutid];
$room = $rooms[$layout->roomid];

// Room tabs: each tab opens the version this group used last in that room.
$tabs = [];
foreach ($rooms as $r) {
    $target = 0;
    foreach ($mine as $lid => $s) {
        if (isset($layouts[$lid]) && $layouts[$lid]->roomid == $r->id) {
            $target = $lid;
            break;
        }
    }
    if (!$target) {
        foreach ($layouts as $l) {
            if ($l->roomid == $r->id) {
                $target = $l->id;
                break;
            }
        }
    }
    $tabs[] = html_writer::tag('li', html_writer::link(
        new moodle_url($url, ['layout' => $target]),
        format_string($r->name),
        ['class' => 'nav-link' . ($r->id == $room->id ? ' active' : '')]
    ), ['class' => 'nav-item']);
}
$addroom = html_writer::start_tag('details', ['class' => 'sociogram-add']) .
    html_writer::tag('summary', '+ ' . get_string('addroom', 'sociogram'), ['class' => 'nav-link']) .
    html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'sociogram-addform']) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'addroom']) .
    html_writer::empty_tag('input', ['type' => 'text', 'name' => 'name', 'class' => 'form-control form-control-sm',
        'placeholder' => get_string('roomnameplaceholder', 'sociogram'), 'aria-label' => get_string('roomname', 'sociogram'),
        'maxlength' => 255]) .
    html_writer::tag('button', get_string('add'), ['type' => 'submit', 'class' => 'btn btn-sm btn-primary']) .
    html_writer::end_tag('form') . html_writer::end_tag('details');
$tabs[] = html_writer::tag('li', $addroom, ['class' => 'nav-item']);
echo html_writer::tag('ul', implode('', $tabs), ['class' => 'nav nav-tabs mb-2 d-print-none sociogram-roomtabs']);

// Versions of this room.
$pills = [html_writer::span(get_string('versions', 'sociogram') . ':', 'small text-muted me-1')];
foreach ($layouts as $l) {
    if ($l->roomid != $room->id) {
        continue;
    }
    $pills[] = html_writer::link(
        new moodle_url($url, ['layout' => $l->id]),
        format_string($l->name),
        ['class' => 'btn btn-sm rounded-pill ' . ($l->id == $layout->id ? 'btn-primary' : 'btn-outline-primary')]
    );
}
$addversion = html_writer::start_tag('details', ['class' => 'sociogram-add d-inline-block']) .
    html_writer::tag(
        'summary',
        '+ ' . get_string('addversion', 'sociogram'),
        ['class' => 'btn btn-sm rounded-pill btn-outline-secondary']
    ) .
    html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'sociogram-addform']) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'addversion']) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'from', 'value' => $layout->id]) .
    html_writer::empty_tag('input', ['type' => 'text', 'name' => 'name', 'class' => 'form-control form-control-sm',
        'placeholder' => get_string('versionnameplaceholder', 'sociogram'),
        'aria-label' => get_string('versionname', 'sociogram'), 'maxlength' => 255]) .
    html_writer::select([1 => get_string('versioncopy', 'sociogram', format_string($layout->name)),
        0 => get_string('versionempty', 'sociogram')], 'copy', 1, false, ['class' => 'form-select form-select-sm']) .
    html_writer::tag('button', get_string('add'), ['type' => 'submit', 'class' => 'btn btn-sm btn-primary']) .
    html_writer::end_tag('form') . html_writer::end_tag('details');
$pills[] = $addversion;
echo html_writer::div(implode(' ', $pills), 'd-flex flex-wrap gap-1 align-items-center mb-3 d-print-none sociogram-versions');

// Data for the editor.
$relations = $an->export_relations();
$received = [];
foreach (['workpos', 'socialpos', 'otherpos'] as $t) {
    foreach ($relations[$t] ?? [] as $e) {
        $received[$e[1]] = ($received[$e[1]] ?? 0) + 1;
    }
}
$groupname = function (int $gid): string {
    return $gid ? format_string(groups_get_group_name($gid)) : get_string('allparticipants');
};
$others = [];
foreach (array_keys($usedby[$layout->id] ?? []) as $gid) {
    if ($gid != $groupid) {
        $others[] = $groupname($gid);
    }
}
$decode = fn($json) => is_array($d = json_decode((string)$json, true)) ? $d : [];
$ld = $decode($layout->data);
$sd = isset($mine[$layout->id]) ? $decode($mine[$layout->id]->data) : null;
$grrec = $DB->get_record('sociogram_grouprules', ['sociogramid' => $sociogram->id, 'groupid' => $groupid]);
$gd = $grrec ? $decode($grrec->data) : null;
// The other versions this group has a seating in, for "calculate for all rooms".
$alsoused = [];
foreach ($mine as $lid => $s) {
    if ($lid == $layout->id || !isset($layouts[$lid])) {
        continue;
    }
    $d = $decode($layouts[$lid]->data);
    $sdata = $decode($s->data);
    $alsoused[] = ['id' => (int)$lid, 'name' => format_string($rooms[$layouts[$lid]->roomid]->name ?? '') . ' · ' .
        format_string($layouts[$lid]->name), 'rows' => (int)($d['rows'] ?? 0), 'cols' => (int)($d['cols'] ?? 0),
        'seats' => $d['seats'] ?? [], 'board' => $d['board'] ?? 'top',
        'assign' => $sdata['assign'] ?? new stdClass(), 'locked' => $sdata['locked'] ?? []];
}

$stringkeys = ['room', 'layout', 'preset_duos', 'preset_fours', 'preset_sixes', 'preset_horseshoe', 'preset_singles',
    'preset_rows3', 'preset_empty', 'seatcount', 'makelayout', 'rows', 'cols', 'editmode_seats', 'editmode_students',
    'editseatshelp', 'front', 'goals', 'goal_work', 'goal_friends', 'goal_conflict', 'goal_isolated', 'goal_learn',
    'goal_mix', 'goalpreset_work', 'goalpreset_learn', 'goalpreset_calm', 'goalpreset_mix', 'noanswersseating', 'rules',
    'rule_apart', 'rule_together', 'rule_front', 'rule_back', 'addrule', 'norules', 'calculate', 'random',
    'alphabetical', 'clearall', 'unplaced', 'warnings', 'nowarnings', 'warn_negative', 'warn_apart', 'warn_together',
    'warn_isolated', 'warn_front', 'warn_back', 'warn_unplaced', 'warn_noseats', 'save',
    'print', 'lock', 'unlock', 'lockhelp', 'score',
    'calculating', 'dragsthelp', 'remove', 'chooseStudent', 'seats', 'students', 'teacherdesk',
    'goalshelp', 'iterations', 'preset_dtd', 'preset_fives', 'rule_left', 'rule_mid', 'rule_right',
    'pos_any', 'pos_left', 'pos_mid', 'pos_right', 'pos_front', 'pos_back', 'poscol', 'posrow', 'rule', 'rulepartners',
    'choosestudents', 'choosestudentsb', 'searchstudent', 'selectall', 'selectnone', 'done', 'nchosen', 'warn_zone',
    'amongthemselves', 'hint_together', 'hint_together_group', 'hint_apart', 'hint_apart_group', 'hint_unary',
    'roomname', 'versionname', 'thisroom', 'wholeclass', 'sharedwith', 'notshared', 'calculateall', 'calculateallhelp',
    'unsaved', 'display', 'showphotos', 'photosize', 'photosize_s', 'photosize_m', 'photosize_l', 'namestyle',
    'namestyle_first', 'namestyle_short', 'namestyle_full', 'printphotos', 'photosdisabled', 'board', 'board_top',
    'board_bottom', 'board_left', 'board_right', 'boardlabel', 'savepdf', 'preset_threes', 'goalpresetused'];
$strings = [];
foreach ($stringkeys as $k) {
    $strings[$k] = get_string('js_' . $k, 'sociogram');
}

// Profile pictures (only real uploads; otherwise the editor shows initials).
$photosdisabled = !empty($CFG->disableuserimages);
$photo = function (stdClass $u) use ($PAGE, $photosdisabled) {
    if ($photosdisabled || empty($u->picture)) {
        return null;
    }
    $up = new user_picture($u);
    $up->size = 100;
    return $up->get_url($PAGE)->out(false);
};
$initials = fn(stdClass $u) => core_text::strtoupper(core_text::substr($u->firstname, 0, 1) .
    core_text::substr($u->lastname, 0, 1));
$jsdata = [
    'students' => array_map(fn($uid) => ['id' => (int)$uid, 'name' => $names[$uid], 'first' => $members[$uid]->firstname,
        'full' => fullname($members[$uid]), 'photo' => $photo($members[$uid]), 'initials' => $initials($members[$uid]),
        'received' => $received[$uid] ?? 0], array_keys($members)),
    'view' => [
        'photos' => get_user_preferences('mod_sociogram_photos', 1),
        'size' => get_user_preferences('mod_sociogram_photosize', 'm'),
        'names' => get_user_preferences('mod_sociogram_namestyle', 'short'),
        'printphotos' => get_user_preferences('mod_sociogram_printphotos', 1),
    ],
    'photosdisabled' => $photosdisabled,
    'relations' => $relations,
    'hasanswers' => $an->has_answers(),
    'qtypes' => array_values(array_unique(array_map(fn($q) => $q->qtype, $an->get_questions()))),
    'layout' => ['id' => (int)$layout->id, 'name' => $layout->name, 'roomname' => $room->name,
        'rows' => (int)($ld['rows'] ?? 0), 'cols' => (int)($ld['cols'] ?? 0), 'seats' => $ld['seats'] ?? [],
        'board' => $ld['board'] ?? 'top'],
    'seating' => $sd,
    'grouprules' => $gd,
    'sharedwith' => $others,
    'alsoused' => $alsoused,
    'strings' => $strings,
    'groupname' => $groupname($groupid),
    'pdfurl' => (new moodle_url('/mod/sociogram/pdf.php', ['id' => $cm->id, 'type' => 'seating',
        'group' => $groupid]))->out(false),
];

echo html_writer::div('', 'sociogram-seating', [
    'id' => 'sociogram-seating',
    'data-seating' => json_encode($jsdata),
]);

// Save form (filled by JavaScript).
$saveform = html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false),
    'id' => 'sociogram-saveform', 'class' => 'd-print-none']);
$saveform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
$saveform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'save']);
$saveform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'layout', 'value' => $layout->id]);
$saveform .= html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'data', 'value' => '']);
$saveform .= html_writer::end_tag('form');
echo $saveform;

// Delete this version (two steps, without a browser dialog).
$delwarn = $others ? get_string('deleteversionshared', 'sociogram', implode(', ', $others)) :
    get_string('deleteversionhelp', 'sociogram');
echo html_writer::start_tag('details', ['class' => 'mt-4 d-print-none', 'id' => 'sociogram-deleteform']) .
    html_writer::tag('summary', get_string('deleteversion', 'sociogram'), ['class' => 'text-danger small']) .
    html_writer::start_tag('form', ['method' => 'post', 'action' => $url->out(false), 'class' => 'mt-2']) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'deletelayout']) .
    html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'layout', 'value' => $layout->id]) .
    html_writer::tag('p', s($delwarn), ['class' => 'small mb-2']) .
    html_writer::tag(
        'button',
        get_string('deleteversionconfirm', 'sociogram', format_string($layout->name)),
        ['type' => 'submit', 'class' => 'btn btn-sm btn-danger']
    ) .
    html_writer::end_tag('form') . html_writer::end_tag('details');

$PAGE->requires->js_call_amd('mod_sociogram/seating', 'init', ['#sociogram-seating']);
echo $OUTPUT->footer();
