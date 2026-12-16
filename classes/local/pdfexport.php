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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/pdflib.php');

/**
 * PDF files: seating plan, group overview with sociogram, and one page per student.
 *
 * @package    mod_sociogram
 * @copyright  2026 Roy Huiskes
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdfexport {
    /** @var string font with all characters we need */
    public const FONT = 'freesans';

    /** @var array status => fill colour */
    public const STATUSCOLOURS = [
        'popular' => [46, 125, 50], 'rejected' => [198, 40, 40], 'neglected' => [249, 168, 37],
        'controversial' => [2, 136, 209], 'average' => [120, 144, 156], 'unknown' => [176, 190, 197],
    ];

    /**
     * New document.
     *
     * @param string $orientation L or P
     * @param string $title
     * @return \pdf
     */
    protected static function document(string $orientation, string $title): \pdf {
        $pdf = new \pdf($orientation, 'mm', 'A4', true, 'UTF-8');
        $pdf->SetTitle($title);
        $pdf->SetCreator('Moodle mod_sociogram');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(true, 10);
        $pdf->AddPage();
        $pdf->SetFont(self::FONT, '', 10);
        return $pdf;
    }

    /**
     * Title lines on top of a page.
     *
     * @param \pdf $pdf
     * @param string $title
     * @param string $subtitle
     */
    protected static function heading(\pdf $pdf, string $title, string $subtitle): void {
        $pdf->SetFont(self::FONT, 'B', 15);
        $pdf->Cell(0, 7, $title, 0, 1);
        $pdf->SetFont(self::FONT, '', 9);
        $pdf->SetTextColor(90, 90, 90);
        $pdf->Cell(0, 5, $subtitle, 0, 1);
        $pdf->SetTextColor(0, 0, 0);
        $pdf->Ln(2);
    }

    /**
     * Profile picture of a user as image data, or null.
     *
     * @param \stdClass $user
     * @return string|null
     */
    protected static function photo(\stdClass $user): ?string {
        global $CFG;
        if (!empty($CFG->disableuserimages) || empty($user->picture)) {
            return null;
        }
        $fs = get_file_storage();
        $ctx = \context_user::instance($user->id, IGNORE_MISSING);
        if (!$ctx) {
            return null;
        }
        foreach (['f1.png', 'f1.jpg', 'f3.png', 'f3.jpg'] as $name) {
            $file = $fs->get_file($ctx->id, 'user', 'icon', 0, '/', $name);
            if ($file) {
                return $file->get_content();
            }
        }
        return null;
    }

    /**
     * Seating plan on one landscape page, with room, goals and own rules.
     *
     * @param array $info ['activity', 'group', 'room', 'version']
     * @param array $plan ['rows', 'cols', 'seats', 'assign', 'board', 'goaltexts', 'ruletexts', 'names', 'photos']
     * @param \stdClass[] $members keyed by id
     * @return \pdf
     */
    public static function seating(array $info, array $plan, array $members): \pdf {
        $title = $info['group'] . ' — ' . $info['room'] . ($info['version'] !== '' ? ' · ' . $info['version'] : '');
        $pdf = self::document('L', $title);
        self::heading($pdf, $title, $info['activity'] . ' · ' . get_string('seating', 'sociogram') . ' · ' .
            userdate(time(), get_string('strftimedate', 'langconfig')));

        $short = analysis::short_names($members);
        $name = function (int $uid) use ($members, $short, $plan): string {
            $u = $members[$uid];
            return match ($plan['names']) {
                'first' => $u->firstname,
                'full' => fullname($u),
                default => $short[$uid],
            };
        };

        $rows = max(1, (int)$plan['rows']);
        $cols = max(1, (int)$plan['cols']);
        $seatset = array_flip($plan['seats']);
        $usedr = [];
        $usedc = [];
        foreach ($plan['seats'] as $k) {
            [$r, $c] = array_map('intval', explode(',', $k));
            $usedr[$r] = true;
            $usedc[$c] = true;
        }
        $rw = [];
        $cw = [];
        for ($r = 0; $r < $rows; $r++) {
            $rw[$r] = isset($usedr[$r]) ? 1 : 0.3;
        }
        for ($c = 0; $c < $cols; $c++) {
            $cw[$c] = isset($usedc[$c]) ? 1 : 0.3;
        }

        // Area for the plan; the bottom 42 mm is for room, goals and rules.
        $board = in_array($plan['board'], ['top', 'bottom', 'left', 'right']) ? $plan['board'] : 'top';
        $bar = 7;
        $x0 = 10;
        $y0 = $pdf->GetY();
        $w = 277;
        $h = 200 - 44 - $y0;
        $gx = $x0;
        $gy = $y0;
        $gw = $w;
        $gh = $h;
        if ($board === 'top' || $board === 'bottom') {
            $gh -= $bar + 3;
            $gy += $board === 'top' ? $bar + 3 : 0;
        } else {
            $gw -= $bar + 3;
            $gx += $board === 'left' ? $bar + 3 : 0;
        }
        $unitw = min(48, $gw / array_sum($cw));
        $unith = min(24, $gh / array_sum($rw));
        $realw = $unitw * array_sum($cw);
        $realh = $unith * array_sum($rw);
        $gx += ($gw - $realw) / 2;
        if ($board === 'bottom') {
            $gy += $gh - $realh;
        }

        // Board.
        $pdf->SetFillColor(55, 71, 79);
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont(self::FONT, '', 9);
        $label = get_string('js_boardlabel', 'sociogram');
        if ($board === 'top') {
            $pdf->RoundedRect($gx, $gy - $bar - 3, $realw, $bar, 1, '1111', 'F');
            $pdf->SetXY($gx, $gy - $bar - 3);
            $pdf->Cell($realw, $bar, $label, 0, 0, 'C');
        } else if ($board === 'bottom') {
            $pdf->RoundedRect($gx, $gy + $realh + 3, $realw, $bar, 1, '1111', 'F');
            $pdf->SetXY($gx, $gy + $realh + 3);
            $pdf->Cell($realw, $bar, $label, 0, 0, 'C');
        } else {
            $bx = $board === 'left' ? $gx - $bar - 3 : $gx + $realw + 3;
            $pdf->RoundedRect($bx, $gy, $bar, $realh, 1, '1111', 'F');
            $pdf->StartTransform();
            $pdf->Rotate(90, $bx + $bar / 2, $gy + $realh / 2);
            $pdf->SetXY($bx + $bar / 2 - $realh / 2, $gy + $realh / 2 - $bar / 2);
            $pdf->Cell($realh, $bar, $label, 0, 0, 'C');
            $pdf->StopTransform();
        }
        $pdf->SetTextColor(0, 0, 0);

        // Seats.
        $gap = 0.8;
        $y = $gy;
        for ($r = 0; $r < $rows; $r++) {
            $x = $gx;
            for ($c = 0; $c < $cols; $c++) {
                $cellw = $unitw * $cw[$c];
                $cellh = $unith * $rw[$r];
                $k = $r . ',' . $c;
                if (isset($seatset[$k])) {
                    $pdf->SetDrawColor(120, 120, 120);
                    $pdf->SetLineWidth(0.25);
                    $pdf->RoundedRect($x + $gap / 2, $y + $gap / 2, $cellw - $gap, $cellh - $gap, 1.2, '1111', 'D');
                    $uid = (int)($plan['assign'][$k] ?? 0);
                    if ($uid && isset($members[$uid])) {
                        $texty = $y + $gap;
                        $texth = $cellh - 2 * $gap;
                        if (!empty($plan['photos'])) {
                            $size = min($cellh * 0.5, $cellw * 0.5, 12);
                            $px = $x + ($cellw - $size) / 2;
                            $py = $y + $gap + 0.8;
                            $img = self::photo($members[$uid]);
                            if ($img) {
                                $pdf->Image(
                                    '@' . $img,
                                    $px,
                                    $py,
                                    $size,
                                    $size,
                                    '',
                                    '',
                                    '',
                                    true,
                                    150,
                                    '',
                                    false,
                                    false,
                                    0,
                                    'CM'
                                );
                            } else {
                                $pdf->SetFillColor(207, 216, 220);
                                $pdf->Circle($px + $size / 2, $py + $size / 2, $size / 2, 0, 360, 'F');
                                $pdf->SetFont(self::FONT, 'B', max(5, $size * 1.4));
                                $pdf->SetXY($px, $py);
                                $u = $members[$uid];
                                $pdf->Cell($size, $size, \core_text::strtoupper(\core_text::substr($u->firstname, 0, 1) .
                                    \core_text::substr($u->lastname, 0, 1)), 0, 0, 'C', false, '', 0, false, 'T', 'M');
                            }
                            $texty = $py + $size + 0.3;
                            $texth = $y + $cellh - $gap - $texty;
                        }
                        $pdf->SetFont(self::FONT, '', min(10, max(6, $unith / 2.2)));
                        $pdf->MultiCell(
                            $cellw - 2 * $gap - 1,
                            max(3, $texth),
                            $name($uid),
                            0,
                            'C',
                            false,
                            1,
                            $x + $gap + 0.5,
                            $texty,
                            true,
                            0,
                            false,
                            true,
                            max(3, $texth),
                            'M',
                            true
                        );
                    }
                }
                $x += $cellw;
            }
            $y += $unith * $rw[$r];
        }

        // Room, goals and own rules.
        $by = 200 - 40;
        $colw = 277 / 3;
        $columns = [
            [get_string('js_room', 'sociogram'), array_filter([
                $info['room'] . ($info['version'] !== '' ? ' · ' . $info['version'] : ''),
                get_string('js_board', 'sociogram') . ': ' . get_string('js_board_' . $board, 'sociogram'),
            ])],
            [get_string('js_goals', 'sociogram'), $plan['goaltexts'] ?: [get_string('js_noanswersseating', 'sociogram')]],
            [get_string('js_rules', 'sociogram'), $plan['ruletexts'] ?: [get_string('js_norules', 'sociogram')]],
        ];
        foreach ($columns as $i => [$head, $lines]) {
            $pdf->SetXY(10 + $i * $colw, $by);
            $pdf->SetFont(self::FONT, 'B', 9);
            $pdf->Cell($colw - 4, 5, $head, 0, 2);
            $pdf->SetFont(self::FONT, '', 8);
            $text = implode("\n", array_map(fn($l) => '• ' . $l, array_slice($lines, 0, 9)));
            $pdf->MultiCell(
                $colw - 4,
                34,
                $text,
                0,
                'L',
                false,
                1,
                10 + $i * $colw,
                $by + 5,
                true,
                0,
                false,
                true,
                34,
                'T',
                true
            );
        }
        return $pdf;
    }

    /**
     * Positions of the students in a circle: most chosen in the middle.
     *
     * @param \stdClass $d domain result
     * @param array $names
     * @param float $cx
     * @param float $cy
     * @param float $radius
     * @return array userid => [x, y]
     */
    protected static function circle_layout(\stdClass $d, array $names, float $cx, float $cy, float $radius): array {
        $ids = array_keys($d->stats);
        $max = max(1, ...array_map(fn($s) => $s->poscount, $d->stats));
        $rings = 4;
        $byring = array_fill(0, $rings + 1, []);
        foreach ($ids as $id) {
            $ring = (int)round($rings * (1 - $d->stats[$id]->poscount / $max));
            $byring[$ring][] = $id;
        }
        // Push students outward when a ring is too full.
        for ($ring = 0; $ring < $rings; $ring++) {
            $rad = $ring == 0 ? 0 : $radius * $ring / $rings;
            $capacity = $ring == 0 ? 1 : max(1, (int)floor(2 * M_PI * $rad / 13));
            while (count($byring[$ring]) > $capacity) {
                $byring[$ring + 1][] = array_pop($byring[$ring]);
            }
        }
        $pos = [];
        foreach ($byring as $ring => $list) {
            $n = count($list);
            if (!$n) {
                continue;
            }
            usort($list, fn($a, $b) => strcmp($names[$a], $names[$b]));
            $rad = ($ring == 0 && $n == 1) ? 0 : $radius * max($ring, 0.5) / $rings;
            foreach ($list as $i => $id) {
                $angle = -M_PI / 2 + 2 * M_PI * $i / $n + $ring * 0.35;
                $pos[$id] = [$cx + $rad * cos($angle), $cy + $rad * sin($angle)];
            }
        }
        return $pos;
    }

    /**
     * Group overview: sociogram on page one, numbers and signals on page two.
     *
     * @param array $info ['activity', 'group', 'round', 'domain']
     * @param analysis $an
     * @param \stdClass $d domain result
     * @param \stdClass[] $members
     * @param array $signals result of signals::compute
     * @return \pdf
     */
    public static function group(array $info, analysis $an, \stdClass $d, array $members, array $signals): \pdf {
        $title = get_string('results', 'sociogram') . ' — ' . $info['group'];
        $pdf = self::document('L', $title);
        self::heading($pdf, $title, $info['activity'] . ' · ' . $info['round'] . ' · ' . get_string('domain', 'sociogram') .
            ': ' . $info['domain'] . ' · ' . userdate(time(), get_string('strftimedate', 'langconfig')));
        $names = analysis::short_names($members);

        $cx = 105;
        $cy = 112;
        $radius = 80;
        $pos = self::circle_layout($d, $names, $cx, $cy, $radius);
        $pdf->SetDrawColor(230, 230, 230);
        $pdf->SetLineWidth(0.2);
        for ($i = 1; $i <= 4; $i++) {
            $pdf->Circle($cx, $cy, $radius * $i / 4, 0, 360, 'D');
        }
        $node = 3.2;
        $edge = function (array $a, array $b, array $style, bool $arrow) use ($pdf, $node) {
            $dx = $b[0] - $a[0];
            $dy = $b[1] - $a[1];
            $len = sqrt($dx * $dx + $dy * $dy);
            if ($len < 2 * $node + 0.5) {
                return;
            }
            $ux = $dx / $len;
            $uy = $dy / $len;
            $x1 = $a[0] + $ux * $node;
            $y1 = $a[1] + $uy * $node;
            $x2 = $b[0] - $ux * ($node + 0.3);
            $y2 = $b[1] - $uy * ($node + 0.3);
            $pdf->Line($x1, $y1, $x2, $y2, $style);
            if ($arrow) {
                $size = 1.8;
                $pdf->Polygon(
                    [$x2, $y2,
                    $x2 - $ux * $size * 1.6 - $uy * $size * 0.6, $y2 - $uy * $size * 1.6 + $ux * $size * 0.6,
                    $x2 - $ux * $size * 1.6 + $uy * $size * 0.6, $y2 - $uy * $size * 1.6 - $ux * $size * 0.6],
                    'F',
                    [],
                    $style['color']
                );
            }
        };
        foreach ($d->neg as $from => $tos) {
            foreach ($tos as $to => $w) {
                if (isset($pos[$from], $pos[$to])) {
                    $edge($pos[$from], $pos[$to], ['width' => 0.3, 'color' => [211, 47, 47], 'dash' => '1.5,1'], true);
                }
            }
        }
        foreach ($d->pos as $from => $tos) {
            foreach ($tos as $to => $w) {
                if (!isset($pos[$from], $pos[$to])) {
                    continue;
                }
                $mutual = isset($d->pos[$to][$from]);
                if ($mutual && $from > $to) {
                    continue;
                }
                $edge(
                    $pos[$from],
                    $pos[$to],
                    ['width' => $mutual ? 0.8 : 0.3, 'color' => [21, 101, 192], 'dash' => 0],
                    !$mutual
                );
            }
        }
        $pdf->SetLineStyle(['width' => 0.3, 'color' => [255, 255, 255], 'dash' => 0]);
        foreach ($pos as $id => [$x, $y]) {
            $pdf->Circle($x, $y, $node, 0, 360, 'DF', [], self::STATUSCOLOURS[$d->status[$id]] ?? [120, 144, 156]);
            $pdf->SetFont(self::FONT, '', 7);
            $pdf->SetXY($x - 14, $y + $node + 0.2);
            $pdf->Cell(28, 3, $names[$id], 0, 0, 'C');
        }

        // Legend.
        $lx = 205;
        $ly = 40;
        $pdf->SetFont(self::FONT, 'B', 9);
        $pdf->SetXY($lx, $ly);
        $pdf->Cell(80, 5, get_string('legend', 'sociogram'), 0, 1);
        $ly += 7;
        $pdf->SetFont(self::FONT, '', 8);
        $lines = [
            [['width' => 0.8, 'color' => [21, 101, 192], 'dash' => 0], get_string('legend_mutual', 'sociogram')],
            [['width' => 0.3, 'color' => [21, 101, 192], 'dash' => 0], get_string('legend_positive', 'sociogram')],
        ];
        if ($d->hasnegative) {
            $lines[] = [['width' => 0.3, 'color' => [211, 47, 47], 'dash' => '1.5,1'],
                get_string('legend_negative', 'sociogram')];
        }
        foreach ($lines as [$style, $text]) {
            $pdf->Line($lx, $ly + 2, $lx + 10, $ly + 2, $style);
            $pdf->SetXY($lx + 12, $ly);
            $pdf->Cell(70, 4, $text, 0, 1);
            $ly += 6;
        }
        $pdf->SetLineStyle(['width' => 0.2, 'color' => [255, 255, 255], 'dash' => 0]);
        foreach (self::STATUSCOLOURS as $st => $col) {
            if ($st === 'unknown' || (!$d->hasnegative && in_array($st, ['rejected', 'controversial']))) {
                continue;
            }
            $pdf->Circle($lx + 5, $ly + 2, 2, 0, 360, 'F', [], $col);
            $pdf->SetXY($lx + 12, $ly);
            $pdf->Cell(70, 4, get_string('status_' . $st, 'sociogram'), 0, 1);
            $ly += 6;
        }
        $pdf->SetXY($lx, $ly + 2);
        $pdf->SetFont(self::FONT, 'I', 8);
        $pdf->MultiCell(80, 4, get_string('pdfcirclehelp', 'sociogram'), 0, 'L');

        // Page two: numbers per student.
        $pdf->AddPage('L');
        self::heading($pdf, get_string('pdfnumbers', 'sociogram'), $info['group'] . ' · ' . $info['round']);
        $order = array_keys($members);
        usort($order, fn($a, $b) => strcmp($names[$a], $names[$b]));
        $html = '<table border="0.3" cellpadding="3"><thead><tr style="background-color:#eceff1;font-weight:bold;">' .
            '<th width="20%">' . get_string('student', 'sociogram') . '</th>' .
            '<th width="13%">' . get_string('statusheading', 'sociogram') . '</th>' .
            '<th width="8%" align="center">+</th>' .
            ($d->hasnegative ? '<th width="8%" align="center">&minus;</th>' : '') .
            '<th width="9%" align="center">' . get_string('pdfmutual', 'sociogram') . '</th>' .
            '<th width="' . ($d->hasnegative ? 42 : 50) . '%">' . get_string('signals', 'sociogram') . '</th></tr></thead><tbody>';
        foreach ($order as $uid) {
            $s = $d->stats[$uid];
            $sig = implode('<br>', array_map(fn($x) => s($x['text']), $signals[$uid] ?? []));
            $html .= '<tr nobr="true"><td width="20%">' . s(fullname($members[$uid])) . '</td>' .
                '<td width="13%">' . get_string('status_' . $d->status[$uid], 'sociogram') . '</td>' .
                '<td width="8%" align="center">' . $s->poscount . '</td>' .
                ($d->hasnegative ? '<td width="8%" align="center">' . $s->negcount . '</td>' : '') .
                '<td width="9%" align="center">' . $s->mutualpos . '</td>' .
                '<td width="' . ($d->hasnegative ? 42 : 50) . '%">' . $sig . '</td></tr>';
        }
        $html .= '</tbody></table>';
        $pdf->SetFont(self::FONT, '', 8.5);
        $pdf->writeHTML($html, true, false, true, false, '');
        $pdf->SetFont(self::FONT, 'I', 7.5);
        $pdf->MultiCell(0, 4, get_string('signalsdisclaimer', 'sociogram'), 0, 'L');
        return $pdf;
    }

    /**
     * One page about one student, for a meeting about the student or with the parents.
     *
     * @param array $info ['activity', 'group', 'round', 'prevround']
     * @param analysis $an
     * @param \stdClass $d domain 'all' of this measurement
     * @param \stdClass|null $prev domain 'all' of the previous measurement
     * @param \stdClass[] $members
     * @param int $uid
     * @param array $signals signals of this student
     * @param bool $withnames show the names of classmates
     * @return \pdf
     */
    public static function student(
        array $info,
        analysis $an,
        \stdClass $d,
        ?\stdClass $prev,
        array $members,
        int $uid,
        array $signals,
        bool $withnames
    ): \pdf {
        $title = get_string('pdfstudenttitle', 'sociogram', fullname($members[$uid]));
        $pdf = self::document('P', $title);
        self::heading($pdf, $title, $info['activity'] . ' · ' . $info['group'] . ' · ' . $info['round'] . ' · ' .
            userdate(time(), get_string('strftimedate', 'langconfig')));
        $names = array_map(fn($u) => fullname($u), $members);
        $s = $d->stats[$uid];
        $submitted = in_array($uid, $an->get_submitted());

        $row = fn($label, $value) => '<tr><td width="60%">' . $label . '</td><td width="40%"><b>' . $value . '</b></td></tr>';
        $html = '<h3>' . get_string('pdfsummary', 'sociogram') . '</h3><table cellpadding="2">';
        $st = $d->status[$uid];
        $help = $st !== 'unknown' ? ' <span style="color:#666;font-weight:normal;">(' .
            get_string('statushelp_' . $st, 'sociogram') . ')</span>' : '';
        $html .= $row(get_string('statusheading', 'sociogram'), get_string('status_' . $st, 'sociogram') . $help);
        $html .= $row(get_string('pdfposreceived', 'sociogram'), $s->poscount .
            ($prev && isset($prev->stats[$uid]) ? ' (' . get_string(
                'pdfbefore',
                'sociogram',
                ['round' => s($info['prevround']), 'n' => $prev->stats[$uid]->poscount]
            ) . ')' : ''));
        if ($d->hasnegative) {
            $html .= $row(get_string('pdfnegreceived', 'sociogram'), $s->negcount .
                ($prev && isset($prev->stats[$uid]) ? ' (' . get_string(
                    'pdfbefore',
                    'sociogram',
                    ['round' => s($info['prevround']), 'n' => $prev->stats[$uid]->negcount]
                ) . ')' : ''));
        }
        $html .= $row(get_string('pdfmutualfull', 'sociogram'), $s->mutualpos);
        $html .= $row(get_string('pdfanswered', 'sociogram'), $submitted ? get_string('yes') : get_string('no'));
        $html .= '</table>';

        $html .= '<h3>' . get_string('signals', 'sociogram') . '</h3>';
        if ($signals) {
            $html .= '<ul>' . implode('', array_map(fn($x) => '<li>' . s($x['text']) . '</li>', $signals)) . '</ul>';
        } else {
            $html .= '<p>' . get_string('nosignalsstudent', 'sociogram') . '</p>';
        }

        $html .= '<h3>' . get_string('pdfperquestion', 'sociogram') . '</h3>';
        $html .= '<table border="0.3" cellpadding="3"><thead><tr style="background-color:#eceff1;font-weight:bold;">' .
            '<th width="40%">' . get_string('question', 'sociogram') . '</th>' .
            '<th width="30%">' . get_string('chose', 'sociogram') . '</th>' .
            '<th width="30%">' . get_string('chosenby', 'sociogram') . '</th></tr></thead><tbody>';
        $choices = $an->get_choices();
        foreach ($an->get_questions() as $q) {
            $chose = array_keys($choices[$q->id][$uid] ?? []);
            $by = [];
            foreach ($choices[$q->id] ?? [] as $from => $tos) {
                if (isset($tos[$uid])) {
                    $by[] = $from;
                }
            }
            $list = function (array $ids) use ($names, $withnames): string {
                if (!$ids) {
                    return '—';
                }
                if (!$withnames) {
                    return get_string(count($ids) == 1 ? 'pdfclassmate' : 'pdfclassmates', 'sociogram', count($ids));
                }
                return implode(', ', array_map(fn($id) => s($names[$id]), $ids));
            };
            $html .= '<tr nobr="true"><td width="40%">' . s($q->questiontext) . '</td><td width="30%">' . $list($chose) .
                '</td><td width="30%">' . $list($by) . '</td></tr>';
        }
        $html .= '</tbody></table>';
        if (!$withnames) {
            $html .= '<p style="color:#666;font-size:8pt;">' . get_string('pdfnonames', 'sociogram') . '</p>';
        }
        $html .= '<p style="color:#666;font-size:8pt;">' . get_string('signalsdisclaimer', 'sociogram') . '</p>';
        $pdf->SetFont(self::FONT, '', 10);
        $pdf->writeHTML($html, true, false, true, false, '');
        return $pdf;
    }
}
