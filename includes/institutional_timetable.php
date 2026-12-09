<?php
/**
 * EduSync Institutional Timetable Matrix Template
 * 1:1 authentic replication of University / Departmental Time Table matrices
 */

function renderInstitutionalTimetable(array $options = [], bool $return = false) {
    if ($return) {
        ob_start();
    }
    $mode = $options['mode'] ?? 'official';
    $dynamicEntries = $options['dynamic_entries'] ?? [];
    
    // Header attributes
    $className   = $options['class_name']   ?? 'B.E(CSE)';
    $semester    = $options['semester']     ?? 'VII';
    $batch       = $options['batch']        ?? 'B Batch';
    $dateRange   = $options['date_range']   ?? '[From 22.07.2026 to Semester End]';
    $hall        = $options['hall']         ?? 'Hall -';
    $place       = $options['place']        ?? 'Main Campus';
    $date        = $options['date']         ?? '21.07.2026';
    $headTitle   = $options['head_title']   ?? 'Head of Department';
    $department  = $options['department']   ?? 'Dept. of Computer Science & Engineering';

    $sheetId = $options['sheet_id'] ?? ('it-sheet-' . bin2hex(random_bytes(4)));
    $isDynamic = ($mode === 'dynamic' && !empty($dynamicEntries));
    ?>

    <div class="institutional-sheet-wrapper">
        <div class="institutional-sheet" id="<?= $sheetId ?>">
            
            <!-- Document Heading -->
            <div class="it-title">Time Table</div>

            <!-- Subheading Meta Row -->
            <div class="it-meta-row">
                <div class="it-meta-left">
                    <div>Class &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <?= htmlspecialchars($className) ?></div>
                    <div>Semester &nbsp;: <?= htmlspecialchars($semester) ?></div>
                </div>
                <div class="it-meta-center">
                    <div class="fw-bold"><?= htmlspecialchars($batch) ?></div>
                    <div><?= htmlspecialchars($dateRange) ?></div>
                </div>
                <div class="it-meta-right">
                    <div><?= htmlspecialchars($hall) ?></div>
                </div>
            </div>

            <!-- Main Timetable Grid -->
            <div class="table-responsive" style="overflow-x: auto;">
                <table class="it-grid-table">
                    <thead>
                        <tr>
                            <th class="it-day-col">Days</th>
                            <th class="it-time-col">08.30<br>to<br>09.30</th>
                            <th class="it-time-col">09.30<br>to<br>10.30</th>
                            <th class="it-time-col">10.40<br>to<br>11.40</th>
                            <th class="it-time-col">11.40<br>to<br>12.40</th>
                            <th class="it-lunch-col">12.40<br>to<br>01.30</th>
                            <th class="it-time-col">01.30<br>to<br>02.30</th>
                            <th class="it-time-col">02.30<br>to<br>03.30</th>
                            <th class="it-time-col">03.30<br>to<br>04.30</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$isDynamic): ?>
                            <!-- MONDAY -->
                            <tr>
                                <td class="it-day-col">Monday</td>
                                <td class="it-cell"></td>
                                <td class="it-cell" data-slot="A" data-code="22ETHS701">
                                    <span class="it-slot-code">A</span>
                                    <span class="it-slot-room">(2316)</span>
                                </td>
                                <td class="it-cell" data-slot="C" data-code="22CSPE703">
                                    <span class="it-slot-code">C</span>
                                    <span class="it-slot-room">(2215)</span>
                                </td>
                                <td class="it-cell" data-slot="B" data-code="22CSPC702">
                                    <span class="it-slot-code">B</span>
                                    <span class="it-slot-room">(2215)</span>
                                </td>
                                <!-- Continuous Lunch Column spanning 5 days -->
                                <td rowspan="5" class="it-lunch-col">
                                    <div class="it-lunch-vertical">
                                        <span>L</span>
                                        <span>U</span>
                                        <span>N</span>
                                        <span>C</span>
                                        <span>H</span>
                                    </div>
                                </td>
                                <!-- Afternoon G Lab spanning 3 columns -->
                                <td colspan="3" class="it-cell it-colspan-block" data-slot="G" data-code="22CSCP706">
                                    <span class="it-slot-code">G</span>
                                </td>
                            </tr>

                            <!-- TUESDAY -->
                            <tr>
                                <td class="it-day-col">Tuesday</td>
                                <!-- 08.30 to 10.30 merged box -->
                                <td colspan="2" class="it-cell"></td>
                                <td class="it-cell" data-slot="B" data-code="22CSPC702">
                                    <span class="it-slot-code">B</span>
                                    <span class="it-slot-room">(2317)</span>
                                </td>
                                <td class="it-cell" data-slot="C" data-code="22CSPE703">
                                    <span class="it-slot-code">C</span>
                                    <span class="it-slot-room">(2213)</span>
                                </td>
                                <!-- Lunch handled by rowspan -->
                                <td class="it-cell" data-slot="A" data-code="22ETHS701">
                                    <span class="it-slot-code">A</span>
                                    <span class="it-slot-room">(2211)</span>
                                </td>
                                <td class="it-cell" data-slot="D" data-code="22CSPE704">
                                    <span class="it-slot-code">D</span>
                                    <span class="it-slot-room">(2211)</span>
                                </td>
                                <td class="it-cell"></td>
                            </tr>

                            <!-- WEDNESDAY -->
                            <tr>
                                <td class="it-day-col">Wednesday</td>
                                <td class="it-cell"></td>
                                <td class="it-cell" data-slot="C" data-code="22CSPE703">
                                    <span class="it-slot-code">C</span>
                                    <span class="it-slot-room">(2211)</span>
                                </td>
                                <td class="it-cell" data-slot="E" data-code="22CSOE705">
                                    <span class="it-slot-code">E</span>
                                    <span class="it-slot-room">(2214)</span>
                                </td>
                                <td class="it-cell" data-slot="B" data-code="22CSPC702">
                                    <span class="it-slot-code">B</span>
                                    <span class="it-slot-room">(2214)</span>
                                </td>
                                <!-- Lunch handled by rowspan -->
                                <!-- 01.30 to 03.30 merged box -->
                                <td colspan="2" class="it-cell"></td>
                                <td class="it-cell"></td>
                            </tr>

                            <!-- THURSDAY -->
                            <tr>
                                <td class="it-day-col">Thursday</td>
                                <td class="it-cell"></td>
                                <td class="it-cell" data-slot="E" data-code="22CSOE705">
                                    <span class="it-slot-code">E</span>
                                    <span class="it-slot-room">(2213)</span>
                                </td>
                                <td class="it-cell" data-slot="D" data-code="22CSPE704">
                                    <span class="it-slot-code">D</span>
                                    <span class="it-slot-room">(2213)</span>
                                </td>
                                <td class="it-cell" data-slot="A" data-code="22ETHS701">
                                    <span class="it-slot-code">A</span>
                                    <span class="it-slot-room">(2213)</span>
                                </td>
                                <!-- Lunch handled by rowspan -->
                                <!-- Afternoon P&T spanning 3 columns -->
                                <td colspan="3" class="it-cell it-colspan-block" data-slot="PT" data-code="P & T">
                                    <span class="it-slot-code">P&amp;T</span>
                                </td>
                            </tr>

                            <!-- FRIDAY -->
                            <tr>
                                <td class="it-day-col">Friday</td>
                                <!-- 08.30 to 10.30 merged box -->
                                <td colspan="2" class="it-cell"></td>
                                <td class="it-cell" data-slot="D" data-code="22CSPE704">
                                    <span class="it-slot-code">D</span>
                                    <span class="it-slot-room">(2318)</span>
                                </td>
                                <td class="it-cell" data-slot="E" data-code="22CSOE705">
                                    <span class="it-slot-code">E</span>
                                    <span class="it-slot-room">(2318)</span>
                                </td>
                                <!-- Lunch handled by rowspan -->
                                <!-- 01.30 to 04.30 three distinct empty period slots matching university sheet -->
                                <td class="it-cell"></td>
                                <td class="it-cell"></td>
                                <td class="it-cell"></td>
                            </tr>
                        <?php else: ?>
                            <!-- Dynamic rendering from database entries -->
                            <?php
                            $lunchLetters = ['Monday' => 'L', 'Tuesday' => 'U', 'Wednesday' => 'N', 'Thursday' => 'C', 'Friday' => 'H'];
                            $dayOrder = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
                            $grouped = [];
                            foreach ($dayOrder as $d) $grouped[$d] = [];
                            foreach ($dynamicEntries as $e) {
                                if (isset($grouped[$e['day_of_week']])) $grouped[$e['day_of_week']][] = $e;
                            }

                            // Pre-compute dynamic slot mappings
                            $subMap = [];
                            $letters = ['A','B','C','D','E','F','G','H'];
                            $idx = 0;
                            foreach ($dynamicEntries as $de) {
                                $c = $de['subject_code'];
                                if (!isset($subMap[$c])) {
                                    if ($c === 'P & T' || strpos($c, 'P&T') !== false || strpos($c, 'Placement') !== false) {
                                        $slot = 'PT';
                                        $slotDisplay = 'P&T';
                                    } elseif ($c === '22CSCP706') {
                                        $slot = 'G';
                                        $slotDisplay = 'G';
                                    } elseif ($c === '22ETHS701') {
                                        $slot = 'A';
                                        $slotDisplay = 'A';
                                    } elseif ($c === '22CSPC702') {
                                        $slot = 'B';
                                        $slotDisplay = 'B';
                                    } elseif ($c === '22CSPE703') {
                                        $slot = 'C';
                                        $slotDisplay = 'C';
                                    } elseif ($c === '22CSPE704') {
                                        $slot = 'D';
                                        $slotDisplay = 'D';
                                    } elseif ($c === '22CSOE705') {
                                        $slot = 'E';
                                        $slotDisplay = 'E';
                                    } elseif ($c === '22ETIT707') {
                                        $slot = 'H';
                                        $slotDisplay = 'H';
                                    } else {
                                        $slot = $letters[$idx % count($letters)];
                                        $slotDisplay = $slot;
                                        $idx++;
                                    }
                                    $subMap[$c] = [
                                        'slot' => $slot,
                                        'slot_display' => $slotDisplay,
                                        'code' => $c,
                                        'name' => $de['subject_name'],
                                        'faculty' => $de['faculty_name'] ?? ''
                                    ];
                                }
                            }

                            $firstDay = true;
                            ?>
                            <?php foreach ($dayOrder as $d): ?>
                                <tr>
                                    <td class="it-day-col"><?= $d ?></td>
                                    <?php
                                    $p1 = null; $p2 = null; $p3 = null; $p4 = null; $pAfter = null; $p5 = null; $p6 = null; $p7 = null;
                                    foreach ($grouped[$d] as $ent) {
                                        $s = substr($ent['start_time'], 0, 5);
                                        $e = substr($ent['end_time'], 0, 5);
                                        $durMins = (strtotime($ent['end_time']) - strtotime($ent['start_time'])) / 60;
                                        $roomLabel = $ent['room_number'] ?? '';
                                        if (!empty($options['is_faculty_view']) && !empty($ent['section_name'])) {
                                            $roomLabel = $ent['section_name'] . ($roomLabel ? ' / ' . $roomLabel : '');
                                        }

                                        $cellInfo = [
                                            'code' => $ent['subject_code'],
                                            'name' => $ent['subject_name'],
                                            'room' => $roomLabel,
                                            'slot' => $subMap[$ent['subject_code']]['slot'] ?? 'A',
                                            'slot_display' => $subMap[$ent['subject_code']]['slot_display'] ?? 'A'
                                        ];

                                        $pn = (int)($ent['period_number'] ?? 0);
                                        // Afternoon block spanning 3 slots (e.g. 13:30 to 16:30, duration >= 120 mins)
                                        if ($s >= '13:00' && $durMins >= 120) {
                                            $pAfter = $cellInfo;
                                        } elseif (($s >= '08:00' && $s < '09:20') || $pn === 1) {
                                            $p1 = $cellInfo;
                                        } elseif (($s >= '09:20' && $s < '10:30') || $pn === 2) {
                                            $p2 = $cellInfo;
                                        } elseif (($s >= '10:30' && $s < '11:40') || $pn === 3) {
                                            $p3 = $cellInfo;
                                        } elseif (($s >= '11:40' && $s < '13:00') || $pn === 4) {
                                            $p4 = $cellInfo;
                                        } elseif (($s >= '13:00' && $s < '14:20') || $pn === 6) {
                                            $p5 = $cellInfo;
                                        } elseif (($s >= '14:20' && $s < '15:25') || $pn === 7) {
                                            $p6 = $cellInfo;
                                        } elseif ($s >= '15:25' || $pn === 8) {
                                            $p7 = $cellInfo;
                                        }
                                    }
                                    ?>
                                    <!-- Periods 1 & 2 (08.30 to 10.30) -->
                                    <?php if ($p1 === null && $p2 === null && ($d === 'Tuesday' || $d === 'Friday')): ?>
                                        <td colspan="2" class="it-cell"></td>
                                    <?php else: ?>
                                        <td class="it-cell" data-slot="<?= $p1['slot'] ?? '' ?>" data-code="<?= $p1['code'] ?? '' ?>">
                                            <?php if ($p1): ?>
                                                <span class="it-slot-code"><?= htmlspecialchars($p1['slot_display']) ?></span>
                                                <?php if (!empty($p1['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p1['room']) ?>)</span><?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="it-cell" data-slot="<?= $p2['slot'] ?? '' ?>" data-code="<?= $p2['code'] ?? '' ?>">
                                            <?php if ($p2): ?>
                                                <span class="it-slot-code"><?= htmlspecialchars($p2['slot_display']) ?></span>
                                                <?php if (!empty($p2['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p2['room']) ?>)</span><?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>

                                    <!-- Periods 3 & 4 (10.40 to 12.40) -->
                                    <td class="it-cell" data-slot="<?= $p3['slot'] ?? '' ?>" data-code="<?= $p3['code'] ?? '' ?>">
                                        <?php if ($p3): ?>
                                            <span class="it-slot-code"><?= htmlspecialchars($p3['slot_display']) ?></span>
                                            <?php if (!empty($p3['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p3['room']) ?>)</span><?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="it-cell" data-slot="<?= $p4['slot'] ?? '' ?>" data-code="<?= $p4['code'] ?? '' ?>">
                                        <?php if ($p4): ?>
                                            <span class="it-slot-code"><?= htmlspecialchars($p4['slot_display']) ?></span>
                                            <?php if (!empty($p4['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p4['room']) ?>)</span><?php endif; ?>
                                        <?php endif; ?>
                                    </td>

                                    <!-- Lunch (Continuous Rowspan) -->
                                    <?php if ($firstDay): $firstDay = false; ?>
                                        <td rowspan="5" class="it-lunch-col">
                                            <div class="it-lunch-vertical">
                                                <span>L</span><span>U</span><span>N</span><span>C</span><span>H</span>
                                            </div>
                                        </td>
                                    <?php endif; ?>

                                    <!-- Periods 5, 6, 7 (01.30 to 04.30) -->
                                    <?php if ($pAfter): ?>
                                        <td colspan="3" class="it-cell it-colspan-block" data-slot="<?= $pAfter['slot'] ?>" data-code="<?= $pAfter['code'] ?>">
                                            <span class="it-slot-code"><?= htmlspecialchars($pAfter['slot_display']) ?></span>
                                        </td>
                                    <?php elseif ($p5 === null && $p6 === null && $d === 'Wednesday'): ?>
                                        <td colspan="2" class="it-cell"></td>
                                        <td class="it-cell" data-slot="<?= $p7['slot'] ?? '' ?>" data-code="<?= $p7['code'] ?? '' ?>">
                                            <?php if ($p7): ?>
                                                <span class="it-slot-code"><?= htmlspecialchars($p7['slot_display']) ?></span>
                                                <?php if (!empty($p7['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p7['room']) ?>)</span><?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php else: ?>
                                        <td class="it-cell" data-slot="<?= $p5['slot'] ?? '' ?>" data-code="<?= $p5['code'] ?? '' ?>">
                                            <?php if ($p5): ?>
                                                <span class="it-slot-code"><?= htmlspecialchars($p5['slot_display']) ?></span>
                                                <?php if (!empty($p5['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p5['room']) ?>)</span><?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="it-cell" data-slot="<?= $p6['slot'] ?? '' ?>" data-code="<?= $p6['code'] ?? '' ?>">
                                            <?php if ($p6): ?>
                                                <span class="it-slot-code"><?= htmlspecialchars($p6['slot_display']) ?></span>
                                                <?php if (!empty($p6['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p6['room']) ?>)</span><?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="it-cell" data-slot="<?= $p7['slot'] ?? '' ?>" data-code="<?= $p7['code'] ?? '' ?>">
                                            <?php if ($p7): ?>
                                                <span class="it-slot-code"><?= htmlspecialchars($p7['slot_display']) ?></span>
                                                <?php if (!empty($p7['room'])): ?><span class="it-slot-room">(<?= htmlspecialchars($p7['room']) ?>)</span><?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Sign-off Row -->
            <div class="it-signoff-row">
                <div class="it-signoff-left">
                    <div>Place &nbsp;&nbsp;&nbsp;&nbsp;: <?= htmlspecialchars($place) ?></div>
                    <div>Date &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: <?= htmlspecialchars($date) ?></div>
                </div>
                <div class="it-signoff-right">
                    <!-- Authentic Black Ink Cursive Signature -->
                    <div class="it-signature-img">
                        <svg width="150" height="38" viewBox="0 0 150 38" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M14 26C19 16 26 8 33 7C38 6 42 12 39 18C36 24 30 28 27 28C23 28 21 23 25 15C30 6 38 2 43 11C47 18 51 25 58 23C63 21 66 14 72 15C76 16 80 22 86 20C91 18 94 13 102 14C110 16 120 14 134 10" stroke="#000000" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M40 22C58 23 90 22 136 17" stroke="#000000" stroke-width="1.8" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <div><?= htmlspecialchars($headTitle) ?></div>
                    <div><?= htmlspecialchars($department) ?></div>
                </div>
            </div>

            <!-- Course Allocation Legend Table -->
            <div class="table-responsive">
                <table class="it-legend-table">
                    <tbody>
                        <?php if (!$isDynamic): ?>
                            <!-- Row 1: A -->
                            <tr class="it-legend-row" data-slot="A" data-code="22ETHS701">
                                <td class="it-legend-slot">A</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-code">22ETHS701</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">Engineering Ethics [Dr.G.Ramachandran]</td>
                            </tr>
                            <!-- Row 2: B -->
                            <tr class="it-legend-row" data-slot="B" data-code="22CSPC702">
                                <td class="it-legend-slot">B</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-code">22CSPC702</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">Embedded Systems and Internet of Things (IoT) [Dr.R.Priya]</td>
                            </tr>
                            <!-- Row 3: C -->
                            <tr class="it-legend-row" data-slot="C" data-code="22CSPE703">
                                <td class="it-legend-slot">C</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-code">22CSPE703</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">Professional Elective - VI [Data Mining] [Dr.P.Dhanalakshmi]</td>
                            </tr>
                            <!-- Row 4: D -->
                            <tr class="it-legend-row" data-slot="D" data-code="22CSPE704">
                                <td class="it-legend-slot">D</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-code">22CSPE704</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">Professional Elective - VII [Open Source Programming] [Dr.L.R.Sudha]</td>
                            </tr>
                            <!-- Row 5: E -->
                            <tr class="it-legend-row" data-slot="E" data-code="22CSOE705">
                                <td class="it-legend-slot">E</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-code">22CSOE705</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">Open Elective - III [E - Commerce] [Dr.P.Sudhakar]</td>
                            </tr>
                            <!-- Row 6: G -->
                            <tr class="it-legend-row" data-slot="G" data-code="22CSCP706">
                                <td class="it-legend-slot">G</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-code">22CSCP706</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">
                                    Embedded Systems and Internet of Things (IoT) Lab [IoT Lab]<br>
                                    [Dr.GP(I/C),Dr.SS]
                                </td>
                            </tr>
                            <!-- Row 7: H -->
                            <tr class="it-legend-row" data-slot="H" data-code="22ETIT707">
                                <td class="it-legend-slot">H</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-code">22ETIT707</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">Industrial Training / Rural Internship / Innovation / Entrepreneurship</td>
                            </tr>
                            <!-- Row 8: P & T -->
                            <tr class="it-legend-row" data-slot="PT" data-code="P & T">
                                <td class="it-legend-slot"></td>
                                <td class="it-legend-dash"></td>
                                <td class="it-legend-code">P &amp; T</td>
                                <td class="it-legend-dash">-</td>
                                <td class="it-legend-title">
                                    Placement and Training [Phoenix'99 Hall]<br>
                                    [Dr.P.Dhanalakshmi &amp; Dr.S.Mohan]
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($subMap as $item): ?>
                                <tr class="it-legend-row" data-slot="<?= htmlspecialchars($item['slot']) ?>" data-code="<?= htmlspecialchars($item['code']) ?>">
                                    <td class="it-legend-slot"><?= htmlspecialchars($item['slot_display'] ?? $item['slot']) ?></td>
                                    <td class="it-legend-dash">-</td>
                                    <td class="it-legend-code"><?= htmlspecialchars($item['code']) ?></td>
                                    <td class="it-legend-dash">-</td>
                                    <td class="it-legend-title">
                                        <?= htmlspecialchars($item['name']) ?>
                                        <?php if (!empty($item['faculty'])): ?>[<?= htmlspecialchars($item['faculty']) ?>]<?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </div>
    </div>

    <!-- Interactive Highlight Script Scoped to Sheet -->
    <script>
    (function() {
        function initSheetEvents() {
            const sheet = document.getElementById('<?= $sheetId ?>');
            if (!sheet) return;
            const cells = sheet.querySelectorAll('.it-cell');
            const legendRows = sheet.querySelectorAll('.it-legend-row');

            function highlightSlot(slot, code) {
                if (!slot && !code) return;
                cells.forEach(c => {
                    if ((slot && c.dataset.slot === slot) || (code && c.dataset.code === code)) {
                        c.classList.add('it-highlighted');
                    } else {
                        c.classList.remove('it-highlighted');
                    }
                });
                legendRows.forEach(r => {
                    if ((slot && r.dataset.slot === slot) || (code && r.dataset.code === code)) {
                        r.classList.add('it-highlighted');
                    } else {
                        r.classList.remove('it-highlighted');
                    }
                });
            }

            function clearHighlight() {
                cells.forEach(c => c.classList.remove('it-highlighted'));
                legendRows.forEach(r => r.classList.remove('it-highlighted'));
            }

            cells.forEach(c => {
                c.addEventListener('mouseenter', function() {
                    highlightSlot(this.dataset.slot, this.dataset.code);
                });
                c.addEventListener('mouseleave', clearHighlight);
            });

            legendRows.forEach(r => {
                r.addEventListener('mouseenter', function() {
                    highlightSlot(this.dataset.slot, this.dataset.code);
                });
                r.addEventListener('mouseleave', clearHighlight);
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initSheetEvents);
        } else {
            initSheetEvents();
        }
    })();
    </script>
    <?php
    if ($return) {
        return ob_get_clean();
    }
}
