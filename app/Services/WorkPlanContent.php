<?php

namespace App\Services;

use App\Data\DashboardItemData;
use App\Data\InitiativeData;
use App\Data\OppmData;
use App\Data\TimelineData;
use TCPDF;

class WorkPlanContent
{
    /** Preserve the 38.085 pt title width of the Verdana reference at 7.5 pt. */
    public const TITLE_STRETCH = 107.08;

    private const STATUS = [
        'complete' => ['Completed', [31, 160, 54]],
        'in_progress' => ['In progress', [232, 167, 40]],
        'on_hold' => ['On hold', [183, 66, 46]],
        'not_started' => ['Not started', [140, 148, 155]],
    ];

    public function __construct(private TCPDF|SvgCanvas $pdf, private string $font, private float $dashboardTop, private bool $monochrome = false) {}

    /** @return list<int> */
    private function statusColor(string $status): array
    {
        if (! $this->monochrome) {
            return self::STATUS[$status][1];
        }

        return [match ($status) {
            'complete' => 125,
            'in_progress' => 165,
            'on_hold' => 42,
            'not_started' => 196,
        }];
    }

    private function label(float $x, float $y, string $text, float $width, float $size = 7.5, string $style = '', int $gray = 0, bool $center = false, bool $vertical = false): void
    {
        if ($text === '') {
            return;
        }
        $pdf = $this->pdf;
        $font = $text === 'Work Plan' && $this->font === 'arimo' ? 'opensans' : $this->font;
        if ($pdf instanceof SvgCanvas) {
            $pdf->label($x, $y, $text, $width, $font, $size, $style, $gray, $center, $vertical);

            return;
        }
        $pdf->StartTransform();
        $pdf->SetFont($font, $style, $size);
        $pdf->SetTextColor($gray);
        $pdf->setFontStretching($font === 'opensans' ? self::TITLE_STRETCH : 100);
        $length = $pdf->GetStringWidth($text);
        if ($length > $width) {
            $pdf->setFontStretching(100 * $width / $length);
        } elseif ($center) {
            $x += ($width - $length) / 2;
        }
        if ($vertical) {
            $pdf->Rotate(90, $x, $y);
        }
        $pdf->Text($x, $y, $text, _calign: 'L', _valign: 'T');
        $pdf->StopTransform();
    }

    /** TCPDF 7 restores the page graphics state but retains its internal pen settings. */
    private function resetMarkerStyle(): void
    {
        $this->pdf->SetDrawColor(0);
        $this->pdf->SetFillColor(0);
        $this->pdf->SetLineWidth(0.35);
    }

    public function draw(?OppmData $data): void
    {
        foreach ([36.75, 578.25] as $y) {
            $this->label(0, $y, 'Work Plan', 841.8, center: true);
        }
        $headerGray = ($data?->presentation['provisional'] ?? false) ? 42 : 163;
        $this->label(95.25, 57, 'Project Leader:', 80, 10.5, 'B');
        $this->label(176.25, 57, $data ? ($data->header->project_leader ?? 'Unassigned').($data->header->project_leader_role ? ' ('.$data->header->project_leader_role.')' : '') : '', 119, 10.5, 'B', $headerGray);
        $this->label(303, 57, 'Project:', 41, 10.5, 'B');
        $this->label(346, 57, $data?->project() ?? '', 268, 10.5, 'B', $headerGray);
        $this->label(621, 57, 'Date:', 29, 10.5, 'B');
        $report = $data->header->date ?? '';
        if ($data?->timeline->start_date && preg_match('/^Day (\d+) of /', $report, $matches)) {
            $report = $data->timeline->dateFor((int) $matches[1])->format('j M Y');
        }
        $this->label(651, 57, $report, 62, 10.5, 'B', $headerGray);
        $this->label(95.25, 75, 'Project Objective:', 78, 9, 'B');
        $this->label(175, 75, $data?->wig() ?? '', 536, 9, 'B', $headerGray);
        $this->label(45, 93.75, 'Objectives', 43, 7.5, 'B');
        $this->label(109.5, 93.75, 'Tasks', 100, 7.5, 'B');
        $heading = match ($data?->timeline->period_days) {
            TimelineData::MONTHLY => 'Timeline · Calendar months',
            14 => 'Timeline · Fortnight ending',
            7 => 'Timeline · Week ending',
            3 => $data->timeline->exclude_weekends ? 'Timeline · 3 working days per column' : 'Timeline · 3 days per column',
            default => 'Timeline',
        };
        if ($data?->presentation['provisional'] ?? false) {
            $heading = 'AI PROPOSAL  |  Relative months';
        }
        $this->label(350.25, 93.75, $heading, 270, 7.5, 'B', center: true);
        $this->label(620.25, 93.75, 'Role', 95, 7.5, 'B', center: true);
        if ($data) {
            $this->matrix($data);
        } else {
            $this->label(109.5, 319.5, 'Risks, Qualitatives and Other Metrics', 230, 7.5, 'B');
            $this->label(354, 319.5, 'Threshold', 240, 7.5, 'B');
            $this->label(621, 319.5, 'Owner', 93.75, 7.5, 'B', center: true);
            $this->label(110, 388, 'R = Responsible     A = Accountable     C = Consulted     I = Informed', 236, center: true);
        }
        $this->summary($data);
    }

