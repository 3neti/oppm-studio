<?php

namespace App\Services;

use App\Data\OppmData;
use Com\Tecnick\Pdf\Font\Import;
use Illuminate\Support\Facades\File;
use TCPDF;

class WorkPlanRenderer
{
    public const PAGE_SIZE = [841.8, 595.2];

    public const PANEL_CENTER = (390.75 + 529.5) / 2;

    /**
     * Fixture coordinates are PDF points from the Excel export, measured from the top left.
     * Label widths preserve Excel spacing across different font versions.
     */
    public function render(?OppmData $data = null, bool $a3 = false, bool $monochrome = false, bool $blank = false, ?BoardMeetingPdf $meeting = null, bool $summaryOnly = false, ?BoardBrand $brand = null): string
    {
        $pdf = $this->document($a3);
        $pdf->SetTitle(($blank ? 'Blank OPPM' : ($data?->project() ?? 'KwYC Check')).' — Work Plan');
        $hasSheetFonts = $this->registerFonts($pdf);
        if ($meeting) {
            $pdf->SetTitle($data->project().' — Board meeting summary');
        }
        if (! $summaryOnly) {
            $this->sheet($pdf, $data, $hasSheetFonts, $a3, $monochrome, $blank);
        }
        $font = $hasSheetFonts ? 'arimo' : 'helvetica';
        if ($meeting) {
            $meeting->draw($pdf, $font, $data->project(), $brand !== null, $brand);
        }
        if ($brand) {
            $brand->markPages($pdf, $font, $monochrome);
        }

        return $pdf->Output('', 'S');
    }

    /** @param array<string,mixed> $report */
    public function revisionReport(BoardBrand $brand, array $report): string
    {
        $pdf = $this->document(false);
        $font = $this->registerFonts($pdf) ? 'arimo' : 'helvetica';
        (new RevisionComparisonPdf($pdf, $font, $brand))->draw($report);
        if (isset($report['pages'])) {
            (new RevisionDossierPdf($pdf, $font, $brand))->prepend($report);
        }

        return $pdf->Output('', 'S');
    }

    public function weeklySummary(BoardBrand $brand, array $review, array $sections, ?OppmData $sheet = null): string
    {
        $pdf = $this->document(false);
        $font = $this->registerFonts($pdf) ? 'arimo' : 'helvetica';
        if ($sheet) {
            $this->sheet($pdf, $sheet, $font === 'arimo', false, false, false);
        }
        (new WeeklySummaryPdf($pdf, $font, $brand))->draw($review, $sections);

        return $pdf->Output('', 'S');
    }

    public function annotatedMap(OppmData $plan, array $mapping, bool $store, ?int $task, bool $presenter = false): string
    {
        $pdf = $this->document(true);
        $fonts = $this->registerFonts($pdf);
        $this->sheet($pdf, $plan, $fonts, true, false, false, true);
        (new AnnotatedExecutionMap($pdf, $fonts ? 'arimo' : 'helvetica'))->draw($plan, $mapping, $store, $task, $presenter);

        return $pdf->Output('', 'S');
    }

    private function document(bool $a3): SheetPdf
    {
        $pdf = new SheetPdf('L', 'pt', $a3 ? 'A3' : self::PAGE_SIZE);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false);
        $pdf->setCellPaddings(0, 0, 0, 0);

