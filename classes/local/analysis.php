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

use stdClass;

/**
 * Loads answers for a group and computes sociometric indices.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analysis {
    /** @var string[] all question types */
    public const QTYPES = ['workpos', 'workneg', 'socialpos', 'socialneg', 'learnfrom', 'canhelp', 'otherpos', 'otherneg'];

    /** @var string[] question types that express a negative choice */
    public const NEGATIVE = ['workneg', 'socialneg', 'otherneg'];

    /** @var array domain => [positive types, negative types] */
    public const DOMAINS = [
        'all' => [['workpos', 'socialpos', 'otherpos'], ['workneg', 'socialneg', 'otherneg']],
        'work' => [['workpos'], ['workneg']],
        'social' => [['socialpos'], ['socialneg']],
        'learn' => [['learnfrom', 'canhelp'], []],
        'other' => [['otherpos'], ['otherneg']],
    ];

    /** @var stdClass activity record */
    protected $sociogram;
    /** @var int group id (0 = everybody) */
    protected $groupid;
    /** @var stdClass[] members keyed by user id */
    protected $members;
    /** @var stdClass[] questions keyed by id */
    protected $questions;
    /** @var array questionid => fromid => toid => weight */
    protected $choices = [];
    /** @var int[] user ids that submitted */
    protected $submitted = [];
    /** @var int measurement */
    protected $roundid;

    /**
     * Constructor.
     *
     * @param stdClass $sociogram
     * @param int $groupid
     * @param stdClass[] $members users keyed by id
     * @param int|null $roundid measurement, null for the newest
     */
    public function __construct(stdClass $sociogram, int $groupid, array $members, ?int $roundid = null) {
        global $DB;
        $this->sociogram = $sociogram;
        $this->groupid = $groupid;
        $this->members = $members;
        // Questions of a type that this site switched off are left out.
        $allowed = templates::allowed_qtypes();
        $this->questions = array_filter($DB->get_records(
            'sociogram_question',
            ['sociogramid' => $sociogram->id],
            'sortorder ASC'
        ), fn($q) => in_array($q->qtype, $allowed));
        foreach ($this->questions as $q) {
            $this->choices[$q->id] = [];
        }
        $this->roundid = $roundid ?: rounds::current_id($sociogram);
        $this->submitted = $DB->get_fieldset_select(
            'sociogram_submission',
            'userid',
            'sociogramid = ? AND roundid = ? AND groupid = ?',
            [$sociogram->id, $this->roundid, $groupid]
        );
        $this->submitted = array_values(array_filter($this->submitted, fn($u) => isset($members[$u])));

        $records = $DB->get_records('sociogram_choice', ['sociogramid' => $sociogram->id, 'roundid' => $this->roundid,
            'groupid' => $groupid], 'questionid, userid, choicerank');
        $byquser = [];
        foreach ($records as $r) {
            if (!isset($members[$r->userid]) || !isset($members[$r->chosenid]) || !isset($this->choices[$r->questionid])) {
                continue;
            }
            $byquser[$r->questionid][$r->userid][] = $r;
        }
        foreach ($byquser as $qid => $users) {
            foreach ($users as $uid => $list) {
                $n = count($list);
                foreach ($list as $r) {
                    $w = 1.0;
                    if (!empty($sociogram->weighted)) {
                        // First choice gets the most points (like 3-2-1 with three choices).
                        $m = !empty($sociogram->maxchoices) ? (int)$sociogram->maxchoices : $n;
                        $w = (float)max(1, $m - $r->choicerank + 1);
                    }
                    $this->choices[$qid][$uid][$r->chosenid] = $w;
                }
            }
        }
    }

    /**
     * Default question set, in the current language.
     *
     * @return array
     */
    public static function default_questions(): array {
        $list = [];
        foreach (['workpos', 'workneg', 'socialpos', 'socialneg', 'learnfrom', 'canhelp'] as $qt) {
            $list[] = ['qtype' => $qt, 'text' => get_string('default_' . $qt, 'sociogram')];
        }
        return $list;
    }

    /**
     * Get the members of a group who can fill in the questionnaire, sorted by first name.
     *
     * @param \context_module $context
     * @param int $groupid
     * @return stdClass[]
     */
    public static function get_members(\context_module $context, int $groupid): array {
        $fields = 'u.id, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename, ' .
            'u.picture, u.imagealt, u.email';
        $users = get_enrolled_users(
            $context,
            'mod/sociogram:submit',
            $groupid,
            $fields,
            'u.firstname, u.lastname',
            0,
            0,
            true
        );
        return $users;
    }

    /**
     * Short display names: first name, plus initial of the last name when first names clash.
     *
     * @param stdClass[] $members
     * @return string[] userid => name
     */
    public static function short_names(array $members): array {
        $count = [];
        foreach ($members as $u) {
            $count[$u->firstname] = ($count[$u->firstname] ?? 0) + 1;
        }
        $names = [];
        foreach ($members as $u) {
            $names[$u->id] = $u->firstname;
            if ($count[$u->firstname] > 1 && $u->lastname !== '') {
                $names[$u->id] .= ' ' . \core_text::substr($u->lastname, 0, 1) . '.';
            }
        }
        return $names;
    }

    /**
     * Questions keyed by id.
     *
     * @return stdClass[]
     */
    public function get_questions(): array {
        return $this->questions;
    }

    /**
     * Raw choices.
     *
     * @return array questionid => fromid => toid => weight
     */
    public function get_choices(): array {
        return $this->choices;
    }

    /**
     * User ids that submitted.
     *
     * @return int[]
     */
    public function get_submitted(): array {
        return $this->submitted;
    }

    /**
     * Whether any answer exists.
     *
     * @return bool
     */
    public function has_answers(): bool {
        return !empty($this->submitted);
    }

    /**
     * Domains for which this activity has at least one question.
     *
     * @return string[]
     */
    public function available_domains(): array {
        $types = array_map(fn($q) => $q->qtype, $this->questions);
        $result = [];
        foreach (self::DOMAINS as $domain => [$pos, $neg]) {
            if (array_intersect($types, array_merge($pos, $neg))) {
                $result[] = $domain;
            }
        }
        return $result;
    }

    /**
     * Sum the choices of some question types into one matrix.
     *
     * @param string[] $types
     * @return array fromid => toid => weight
     */
    public function matrix(array $types): array {
        $m = [];
        foreach ($this->questions as $q) {
            if (!in_array($q->qtype, $types)) {
                continue;
            }
            foreach ($this->choices[$q->id] as $from => $tos) {
                foreach ($tos as $to => $w) {
                    $m[$from][$to] = ($m[$from][$to] ?? 0) + $w;
                }
            }
        }
        return $m;
    }

    /**
     * Compute everything for one domain.
     *
     * @param string $domain key of DOMAINS
     * @return stdClass
     */
    public function domain(string $domain): stdClass {
        [$postypes, $negtypes] = self::DOMAINS[$domain];
        $pos = $this->matrix($postypes);
        $neg = $this->matrix($negtypes);
        $ids = array_keys($this->members);

        $r = new stdClass();
        $r->domain = $domain;
        $r->hasnegative = (bool)array_intersect($negtypes, array_map(fn($q) => $q->qtype, $this->questions));
        $r->pos = $pos;
        $r->neg = $neg;
        $r->stats = [];
        foreach ($ids as $id) {
            $s = new stdClass();
            $s->posreceived = 0;
            $s->negreceived = 0;
            $s->poscount = 0;
            $s->negcount = 0;
            $s->posgiven = count($pos[$id] ?? []);
            $s->neggiven = count($neg[$id] ?? []);
            $s->mutualpos = 0;
            $s->unreciprocated = 0;
            foreach ($ids as $from) {
                if (isset($pos[$from][$id])) {
                    $s->posreceived += $pos[$from][$id];
                    $s->poscount++;
                }
                if (isset($neg[$from][$id])) {
                    $s->negreceived += $neg[$from][$id];
                    $s->negcount++;
                }
            }
            foreach ($pos[$id] ?? [] as $to => $w) {
                if (isset($pos[$to][$id])) {
                    $s->mutualpos++;
                } else {
                    $s->unreciprocated++;
                }
            }
            $r->stats[$id] = $s;
        }

        // Pairs.
        $r->mutualpos = [];
        $r->mutualneg = [];
        $r->negpos = [];
        foreach ($ids as $i => $a) {
            foreach ($ids as $j => $b) {
                if ($a == $b) {
                    continue;
                }
                if ($i < $j && isset($pos[$a][$b]) && isset($pos[$b][$a])) {
                    $r->mutualpos[] = [$a, $b];
                }
                if ($i < $j && isset($neg[$a][$b]) && isset($neg[$b][$a])) {
                    $r->mutualneg[] = [$a, $b];
                }
                if (isset($neg[$a][$b]) && isset($pos[$b][$a])) {
                    $r->negpos[] = [$a, $b];
                }
            }
        }

        $this->classify($r);
        return $r;
    }

    /**
     * Sociometric status after Coie & Dodge (1983), standardised within the group.
     *
     * Only students who could be chosen (all members) are included; if nobody answered yet everybody is "average".
     *
     * @param stdClass $r domain result, gets ->status[userid] and ->z
     */
    protected function classify(stdClass $r): void {
        $lm = array_map(fn($s) => $s->poscount, $r->stats);
        $ll = array_map(fn($s) => $s->negcount, $r->stats);
        $zlm = self::zscores($lm);
        $zll = self::zscores($ll);
        $sp = [];
        $si = [];
        foreach ($lm as $id => $unused) {
            $sp[$id] = $zlm[$id] - $zll[$id];
            $si[$id] = $zlm[$id] + $zll[$id];
        }
        $zsp = self::zscores($sp);
        $zsi = self::zscores($si);
        $r->status = [];
        $r->z = [];
        foreach ($lm as $id => $unused) {
            $status = 'average';
            if (!$this->has_answers()) {
                $status = 'unknown';
            } else if ($r->hasnegative) {
                if ($zsp[$id] > 1 && $zlm[$id] > 0 && $zll[$id] < 0) {
                    $status = 'popular';
                } else if ($zsp[$id] < -1 && $zll[$id] > 0 && $zlm[$id] < 0) {
                    $status = 'rejected';
                } else if ($zsi[$id] < -1 && $zlm[$id] < 0 && $zll[$id] < 0) {
                    $status = 'neglected';
                } else if ($zsi[$id] > 1 && $zlm[$id] > 0 && $zll[$id] > 0) {
                    $status = 'controversial';
                }
            } else {
                if ($zlm[$id] > 1) {
                    $status = 'popular';
                } else if ($lm[$id] == 0) {
                    $status = 'neglected';
                }
            }
            $r->status[$id] = $status;
            $r->z[$id] = ['lm' => round($zlm[$id], 2), 'll' => round($zll[$id], 2),
                'sp' => round($zsp[$id], 2), 'si' => round($zsi[$id], 2)];
        }
    }

    /**
     * Standardise values (mean 0, sd 1). A constant series gives all zeros.
     *
     * @param array $values
     * @return array
     */
    public static function zscores(array $values): array {
        $n = count($values);
        if ($n == 0) {
            return [];
        }
        $mean = array_sum($values) / $n;
        $var = 0;
        foreach ($values as $v) {
            $var += ($v - $mean) ** 2;
        }
        $sd = sqrt($var / $n);
        $z = [];
        foreach ($values as $k => $v) {
            $z[$k] = $sd > 0 ? ($v - $mean) / $sd : 0.0;
        }
        return $z;
    }

    /**
     * Compact relation data for the seating plan and the graphs (JavaScript).
     *
     * @return array
     */
    public function export_relations(): array {
        $out = [];
        foreach ($this->questions as $q) {
            foreach ($this->choices[$q->id] as $from => $tos) {
                foreach ($tos as $to => $w) {
                    $out[$q->qtype][] = [(int)$from, (int)$to, $w];
                }
            }
        }
        return $out;
    }
}
