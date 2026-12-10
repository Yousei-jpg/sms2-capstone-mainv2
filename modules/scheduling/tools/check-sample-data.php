<?php
/**
 * Checks that the front-end sample data in includes/page-data.php is consistent:
 * every conflict it lists is a real clash between its rows, and no clash is
 * missing from the list. Run from the project folder:
 *
 *     php modules/scheduling/tools/check-sample-data.php
 *
 * Exit code 0 = consistent. Not used by any page. Keep it in the back-end phase:
 * tools/check-db-source.php compares the database sources with this sample.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/page-data.php';

$errors = [];
$found = [];   // detected conflicts: "type|key" => description
$err = static function (string $m) use (&$errors): void { $errors[] = $m; };

$rows = schedScheduleRows();
$sections = schedSectionRows();
$subjects = schedSubjects();
$teachers = schedTeachers();
$curriculum = schedCurriculum();
$blocks = schedTimeBlocks();

// 1. Time blocks: no two active blocks overlap on a shared day.
foreach ($blocks as $i => $x) {
    foreach (array_slice($blocks, $i + 1) as $y) {
        if (!$x['is_active'] || !$y['is_active'] || !array_intersect($x['days'], $y['days'])) {
            continue;
        }
        if (schedMinutes($x['start_time']) < schedMinutes($y['end_time']) && schedMinutes($y['start_time']) < schedMinutes($x['end_time'])) {
            $err("Time blocks {$x['label']} and {$y['label']} overlap");
        }
    }
}

// 2. Each row is well formed.
foreach ($rows as $id => $r) {
    $b = schedTimeBlockByLabel($r['block']);
    $room = schedRoomByCode($r['room']);
    $s = $sections[$r['section']] ?? null;
    $t = $teachers[$r['teacher_id']] ?? null;
    $sub = $subjects[$r['subject']] ?? null;
    if (!$b || !$b['is_active']) { $err("Row $id: block {$r['block']} missing or inactive"); continue; }
    if (!$room) { $err("Row $id: room {$r['room']} missing"); continue; }
    if (!$s) { $err("Row $id: section {$r['section']} missing"); continue; }
    if (!$t) { $err("Row $id: teacher missing"); continue; }
    if (!$sub) { $err("Row $id: subject missing"); continue; }
    if (!in_array($r['subject'], $curriculum[$s['program']][$s['year_level']] ?? [], true)) {
        $err("Row $id: {$r['subject']} is not in the {$s['program']} year {$s['year_level']} curriculum");
    }
    if (!in_array($r['subject'], $t['subjects'], true)) {
        $err("Row $id: {$t['name']} is not qualified for {$r['subject']}");
    }
    if ($room['room_type'] !== $sub['room_type']) {
        $found["room_type_mismatch|$id"] = "Row $id room type";
    }
    if ($room['capacity'] < $s['max_students']) {
        $found["room_capacity|$id"] = "Row $id over capacity";
    }
    if ($room['status'] !== 'available') {
        $found["room_unavailable|$id"] = "Row $id uses closed room {$room['code']}";
    }
    $hours = count($b['days']) * (schedMinutes($b['end_time']) - schedMinutes($b['start_time'])) / 60;
    if (abs($hours - $sub['hours']) > 0.01) {
        $err("Row $id: block {$r['block']} gives {$hours} h a week, {$r['subject']} needs {$sub['hours']} h");
    }
    $isPe = $sub['kind'] === 'PE';
    if ($isPe !== ($b['block_type'] === 'pe_nstp')) {
        $err("Row $id: PE subject / PE block mismatch");
    }
    if (in_array($s['status'], ['submitted', 'approved', 'returned'], true)) {
        // checked per section below
    }
}

// 3. Overlaps between rows.
$ids = array_keys($rows);
foreach ($ids as $i => $a) {
    foreach (array_slice($ids, $i + 1) as $bId) {
        $x = $rows[$a];
        $y = $rows[$bId];
        if (!array_intersect($x['days'], $y['days'])) { continue; }
        if (!(schedMinutes($x['start']) < schedMinutes($y['end']) && schedMinutes($y['start']) < schedMinutes($x['end']))) { continue; }
        $pair = min($a, $bId) . '-' . max($a, $bId);
        if ($x['teacher_id'] === $y['teacher_id']) { $found["teacher_overlap|$pair"] = "Teacher overlap rows $pair"; }
        if ($x['room'] === $y['room']) { $found["room_overlap|$pair"] = "Room overlap rows $pair"; }
        if ($x['section'] === $y['section']) { $found["section_overlap|$pair"] = "Section overlap rows $pair"; }
    }
}

// 4. Availability and load.
$coverKind = static function (array $teacher, int $day, int $s, int $e): array {
    // Returns the kinds met by each 15-minute step of the meeting ('none' = outside every slot).
    $kinds = [];
    for ($m = $s; $m < $e; $m += 15) {
        $k = 'none';
        foreach ($teacher['availability'] as [$days, $from, $to, $kind]) {
            if (in_array($day, $days, true) && schedMinutes($from) <= $m && $m < schedMinutes($to)) {
                $k = $kind;
            }
        }
        $kinds[$k] = true;
    }
    return array_keys($kinds);
};
foreach ($rows as $id => $r) {
    $t = $teachers[$r['teacher_id']];
    if (!$t['availability']) { continue; }
    foreach ($r['days'] as $d) {
        $kinds = $coverKind($t, $d, schedMinutes($r['start']), schedMinutes($r['end']));
        if (in_array('none', $kinds, true) || in_array('unavailable', $kinds, true)) {
            $found["faculty_unavailable|$id"] = "Row $id outside {$t['name']}'s availability";
        }
        if (in_array('prefer_not', $kinds, true)) {
            $found["outside_preferred_hours|$id"] = "Row $id in {$t['name']}'s 'prefer not' hours";
        }
    }
}
foreach ($teachers as $tid => $t) {
    $sampleUnits = 0;
    foreach ($rows as $r) { if ($r['teacher_id'] === $tid) { $sampleUnits += $r['units']; } }
    if ($sampleUnits > $t['load_units']) {
        $err("{$t['name']}: sample rows hold $sampleUnits units, more than the load of {$t['load_units']}");
    }
    if ($t['load_units'] > $t['max_units']) {
        $found["load_limit|t$tid"] = "{$t['name']} over the unit limit";
    }
}

// 5. Long gaps within a section's day.
foreach (array_keys($sections) as $code) {
    for ($d = 1; $d <= 6; $d++) {
        $day = schedRowsOn($d, null, null, $code);
        for ($k = 1; $k < count($day); $k++) {
            $gap = (schedMinutes($day[$k]['start']) - schedMinutes($day[$k - 1]['end'])) / 60;
            if ($gap >= SCHED_LONG_GAP_HOURS) {
                $found["long_section_gap|$code"] = "$code waits {$gap} h on day $d";
            }
        }
    }
}

// 6. Compare with the listed conflicts.
$listed = [];
foreach (schedConflicts() as $c) {
    $key = match ($c['type']) {
        'teacher_overlap', 'room_overlap', 'section_overlap' => $c['type'] . '|' . min($c['entry_id'], $c['other_entry_id']) . '-' . max($c['entry_id'], $c['other_entry_id']),
        'load_limit' => 'load_limit|t' . $c['teacher_id'],
        'long_section_gap' => 'long_section_gap|' . $c['row']['section'],
        default => $c['type'] . '|' . $c['entry_id'],
    };
    $listed[$key] = true;
    if (!isset($found[$key])) { $err("Listed conflict #{$c['id']} ({$c['type']}) is not a real clash"); }
    if ($c['type'] === 'load_limit' && $rows[$c['entry_id']]['teacher_id'] !== $c['teacher_id']) {
        $err("Conflict #{$c['id']}: entry row belongs to another teacher");
    }
}
foreach ($found as $key => $desc) {
    if (!isset($listed[$key])) { $err("Clash not listed in schedConflictRows(): $desc"); }
}

// 6b. The server's conflict check (includes/conflict-check.php, used by Run Check Now and every
//     save in the back end) finds exactly the same conflicts as the rules above.
require_once __DIR__ . '/../includes/conflict-check.php';
$server = schedFindConflicts(schedCheckDataSample());
foreach (array_diff_key($server, $found) as $key => $f) { $err("The server's conflict check finds $key ({$f['detail']}); these rules do not"); }
foreach (array_diff_key($found, $server) as $key => $desc) { $err("The server's conflict check misses $key: $desc"); }
foreach ($server as $key => $f) {
    $ids = [$f['entry_id'], $f['other_entry_id']];
    sort($ids);
    if (in_array($f['type'], SCHED_PAIR_CONFLICTS, true) && $key !== $f['type'] . '|' . implode('-', $ids)) {
        $err("The server's conflict check gives $key to the wrong rows");
    }
}
// The edges of two rules, on a copy of the sample: a gap of exactly SCHED_LONG_GAP_HOURS counts,
// one minute less does not; the live check adds the new row's units to the teacher's load.
$edge = schedCheckDataSample();
$pair = null;
foreach ($edge['rows'] as $edgeAny) {
    $same = array_values(array_filter($edge['rows'], static fn(array $x): bool => $x['section'] === $edgeAny['section'] && $x['start'] !== ''));
    if (count($same) >= 2) { $pair = array_slice($same, 0, 2); break; }
}
$edge['rows'] = array_filter($edge['rows'], static fn(array $x): bool => $x['section'] !== $pair[0]['section']);
foreach (['14:00' => true, '13:59' => false] as $start => $expect) {
    $edge['rows'][$pair[0]['id']] = ['days' => [1], 'start' => '07:30', 'end' => '09:00'] + $pair[0];
    $edge['rows'][$pair[1]['id']] = ['days' => [1], 'start' => $start, 'end' => '15:30'] + $pair[1];
    if (isset(schedFindConflicts($edge)['long_section_gap|' . $pair[0]['section']]) !== $expect) {
        $err('The long-gap rule ' . ($expect ? 'misses' : 'flags') . ' a gap of ' . (schedMinutes($start) - schedMinutes('09:00')) . ' minutes');
    }
}
$edge = schedCheckDataSample();
$edgeRow = reset($edge['rows']);
$edgeT = $edgeRow['teacher_id'] ?? array_key_first($edge['teachers']);
$edgeCand = ['section' => $edgeRow['section'], 'subject' => $edgeRow['subject'], 'units' => 3.0, 'students' => $edgeRow['students'],
             'teacher_id' => $edgeT, 'room' => $edgeRow['room'], 'block' => $edgeRow['block']];
foreach (['3' => 'ok', '2' => 'hard'] as $spare => $expect) {
    $edge['teachers'][$edgeT]['load_units'] = $edge['teachers'][$edgeT]['max_units'] - (float) $spare;
    $line = array_values(array_filter(schedCheckCandidate($edge, $edgeCand, $edgeRow['id'], null), static fn(array $l): bool => $l[0] === 'Teacher load'))[0];
    if ($line[1] !== $expect) { $err("The live check gives the teacher load '{$line[1]}' with $spare units to spare for a 3-unit row (expected $expect)"); }
}

// 7. Sections that were submitted, returned or approved have every subject scheduled.
foreach (schedSections() as $s) {
    if (in_array($s['status'], ['submitted', 'returned', 'approved'], true) && $s['stats']['filled'] !== $s['stats']['total']) {
        $err("{$s['code']} is {$s['status']} but has {$s['stats']['filled']} of {$s['stats']['total']} subjects scheduled");
    }
    if ($s['status'] === 'approved' && $s['stats']['hard'] > 0) { $err("{$s['code']} is approved with hard conflicts"); }
    if ($s['status'] === 'not_started' && $s['stats']['filled'] > 0) { $err("{$s['code']} is not started but has rows"); }
}

// 8. Suggested fixes and the Auto-Assign proposal do not clash with other rows.
$clashes = static function (array $cand, array $skipIds) use ($rows, $teachers, $coverKind): array {
    $out = [];
    foreach ($rows as $id => $r) {
        if (in_array($id, $skipIds, true) || !array_intersect($r['days'], $cand['days'])) { continue; }
        if (!(schedMinutes($r['start']) < schedMinutes($cand['end']) && schedMinutes($cand['start']) < schedMinutes($r['end']))) { continue; }
        if ($r['teacher_id'] === $cand['teacher_id']) { $out[] = "teacher with row $id"; }
        if ($r['room'] === $cand['room']) { $out[] = "room with row $id"; }
        if ($r['section'] === $cand['section']) { $out[] = "section with row $id"; }
    }
    $t = $teachers[$cand['teacher_id']];
    if ($t['availability']) {
        foreach ($cand['days'] as $d) {
            $k = $coverKind($t, $d, schedMinutes($cand['start']), schedMinutes($cand['end']));
            if (in_array('none', $k, true) || in_array('unavailable', $k, true)) { $out[] = 'teacher not available'; }
            if (in_array('prefer_not', $k, true)) { $out[] = 'soft:prefer not'; }
        }
    }
    if (schedRoomByCode($cand['room'])['status'] !== 'available') { $out[] = 'room closed'; }
    return $out;
};
foreach (schedConflicts() as $c) {
    foreach ($c['fixes'] as $f) {
        $cand = $rows[$f['entry_id']];
        if ($f['change'] === 'teacher') { $cand['teacher_id'] = $f['to']; }
        if ($f['change'] === 'room') { $cand['room'] = $f['to']; }
        if ($f['change'] === 'block') { $b = schedTimeBlockByLabel($f['to']); $cand['days'] = $b['days']; $cand['start'] = $b['start_time']; $cand['end'] = $b['end_time']; }
        $problems = $clashes($cand, [$f['entry_id']]);
        $over = $f['change'] === 'teacher' && $teachers[$cand['teacher_id']]['load_units'] + $cand['units'] > $teachers[$cand['teacher_id']]['max_units'];
        if ($f['result'] === 'ok' && ($problems || $over)) { $err("Fix for conflict #{$c['id']} ({$f['label']}) is not clean: " . implode(', ', $problems) . ($over ? ' over limit' : '')); }
        if ($f['result'] === 'warn' && !$over) { $err("Fix for conflict #{$c['id']} is marked over limit but is not"); }
    }
}
$proposal = schedAutoAssignProposal();
$extra = [];
foreach ($proposal['rows'] as [$sec, $sub, $tid, $room, $block, $result]) {
    $b = schedTimeBlockByLabel($block);
    $cand = ['section' => $sec, 'teacher_id' => $tid, 'room' => $room, 'days' => $b['days'], 'start' => $b['start_time'], 'end' => $b['end_time']];
    if ($result === 'locked') {
        $match = array_filter($rows, static fn(array $r): bool => $r['section'] === $sec && $r['subject'] === $sub && $r['is_locked']);
        if (!$match) { $err("Proposal: $sec $sub is shown as locked but no locked row exists"); }
        continue;
    }
    $problems = $clashes($cand, []);
    foreach ($extra as $e) {
        if (array_intersect($e['days'], $cand['days']) && schedMinutes($e['start']) < schedMinutes($cand['end']) && schedMinutes($cand['start']) < schedMinutes($e['end'])
            && ($e['teacher_id'] === $tid || $e['room'] === $room || $e['section'] === $sec)) {
            $problems[] = 'clash inside the proposal';
        }
    }
    $hard = array_filter($problems, static fn(string $p): bool => !str_starts_with($p, 'soft:'));
    $soft = count($problems) - count($hard);
    if ($hard) { $err("Proposal $sec $sub: " . implode(', ', $hard)); }
    if (($result === 'soft') !== ($soft > 0)) { $err("Proposal $sec $sub: marked '$result' but soft check says " . ($soft ? 'soft' : 'clean')); }
    $extra[] = $cand;
}

// 9. Special class requests: no clash with weekly rows or with each other; open room; teacher available.
// Drafts may still clash (Staff fixes them before submitting); they are checked by the form only.
$specials = array_values(array_filter(schedSpecialClasses(), static fn(array $sc): bool => $sc['status'] !== 'draft'));
foreach (schedSpecialClasses() as $sc) {
    if (!isset(SCHED_SPECIAL_KINDS[$sc['kind']])) { $err("Special class {$sc['title']}: unknown kind {$sc['kind']}"); }
    if (!isset($subjects[$sc['subject']])) { $err("Special class {$sc['title']}: subject {$sc['subject']} missing"); }
    if ($sc['status'] !== 'draft' && !$sc['submitted_at']) { $err("Special class {$sc['title']} is {$sc['status']} without a submitted time"); }
    if ($sc['status'] === 'draft' && $sc['submitted_at']) { $err("Special class {$sc['title']} is a draft with a submitted time"); }
}
foreach ($specials as $i => $sc) {
    $live = schedSpecialClassCheck($sc, $sc['id']);
    if ($live['hard'] > 0) {
        $msgs = array_column(array_filter($live['lines'], static fn(array $l): bool => $l['status'] === 'hard'), 'text');
        $err("Special class {$sc['title']} is {$sc['status']} but its live check is hard: " . implode('; ', $msgs));
    }
    $cand = ['section' => '-sc-' . $sc['id'], 'teacher_id' => $sc['teacher_id'], 'room' => $sc['room'],
             'days' => $sc['days'], 'start' => $sc['start'], 'end' => $sc['end']];
    $b = schedTimeBlockByLabel((string) $sc['block']);
    if (!$b || !$b['is_active']) { $err("Special class {$sc['title']}: block {$sc['block']} missing or inactive"); continue; }
    if ($sc['date'] !== null && !in_array((int) date('N', strtotime($sc['date'])), $b['days'], true)) {
        $err("Special class {$sc['title']}: {$sc['date']} is not a day of block {$sc['block']}");
    }
    if (isset($sections[$sc['group']])) { $cand['section'] = $sc['group']; }   // a make-up class must fit its section's week
    $hard = array_filter($clashes($cand, []), static fn(string $p): bool => !str_starts_with($p, 'soft:'));
    if ($hard) { $err("Special class {$sc['title']}: " . implode(', ', $hard)); }
    if (!isset($teachers[$sc['teacher_id']])) { $err("Special class {$sc['title']}: teacher missing"); }
    foreach (array_slice($specials, $i + 1) as $o) {
        $sameDay = ($sc['date'] === null || $o['date'] === null || $sc['date'] === $o['date']) && array_intersect($sc['days'], $o['days']);
        if ($sameDay && schedMinutes($sc['start']) < schedMinutes($o['end']) && schedMinutes($o['start']) < schedMinutes($sc['end'])
            && ($sc['room'] === $o['room'] || $sc['teacher_id'] === $o['teacher_id'])) {
            $err("Special classes {$sc['title']} and {$o['title']} clash");
        }
    }
}

// 10. Review items agree with section states.
foreach (schedReviewItems() as $it) {
    if ($it['kind'] === 'section' && in_array($it['status'], ['submitted', 'returned', 'approved'], true) && !$it['submitted_at']) {
        $err("{$it['code']} is {$it['status']} but has no submitted time");
    }
    if (in_array($it['status'], ['returned', 'approved'], true) && !$it['reviewed_by']) {
        $err("{$it['title']} is {$it['status']} but has no reviewer");
    }
    if ($it['status'] === 'returned' && !$it['review_comment']) {
        $err("{$it['title']} is returned without a comment");
    }
}

// 11. Faculty self-service data.
$termRow = schedCurrentTerm();
foreach (schedFacultyDutyRows() as $tid => $duties) {
    if (!isset($teachers[$tid])) { $err("Duty for missing teacher $tid"); continue; }
    foreach ($duties as [$days, $from, $to, $label]) {
        $slot = ['days' => $days, 'start' => $from, 'end' => $to];
        foreach ($rows as $id => $r) {
            if ($r['teacher_id'] === $tid && array_intersect($r['days'], $days)
                && schedMinutes($r['start']) < schedMinutes($to) && schedMinutes($from) < schedMinutes($r['end'])) {
                $err("Row $id is on {$teachers[$tid]['name']}'s '$label' duty");
            }
        }
    }
}
foreach (schedAbsenceRows() as $aid => $a) {
    if (!isset($teachers[$a['teacher_id']])) { $err("Absence $aid: teacher missing"); continue; }
    if ($a['date'] > $a['date_to']) { $err("Absence $aid ends before it starts"); }
    if ($a['date'] < $termRow['classes_start'] || $a['date_to'] > $termRow['classes_end']) { $err("Absence $aid is outside the term's classes"); }
    foreach ($a['substitutes'] as $key => $subId) {
        [$date, $rowId] = array_pad(explode(':', (string) $key, 2), 2, '');
        $r = $rows[(int) $rowId] ?? null;
        if (!$r || $r['teacher_id'] !== $a['teacher_id']) { $err("Absence $aid: substitute for a row that is not the teacher's ($key)"); continue; }
        if ($date < $a['date'] || $date > $a['date_to'] || !in_array((int) date('N', strtotime($date)), $r['days'], true)) {
            $err("Absence $aid: row $rowId does not meet on $date");
        }
        if (!isset($teachers[$subId])) { $err("Absence $aid: substitute teacher missing"); continue; }
        [$free, $why] = schedTeacherFreeOn($subId, $date, $r['start'], $r['end'], $date . ':' . $rowId);
        if (!$free) { $err("Absence $aid: substitute {$teachers[$subId]['name']} for $key is not free ($why)"); }
    }
}
foreach (schedAbsences() as $aid => $a) {
    if (!$a['classes']) { $err("Absence $aid affects no class"); }
    foreach ($a['classes'] as $c) {
        foreach (schedSubstituteSuggestions($a, $c, 20) as $sug) {
            [$free] = schedTeacherFreeOn($sug['teacher_id'], $c['date'], $c['start'], $c['end'], $c['key']);
            if (!$free || $sug['teacher_id'] === $a['teacher_id']) { $err("Absence $aid: suggested {$sug['name']} is not free for {$c['key']}"); }
        }
    }
}

// 12. Exam timetable of the latest job: no section, room or proctor clash; every written class placed.
$job = schedExamJob();
if ($job) {
    $tt = schedExamTimetable($job['settings']);
    if ($tt['unplaced']) { $err('Exam timetable: not placed: ' . implode(', ', $tt['unplaced'])); }
    $seen = [];
    $perDay = [];
    $expected = [];
    foreach ($rows as $r) {
        if (!in_array($subjects[$r['subject']]['kind'], ['PE', 'NSTP'], true)) { $expected[$r['section'] . '|' . $r['subject']] = true; }
    }
    $rooms = array_column(schedRooms(), null, 'code');
    foreach ($tt['exams'] as $ex) {
        if ($ex['date'] < $tt['period']['from'] || $ex['date'] > $tt['period']['to'] || date('N', strtotime($ex['date'])) === '7') { $err("Exam {$ex['subject']} is outside the exam days"); }
        foreach ($ex['sittings'] as $st) {
            $slot = $ex['date'] . '|' . $ex['slot'];
            foreach (['section' => $st['section'], 'room' => $st['room'], 'proctor' => $st['proctor_id']] as $what => $v) {
                if (isset($seen["$what|$v|$slot"])) { $err("Exam clash: $what $v twice at $slot"); }
                $seen["$what|$v|$slot"] = true;
            }
            $perDay[$st['section'] . '|' . $ex['date']] = ($perDay[$st['section'] . '|' . $ex['date']] ?? 0) + 1;
            if ($rooms[$st['room']]['capacity'] < $sections[$st['section']]['max_students']) { $err("Exam {$ex['subject']} {$st['section']}: room too small"); }
            if (!schedRoomOpenOn($rooms[$st['room']], $ex['date'])) { $err("Exam {$ex['subject']} {$st['section']}: room closed"); }
            unset($expected[$st['section'] . '|' . $ex['subject']]);
        }
    }
    foreach ($perDay as $k => $n) { if ($n > $job['settings']['max_per_day']) { $err("Exam: $k has $n exams in a day"); } }
    if ($expected) { $err('Exam timetable misses: ' . implode(', ', array_keys($expected))); }
}

// 13. Cloning: the new sections of the last clone have no rows; review rows name real programs.
$clone = schedLastClone();
if ($clone) {
    foreach ($clone['new_sections'] as $code) {
        if (!isset($sections[$code])) { $err("Clone: new section $code missing"); continue; }
        if ($sections[$code]['status'] !== 'not_started') { $err("Clone: new section $code is {$sections[$code]['status']}, not 'not started'"); }
    }
    $preview = schedClonePreview($clone['from_term_id']);
    if (!$preview) { $err('Clone: source term has no preview'); }
}
foreach (schedTerms() as $t) {
    $pv = schedClonePreview($t['id']);
    if (!$pv) { continue; }
    foreach ($pv['review'] as $rv) {
        if (!isset(schedPrograms()[$rv['program']])) { $err("Clone review row for unknown program {$rv['program']}"); }
    }
}

// 14. Super Admin dashboard: nothing happened after now; availability matches the teachers.
foreach (schedSectionRows() as $code => $s) {
    if ($s['submitted_at'] && $s['submitted_at'] > schedNow()) { $err("$code submitted in the future"); }
}
foreach (schedFailedSignIns() as $f) {
    if ($f['at'] > schedNow()) { $err('Failed sign-in in the future'); }
}
foreach (schedAvailabilitySubmissionRows() as $tid => $sub) {
    if (!isset($teachers[$tid])) { $err("Availability submission for missing teacher $tid"); continue; }
    if (!$teachers[$tid]['availability']) { $err("{$teachers[$tid]['name']} has a submission but no availability hours"); }
    foreach ($sub['preferred_subjects'] as $code) {
        if (!isset($subjects[$code])) { $err("{$teachers[$tid]['name']}: preferred subject $code does not exist"); }
    }
    if (!isset(SCHED_LOAD_PREFERENCES[$sub['load_preference']])) { $err("{$teachers[$tid]['name']}: unknown load preference"); }
}
foreach ($teachers as $tid => $t) {
    if ($t['availability'] && !isset(schedAvailabilitySubmissionRows()[$tid])) { $err("{$t['name']} has availability hours but no submission"); }
}

// 15. Admin Dashboard v2 (P01): sign-ins, audit counts and AI models.
$signIns = schedSignInsPerDay();
if (count($signIns) !== 14 || array_key_last($signIns) !== schedToday()) { $err('Sign-ins per day must be the 14 days ending today'); }
foreach ($signIns as $d => $n) {
    if ($n < 0) { $err("Negative sign-ins on $d"); }
}
foreach (schedAuditCountsByRole() as $role => $n) {
    if (!array_key_exists($role, schedAccountCounts())) { $err("Audit counts for unknown role $role"); }
    if ($n < 0) { $err("Negative audit count for $role"); }
}
$fs = schedFailedSignInSummary();
if ($fs['top_locked'] && $fs['top_attempts'] < 5) { $err('A locked account needs 5 failed sign-ins'); }
foreach (schedAiModels() as $key => $m) {
    if (!in_array($m['metric'], ['off_by', 'top3', 'auc'], true)) { $err("AI model $key: unknown metric"); }
    if ($m['status'] === 'active' && !schedAiModelBeatsRule($m)) { $err("AI model $key is active but does not beat its rule"); }
    if ($m['rows'] < 100) { $err("AI model $key was trained on fewer than 100 rows (training needs at least 100)"); }
}

// 16. AI Model Training (P26): details agree with the model list, tests back the scores.
$aiDetails = schedAiModelDetails();
foreach (schedAiModels() as $key => $m) {
    $d = $aiDetails[$key] ?? null;
    if (!$d) { $err("AI model $key has no details"); continue; }
    if (array_sum($d['drivers']) !== 100) { $err("AI model $key: drivers add to " . array_sum($d['drivers']) . '%, not 100%'); }
    $act = array_values(array_filter($d['versions'], static fn(array $v): bool => $v['status'] === 'active'));
    if (count($act) !== 1) { $err("AI model $key needs exactly one active version"); }
    elseif ($act[0]['version'] !== $m['version'] || (float) $act[0]['score'] !== (float) $m['score']) { $err("AI model $key: active version or score differs from the model list"); }
    $nums = array_column($d['versions'], 'version');
    if (count($nums) !== count(array_unique($nums))) { $err("AI model $key: duplicate versions"); }
    $sorted = $nums; rsort($sorted);
    if ($nums !== $sorted) { $err("AI model $key: versions must be newest first"); }
    foreach ($d['versions'] as $v) {
        if ($v['trained_at'] > schedToday()) { $err("AI model $key v{$v['version']} trained in the future"); }
        if (!in_array($v['status'], ['active', 'candidate', 'previous', 'retired'], true)) { $err("AI model $key v{$v['version']}: unknown status"); }
    }
    if ($key === 'demand') {
        $sum = schedAiDemandTestSummary($d['test']);
        if ($sum['model'] !== (float) $m['score'] || $sum['rule'] !== (float) $m['rule_score']) { $err("Demand test table gives {$sum['model']} vs {$sum['rule']}, the model list says {$m['score']} vs {$m['rule_score']}"); }
        foreach ($d['test'] as $r) {
            if (!isset(schedPrograms()[$r['program']])) { $err("Demand test row for unknown program {$r['program']}"); }
        }
    } else {
        $head = $d['test'][0];
        if ((float) $head['model'] !== (float) $m['score'] || (float) $head['rule'] !== (float) $m['rule_score']) { $err("AI model $key: first test measure differs from the model list score"); }
        foreach ($d['test'] as $r) {
            if (str_starts_with($r['label'], 'Largest share') && $r['model'] > SCHED_AI_FAIR_SHARE_MAX) { $err("AI model $key fails the fairness check ({$r['model']}%)"); }
        }
    }
    if ($m['status'] === 'active' && !array_filter($d['train']['data'], static fn(int $rows): bool => $rows >= SCHED_AI_MIN_ROWS)) { $err("AI model $key has no training data with enough rows"); }
}
foreach (schedAiTrainingJobs() as $job) {
    $d = $aiDetails[$job['model']] ?? null;
    if (!$d) { $err("Training job #{$job['job_id']} for unknown model {$job['model']}"); continue; }
    if ($job['finished_at'] > schedNow() || $job['started_at'] > $job['finished_at']) { $err("Training job #{$job['job_id']}: times are wrong"); }
    $cand = array_values(array_filter($d['versions'], static fn(array $v): bool => $v['version'] === $job['version']));
    if (!$cand) { $err("Training job #{$job['job_id']}: v{$job['version']} is not in the versions"); continue; }
    if ($job['decision'] === null && $cand[0]['status'] !== 'candidate') { $err("Training job #{$job['job_id']}: undecided version must be a candidate"); }
    $m = schedAiModels()[$job['model']];
    if ((float) $job['measures'][0]['active'] !== (float) $m['score'] || (float) $job['measures'][0]['rule'] !== (float) $m['rule_score']
        || (float) $job['measures'][0]['new'] !== (float) $cand[0]['score']) { $err("Training job #{$job['job_id']}: scores differ from the model and its versions"); }
    foreach ($d['test'] as $i => $r) {
        if (isset($job['measures'][$i]) && $job['measures'][$i]['label'] === $r['label'] && (float) $job['measures'][$i]['active'] !== (float) $r['model']) { $err("Training job #{$job['job_id']}: '{$r['label']}' for the active version differs from the test table"); }
    }
    if ($job['fair_share'] !== end($job['measures'])['new']) { $err("Training job #{$job['job_id']}: fair share differs from the largest-share measure"); }
}
$solverIds = array_merge([schedAutoAssignProposal()['job_id'] ?? 0, schedExamJob()['job_id'] ?? 0], array_column(schedAiTrainingJobs(), 'job_id'));
if (count($solverIds) !== count(array_unique($solverIds))) { $err('Solver and training jobs share a job number (they are one table)'); }

// 17. Overview, Admin dashboard (P07): room use history, heatmap and the section forecast.
$termsById = array_column(schedTerms(), null, 'id');
$weekHours = schedRoomWeekHours();
foreach (schedRoomUseHistory() as $tid => $h) {
    if (($termsById[$tid]['status'] ?? '') !== 'closed') { $err("Room use history for term $tid, which is not a closed term"); }
    foreach ($h['groups'] as $g => [$booked, $open]) {
        if ($booked < 0 || $booked > $open) { $err("Term $tid $g: booked hours outside 0..open hours"); }
        if (fmod($open, $weekHours) != 0.0) { $err("Term $tid $g: open hours are not whole rooms of $weekHours h"); }
    }
}
$cloneSrc = schedCloneSource(1);
if ($cloneSrc && (schedRoomUseHistory()[1]['sections'] ?? -1) !== array_sum(array_column($cloneSrc['programs'], 0))) { $err('Room use history term 1: sections differ from the cloning source'); }
$fcast = schedSectionForecast();
$lastT = $termsById[$fcast['same_term_last_year']] ?? null;
if (!$lastT || $lastT['semester'] !== $fcast['term']['semester']
    || (int) substr($lastT['academic_year'], 0, 4) !== (int) substr($fcast['term']['academic_year'], 0, 4) - 1) { $err('Forecast: same term last year is not the same semester one year earlier'); }
$demandTest = schedAiModelDetails()['demand']['test'] ?? [];
if ((schedRoomUseHistory()[$fcast['same_term_last_year']]['sections'] ?? -1) !== array_sum(array_column($demandTest, 'actual'))) { $err('Sections of the same term last year differ from the demand test actuals'); }
if ((schedAiModels()[$fcast['model']]['status'] ?? '') !== 'active') { $err('The section forecast comes from a model that is not active'); }
foreach ($fcast['programs'] as $prog => [$p, $lo, $hi]) {
    if (!isset(schedPrograms()[$prog])) { $err("Forecast for unknown program $prog"); }
    if (!($lo <= $p && $p <= $hi) || $lo < 0) { $err("Forecast for $prog: predicted outside its range"); }
}
$heat = schedRoomHeatmap();
foreach ($heat['cells'] as $d => $byHour) {
    foreach ($byHour as $h => $codes) {
        if (count($codes) > $heat['open_rooms']) { $err("Heatmap day $d hour $h: more rooms booked than open"); }
    }
}
$useNow = schedRoomUseNow();
if (abs(array_sum(array_column($useNow['groups'], 'booked')) - $useNow['all']['booked']) > 0.001) { $err('Room use: groups do not add up to all rooms'); }
$cellHours = 0;
foreach ($heat['cells'] as $byHour) { foreach ($byHour as $codes) { $cellHours += count($codes); } }
if ($cellHours < $useNow['all']['booked']) { $err('Heatmap shows fewer room-hours than the booked hours'); }

// 18. Overview, Staff dashboard (P07): return risk, return reasons and teacher suggestions.
$risk = schedReturnRiskScores();
$openHard = [];
foreach (schedConflicts() as $c) {
    if ($c['status'] === 'open' && $c['severity'] === 'hard' && isset($c['row']['section'])) { $openHard[$c['row']['section']] = true; }
}
foreach ($sections as $code => $s) {
    $needs = in_array($s['status'], ['draft', 'returned', 'submitted'], true);
    if ($needs && !isset($risk[$code])) { $err("Return risk: $code ({$s['status']}) has no score"); }
    if (!$needs && isset($risk[$code])) { $err("Return risk: $code ({$s['status']}) should not have a score"); }
    if (isset($openHard[$code], $risk[$code]) && $risk[$code] < SCHED_RISK_MEDIUM) { $err("Return risk: $code has an open hard conflict but scores below Medium"); }
    if ($s['return_reason'] !== null && !isset(SCHED_RETURN_REASONS[$s['return_reason']])) { $err("$code: unknown return reason {$s['return_reason']}"); }
    if ($s['status'] === 'returned' && ($s['return_reason'] === null || ($s['review_comment'] ?? '') === '')) { $err("$code is returned without a reason and a comment"); }
    if ($s['status'] !== 'returned' && $s['return_reason'] !== null) { $err("$code has a return reason but is not returned"); }
}
foreach ($risk as $code => $pct) {
    if (!isset($sections[$code])) { $err("Return risk for unknown section $code"); }
    if ($pct < 0 || $pct > 100) { $err("Return risk for $code is outside 0-100"); }
}
$rstats = schedReturnStats();
if ($rstats['reviewed'] !== schedAiModels()['return_risk']['rows']) { $err('Return stats: reviewed sections differ from the return-risk model rows'); }
if (array_sum($rstats['reasons']) !== $rstats['returned'] || array_diff_key($rstats['reasons'], SCHED_RETURN_REASONS)) { $err('Return stats: reasons do not add up to the returns or use unknown keys'); }
$emptyRows = [];
foreach (schedUnassignedRows() as $u) { $emptyRows[$u['section'] . '|' . $u['subject']] = true; }
foreach (schedTeacherSuggestions() as $g) {
    $where = "Teacher suggestion {$g['section']} {$g['subject']}";
    if (!isset($emptyRows[$g['section'] . '|' . $g['subject']])) { $err("$where: not an empty row"); }
    if (($sections[$g['section']]['status'] ?? '') !== 'draft') { $err("$where: section is not a draft"); }
    $prev = 101;
    foreach ($g['candidates'] as [$tid, $match, $termsTaught]) {
        $t = $teachers[$tid] ?? null;
        if (!$t) { $err("$where: unknown teacher $tid"); continue; }
        if (!in_array($g['subject'], $t['subjects'], true)) { $err("$where: {$t['name']} is not qualified"); }
        if ($t['load_units'] + ($subjects[$g['subject']]['units'] ?? 0) > $t['max_units']) { $err("$where: {$t['name']} would pass the unit limit"); }
        if ($match < 0 || $match > 100 || $match > $prev || $termsTaught < 0) { $err("$where: match % out of range or not best first"); }
        $prev = $match;
    }
}

// 19. Overview, Academic Officer dashboard (P07): teacher match, review flow, load and conflict groups.
$best = schedTeacherMatchBest();
foreach (schedUnassignedRows() as $u) {
    if (!array_key_exists($u['subject'], $best)) { $err("Teacher match: empty row {$u['section']} {$u['subject']} has no score"); }
}
foreach ($best as $sub => $m) {
    if (!isset($subjects[$sub])) { $err("Teacher match for unknown subject $sub"); continue; }
    $fits = array_filter($teachers, static fn(array $t): bool => in_array($sub, $t['subjects'], true) && $t['load_units'] + $subjects[$sub]['units'] <= $t['max_units']);
    if (($m === null) !== !$fits) { $err("Teacher match $sub: " . ($m === null ? 'no candidate, but a qualified teacher fits' : 'scored, but no qualified teacher fits')); }
    if ($m !== null && ($m < 0 || $m > 100)) { $err("Teacher match $sub is outside 0-100"); }
}
foreach (schedTeacherSuggestions() as $g) {
    if (($g['candidates'][0][1] ?? null) !== ($best[$g['subject']] ?? null)) { $err("Teacher suggestion {$g['section']} {$g['subject']}: top match differs from the best match of the row"); }
}
$cov = schedTeacherMatchCoverage();
if ($cov['strong'] + $cov['fair'] + $cov['weak'] + $cov['none'] !== count(schedUnassignedRows())) { $err('Teacher match coverage does not add up to the empty rows'); }
$flow = schedReviewFlow();
$lastFlow = end($flow);
$waitingNow = count(array_filter(schedReviewItems(), static fn(array $i): bool => $i['status'] === 'submitted'));
if ($lastFlow['submitted'] - $lastFlow['reviewed'] !== $waitingNow) { $err('Review flow: sent minus reviewed today differs from the items waiting'); }
$groups = schedFacultyLoadGroups();
$overNow = count(array_filter($teachers, static fn(array $t): bool => $t['load_units'] > $t['max_units']));
if (array_sum(array_column($groups, 'count')) !== count($teachers)) { $err('Faculty load groups do not add up to the teachers'); }
if (array_sum(array_column(array_filter($groups, static fn(array $g): bool => $g['over']), 'count')) !== $overNow) { $err('Faculty load: the over-limit group differs from the teachers over the limit'); }
$cn = schedConflictCounts();
$byType = schedOpenConflictsByType();
foreach (['hard', 'soft'] as $sev) {
    if (array_sum(array_column(array_filter($byType, static fn(array $c): bool => $c['severity'] === $sev), 'count')) !== $cn[$sev]) { $err("Open conflicts by type: $sev total differs from the conflict counts"); }
}
$ranked = schedWaitingRanked();
if (count($ranked) !== $waitingNow) { $err('Check these first: not every waiting item is ranked'); }
$prevKey = null;
foreach ($ranked as $w) {
    $key = [$w['hard'] > 0 ? 0 : 1, $w['risk'] === null ? 1 : 0, -($w['risk'] ?? 0)];
    if ($prevKey !== null && $key < $prevKey) { $err("Check these first: {$w['key']} is out of order"); }
    $prevKey = $key;
}
if (schedReturnStats()['avg_review_days'] <= 0) { $err('Return stats: average review days must be above 0'); }

// 20. Faculty Home dashboard (P21): hours per day, load by subject and duties agree with the rows.
foreach ($teachers as $tid => $t) {
    $tRows = array_filter($rows, static fn(array $r): bool => $r['teacher_id'] === $tid);
    $weekHours = 0.0;
    foreach ($tRows as $r) { $weekHours += count($r['days']) * (schedMinutes($r['end']) - schedMinutes($r['start'])) / 60; }
    $perDay = array_sum(array_column(schedTeacherDayHours($tid), 'hours'));
    if (abs($perDay - $weekHours) > 0.001) { $err("Faculty Home: hours per day of {$t['name']} do not add up to the week"); }
    $bySub = schedTeacherLoadBySubject($tid);
    if (array_sum(array_column($bySub, 'sections')) !== count($tRows)) { $err("Faculty Home: load by subject of {$t['name']} misses a class"); }
}
$me = schedCurrentTeacherId();
if (array_sum(array_column(schedTeacherLoadBySubject($me), 'units')) !== $teachers[$me]['load_units']) {
    $err('Faculty Home: units per subject of the signed-in teacher differ from the load');
}
$duties = 0;
foreach ($teachers as $tid => $t) { $duties += schedSubstituteDutyCount($tid); }
$assigned = 0;
foreach (schedAbsences() as $a) { foreach ($a['classes'] as $c) { if ($c['substitute_id'] !== null) { $assigned++; } } }
if ($duties !== $assigned) { $err('Substitute duties do not add up to the covered classes'); }

// 21. Section Assignment Tool (P11): "Last Updated" of each section and the class lists (View Students).
$withRows = array_flip(array_column($rows, 'section'));
foreach ($sections as $code => $s) {
    $u = $s['updated_at'];
    if (($u === null) !== !isset($withRows[$code])) {
        $err("Section $code: updated_at must be set exactly when the section has rows");
    }
    if ($u !== null && ($u < (string) $s['submitted_at'] || $u < (string) $s['reviewed_at'] || $u > substr(schedNow(), 0, 16))) {
        $err("Section $code: updated_at must come after the submission and review, and not after now");
    }
}
$rosters = schedSectionStudentRows() ?? [];
if (array_keys($rosters) != array_keys($sections) || array_diff(array_keys($sections), array_keys($rosters))) {
    $err('Students: every section needs a class list, and only sections of the term');
}
$seenNo = [];
$seenName = [];
$headcount = [];
$staffNames = array_filter(array_column($sections, 'assigned_to'));
$teacherNames = array_column($teachers, 'name');
$byClass = [];
foreach ($rows as $r) {
    $byClass[$r['section'] . '|' . $r['subject']] = $r;
}
$anyClash = false;
foreach ($rosters as $code => $list) {
    if (!isset($sections[$code])) {
        continue;
    }
    if (count($list) > $sections[$code]['max_students']) {
        $err("Students: $code has more students than its maximum");
    }
    $own = $curriculum[$sections[$code]['program']][$sections[$code]['year_level']] ?? [];
    foreach ($list as $st) {
        if (!preg_match('/^\d{9}$/', $st['student_no']) || isset($seenNo[$st['student_no']])) {
            $err("Students: student number {$st['student_no']} must be 9 digits and used once");
        }
        if (isset($seenName[$st['name']]) || in_array($st['name'], $staffNames, true)) {
            $err("Students: the name {$st['name']} is used twice, or is a Staff member's");
        }
        foreach ($teacherNames as $tn) {
            if ($tn === $st['name'] || str_ends_with($tn, ' ' . $st['name'])) {
                $err("Students: {$st['name']} has a teacher's name");
            }
        }
        $seenNo[$st['student_no']] = true;
        $seenName[$st['name']] = true;
        $subs = array_column($st['takes'], 1);
        if (count($subs) !== count(array_unique($subs))) {
            $err("Students: {$st['name']} takes a subject twice");
        }
        foreach ($st['takes'] as [$sec, $sub]) {
            $cur = isset($sections[$sec]) ? ($curriculum[$sections[$sec]['program']][$sections[$sec]['year_level']] ?? []) : [];
            if (!in_array($sub, $cur, true)) {
                $err("Students: {$st['name']} takes $sub in $sec, which that section does not have");
            }
            $headcount[$sec . '|' . $sub] = ($headcount[$sec . '|' . $sub] ?? 0) + 1;
        }
        $elsewhere = array_filter($st['takes'], static fn(array $t): bool => $t[0] !== $code);
        if ($st['type'] === 'regular' && ($elsewhere || $subs !== $own)) {
            $err("Students: regular student {$st['name']} must take every subject of $code, in $code");
        }
        if ($st['type'] === 'irregular' && !$elsewhere) {
            $err("Students: irregular student {$st['name']} takes no class in another section");
        }
    }
    // The schedule check of each student, worked out again here from the rows.
    foreach (schedSectionRoster($code)['students'] as $st) {
        $mine = [];
        foreach ($st['classes'] as $c) {
            $mine[] = $byClass[$c['section'] . '|' . $c['subject']] ?? null;
        }
        $pairs = [];
        foreach ($mine as $i => $a) {
            foreach ($mine as $j => $b) {
                if ($j > $i && $a && $b && array_intersect($a['days'], $b['days'])
                    && schedMinutes($a['start']) < schedMinutes($b['end']) && schedMinutes($b['start']) < schedMinutes($a['end'])) {
                    $pairs[] = [$i, $j];
                }
            }
        }
        $unscheduled = count(array_filter($mine, static fn(?array $r): bool => $r === null));
        $want = $pairs ? 'conflict' : ($unscheduled ? 'pending' : 'ok');
        if ($pairs !== $st['clashes'] || $unscheduled !== $st['unscheduled'] || $want !== $st['check']) {
            $err("Students: the schedule check of {$st['name']} ($code) is wrong");
        }
        $anyClash = $anyClash || $pairs !== [];
    }
}
// Every class fits its room: the section's own students plus those who take it from another section.
foreach ($headcount as $key => $n) {
    $r = $byClass[$key] ?? null;
    if ($r !== null && $n > (schedRoomByCode($r['room'])['capacity'] ?? 0)) {
        $err("Students: {$r['section']} {$r['subject']} has $n students for {$r['room']}");
    }
}
if (!$anyClash) {
    $err('Students: no student has a clash, so the View Students check is never shown');
}
// 22. Teacher Schedule Mapping (P12): employee numbers, status, and the suggested teacher of each
//     subject without one (qualified, active, within the unit limit with every suggestion counted).
$tAll = schedTeachers();
$emp = array_column($tAll, 'employee_no');
if (count($emp) !== count(array_unique($emp))) {
    $err('Teachers: employee numbers repeat');
}
foreach ($tAll as $id => $t) {
    if (!preg_match('/^EMP-\d{4}$/', $t['employee_no'])) {
        $err("Teacher $id: employee number '{$t['employee_no']}' is not EMP-0000");
    }
    if (!in_array($t['status'], ['active', 'on_leave', 'inactive'], true)) {
        $err("Teacher $id: unknown status '{$t['status']}'");
    }
}
$unassigned = schedUnassignedRows();
$suggest = schedUnassignedSuggestions();
if (array_keys($suggest) !== array_map(static fn(array $r): string => $r['section'] . '|' . $r['subject'], $unassigned)) {
    $err('Suggestions: not one per subject without a teacher, in the same order');
}
$extra = [];
$aiRows = [];
foreach (schedTeacherSuggestions() as $g) {
    $aiRows[$g['section'] . '|' . $g['subject']] = $g['candidates'];
}
foreach ($suggest as $key => $g) {
    $qual = array_keys(array_filter($tAll, static fn(array $t): bool => $t['status'] === 'active' && in_array($g['subject'], $t['subjects'], true)));
    if ($g['qualified'] !== $qual) {
        $err("Suggestion $key: qualified teachers listed wrongly");
    }
    if ($g['teacher_id'] === null) {
        if ($g['reason'] === '' || $g['basis'] !== null) {
            $err("Suggestion $key: nobody suggested but no reason given");
        }
        continue;
    }
    $t = $tAll[$g['teacher_id']];
    if (!in_array($g['teacher_id'], $qual, true)) {
        $err("Suggestion $key: {$t['name']} is not an active teacher qualified for {$g['subject']}");
    }
    $extra[$g['teacher_id']] = ($extra[$g['teacher_id']] ?? 0) + $g['units'];
    if ($g['basis'] === 'ai' && !in_array($g['teacher_id'], array_column($aiRows[$key] ?? [], 0), true)) {
        $err("Suggestion $key: marked as the model's pick but the model did not rank this teacher");
    }
    if (isset($aiRows[$key]) && $g['basis'] !== 'ai') {
        $err("Suggestion $key: the model ranked this subject but its candidate was not used");
    }
}
foreach ($extra as $id => $units) {
    if ($tAll[$id]['load_units'] + $units > $tAll[$id]['max_units']) {
        $err("Suggestions: {$tAll[$id]['name']} would reach " . ($tAll[$id]['load_units'] + $units) . '/' . $tAll[$id]['max_units'] . ' units');
    }
}
// Nobody suggested only when no qualified teacher could still take the subject at the end.
foreach ($suggest as $key => $g) {
    if ($g['teacher_id'] === null) {
        foreach ($g['qualified'] as $id) {
            if ($tAll[$id]['load_units'] + ($extra[$id] ?? 0) + $g['units'] <= $tAll[$id]['max_units']) {
                $err("Suggestion $key: nobody suggested although {$tAll[$id]['name']} still has units left");
            }
        }
    }
}
if (!array_filter($suggest, static fn(array $g): bool => $g['basis'] === 'ai') || !array_filter($suggest, static fn(array $g): bool => $g['basis'] === 'rule')
    || !array_filter($suggest, static fn(array $g): bool => $g['teacher_id'] === null)) {
    $err('Suggestions: the sample should show a model pick, a rule pick and a subject nobody can take');
}

// 23. Room Availability Checker (P16): every room's state in every block time of every day agrees
// with a plain search of the rows and the special classes.
$seenStates = [];
$periods = [[SCHED_CAMPUS_OPEN, SCHED_CAMPUS_CLOSE]];
foreach (schedTimeBlocks() as $b) {
    $periods[] = [$b['start_time'], $b['end_time']];
}
$allRows = schedScheduleRows();
$specialAll = schedSpecialClasses();
for ($d = 1; $d <= 6; $d++) {
    foreach (array_unique($periods, SORT_REGULAR) as [$pf, $pt]) {
        $hit = static fn(array $x): bool => in_array($d, $x['days'], true) && $x['start'] < $pt && $pf < $x['end'];
        $states = schedRoomStatuses($d, $pf, $pt);
        if (count($states) !== count(schedRooms())) {
            $err("Room states $d $pf: not every room is listed");
        }
        foreach ($states as $r) {
            $rowsHere = array_values(array_filter($allRows, static fn(array $x): bool => $x['room'] === $r['code'] && $hit($x)));
            $weekly = array_filter($specialAll, static fn(array $x): bool => $x['room'] === $r['code'] && $x['date'] === null
                && in_array($x['status'], ['submitted', 'approved'], true) && $x['start'] !== '' && $hit($x));
            $want = match (true) {
                $r['status'] !== 'available' => 'closed',
                $rowsHere !== [] => 'occupied',
                $weekly !== [] => 'reserved',
                default => 'free',
            };
            $seenStates[$want] = true;
            if ($r['state'] !== $want) {
                $err("Room states: {$r['code']} on day $d $pf-$pt is {$r['state']}, should be $want");
            }
            if (count($r['rows']) !== count($rowsHere)) {
                $err("Room states: {$r['code']} on day $d $pf-$pt lists " . count($r['rows']) . ' rows, the rows hold ' . count($rowsHere));
            }
            if ($r['state'] === 'free' && ($r['free_from'] > $pf || $r['free_to'] < $pt)) {
                $err("Room states: {$r['code']} on day $d is free $pf-$pt but its window is {$r['free_from']}-{$r['free_to']}");
            }
            // The free window is as wide as it can be: no class inside it, a class (or campus hours) at each end.
            if ($r['state'] === 'free') {
                $dayRows = array_filter($allRows, static fn(array $x): bool => $x['room'] === $r['code'] && in_array($d, $x['days'], true));
                foreach ($dayRows as $x) {
                    if ($x['start'] < $r['free_to'] && $r['free_from'] < $x['end']) {
                        $err("Room states: {$r['code']} on day $d: the free window {$r['free_from']}-{$r['free_to']} holds a class");
                    }
                }
                if ($r['free_from'] !== SCHED_CAMPUS_OPEN && !in_array($r['free_from'], array_column($dayRows, 'end'), true)) {
                    $err("Room states: {$r['code']} on day $d: the free window starts at {$r['free_from']}, where no class ends");
                }
                if ($r['free_to'] !== SCHED_CAMPUS_CLOSE && !in_array($r['free_to'], array_column($dayRows, 'start'), true)) {
                    $err("Room states: {$r['code']} on day $d: the free window ends at {$r['free_to']}, where no class starts");
                }
            }
        }
    }
}
foreach (['free', 'occupied', 'reserved', 'closed'] as $st) {
    if (!isset($seenStates[$st])) {
        $err("Room states: the sample never shows a $st room");
    }
}

// 24. Substitute Assignment Tracker (P17): one row per class to cover; the Assign Substitute list holds
//     every other active teacher, free first, each free or not exactly as schedTeacherFreeOn() says,
//     and the suggestions are its first free teachers.
$subAbsences = schedAbsences();
$subRows = schedSubstituteClassRows($subAbsences);
if (count($subRows) !== array_sum(array_map(static fn(array $a): int => count($a['classes']), $subAbsences))) {
    $err('Substitutes: the table does not list every class of every absence once');
}
foreach ($subRows as $i => $r) {
    if ($i > 0 && [$subRows[$i - 1]['date'], $subRows[$i - 1]['start']] > [$r['date'], $r['start']]) { $err('Substitutes: the table is not by date and time'); }
    if ($r['hours'] <= 0 || abs($r['hours'] * 60 - (schedMinutes($r['end']) - schedMinutes($r['start']))) > 0.001) { $err("Substitutes: hours of {$r['key']} are wrong"); }
}
$activeTeachers = array_filter($teachers, static fn(array $t): bool => $t['active'] ?? true);
foreach ($subAbsences as $aid => $a) {
    foreach ($a['classes'] as $c) {
        $cands = schedSubstituteCandidates($a, $c);
        $ids = array_column($cands, 'teacher_id');
        if (count($cands) !== count($activeTeachers) - (isset($activeTeachers[$a['teacher_id']]) ? 1 : 0) || in_array($a['teacher_id'], $ids, true)
            || count(array_unique($ids)) !== count($ids)) {
            $err("Substitutes: the list for {$c['key']} must hold every other active teacher once");
        }
        $seenBusy = false;
        foreach ($cands as $x) {
            [$free, $why] = schedTeacherFreeOn($x['teacher_id'], $c['date'], $c['start'], $c['end'], $c['key']);
            if ($free !== $x['free'] || $why !== $x['why']) { $err("Substitutes: {$x['name']} for {$c['key']} shows the wrong free / unavailable state"); }
            if ($x['qualified'] !== in_array($c['subject'], $teachers[$x['teacher_id']]['subjects'], true)) { $err("Substitutes: {$x['name']} for {$c['key']}: wrong 'qualified'"); }
            if ($x['free'] && $seenBusy) { $err("Substitutes: the list for {$c['key']} puts a busy teacher before a free one"); }
            $seenBusy = $seenBusy || !$x['free'];
        }
        $firstFree = array_slice(array_column(array_filter($cands, static fn(array $x): bool => $x['free']), 'teacher_id'), 0, 20);
        if (array_column(schedSubstituteSuggestions($a, $c, 20), 'teacher_id') !== $firstFree) {
            $err("Substitutes: the suggestions for {$c['key']} are not the first free teachers of the list");
        }
        if ($c['substitute_id'] !== null && !in_array($c['substitute_id'], $firstFree, true)) {
            $err("Substitutes: the substitute of {$c['key']} is not free in the list");
        }
    }
}

// 25. Exam Timetable Generator (P14): the settings survive a round trip; a scoped job (one program,
//     some year levels, some days, a time window) places only its sections, on those days, in slots
//     made from the window, with no clash; Run Validation finds nothing in a solver timetable and
//     finds a clash made by hand.
$examJob = schedExamJob();
if ($examJob) {
    $s = $examJob['settings'];
    $rest = $s;
    unset($rest['period']);
    if (schedExamSettings($s['period'], $rest) !== $s) { $err('Exam settings: schedExamSettings() does not give the same settings back'); }
    if (schedExamSlots(schedExamSettings('prelim', ['slots_per_day' => 3])) !== array_slice(SCHED_EXAM_SLOTS, 0, 3)) { $err('Exam settings: a job with no window does not use SCHED_EXAM_SLOTS'); }
    if (count(schedExamSlots($s)) !== $s['slots_per_day']) { $err('Exam settings: the sample job\'s slots per day do not match its window'); }
    if (schedExamIssues(schedExamTimetable($s), $s['max_per_day'])) { $err('Exam validation: the solver timetable has issues'); }
    if (schedExamSlots(['window' => ['start' => '07:00', 'end' => '08:00', 'length' => 90]])) { $err('Exam settings: a 90-minute exam fits in one hour'); }

    $prog = 'BSIT';
    $years = [1, 2];
    $scoped = schedExamSettings($s['period'], ['rooms' => 'lecture_lab', 'own_teacher_proctors' => true, 'max_per_day' => 2, 'program' => $prog,
        'year_levels' => $years, 'days' => [1, 3, 5], 'window' => ['start' => '07:00', 'end' => '18:00', 'length' => 150]]);
    $slots = schedExamSlots($scoped);
    if ($slots !== [['07:00', '09:30'], ['10:00', '12:30'], ['13:00', '15:30']]) { $err('Exam settings: the slots of a 07:00–18:00 window with 2 h 30 min exams are wrong'); }
    $st2 = schedExamTimetable($scoped);
    $want = [];
    foreach ($rows as $r) {
        $sec = $sections[$r['section']];
        if ($sec['program'] === $prog && in_array((int) $sec['year_level'], $years, true) && !in_array($subjects[$r['subject']]['kind'], ['PE', 'NSTP'], true)) {
            $want[$r['section'] . '|' . $r['subject']] = true;
        }
    }
    if (!$want) { $err('Exam scope test: the sample has no BSIT 1st or 2nd year classes'); }
    $seen = [];
    $perDay = [];
    foreach ($st2['exams'] as $ex) {
        if (!in_array((int) date('N', strtotime($ex['date'])), [1, 3, 5], true)) { $err("Scoped exam {$ex['subject']} is on a day that was not allowed"); }
        if (($slots[$ex['slot']] ?? null) !== [$ex['start'], $ex['end']]) { $err("Scoped exam {$ex['subject']} is not in a slot of the window"); }
        foreach ($ex['sittings'] as $sit) {
            if (!isset($want[$sit['section'] . '|' . $ex['subject']])) { $err("Scoped exam {$ex['subject']} {$sit['section']} is outside the scope"); }
            unset($want[$sit['section'] . '|' . $ex['subject']]);
            foreach (['section' => $sit['section'], 'room' => $sit['room'], 'proctor' => $sit['proctor_id']] as $what => $v) {
                if (isset($seen["$what|$v|{$ex['date']}|{$ex['slot']}"])) { $err("Scoped exam clash: $what $v twice"); }
                $seen["$what|$v|{$ex['date']}|{$ex['slot']}"] = true;
            }
            $perDay[$sit['section'] . '|' . $ex['date']] = ($perDay[$sit['section'] . '|' . $ex['date']] ?? 0) + 1;
        }
    }
    if ($st2['unplaced'] || $want) { $err('Scoped exam timetable misses: ' . implode(', ', array_merge($st2['unplaced'], array_keys($want)))); }
    if (max($perDay ?: [0]) > 2) { $err('Scoped exam timetable: a section has more than 2 exams a day'); }
    if (schedExamIssues($st2, 2)) { $err('Exam validation: the scoped timetable has issues'); }

    // A clash made by hand: move an exam onto another exam of one of its sections.
    $tt = schedExamTimetable($s);
    $made = false;
    foreach ($tt['exams'] as $a => $x) {
        foreach ($tt['exams'] as $b => $y) {
            $shared = array_intersect(array_column($x['sittings'], 'section'), array_column($y['sittings'], 'section'));
            if ($a < $b && $shared) {
                $tt['exams'][$b]['date'] = $x['date'];
                $tt['exams'][$b]['start'] = $x['start'];
                $found = schedExamIssues($tt, 9);
                $sec = reset($shared);
                if (!in_array('section', array_column($found[$y['id'] . '|' . $sec] ?? [], 0), true)) { $err("Exam validation: moving {$y['subject']} onto {$x['subject']} is not a section conflict for $sec"); }
                $made = true;
                break 2;
            }
        }
    }
    if (!$made) { $err('Exam validation test: no two exams share a section'); }
}

// 26. Exam days have no regular classes (decided 10 Dec 2026): every Mon–Sat of an exam period is a break
//     day; My Schedule / Faculty Home show the classes of those days as "No class", other days as usual;
//     a leave on exam days has no class to cover. Proctor duties come only from published exams.
$breaks = schedExamBreakDates();
foreach (schedExamPeriods() as $p) {
    foreach (schedDateRange($p['from'], $p['to']) as $date) {
        $want = date('N', strtotime($date)) === '7' ? null : $p['name'] . ' exams';
        if (($breaks[$date] ?? null) !== $want) { $err("Exam days: $date should be " . ($want ?? 'a normal day')); }
    }
}
$prelim = schedExamPeriods()['prelim'] ?? null;
if ($prelim) {
    $examMonday = date('Y-m-d', strtotime($prelim['from'] . ' -' . ((int) date('N', strtotime($prelim['from'])) - 1) . ' days'));
    $before = date('Y-m-d', strtotime($examMonday . ' -7 days'));
    foreach (array_keys($teachers) as $tid) {
        foreach (schedTeacherWeek($tid, $examMonday) as $it) {
            if ((isset($breaks[$it['date']]) ? 'no_class' : 'class') !== ($it['kind'] === 'leave' ? 'class' : $it['kind'])) { $err("Exam days: teacher $tid {$it['date']} {$it['subject']} is '{$it['kind']}'"); }
        }
        foreach (schedTeacherWeek($tid, $before) as $it) {
            if ($it['kind'] === 'no_class') { $err("Exam days: teacher $tid has 'no class' on {$it['date']}, before the exams"); }
        }
        if (schedProctorWeek($tid, $examMonday)) { $err("Exam days: teacher $tid has proctor duties from exams that are not published"); }
    }
    $onExamDays = schedAbsencesFrom([1 => ['teacher_id' => 1, 'date' => $prelim['from'], 'date_to' => $prelim['to'], 'half_day' => null, 'source' => 'leave',
        'entry_id' => null, 'category' => 'Sick leave', 'received_at' => '', 'approved_at' => '', 'substitutes' => []]], $rows, schedTeacherRows())[1];
    if ($onExamDays['classes'] !== [] || $onExamDays['status'] !== 'covered') { $err('Exam days: a leave on exam days still asks for substitutes'); }
}

if ($errors) {
    echo "Sample data has problems:\n - " . implode("\n - ", $errors) . "\n";
    exit(1);
}
$n = schedConflictCounts();
printf("Sample data is consistent: %d rows, %d sections, %d students, %d submitted special classes, %d hard / %d soft open conflicts, %d accepted.\n",
    count($rows), count($sections), count($seenNo), count($specials), $n['hard'], $n['soft'], $n['accepted']);
