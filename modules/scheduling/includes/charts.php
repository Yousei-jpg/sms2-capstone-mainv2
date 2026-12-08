<?php
/**
 * SMS 2 - Class Schedule - charts for the dashboards (Group 6).
 *
 * Plain SVG and HTML, no chart library. Colours come from theme.css variables
 * (scheduling.css → .sched-chart*), so dark mode follows the theme.
 * Every chart has a table view: pass the same data to a table and add a
 * schedChartToggle() button. Hover and arrow-key reading: scheduling.js.
 */
declare(strict_types=1);

/** A "nice" top for an axis that starts at 0, and its tick step (about 4 steps). */
function schedChartScale(float $max): array
{
    if ($max <= 0) {
        return [4.0, 1.0];
    }
    $raw = $max / 4;
    $pow = 10 ** floor(log10($raw));
    $step = 10 * $pow;
    foreach ([1, 2, 2.5, 5] as $m) {
        if ($m * $pow >= $raw) {
            $step = $m * $pow;
            break;
        }
    }
    return [ceil($max / $step) * $step, $step];
}

/**
 * Line graph: one series, with an optional dashed second line: a reference (e.g. the pace needed)
 * or a second count drawn dashed so it differs by more than colour (e.g. items reviewed).
 *   $points  list of ['label' => x-axis label ('' = none), 'tip' => tooltip title,
 *            'value' => number or null (no data yet, e.g. a future day), 'ref' => optional number]
 *   $opts    unit (tooltip: "21 sign-ins"), aria (summary for screen readers),
 *            partial_last (true = the last point with a value is "so far": hollow marker),
 *            tip (fn(array $point): string, the tooltip text; default "<value> <unit>"),
 *            ref_label (text at the end of the reference line)
 */
