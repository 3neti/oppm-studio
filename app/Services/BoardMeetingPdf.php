<?php

namespace App\Services;

final class BoardMeetingPdf
{
    private const INK = [18, 58, 53];

    private const MUTED = [68, 97, 94];

    /** @param list<array<string,mixed>> $items
     * @param list<array<string,mixed>> $reviews */
    public function __construct(private string $date, private array $items, private array $reviews, private ?string $origin = null, private ?ExecutiveNarrative $narrative = null, private ?array $linked = null) {}

    public function draw(SheetPdf $pdf, string $font, string $project, bool $book = false, ?BoardBrand $brand = null): void
    {
        $groups = ['Decisions made' => [], 'Open from earlier meetings' => [], 'Closed at this meeting' => []];
        $next = null;
        $results = [];
        foreach ($this->reviews as $review) {
            if ($review['date'] > $this->date) {
                continue;
            }
            $next = $review['next'];
            foreach ($review['decisionResults'] ?? [] as $id => $result) {
                $results[$id] = $result.'  /  '.$review['date'];
            }
        }
        foreach ($this->items as $item) {
            if ($item['date'] > $this->date || ($item['closedOn'] && $item['closedOn'] < $this->date)) {
                continue;
            }
            $group = $item['date'] === $this->date ? 'Decisions made' : ($item['closedOn'] === $this->date ? 'Closed at this meeting' : 'Open from earlier meetings');
            $item['status'] = $item['closedOn'] === $this->date ? 'Completed' : ($item['due'] < $this->date ? 'Overdue' : 'Outstanding');
            $groups[$group][] = $item;
        }
        $page = 0;
        $start = function () use ($pdf, $font, $project, $next, $book, $brand, &$page): float {
            $pdf->AddPage();
            $page++;
            $pdf->SetFillColor(...($brand?->ink ?? self::INK));
            $pdf->Rect(0, 0, 842, 108, 'F');
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont($font, 'B', 10);
            $pdf->Text(34, 18, ($brand ? $brand->name.'     /     BOARD RECORD               ' : 'OPPM STUDIO     /     BOARD RECORD                                      ').$this->date);
            $pdf->SetFont($font, 'B', 25);
            $pdf->Text(34, 36, 'Board meeting summary');
            $pdf->SetFont($font, '', 12);
            $pdf->MultiCell(770, 16, $project, 0, 'L', false, 1, 34, 74, true, 0, false, false, 30, 'T', true);
            $pdf->SetFont($font, 'B', 10);
            $pdf->Text(654, 20, 'NEXT REVIEW');
            $pdf->SetFont($font, 'B', 16);
            $pdf->Text(654, 41, $next > $this->date ? $next : 'Not scheduled');
            $pdf->SetTextColor(...self::MUTED);
            $pdf->SetFont($font, '', 9);
            $pdf->Text(34, $book ? 550 : 566, ($this->origin && $this->linked ? 'Linked plans frozen at review    /    ' : ($this->linked ? 'Current plans at export    /    ' : 'Status at close of meeting    /    ')).$this->date);
            if ($this->origin) {
                $pdf->Text(340, $book ? 550 : 566, $this->origin.' OPPM snapshot    /    '.$this->date);
            }
            if (! $book) {
                $pdf->Text(700, 566, 'SUMMARY     /     '.$page);
            }

            return 126;
        };
        $y = $start();
        if ($this->linked) {
            $rows = $this->linked;
            if ($this->narrative) {
                $rows[] = ['Parent update', $this->narrative->heading.'   /   '.$this->narrative->text, ''];
            }
            foreach ($rows as [$label, $text, $color]) {
                $pdf->SetFont($font, '', 11);
                $height = max(26, $pdf->getStringHeight(592, $text) + 11);
                if ($y + $height > 548) {
                    $y = $start();
                }
                $pdf->SetFillColor(...match ($color) {
                    'alert' => [255, 244, 219],
                    'closed' => [222, 245, 235],
                    default => [240, 246, 245],
                });
                $pdf->Rect(34, $y, 774, $height, 'F');
                $pdf->SetTextColor(...match ($color) {
                    'alert' => [134, 65, 4],
                    'closed' => [0, 99, 72],
                    default => self::INK,
                });
                $pdf->SetFont($font, 'B', 10);
                $pdf->Text(44, $y + 6, $label);
                $pdf->SetTextColor(...self::INK);
                $pdf->SetFont($font, '', 11);
                $pdf->MultiCell(592, 0, $text, 0, 'L', false, 1, 204, $y + 5);
                $y += $height + 3;
            }
            $y += 8;
        }
        if ($this->narrative && ! $this->linked) {
            $pdf->SetFont($font, '', 12);
            $height = $pdf->getStringHeight(742, $this->narrative->text);
            if ($y + $height + 39 > 548) {
                $y = $start();
            }
            $pdf->SetFillColor(...($brand?->tint ?? [241, 247, 245]));
            $pdf->Rect(34, $y, 774, $height + 39, 'F');
            $pdf->SetFillColor(...($brand?->accent ?? [10, 115, 98]));
            $pdf->Rect(34, $y, 3, $height + 39, 'F');
            $pdf->SetTextColor(...($brand?->ink ?? [9, 102, 88]));
            $pdf->SetFont($font, 'B', 10);
            $pdf->Text(48, $y + 7, 'EXECUTIVE UPDATE     /     '.$this->narrative->heading);
            $pdf->SetTextColor(...($brand?->ink ?? self::INK));
            $pdf->SetFont($font, '', 12);
            $pdf->MultiCell(742, 0, $this->narrative->text, 0, 'L', false, 1, 48, $y + 25);
            $y += $height + 51;
        }
        if ($this->linked && ! array_filter($groups)) {
            return;
        }
        foreach ($groups as $title => $rows) {
            $heading = true;
            if (! $rows && $y > 514) {
                $y = $start();
            }
            foreach ($rows ?: [null] as $row) {
                $height = 0;
                if ($row) {
                    $pdf->SetFont($font, 'B', 12);
                    $decisionHeight = $pdf->getStringHeight(385, $row['decision']);
                    $ownerHeight = $pdf->getStringHeight(182, $row['owner']);
                    $pdf->SetFont($font, '', 11);
                    $height = max(74, $decisionHeight + $pdf->getStringHeight(385, $row['action']) + 32, $ownerHeight + 49);
                }
                if ($y + $height + ($heading ? 30 : 0) > 550) {
                    $y = $start();
                    $heading = true;
                }
                if ($heading) {
                    $pdf->SetFillColor(...($brand?->tint ?? [224, 240, 235]));
                    $pdf->Rect(34, $y, 774, 26, 'F');
                    $pdf->SetTextColor(...($brand?->ink ?? self::INK));
                    $pdf->SetFont($font, 'B', 11);
                    $pdf->Text(44, $y + 6, $title.'   /   '.count($rows));
                    if ($row) {
                        $pdf->Text(448, $y + 6, 'Accountable owner');
                        $pdf->Text(650, $y + 6, 'Action status');
                    }
                    $y += 30;
                    $heading = false;
                }
                if (! $row) {
                    continue;
                }
                $pdf->SetTextColor(...self::MUTED);
                $pdf->SetFont($font, 'B', 9);
                $pdf->Text(44, $y + 4, strtoupper($row['outcome']).'    /    '.$row['date']);
                $pdf->SetTextColor(...($brand?->ink ?? self::INK));
                $pdf->SetFont($font, 'B', 12);
                $pdf->MultiCell(385, 0, $row['decision'], 0, 'L', false, 1, 44, $y + 19);
                $pdf->MultiCell(182, 0, $row['owner'], 0, 'L', false, 1, 448, $y + 19);
                $pdf->SetTextColor(...match ($row['status']) {
                    'Completed' => [8, 108, 81],'Overdue' => [174, 48, 42],default => [145, 83, 6]
                });
                $pdf->Text(650, $y + 19, $row['status']);
                $pdf->SetTextColor(...self::MUTED);
                $pdf->SetFont($font, '', 11);
                $pdf->MultiCell(385, 0, $row['action'], 0, 'L', false, 1, 44, $y + 22 + $decisionHeight);
                $pdf->Text(650, $y + 38, 'Due '.$row['due']);
                if (isset($results[$row['id']])) {
                    $pdf->SetFont($font, '', 9);
                    $pdf->Text(448, $y + 23 + $ownerHeight, $results[$row['id']]);
                }
                $y += $height;
            }
            $y += 9;
        }
    }

