<?php

namespace App\Services;

final class WeeklySummaryPdf
{
    public function __construct(private SheetPdf $pdf, private string $font, private BoardBrand $brand) {}

    private function text(float $x, float $y, float $width, string $text, float $size, bool $bold = false, ?array $color = null): float
    {
        $this->pdf->SetTextColor(...($color ?? [29, 45, 67]));
        $this->pdf->SetFont($this->font, $bold ? 'B' : '', $size);
        $this->pdf->MultiCell($width, 0, $text, 0, 'L', false, 1, $x, $y);

        return $this->pdf->GetY();
    }

    private function box(float $x, float $y, float $width, float $height, array $fill): void
    {
        $this->pdf->SetFillColor(...$fill);
        $this->pdf->Rect($x, $y, $width, $height, 'F');
    }

    private function page(array $review): void
    {
        $this->pdf->AddPage();
        $this->box(0, 0, 842, 76, $this->brand->ink);
        $this->box(0, 0, 842, 4, $this->brand->accent);
        $this->text(28, 14, 566, 'WEEKLY MEETING SUMMARY     /     '.$this->brand->name, 10, true, $this->brand->tint);
        $this->pdf->SetFont($this->font, 'B', 21);
        $this->pdf->SetTextColor(255, 255, 255);
        $this->pdf->MultiCell(560, 0, $review['meeting']['project'] ?? 'Weekly review', 0, 'L', false, 1, 28, 31, true, 0, false, true, 39, 'T', true);
        $this->text(607, 17, 210, $review['date'].'    /    '.$review['cutoff'], 12, true, [255, 255, 255]);
        $this->text(607, 40, 210, 'Next review    '.$review['next'], 11, false, $this->brand->tint);
    }

    /** @param list<array{title:string,lines:list<string>}> $sections */
    public function draw(array $review, array $sections): void
    {
        $packet = $this->pdf->getNumPages() > 0;
        $this->pdf->SetTitle(($packet ? 'Weekly execution review packet' : 'Weekly meeting summary').' · '.$review['date']);
        $this->page($review);
        $firstSummaryPage = $this->pdf->getPage();
        if ($packet) {
            $this->text(607, 56, 210, $review['boardSnapshot']['origin'].' OPPM on page 1', 9, false, $this->brand->tint);
        }
        $this->text(28, 90, 140, 'WILDLY IMPORTANT GOAL', 9, true, $this->brand->ink);
        $y = $this->text(173, 88, 640, $review['wig'], 12, true) + 16;
        foreach ([[1, 2], [3, 4, 5]] as $column => $indices) {
            $this->pdf->setPage($firstSummaryPage);
            $x = 28 + 403 * $column;
            $top = $y;
            foreach ($indices as $index) {
                $section = $sections[$index];
                $heading = true;
                foreach ($section['lines'] as $line) {
                    $this->pdf->SetFont($this->font, '', 10.5);
                    $height = $this->pdf->getStringHeight(364, $line);
                    if ($top + $height + ($heading ? 34 : 0) > 552) {
                        $page = $this->pdf->getPage() + 1;
                        if ($page > $this->pdf->getNumPages()) {
                            $this->page($review);
                        } else {
                            $this->pdf->setPage($page);
                        }
                        $top = 94;
                        $heading = true;
                    }
                    if ($heading) {
                        $this->box($x, $top, 382, 25, $this->brand->tint);
                        $this->box($x, $top, 3, 25, $this->brand->accent);
                        $this->text($x + 10, $top + 5, 366, '0'.$index.'   '.$section['title'], 11, true, $this->brand->ink);
                        $top += 32;
                        $heading = false;
                    }
                    $top = $this->text($x + 9, $top, 364, $line, 10.5) + 8;
                }
                $top += 12;
            }
        }
        $this->brand->markPages($this->pdf, $this->font, false);
    }
}
