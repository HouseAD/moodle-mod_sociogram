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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for mod_sociogram.
 *
 * Choices are personal data of the user who made them. Being chosen by somebody else is the chooser's data,
 * so it is not exported for the chosen user, but it is removed when the chosen user's data is deleted.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\user_preference_provider {
    /** @var string[] Display preferences of the seating plan editor. */
    public const PREFERENCES = ['mod_sociogram_photos', 'mod_sociogram_photosize', 'mod_sociogram_namestyle',
        'mod_sociogram_printphotos'];

    /**
     * Export the display preferences of a user.
     *
     * @param int $userid
     */
    public static function export_user_preferences(int $userid) {
        foreach (self::PREFERENCES as $name) {
            $value = get_user_preferences($name, null, $userid);
            if ($value !== null) {
                writer::export_user_preference(
                    'mod_sociogram',
                    $name,
                    $value,
                    get_string('privacy:metadata:preference:display', 'sociogram')
                );
            }
        }
    }

    /**
     * Describe stored data.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('sociogram_choice', [
            'userid' => 'privacy:metadata:sociogram_choice:userid',
            'chosenid' => 'privacy:metadata:sociogram_choice:chosenid',
            'questionid' => 'privacy:metadata:sociogram_choice:questionid',
            'choicerank' => 'privacy:metadata:sociogram_choice:rank',
            'timecreated' => 'privacy:metadata:sociogram_choice:timecreated',
        ], 'privacy:metadata:sociogram_choice');
        $collection->add_database_table('sociogram_submission', [
            'userid' => 'privacy:metadata:sociogram_submission:userid',
            'timemodified' => 'privacy:metadata:sociogram_submission:timemodified',
        ], 'privacy:metadata:sociogram_submission');
        $collection->add_database_table('sociogram_seating', [
            'data' => 'privacy:metadata:sociogram_seating:data',
            'usermodified' => 'privacy:metadata:sociogram_seating:usermodified',
        ], 'privacy:metadata:sociogram_seating');
        foreach (self::PREFERENCES as $name) {
            $collection->add_user_preference($name, 'privacy:metadata:preference:display');
        }
        $collection->add_database_table('sociogram_layout', [
            'usermodified' => 'privacy:metadata:sociogram_layout:usermodified',
        ], 'privacy:metadata:sociogram_layout');
        $collection->add_database_table('sociogram_grouprules', [
            'data' => 'privacy:metadata:sociogram_grouprules:data',
            'usermodified' => 'privacy:metadata:sociogram_grouprules:usermodified',
        ], 'privacy:metadata:sociogram_grouprules');
        $collection->add_database_table('sociogram_groupaccess', [
            'timeopen' => 'privacy:metadata:sociogram_groupaccess:timeopen',
            'timeclose' => 'privacy:metadata:sociogram_groupaccess:timeclose',
            'usermodified' => 'privacy:metadata:sociogram_groupaccess:usermodified',
        ], 'privacy:metadata:sociogram_groupaccess');
        $collection->add_database_table('sociogram_round', [
            'name' => 'privacy:metadata:sociogram_round:name',
            'usermodified' => 'privacy:metadata:sociogram_round:usermodified',
        ], 'privacy:metadata:sociogram_round');
        $collection->add_database_table('sociogram_template', [
            'name' => 'privacy:metadata:sociogram_template:name',
            'userid' => 'privacy:metadata:sociogram_template:userid',
        ], 'privacy:metadata:sociogram_template');
        return $collection;
    }

    /**
     * Contexts with data of a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $base = "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :ctxlevel
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'sociogram'
                   JOIN {sociogram} s ON s.id = cm.instance";
        $params = ['ctxlevel' => CONTEXT_MODULE, 'userid' => $userid];
        $contextlist->add_from_sql($base . " JOIN {sociogram_submission} sub ON sub.sociogramid = s.id
             WHERE sub.userid = :userid", $params);
        $contextlist->add_from_sql($base . " JOIN {sociogram_choice} ch ON ch.sociogramid = s.id
             WHERE ch.userid = :userid", $params);
        $contextlist->add_from_sql($base . " JOIN {sociogram_seating} se ON se.sociogramid = s.id
             WHERE se.usermodified = :userid", $params);
        $contextlist->add_from_sql($base . " JOIN {sociogram_layout} la ON la.sociogramid = s.id
             WHERE la.usermodified = :userid", $params);
        $contextlist->add_from_sql($base . " JOIN {sociogram_grouprules} gr ON gr.sociogramid = s.id
             WHERE gr.usermodified = :userid", $params);
        $contextlist->add_from_sql($base . " JOIN {sociogram_groupaccess} ga ON ga.sociogramid = s.id
             WHERE ga.usermodified = :userid", $params);
        $contextlist->add_from_sql($base . " JOIN {sociogram_round} ro ON ro.sociogramid = s.id
             WHERE ro.usermodified = :userid", $params);
        // Question sets belong to the whole site.
        $contextlist->add_from_sql(
            "SELECT ctx.id FROM {context} ctx
             WHERE ctx.contextlevel = :sysctx AND EXISTS (SELECT 1 FROM {sociogram_template} t WHERE t.userid = :userid)",
            ['sysctx' => CONTEXT_SYSTEM, 'userid' => $userid]
        );
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if ($context instanceof \context_system) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {sociogram_template}", []);
            return;
        }
        if (!$context instanceof \context_module) {
            return;
        }
        $params = ['cmid' => $context->instanceid, 'modname' => 'sociogram'];
        $join = "JOIN {course_modules} cm ON cm.instance = t.sociogramid
                 JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', "SELECT t.userid FROM {sociogram_submission} t $join", $params);
        $userlist->add_from_sql('userid', "SELECT t.userid FROM {sociogram_choice} t $join", $params);
        $userlist->add_from_sql('chosenid', "SELECT t.chosenid FROM {sociogram_choice} t $join", $params);
        $userlist->add_from_sql('usermodified', "SELECT t.usermodified FROM {sociogram_seating} t $join", $params);
        $userlist->add_from_sql('usermodified', "SELECT t.usermodified FROM {sociogram_layout} t $join", $params);
        $userlist->add_from_sql('usermodified', "SELECT t.usermodified FROM {sociogram_grouprules} t $join", $params);
        $userlist->add_from_sql('usermodified', "SELECT t.usermodified FROM {sociogram_groupaccess} t $join", $params);
        $userlist->add_from_sql('usermodified', "SELECT t.usermodified FROM {sociogram_round} t $join", $params);
    }

    /**
     * Export the user's own answers.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_system) {
                $sets = $DB->get_records('sociogram_template', ['userid' => $userid], 'name ASC', 'id, name, timecreated');
                if ($sets) {
                    writer::with_context($context)->export_data(
                        [get_string('privacy:templates', 'sociogram')],
                        (object)['templates' => array_values(array_map(
                            fn($t) => ['name' => $t->name,
                            'timecreated' => transform::datetime($t->timecreated)],
                            $sets
                        ))]
                    );
                }
                continue;
            }
            if (!$context instanceof \context_module) {
                continue;
            }
            $cm = get_coursemodule_from_id('sociogram', $context->instanceid);
            if (!$cm) {
                continue;
            }
            $choices = $DB->get_records_sql("SELECT ch.id, q.questiontext, ch.chosenid, ch.choicerank, ch.timecreated,
                                                    r.name AS roundname
                                               FROM {sociogram_choice} ch
                                               JOIN {sociogram_question} q ON q.id = ch.questionid
                                          LEFT JOIN {sociogram_round} r ON r.id = ch.roundid
                                              WHERE ch.sociogramid = ? AND ch.userid = ?
                                           ORDER BY q.sortorder, ch.choicerank", [$cm->instance, $userid]);
            $answers = [];
            foreach ($choices as $c) {
                $chosen = \core_user::get_user($c->chosenid);
                $answers[] = [
                    'round' => $c->roundname,
                    'question' => $c->questiontext,
                    'chosen' => $chosen ? fullname($chosen) : $c->chosenid,
                    'rank' => $c->choicerank,
                    'timecreated' => transform::datetime($c->timecreated),
                ];
            }
            $data = helper::get_context_data($context, $contextlist->get_user());
            $data->answers = $answers;
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $contextlist->get_user());
        }
    }

    /**
     * Delete all data in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_system) {
            // The question sets stay for colleagues, without the name of their maker.
            $DB->set_field('sociogram_template', 'userid', 0);
            return;
        }
        if (!$context instanceof \context_module) {
            return;
        }
        $cm = get_coursemodule_from_id('sociogram', $context->instanceid);
        if (!$cm) {
            return;
        }
        $DB->delete_records('sociogram_choice', ['sociogramid' => $cm->instance]);
        $DB->delete_records('sociogram_submission', ['sociogramid' => $cm->instance]);
        $DB->delete_records('sociogram_seating', ['sociogramid' => $cm->instance]);
        $DB->delete_records('sociogram_grouprules', ['sociogramid' => $cm->instance]);
        $DB->set_field('sociogram_layout', 'usermodified', 0, ['sociogramid' => $cm->instance]);
        $DB->set_field('sociogram_groupaccess', 'usermodified', 0, ['sociogramid' => $cm->instance]);
        $DB->delete_records('sociogram_round', ['sociogramid' => $cm->instance]);
    }

    /**
     * Delete one user's data.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users_in_context($context, [$userid]);
        }
    }

    /**
     * Delete data of several users.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users_in_context($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Remove answers made by or about the users, and their seats in saved plans.
     *
     * @param \context $context
     * @param int[] $userids
     */
    protected static function delete_users_in_context(\context $context, array $userids) {
        global $DB;
        if ($context instanceof \context_system && $userids) {
            [$insql, $inparams] = $DB->get_in_or_equal($userids);
            $DB->set_field_select('sociogram_template', 'userid', 0, "userid $insql", $inparams);
            return;
        }
        if (!$context instanceof \context_module || !$userids) {
            return;
        }
        $cm = get_coursemodule_from_id('sociogram', $context->instanceid);
        if (!$cm) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['sid'] = $cm->instance;
        $DB->delete_records_select('sociogram_choice', "sociogramid = :sid AND userid $insql", $params);
        $DB->delete_records_select('sociogram_choice', "sociogramid = :sid AND chosenid $insql", $params);
        $DB->delete_records_select('sociogram_submission', "sociogramid = :sid AND userid $insql", $params);
        // Remove the users from saved seating plans.
        $flip = array_flip($userids);
        foreach ($DB->get_records('sociogram_seating', ['sociogramid' => $cm->instance]) as $plan) {
            $data = json_decode($plan->data, true);
            if (is_array($data)) {
                $changed = false;
                foreach (($data['assign'] ?? []) as $seat => $uid) {
                    if (isset($flip[(int)$uid])) {
                        unset($data['assign'][$seat]);
                        $changed = true;
                    }
                }
                if ($changed) {
                    $data['assign'] = (object)$data['assign'];
                    $DB->set_field('sociogram_seating', 'data', json_encode($data), ['id' => $plan->id]);
                }
            }
            if (isset($flip[(int)$plan->usermodified])) {
                $DB->set_field('sociogram_seating', 'usermodified', 0, ['id' => $plan->id]);
            }
        }
        // Remove the users from the own rules of each group.
        foreach ($DB->get_records('sociogram_grouprules', ['sociogramid' => $cm->instance]) as $gr) {
            $data = json_decode($gr->data, true);
            if (is_array($data)) {
                $rules = [];
                foreach (($data['rules'] ?? []) as $rule) {
                    foreach (['a', 'b'] as $k) {
                        if (isset($rule[$k])) {
                            $rule[$k] = array_values(array_filter((array)$rule[$k], fn($id) => !isset($flip[(int)$id])));
                        }
                    }
                    if (!empty($rule['a'])) {
                        $rules[] = $rule;
                    }
                }
                $data['rules'] = $rules;
                $DB->set_field('sociogram_grouprules', 'data', json_encode($data), ['id' => $gr->id]);
            }
            if (isset($flip[(int)$gr->usermodified])) {
                $DB->set_field('sociogram_grouprules', 'usermodified', 0, ['id' => $gr->id]);
            }
        }
        [$insql, $inparams] = $DB->get_in_or_equal($userids);
        $DB->set_field_select(
            'sociogram_layout',
            'usermodified',
            0,
            "sociogramid = ? AND usermodified $insql",
            array_merge([$cm->instance], $inparams)
        );
        $DB->set_field_select(
            'sociogram_groupaccess',
            'usermodified',
            0,
            "sociogramid = ? AND usermodified $insql",
            array_merge([$cm->instance], $inparams)
        );
        $DB->set_field_select(
            'sociogram_round',
            'usermodified',
            0,
            "sociogramid = ? AND usermodified $insql",
            array_merge([$cm->instance], $inparams)
        );
    }
}