    /**
     * @param  array<string,mixed>  $report
     * @return iterable<array{string,string,string}>
     */
    public static function briefingRows(array $report): iterable
    {
        $grid = $report['grid'];
        $metric = $report['dashboard'];
        $parent = "{$grid['complete']} of {$grid['tasks']} tasks complete in the grid";
        $conflict = $metric && $metric['target'] == $grid['tasks'] && $metric['current'] != $grid['complete'];
        yield ['Parent progress', $parent.($conflict ? ". Dashboard shows {$metric['current']}. Reconcile before reporting." : '.'), $conflict ? 'alert' : ''];
        $counts = $report['counts'];
        yield ['Linked project', $report['title'].'   /   '.$report['leader'].'   /   '.$report['date'].'   /   Parent task '.str_replace('_', ' ', $report['parentStatus']), ''];
        yield ['Work completed', ($counts['complete'] ?? 0).' of '.$report['total'].' tasks complete   ·   '.($counts['in_progress'] ?? 0).' underway', ''];
        $metrics = [];
        foreach ($report['metrics'] as $item) {
            $prefix = ($item['currency'] ?? false) ? (($item['currency_code'] ?? 'USD').' ') : '';
            $metrics[] = $item['label'].'   '.$prefix.number_format($item['current']).' of '.number_format($item['target']);
        }
        if ($metrics) {
            yield ['Scoreboard', implode("\n", array_map(fn ($pair) => implode('     /     ', $pair), array_chunk($metrics, 2))), ''];
        }
        foreach (['Mismatch' => 'Plan discrepancies', 'Escalate' => 'Escalations'] as $kind => $label) {
            $flags = collect($report['flags'])->where('kind', $kind);
            if ($flags->isNotEmpty()) {
                yield [$label.'   /   '.$flags->count(), $flags->pluck('title')->implode('   ·   '), 'alert'];
            }
        }
        $risks = collect($report['risks'])->where('status', 'immediate');
        if ($risks->isNotEmpty()) {
            yield ['Immediate risks', $risks->pluck('title')->implode('   ·   '), 'alert'];
        }
        $actions = collect($report['recoveries']);
        $open = $actions->whereNull('closedOn');
        $verified = $actions->filter(fn ($t) => $t['status'] === 'Closed' && $t['closedOn'] && ! empty(last($t['history'])['review']) && collect($t['history'])->contains(fn ($e) => ! empty($e['evidence'])));
        yield ['Corrective actions', 'Open   '.$open->count().'     /     Accepted plans   '.$open->whereIn('status', ['Accepted', 'Evidence submitted', 'Evidence returned'])->count().'     /     Verified closures   '.$verified->count(), ''];
        foreach ($open->concat($verified) as $item) {
            $plan = collect($item['history'])->last(fn ($e) => ! empty($e['plan']));
            $closed = $item['closedOn'];
            $text = $item['owner'].'   /   '.($closed ? 'Closed '.$closed : 'Due '.$item['due']).'   /   '.$item['action'];
            if ($plan) {
                $text .= "\nRecovery plan (".$plan['finish'].')   '.$plan['plan'];
            }
            yield [$closed ? 'Verified closure' : $item['status'], $text, $closed ? 'closed' : ''];
        }
        if ($report['flags']) {
            yield ['Board follow-up', collect($report['flags'])->groupBy('owner')->map(fn ($flags, $owner) => $owner.' — '.$flags->map(fn ($flag) => $flag['code'] === 'risks' ? 'Review urgent risks.' : $flag['action'])->unique()->implode(' '))->implode("\n"), ''];
        }
    }
}
