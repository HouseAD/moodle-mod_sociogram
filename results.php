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

/**
 * Social overview for teachers.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use mod_sociogram\local\analysis;
use mod_sociogram\local\helper;
use mod_sociogram\local\rounds;
use mod_sociogram\local\signals;

$id = required_param('id', PARAM_INT);
$show = optional_param('show', 'overview', PARAM_ALPHA);
$domain = optional_param('domain', '', PARAM_ALPHA);
$roundid = optional_param('round', 0, PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'sociogram');
$sociogram = $DB->get_record('sociogram', ['id' => $cm->instance], '*', MUST_EXIST);
require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/sociogram:viewresults', $context);

$views = ['overview', 'signals', 'network', 'target', 'bars', 'matrix', 'students', 'learn', 'compare'];
if (!in_array($show, $views)) {
    $show = 'overview';
}

$url = new moodle_url('/mod/sociogram/results.php', ['id' => $cm->id, 'show' => $show]);
$PAGE->set_url($url);
$PAGE->set_title(format_string($sociogram->name) . ': ' . get_string('results', 'sociogram'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_activity_record($sociogram);

$groupid = helper::current_group($cm);
$round = rounds::get($sociogram, $roundid);
$allrounds = rounds::all($sociogram->id);
if ($roundid) {
    $url->param('round', $round->id);
}

echo $OUTPUT->header();
echo helper::group_menu($cm, $url);

if ($groupid < 0) {
    echo $OUTPUT->notification(get_string('nogroupsavailable', 'sociogram'), 'warning');
    echo $OUTPUT->footer();
    die;
}

$members = analysis::get_members($context, $groupid);
$an = new analysis($sociogram, $groupid, $members, (int)$round->id);
$names = analysis::short_names($members);
$fullnames = array_map(fn($u) => fullname($u), $members);

if (!$an->has_answers() && $show !== 'compare') {
    echo html_writer::div(rounds::selector($sociogram, new moodle_url($url), (int)$round->id), 'mb-3');
    echo $OUTPUT->notification(get_string('noanswersyet', 'sociogram'), 'info');
    echo $OUTPUT->footer();
    die;
}

// Domain selector.
$domains = array_values(array_diff($an->available_domains(), ['learn']));
if (!$domains) {
    $domains = ['learn'];
}
if (!in_array($domain, $an->available_domains())) {
    $domain = in_array('work', $domains) ? 'work' : $domains[0];
}
if ($show === 'learn') {
    $domain = 'learn';
}
$url->param('domain', $domain);
$PAGE->set_url($url);

// Sub navigation.
$links = [];
foreach ($views as $v) {
    if ($v === 'learn' && !in_array('learn', $an->available_domains())) {
        continue;
    }
    if ($v === 'compare' && count($allrounds) < 2) {
        continue;
    }
    $vurl = new moodle_url($url, ['show' => $v]);
    $links[] = html_writer::link(
        $vurl,
        get_string('view_' . $v, 'sociogram'),
        ['class' => 'nav-link' . ($v === $show ? ' active' : '')]
    );
}
echo html_writer::tag('nav', html_writer::tag(
    'ul',
    implode('', array_map(fn($l) => html_writer::tag('li', $l, ['class' => 'nav-item']), $links)),
    ['class' => 'nav nav-pills mb-3 sociogram-subnav']
), ['aria-label' => get_string('resultsviews', 'sociogram')]);

$domainselect = '';
if ($show !== 'students' && $show !== 'learn') {
    $opts = [];
    foreach ($an->available_domains() as $d) {
        if ($d === 'learn') {
            continue;
        }
        $opts[$d] = get_string('domain_' . $d, 'sociogram');
    }
    if (count($opts) > 1) {
        $domainselect = $OUTPUT->single_select(
            new moodle_url($url),
            'domain',
            $opts,
            $domain,
            null,
            null,
            ['label' => get_string('domain', 'sociogram')]
        );
    }
}
$crosslink = has_capability('mod/sociogram:manageseating', $context) ? $OUTPUT->single_button(
    new moodle_url('/mod/sociogram/seating.php', ['id' => $cm->id, 'round' => $round->id]),
    get_string('makeseating', 'sociogram'),
    'get'
) : '';
$pdfbutton = '';
if ($show !== 'compare') {
    $pdfbutton = html_writer::link(
        new moodle_url('/mod/sociogram/pdf.php', ['id' => $cm->id, 'type' => 'group',
        'group' => $groupid, 'round' => $round->id, 'domain' => $domain]),
        get_string('savepdf', 'sociogram'),
        ['class' => 'btn btn-secondary', 'target' => '_blank']
    );
}
$roundselect = $show !== 'compare' ? rounds::selector($sociogram, new moodle_url($url), (int)$round->id) : '';
echo html_writer::div(
    html_writer::div($roundselect . $domainselect, 'd-flex flex-wrap gap-3 align-items-center') .
    html_writer::div($pdfbutton . $crosslink, 'd-flex flex-wrap gap-2'),
    'd-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 sociogram-topbar'
);
$studentpdf = function (int $uid) use ($cm, $groupid, $round): string {
    $params = ['id' => $cm->id, 'type' => 'student', 'group' => $groupid, 'round' => $round->id, 'user' => $uid];
    return html_writer::div(
        html_writer::link(
            new moodle_url('/mod/sociogram/pdf.php', $params),
            get_string('savepdfstudent', 'sociogram'),
            ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank']
        ) .
        html_writer::link(
            new moodle_url('/mod/sociogram/pdf.php', $params + ['nonames' => 1]),
            get_string('savepdfnonames', 'sociogram'),
            ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank',
            'title' => get_string(
                'savepdfnonameshelp',
                'sociogram'
            )]
        ),
        'd-flex gap-1 flex-shrink-0 d-print-none'
    );
};

$d = $an->domain($domain);
$statusnames = [];
foreach (['popular', 'rejected', 'neglected', 'controversial', 'average', 'unknown'] as $st) {
    $statusnames[$st] = get_string('status_' . $st, 'sociogram');
}

/**
 * Render a list of names as badges.
 *
 * @param int[] $ids
 * @param array $names
 * @param string $class
 * @return string
 */
