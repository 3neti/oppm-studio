<?php

namespace App\Services;

use App\Data\OppmData;

final class BoardBookPdf
{
    private const INK = [18, 58, 53];

    private const TEAL = [9, 107, 90];

    public function __construct(private ?BoardBrand $brand = null) {}

    public function frontMatter(SheetPdf $pdf, string $font, OppmData $plan, string $from, string $to, bool $reconstructed): void
    {
        $pdf->AddPage();
        $pdf->Bookmark('Cover', 0, 0);
        $pdf->SetFillColor(...($this->brand?->ink ?? self::INK));
        $pdf->Rect(0, 0, 842, 596, 'F');
        if ($this->brand) {
            $this->brand->cover($pdf, $font);
        } else {
            $pdf->SetFillColor(...($this->brand?->ink ?? self::TEAL));
            $pdf->RoundedRect(46, 44, 36, 36, 8, '1111', 'F');
            $pdf->SetDrawColor(255, 255, 255);
            $pdf->SetLineWidth(1.6);
            $pdf->Rect(54, 54, 20, 16);
            $pdf->Line(54, 60, 74, 60);
            $pdf->Line(61, 60, 61, 70);
            $pdf->Line(61, 60, 74, 70);
            $pdf->Line(61, 70, 74, 60);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont($font, 'B', 19);
            $pdf->Text(93, 50, 'OPPM Studio');
        }
        $pdf->SetDrawColor(...($this->brand?->accent ?? [55, 106, 97]));
        $pdf->SetLineWidth(0.6);
        for ($i = 0; $i <= 8; $i++) {
            $pdf->Line(512 + 34 * $i, 140, 512 + 34 * $i, 412);
            $pdf->Line(512, 140 + 34 * $i, 784, 140 + 34 * $i);
        }
        foreach ([[0, 2], [1, 3], [2, 2], [3, 3], [4, 3], [5, 2], [5, 3], [7, 1]] as $row => [$offset,$length]) {
            for ($j = 0; $j < $length; $j++) {
                $pdf->SetFillColor(...($row < 4 ? ($this->brand?->light ?? [145, 225, 198]) : ($this->brand?->accent ?? [41, 148, 132])));
                $pdf->SetDrawColor(...($this->brand?->light ?? [145, 225, 198]));
                $pdf->SetLineWidth(1.4);
                $pdf->Rect(521 + 34 * ($offset + $j), 149 + 34 * $row, 16, 16, $row === 7 ? 'D' : 'F');
            }
        }
        $pdf->SetTextColor(...($this->brand?->light ?? [156, 231, 205]));
        $pdf->SetFont($font, 'B', 11);
        $pdf->Text(47, 145, $this->brand ? strtoupper($this->brand->classification).'     /     BOARD REPORT' : 'CONFIDENTIAL     /     BOARD USE ONLY');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($font, 'B', 48);
        $pdf->Text(44, 176, 'Board reporting');
        $pdf->Text(44, 229, 'book');
        $pdf->SetFont($font, '', 20);
        $pdf->MultiCell(438, 0, $plan->project(), 0, 'L', false, 1, 47, 318);
        $pdf->SetLineWidth(0.75);
        $pdf->SetDrawColor(...($this->brand?->accent ?? [73, 126, 115]));
        $pdf->Line(46, 454, 796, 454);
        foreach ([46 => ['REPORTING PERIOD', date('M j, Y', strtotime($from)).' – '.date('M j, Y', strtotime($to))], 349 => ['PROJECT LEADER', $plan->header->project_leader ?: 'Not recorded'], 601 => ['SOURCE', $reconstructed ? 'Reconstructed records' : 'Captured records']] as $x => [$label,$value]) {
            $pdf->SetTextColor(...($this->brand?->light ?? [156, 231, 205]));
            $pdf->SetFont($font, 'B', 10);
            $pdf->Text($x, 477, $label);
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont($font, '', 14);
            $pdf->MultiCell($x === 46 ? 290 : 235, 0, $value, 0, 'L', false, 1, $x, 500);
        }
        $pdf->AddPage();
        $pdf->Bookmark('Table of contents', 0, 0);
    }

