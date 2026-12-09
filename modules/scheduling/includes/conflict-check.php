<?php
/**
 * SMS 2 - Class Schedule - the conflict check (back-end phase, step 3).
 *
 * One set of rules for every row of the working schedule version, used by:
 *   - every save of a row (P11 Save row, P12 Assign, P15 Apply fix, Auto-Assign accept),
 *   - Run Check Now (P15), which re-checks every row and updates scheduling_conflicts,
 *   - the suggested fixes of the Resolve modal (P15).
 * The rules are those of tools/check-sample-data.php (that tool checks that the sample's
 * listed conflicts are exactly what these rules find) and the live check of the Edit
 * Assignment modal (assets/js/section-assignment.js: schedCheckCandidate() gives the same
 * lines with the same words, so the server refuses exactly what the modal refuses).
 *
 * The rules work on one array, $data (schedCheckData()):
 *   rows     id => section, subject, teacher_id (null = none yet), room / block ('' = none yet),
 *               days, start, end, units, is_locked, section_status, students, room_type, kind, hours
 *   teachers id => name, max_units, load_units (units in the version), subjects, availability, active
 *   rooms    code => id, room_type, capacity, status, unavailable_until
 *   blocks   label => id, days, start_time, end_time, block_type, is_active
 * With the sample it is built from the page-data sources; with the database it is read
 * fresh (never memoised), after the version row is locked, so two saves of one version
 * run one after the other and cannot book the same slot twice.
 *
 * Not checked here: special classes (P13 has its own check) and "Room nearly full"
 * (no rule has been set for how full is nearly full).
 */
declare(strict_types=1);

/** Sections waiting less long than SCHED_LONG_GAP_HOURS are fine (page-data.php). */
const SCHED_PAIR_CONFLICTS = ['teacher_overlap', 'room_overlap', 'section_overlap'];

/** Order of the section states: the row of the least advanced section carries a pair conflict. */
const SCHED_SECTION_STAGE = ['not_started' => 0, 'draft' => 0, 'returned' => 1, 'submitted' => 2, 'approved' => 3];

// ================================================================ the data

/** The data the rules need: from the sample, or fresh from the database ($lock: lock the version first). */
function schedCheckData(bool $lock = false): array
{
    return schedUsesDatabase() ? schedCheckDataDb($lock) : schedCheckDataSample();
}

function schedCheckDataSample(): array
{
    $sections = schedSectionRows();
    $subjects = schedSubjects();
    $rows = [];
    foreach (schedScheduleRows() as $id => $r) {
        $sub = $subjects[$r['subject']] ?? ['units' => 0, 'hours' => 0.0, 'kind' => '', 'room_type' => ''];
        $rows[$id] = [
            'id' => $id, 'section' => $r['section'], 'subject' => $r['subject'], 'teacher_id' => $r['teacher_id'],
            'room' => $r['room'], 'block' => $r['block'], 'days' => $r['days'], 'start' => $r['start'], 'end' => $r['end'],
            'units' => (float) $sub['units'], 'is_locked' => (bool) $r['is_locked'],
            'section_status' => $sections[$r['section']]['status'] ?? 'draft',
            'students' => (int) ($sections[$r['section']]['max_students'] ?? 0),
            'room_type' => (string) $sub['room_type'], 'kind' => (string) $sub['kind'], 'hours' => (float) $sub['hours'],
        ];
    }
    $teachers = [];
    foreach (schedTeachers() as $id => $t) {
        $teachers[$id] = ['id' => $id, 'name' => $t['name'], 'max_units' => (float) $t['max_units'], 'load_units' => (float) $t['load_units'],
                          'subjects' => $t['subjects'], 'availability' => schedCheckAvailability($t['availability'], schedFacultyDutyRows()[$id] ?? []),
                          'active' => true, 'status' => 'active'];
    }
    $rooms = [];
    foreach (schedRoomRows() as $r) {
        $rooms[$r['code']] = ['id' => (int) $r['id'], 'code' => $r['code'], 'room_type' => $r['room_type'], 'capacity' => (int) $r['capacity'],
                              'status' => $r['status'], 'unavailable_until' => $r['unavailable_until']];
    }
    $blocks = [];
    foreach (schedTimeBlockRows() as $b) {
        $blocks[$b['label']] = ['id' => (int) $b['id'], 'label' => $b['label'], 'days' => $b['days'], 'start_time' => $b['start_time'],
                                'end_time' => $b['end_time'], 'block_type' => $b['block_type'], 'is_active' => (int) $b['is_active'] === 1];
    }
    return ['rows' => $rows, 'teachers' => $teachers, 'rooms' => $rooms, 'blocks' => $blocks];
}

