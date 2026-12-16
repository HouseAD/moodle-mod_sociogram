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

namespace mod_sociogram;

use mod_sociogram\local\analysis;
use mod_sociogram\local\helper;
use mod_sociogram\local\rounds;

/**
 * Tests for the analysis of answers.
 *
 * @package    mod_sociogram
 * @category   test
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_sociogram\local\analysis::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_sociogram\local\helper::class)]
final class analysis_test extends \advanced_testcase {
    /**
     * Course with one group of six students and a sociogram with the default questions.
     *
     * @return array [sociogram, cm, group, students]
     */
    protected function setup_group(): array {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS]);
        $group = $gen->create_group(['courseid' => $course->id]);
        $students = [];
        for ($i = 1; $i <= 6; $i++) {
            $u = $gen->create_user(['firstname' => 'Student' . $i]);
            $gen->enrol_user($u->id, $course->id, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $u->id]);
            $students[$i] = $u;
        }
        $sociogram = $gen->create_module('sociogram', ['course' => $course->id]);
        $cm = get_coursemodule_from_instance('sociogram', $sociogram->id);
        return [$sociogram, $cm, $group, $students];
    }

    /**
     * Question id of a type.
     *
     * @param \stdClass $sociogram
     * @param string $qtype
     * @return int
     */
    protected function qid(\stdClass $sociogram, string $qtype): int {
        global $DB;
        return (int)$DB->get_field('sociogram_question', 'id', ['sociogramid' => $sociogram->id, 'qtype' => $qtype]);
    }

    /**
     * Everybody chooses student 1 positively and student 6 negatively.
     */
    public function test_status_popular_and_rejected(): void {
        $this->resetAfterTest();
        [$sociogram, $cm, $group, $s] = $this->setup_group();
        $roundid = rounds::current_id($sociogram);
        $pos = $this->qid($sociogram, 'workpos');
        $neg = $this->qid($sociogram, 'workneg');
        foreach ($s as $i => $u) {
            $answers = [
                $pos => [$i === 1 ? $s[2]->id : $s[1]->id],
                $neg => [$i === 6 ? $s[5]->id : $s[6]->id],
            ];
            helper::save_answers($sociogram->id, $group->id, $u->id, $answers, $roundid);
        }

        $members = analysis::get_members(\context_module::instance($cm->id), $group->id);
        $this->assertCount(6, $members);
        $an = new analysis($sociogram, $group->id, $members);
        $this->assertCount(6, $an->get_submitted());
        $d = $an->domain('work');
        $this->assertEquals(5, $d->stats[$s[1]->id]->poscount);
        $this->assertEquals(5, $d->stats[$s[6]->id]->negcount);
        $this->assertEquals('popular', $d->status[$s[1]->id]);
        $this->assertEquals('rejected', $d->status[$s[6]->id]);
        $this->assertEquals([[$s[1]->id, $s[2]->id]], $d->mutualpos);
    }

    /**
     * Saving again replaces the answers, and answers stay in their own measurement.
     */
    public function test_save_and_load_answers_per_round(): void {
        $this->resetAfterTest();
        [$sociogram, $cm, $group, $s] = $this->setup_group();
        $first = rounds::current_id($sociogram);
        $pos = $this->qid($sociogram, 'workpos');
        helper::save_answers($sociogram->id, $group->id, $s[1]->id, [$pos => [$s[2]->id, $s[3]->id]], $first);
        helper::save_answers($sociogram->id, $group->id, $s[1]->id, [$pos => [$s[4]->id]], $first);
        $loaded = helper::load_answers($sociogram->id, $group->id, $s[1]->id, $first);
        $this->assertEquals([$s[4]->id], array_values($loaded[$pos]));

        $second = rounds::start($sociogram, 'February');
        $this->assertEmpty(array_filter(helper::load_answers($sociogram->id, $group->id, $s[1]->id, $second)));
        $this->assertNotEmpty(array_filter(helper::load_answers($sociogram->id, $group->id, $s[1]->id, $first)));
    }

    /**
     * Nobody answered yet: every status is unknown.
     */
    public function test_no_answers(): void {
        $this->resetAfterTest();
        [$sociogram, $cm, $group] = $this->setup_group();
        $members = analysis::get_members(\context_module::instance($cm->id), $group->id);
        $an = new analysis($sociogram, $group->id, $members);
        $this->assertFalse($an->has_answers());
        $this->assertEquals(['unknown'], array_values(array_unique($an->domain('all')->status)));
    }

    /**
     * Z-scores of a constant series are zero.
     */
    public function test_zscores(): void {
        $this->assertEquals([0, 0, 0], array_values(analysis::zscores([2, 2, 2])));
        $z = analysis::zscores([1, 2, 3]);
        $this->assertEqualsWithDelta(0, array_sum($z), 0.0001);
        $this->assertGreaterThan(0, $z[2]);
    }
}
