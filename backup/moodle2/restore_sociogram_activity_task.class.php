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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/mod/sociogram/backup/moodle2/restore_sociogram_stepslib.php');

/**
 * Restore task for mod_sociogram.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_sociogram_activity_task extends restore_activity_task {
    /**
     * No particular settings.
     */
    protected function define_my_settings() {
    }

    /**
     * One structure step.
     */
    protected function define_my_steps() {
        $this->add_step(new restore_sociogram_activity_structure_step('sociogram_structure', 'sociogram.xml'));
    }

    /**
     * Contents with links to decode.
     *
     * @return array
     */
    public static function define_decode_contents() {
        return [new restore_decode_content('sociogram', ['intro'], 'sociogram')];
    }

    /**
     * Link decoding rules.
     *
     * @return array
     */
    public static function define_decode_rules() {
        return [
            new restore_decode_rule('SOCIOGRAMVIEWBYID', '/mod/sociogram/view.php?id=$1', 'course_module'),
            new restore_decode_rule('SOCIOGRAMINDEX', '/mod/sociogram/index.php?id=$1', 'course'),
        ];
    }

    /**
     * Log rules for the activity.
     *
     * @return array
     */
    public static function define_restore_log_rules() {
        return [
            new restore_log_rule('sociogram', 'add', 'view.php?id={course_module}', '{sociogram}'),
            new restore_log_rule('sociogram', 'update', 'view.php?id={course_module}', '{sociogram}'),
            new restore_log_rule('sociogram', 'view', 'view.php?id={course_module}', '{sociogram}'),
        ];
    }

    /**
     * Log rules for the course.
     *
     * @return array
     */
    public static function define_restore_log_rules_for_course() {
        return [new restore_log_rule('sociogram', 'view all', 'index.php?id={course}', null)];
    }
}