    private function matrix(OppmData $data): void
    {
        $pdf = $this->pdf;
        $pdf->SetLineWidth(0.35);
        $objectives = $data->keyResults();
        $roles = $data->stakeholders();
        $roleWidth = 93.75 / count($roles);
        $objectiveWidth = 57 / count($objectives);
        $monthWidth = 270 / $data->timeline->horizon_months;
        $height = (214.5 - ($data->presentation['task_entry_height'] ?? 0)) / $data->initiatives->count();
        $colorTasks = $data->presentation['color_tasks'] ?? false;
        $hasReferences = collect($data->initiatives->all())->contains(fn (InitiativeData $task): bool => $task->tor_references !== []);
        $badgeX = $hasReferences ? 239 : 248;
        $badgeWidth = $hasReferences ? 37 : 46;
        $badgeHeight = min(11.2, $height - 0.75);
        $referenceX = $colorTasks ? $badgeX + $badgeWidth + 4 : 260;
        if ($hasReferences) {
            $research = collect($data->initiatives->all())->every(fn (InitiativeData $task): bool => (bool) preg_match('/^S[1-4] · /u', $task->tor_references[0] ?? ''));
            $this->label($referenceX, 93.75, $research ? 'Research sources' : 'TOR references', 347 - $referenceX, 7.5, 'B');
        }
        $referenceSize = min(5.75, $height / 2 - 0.2);
        $hasProgress = false;
        foreach ($data->initiatives as $i => $task) {
            $hasProgress = $hasProgress || $task->completed_key_results || $task->completed_months;
            $y = 96.75 + ($i + 0.5) * $height;
            $this->label(94, $y + 2.7, (string) ($i + 1), 13, center: true);
            if ($colorTasks) {
                $status = ($data->presentation['provisional'] ?? false) ? 'Proposed' : self::STATUS[$task->status()][0];
                $color = $this->statusColor($task->status());
                $pdf->StartTransform();
                $this->label(110, $y + 2.7, $task->title, $badgeX - 114);
                $tint = array_map(fn (int $channel): int => (int) round(255 - (255 - $channel) * 0.18), $color);
                $pdf->Rect($badgeX, $y - $badgeHeight / 2, $badgeWidth, $badgeHeight, 'F', [], $tint);
                $pdf->Rect($badgeX, $y - $badgeHeight / 2, 2.25, $badgeHeight, 'F', [], $color);
                $this->label($badgeX + 2.25, $y + 2.3, $status, $badgeWidth - 2.25, $hasReferences ? 6 : 6.75, 'B', 35, true);
                $marker = $this->monochrome ? [min(90, $color[0])] : $color;
                $pdf->SetDrawColor(...$marker);
                $pdf->SetFillColor(...$marker);
                $pdf->SetLineWidth(0.85);
            } else {
                $this->label(110, $y + 2.7, ($task->on_hold ? 'Hold | ' : '').$task->title, $task->tor_references === [] ? 149 : 143);
            }
            if ($task->tor_references !== []) {
                $width = 347 - $referenceX;
                $lines = $this->wrapReferences($task->tor_references, $width, $referenceSize);
                $pitch = $height / count($lines);
                foreach ($lines as $line => $reference) {
                    $baseline = $y + ($line + 0.5 - count($lines) / 2) * $pitch + $referenceSize * 0.35;
                    $this->label($referenceX, $baseline, $reference, $width, $referenceSize, gray: 70);
                }
            } else {
                $timeline = $data->timeline;
                $period = $timeline->periodLabel($task->start_month);
                if ($task->end_month !== $task->start_month || $timeline->unit === 'week' || ($timeline->period_days > 1 && ! $timeline->dateFor($task->start_month)->isSameDay($timeline->dateFor($task->end_month, true)))) {
                    $period = match (true) {
                        $timeline->unit === 'month' => "Months {$task->start_month}–{$task->end_month}",
                        $timeline->start_date === null => "Days {$task->start_month}–{$task->end_month}",
                        default => $period.'–'.$timeline->dateFor($task->end_month, true)->format('j M'),
                    };
                }
                $this->label($colorTasks ? 298 : 267, $y + 2.7, $period, $colorTasks ? 49 : 79, 7.5, 'I', $colorTasks ? 90 : 140);
            }
            foreach ($objectives as $j => $result) {
                if (in_array($result['id'], $task->key_results, true)) {
                    $style = in_array($result['id'], $task->completed_key_results, true) ? 'F' : 'D';
                    $pdf->Circle(36.75 + ($j + 0.5) * $objectiveWidth, $y, 2.55, 0, 360, $style);
                }
            }
            for ($month = $task->start_month; $month <= $task->end_month; $month++) {
                $style = in_array($month, $task->completed_months, true) ? 'F' : 'D';
                $pdf->Rect(351 + ($month - 0.5) * $monthWidth - 2.5, $y - 2.5, 5, 5, $style);
            }
            if ($colorTasks) {
                $pdf->StopTransform();
                $this->resetMarkerStyle();
            }
            foreach ($roles as $j => $role) {
                $this->label(621 + $j * $roleWidth, $y + 2.7, $task->raci[$role['code']] ?? '', $roleWidth, center: true);
            }
        }
        if ($hasProgress) {
            $this->label($hasReferences ? 138 : 198, 93.75, 'Filled = completed     Open = remaining', $hasReferences ? 118 : 148, 7, 'I', 85);
        }
        $this->label(109.5, 319.5, 'Risks, Qualitatives and Other Metrics', 230, 7.5, 'B');
        if (collect($data->risks())->contains(fn (array $risk): bool => ! empty($risk['objective_impact']))) {
            foreach ($objectives as $j => $result) {
                $this->label(36.75 + $j * $objectiveWidth, 319.5, $result['id'], $objectiveWidth, 4.75, 'B', center: true);
            }
            $pdf->Circle(254, 316.8, 2.25, 0, 360, 'F');
            $this->label(259, 319.5, 'Direct', 32, 7);
            $pdf->Circle(294, 316.8, 2.25);
            $this->label(299, 319.5, 'Indirect', 45, 7);
        }
        $this->label(354, 319.5, 'Threshold', 240, 7.5, 'B');
        $hasRiskRoles = collect($data->risks())->contains(fn (array $risk): bool => ! empty($risk['raci']));
        if ($hasRiskRoles) {
            foreach ($roles as $j => $role) {
                $this->label(621 + $j * $roleWidth, 319.5, $role['code'], $roleWidth, 6, 'B', center: true);
            }
        } else {
            $this->label(621, 319.5, 'Owner', 93.75, 7.5, 'B', center: true);
        }
        foreach ($data->risks as $i => $risk) {
            $y = 330 + 9.75 * $i;
            [$caption, $palette] = match ($risk->status) {
                'resolved' => ['Resolved', 'complete'],
                'pending' => ['Pending', 'in_progress'],
                'immediate' => ['Immediate attention', 'on_hold'],
                default => match ($risk->dependency_role) {
                    'blocker' => [$risk->dependency.' blocker', 'on_hold'],
                    'watch' => [$risk->dependency.' watch', 'in_progress'],
                    default => [null, null],
                },
            };
            if (($data->presentation['provisional'] ?? false) && $risk->review_day) {
                $caption = 'Review M'.$risk->review_day;
            }
            $highlight = $palette !== null;
            $urgent = $palette === 'on_hold';
            if ($highlight) {
                $color = $this->statusColor($palette);
                $tint = array_map(fn (int $channel): int => (int) round(255 - (255 - $channel) * 0.18), $color);
                $pdf->StartTransform();
                $pdf->Rect(108, $y - 7.5, 241.5, 9, 'F', [], $tint);
                $pdf->Rect(265, $y - 7.5, 2.25, 9, 'F', [], $color);
                $this->label(271, $y, $caption, 76, 7, 'B');
                $marker = $this->monochrome ? [min(90, $color[0])] : $color;
                $pdf->SetDrawColor(...$marker);
                $pdf->SetFillColor(...$marker);
                $pdf->SetLineWidth(0.85);
            }
            foreach ($objectives as $j => $result) {
                $impact = $risk->objective_impact[$result['id']] ?? null;
                if ($impact !== null) {
                    $style = match ($impact) {
                        'direct' => 'F',
                        'indirect' => 'D',
                    };
                    $pdf->Circle(36.75 + ($j + 0.5) * $objectiveWidth, $y - 2.6, 2.55, 0, 360, $style);
                }
            }
            if ($highlight) {
                $pdf->StopTransform();
                $this->resetMarkerStyle();
            }
            $this->label(94, $y, $risk->id, 13, center: true);
            $this->label(110, $y, $risk->title, $highlight ? 152 : 236, 7.5, $urgent ? 'B' : '');
            $this->label(354, $y, $risk->target_or_threshold ?? '', 262, 7.5, 'I', 95);
            foreach ($roles as $j => $role) {
                if ($risk->raci !== []) {
                    $assignment = $risk->raci[$role['code']] ?? '';
                    $x = 621 + $j * $roleWidth;
                    if ($highlight && in_array($assignment, ['R', 'A', 'A/R'], true)) {
                        $pdf->StartTransform();
                        $pdf->Rect($x + 0.5, $y - 7.5, $roleWidth - 1, 9, 'F', [], $color);
                        $this->label($x, $y, $assignment, $roleWidth, 7.5, 'B', $urgent ? 255 : 0, center: true);
                        $pdf->StopTransform();
                        $pdf->SetFillColor(0);
                    } else {
                        $this->label($x, $y, $assignment, $roleWidth, center: true);
                    }
                } elseif (in_array($role['code'], explode('/', $risk->owner ?? ''), true)) {
                    $pdf->Circle(621 + ($j + 0.5) * $roleWidth, $y - 2.6, 2.25, 0, 360, 'F');
                }
            }
        }
        $this->label(110, 388, 'R = Responsible     A = Accountable     C = Consulted     I = Informed', 236, center: true);
        foreach ($objectives as $i => $result) {
            $this->label(39.5 + ($i + 0.5) * $objectiveWidth, 562, ($result['title'] ?? $result['short_label']).'  /  '.$result['target'], 166, 8, vertical: true);
        }
        foreach ($roles as $i => $role) {
            $this->label(623.5 + ($i + 0.5) * $roleWidth, 446, $data->presentation['role_labels'][$role['code']] ?? $role['name'], 51, 6.75, vertical: true);
        }
        for ($month = 1; $month <= $data->timeline->horizon_months; $month++) {
            $x = 353.25 + ($month - 0.5) * $monthWidth;
            $this->label($x, 425, $data->timeline->periodLabel($month, true), 31, 6.75, vertical: true);
            foreach ($data->timeline->stage_bands as $stage) {
                if ($stage->start_month === $month) {
                    $this->label($x, 449, $stage->label, 22, 5.25, 'B', 90, vertical: true);
                }
            }
        }
    }