/**
 * A teacher's hours with the Faculty Management duties added last as not available
 * (the live check of P11 reads the same, schedLiveCheckData()). A teacher with duties
 * but no submitted hours gets the whole week as available first, so only the duties
 * count as not available (otherwise every class would be "outside" the hours).
 */
function schedCheckAvailability(array $availability, array $duties): array
{
    if ($availability === [] && $duties !== []) {
        $availability = [[[1, 2, 3, 4, 5, 6, 7], '00:00', '24:00', 'available']];
    }
    return array_merge($availability, array_map(static fn(array $d): array => [$d[0], $d[1], $d[2], 'unavailable'], $duties));
}

function schedCheckDataDb(bool $lock = false): array
{
    $scheduleId = schedDbScheduleId();
    $termId = schedDbTermId();
    if ($lock && $scheduleId) {
        schedDbRows('SELECT id FROM scheduling_schedules WHERE id = ? FOR UPDATE', [$scheduleId]);
    }
    $term = schedDbCurrentTerm();

    $blocks = [];
    $blockById = [];
    foreach (schedDbRows(
        'SELECT b.id, b.label, b.block_type, b.start_time, b.end_time, b.is_active,
                GROUP_CONCAT(d.day_of_week ORDER BY d.day_of_week) AS days
           FROM scheduling_time_blocks b
           LEFT JOIN scheduling_time_block_days d ON d.time_block_id = b.id
          WHERE b.term_id = ?
          GROUP BY b.id
          ORDER BY b.id',
        [$termId]
    ) as $b) {
        $blocks[(string) $b['label']] = [
            'id' => (int) $b['id'], 'label' => (string) $b['label'],
            'days' => $b['days'] === null ? [] : array_map('intval', explode(',', (string) $b['days'])),
            'start_time' => schedDbTime($b['start_time']), 'end_time' => schedDbTime($b['end_time']),
            'block_type' => (string) $b['block_type'], 'is_active' => (int) $b['is_active'] === 1,
        ];
        $blockById[(int) $b['id']] = (string) $b['label'];
    }

    $rooms = [];
    foreach (schedDbRows(
        'SELECT r.id, r.code, t.name AS room_type, r.capacity, r.status, r.unavailable_until
           FROM scheduling_rooms r
           JOIN scheduling_room_types t ON t.id = r.room_type_id
          ORDER BY r.id'
    ) as $r) {
        $rooms[(string) $r['code']] = ['id' => (int) $r['id'], 'code' => (string) $r['code'], 'room_type' => (string) $r['room_type'],
                                       'capacity' => (int) $r['capacity'], 'status' => (string) $r['status'],
                                       'unavailable_until' => $r['unavailable_until'] === null ? null : (string) $r['unavailable_until']];
    }

    $rows = [];
    foreach (schedDbRows(
        "SELECT e.id, sec.code AS section, sec.expected_students, sub.status AS sub_status, s.code AS subject, s.kind,
                CASE ss.component WHEN 'lecture' THEN s.lecture_units ELSE s.lab_units END AS units,
                s.lecture_units + 3 * s.lab_units AS hours, COALESCE(st.name, rt.name) AS room_type,
                e.faculty_id, r.code AS room, e.is_locked,
                (SELECT MIN(m.time_block_id) FROM scheduling_schedule_entry_meetings m WHERE m.entry_id = e.id) AS block_id
           FROM scheduling_schedule_entries e
           JOIN scheduling_section_subjects ss ON ss.id = e.section_subject_id
           JOIN scheduling_sections sec ON sec.id = ss.section_id
           JOIN scheduling_subjects s ON s.id = ss.subject_id
           LEFT JOIN scheduling_room_types st ON st.id = s.room_type_id
           LEFT JOIN scheduling_room_types rt ON rt.id = ss.required_room_type_id
           LEFT JOIN scheduling_rooms r ON r.id = e.room_id
           LEFT JOIN scheduling_section_submissions sub ON sub.section_id = sec.id AND sub.schedule_id = e.schedule_id
          WHERE e.schedule_id = ?
          ORDER BY e.id",
        [$scheduleId]
    ) as $r) {
        $label = $r['block_id'] === null ? '' : ($blockById[(int) $r['block_id']] ?? '');
        $b = $blocks[$label] ?? null;
        $rows[(int) $r['id']] = [
            'id' => (int) $r['id'], 'section' => (string) $r['section'], 'subject' => (string) $r['subject'],
            'teacher_id' => $r['faculty_id'] === null ? null : (int) $r['faculty_id'],
            'room' => (string) ($r['room'] ?? ''), 'block' => $label,
            'days' => $b['days'] ?? [], 'start' => $b['start_time'] ?? '', 'end' => $b['end_time'] ?? '',
            'units' => (float) $r['units'], 'is_locked' => (bool) $r['is_locked'],
            'section_status' => match ($r['sub_status']) { null => 'not_started', 'in_progress' => 'draft', default => (string) $r['sub_status'] },
            'students' => (int) $r['expected_students'],
            'room_type' => (string) ($r['room_type'] ?? ''), 'kind' => (string) $r['kind'], 'hours' => (float) $r['hours'],
        ];
    }

    $load = [];
    foreach ($rows as $r) {
        if ($r['teacher_id'] !== null) {
            $load[$r['teacher_id']] = ($load[$r['teacher_id']] ?? 0.0) + $r['units'];
        }
    }
    $teachers = [];
    foreach (schedDbRows(
        "SELECT f.id, TRIM(CONCAT_WS(' ', f.title, f.first_name, f.last_name)) AS name, f.status,
                COALESCE(f.max_units_override, CASE f.employment_type WHEN 'full_time' THEN ? ELSE ? END) AS max_units
           FROM scheduling_faculty f
          WHERE f.status <> 'inactive'
             OR f.id IN (SELECT faculty_id FROM scheduling_schedule_entries WHERE schedule_id = ? AND faculty_id IS NOT NULL)
          ORDER BY f.id",
        [$term['max_units_full_time'] ?? 24, $term['max_units_part_time'] ?? 12, $scheduleId]
    ) as $f) {
        $teachers[(int) $f['id']] = ['id' => (int) $f['id'], 'name' => (string) $f['name'], 'max_units' => (float) $f['max_units'],
                                     'load_units' => $load[(int) $f['id']] ?? 0.0, 'subjects' => [], 'availability' => [],
                                     'active' => (string) $f['status'] === 'active', 'status' => (string) $f['status']];
    }
    foreach (schedDbRows(
        'SELECT q.faculty_id, s.code FROM scheduling_faculty_qualifications q
           JOIN scheduling_subjects s ON s.id = q.subject_id
          ORDER BY q.faculty_id, s.code'
    ) as $q) {
        if (isset($teachers[(int) $q['faculty_id']])) {
            $teachers[(int) $q['faculty_id']]['subjects'][] = (string) $q['code'];
        }
    }
    foreach (schedDbRows(
        "SELECT a.faculty_id, sl.start_time, sl.end_time, sl.kind, GROUP_CONCAT(sl.day_of_week ORDER BY sl.day_of_week) AS days
           FROM scheduling_availability_submissions a
           JOIN scheduling_availability_slots sl ON sl.submission_id = a.id
          WHERE a.term_id = ? AND a.status IN ('submitted', 'locked')
          GROUP BY a.faculty_id, sl.start_time, sl.end_time, sl.kind
          ORDER BY a.faculty_id, MIN(sl.id)",
        [$termId]
    ) as $sl) {
        if (isset($teachers[(int) $sl['faculty_id']])) {
            $teachers[(int) $sl['faculty_id']]['availability'][] = [array_map('intval', explode(',', (string) $sl['days'])),
                schedDbTime($sl['start_time']), schedDbTime($sl['end_time']), (string) $sl['kind']];
        }
    }
    // Faculty Management duties (duty.updated) are added last, as for the sample.
    $duties = schedDbFacultyDutyRows();
    foreach ($teachers as $id => &$t) {
        $t['availability'] = schedCheckAvailability($t['availability'], $duties[$id] ?? []);
    }
    unset($t);
    return ['rows' => $rows, 'teachers' => $teachers, 'rooms' => $rooms, 'blocks' => $blocks];
}

