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

use html_writer;

/**
 * Who has finished the questionnaire, for the teacher.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class progress {
    /**
     * Submission time per user of one group.
     *
     * @param int $sociogramid
     * @param int $groupid
     * @return int[] userid => time of the last save
     */
    public static function submitted(int $sociogramid, int $groupid): array {
        global $DB;
        $roundid = rounds::current_id($DB->get_record('sociogram', ['id' => $sociogramid], '*', MUST_EXIST));
        return array_map('intval', $DB->get_records_menu(
            'sociogram_submission',
            ['sociogramid' => $sociogramid, 'roundid' => $roundid, 'groupid' => max(0, $groupid)],
            '',
            'userid, timemodified'
        ));
    }

    /**
     * Count of finished students per group.
     *
     * @param \context_module $context
     * @param int $sociogramid
     * @param int[] $groupids
     * @return array groupid => [done, total]
     */
    public static function counts(\context_module $context, int $sociogramid, array $groupids): array {
        $result = [];
        foreach ($groupids as $gid) {
            $members = analysis::get_members($context, $gid);
            $done = array_intersect_key(self::submitted($sociogramid, $gid), $members);
            $result[$gid] = [count($done), count($members)];
        }
        return $result;
    }

    /**
     * Progress bar.
     *
     * @param int $done
     * @param int $total
     * @return string HTML
     */
    public static function bar(int $done, int $total): string {
        $pct = $total ? (int)round(100 * $done / $total) : 0;
        return html_writer::div(html_writer::div(
            '',
            'progress-bar bg-success',
            ['style' => "width: {$pct}%", 'role' => 'progressbar', 'aria-valuenow' => $pct,
            'aria-valuemin' => 0,
            'aria-valuemax' => 100]
        ), 'progress sociogram-progressbar');
    }

    /**
     * The list of the group: who is finished and who is not.
     *
     * @param \context_module $context
     * @param \stdClass $sociogram
     * @param int $groupid
     * @return string HTML
     */
    public static function render(\context_module $context, \stdClass $sociogram, int $groupid): string {
        global $OUTPUT;
        $members = analysis::get_members($context, $groupid);
        $times = self::submitted($sociogram->id, $groupid);
        $done = [];
        $todo = [];
        foreach ($members as $m) {
            if (isset($times[$m->id])) {
                $done[] = $m;
            } else {
                $todo[] = $m;
            }
        }
        $out = html_writer::tag('p', get_string(
            'progresscount',
            'sociogram',
            ['done' => count($done), 'total' => count($members)]
        ), ['class' => 'mb-1']);
        $out .= html_writer::div(self::bar(count($done), count($members)), 'mb-3');
        if (!$members) {
            return $out;
        }

        $fmt = get_string('strftimetime', 'langconfig');
        $today = usergetmidnight(time());
        $item = function (\stdClass $user, string $extra) use ($OUTPUT): string {
            $pic = $OUTPUT->user_picture($user, ['size' => 35, 'link' => false, 'alttext' => false,
                'class' => 'userpicture me-2']);
            return html_writer::tag(
                'li',
                $pic . html_writer::span(s(fullname($user)), 'flex-grow-1') . $extra,
                ['class' => 'list-group-item d-flex align-items-center py-1']
            );
        };

        $todohtml = '';
        foreach ($todo as $m) {
            $todohtml .= $item($m, html_writer::span(get_string('statusnotdone', 'sociogram'), 'badge bg-warning text-dark'));
        }
        if (!$todo) {
            $todohtml = html_writer::tag(
                'li',
                get_string('everyonedone', 'sociogram'),
                ['class' => 'list-group-item text-success']
            );
        }
        usort($done, fn($a, $b) => $times[$b->id] <=> $times[$a->id]);
        $donehtml = '';
        foreach ($done as $m) {
            $t = $times[$m->id];
            $when = userdate($t, $t >= $today ? $fmt : get_string('strftimedatetimeshort', 'langconfig'));
            $donehtml .= $item($m, html_writer::span(get_string('statusdone', 'sociogram'), 'badge bg-success me-2') .
                html_writer::span($when, 'small text-muted text-nowrap'));
        }
        if (!$done) {
            $donehtml = html_writer::tag(
                'li',
                get_string('nobodydone', 'sociogram'),
                ['class' => 'list-group-item text-muted']
            );
        }

        $col = function (string $title, int $count, string $items, string $class): string {
            $head = html_writer::div(html_writer::tag('strong', $title) . ' ' .
                html_writer::span($count, 'badge rounded-pill bg-light text-dark border'), 'card-header');
            return html_writer::div(html_writer::div($head . html_writer::tag(
                'ul',
                $items,
                ['class' => 'list-group list-group-flush']
            ), 'card h-100 ' . $class), 'col-md-6 mb-3');
        };
        $out .= html_writer::div(
            $col(get_string('notdonelist', 'sociogram'), count($todo), $todohtml, 'sociogram-todo') .
            $col(get_string('donelist', 'sociogram'), count($done), $donehtml, 'sociogram-done'),
            'row sociogram-progresslist'
        );
        return $out;
    }
}
