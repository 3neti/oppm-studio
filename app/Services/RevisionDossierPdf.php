<?php

namespace App\Services;

final readonly class RevisionDossierPdf
{
    public function __construct(private SheetPdf $pdf, private string $font, private BoardBrand $brand) {}

    private function line(float $x, float $y, string $text, float $size, array $color, bool $bold = true): void
    {
        $this->pdf->SetTextColor(...$color);
        $this->pdf->SetFont($this->font, $bold ? 'B' : '', $size);
        $this->pdf->Text($x, $y, $text);
    }

    /** @param array<string,mixed> $report */
    public function prepend(array $report): void
    {
        $pdf = $this->pdf;
        $brand = $this->brand;
        $white = [255, 255, 255];
        $pages = $pdf->getNumPages();
        [$first, $last] = $report['pages'];
        $total = 2 + $pages + $first + $last;
        $range = sprintf('Rev. %02d to Rev. %02d', $report['from'], $report['to']);
        $pdf->SetTitle($report['project'].' - Revision dossier - '.$range);
        $pdf->AddPage();
        $pdf->SetFillColor(...$brand->ink);
        $pdf->Rect(0, 0, 842, 596, 'F');
        $brand->cover($pdf, $this->font, $range);
        $this->line(47, 142, strtoupper($brand->classification).'     /     '.strtoupper($report['kind']), 12, $brand->light);
        $this->line(44, 172, 'Revision dossier', 48, $white);
        $this->line(47, 246, $range, 24, $brand->tint);
        $pdf->SetFont($this->font, '', 18);
        $pdf->MultiCell(445, 0, $report['project'], 0, 'L', false, 1, 47, 307, true, 0, false, true, 84, 'T', true);
        $pdf->SetLineWidth(1.5);
        for ($n = 2; $n >= 0; $n--) {
            $x = 532 + 24 * $n;
            $y = 180 - 20 * $n;
            $pdf->SetDrawColor(...$brand->light);
            $pdf->SetFillColor(...$brand->ink);
            $pdf->Rect($x, $y, 202, 205, 'DF');
        }
        $this->line(551, 201, 'REVISION RECORD', 11, $brand->tint);
        foreach ([$report['from'], $report['to']] as $i => $number) {
            $x = 552 + 87 * $i;
            $pdf->SetFillColor(...($i ? [174, 234, 212] : [255, 221, 159]));
            $pdf->Rect($x, 239, 75, 69, 'F');
            $this->line($x + 18, 253, sprintf('%02d', $number), 32, $brand->ink);
        }
        $this->line(552, 337, count($report['changes']).(count($report['changes']) === 1 ? ' tracked change' : ' tracked changes'), 13, $white);
        $pdf->Line(46, 454, 796, 454);
        foreach ([46 => ['COMPARISON', $pages.' '.($pages === 1 ? 'page' : 'pages')], 326 => ['ARCHIVED REVISIONS', '2 documents'], 608 => ['DOSSIER LENGTH', $total.' pages']] as $x => [$key,$value]) {
            $this->line($x, 478, $key, 10, $brand->light);
            $this->line($x, 498, $value, 15, $white);
        }
        $pdf->AddPage();
        $this->line(42, 40, 'Table of contents', 30, $brand->ink);
        $this->line(43, 94, 'Select a section to open it. Use the dossier footer to return here.', 13, $brand->ink, false);
        $start = 3;
        foreach ([$pages, $first, $last] as $i => $count) {
            $y = 144 + 112 * $i;
            $source = $report['sources'][$i - 1] ?? null;
            $title = $i === 0 ? 'Executive comparison' : sprintf('Rev. %02d', $i === 1 ? $report['from'] : $report['to']).'    /    '.$source['classification'];
            $details = $i === 0 ? 'Executive update and revision changes' : $source['author'].'    /    '.$source['saved'].' UTC';
            $pdf->SetFillColor(...[$brand->ink, [255, 244, 221], [221, 246, 237]][$i]);
            $pdf->Rect(42, $y, 758, 100, 'F');
            $color = $i === 0 ? $white : $brand->ink;
            $this->line(64, $y + 17, $title, 18, $color);
            $pdf->SetFont($this->font, '', 11);
            $pdf->MultiCell(540, 0, $details, 0, 'L', false, 1, 64, $y + 53);
            $this->line(660, $y + 33, $count === 1 ? sprintf('Page %02d', $start) : sprintf('Pages %02d - %02d', $start, $start + $count - 1), 14, $color);
            $start += $count;
        }
        $this->line(43, 505, 'Original page numbers stay with each document. Dossier numbers run across all sections.', 11, $brand->ink, false);
        $pdf->movePage($pages + 1, 1);
        $pdf->movePage($pages + 2, 2);
    }
}