// ================================================================ small helpers

/** Two meetings share a day and their times overlap. */
function schedCheckOverlap(array $a, array $b): bool
{
    return $a['start'] !== '' && $b['start'] !== '' && array_intersect($a['days'], $b['days'])
        && schedMinutes($a['start']) < schedMinutes($b['end']) && schedMinutes($b['start']) < schedMinutes($a['end']);
}

/** Every kind of hours a meeting falls in, on all its days ('none' = outside every slot). */
function schedCheckKinds(array $teacher, array $days, string $start, string $end): array
{
    $kinds = [];
    foreach ($days as $d) {
        foreach (schedAvailabilityKinds($teacher, $d, $start, $end) as $k) {
            $kinds[$k] = true;
        }
    }
    return array_keys($kinds);
}

/** Days of a meeting whose hours include the kind. */
function schedCheckDaysWith(array $teacher, array $days, string $start, string $end, array $kinds): array
{
    return array_values(array_filter($days, static fn(int $d): bool =>
        (bool) array_intersect(schedAvailabilityKinds($teacher, $d, $start, $end), $kinds)));
}

/** 27 or 27.5 */
function schedUnitsText(float $units): string
{
    return fmod($units, 1.0) === 0.0 ? (string) (int) $units : rtrim(rtrim(number_format($units, 1, '.', ''), '0'), '.');
}

