<?php

namespace App\Services;

use App\Data\DashboardItemData;
use App\Data\InitiativeData;
use App\Data\OppmData;
use TCPDF;

class WorkPlanContent
{
    public function __construct(private TCPDF $pdf, private string $font, private float $dashboardTop) {}

    private function label(float $x, float $y, string $text, float $width, float $size = 7.5, string $style = '', int $gray = 0, bool $center = false, bool $vertical = false): void
    {
        if ($text === '') {
            return;
        }
        $pdf = $this->pdf;
        $pdf->StartTransform();
        $pdf->SetFont($text === 'Work Plan' && $this->font === 'arial' ? 'verdana' : $this->font, $style, $size);
        $pdf->SetTextColor($gray);
        $pdf->setFontStretching(100);
        $length = $pdf->GetStringWidth($text);
        if ($length > $width) {
            $pdf->setFontStretching(100 * $width / $length);
        } elseif ($center) {
            $x += ($width - $length) / 2;
        }
        if ($vertical) {
            $pdf->Rotate(90, $x, $y);
        }
        $pdf->Text($x, $y, $text, calign: 'L', valign: 'T');
        $pdf->StopTransform();
    }

    public function draw(OppmData $data): void
    {
        foreach ([36.75, 578.25] as $y) {
            $this->label(0, $y, 'Work Plan', 841.8, center: true);
        }
        $this->label(95.25, 57, 'Project Leader:', 80, 10.5, 'B');
        $this->label(176.25, 57, ($data->header->project_leader ?? 'Unassigned').($data->header->project_leader_role ? ' ('.$data->header->project_leader_role.')' : ''), 119, 10.5, 'B', 163);
        $this->label(303, 57, 'Project:', 41, 10.5, 'B');
        $this->label(346, 57, $data->project(), 268, 10.5, 'B', 163);
        $this->label(621, 57, 'Date:', 29, 10.5, 'B');
        $this->label(651, 57, $data->header->date ?? '', 62, 10.5, 'B', 163);
        $this->label(95.25, 75, 'Project Objective:', 78, 9, 'B');
        $this->label(175, 75, $data->wig(), 536, 9, 'B', 163);
        $this->label(45, 93.75, 'Objectives', 43, 7.5, 'B');
        $this->label(109.5, 93.75, 'Tasks', 100, 7.5, 'B');
        $this->label(350.25, 93.75, 'Timeline', 270, 7.5, 'B', center: true);
        $this->label(620.25, 93.75, 'Role', 95, 7.5, 'B', center: true);
        $this->matrix($data);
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
        $height = 214.5 / $data->initiatives->count();
        $hasProgress = false;
        foreach ($data->initiatives as $i => $task) {
            $hasProgress = $hasProgress || $task->completed_key_results || $task->completed_months;
            $y = 96.75 + ($i + 0.5) * $height;
            $this->label(94, $y + 2.7, (string) ($i + 1), 13, center: true);
            $this->label(110, $y + 2.7, $task->title, 149);
            $period = $task->start_month === $task->end_month
                ? 'Month '.$task->start_month
                : "Months {$task->start_month}–{$task->end_month}";
            if ($data->timeline->unit !== 'month') {
                $period = $data->timeline->dateFor($task->start_month)->format('j M');
                if ($task->end_month !== $task->start_month || $data->timeline->unit === 'week') {
                    $period .= '–'.$data->timeline->dateFor($task->end_month, true)->format('j M');
                }
            }
            $this->label(267, $y + 2.7, $period, 79, 7.5, 'I', 140);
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
            foreach ($roles as $j => $role) {
                $this->label(621 + $j * $roleWidth, $y + 2.7, $task->raci[$role['code']] ?? '', $roleWidth, center: true);
            }
        }
        if ($hasProgress) {
            $this->label(198, 93.75, 'Filled = completed     Open = remaining', 148, 7, 'I', 85);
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
            $this->label(94, $y, $risk->id, 13, center: true);
            $this->label(110, $y, $risk->title, 236);
            $this->label(354, $y, $risk->target_or_threshold ?? '', 262, 7.5, 'I', 95);
            foreach ($roles as $j => $role) {
                if ($risk->raci !== []) {
                    $this->label(621 + $j * $roleWidth, $y, $risk->raci[$role['code']] ?? '', $roleWidth, center: true);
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
            $this->label($x, 425, $data->timeline->unit === 'month' ? 'Month '.$month : $data->timeline->dateFor($month)->format('j M'), 31, 6.75, vertical: true);
            foreach ($data->timeline->stage_bands as $stage) {
                if ($stage->start_month === $month) {
                    $this->label($x, 449, $stage->label, 22, 5.25, 'B', 90, vertical: true);
                }
            }
        }
    }

    private function summary(OppmData $data): void
    {
        $this->label(93, 405.75, 'Major Tasks', 257.25, 9, 'B', center: true);
        $this->label(93, 516.75, 'Summary & Forecast', 257.25, 9, 'B', center: true);
        $this->label(96.847, 463.5, 'Objectives', 100, 9, 'B');
        $this->label(292.125, 438.75, 'Target Dates', 55.254, 9, 'B');
        $this->label(294, 492, 'Dashboard', 53, 9, 'B');
        $this->dashboard($data);
        if ($data->summary || $data->progress_forecast) {
            foreach ($this->forecast($data) as $i => [$heading, $entries]) {
                $y = 537.25 + 9.75 * $i;
                $this->label(97, $y, $heading, 54, 8, 'B');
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
    private function forecast(OppmData $data): array
    {
        $items = $data->measures();
        $completed = collect($data->initiatives->all())->filter(fn (InitiativeData $task): bool => array_diff(range($task->start_month, $task->end_month), $task->completed_months) === []
            && array_diff($task->key_results, $task->completed_key_results) === []
        )->count();
        $brief = (new RiskCommentary)->brief($data);
        $values = [
            '{complete}' => (string) $completed,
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
            $rows[] = [$heading, $text === '{actions}' ? $brief['actions'] : [trim(strtr($text, $values))]];
        }

        return $rows;
    }

    private function dashboard(OppmData $data): void
    {
        $headerY = $this->dashboardTop + 9.5;
        $rows = $data->measures();
        if (! $rows) {
            $this->label(355, $headerY, 'No measures supplied', 345);

            return;
        }
        $pdf = $this->pdf;
        $pdf->StartTransform();
        $pdf->SetLineWidth(0.4);
        $currentColor = [78, 226, 87];
        $targetColor = [31, 183, 20];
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
                $pdf->Rect(432, $y, 134, 5, 'DF', [], [247, 247, 247]);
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
}
