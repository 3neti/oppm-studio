<?php

namespace App\Services;

use App\Data\OppmData;

final class AnnotatedExecutionMap
{
    public const SCALE = 1.265;

    public const OFFSET = 35;

    private const INK = [15, 57, 57];

    private const COLORS = [1 => [0, 105, 92], 2 => [35, 86, 169], 3 => [155, 78, 7], 4 => [102, 62, 143]];

    public function __construct(private SheetPdf $pdf, private string $font) {}

    private function text(float $x, float $y, float $width, float $height, string $text, float $size, bool $bold = false, array $color = self::INK): void
    {
        $this->pdf->SetFont($this->font, $bold ? 'B' : '', $size);
        $this->pdf->SetTextColor(...$color);
        $this->pdf->MultiCell($width, 0, $text, 0, 'L', false, 1, $x, $y, true, 0, false, true, $height, 'T', true);
    }

    private function badge(int $number, float $x, float $y): void
    {
        $this->pdf->SetFillColor(...self::COLORS[$number]);
        $this->pdf->Circle($x, $y, 10, 0, 360, 'F');
        $this->text($x - 3.5, $y - 7.4, 12, 16, (string) $number, 12, true, [255, 255, 255]);
    }

    private function pointer(int $number, float $row, bool $left = false): void
    {
        $y = self::OFFSET + $row * self::SCALE;
        $x = $left ? 21 : 925;
        $this->pdf->SetDrawColor(...self::COLORS[$number]);
        $this->pdf->SetLineWidth(1.6);
        $this->pdf->Line($x, $y, $left ? 45 : 906, $y);
        $this->badge($number, $x, $y);
    }

    public function draw(OppmData $plan, array $mapping, bool $store, ?int $task, bool $presenter = false): void
    {
        $pdf = $this->pdf;
        $pdf->SetTitle(($presenter ? 'Private presenter copy · ' : 'Execution Map · ').$plan->project().' · '.$plan->header->date);
        $pdf->SetFillColor(...self::INK);
        $pdf->Rect(0, 0, 1191, 54, 'F');
        $this->text(28, 13, 220, 28, $presenter ? 'PRIVATE   /   PRESENTER' : 'EXECUTION MAP', $presenter ? 15 : 18, true, [255, 255, 255]);
        $this->text(253, 16, 610, 27, $plan->project(), 14, true, [209, 239, 231]);
        $this->text(950, 17, 215, 24, $plan->header->date, 13, true, [255, 255, 255]);
        $pdf->SetFillColor(242, 247, 246);
        $pdf->Rect(947, 75, 222, 692, 'F');
        $metrics = collect($plan->dashboard())->keyBy('label');
        $format = fn (array $m): string => $m['label'].' · '.($m['current'] ?? '—').' / '.$m['target'];
        $leads = $store ? ['Same day / 50'] : ($mapping['leads'] ?? [$mapping['lead_metric'] ?? '']);
        $lead = $metrics->only($leads);
        $forecast = collect(WorkPlanContent::forecast($plan))->mapWithKeys(fn (array $row): array => [$row[0] => implode(' ', $row[1])]);
        $note = $forecast->get('Decision') ?? $forecast->get('Progress') ?? $mapping['decision'] ?? 'Agree on an owner, a deliverable and the next review date.';
        $index = $forecast->keys()->search($forecast->has('Decision') ? 'Decision' : 'Progress');
        $leadText = $lead->map($format)->implode("\n");
        $score = $metrics->map($format)->implode("\n");
        if ($store) {
            $leadText = $plan->summary['Follow-up'];
            $score = $plan->summary['Progress'].' '.$plan->summary['Forecast'];
            if (str_starts_with($plan->header->date, 'Day 14 ')) {
                $leadText .= ' The target is 90%.';
                $score = $plan->summary['Progress'];
            }
        }
        $this->pointer(1, 75, true);
        if ($task !== null && $task >= 0 && $task < $plan->initiatives->count()) {
            $leadText = trim($leadText."\n".'Task '.($task + 1).' · '.$plan->initiatives()[$task]['title']);
            $this->pointer(2, 96 + ($task + 0.5) * (214.5 - ($plan->presentation['task_entry_height'] ?? 0)) / $plan->initiatives->count(), true);
        }
        $metric = array_search($lead->keys()->first(), array_column($plan->measures(), 'label'), true);
        if ($metric !== false) {
            $this->pointer(2, 473.625 + ($metric + 0.5) * 13.84375);
        }
        $this->pointer(3, 461);
        $this->pointer(4, 534 + ($index === false ? 0 : $index) * 9.75);
        $cards = [
            1 => ['Wildly important goal', 'What result matters?', $mapping['wig'] ?? $plan->wig()],
            2 => ['Lead measures', 'What can we influence?', $leadText ?: 'Choose a lead measure in Edit map.'],
            3 => ['Scoreboard', 'Are we on track?', $score ?: 'No dashboard readings.'],
            4 => ['Accountability', 'Who acts, and by when?', $note],
        ];
        foreach ($cards as $number => [$heading, $question, $body]) {
            $top = 94 + ($number - 1) * 171;
            $this->badge($number, 970, $top + 8);
            $this->text(987, $top, 178, 24, $heading, 13, true, self::COLORS[$number]);
            $this->text(961, $top + 31, 196, 22, $question, 12, true);
            $this->text(961, $top + 55, 194, 92, $body, 11.5);
            if ($number < 4) {
                $pdf->SetDrawColor(197, 217, 213);
                $pdf->SetLineWidth(0.7);
                $pdf->Line(961, $top + 152, 1155, $top + 152);
            }
        }
        $pdf->SetDrawColor(...self::INK);
        $pdf->Line(28, 788, 1164, 788);
        if ($presenter) {
            $cue = $store ? match ($plan->header->date) {
                'Day 1 of 30' => 'Ask Ana and Dan how they will verify paid orders and spending before the Day 14 review.',
                'Day 14 of 30' => 'Ask for afternoon coverage through Day 21. What will Ben and Ana report if replies improve but sales still lag?',
                default => 'Ask Ana and Cara what failed at checkout. Can the team sustain the order pace needed by Day 30?',
            } : ($mapping['decision'] ?? 'Which result needs a decision today? Confirm the owner, evidence and review date before closing.');
            $this->text(28, 799, 184, 26, 'PRIVATE SPEAKING CUE', 11, true, self::COLORS[4]);
            $this->text(218, 798, 940, 34, $cue, 12, true);

            return;
        }
        $this->text(28, 801, 865, 28, 'OPPM STUDIO    /    Follow the numbered markers from the goal to the next commitment.', 11, true);
        $this->text(950, 801, 220, 28, 'A3    /    ANNOTATED COPY', 11, true);
    }
}
