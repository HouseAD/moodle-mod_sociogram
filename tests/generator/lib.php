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
 * Data generator for mod_sociogram.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_sociogram_generator extends testing_module_generator {
    /**
     * Create an instance with the default questions unless questions are given.
     *
     * @param array|stdClass|null $record
     * @param array|null $options
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (array)($record ?? []);
        if (!isset($record['questiontext'])) {
            $record['questiontext'] = [];
            $record['qtype'] = [];
            $record['questionid'] = [];
            foreach (\mod_sociogram\local\analysis::default_questions() as $q) {
                $record['questiontext'][] = $q['text'];
                $record['qtype'][] = $q['qtype'];
                $record['questionid'][] = 0;
            }
        }
        $record += ['maxchoices' => 3, 'weighted' => 0, 'timeopen' => 0, 'timeclose' => 0];
        return parent::create_instance($record, (array)$options);
    }
}
