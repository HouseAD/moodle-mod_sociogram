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

use core_completion\cm_completion_details;
use mod_sociogram\completion\custom_completion;
use mod_sociogram\local\helper;
use mod_sociogram\local\rounds;

/**
 * Tests for the custom completion rule.
 *
 * @package    mod_sociogram
 * @category   test
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_sociogram\completion\custom_completion::class)]
final class completion_test extends \advanced_testcase {
    /**
     * The rule is complete after answering, and incomplete again after a new measurement.
     */
    public function test_completionsubmit(): void {
        global $DB;
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['enablecompletion' => 1, 'groupmode' => SEPARATEGROUPS]);
        $group = $gen->create_group(['courseid' => $course->id]);
        $a = $gen->create_and_enrol($course, 'student');
        $b = $gen->create_and_enrol($course, 'student');
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $a->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $b->id]);
        $sociogram = $gen->create_module('sociogram', ['course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionsubmit' => 1]);
        $cm = \cm_info::create(get_coursemodule_from_instance('sociogram', $sociogram->id));

        $completion = new custom_completion($cm, (int)$a->id);
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_state('completionsubmit'));

        $qid = (int)$DB->get_field('sociogram_question', 'id', ['sociogramid' => $sociogram->id, 'qtype' => 'workpos']);
        helper::save_answers($sociogram->id, $group->id, $a->id, [$qid => [$b->id]], rounds::current_id($sociogram));
        $this->assertEquals(COMPLETION_COMPLETE, $completion->get_state('completionsubmit'));

        rounds::start($sociogram, 'Second');
        $this->assertEquals(COMPLETION_INCOMPLETE, $completion->get_state('completionsubmit'));
    }

    /**
     * Rule definitions.
     */
    public function test_rules(): void {
        $this->assertEquals(['completionsubmit'], custom_completion::get_defined_custom_rules());
    }
}
