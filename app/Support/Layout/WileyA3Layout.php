<?php

namespace App\Support\Layout;

class WileyA3Layout
{
    public float $pageWidth = 420;
    public float $pageHeight = 297;

    public float $margin = 10;

    public function outer(): Region
    {
        return new Region(10, 10, 400, 277, 'OUTER');
    }

    public function header(): Region
    {
        return new Region(10, 10, 400, 42, 'HEADER');
    }

    public function main(): Region
    {
        return new Region(10, 52, 400, 128, 'MAIN');
    }

    public function krStatus(): Region
    {
        return new Region(10, 52, 34, 128, 'KR');
    }

    public function initiatives(): Region
    {
        return new Region(44, 52, 82, 128, 'INITIATIVES');
    }

    public function timeline(): Region
    {
        return new Region(126, 52, 174, 128, 'TIMELINE');
    }

    public function raci(): Region
    {
        return new Region(300, 52, 110, 128, 'RACI');
    }

    public function bottom(): Region
    {
        return new Region(10, 180, 400, 107, 'BOTTOM');
    }

    public function triangle(): Region
    {
        return new Region(10, 180, 120, 107, 'TRIANGLE');
    }

    public function controlPanel(): Region
    {
        return new Region(130, 180, 280, 107, 'CONTROL PANEL');
    }

    public function keyResultsPanel(): Region
    {
        return new Region(130, 180, 90, 107, 'KEY RESULTS');
    }

    public function risksPanel(): Region
    {
        return new Region(220, 180, 90, 107, 'RISKS');
    }

    public function dashboardPanel(): Region
    {
        return new Region(310, 180, 100, 107, 'DASHBOARD');
    }

    public function regions(): array
    {
        return [
            $this->outer(),
            $this->header(),
            $this->krStatus(),
            $this->initiatives(),
            $this->timeline(),
            $this->raci(),
            $this->triangle(),
            $this->keyResultsPanel(),
            $this->risksPanel(),
            $this->dashboardPanel(),
        ];
    }
}