    /**
     * @param  list<string>  $references
     * @return list<string>
     */
    private function wrapReferences(array $references, float $width, float $size): array
    {
        $words = explode(' ', implode('; ', $references));
        $first = array_shift($words);
        foreach ($words as $index => $word) {
            $candidate = $first.' '.$word;
            if ($this->pdf->GetStringWidth($candidate, $this->font, '', $size) > $width) {
                return [$first, implode(' ', array_slice($words, $index))];
            }
            $first = $candidate;
        }

        return [$first];
    }

    private function summary(?OppmData $data): void
    {
        $this->label(93, 405.75, 'Major Tasks', 257.25, 9, 'B', center: true);
        $this->label(93, 516.75, 'Summary & Forecast', 257.25, 9, 'B', center: true);
        $this->label(96.847, 463.5, 'Objectives', 100, 9, 'B');
        $this->label(292.125, 438.75, 'Target Dates', 55.254, 9, 'B');
        $this->label(294, 492, 'Dashboard', 53, 9, 'B');
        if (! $data) {
            foreach ([355 => 'Measure', 573 => 'Current', 644 => 'Target'] as $x => $label) {
                $this->label($x, 471, $label, 65, 7, 'B');
            }
            $this->pdf->SetLineStyle(['color' => [215], 'width' => 0.75, 'dash' => 0]);
            foreach ([474, 488, 502, 516] as $y) {
                $this->pdf->Line(351, $y, 714.75, $y);
            }

            return;
        }
        $this->dashboard($data);
        if ($data->summary || $data->progress_forecast) {
            foreach (self::forecast($data) as $i => [$heading, $entries]) {
                $y = 537.25 + 9.75 * $i;
                $status = $data->presentation['summary_status'][$heading] ?? null;
                if ($status !== null) {
                    $color = $this->statusColor($status);
                    $tint = array_map(fn (int $channel): int => (int) round(255 - (255 - $channel) * 0.18), $color);
                    $this->pdf->StartTransform();
                    $this->pdf->Rect(94, $y - 7.5, 620, 9, 'F', [], $tint);
                    $this->pdf->Rect(94, $y - 7.5, 57, 9, 'F', [], $color);
                    $this->pdf->StopTransform();
                }
                $this->label(97, $y, $heading, 54, 8, 'B', $status === 'on_hold' ? 255 : 0);
                $width = 560 / count($entries);
                foreach ($entries as $column => $entry) {
                    $this->label(154 + $width * $column, $y, $entry, $width - 5, 8);
                }
            }

            return;
        }

        if (! $data->investment_thesis) {
            $this->label(97, 537.25, $data->subtitle() ?: $data->wig(), 614, 8, 'B');

            return;
        }
        $triangle = $data->triangle();
        $lines = [$data->subtitle(), $triangle['top']['text'].' '.$triangle['middle']['text'], $triangle['bottom']['text'], $data->one_sentence_story ?? ''];
        foreach ($lines as $i => $line) {
            $this->label(95.25, 537.75 + 9.75 * $i, $line, 617, 7.5, $i === 0 ? 'B' : '');
        }
    }

