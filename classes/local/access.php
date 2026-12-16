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
 * Opening and closing of the questionnaire, for the whole activity or per group.
 *
 * A group can have its own opening and closing time. When it has, these replace the times of the activity.
 * Opening or closing by hand sets the group's own time to now.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class access {
    /** @var string Open now. */
    public const OPEN = 'open';
    /** @var string Not open yet, an opening time is set. */
    public const NOTYET = 'notyet';
    /** @var string Closed. */
    public const CLOSED = 'closed';

    /**
     * Own times of all groups of an activity.
     *
     * @param int $sociogramid
     * @return \stdClass[] groupid => record
     */
    public static function get_group_records(int $sociogramid): array {
        global $DB;
        $result = [];
        foreach ($DB->get_records('sociogram_groupaccess', ['sociogramid' => $sociogramid]) as $r) {
            $result[(int)$r->groupid] = $r;
        }
        return $result;
    }

    /**
     * Opening and closing time that apply to a group.
     *
     * @param \stdClass $sociogram
     * @param int $groupid
     * @param \stdClass|null|false $record the group's own record when already loaded, false to load it
     * @return array [timeopen, timeclose, own] where own tells whether the group has its own times
     */
    public static function get_times(\stdClass $sociogram, int $groupid, $record = false): array {
        global $DB;
        if ($record === false) {
            $record = $DB->get_record('sociogram_groupaccess', ['sociogramid' => $sociogram->id, 'groupid' => max(0, $groupid)]);
        }
        if ($record) {
            return [(int)$record->timeopen, (int)$record->timeclose, true];
        }
        return [(int)$sociogram->timeopen, (int)$sociogram->timeclose, false];
    }

    /**
     * State for given times.
     *
     * @param int $timeopen
     * @param int $timeclose
     * @param int|null $now
     * @return string one of the constants
     */
    public static function state(int $timeopen, int $timeclose, ?int $now = null): string {
        $now = $now ?? time();
        if ($timeclose && $timeclose <= $now) {
            return self::CLOSED;
        }
        if ($timeopen && $timeopen > $now) {
            return self::NOTYET;
        }
        return self::OPEN;
    }

    /**
     * Whether the questionnaire is open for a group now.
     *
     * @param \stdClass $sociogram
     * @param int $groupid
     * @return bool
     */
    public static function is_open(\stdClass $sociogram, int $groupid): bool {
        [$open, $close] = self::get_times($sociogram, $groupid);
        return self::state($open, $close) === self::OPEN;
    }

    /**
     * Store own times for a group.
     *
     * @param \stdClass $sociogram
     * @param int $groupid
     * @param int $timeopen
     * @param int $timeclose
     */
    public static function set_times(\stdClass $sociogram, int $groupid, int $timeopen, int $timeclose): void {
        global $DB, $USER;
        $groupid = max(0, $groupid);
        $record = $DB->get_record('sociogram_groupaccess', ['sociogramid' => $sociogram->id, 'groupid' => $groupid]);
        $data = (object)[
            'sociogramid' => $sociogram->id,
            'groupid' => $groupid,
            'timeopen' => $timeopen,
            'timeclose' => $timeclose,
            'usermodified' => $USER->id,
            'timemodified' => time(),
        ];
        if ($record) {
            $data->id = $record->id;
            $DB->update_record('sociogram_groupaccess', $data);
        } else {
            $DB->insert_record('sociogram_groupaccess', $data);
        }
    }

    /**
     * Open now. A closing time in the future stays.
     *
     * @param \stdClass $sociogram
     * @param int $groupid
     */
    public static function open_now(\stdClass $sociogram, int $groupid): void {
        $now = time();
        [, $close] = self::get_times($sociogram, $groupid);
        self::set_times($sociogram, $groupid, $now, ($close > $now) ? $close : 0);
    }

    /**
     * Close now.
     *
     * @param \stdClass $sociogram
     * @param int $groupid
     */
    public static function close_now(\stdClass $sociogram, int $groupid): void {
        self::set_times($sociogram, $groupid, 0, time());
    }

    /**
     * Go back to the times of the activity.
     *
     * @param \stdClass $sociogram
     * @param int $groupid
     */
    public static function reset(\stdClass $sociogram, int $groupid): void {
        global $DB;
        $DB->delete_records('sociogram_groupaccess', ['sociogramid' => $sociogram->id, 'groupid' => max(0, $groupid)]);
    }

    /**
     * Badge with the state.
     *
     * @param string $state
     * @return string HTML
     */
    public static function state_badge(string $state): string {
        $class = [self::OPEN => 'bg-success', self::NOTYET => 'bg-info text-dark', self::CLOSED => 'bg-secondary'][$state];
        return \html_writer::span(get_string('state_' . $state, 'sociogram'), 'badge ' . $class);
    }

    /**
     * One line that explains the state and the times, such as "Open until 20 December, 10:00".
     *
     * @param int $timeopen
     * @param int $timeclose
     * @return string plain text
     */
    public static function describe(int $timeopen, int $timeclose): string {
        $state = self::state($timeopen, $timeclose);
        $fmt = get_string('strftimedatetime', 'langconfig');
        if ($state === self::NOTYET) {
            $text = get_string('opensat', 'sociogram', userdate($timeopen, $fmt));
            if ($timeclose) {
                $text .= ', ' . get_string('closesat', 'sociogram', userdate($timeclose, $fmt));
            }
            return $text;
        }
        if ($state === self::CLOSED) {
            return get_string('closedsince', 'sociogram', userdate($timeclose, $fmt));
        }
        if ($timeclose) {
            return get_string('openuntil', 'sociogram', userdate($timeclose, $fmt));
        }
        return get_string('opennoend', 'sociogram');
    }

    /**
     * Groups a teacher can manage, with names. In an activity without groups this is one entry with id 0.
     *
     * @param \cm_info|\stdClass $cm
     * @return string[] groupid => name
     */
    public static function manageable_groups($cm): array {
        if (groups_get_activity_groupmode($cm) == NOGROUPS) {
            return [0 => get_string('allparticipants')];
        }
        $groups = [];
        foreach (groups_get_activity_allowed_groups($cm) as $g) {
            $groups[(int)$g->id] = format_string($g->name);
        }
        return $groups;
    }
}
