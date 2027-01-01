<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

final readonly class BoardBrand
{
    /** @var list<int> */
    public array $ink;

    /** @var list<int> */
    public array $accent;

    /** @var list<int> */
    public array $tint;

    /** @var list<int> */
    public array $light;

    public function __construct(public string $name, public string $reference, public string $classification, string $color, public ?UploadedFile $logo, public int $revision = 1)
    {
        $this->accent = array_map('hexdec', str_split(substr($color, 1), 2));
        $this->ink = $this->blend(0, 0.36);
        $this->tint = $this->blend(255, 0.10);
        $this->light = $this->blend(255, 0.32);
    }

    /** @return list<int> */
    private function blend(int $base, float $weight): array
    {
        return array_map(fn (int $channel): int => (int) round($channel * $weight + $base * (1 - $weight)), $this->accent);
    }

    public function revisionLabel(): string
    {
        return sprintf('Rev. %02d', $this->revision);
    }

    public function filenameSuffix(): string
    {
        return sprintf('-rev-%02d', $this->revision);
    }

    public function markPages(SheetPdf $pdf, string $font, bool $monochrome, ?string $range = null): void
    {
        $pdf->SetAuthor($this->name);
        $pdf->SetSubject($this->classification.' / '.$this->reference.' / '.$this->revisionLabel());
        $scale = $pdf->getPageWidth() / WorkPlanRenderer::PAGE_SIZE[0];
        $total = $pdf->getNumPages();
        for ($page = 1; $page <= $total; $page++) {
            $pdf->setPage($page);
            $pdf->SetFillColor(...($monochrome ? [0, 0, 0] : $this->ink));
            $pdf->Rect(0, 574 * $scale, 842 * $scale, 22 * $scale, 'F');
            if ($this->logo && ! $monochrome) {
                [$width,$height] = getimagesize($this->logo->getRealPath());
                $ratio = min(32 / $width, 18 / $height);
                $pdf->Image('@'.$this->logo->get(), 12 * $scale, (585 - $height * $ratio / 2) * $scale, $width * $ratio * $scale, $height * $ratio * $scale);
            }
            $pdf->SetTextColor(255, 255, 255);
            $pdf->SetFont($font, 'B', 8 * $scale);
            $pdf->Text(50 * $scale, 579 * $scale, $this->name);
            $pdf->Text(430 * $scale, 579 * $scale, strtoupper($this->classification));
            $width = $pdf->GetStringWidth($this->reference);
            if ($width > 172 * $scale) {
                $pdf->SetFont($font, 'B', 8 * $scale * 172 * $scale / $width);
            }
            $pdf->Text(520 * $scale, 579 * $scale, $this->reference);
            $pdf->SetFont($font, 'B', 8 * $scale);
            if ($range) {
                $pdf->Text(332 * $scale, 579 * $scale, $range);
            } else {
                $pdf->Text(704 * $scale, 579 * $scale, $this->revisionLabel());
            }
            $pdf->Text(758 * $scale, 579 * $scale, sprintf('%02d / %02d', $page, $total));
        }
        $pdf->lastPage();
    }

    public function cover(SheetPdf $pdf, string $font, ?string $range = null): void
    {
        $x = 46;
        if ($this->logo) {
            [$width,$height] = getimagesize($this->logo->getRealPath());
            $scale = min(136 / $width, 84 / $height);
            $pdf->Image('@'.$this->logo->get(), 46, 75 - $height * $scale / 2, $width * $scale, $height * $scale);
            $x += $width * $scale + 18;
        }
        $pdf->SetTextColor(255, 255, 255);
        $pdf->SetFont($font, 'B', 19);
        $pdf->MultiCell(780 - $x, 0, $this->name, 0, 'L', false, 1, $x, 62);
        $pdf->SetFont($font, 'B', 11);
        $pdf->Text(47, 405, 'DOCUMENT REF.     /     '.$this->reference.'     /     '.($range ?? $this->revisionLabel()));
        $pdf->SetFillColor(...$this->accent);
        $pdf->Rect(0, 0, 842, 7, 'F');
    }
}