    /** @return list<array{string, list<string>}> */
    public static function forecast(OppmData $data): array
    {
        $items = $data->measures();
        $counts = array_count_values(array_map(fn (InitiativeData $task): string => $task->status(), $data->initiatives->all()));
        $brief = (new RiskCommentary)->brief($data);
        $values = [
            '{not_started}' => (string) ($counts['not_started'] ?? 0),
            '{complete}' => (string) ($counts['complete'] ?? 0),
            '{in_progress}' => (string) ($counts['in_progress'] ?? 0),
            '{on_hold}' => (string) ($counts['on_hold'] ?? 0),
            '{total}' => (string) $data->initiatives->count(),
            '{status}' => $brief['status'],
            '{exposure}' => $brief['exposure'],
        ];
        foreach ($items as $key => $item) {
            foreach ($item as $field => $value) {
                $values['{'.$key.'.'.$field.'}'] = $value ?? 'Unconfirmed';
            }
        }
        if (isset($data->presentation['pipeline'])) {
            $pipeline = $data->presentation['pipeline'];
            $input = $items[$pipeline['input']];
            $output = $items[$pipeline['output']];
            $actual = DashboardItemData::amount($output['current']);
            $remaining = max(0, DashboardItemData::amount($output['target']) - $actual);
            $available = max(0, DashboardItemData::amount($input['current']) - $actual);
            $needed = max(0, $remaining - $available);
            $state = match (true) {
                $remaining == 0 => 'met',
                $needed == 0 => 'covered',
                $available == 0 => 'empty',
                default => 'pending',
            };
            $values['{outlook}'] = strtr($data->presentation['outlook'][$state], [
                '{remaining}' => $remaining, '{available}' => $available, '{needed}' => $needed,
            ]);
        }
        $rows = [];
        foreach ($data->summary ?: ['Progress' => '{complete} of {total} initiatives complete.', 'Performance' => '{status}', 'Actions' => '{actions}', 'Forecast' => '{exposure}'] as $heading => $text) {
            if (isset($data->presentation['live_forecasts'][$heading])) {
                $rows[] = [$heading, [$data->presentation['live_forecasts'][$heading]]];

                continue;
            }
            $rows[] = [$heading, $text === '{actions}' ? $brief['actions'] : [trim(strtr($text, $values))]];
        }

        return $rows;
    }

