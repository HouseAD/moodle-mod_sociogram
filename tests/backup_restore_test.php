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

/**
 * Tests that an activity survives backup and restore.
 *
 * @package    mod_sociogram
 * @category   test
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversNothing]
final class backup_restore_test extends \advanced_testcase {
    /**
     * Back up one activity and restore it into a course.
     *
     * @param int $cmid
     * @param int $courseid target course
     * @param bool $users include user data
     * @return \stdClass the restored sociogram record
     */
    protected function backup_and_restore(int $cmid, int $courseid, bool $users): \stdClass {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->keeptempdirectoriesonbackup = true;
        $before = $DB->get_fieldset_select('sociogram', 'id', 'course = ?', [$courseid]);

        $bc = new \backup_controller(
            \backup::TYPE_1ACTIVITY,
            $cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value($users);
        $bc->execute_plan();
        $backupid = $bc->get_backupid();
        $bc->destroy();

        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_EXISTING_ADDING
        );
        if ($rc->get_plan()->setting_exists('users')) {
            $rc->get_plan()->get_setting('users')->set_value($users);
        }
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $after = $DB->get_fieldset_select('sociogram', 'id', 'course = ?', [$courseid]);
        $new = array_values(array_diff($after, $before));
        $this->assertCount(1, $new);
        return $DB->get_record('sociogram', ['id' => $new[0]], '*', MUST_EXIST);
    }

    /**
     * Without user data: questions, rooms and layouts are kept, answers are not.
     */
    public function test_backup_restore_without_users(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        $sociogram = $gen->create_module('sociogram', ['course' => $course->id, 'maxchoices' => 2]);
        $roomid = $DB->insert_record('sociogram_room', (object)['sociogramid' => $sociogram->id, 'name' => 'Room 12',
            'timecreated' => time(), 'timemodified' => time()]);
        $DB->insert_record('sociogram_layout', (object)['sociogramid' => $sociogram->id, 'roomid' => $roomid,
            'name' => 'Pairs', 'data' => '{"rows":5,"cols":8,"seats":["0-0"],"board":"left"}', 'usermodified' => 2,
            'timecreated' => time(), 'timemodified' => time()]);

        $new = $this->backup_and_restore($sociogram->cmid, $course->id, false);
        $this->assertEquals(2, $new->maxchoices);
        $sql = 'sociogramid = ? ORDER BY sortorder';
        $this->assertEquals(
            $DB->get_fieldset_select('sociogram_question', 'questiontext', $sql, [$sociogram->id]),
            $DB->get_fieldset_select('sociogram_question', 'questiontext', $sql, [$new->id])
        );
        $this->assertEquals('Room 12', $DB->get_field('sociogram_room', 'name', ['sociogramid' => $new->id]));
        $layout = $DB->get_record('sociogram_layout', ['sociogramid' => $new->id], '*', MUST_EXIST);
        $this->assertEquals('Pairs', $layout->name);
        $this->assertEquals('left', json_decode($layout->data)->board);
        $this->assertEquals(0, $DB->count_records('sociogram_submission', ['sociogramid' => $new->id]));
    }

    /**
     * With user data: answers, measurements and seating plans come along.
     */
    public function test_backup_restore_with_users(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => SEPARATEGROUPS]);
        $group = $gen->create_group(['courseid' => $course->id]);
        $a = $gen->create_and_enrol($course, 'student');
        $b = $gen->create_and_enrol($course, 'student');
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $a->id]);
        $gen->create_group_member(['groupid' => $group->id, 'userid' => $b->id]);
        $sociogram = $gen->create_module('sociogram', ['course' => $course->id]);
        $qid = (int)$DB->get_field('sociogram_question', 'id', ['sociogramid' => $sociogram->id, 'qtype' => 'workpos']);
        $roundid = \mod_sociogram\local\rounds::current_id($sociogram);
        \mod_sociogram\local\helper::save_answers($sociogram->id, $group->id, $a->id, [$qid => [$b->id]], $roundid);
        $roomid = $DB->insert_record('sociogram_room', (object)['sociogramid' => $sociogram->id, 'name' => 'Room',
            'timecreated' => time(), 'timemodified' => time()]);
        $layoutid = $DB->insert_record('sociogram_layout', (object)['sociogramid' => $sociogram->id, 'roomid' => $roomid,
            'name' => 'Pairs', 'data' => '{"rows":1,"cols":2,"seats":["0,0","0,1"]}', 'usermodified' => 2,
            'timecreated' => time(), 'timemodified' => time()]);
        $DB->insert_record('sociogram_seating', (object)['sociogramid' => $sociogram->id, 'groupid' => $group->id,
            'layoutid' => $layoutid, 'name' => '', 'data' => json_encode(['assign' => ['0,0' => $a->id, '0,1' => $b->id],
            'locked' => []]), 'usermodified' => 2, 'timecreated' => time(), 'timemodified' => time()]);

        $new = $this->backup_and_restore($sociogram->cmid, $course->id, true);
        $this->assertEquals(1, $DB->count_records('sociogram_round', ['sociogramid' => $new->id]));
        $choice = $DB->get_record('sociogram_choice', ['sociogramid' => $new->id], '*', MUST_EXIST);
        $this->assertEquals($a->id, $choice->userid);
        $this->assertEquals($b->id, $choice->chosenid);
        $this->assertNotEquals($qid, $choice->questionid);
        $seating = $DB->get_record('sociogram_seating', ['sociogramid' => $new->id], '*', MUST_EXIST);
        $this->assertEquals($a->id, json_decode($seating->data, true)['assign']['0,0']);
    }
}
