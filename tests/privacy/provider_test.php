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

namespace mod_sociogram\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use mod_sociogram\local\helper;
use mod_sociogram\local\rounds;

/**
 * Privacy provider tests.
 *
 * @package    mod_sociogram
 * @category   test
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_sociogram\privacy\provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass */
    protected $sociogram;
    /** @var \context_module */
    protected $context;
    /** @var \stdClass[] */
    protected $students = [];

    /**
     * Two students who chose each other.
     */
    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS]);
        $group = $gen->create_group(['courseid' => $course->id]);
        $this->sociogram = $gen->create_module('sociogram', ['course' => $course->id]);
        $this->context = \context_module::instance($this->sociogram->cmid);
        $qid = (int)$DB->get_field('sociogram_question', 'id', ['sociogramid' => $this->sociogram->id, 'qtype' => 'workpos']);
        $roundid = rounds::current_id($this->sociogram);
        foreach ([1, 2] as $i) {
            $this->students[$i] = $gen->create_and_enrol($course, 'student');
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $this->students[$i]->id]);
        }
        helper::save_answers(
            $this->sociogram->id,
            $group->id,
            $this->students[1]->id,
            [$qid => [$this->students[2]->id]],
            $roundid
        );
        helper::save_answers(
            $this->sociogram->id,
            $group->id,
            $this->students[2]->id,
            [$qid => [$this->students[1]->id]],
            $roundid
        );
    }

    /**
     * Contexts and users are found.
     */
    public function test_contexts_and_users(): void {
        $contextlist = provider::get_contexts_for_userid($this->students[1]->id);
        $this->assertContains((int)$this->context->id, array_map('intval', $contextlist->get_contextids()));
        $userlist = new userlist($this->context, 'mod_sociogram');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->students[1]->id, $this->students[2]->id], $userlist->get_userids());
    }

    /**
     * Own answers are exported.
     */
    public function test_export(): void {
        $this->export_context_data_for_user($this->students[1]->id, $this->context, 'mod_sociogram');
        $this->assertTrue(writer::with_context($this->context)->has_any_data());
    }

    /**
     * Deleting one user removes their answers and the answers about them.
     */
    public function test_delete_for_user(): void {
        global $DB;
        $contextlist = new approved_contextlist($this->students[1], 'mod_sociogram', [$this->context->id]);
        provider::delete_data_for_user($contextlist);
        $this->assertEquals(0, $DB->count_records('sociogram_submission', ['userid' => $this->students[1]->id]));
        $this->assertEquals(0, $DB->count_records('sociogram_choice', ['userid' => $this->students[1]->id]));
        $this->assertEquals(1, $DB->count_records('sociogram_submission', ['userid' => $this->students[2]->id]));
    }

    /**
     * Deleting a list of users, and everybody in the context.
     */
    public function test_delete_for_users_and_context(): void {
        global $DB;
        $userlist = new approved_userlist($this->context, 'mod_sociogram', [$this->students[2]->id]);
        provider::delete_data_for_users($userlist);
        $this->assertEquals(0, $DB->count_records('sociogram_submission', ['userid' => $this->students[2]->id]));
        provider::delete_data_for_all_users_in_context($this->context);
        $this->assertEquals(0, $DB->count_records('sociogram_choice', ['sociogramid' => $this->sociogram->id]));
    }
}