function schedLineChart(string $id, array $points, array $opts = []): string
{
    $w = 480; $h = 230; $l = 34; $r = 16; $t = 14; $b = 30;
    $n = count($points);
    $values = array_values(array_filter(array_column($points, 'value'), static fn($v): bool => $v !== null));
    $refs = array_values(array_filter(array_map(static fn(array $p) => $p['ref'] ?? null, $points), static fn($v): bool => $v !== null));
    [$top, $step] = schedChartScale((float) max(array_merge($values, $refs) ?: [0]));
    $x = static fn(int $i): float => $n > 1 ? $l + ($w - $l - $r) * $i / ($n - 1) : $l;
    $y = static fn(float $v): float => $t + ($h - $t - $b) * (1 - $v / $top);
    $unit = $opts['unit'] ?? '';
    $partial = !empty($opts['partial_last']);
    $lastI = null;
    foreach ($points as $i => $p) {
        if ($p['value'] !== null) {
            $lastI = $i;
        }
    }

    $svg = '';
    for ($v = 0.0; $v <= $top + 1e-9; $v += $step) {
        $yy = round($y($v), 1);
        $svg .= '<line class="sched-chart-grid" x1="' . $l . '" x2="' . ($w - $r) . '" y1="' . $yy . '" y2="' . $yy . '"/>'
              . '<text class="sched-chart-axis" x="' . ($l - 8) . '" y="' . ($yy + 4) . '" text-anchor="end">' . e((string) (0 + $v)) . '</text>';
    }
    $path = '';
    $refPath = '';
    $tips = [];
    foreach ($points as $i => $p) {
        $px = round($x($i), 1);
        $hasValue = $p['value'] !== null;
        $py = round($y((float) ($hasValue ? $p['value'] : ($p['ref'] ?? 0))), 1);
        if ($hasValue) {
            $path .= ($path === '' ? 'M' : 'L') . $px . ' ' . $py;
        }
        if (isset($p['ref'])) {
            $refPath .= ($refPath === '' ? 'M' : 'L') . $px . ' ' . round($y((float) $p['ref']), 1);
        }
        if ($p['label'] !== '') {
            $svg .= '<text class="sched-chart-axis" x="' . $px . '" y="' . ($h - 8) . '" text-anchor="middle">' . e($p['label']) . '</text>';
        }
        $soFar = $partial && $i === $lastI;
        $text = isset($opts['tip']) ? (string) $opts['tip']($p)
            : $p['value'] . ($unit !== '' ? ' ' . $unit : '') . ($soFar ? ' so far' : '');
        $tips[] = ['x' => round($px / $w * 100, 2), 'y' => round($py / $h * 100, 2), 'px' => $px, 'py' => $py,
                   'title' => $p['tip'], 'text' => $text];
    }
    if ($refPath !== '') {
        $svg .= '<path class="sched-chart-ref" d="' . $refPath . '"/>';
        if (($opts['ref_label'] ?? '') !== '') {
            $endRef = end($points)['ref'] ?? null;
            if ($endRef !== null) {
                $svg .= '<text class="sched-chart-axis" x="' . round($x($n - 1) - 4, 1) . '" y="' . round($y((float) $endRef) - 8, 1) . '" text-anchor="end">' . e($opts['ref_label']) . '</text>';
            }
        }
    }
    $svg .= '<path class="sched-chart-line" d="' . $path . '"/>';
    if ($lastI !== null) {
        $last = $tips[$lastI];
        $svg .= '<circle class="sched-chart-dot' . ($partial ? ' is-partial' : '') . '" cx="' . $last['px'] . '" cy="' . $last['py'] . '" r="4.5"/>'
              . '<text class="sched-chart-value" x="' . ($last['px'] - 8) . '" y="' . ($last['py'] - 10) . '" text-anchor="end">'
              . e($points[$lastI]['value'] . ($partial ? ' so far' : '')) . '</text>';
    }
    // Hover layer: a crosshair and a marker moved by scheduling.js, and one wide hit column per point.
    $svg .= '<line class="sched-chart-cross" x1="0" x2="0" y1="' . $t . '" y2="' . ($h - $b) . '" hidden/>'
          . '<circle class="sched-chart-focus" cx="0" cy="0" r="5" hidden/>';
    $colW = $n > 1 ? ($w - $l - $r) / ($n - 1) : $w;
    foreach ($tips as $i => $tp) {
        $svg .= '<rect class="sched-chart-hit" data-i="' . $i . '" x="' . round($tp['px'] - $colW / 2, 1) . '" y="0" width="' . round($colW, 1) . '" height="' . $h . '"/>';
    }
    $data = array_map(static fn(array $tp): array => array_intersect_key($tp, array_flip(['x', 'y', 'px', 'py', 'title', 'text'])), $tips);
    return '<div class="sched-chart" id="' . e($id) . '" data-sched-chart="' . e(json_encode($data, JSON_THROW_ON_ERROR)) . '" tabindex="0"'
        . ' aria-label="' . e(($opts['aria'] ?? 'Line graph') . '. Use the left and right arrow keys to read each point.') . '">'
        . '<svg viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-hidden="true" preserveAspectRatio="xMidYMid meet">' . $svg . '</svg>'
        . '<div class="sched-chart-tip" role="status" aria-live="polite" hidden></div></div>';
}

/** A tiny trend line for a scorecard (decoration: the number beside it carries the value). */
function schedSparkline(array $values): string
{
    $w = 96; $h = 28;
    $n = count($values);
    $max = max($values ?: [1]) ?: 1;
    $pts = [];
    foreach (array_values($values) as $i => $v) {
        $pts[] = round($n > 1 ? 2 + ($w - 4) * $i / ($n - 1) : $w / 2, 1) . ',' . round($h - 3 - ($h - 6) * $v / $max, 1);
    }
    return '<svg class="sched-spark" viewBox="0 0 ' . $w . ' ' . $h . '" width="' . $w . '" height="' . $h . '" aria-hidden="true" focusable="false">'
        . '<polyline points="' . implode(' ', $pts) . '"/></svg>';
}

