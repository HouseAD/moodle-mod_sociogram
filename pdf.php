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
 * PDF files: seating plan, group overview, one student.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_sociogram\local\access;
use mod_sociogram\local\analysis;
use mod_sociogram\local\pdfexport;
use mod_sociogram\local\rounds;
use mod_sociogram\local\signals;

$id = required_param('id', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);
$groupid = required_param('group', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'sociogram');
$sociogram = $DB->get_record('sociogram', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
$PAGE->set_url(new moodle_url('/mod/sociogram/pdf.php', ['id' => $cm->id, 'type' => $type, 'group' => $groupid]));

// Only groups this teacher may see.
if (!array_key_exists(max(0, $groupid), access::manageable_groups($cm))) {
    throw new moodle_exception('invalidgroupid');
}
$groupid = max(0, $groupid);
$members = analysis::get_members($context, $groupid);
$groupname = $groupid ? format_string(groups_get_group_name($groupid)) : get_string('allparticipants');
$activity = format_string($sociogram->name);
$safe = fn(string $s) => clean_filename(str_replace(' ', '_', $s));

if ($type === 'seating') {
    require_capability('mod/sociogram:manageseating', $context);
    require_sesskey();
    $data = json_decode(required_param('data', PARAM_RAW), true);
    if (!is_array($data)) {
        throw new moodle_exception('errorinvaliddata', 'sociogram');
    }
    $texts = fn($list) => array_values(array_filter(array_map(
        fn($t) => clean_param((string)$t, PARAM_TEXT),
        array_slice((array)$list, 0, 40)
    ), fn($t) => $t !== ''));
    $assign = [];
    foreach ((array)($data['assign'] ?? []) as $k => $uid) {
        if (preg_match('/^\d+,\d+$/', (string)$k) && isset($members[(int)$uid])) {
            $assign[$k] = (int)$uid;
        }
    }
    $plan = [
        'rows' => max(1, min(30, (int)($data['rows'] ?? 5))),
        'cols' => max(1, min(30, (int)($data['cols'] ?? 8))),
        'seats' => array_values(array_filter(
            array_map('strval', (array)($data['seats'] ?? [])),
            fn($k) => preg_match('/^\d+,\d+$/', $k)
        )),
        'assign' => $assign,
        'board' => (string)($data['board'] ?? 'top'),
        'goaltexts' => $texts($data['goaltexts'] ?? []),
        'ruletexts' => $texts($data['ruletexts'] ?? []),
        'names' => in_array($data['names'] ?? '', ['first', 'short', 'full']) ? $data['names'] : 'short',
        'photos' => !empty($data['photos']),
    ];
    $room = clean_param((string)($data['roomname'] ?? ''), PARAM_TEXT);
    $version = clean_param((string)($data['layoutname'] ?? ''), PARAM_TEXT);
    $pdf = pdfexport::seating(
        ['activity' => $activity, 'group' => $groupname, 'room' => $room, 'version' => $version],
        $plan,
        $members
    );
    $pdf->Output($safe(get_string('seating', 'sociogram') . ' ' . $groupname) . '.pdf', 'I');
    die;
}

require_capability('mod/sociogram:viewresults', $context);
$round = rounds::get($sociogram, optional_param('round', 0, PARAM_INT));
$an = new analysis($sociogram, $groupid, $members, (int)$round->id);
if (!$an->has_answers()) {
    throw new moodle_exception('noanswersyet', 'sociogram');
}
// The previous measurement, to see who goes down.
$all = rounds::all($sociogram->id);
$ids = array_keys($all);
$p = array_search($round->id, $ids);
$prev = null;
$prevname = '';
if ($p) {
    $prevan = new analysis($sociogram, $groupid, $members, (int)$ids[$p - 1]);
    if ($prevan->has_answers()) {
        $prev = $prevan->domain('all');
        $prevname = format_string($all[$ids[$p - 1]]->name);
    }
}
$dall = $an->domain('all');
$signals = signals::compute($an, $dall, $prev, $prevname);
$info = ['activity' => $activity, 'group' => $groupname, 'round' => format_string($round->name), 'prevround' => $prevname];

if ($type === 'group') {
    $domain = optional_param('domain', 'all', PARAM_ALPHA);
    if (!in_array($domain, $an->available_domains()) || $domain === 'learn') {
        $domain = 'all';
    }
    $info['domain'] = get_string('domain_' . $domain, 'sociogram');
    $pdf = pdfexport::group($info, $an, $an->domain($domain), $members, $signals);
    $pdf->Output($safe(get_string('results', 'sociogram') . ' ' . $groupname) . '.pdf', 'I');
} else if ($type === 'student') {
    $uid = required_param('user', PARAM_INT);
    if (!isset($members[$uid])) {
        throw new moodle_exception('invaliduser');
    }
    $withnames = !optional_param('nonames', 0, PARAM_BOOL);
    $pdf = pdfexport::student($info, $an, $dall, $prev, $members, $uid, $signals[$uid] ?? [], $withnames);
    $pdf->Output($safe(fullname($members[$uid])) . '.pdf', 'I');
} else {
    throw new moodle_exception('invalidaction');
}