/** Text made safe for HTML (the fix labels hold <b>; e() is not loaded in the CLI checkers). */
function schedHtml(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** "CL-204 is under maintenance until 31 Jul" */
function schedRoomClosedText(string $code, string $status, ?string $until): string
{
    return $code . ' is ' . ($status === 'inactive' ? 'inactive' : 'under maintenance')
        . ($until !== null ? ' until ' . date('j M', strtotime($until)) : '');
}

/** "BSIT-41005 IT302" */
function schedRowName(array $row): string
{
    return $row['section'] . ' ' . $row['subject'];
}

/** "TTh 1:00 – 2:30 PM" */
function schedRowWhen(array $row): string
{
    return schedDaysShort($row['days']) . ' ' . schedTimeRange($row['start'], $row['end']);
}

// ================================================================ the full check

/**
 * Every conflict of the version: key => [type, entry_id, other_entry_id, detail, room].
 * Keys: type|lowId-highId for pairs, load_limit|t<teacher>, long_section_gap|<section>, type|<row> for the rest
 * (the keys of tools/check-sample-data.php). The row of the least advanced section carries a pair
 * (the newer row when both are alike); the teacher's newest row carries the load; the later class
 * of the gap carries the gap.
 */
function schedFindConflicts(array $data): array
{
    $rows = $data['rows'];
    $teachers = $data['teachers'];
    $rooms = $data['rooms'];
    $found = [];
    $add = static function (string $key, string $type, int $entry, ?int $other, string $detail, ?string $room) use (&$found): void {
        $found[$key] ??= ['type' => $type, 'entry_id' => $entry, 'other_entry_id' => $other, 'detail' => $detail, 'room' => $room];
    };

    foreach ($rows as $id => $r) {
        $t = $r['teacher_id'] !== null ? ($teachers[$r['teacher_id']] ?? null) : null;
        $room = $r['room'] !== '' ? ($rooms[$r['room']] ?? null) : null;
        if ($r['start'] === '') {
            if ($t !== null || $room !== null) {
                $add("missing_meetings|$id", 'missing_meetings', $id, null, schedRowName($r) . ' has no time block yet', null);
            }
            continue;
        }
        if ($room !== null) {
            if ($r['room_type'] !== '' && $room['room_type'] !== $r['room_type']) {
                $add("room_type_mismatch|$id", 'room_type_mismatch', $id, null,
                    $room['code'] . ' is a ' . $room['room_type'] . ' room; ' . $r['subject'] . ' needs a ' . $r['room_type'] . ' room', $room['code']);
            }
            if ($room['capacity'] < $r['students']) {
                $add("room_capacity|$id", 'room_capacity', $id, null, $room['code'] . ' has ' . $room['capacity'] . ' seats for ' . $r['students'] . ' students', $room['code']);
            }
            if ($room['status'] !== 'available') {
                $add("room_unavailable|$id", 'room_unavailable', $id, null, schedRoomClosedText($room['code'], $room['status'], $room['unavailable_until']), $room['code']);
            }
        }
        if ($t !== null) {
            if (!in_array($r['subject'], $t['subjects'], true)) {
                $add("missing_qualification|$id", 'missing_qualification', $id, null, $t['name'] . ' is not qualified for ' . $r['subject'], null);
            }
            if (!$t['active']) {
                $add("faculty_unavailable|$id", 'faculty_unavailable', $id, null, $t['name'] . ' is ' . (($t['status'] ?? '') === 'on_leave' ? 'on leave' : 'inactive'), null);
            } elseif ($t['availability']) {
                $out = schedCheckDaysWith($t, $r['days'], $r['start'], $r['end'], ['none', 'unavailable']);
                if ($out) {
                    $add("faculty_unavailable|$id", 'faculty_unavailable', $id, null,
                        schedDaysShort($out) . ' ' . schedTimeRange($r['start'], $r['end']) . " is outside the teacher's submitted availability", null);
                }
                $pn = schedCheckDaysWith($t, $r['days'], $r['start'], $r['end'], ['prefer_not']);
                if ($pn) {
                    $add("outside_preferred_hours|$id", 'outside_preferred_hours', $id, null,
                        'Teacher marked ' . schedDaysShort($pn) . ' ' . schedTimeRange($r['start'], $r['end']) . " as 'prefer not'", null);
                }
            }
        }
    }

    // Overlaps: rows sorted by start on each day.
    $byDay = [];
    foreach ($rows as $id => $r) {
        foreach ($r['start'] === '' ? [] : $r['days'] as $d) {
            $byDay[$d][] = $r;
        }
    }
    foreach ($byDay as $list) {
        usort($list, static fn(array $a, array $b): int => [$a['start'], $a['id']] <=> [$b['start'], $b['id']]);
        $n = count($list);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 1; $j < $n && $list[$j]['start'] < $list[$i]['end']; $j++) {
                $x = $list[$i];
                $y = $list[$j];
                [$e, $o] = schedPairOrder($x, $y);
                $pair = min($x['id'], $y['id']) . '-' . max($x['id'], $y['id']);
                if ($x['teacher_id'] !== null && $x['teacher_id'] === $y['teacher_id']) {
                    $add("teacher_overlap|$pair", 'teacher_overlap', $e['id'], $o['id'], 'Teacher already teaches ' . $o['section'] . ' at this time', null);
                }
                if ($x['room'] !== '' && $x['room'] === $y['room']) {
                    $add("room_overlap|$pair", 'room_overlap', $e['id'], $o['id'], 'Room already used by ' . $o['section'] . ' at this time', $x['room']);
                }
                if ($x['section'] === $y['section']) {
                    $add("section_overlap|$pair", 'section_overlap', $e['id'], $o['id'], 'Section already has ' . $o['subject'] . ' at this time', null);
                }
            }
        }
    }

    // Load: one conflict per teacher over the limit, carried by the teacher's newest row.
    $newest = [];
    foreach ($rows as $id => $r) {
        if ($r['teacher_id'] !== null) {
            $newest[$r['teacher_id']] = max($newest[$r['teacher_id']] ?? 0, $id);
        }
    }
    foreach ($teachers as $tid => $t) {
        if ($t['load_units'] > $t['max_units'] && isset($newest[$tid])) {
            $add("load_limit|t$tid", 'load_limit', $newest[$tid], null,
                $t['name'] . ' has ' . schedUnitsText($t['load_units']) . ' of ' . schedUnitsText($t['max_units']) . ' units', null);
        }
    }

    // Long gaps: two classes of a section in a row on one day, this many hours apart or more.
    $bySection = [];
    foreach ($rows as $r) {
        foreach ($r['start'] === '' ? [] : $r['days'] as $d) {
            $bySection[$r['section']][$d][] = $r;
        }
    }
    foreach ($bySection as $code => $days) {
        ksort($days);
        $gapDays = [];
        $longest = 0.0;
        $carrier = null;
        foreach ($days as $d => $list) {
            usort($list, static fn(array $a, array $b): int => strcmp($a['start'], $b['start']));
            for ($k = 1; $k < count($list); $k++) {
                $gap = (schedMinutes($list[$k]['start']) - schedMinutes($list[$k - 1]['end'])) / 60;
                if ($gap >= SCHED_LONG_GAP_HOURS) {
                    $gapDays[$d] = true;
                    if ($gap > $longest) {
                        $longest = $gap;
                        $carrier = $list[$k]['id'];
                    }
                }
            }
        }
        if ($carrier !== null) {
            $names = array_map(static fn(int $d): string => SCHED_DAY_SHORT[$d] ?? '?', array_keys($gapDays));
            $add("long_section_gap|$code", 'long_section_gap', $carrier, null,
                schedUnitsText($longest) . ' h between classes on ' . implode(' and ', $names), null);
        }
    }
    return $found;
}