/**
 * Horizontal bars, one series, largest first is up to the caller.
 *   $rows list of ['label' => …, 'value' => number, 'url' => optional link, 'display' => optional text, e.g. '41%',
 *                  'tone' => optional 'muted' (grey bar, e.g. soft warnings) or 'danger' (red bar; say why in the label)]
 * Each value is written beside its bar, so the bars need no tooltip.
 * $max sets the full-width value (e.g. 100 for percentages); default = the largest value.
 */
function schedBarList(array $rows, string $unit = '', ?float $max = null): string
{
    $max = $max ?? (max(array_column($rows, 'value') ?: [1]) ?: 1);
    $out = '<ul class="sched-barlist">';
    foreach ($rows as $r) {
        $pct = max(1, round($r['value'] / $max * 100, 1));
        $value = $r['display'] ?? number_format($r['value']);
        $inner = '<span class="sched-barlist-label">' . e($r['label']) . '</span>'
            . '<span class="sched-barlist-track" aria-hidden="true"><span style="width:' . $pct . '%"></span></span>'
            . '<span class="sched-barlist-value">' . e($value) . '</span>';
        $aria = $r['label'] . ': ' . $value . ($unit !== '' ? ' ' . $unit : '');
        $out .= '<li' . (!empty($r['tone']) ? ' class="is-' . e($r['tone']) . '"' : '') . '>' . (!empty($r['url'])
            ? '<a class="sched-barlist-row" href="' . e($r['url']) . '" aria-label="' . e($aria) . '">' . $inner . '</a>'
            : '<span class="sched-barlist-row">' . $inner . '</span>') . '</li>';
    }
    return $out . '</ul>';
}

/** The "Table view" / "Chart view" switch for a chart and its table (ids without #). */
function schedChartToggle(string $chartId, string $tableId): string
{
    return '<button type="button" class="btn btn-sm btn-outline-secondary sched-chart-toggle" data-sched-chart-toggle="' . e($chartId) . '|' . e($tableId) . '" aria-pressed="false">'
        . smsIcon('ti-table', ['aria-hidden' => 'true']) . ' <span>Table view</span></button>';
}

/**
 * Columns, one series (e.g. teaching hours per day). The value is written above each column, so
 * the chart needs no tooltip; each column also carries its full text for screen readers.
 *   $rows list of ['label' => …, 'value' => number, 'display' => text above the column,
 *                  'aria' => full text, 'highlight' => true for the column to stand out]
 * The highlighted column is in the theme colour, the others grey.
 */
function schedColumnChart(string $id, array $rows): string
{
    $max = max(array_merge([0.0001], array_map('floatval', array_column($rows, 'value'))));
    $out = '<ul class="sched-cols" id="' . e($id) . '">';
    foreach ($rows as $r) {
        $pct = $r['value'] > 0 ? max(3, round($r['value'] / $max * 100, 1)) : 0;
        $out .= '<li class="sched-col' . (!empty($r['highlight']) ? ' is-on' : '') . '"><span class="visually-hidden">' . e($r['aria']) . '</span>'
            . '<span class="sched-col-track" aria-hidden="true"><span class="sched-col-value">' . e($r['display']) . '</span>'
            . '<span class="sched-col-bar" style="height:' . round($pct * 0.08, 2) . 'rem"></span></span>'
            . '<span class="sched-col-label" aria-hidden="true">' . e($r['label']) . '</span></li>';
    }
    return $out . '</ul>';
}

/**
 * Range plot: one row per item with a dot (the value), a bar (its likely range) and an
 * optional ring (a value to compare with, e.g. this term). The numbers are written beside
 * each row, so the plot needs no tooltip; the caller adds a Table view with the same numbers.
 *   $rows list of ['label' => …, 'value' => number, 'low' => number, 'high' => number,
 *                  'compare' => number or null, 'aria' => full text for screen readers]
 */
