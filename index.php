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
 * List of all sociograms in a course.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

$id = required_param('id', PARAM_INT);
$course = $DB->get_record('course', ['id' => $id], '*', MUST_EXIST);
require_course_login($course);

$PAGE->set_url('/mod/sociogram/index.php', ['id' => $id]);
$PAGE->set_title(get_string('modulenameplural', 'sociogram'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_pagelayout('incourse');

\mod_sociogram\event\course_module_instance_list_viewed::create(
    ['context' => context_course::instance($course->id)]
)->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('modulenameplural', 'sociogram'));

$table = new html_table();
$table->head = [get_string('name')];
foreach (get_all_instances_in_course('sociogram', $course) as $s) {
    $link = html_writer::link(
        new moodle_url('/mod/sociogram/view.php', ['id' => $s->coursemodule]),
        format_string($s->name),
        $s->visible ? [] : ['class' => 'dimmed']
    );
    $table->data[] = [$link];
}
if (empty($table->data)) {
    echo $OUTPUT->notification(get_string('noinstances', 'sociogram'), 'info');
} else {
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