/** [the row that carries a pair conflict, the other row]. */
function schedPairOrder(array $x, array $y): array
{
    $sx = SCHED_SECTION_STAGE[$x['section_status']] ?? 0;
    $sy = SCHED_SECTION_STAGE[$y['section_status']] ?? 0;
    if ($sx !== $sy) {
        return $sx < $sy ? [$x, $y] : [$y, $x];
    }
    return $x['id'] > $y['id'] ? [$x, $y] : [$y, $x];
}

// ================================================================ the live check of one row

/**
 * The live check of a row before it is saved, line by line as the Edit Assignment
 * modal shows it (section-assignment.js check()): [label, status ok|soft|hard|info, text].
 * $cand: section, subject, units, students, teacher_id, room (code), block (label).
 * $ownId: the row being changed (null for a new row); $originalTeacher: its teacher now.
 */
function schedCheckCandidate(array $data, array $cand, ?int $ownId, ?int $originalTeacher): array
{
    $t = $data['teachers'][$cand['teacher_id']];
    $b = $data['blocks'][$cand['block']];
    $room = $data['rooms'][$cand['room']];
    $slot = ['days' => $b['days'], 'start' => $b['start_time'], 'end' => $b['end_time']];
    $when = schedDaysShort($b['days']) . ' ' . schedTimeRange($b['start_time'], $b['end_time']);
    $others = array_values(array_filter($data['rows'], static fn(array $x): bool => $x['id'] !== $ownId && schedCheckOverlap($x, $slot)));
    $first = static function (callable $fn) use ($others): ?array {
        foreach ($others as $x) {
            if ($fn($x)) {
                return $x;
            }
        }
        return null;
    };
    $lines = [];

    $tc = $first(static fn(array $x): bool => $x['teacher_id'] === $t['id']);
    $lines[] = $tc
        ? ['Teacher', 'hard', $t['name'] . ' already teaches ' . $tc['section'] . ' (' . $tc['subject'] . ') at ' . schedRowWhen($tc)]
        : ['Teacher', 'ok', $t['name'] . ' is free at ' . $when];

    $rc = $first(static fn(array $x): bool => $x['room'] === $room['code']);
    if ($room['status'] !== 'available') {
        $lines[] = ['Room', 'hard', $room['code'] . ' is under maintenance'];
    } elseif ($room['capacity'] < $cand['students']) {
        $lines[] = ['Room', 'hard', $room['code'] . ' has ' . $room['capacity'] . ' seats for ' . $cand['students'] . ' students'];
    } elseif ($rc) {
        $lines[] = ['Room', 'hard', $room['code'] . ' is used by ' . $rc['section'] . ' (' . $rc['subject'] . ') at that time'];
    } else {
        $lines[] = ['Room', 'ok', $room['code'] . ' is free at that time'];
    }

    $sc = $first(static fn(array $x): bool => $x['section'] === $cand['section']);
    $lines[] = $sc
        ? ['Section', 'hard', $cand['section'] . ' already has ' . $sc['subject'] . ' at that time']
        : ['Section', 'ok', $cand['section'] . ' has no other class at that time'];

    $load = $t['load_units'] + ($t['id'] === $originalTeacher ? 0 : $cand['units']);
    $lines[] = $load > $t['max_units']
        ? ['Teacher load', 'hard', schedUnitsText($load) . ' of ' . schedUnitsText($t['max_units']) . ' units after this change — over the limit']
        : ['Teacher load', 'ok', schedUnitsText($load) . ' of ' . schedUnitsText($t['max_units']) . ' units after this change'];

    if (!$t['availability']) {
        $lines[] = ['Availability', 'info', $t['name'] . ' has not submitted availability yet'];
    } else {
        $kinds = schedCheckKinds($t, $b['days'], $b['start_time'], $b['end_time']);
        if (in_array('none', $kinds, true) || in_array('unavailable', $kinds, true)) {
            $lines[] = ['Availability', 'hard', "Outside the teacher's submitted availability"];
        } elseif (in_array('prefer_not', $kinds, true)) {
            $lines[] = ['Availability', 'soft', "Teacher marked this time as 'prefer not'"];
        } else {
            $lines[] = ['Availability', 'ok', "Inside the teacher's submitted availability"];
        }
    }
    return $lines;
}

