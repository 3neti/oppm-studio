<?php

namespace App\Services;

final class RevisionComparisonPdf
{
    private const COLUMNS = [[30, 272], [304, 253], [559, 253]];

    private const INK = [25, 42, 63];

    public function __construct(private SheetPdf $pdf, private string $font, private BoardBrand $brand) {}

    private function text(float $x, float $y, float $w, string $text, float $size = 10, bool $bold = false, array $color = self::INK): float
    {
        $this->pdf->SetTextColor(...$color);
        $this->pdf->SetFont($this->font, $bold ? 'B' : '', $size);
        $this->pdf->MultiCell($w, 0, $text, 0, 'L', false, 1, $x, $y);

        return $this->pdf->GetY();
    }

    private function height(float $width, string $text, float $size = 10, bool $bold = false): float
    {
        $this->pdf->SetFont($this->font, $bold ? 'B' : '', $size);

        return $this->pdf->getStringHeight($width, $text);
    }

    private function box(float $x, float $y, float $w, float $h, array $color): void
    {
        $this->pdf->SetFillColor(...$color);
        $this->pdf->Rect($x, $y, $w, $h, 'F');
    }

    private function page(string $kind, string $project): float
    {
        $this->pdf->AddPage();
        $this->box(0, 0, 842, 72, $this->brand->ink);
        $this->box(0, 0, 842, 4, $this->brand->accent);
        $this->text(30, 14, 425, strtoupper($kind).'    /    '.$this->brand->name, 10, true, $this->brand->tint);
        $this->text(30, 31, 435, 'Revision comparison', 24, true, [255, 255, 255]);
        $this->text(473, 16, 338, $this->brand->reference, 11, true, [255, 255, 255]);
        $this->pdf->SetTextColor(...$this->brand->tint);
        $this->pdf->SetFont($this->font, '', 11);
        $this->pdf->MultiCell(338, 0, $project, 0, 'L', false, 1, 473, 35, true, 0, false, true, 32, 'T', true);

        return 84;
    }

    private function table(float $y, array $labels): float
    {
        foreach (self::COLUMNS as $i => [$x,$w]) {
            $this->box($x, $y, $w, 21, $this->brand->ink);
            $this->text($x + 8, $y + 5, $w - 16, $labels[$i], 9, true, [255, 255, 255]);
        }

        return $y + 22;
    }

    /** @param array{kind:string,project:string,from:int,to:int,sources:list<array{author:string,saved:string,classification:string,note:string}>,narrative:string,changes:list<array{date?:?string,label:string,before:string,after:string}>} $report */
    public function draw(array $report): void
    {
        $brand = $this->brand;
        $pdf = $this->pdf;
        $range = sprintf('Rev. %02d to Rev. %02d', $report['from'], $report['to']);
        $pdf->SetTitle($report['project'].' - '.$range);
        $pdf->SetAuthor($brand->name);
        $pdf->SetSubject($brand->reference.' / '.$range.' / '.$brand->classification);
        $newPage = fn (): float => $this->page($report['kind'], $report['project']);
        $y = $newPage();
        $labels = ['TRACKED FIELD', sprintf('Rev. %02d', $report['from']), sprintf('Rev. %02d', $report['to'])];
        $cards = [];
        $height = 0;
        foreach ($report['sources'] as $i => $source) {
            $details = $source['author'].'   /   '.$source['saved'].' UTC';
            $cards[] = [$labels[$i + 1].'    /    '.$source['classification'], $details, $source['note']];
            $height = max($height, 38 + $this->height(359, $details, 9, true) + $this->height(359, $source['note']));
        }
        foreach ($cards as $i => [$heading,$details,$note]) {
            $x = 30 + $i * 395;
            $this->box($x, $y, 387, $height, $i ? $brand->tint : [242, 245, 249]);
            $this->text($x + 14, $y + 7, 359, $heading, 11, true, $brand->ink);
            $bottom = $this->text($x + 14, $y + 24, 359, $details, 9, true);
            $this->text($x + 14, $bottom + 3, 359, $note);
        }
        $y += $height + 12;
        $this->text(30, $y, 782, 'Executive update', 14, true, $brand->ink);
        $y += 22;
        $lines = '';
        foreach (preg_split('/\s+/u', $report['narrative']) as $word) {
            foreach (mb_str_split($word, 100) as $piece) {
                $candidate = trim($lines.' '.$piece);
                if ($this->height(780, $candidate, 11) + $y > 550) {
                    $this->text(30, $y, 780, $lines, 11);
                    $y = $newPage();
                    $lines = '';
                }
                $lines = trim($lines.' '.$piece);
            }
        }
        $y = $this->text(30, $y, 780, $lines, 11) + 14;
        if ($report['changes']) {
            $labels[0] .= '    /    '.count($report['changes']);
            $header = true;
            foreach ($report['changes'] as $change) {
                $cells = [($change['date'] ?? null) ? $change['date'].'   ·   '.$change['label'] : $change['label'], $change['before'], $change['after']];
                $h = 0;
                foreach (self::COLUMNS as $i => [$x,$w]) {
                    $h = max($h, $this->height($w - 16, $cells[$i], 9.5, $i === 0) + 10);
                }
                if ($h > 450) {
                    abort(422, 'A comparison row is too long to fit on one page.');
                }
                if ($y + $h + ($header ? 22 : 0) > 562) {
                    $y = $newPage();
                    $header = true;
                }
                if ($header) {
                    $y = $this->table($y, $labels);
                    $header = false;
                }
                foreach (self::COLUMNS as $i => [$x,$w]) {
                    $this->box($x, $y, $w, $h, [[242, 245, 249], [255, 244, 221], [221, 246, 237]][$i]);
                    $this->text($x + 8, $y + 5, $w - 16, $cells[$i], 9.5, $i === 0);
                }
                $y += $h + 1;
            }
        }
        $brand->markPages($pdf, $this->font, false, $range);
        $pdf->SetSubject($brand->classification.' / '.$brand->reference.' / '.$range);
    }
}
