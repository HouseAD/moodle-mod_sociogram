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
 * Site settings for mod_sociogram: privacy choices for the whole school.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_heading(
        'mod_sociogram/privacyheading',
        get_string('settings_privacy', 'sociogram'),
        get_string('settings_privacy_desc', 'sociogram')
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_sociogram/allownegative',
        get_string('allownegative', 'sociogram'),
        get_string('allownegative_desc', 'sociogram'),
        1
    ));

    $settings->add(new admin_setting_configcheckbox(
        'mod_sociogram/cleanupenabled',
        get_string('cleanupenabled', 'sociogram'),
        get_string('cleanupenabled_desc', 'sociogram'),
        0
    ));
    $days = array_combine(range(1, 31), range(1, 31));
    $settings->add(new admin_setting_configselect(
        'mod_sociogram/cleanupday',
        get_string('cleanupday', 'sociogram'),
        '',
        31,
        $days
    ));
    $months = [];
    for ($m = 1; $m <= 12; $m++) {
        $months[$m] = userdate(gmmktime(12, 0, 0, $m, 15, 2026), '%B', 99);
    }
    $settings->add(new admin_setting_configselect(
        'mod_sociogram/cleanupmonth',
        get_string('cleanupmonth', 'sociogram'),
        get_string('cleanupmonth_desc', 'sociogram'),
        7,
        $months
    ));
}
