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
 * Signal list for the mentor: students who may need attention, with a short explanation.
 *
 * A signal is a reason to talk with the student, not a judgement.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class signals {
    /** @var string Needs attention soon. */
    public const HIGH = 'high';
    /** @var string Worth keeping an eye on. */
    public const MEDIUM = 'medium';
    /** @var string For information. */
    public const INFO = 'info';

    /**
     * Signals per student.
     *
     * @param analysis $an
     * @param \stdClass $d result of $an->domain('all')
     * @param \stdClass|null $prev result of domain('all') of an earlier measurement, to see who goes down
     * @param string $prevname name of that measurement
     * @return array userid => list of ['level' => ..., 'text' => ...], only students with signals, most serious first
     */
    public static function compute(analysis $an, \stdClass $d, ?\stdClass $prev = null, string $prevname = ''): array {
        $submitted = array_flip($an->get_submitted());
        $n = count($d->stats);
        $avgneg = $n ? array_sum(array_map(fn($s) => $s->negcount, $d->stats)) / $n : 0;
        $result = [];
        foreach ($d->stats as $uid => $s) {
            $list = [];
            $add = function (string $level, string $key, $a = null) use (&$list) {
                $list[] = ['level' => $level, 'key' => $key, 'text' => get_string('signal_' . $key, 'sociogram', $a)];
            };
            if ($s->poscount == 0) {
                $add(self::HIGH, 'nopositive');
            } else if ($s->poscount == 1) {
                $add(self::MEDIUM, 'fewpositive', $s->poscount);
            }
            if ($d->hasnegative && $s->negcount >= 2 && ($d->z[$uid]['ll'] ?? 0) >= 1) {
                $add(self::HIGH, 'manynegative', ['n' => $s->negcount, 'avg' => format_float($avgneg, 1)]);
            }
            $status = $d->status[$uid] ?? 'average';
            if ($status === 'rejected') {
                $add(self::HIGH, 'rejected');
            } else if ($status === 'neglected' && $s->poscount > 0) {
                $add(self::MEDIUM, 'neglected');
            } else if ($status === 'controversial') {
                $add(self::MEDIUM, 'controversial');
            }
            if ($s->poscount > 0 && $s->mutualpos == 0) {
                $add(self::MEDIUM, 'nomutual');
            }
            if ($s->posgiven >= 2 && $s->unreciprocated == $s->posgiven) {
                $add(self::MEDIUM, 'onesided');
            }
            if ($prev && isset($prev->stats[$uid])) {
                $p = $prev->stats[$uid];
                if ($p->poscount - $s->poscount >= 2) {
                    $add(self::MEDIUM, 'lesspositive', ['round' => $prevname, 'from' => $p->poscount, 'to' => $s->poscount]);
                }
                if ($d->hasnegative && $s->negcount - $p->negcount >= 2) {
                    $add(self::MEDIUM, 'morenegative', ['round' => $prevname, 'from' => $p->negcount, 'to' => $s->negcount]);
                }
            }
            if ($list && !isset($submitted[$uid])) {
                $add(self::INFO, 'notanswered');
            }
            if ($list) {
                $result[$uid] = $list;
            }
        }
        // Most serious first: number of high signals, then all signals.
        $weight = fn($list) => 10 * count(array_filter($list, fn($x) => $x['level'] === self::HIGH)) + count($list);
        uksort($result, fn($a, $b) => $weight($result[$b]) <=> $weight($result[$a]));
        return $result;
    }

    /**
     * Badge class for a level.
     *
     * @param string $level
     * @return string
     */
    public static function badge_class(string $level): string {
        return [self::HIGH => 'bg-danger', self::MEDIUM => 'bg-warning text-dark', self::INFO => 'bg-secondary'][$level];
    }
}