function sociogram_badges(array $ids, array $names, string $class = 'bg-secondary'): string {
    if (!$ids) {
        return html_writer::span(get_string('none', 'sociogram'), 'text-muted');
    }
    $out = '';
    foreach ($ids as $id) {
        $out .= html_writer::span(s($names[$id]), 'badge ' . $class . ' me-1 mb-1 sociogram-badge');
    }
    return $out;
}

/**
 * Render a list of pairs.
 *
 * @param array $pairs
 * @param array $names
 * @param string $sep
 * @return string
 */
function sociogram_pairs(array $pairs, array $names, string $sep = ' &amp; '): string {
    if (!$pairs) {
        return html_writer::span(get_string('none', 'sociogram'), 'text-muted');
    }
    $items = array_map(fn($p) => html_writer::tag('li', s($names[$p[0]]) . $sep . s($names[$p[1]])), $pairs);
    return html_writer::tag('ul', implode('', $items), ['class' => 'sociogram-pairs']);
}

/**
 * A card.
 *
 * @param string $title
 * @param string $body
 * @param string $help
 * @return string
 */
function sociogram_card(string $title, string $body, string $help = ''): string {
    $h = html_writer::tag('h5', $title, ['class' => 'card-title']);
    if ($help) {
        $h .= html_writer::tag('p', $help, ['class' => 'small text-muted']);
    }
    return html_writer::div(html_writer::div($h . $body, 'card-body'), 'card mb-3');
}