/** ['status' => ok|soft|hard, 'message' => first hard, else first soft, text]. */
function schedCheckWorst(array $lines): array
{
    foreach (['hard', 'soft'] as $level) {
        foreach ($lines as [, $status, $text]) {
            if ($status === $level) {
                return ['status' => $level, 'message' => $text];
            }
        }
    }
    return ['status' => 'ok', 'message' => 'No conflict'];
}

// ================================================================ suggested fixes (P15 Resolve)

/**
 * Up to 3 changes that clear an open hard conflict: another teacher, time block or room
 * for one of its rows. Each passes the live check (result ok); a teacher who is free but
 * would go over the unit limit is offered last as a warning (result warn), as the mockup shows.
 * Rows that are locked or in an approved section are not changed.
 * Each fix: entry_id, change (teacher|block|room), to, label (with <b>), result, key.
 */
function schedConflictFixes(array $data, array $conflict): array
{
    $entry = $data['rows'][$conflict['entry_id']] ?? null;
    $other = $conflict['other_entry_id'] !== null ? ($data['rows'][$conflict['other_entry_id']] ?? null) : null;
    if ($entry === null) {
        return [];
    }
    $plan = match ($conflict['type']) {
        'teacher_overlap' => [[$entry, 'teacher'], [$entry, 'block'], [$other, 'teacher']],
        'room_overlap' => [[$entry, 'room'], [$entry, 'block'], [$other, 'room']],
        'section_overlap' => [[$entry, 'block'], [$other, 'block']],
        'room_unavailable', 'room_capacity', 'room_type_mismatch' => [[$entry, 'room'], [$entry, 'block']],
        'faculty_unavailable', 'missing_qualification' => [[$entry, 'teacher'], [$entry, 'block']],
        'load_limit' => [[$entry, 'teacher']],
        'missing_meetings' => [[$entry, 'block']],
        default => [],
    };
    $lists = [];
    foreach ($plan as [$row, $change]) {
        if ($row === null || $row['is_locked'] || $row['section_status'] === 'approved' || $row['teacher_id'] === null || $row['room'] === '') {
            continue;
        }
        $lists[] = schedFixCandidates($data, $row, $change);
    }
    // One from each list in turn, the clean ones before the warnings.
    $out = [];
    foreach (['ok', 'warn'] as $result) {
        $queues = array_map(static fn(array $l): array => array_values(array_filter($l, static fn(array $f): bool => $f['result'] === $result)), $lists);
        while (count($out) < 3 && array_filter($queues)) {
            foreach ($queues as &$q) {
                if ($q && count($out) < 3) {
                    $out[] = array_shift($q);
                }
            }
            unset($q);
        }
    }
    return $out;
}

