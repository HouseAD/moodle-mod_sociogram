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

require_once($CFG->dirroot . '/mod/sociogram/backup/moodle2/backup_sociogram_stepslib.php');

/**
 * Backup task for mod_sociogram.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_sociogram_activity_task extends backup_activity_task {
    /**
     * No particular settings.
     */
    protected function define_my_settings() {
    }

    /**
     * One structure step.
     */
    protected function define_my_steps() {
        $this->add_step(new backup_sociogram_activity_structure_step('sociogram_structure', 'sociogram.xml'));
    }

    /**
     * Encode links to the activity so they can be restored elsewhere.
     *
     * @param string $content
     * @return string
     */
    public static function encode_content_links($content) {
        global $CFG;
        $base = preg_quote($CFG->wwwroot, '/');
        $content = preg_replace('/(' . $base . '\/mod\/sociogram\/index.php\?id\=)([0-9]+)/', '$@SOCIOGRAMINDEX*$2@$', $content);
        $content = preg_replace('/(' . $base . '\/mod\/sociogram\/view.php\?id\=)([0-9]+)/', '$@SOCIOGRAMVIEWBYID*$2@$', $content);
        return $content;
    }
}