$jsdata = [
    'students' => array_map(fn($id) => ['id' => (int)$id, 'name' => $names[$id], 'status' => $d->status[$id],
        'pos' => $d->stats[$id]->poscount, 'neg' => $d->stats[$id]->negcount], array_keys($members)),
    'pos' => [],
    'neg' => [],
    'statusnames' => $statusnames,
    'strings' => [
        'positive' => get_string('legend_positive', 'sociogram'),
        'negative' => get_string('legend_negative', 'sociogram'),
        'mutual' => get_string('legend_mutual', 'sociogram'),
        'legend' => get_string('legend', 'sociogram'),
        'graphlabel' => get_string('graphlabel', 'sociogram'),
        'graphview' => get_string('graphview', 'sociogram'),
        'graphview_pos' => get_string('graphview_pos', 'sociogram'),
        'graphview_both' => get_string('graphview_both', 'sociogram'),
        'graphview_neg' => get_string('graphview_neg', 'sociogram'),
        'legend_posone' => get_string('legend_posone', 'sociogram'),
        'legend_posmutual' => get_string('legend_posmutual', 'sociogram'),
        'legend_negone' => get_string('legend_negone', 'sociogram'),
        'legend_negmutual' => get_string('legend_negmutual', 'sociogram'),
        'legend_numpos' => get_string('legend_numpos', 'sociogram'),
        'legend_numneg' => get_string('legend_numneg', 'sociogram'),
        'legend_rings' => get_string('legend_rings', 'sociogram'),
        'legend_colours' => get_string('legend_colours', 'sociogram'),
        'legend_tip' => get_string('legend_tip', 'sociogram'),
        'showall' => get_string('showall', 'sociogram'),
        'arrow_pos' => get_string('arrow_pos', 'sociogram'),
        'arrow_posmutual' => get_string('arrow_posmutual', 'sociogram'),
        'arrow_neg' => get_string('arrow_neg', 'sociogram'),
        'arrow_negmutual' => get_string('arrow_negmutual', 'sociogram'),
    ],
];
foreach ($d->pos as $from => $tos) {
    foreach ($tos as $to => $w) {
        $jsdata['pos'][] = [(int)$from, (int)$to, $w];
    }
}
foreach ($d->neg as $from => $tos) {
    foreach ($tos as $to => $w) {
        $jsdata['neg'][] = [(int)$from, (int)$to, $w];
    }
}