/** Candidate fixes of one kind for one row, best first. */
function schedFixCandidates(array $data, array $row, string $change): array
{
    $cand = ['section' => $row['section'], 'subject' => $row['subject'], 'units' => $row['units'], 'students' => $row['students'],
             'teacher_id' => $row['teacher_id'], 'room' => $row['room'], 'block' => $row['block']];
    $fix = static fn(string $to, string $label, string $result): array =>
        ['entry_id' => $row['id'], 'change' => $change, 'to' => $to, 'label' => $label, 'result' => $result,
         'key' => $row['id'] . '|' . $change . '|' . $to];
    $out = [];
    if ($change === 'teacher') {
        $teachers = array_filter($data['teachers'], static fn(array $t): bool =>
            $t['active'] && $t['id'] !== $row['teacher_id'] && in_array($row['subject'], $t['subjects'], true));
        usort($teachers, static fn(array $a, array $b): int => [$a['load_units'], $a['name']] <=> [$b['load_units'], $b['name']]);
        foreach ($teachers as $t) {
            if (!isset($data['blocks'][$row['block']], $data['rooms'][$row['room']])) {
                break;
            }
            $lines = schedCheckCandidate($data, ['teacher_id' => $t['id']] + $cand, $row['id'], $row['teacher_id']);
            $bad = array_filter($lines, static fn(array $l): bool => in_array($l[1], ['hard', 'soft'], true));
            $after = schedUnitsText($t['load_units'] + $row['units']);
            if (!$bad) {
                $out[] = $fix((string) $t['id'], 'teacher <b>' . schedHtml($t['name']) . '</b> (free, ' . schedUnitsText($t['load_units']) . ' → ' . $after . ' units)', 'ok');
            } elseif (count($bad) === 1 && array_values($bad)[0][0] === 'Teacher load') {
                $out[] = $fix((string) $t['id'], 'teacher <b>' . schedHtml($t['name']) . '</b> (free, but ' . $after . ' units — over limit)', 'warn');
            }
        }
    } elseif ($change === 'block') {
        foreach ($data['blocks'] as $b) {
            if (!$b['is_active'] || $b['label'] === $row['block'] || !schedBlockFits($b, $row)) {
                continue;
            }
            if (!isset($data['rooms'][$row['room']], $data['teachers'][$row['teacher_id']])) {
                break;
            }
            $lines = schedCheckCandidate($data, ['block' => $b['label']] + $cand, $row['id'], $row['teacher_id']);
            if (schedCheckWorst($lines)['status'] === 'ok' && schedRoomFits($data['rooms'][$row['room']], $row)) {
                $out[] = $fix($b['label'], 'time <b>' . schedHtml(schedDaysShort($b['days']) . ' ' . schedTimeRange($b['start_time'], $b['end_time'])) . '</b> (' . schedHtml($row['room']) . ' free)', 'ok');
            }
        }
    } else {
        $rooms = array_filter($data['rooms'], static fn(array $r): bool => $r['code'] !== $row['room'] && schedRoomFits($r, $row));
        usort($rooms, static fn(array $a, array $b): int => [$a['capacity'], $a['code']] <=> [$b['capacity'], $b['code']]);
        foreach ($rooms as $r) {
            if (!isset($data['blocks'][$row['block']], $data['teachers'][$row['teacher_id']])) {
                break;
            }
            $lines = schedCheckCandidate($data, ['room' => $r['code']] + $cand, $row['id'], $row['teacher_id']);
            if (schedCheckWorst($lines)['status'] === 'ok') {
                $out[] = $fix($r['code'], 'room <b>' . schedHtml($r['code']) . '</b> (free ' . schedHtml(schedRowWhen($row)) . ', ' . $r['capacity'] . ' seats)', 'ok');
            }
        }
    }
    return $out;
}