    /** @param list<array{date:string,sheet:int,summary:int,origin:string}> $entries */
    public function finish(SheetPdf $pdf, string $font, array $entries): void
    {
        $total = $pdf->getNumPages();
        $pdf->setPage(2);
        $pdf->SetTextColor(...($this->brand?->ink ?? self::INK));
        $pdf->SetFont($font, 'B', 29);
        $pdf->Text(42, 38, 'Table of contents');
        $pdf->SetFont($font, '', 12);
        $pdf->Text(43, 89, count($entries).' meetings     /     '.$total.' pages     /     Select a page number to jump to that section.');
        $pdf->SetFillColor(...($this->brand?->ink ?? self::INK));
        $pdf->Rect(42, 128, 757, 50, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($font, 'B', 16);
        $pdf->Text(56, 142, 'Executive overview');
        $pdf->Text(740, 142, '03');
        $this->jump($pdf, 3, 42, 128, 757, 50);
        $pdf->SetTextColor(...($this->brand?->ink ?? self::TEAL));
        $pdf->SetFont($font, 'B', 10);
        foreach ([56 => 'MEETING DATE', 265 => 'RECORD', 522 => 'OPPM', 645 => 'MEETING SUMMARY'] as $x => $label) {
            $pdf->Text($x, 202, $label);
        }
        $step = min(62, 324 / count($entries));
        foreach ($entries as $i => $entry) {
            $y = 226 + $step * $i;
            $pdf->SetFillColor(...($i % 2 ? [246, 249, 248] : ($this->brand?->tint ?? [228, 242, 237])));
            $pdf->Rect(42, $y, 757, $step - 2, 'F');
            $pdf->SetTextColor(...($this->brand?->ink ?? self::INK));
            $pdf->SetFont($font, 'B', 12);
            $pdf->Text(56, $y + $step / 2 - 9, date('F j, Y', strtotime($entry['date'])));
            $pdf->SetFont($font, '', 11);
            $pdf->Text(265, $y + $step / 2 - 8, $entry['origin']);
            $pdf->SetTextColor(...($this->brand?->ink ?? self::TEAL));
            $pdf->SetFont($font, 'B', 13);
            foreach ([529 => 'sheet', 686 => 'summary'] as $x => $key) {
                $pdf->Text($x, $y + $step / 2 - 10, sprintf('%02d', $entry[$key]));
                $this->jump($pdf, $entry[$key], $x - 30, $y, 90, $step);
            }
        }
        $label = 'Cover';
        for ($page = 1; $page <= $total; $page++) {
            $pdf->setPage($page);
            $label = match ($page) {
                2 => 'Table of contents',3 => 'Executive overview',default => $label
            };
            foreach ($entries as $entry) {
                if ($page === $entry['sheet'] || $page === $entry['summary']) {
                    $label = $entry['date'].($page === $entry['sheet'] ? '    /    OPPM' : '    /    Meeting summary');
                }
            }
            $pdf->SetFillColor(...($this->brand?->ink ?? self::INK));
            $pdf->Rect(0, 574, 842, 22, 'F');
            $pdf->SetTextColor(...($this->brand?->tint ?? [209, 243, 233]));
            $pdf->SetFont($font, 'B', 8);
            $identity = ($this->brand?->name ?? 'OPPM STUDIO').'     /     '.strtoupper($this->brand?->classification ?? 'Confidential');
            if ($pdf->GetStringWidth($identity) > 290) {
                $pdf->SetFont($font, 'B', 8 * 290 / $pdf->GetStringWidth($identity));
            }
            $pdf->Text(34, 579, $identity);
            $pdf->SetFont($font, 'B', 8);
            $pdf->Text(337, 579, $label);
            if ($this->brand) {
                $pdf->Text(694, 579, $this->brand->revisionLabel());
                $width = $pdf->GetStringWidth($this->brand->reference);
                if ($width > 157) {
                    $pdf->SetFont($font, 'B', 8 * 157 / $width);
                }
                $pdf->Text(529, 579, $this->brand->reference);
                $pdf->SetFont($font, 'B', 8);
            }
            $pdf->Text(738, 579, sprintf('PAGE %02d / %02d', $page, $total));
            if ($page !== 2) {
                $this->jump($pdf, 2, 0, 574, 842, 21);
            }
        }
        $pdf->lastPage();
    }

    private function jump(SheetPdf $pdf, int $page, float $x, float $y, float $width, float $height): void
    {
        $link = $pdf->AddLink();
        $pdf->setLink($link, 0, $page);
        $pdf->Link($x, $y, $width, $height, $link);
    }

    /** @param list<array{date:string,plan:OppmData,metrics:array,meeting:BoardMeetingPdf,origin:string,items:array}> $packets */
    public function overview(SheetPdf $pdf, string $font, array $packets): void
    {
        $first = $packets[0];
        $last = last($packets);
        $summary = ExecutiveNarrative::generate($last['plan'], $last['metrics'], ['date' => $first['date'], 'scoreboard' => $first['metrics']], $first['plan']);
        $pdf->AddPage();
        $pdf->Bookmark('Executive overview', 0, 0);
        $pdf->SetFillColor(...($this->brand?->ink ?? self::INK));
        $pdf->Rect(0, 0, 842, 105, 'F');
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($font, 'B', 10);
        $pdf->Text(34, 16, ($this->brand?->name ?? 'OPPM STUDIO').'     /     BOARD REPORTING BOOK');
        $pdf->SetFont($font, 'B', 25);
        $pdf->Text(34, 35, 'Executive overview');
        $pdf->SetFont($font, '', 12);
        $pdf->MultiCell(770, 15, $last['plan']->project(), 0, 'L', false, 1, 34, 71, true, 0, false, false, 30, 'T', true);
        $pdf->SetFont($font, 'B', 12);
        $pdf->Text(596, 25, $first['date'].'   —   '.$last['date']);
        $pdf->SetFont($font, '', 10);
        $pdf->Text(596, 46, count($packets).' archived meetings');
        $pdf->SetTextColor(...($this->brand?->ink ?? self::TEAL));
        $pdf->SetFont($font, 'B', 11);
        $pdf->Text(34, 122, 'WHAT CHANGED');
        $pdf->SetTextColor(...($this->brand?->ink ?? self::INK));
        $size = 13;
        do {
            $pdf->SetFont($font, '', $size);
            $size -= 0.5;
        } while ($size >= 7 && $pdf->getStringHeight(774, $summary->text) > 66);
        $pdf->MultiCell(774, 0, $summary->text, 0, 'L', false, 1, 34, 143);

        $series = [];
        foreach ($packets as $packet) {
            $stats = app(PlanComparison::class)->progress($packet['plan']);
            $row = ['tasks' => ['Completed tasks', $stats['complete'], '', $stats['tasks']]];
            foreach ($packet['metrics'] as $metric) {
                $unit = $metric['currency'] ? ($metric['currency_code'] ?? 'USD') : '';
                $prefix = $unit === 'USD' ? '$' : ($unit ? $unit.' ' : '');
                $row[$unit.'|'.$metric['label']] = [$metric['label'], $metric['current'], $prefix, $metric['target']];
            }
            $row['risks'] = ['Immediate risks', count(array_filter($packet['plan']->risks(), fn (array $risk): bool => $risk['status'] === 'immediate')), '', null];
            $series[] = $row;
        }
        $pdf->SetFillColor(...($this->brand?->tint ?? [220, 239, 232]));
        $pdf->Rect(34, 215, 774, 28, 'F');
        $pdf->SetFont($font, 'B', 10);
        foreach ([44 => 'MEASURE', 237 => $first['date'], 380 => 'TREND', 513 => $last['date'], 663 => 'NET CHANGE'] as $x => $title) {
            $pdf->Text($x, 223, $title);
        }
        $y = 243;
        $step = min(38, 228 / count(last($series)));
        foreach (last($series) as $key => [$label,$end,$prefix]) {
            $points = array_map(fn (array $row): ?int => $row[$key][1] ?? null, $series);
            $values = array_filter($points, 'is_int');
            $low = min($values);
            $range = max($values) - $low;
            $pdf->SetDrawColor(214, 228, 224);
            $pdf->SetLineWidth(0.6);
            $pdf->Line(34, $y + $step, 808, $y + $step);
            $pdf->SetFont($font, 'B', 11);
            $pdf->SetTextColor(...($this->brand?->ink ?? self::INK));
            $pdf->Text(44, $y + 9, $label);
            foreach ([237 => $series[0], 513 => last($series)] as $x => $row) {
                $entry = $row[$key] ?? null;
                $display = $entry ? $prefix.number_format($entry[1]).($entry[3] !== null ? ' / '.$prefix.number_format($entry[3]) : '') : '—';
                $pdf->MultiCell(135, 14, $display, 0, 'L', false, 1, $x, $y + 9, true, 0, false, false, $step - 10, 'T', true);
            }
            $delta = $points[0] === null ? null : $end - $points[0];
            $pdf->SetTextColor(...($delta ? ($this->brand?->ink ?? self::TEAL) : [76, 97, 95]));
            $pdf->Text(663, $y + 9, $delta === null ? 'New' : ($delta === 0 ? 'Unchanged' : ($delta > 0 ? '+' : '−').$prefix.number_format(abs($delta))));
            $pdf->SetDrawColor(...($this->brand?->ink ?? self::TEAL));
            $pdf->SetFillColor(...($this->brand?->ink ?? self::TEAL));
            $pdf->SetLineWidth(1.6);
            $prior = null;
            foreach ($points as $i => $value) {
                if ($value === null) {
                    $prior = null;

                    continue;
                }
                $x = 382 + 90 * $i / (count($points) - 1);
                $v = $y + $step / 2 + ($range ? 7 - 14 * ($value - $low) / $range : 0);
                if ($prior) {
                    $pdf->Line($prior[0], $prior[1], $x, $v);
                }
                $pdf->Circle($x, $v, 2.4, 0, 360, 'F');
                $prior = [$x, $v];
            }
            $y += $step;
        }
        $actions = collect($last['items']);
        $closed = $actions->whereNotNull('closedOn')->count();
        $open = $actions->whereNull('closedOn');
        $overdue = $open->where('due', '<', $last['date'])->count();
        $pdf->SetFillColor(...($this->brand?->tint ?? [239, 247, 244]));
        $pdf->Rect(34, 488, 774, 51, 'F');
        $pdf->SetTextColor(...($this->brand?->ink ?? self::TEAL));
        $pdf->SetFont($font, 'B', 10);
        $pdf->Text(46, 495, 'BOARD ACTIONS AT '.$last['date']);
        $pdf->SetFont($font, 'B', 13);
        $pdf->Text(46, 512, $closed.' completed     /     '.$open->count().' open     /     '.$overdue.' overdue among open actions');
        $pdf->SetFont($font, '', 9);
        $pdf->SetTextColor(68, 97, 94);
        $pdf->Text(34, 550, 'Each line uses its own scale. Points represent meetings in date order. Values show actual / target where available.');
        $pdf->Text(654, 550, in_array('Reconstructed', array_column($packets, 'origin'), true) ? 'Includes reconstructed records' : 'Captured records');
    }
}
