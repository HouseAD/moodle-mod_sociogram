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

namespace mod_sociogram\local;

/**
 * Question templates: ready-made sets and sets saved by teachers for the whole site.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class templates {
    /** @var array ready-made sets: key => list of question types (the text is the language string tpl_key_n) */
    public const BUILTIN = [
        'standard' => ['workpos', 'workneg', 'socialpos', 'socialneg', 'learnfrom', 'canhelp'],
        'work' => ['workpos', 'workneg', 'learnfrom', 'canhelp'],
        'wellbeing' => ['socialpos', 'socialpos', 'otherpos', 'socialneg'],
        'bullying' => ['otherpos', 'otherpos', 'socialpos', 'otherneg'],
    ];

    /**
     * Whether negative questions are allowed on this site.
     *
     * @return bool
     */
    public static function negative_allowed(): bool {
        $v = get_config('mod_sociogram', 'allownegative');
        return $v === false || $v === null || (bool)$v;
    }

    /**
     * Question types that teachers can choose.
     *
     * @return string[]
     */
    public static function allowed_qtypes(): array {
        if (self::negative_allowed()) {
            return analysis::QTYPES;
        }
        return array_values(array_diff(analysis::QTYPES, analysis::NEGATIVE));
    }

    /**
     * Remove what is not allowed on this site.
     *
     * @param array $questions list of ['qtype' => ..., 'text' => ...]
     * @return array
     */
    protected static function filter(array $questions): array {
        $allowed = self::allowed_qtypes();
        return array_values(array_filter($questions, fn($q) => in_array($q['qtype'], $allowed) && trim($q['text']) !== ''));
    }

    /**
     * Choices for a select: ready-made sets first, then saved sets.
     *
     * @return string[] key => name
     */
    public static function options(): array {
        global $DB;
        $opts = [];
        foreach (array_keys(self::BUILTIN) as $k) {
            $opts['b:' . $k] = get_string('tpl_' . $k, 'sociogram');
        }
        foreach ($DB->get_records('sociogram_template', null, 'name ASC', 'id, name') as $t) {
            $opts['t:' . $t->id] = format_string($t->name);
        }
        return $opts;
    }

    /**
     * Questions of a set.
     *
     * @param string $key b:name or t:id
     * @return array list of ['qtype' => ..., 'text' => ...]
     */
    public static function get(string $key): array {
        global $DB;
        $questions = [];
        if (str_starts_with($key, 'b:') && isset(self::BUILTIN[substr($key, 2)])) {
            $name = substr($key, 2);
            foreach (self::BUILTIN[$name] as $i => $qtype) {
                $questions[] = ['qtype' => $qtype, 'text' => get_string('tpl_' . $name . '_' . ($i + 1), 'sociogram')];
            }
        } else if (str_starts_with($key, 't:') && ($t = $DB->get_record('sociogram_template', ['id' => (int)substr($key, 2)]))) {
            foreach ((array)json_decode($t->questions, true) as $q) {
                if (is_array($q) && in_array($q['qtype'] ?? '', analysis::QTYPES)) {
                    $questions[] = ['qtype' => $q['qtype'], 'text' => (string)($q['text'] ?? '')];
                }
            }
        }
        return self::filter($questions);
    }

    /**
     * Save a set for the whole site.
     *
     * @param string $name
     * @param array $questions list of ['qtype' => ..., 'text' => ...]
     * @return int id
     */
    public static function save(string $name, array $questions): int {
        global $DB, $USER;
        return $DB->insert_record('sociogram_template', (object)[
            'name' => \core_text::substr(trim($name), 0, 255),
            'questions' => json_encode(self::filter($questions)),
            'userid' => $USER->id,
            'timecreated' => time(),
        ]);
    }
}