/** The block gives the subject's hours a week, and PE subjects get PE / NSTP blocks only (as the Edit modal lists them). */
function schedBlockFits(array $block, array $row): bool
{
    $hours = count($block['days']) * (schedMinutes($block['end_time']) - schedMinutes($block['start_time'])) / 60;
    return abs($hours - $row['hours']) < 0.01 && ($row['kind'] === 'PE') === ($block['block_type'] === 'pe_nstp');
}

/** An open room of the subject's type with a seat for every student. */
function schedRoomFits(array $room, array $row): bool
{
    return $room['status'] === 'available' && $room['room_type'] === $row['room_type'] && $room['capacity'] >= $row['students'];
}

// ================================================================ fresh database data for saves (Group 3)

/**
 * schedSpecialCheckContext() read fresh from the database, for a save and the live check:
 * the rows, teachers, rooms and blocks of schedCheckDataDb(), the requests, leave and
 * Faculty Management duties (duty.updated) read again. The special class check reads the
 * duties on their own, so each teacher's availability is their own submitted hours (as
 * on the page), not the hours with the duties added.
 */
function schedSpecialCheckContextDb(): array
{
    schedDbForget();
    $data = schedCheckDataDb();
    $specials = [];
    foreach (schedDbSpecialClassRows() as $id => $r) {
        $b = $data['blocks'][$r['block']] ?? null;
        $specials[$id] = $r + [
            'id' => $id,
            'start' => $b['start_time'] ?? '',
            'end' => $b['end_time'] ?? '',
            'days' => $r['date'] !== null ? [(int) date('N', strtotime($r['date']))] : ($b['days'] ?? []),
        ];
    }
    $leave = [];
    foreach (schedDbAbsenceRows() as $a) {
        $leave[$a['teacher_id']][] = [$a['date'], $a['date_to']];
    }
    $teachers = $data['teachers'];
    $own = schedDbTeacherRows();
    foreach ($teachers as $id => &$t) {
        $t['availability'] = $own[$id]['availability'] ?? [];
    }
    unset($t);
    return [
        'teachers' => $teachers,
        'blocks' => $data['blocks'],
        'rooms' => $data['rooms'],
        'subjects' => schedDbSubjects(),
        'term' => schedDbCurrentTerm(),
        'rows' => array_values($data['rows']),
        'specials' => $specials,
        'sections' => schedDbSectionRows(),
        'leave' => $leave,
        'duties' => schedDbFacultyDutyRows(),
    ];
}

/**
 * schedSubstituteContext() read fresh from the database, for P17 Assign: active teachers,
 * the working version's rows, absences with the classes they affect, special classes.
 * Faculty Management duties are the ones duty.updated keeps.
 */
function schedSubstituteContextDb(): array
{
    $ctx = schedSpecialCheckContextDb();
    return [
        'teachers' => $ctx['teachers'],
        'rows' => $ctx['rows'],
        'duties' => schedDbFacultyDutyRows(),
        'absences' => schedAbsencesFrom(schedDbAbsenceRows(), $ctx['rows'], $ctx['teachers']),
        'specials' => $ctx['specials'],
    ];
}

/** schedPublishInputs() read fresh from the database (after the full check has run). */
function schedPublishInputsDb(): array
{
    $data = schedCheckDataDb();
    $scheduleId = schedDbScheduleId();
    $total = (int) (schedDbRow('SELECT COUNT(*) AS n FROM scheduling_sections WHERE term_id = ?', [schedDbTermId()])['n'] ?? 0);
    $approved = (int) (schedDbRow(
        "SELECT COUNT(*) AS n FROM scheduling_section_submissions sub JOIN scheduling_sections sec ON sec.id = sub.section_id
          WHERE sub.schedule_id = ? AND sec.term_id = ? AND sub.status = 'approved'",
        [$scheduleId, schedDbTermId()]
    )['n'] ?? 0);
    $hard = (int) (schedDbRow(
        "SELECT COUNT(*) AS n FROM scheduling_conflicts c
           JOIN scheduling_conflict_types t ON t.code = c.conflict_type_code
           JOIN scheduling_schedule_entries e ON e.id = c.entry_id
          WHERE e.schedule_id = ? AND c.status = 'open' AND t.severity = 'hard'",
        [$scheduleId]
    )['n'] ?? 0);
    return ['counts' => ['total' => $total, 'approved' => $approved], 'hard' => $hard, 'teachers' => $data['teachers'],
            'blocks' => $data['blocks'], 'rooms' => $data['rooms'], 'term' => schedDbCurrentTerm(), 'deadlines' => schedDbTermDeadlines()];
}