$cards = [];
switch ($show) {
    case 'overview':
        $bystatus = [];
        foreach ($d->status as $uid => $st) {
            $bystatus[$st][] = $uid;
        }
        $statusclass = ['popular' => 'bg-success', 'rejected' => 'bg-danger', 'neglected' => 'bg-warning text-dark',
            'controversial' => 'bg-info text-dark', 'average' => 'bg-secondary'];
        $body = '';
        foreach ($statusclass as $st => $cls) {
            if ($st === 'rejected' || $st === 'controversial') {
                if (!$d->hasnegative) {
                    continue;
                }
            }
            $body .= html_writer::div(html_writer::tag('strong', $statusnames[$st]) . ' ' .
                html_writer::span(get_string('statushelp_' . $st, 'sociogram'), 'small text-muted') .
                html_writer::div(sociogram_badges($bystatus[$st] ?? [], $names, $cls), 'mt-1'), 'mb-3');
        }
        echo sociogram_card(get_string('statusheading', 'sociogram'), $body, get_string('statusexplain', 'sociogram'));

        // Care signals.
        $nomutual = [];
        $onesided = [];
        $neverpos = [];
        $neverneg = [];
        foreach ($d->stats as $uid => $s) {
            if ($s->mutualpos == 0) {
                $nomutual[] = $uid;
            }
            if ($s->posgiven >= 2 && $s->unreciprocated == $s->posgiven) {
                $onesided[] = $uid;
            }
            if ($s->poscount == 0) {
                $neverpos[] = $uid;
            }
            if ($s->negcount == 0) {
                $neverneg[] = $uid;
            }
        }
        $body = html_writer::div(html_writer::tag('strong', get_string('nomutual', 'sociogram')) .
            html_writer::div(sociogram_badges($nomutual, $names, 'bg-warning text-dark'), 'mt-1'), 'mb-3');
        $body .= html_writer::div(html_writer::tag('strong', get_string('onesided', 'sociogram')) .
            html_writer::div(sociogram_badges($onesided, $names, 'bg-warning text-dark'), 'mt-1'), 'mb-3');
        $body .= html_writer::div(html_writer::tag('strong', get_string('neverpositive', 'sociogram')) .
            html_writer::div(sociogram_badges($neverpos, $names), 'mt-1'), 'mb-3');
        if ($d->hasnegative) {
            $body .= html_writer::div(html_writer::tag('strong', get_string('nevernegative', 'sociogram')) .
                html_writer::div(sociogram_badges($neverneg, $names, 'bg-light text-dark border'), 'mt-1'), 'mb-1');
        }
        echo sociogram_card(get_string('caresignals', 'sociogram'), $body, get_string('caresignalshelp', 'sociogram'));

        $row = html_writer::div(sociogram_card(
            get_string('mutualpositive', 'sociogram'),
            sociogram_pairs($d->mutualpos, $names)
        ), 'col-md-4');
        if ($d->hasnegative) {
            $row .= html_writer::div(sociogram_card(
                get_string('mutualnegative', 'sociogram'),
                sociogram_pairs($d->mutualneg, $names)
            ), 'col-md-4');
            $row .= html_writer::div(
                sociogram_card(
                    get_string('negativepositive', 'sociogram'),
                    sociogram_pairs($d->negpos, $names, ' &rarr; '),
                    get_string('negativepositivehelp', 'sociogram')
                ),
                'col-md-4'
            );
        }
        echo html_writer::div($row, 'row');
        break;

    case 'signals':
        $all = $an->domain('all');
        $prev = null;
        $prevname = '';
        $ids = array_keys($allrounds);
        $pos = array_search($round->id, $ids);
        if ($pos) {
            $prevround = $allrounds[$ids[$pos - 1]];
            $prevan = new analysis($sociogram, $groupid, $members, (int)$prevround->id);
            if ($prevan->has_answers()) {
                $prev = $prevan->domain('all');
                $prevname = format_string($prevround->name);
            }
        }
        $list = signals::compute($an, $all, $prev, $prevname);
        echo html_writer::tag('p', get_string('signalsintro', 'sociogram'), ['class' => 'text-muted']);
        if (!$list) {
            echo $OUTPUT->notification(get_string('nosignals', 'sociogram'), 'success');
        }
        foreach ($list as $uid => $items) {
            $lis = '';
            foreach ($items as $it) {
                $lis .= html_writer::tag('li', html_writer::span(
                    get_string('level_' . $it['level'], 'sociogram'),
                    'badge ' . signals::badge_class($it['level']) . ' me-2'
                ) . s($it['text']), ['class' => 'mb-1']);
            }
            $title = s($fullnames[$uid]) . ' ' . html_writer::span(
                $statusnames[$all->status[$uid]],
                'badge bg-light text-dark border ms-2 small'
            );
            echo html_writer::div(html_writer::div(
                html_writer::div(
                    html_writer::tag('h5', $title, ['class' => 'card-title mb-0']) . $studentpdf($uid),
                    'd-flex justify-content-between align-items-start gap-2 mb-2'
                ) .
                html_writer::tag('ul', $lis, ['class' => 'list-unstyled mb-0']),
                'card-body'
            ), 'card mb-3');
        }
        echo html_writer::div(get_string('signalsdisclaimer', 'sociogram'), 'small text-muted');
        break;

    case 'compare':
        $ids = array_keys($allrounds);
        $toid = optional_param('to', end($ids), PARAM_INT);
        $fromid = optional_param('from', $ids[max(0, count($ids) - 2)], PARAM_INT);
        if (!isset($allrounds[$toid])) {
            $toid = end($ids);
        }
        if (!isset($allrounds[$fromid])) {
            $fromid = $ids[max(0, count($ids) - 2)];
        }
        $opts = array_map(fn($r) => format_string($r->name), $allrounds);
        $curl = new moodle_url($url, ['from' => $fromid, 'to' => $toid]);
        echo html_writer::div(
            $OUTPUT->single_select(
                new moodle_url($curl),
                'from',
                $opts,
                $fromid,
                null,
                null,
                ['label' => get_string('comparefrom', 'sociogram')]
            ) .
            $OUTPUT->single_select(
                new moodle_url($curl),
                'to',
                $opts,
                $toid,
                null,
                null,
                ['label' => get_string('compareto', 'sociogram')]
            ),
            'd-flex flex-wrap gap-3 mb-3'
        );
        $ana = new analysis($sociogram, $groupid, $members, $fromid);
        $anb = new analysis($sociogram, $groupid, $members, $toid);
        $da = $ana->domain($domain);
        $db = $anb->domain($domain);
        $suba = array_flip($ana->get_submitted());
        $subb = array_flip($anb->get_submitted());
        $arrow = function (int $a, int $b, bool $higherisbetter): string {
            if ($a == $b) {
                return html_writer::span('=', 'text-muted');
            }
            $good = ($b > $a) === $higherisbetter;
            return html_writer::span(($b > $a ? '▲ +' : '▼ ') . ($b - $a), $good ? 'text-success fw-bold' : 'text-danger fw-bold');
        };
        $rows = [];
        foreach ($members as $uid => $u) {
            $sa = $da->stats[$uid];
            $sb = $db->stats[$uid];
            $change = ($sb->poscount - $sa->poscount) - ($db->hasnegative ? ($sb->negcount - $sa->negcount) : 0);
            $rows[] = ['uid' => $uid, 'change' => $change, 'cells' => [
                s($fullnames[$uid]) . (!isset($suba[$uid]) || !isset($subb[$uid]) ?
                    html_writer::div(get_string('comparenotboth', 'sociogram'), 'small text-muted') : ''),
                $sa->poscount . ' → ' . $sb->poscount . ' ' . $arrow($sa->poscount, $sb->poscount, true),
                $db->hasnegative || $da->hasnegative ?
                    $sa->negcount . ' → ' . $sb->negcount . ' ' . $arrow($sa->negcount, $sb->negcount, false) : '',
                $sa->mutualpos . ' → ' . $sb->mutualpos . ' ' . $arrow($sa->mutualpos, $sb->mutualpos, true),
                s($statusnames[$da->status[$uid]]) . ' → ' . s($statusnames[$db->status[$uid]]),
                $change > 0 ? html_writer::span(get_string('trend_up', 'sociogram'), 'badge bg-success') :
                    ($change < 0 ? html_writer::span(get_string('trend_down', 'sociogram'), 'badge bg-danger') :
                    html_writer::span(get_string('trend_same', 'sociogram'), 'badge bg-light text-dark border')),
            ]];
        }
        usort($rows, fn($a, $b) => $a['change'] <=> $b['change']);
        $table = new html_table();
        $table->attributes['class'] = 'generaltable sociogram-compare';
        $table->head = [get_string('student', 'sociogram'), get_string('compare_pos', 'sociogram'),
            get_string('compare_neg', 'sociogram'), get_string('compare_mutual', 'sociogram'),
            get_string('compare_status', 'sociogram'), get_string('compare_trend', 'sociogram')];
        $table->data = array_column($rows, 'cells');
        echo html_writer::tag('p', get_string('comparehelp', 'sociogram'), ['class' => 'text-muted']);
        echo html_writer::table($table);
        break;

    case 'network':
    case 'target':
        echo html_writer::tag('p', get_string('help_' . $show, 'sociogram'), ['class' => 'text-muted']);
        echo html_writer::div('', 'sociogram-graph', [
            'id' => 'sociogram-graph',
            'data-mode' => $show,
            'data-graph' => json_encode($jsdata),
        ]);
        $PAGE->requires->js_call_amd('mod_sociogram/graph', 'init', ['#sociogram-graph']);
        break;

    case 'bars':
        $order = array_keys($members);
        usort($order, fn($a, $b) => [$d->stats[$b]->poscount, $d->stats[$a]->negcount]
            <=> [$d->stats[$a]->poscount, $d->stats[$b]->negcount]);
        $maxv = 1;
        foreach ($d->stats as $s) {
            $maxv = max($maxv, $s->poscount, $s->negcount);
        }
        $rows = '';
        foreach ($order as $uid) {
            $s = $d->stats[$uid];
            $negbar = $d->hasnegative ? html_writer::div(html_writer::div(
                $s->negcount ?: '',
                'sociogram-bar-neg',
                ['style' => 'width:' . round(100 * $s->negcount / $maxv) . '%' . ($s->negcount ? '' : ';padding:0')]
            ), 'sociogram-bar-left') : '';
            $posbar = html_writer::div(html_writer::div(
                $s->poscount ?: '',
                'sociogram-bar-pos',
                ['style' => 'width:' . round(100 * $s->poscount / $maxv) . '%' . ($s->poscount ? '' : ';padding:0')]
            ), 'sociogram-bar-right');
            $rows .= html_writer::div(
                $negbar . html_writer::div(s($names[$uid]), 'sociogram-bar-name') . $posbar,
                'sociogram-bar-row'
            );
        }
        $legend = html_writer::span('', 'sociogram-swatch sociogram-bar-pos') . ' ' .
            get_string('legend_positivecount', 'sociogram');
        if ($d->hasnegative) {
            $legend .= ' &nbsp; ' . html_writer::span('', 'sociogram-swatch sociogram-bar-neg') . ' ' .
                get_string('legend_negativecount', 'sociogram');
        }
        echo html_writer::div($legend, 'mb-2 small');
        echo html_writer::div($rows, 'sociogram-bars' . ($d->hasnegative ? '' : ' sociogram-bars-posonly'));
        break;

    case 'matrix':
        $ids = array_keys($members);
        $table = html_writer::start_tag('table', ['class' => 'sociogram-matrix']);
        $table .= html_writer::start_tag('thead') . html_writer::start_tag('tr');
        $table .= html_writer::tag('th', get_string('matrixcorner', 'sociogram'), ['class' => 'corner']);
        foreach ($ids as $to) {
            $table .= html_writer::tag('th', html_writer::span(s($names[$to])), ['class' => 'rot']);
        }
        $table .= html_writer::tag('th', '+', ['class' => 'tot']);
        if ($d->hasnegative) {
            $table .= html_writer::tag('th', '&minus;', ['class' => 'tot']);
        }
        $table .= html_writer::end_tag('tr') . html_writer::end_tag('thead') . html_writer::start_tag('tbody');
        $colpos = [];
        $colneg = [];
        foreach ($ids as $from) {
            $table .= html_writer::start_tag('tr') . html_writer::tag('th', s($names[$from]));
            foreach ($ids as $to) {
                $cell = '';
                $cls = '';
                if ($from == $to) {
                    $cls = 'self';
                } else if (isset($d->pos[$from][$to])) {
                    $cell = '+';
                    $cls = 'pos' . (isset($d->pos[$to][$from]) ? ' mutual' : '');
                    $colpos[$to] = ($colpos[$to] ?? 0) + $d->pos[$from][$to];
                } else if (isset($d->neg[$from][$to])) {
                    $cell = '&minus;';
                    $cls = 'neg' . (isset($d->neg[$to][$from]) ? ' mutual' : '');
                    $colneg[$to] = ($colneg[$to] ?? 0) + $d->neg[$from][$to];
                }
                $table .= html_writer::tag('td', $cell, ['class' => $cls,
                    'title' => s($names[$from]) . ' → ' . s($names[$to])]);
            }
            $table .= html_writer::tag('td', count($d->pos[$from] ?? []), ['class' => 'tot']);
            if ($d->hasnegative) {
                $table .= html_writer::tag('td', count($d->neg[$from] ?? []), ['class' => 'tot']);
            }
            $table .= html_writer::end_tag('tr');
        }
        $table .= html_writer::start_tag('tr', ['class' => 'totrow']) .
            html_writer::tag('th', get_string('totalpositive', 'sociogram'));
        foreach ($ids as $to) {
            $table .= html_writer::tag('td', round($colpos[$to] ?? 0, 1), ['class' => 'tot']);
        }
        $table .= html_writer::end_tag('tr');
        if ($d->hasnegative) {
            $table .= html_writer::start_tag('tr', ['class' => 'totrow']) .
                html_writer::tag('th', get_string('totalnegative', 'sociogram'));
            foreach ($ids as $to) {
                $table .= html_writer::tag('td', round($colneg[$to] ?? 0, 1), ['class' => 'tot']);
            }
            $table .= html_writer::end_tag('tr');
        }
        $table .= html_writer::end_tag('tbody') . html_writer::end_tag('table');
        echo html_writer::tag('p', get_string('help_matrix', 'sociogram'), ['class' => 'text-muted']);
        echo html_writer::div($table, 'sociogram-matrix-wrap');
        break;

    case 'students':
        $questions = $an->get_questions();
        $choices = $an->get_choices();
        $submitted = array_flip($an->get_submitted());
        foreach ($members as $uid => $u) {
            $body = '';
            if (!isset($submitted[$uid])) {
                $body .= html_writer::div(get_string('hasnotanswered', 'sociogram'), 'text-muted small mb-2');
            }
            $body .= html_writer::start_tag('table', ['class' => 'table table-sm']);
            $body .= html_writer::tag('tr', html_writer::tag('th', get_string('question', 'sociogram')) .
                html_writer::tag('th', get_string('chose', 'sociogram')) .
                html_writer::tag('th', get_string('chosenby', 'sociogram')));
            foreach ($questions as $q) {
                $chose = array_keys($choices[$q->id][$uid] ?? []);
                $by = [];
                foreach ($choices[$q->id] as $from => $tos) {
                    if (isset($tos[$uid])) {
                        $by[] = $from;
                    }
                }
                $cls = in_array($q->qtype, analysis::NEGATIVE) ? 'bg-danger' : 'bg-primary';
                $body .= html_writer::tag(
                    'tr',
                    html_writer::tag('td', s($q->questiontext)) .
                    html_writer::tag('td', sociogram_badges($chose, $names, $cls)) .
                    html_writer::tag('td', html_writer::tag('strong', count($by) . '&times; ') .
                    sociogram_badges($by, $names, $cls))
                );
            }
            $body .= html_writer::end_tag('table');
            $status = $d->status[$uid];
            $title = html_writer::div(
                html_writer::span(s($fullnames[$uid]) . ' ' . html_writer::span(
                    $statusnames[$status],
                    'badge bg-light text-dark border ms-2 small'
                )) . $studentpdf($uid),
                'd-flex justify-content-between align-items-start gap-2'
            );
            echo sociogram_card($title, $body);
        }
        break;

    case 'learn':
        $m = $an->matrix(['learnfrom']);
        $h = $an->matrix(['canhelp']);
        // Pair (helper, learner) => score.
        $pairs = [];
        foreach ($m as $learner => $tos) {
            foreach ($tos as $helper => $w) {
                $pairs[$helper . '-' . $learner] = ['helper' => $helper, 'learner' => $learner, 'from' => true,
                    'help' => isset($h[$helper][$learner])];
            }
        }
        foreach ($h as $helper => $tos) {
            foreach ($tos as $learner => $w) {
                if (!isset($pairs[$helper . '-' . $learner])) {
                    $pairs[$helper . '-' . $learner] = ['helper' => $helper, 'learner' => $learner, 'from' => false,
                        'help' => true];
                }
            }
        }
        $strong = [];
        $weak = [];
        foreach ($pairs as $p) {
            if ($p['from'] && $p['help']) {
                $strong[] = [$p['helper'], $p['learner']];
            } else {
                $weak[] = [$p['helper'], $p['learner'], $p['from']];
            }
        }
        echo html_writer::tag('p', get_string('help_learn', 'sociogram'), ['class' => 'text-muted']);
        echo sociogram_card(
            get_string('learnstrong', 'sociogram'),
            sociogram_pairs($strong, $names, ' &rarr; '),
            get_string('learnstronghelp', 'sociogram')
        );
        $items = '';
        foreach ($weak as $w) {
            $why = $w[2] ? get_string('learnwhy_from', 'sociogram') : get_string('learnwhy_help', 'sociogram');
            $items .= html_writer::tag('li', s($names[$w[0]]) . ' &rarr; ' . s($names[$w[1]]) . ' ' .
                html_writer::span('(' . $why . ')', 'small text-muted'));
        }
        echo sociogram_card(
            get_string('learnweak', 'sociogram'),
            $items ? html_writer::tag('ul', $items, ['class' => 'sociogram-pairs']) :
            html_writer::span(get_string('none', 'sociogram'), 'text-muted')
        );
        $mostasked = [];
        foreach ($m as $learner => $tos) {
            foreach ($tos as $helper => $w) {
                $mostasked[$helper] = ($mostasked[$helper] ?? 0) + 1;
            }
        }
        arsort($mostasked);
        $items = '';
        foreach (array_slice($mostasked, 0, 8, true) as $uid => $n) {
            $items .= html_writer::tag('li', s($names[$uid]) . ' ' . html_writer::span("({$n}×)", 'text-muted'));
        }
        echo sociogram_card(
            get_string('learnexperts', 'sociogram'),
            $items ? html_writer::tag('ol', $items) : html_writer::span(get_string('none', 'sociogram'), 'text-muted'),
            get_string('learnexpertshelp', 'sociogram')
        );
        break;
}

echo $OUTPUT->footer();
