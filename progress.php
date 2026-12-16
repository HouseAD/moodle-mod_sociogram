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
 * Up-to-date list of who has finished, for the teacher's page to refresh itself.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('AJAX_SCRIPT', true);

require(__DIR__ . '/../../config.php');

use mod_sociogram\local\access;
use mod_sociogram\local\progress;

$id = required_param('id', PARAM_INT);
$groupid = required_param('group', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($id, 'sociogram');
$sociogram = $DB->get_record('sociogram', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm, false, true);
$context = context_module::instance($cm->id);
if (
    !has_any_capability(
        ['mod/sociogram:viewresults', 'mod/sociogram:manageseating', 'mod/sociogram:manageaccess'],
        $context
    )
) {
    throw new required_capability_exception($context, 'mod/sociogram:viewresults', 'nopermissions', '');
}
$allowed = groups_get_activity_groupmode($cm) == NOGROUPS ? [0 => true] : access::manageable_groups($cm);
if (!array_key_exists(max(0, $groupid), $allowed)) {
    throw new moodle_exception('invalidgroupid');
}
$PAGE->set_context($context);

echo json_encode(['html' => progress::render($context, $sociogram, max(0, $groupid))]);
