<?php

namespace App\Services;

use TCPDF;

/** SVG drawing primitives in the same top-left point coordinates as TCPDF. */
final class SvgCanvas
{
    /** @var list<array{tag:string, attrs:array<string,float|string>, text?:string}> */
    public array $elements = [];

    private string $stroke = 'black';

    private string $fill = 'black';

    private float $width = 1;

    /** @var list<array{string,string,float}> */
    private array $stack = [];

    public function __construct(private TCPDF $metrics) {}

    public function startTransform(): void
    {
        $this->stack[] = [$this->stroke, $this->fill, $this->width];
    }

    public function stopTransform(): void
    {
        [$this->stroke, $this->fill, $this->width] = array_pop($this->stack);
    }

    private function color(int $r, ?int $g = null, ?int $b = null): string
    {
        return sprintf('#%02x%02x%02x', $r, $g ?? $r, $b ?? $r);
    }

    public function setFillColor(int ...$channels): void
    {
        $this->fill = $this->color(...$channels);
    }

    public function setDrawColor(int ...$channels): void
    {
        $this->stroke = $this->color(...$channels);
    }

    public function setLineWidth(float $width): void
    {
        $this->width = $width;
    }

    /** @param array{color:list<int>,width:float,dash:int} $style */
    public function setLineStyle(array $style): void
    {
        $this->setDrawColor(...$style['color']);
        $this->setLineWidth($style['width']);
    }

    /** @param array<string,float> $attrs */
    private function shape(string $tag, array $attrs, string $style, ?string $fill = null): void
    {
        $attrs['fill'] = str_contains($style, 'F') ? ($fill ?? $this->fill) : 'none';
        $attrs['stroke'] = str_contains($style, 'D') ? $this->stroke : 'none';
        $attrs['stroke-width'] = $this->width;
        $this->elements[] = compact('tag', 'attrs');
    }

    public function line(float $x1, float $y1, float $x2, float $y2): void
    {
        $this->shape('line', compact('x1', 'y1', 'x2', 'y2'), 'D');
    }

    /** @param list<int> $color */
    public function rect(float $x, float $y, float $width, float $height, string $style = 'D', array $border = [], array $color = []): void
    {
        $this->shape('rect', compact('x', 'y', 'width', 'height'), $style, $color ? $this->color(...$color) : null);
    }

    public function circle(float $cx, float $cy, float $r, float $start = 0, float $end = 360, string $style = 'D'): void
    {
        $this->shape('circle', compact('cx', 'cy', 'r'), $style);
    }

    public function getStringWidth(string $text, string $font, string $style, float $size): float
    {
        return $this->metrics->GetStringWidth($text, $font, $style, $size);
    }

    public function label(float $x, float $y, string $text, float $width, string $font, float $size, string $style, int $gray, bool $center, bool $vertical): void
    {
        $scale = $font === 'opensans' ? WorkPlanContent::TITLE_STRETCH / 100 : 1;
        $length = min($width, $this->getStringWidth($text, $font, $style, $size) * $scale);
        if ($center) {
            $x += ($width - $length) / 2;
        }
        $attrs = [
            'x' => $x, 'y' => $y, 'font-family' => ($font === 'opensans' ? 'Open Sans' : ucfirst($font)).', sans-serif',
            'font-size' => $size, 'font-weight' => str_contains($style, 'B') ? 'bold' : 'normal',
            'font-style' => str_contains($style, 'I') ? 'italic' : 'normal',
            'fill' => $this->color($gray), 'textLength' => $length, 'lengthAdjust' => 'spacingAndGlyphs',
        ];
        if ($vertical) {
            $attrs['transform'] = "rotate(-90 $x $y)";
        }
        $this->elements[] = ['tag' => 'text', 'attrs' => $attrs, 'text' => $text];
    }
}