    private function dashboard(OppmData $data): void
    {
        if (($data->presentation['dashboard'] ?? null) === 'task_status') {
            $this->taskStatus($data);

            return;
        }
        $headerY = $this->dashboardTop + 9.5;
        $rows = $data->measures();
        if (! $rows) {
            $this->label(355, $headerY, 'No measures supplied', 345);

            return;
        }
        $pdf = $this->pdf;
        $pdf->StartTransform();
        $pdf->SetDrawColor(0);
        $pdf->SetLineWidth(0.4);
        $currentColor = $this->monochrome ? [165] : [78, 226, 87];
        $targetColor = $this->monochrome ? [55] : [31, 183, 20];
        $this->label(355, $headerY, 'Measure', 70, 7, 'B');
        $planned = collect($rows)->every(fn (array $row): bool => $row['current'] === null);
        $sharedScale = ($data->presentation['chart_scale'] ?? '') === 'shared';
        $maximum = $sharedScale ? collect($rows)->max(fn (array $row): float => max(DashboardItemData::amount($row['target']), DashboardItemData::amount($row['current']))) : 0;
        $this->label(432, $headerY, $sharedScale ? 'Quantity' : ($planned ? 'Required scope' : 'Progress against each target'), 134, 7, 'B');
        foreach ([[573, 'Current', $currentColor], [644, 'Target', $targetColor]] as [$x, $heading, $color]) {
            if ($planned && $heading === 'Current') {
                $this->label($x, $headerY, 'Verified', 54, 7, 'B');

                continue;
            }
            $pdf->Rect($x, $headerY - 5, 5, 5, 'DF', [], $color);
            $this->label($x + 8, $headerY, $heading, 51, 7, 'B');
        }

        $y = $headerY + 4;
        $pitch = (529.5 - $y - 0.5) / 4;
        foreach ($rows as $row) {
            $label = $row['label'];
            $current = $row['current'] ?? '—';
            $target = $row['target'] ?? '—';
            $actualValue = DashboardItemData::amount($current);
            $targetValue = DashboardItemData::amount($target);
            $scale = 134 / max($maximum, $actualValue, $targetValue, 1);
            if (! $planned) {
                $pdf->Rect(432, $y, 134, 5, 'DF', [], [247]);
            }
            if ($actualValue > 0) {
                $pdf->Rect(432, $y, $actualValue * $scale, 5, 'DF', [], $currentColor);
            }
            if ($targetValue > 0) {
                $pdf->Rect(432, $y + ($planned ? 1 : 5), $targetValue * $scale, $planned ? 8 : 5, 'DF', [], $targetColor);
            }
            if (isset($row['secondary_target'])) {
                $current .= ' ('.$row['secondary_current'].')';
                $target .= ' ('.$row['secondary_target'].')';
            }
            $this->label(355, $y + 7.5, $label, 74);
            $this->label(573, $y + 7.5, $current, 67);
            $this->label(644, $y + 7.5, $target, 67, 7.5, 'B');
            $y += $pitch;
        }
        $pdf->StopTransform();
    }