function schedRangePlot(string $id, array $rows): string
{
    $top = max(array_merge([1], array_column($rows, 'high'), array_filter(array_column($rows, 'compare'), static fn($v): bool => $v !== null)));
    [$max, $step] = schedChartScale((float) $top);
    $x = static fn(float $v): float => round($v / $max * 100, 2);
    $out = '<div class="sched-range" id="' . e($id) . '"><ul class="sched-range-list">';
    foreach ($rows as $r) {
        $range = $r['low'] . '–' . $r['high'];
        $out .= '<li class="sched-range-row" title="' . e($r['aria']) . '"><span class="visually-hidden">' . e($r['aria']) . '</span>'
            . '<span class="sched-range-label" aria-hidden="true">' . e($r['label']) . '</span>'
            . '<span class="sched-range-track" aria-hidden="true">'
            . '<span class="sched-range-band" style="left:' . $x($r['low']) . '%;width:' . max(0.8, $x($r['high']) - $x($r['low'])) . '%"></span>'
            . ($r['compare'] !== null ? '<span class="sched-range-ring" style="left:' . $x($r['compare']) . '%"></span>' : '')
            . '<span class="sched-range-dot" style="left:' . $x($r['value']) . '%"></span></span>'
            . '<span class="sched-range-value" aria-hidden="true">' . e($r['value'] . ' (' . $range . ')') . '</span></li>';
    }
    $out .= '</ul><div class="sched-range-axis" aria-hidden="true"><span></span><span class="sched-range-ticks">';
    for ($v = 0.0; $v <= $max + 0.001; $v += $step) {
        $out .= '<span style="left:' . $x($v) . '%">' . e(rtrim(rtrim(number_format($v, 1), '0'), '.')) . '</span>';
    }
    return $out . '</span><span></span></div></div>';
}

/**
 * Heatmap as a real table (it is its own table view): rows × columns of cells, darker = higher.
 *   $cells[row][col] = ['value' => 0..1, 'label' => visible text, 'title' => tooltip title,
 *                       'text' => tooltip text, 'aria' => full text for screen readers, 'url' => link]
 * Hover, focus and arrow keys show the tooltip (scheduling.js); a cell link opens its detail.
 */
function schedHeatmap(string $id, array $rowLabels, array $colLabels, array $cells, string $caption): string
{
    $out = '<div class="sched-heat" id="' . e($id) . '" data-sched-heat><div class="table-responsive">'
        . '<table class="sched-heat-table"><caption class="visually-hidden">' . e($caption) . '. Use the arrow keys to move between cells.</caption>'
        . '<thead><tr><td></td>';
    foreach ($colLabels as $c) {
        $out .= '<th scope="col">' . e($c) . '</th>';
    }
    $out .= '</tr></thead><tbody>';
    foreach ($rowLabels as $r => $rowLabel) {
        $out .= '<tr><th scope="row">' . e($rowLabel) . '</th>';
        foreach (array_keys($colLabels) as $c) {
            $cell = $cells[$r][$c] ?? ['value' => 0, 'label' => '', 'title' => '', 'text' => '', 'aria' => '', 'url' => null];
            $v = max(0.0, min(1.0, (float) $cell['value']));
            $inner = e($cell['label']);
            $attrs = ' aria-label="' . e($cell['aria']) . '" data-tip-title="' . e($cell['title']) . '" data-tip="' . e($cell['text']) . '"';
            $out .= '<td style="--heat:' . round($v * 100) . '%"' . ($v >= 0.65 ? ' class="is-dark"' : '') . '>'
                . ($cell['url'] ? '<a href="' . e($cell['url']) . '"' . $attrs . '>' . $inner . '</a>' : '<span tabindex="0"' . $attrs . '>' . $inner . '</span>')
                . '</td>';
        }
        $out .= '</tr>';
    }
    return $out . '</tbody></table></div><div class="sched-chart-tip" role="status" aria-live="polite" hidden></div></div>';
}