        return $pdf;
    }

    private function sheet(SheetPdf $pdf, ?OppmData $data, bool $hasSheetFonts, bool $a3, bool $monochrome, bool $blank, bool $annotated = false): void
    {
        $pdf->AddPage();
        if ($a3) {
            $pdf->StartTransform();
            if ($annotated) {
                $pdf->Translate(0, AnnotatedExecutionMap::OFFSET);
                $pdf->Scale(100 * AnnotatedExecutionMap::SCALE, 100 * AnnotatedExecutionMap::SCALE, 0, 0);
            } else {
                $pdf->Scale(100 * $pdf->getPageWidth() / self::PAGE_SIZE[0], 100 * $pdf->getPageHeight() / self::PAGE_SIZE[1], 0, 0);
            }
        }
        $diagonalWidth = $data?->presentation['diagonal_width'] ?? 1.0;
        $this->grid($pdf, $data, $diagonalWidth, $blank);
        if ($data || $blank) {
            (new WorkPlanContent($pdf, $hasSheetFonts ? 'arimo' : 'helvetica', self::PANEL_CENTER, $monochrome))->draw($data);
        } else {
            $this->drawReference($pdf, $hasSheetFonts);
        }
        if ($a3) {
            $pdf->StopTransform();
        }

    }

    /** @param list<array{date:string,plan:OppmData,metrics:array,meeting:BoardMeetingPdf,origin:string,items:array}> $packets */
    public function boardBook(array $packets, ?BoardBrand $brand = null): string
    {
        $pdf = $this->document(false);
        $hasSheetFonts = $this->registerFonts($pdf);
        $font = $hasSheetFonts ? 'arimo' : 'helvetica';
        $pdf->SetTitle(last($packets)['plan']->project().' — Board reporting book');
        $book = new BoardBookPdf($brand);
        if ($brand) {
            $pdf->SetAuthor($brand->name);
            $pdf->SetSubject($brand->classification.' / '.$brand->reference);
        }
        $book->frontMatter($pdf, $font, last($packets)['plan'], $packets[0]['date'], last($packets)['date'], in_array('Reconstructed', array_column($packets, 'origin'), true));
        $book->overview($pdf, $font, $packets);
        $entries = [];
        foreach ($packets as $packet) {
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetDrawColor(0, 0, 0);
            $pdf->SetLineWidth(0.5);
            $this->sheet($pdf, $packet['plan'], $hasSheetFonts, false, false, false);
            $pdf->Bookmark($packet['date'].' — OPPM', 0, 0);
            $sheet = $pdf->getPage();
            $entries[] = ['date' => $packet['date'], 'sheet' => $sheet, 'summary' => $sheet + 1, 'origin' => $packet['origin']];
            $packet['meeting']->draw($pdf, $font, $packet['plan']->project(), true, $brand);
            $pdf->Bookmark($packet['date'].' — Meeting summary', 0, 0, $sheet + 1);
        }
        $book->finish($pdf, $font, $entries);

        return $pdf->Output('', 'S');
    }

    public function canvas(?OppmData $data): SvgCanvas
    {
        $metrics = new SheetPdf('L', 'pt', self::PAGE_SIZE);
        $font = $this->registerFonts($metrics) ? 'arimo' : 'helvetica';
        $canvas = new SvgCanvas($metrics);
        $this->grid($canvas, $data, $data->presentation['diagonal_width'] ?? 1.0, $data === null);
        (new WorkPlanContent($canvas, $font, self::PANEL_CENTER))->draw($data);

        return $canvas;
    }

    private function drawReference(TCPDF $pdf, bool $hasSheetFonts): void
    {
        $layout = File::json(resource_path('oppm/kwyc/layout.json'));

        $pdf->SetLineWidth(0.35);
        foreach ($layout['markers'] as [$x, $baseline, $shape]) {
            $style = in_array($shape, ['dot', 'solid'], true) ? 'F' : 'D';
            if (in_array($shape, ['dot', 'ring'], true)) {
                $pdf->Circle($x + 3.34, $baseline - 3.25, 2.55, 0, 360, $style);
            } else {
                $pdf->Rect($x + 0.85, $baseline - 5.75, 5, 5, $style);
            }
        }

        $pdf->SetLineWidth(0.75);
        $pdf->Line(398.98, 463.83, 398.98, 521.09);
        foreach ([463.83, 482.75, 502.25, 521.09] as $y) {
            $pdf->Line(397.17, $y, 398.98, $y);
        }
        foreach ($layout['bars'] as [$x, $y, $width, $height, $color]) {
            $pdf->Rect($x, $y, $width, $height, 'DF', [], $color);
        }

        foreach ($layout['labels'] as [$x, $baseline, $size, $style, $vertical, $gray, $width, $text]) {
            $pdf->StartTransform();
            if ($vertical) {
                $pdf->Rotate(90, $x, $baseline);
            } elseif ($baseline > 530 && $baseline < 570) {
                $pdf->Rect(93.75, 530.25, 621, 38.25, 'CNZ');
            }
            $family = $hasSheetFonts
                ? ($text === 'Work Plan' ? 'opensans' : 'arimo')
                : (str_contains($text, '₱') ? 'dejavusans' : 'helvetica');
            $pdf->SetFont($family, $style, $size);
            $pdf->SetTextColor($gray);
            $pdf->setFontStretching(100);
            $pdf->setFontStretching(100 * $width / $pdf->GetStringWidth($text));
            $pdf->Text($x, $baseline, $text, _calign: 'L', _valign: 'T');
            $pdf->StopTransform();
        }

    }

    private function registerFonts(TCPDF $pdf): bool
    {
        $directory = rtrim(config('app.oppm_font_directory'), '/').'/';
        $faces = ['Arimo-Regular' => '', 'Arimo-Bold' => 'B', 'Arimo-Italic' => 'I', 'Arimo-BoldItalic' => 'BI', 'OpenSans-Regular' => ''];
        foreach (array_keys($faces) as $face) {
            if (! is_readable($directory.$face.'.ttf')) {
                return false;
            }
        }

        $cache = SheetPdf::fontCache();
        $lock = fopen($cache.'.import.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new \RuntimeException('Could not lock the sheet font cache.');
        }

        try {
            foreach ($faces as $face => $style) {
                $family = $face === 'OpenSans-Regular' ? 'opensans' : 'arimo';
                $metrics = $cache.$family.strtolower($style).'.json';
                if (! is_file($metrics)) {
                    new Import($directory.$face.'.ttf', $cache);
                }
                $pdf->AddFont($family, $style, $metrics, true);
            }
        } finally {
            fclose($lock);
        }

        return true;
    }

    private function grid(TCPDF|SvgCanvas $pdf, ?OppmData $data, float $diagonalWidth, bool $blank): void
    {
        $pdf->SetFillColor(192);
        $pdf->Rect(36, 380.25, 57.75, 11.25, 'F');
        $pdf->Rect(620.25, 380.25, 96, 11.25, 'F');
        $pdf->SetFillColor(0);
        $pdf->SetLineStyle(['color' => [215], 'width' => 0.75, 'dash' => 0]);
        $tasks = $data?->initiatives->count() ?? 22;
        $objectives = $data?->key_results->count() ?? 4;
        $months = $data?->timeline->horizon_months ?? 12;
        $roles = $data?->stakeholders->count() ?? 5;
        foreach ([[96, $tasks, (214.5 - ($data->presentation['task_entry_height'] ?? 0)) / $tasks], [321.75, 6, 9.75], [529.5, 4, 9.75]] as [$top, $rows, $height]) {
            for ($row = 1; $row < $rows; $row++) {
                $y = $top + $row * $height + 0.375;
                $pdf->Line($top === 529.5 ? 93 : 36, $y, 715.5, $y);
            }
        }
        foreach ([[36, 57 / $objectives, $objectives, 569.25], [350.25, 270 / $months, $months, self::PANEL_CENTER], [620.25, 93.75 / $roles, $roles, self::PANEL_CENTER]] as [$left, $pitch, $count, $bottom]) {
            for ($column = 1; $column < $count; $column++) {
                $x = $left + $pitch * $column + 0.375;
                $pdf->Line($x, 96, $x, 311.25);
                $pdf->Line($x, ($data || $blank) && $left === 350.25 ? 390.75 : 321.75, $x, $bottom);
            }
        }
        $pdf->Line(107.625, 85.5, 107.625, 390.75);
        $pdf->SetLineStyle(['color' => [0], 'width' => 1.5, 'dash' => 0]);
        $pdf->Rect(36, 45.75, 679.5, 523.5, 'D');
        foreach ([85.5, 96, 311.25, 321.75, 390.75] as $y) {
            $pdf->Line(36, $y, 715.5, $y);
        }
        $pdf->Line(93, 45.75, 93, 569.25);
        $pdf->Line(350.25, 85.5, 350.25, 529.5);
        $pdf->Line(620.25, 85.5, 620.25, self::PANEL_CENTER);
        $pdf->Line(93, 529.5, 715.5, 529.5);
        $pdf->SetLineWidth(0.75);
        $pdf->Line(36, 380.625, 715.5, 380.625);
        $left = 93;
        $right = 350.25;
        $top = 390.75;
        $bottom = 529.5;
        $pdf->SetLineWidth($diagonalWidth);
        $pdf->Line($left, $top, $right, $bottom);
        $pdf->Line($left, $bottom, $right, $top);
        $pdf->SetLineWidth(1.5);
        $pdf->Line(($left + $right) / 2, self::PANEL_CENTER, 715.5, self::PANEL_CENTER);
    }
}