    private function taskStatus(OppmData $data): void
    {
        $groups = [];
        foreach ($data->initiatives as $index => $task) {
            $groups[$task->status()][] = $index + 1;
        }
        $total = $data->initiatives->count();
        $y = $this->dashboardTop + 10;
        foreach ([355 => $data->presentation['dashboard_title'] ?? 'Task status', 430 => 'Share of all tasks', 568 => 'Count', 607 => 'Share', 646 => 'Task numbers'] as $x => $heading) {
            $this->label($x, $y, $heading, 65, 7.5, 'B');
        }
        $rows = self::STATUS;
        $rows['on_hold'][0] = $data->presentation['hold_label'] ?? $rows['on_hold'][0];
        if (! isset($groups['not_started'])) {
            unset($rows['not_started']);
        }
        $this->pdf->SetLineWidth(0.35);
        foreach ($rows as $key => [$label]) {
            $color = $this->statusColor($key);
            $numbers = $groups[$key] ?? [];
            $count = count($numbers);
            $fraction = $count / $total;
            $y += 51 / count($rows);
            $this->label(355, $y, $label, 70);
            $this->pdf->Rect(430, $y - 7, 128, 8, 'DF', [], [245]);
            if ($count > 0) {
                $this->pdf->Rect(430, $y - 7, 128 * $fraction, 8, 'DF', [], $color);
            }
            $this->label(568, $y, "{$count} of {$total}", 35, 7.5, 'B');
            $this->label(607, $y, number_format(100 * $fraction, 1).'%', 35);
            $this->label(646, $y, implode(', ', $numbers), 66);
        }
    }
}
