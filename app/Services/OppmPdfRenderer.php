<?php

namespace App\Services;

use App\Data\OppmData;
use App\Support\Layout\Region;
use App\Support\Layout\WileyA3Layout;
use TCPDF;

class OppmPdfRenderer
{
    public function render(OppmData $data, string $outputPath): string
    {
        @mkdir(dirname($outputPath), 0755, true);

        $pdf = new TCPDF('L', 'mm', 'A3', true, 'UTF-8', false);

        $pdf->SetCreator('OPPM Studio');
        $pdf->SetAuthor('OPPM Studio');
        $pdf->SetTitle($data->project());
        $pdf->SetMargins(10, 10, 10);
        $pdf->SetAutoPageBreak(false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->AddPage();

        $layout = new WileyA3Layout;

        $this->drawMasterGrid($pdf, $layout);
        $this->drawHeaderFromLayout($pdf, $data, $layout);
        $this->drawMainGridSkeleton($pdf, $data, $layout);
        $this->drawMainGridRows($pdf, $data, $layout);
        $this->drawBottomPanelsFromLayout($pdf, $data, $layout);

        // Temporarily comment out old content drawing.
        // $this->drawHeader($pdf, $data);
        // $this->drawMainGrid($pdf, $data);
        // $this->drawTriangle($pdf, $data);
        // $this->drawKeyResultsPanel($pdf, $data);
        // $this->drawRisksPanel($pdf, $data);
        // $this->drawDashboard($pdf, $data);

        $pdf->Output($outputPath, 'F');

        return $outputPath;
    }

    protected function drawHeader(TCPDF $pdf, OppmData $data): void
    {
        $pdf->Rect(10, 10, 400, 38);

        $pdf->SetFont('helvetica', 'B', 18);
        $pdf->Text(15, 14, $data->project());

        $pdf->SetFont('helvetica', '', 11);
        $pdf->Text(15, 24, $data->subtitle());

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Text(15, 35, 'WIG:');

        $pdf->SetFont('helvetica', '', 10);
        $pdf->Text(28, 35, $data->wig());

        $header = $data->header();

        $pdf->SetFont('helvetica', '', 8);
        $pdf->Text(330, 15, 'Leader: '.($header['project_leader'] ?? ''));
        $pdf->Text(330, 22, 'Role: '.($header['project_leader_role'] ?? ''));
        $pdf->Text(330, 29, 'Date: '.($header['date'] ?? ''));
    }

    protected function drawMainGrid(TCPDF $pdf, OppmData $data): void
    {
        $x = 10;
        $y = 55;

        $krWidth = 33;
        $initiativeWidth = 80;
        $monthWidth = 7.1;
        $raciWidth = 12;
        $rowHeight = 9;

        $months = range(1, (int) ($data->timeline()['horizon_months'] ?? 24));
        $stakeholders = $data->stakeholders();
        $initiatives = $data->initiatives();
        $keyResults = $data->keyResults();

        $timelineX = $x + $krWidth + $initiativeWidth;
        $raciX = $timelineX + count($months) * $monthWidth;
        $gridWidth = $krWidth + $initiativeWidth + count($months) * $monthWidth + count($stakeholders) * $raciWidth;

        $pdf->SetFont('helvetica', 'B', 7);
        $pdf->Rect($x, $y, $gridWidth, 16);

        foreach ($keyResults as $i => $kr) {
            $cx = $x + 6 + ($i * 5);
            $pdf->Circle($cx, $y + 6, 1.8);
            $pdf->Text($cx - 3, $y + 10, $kr['id'] ?? ('KR'.($i + 1)));
        }

        $pdf->Text($x + $krWidth + 2, $y + 5, 'Initiative');

        foreach ($months as $i => $month) {
            $mx = $timelineX + ($i * $monthWidth);
            $pdf->Text($mx + 1, $y + 5, (string) $month);
        }

        foreach ($stakeholders as $i => $stakeholder) {
            $sx = $raciX + ($i * $raciWidth);
            $pdf->Text($sx + 1, $y + 5, $stakeholder['code'] ?? '');
        }

        $this->drawStageBands($pdf, $data, $timelineX, $y - 8, $monthWidth);

        $startY = $y + 16;

        foreach ($initiatives as $row => $initiative) {
            $iy = $startY + ($row * $rowHeight);

            $pdf->Rect($x, $iy, $gridWidth, $rowHeight);

            foreach ($keyResults as $i => $kr) {
                $cx = $x + 6 + ($i * 5);
                $cy = $iy + 4.5;

                $related = in_array($kr['id'] ?? null, $initiative['key_results'] ?? [], true);

                if ($related) {
                    $pdf->Circle($cx, $cy, 1.9);
                }
            }

            $pdf->SetFont('helvetica', '', 7.5);
            $pdf->Text($x + $krWidth + 2, $iy + 2.4, $initiative['title'] ?? '');

            $start = (int) ($initiative['start_month'] ?? 1);
            $end = (int) ($initiative['end_month'] ?? $start);

            for ($m = $start; $m <= $end; $m++) {
                $cellX = $timelineX + (($m - 1) * $monthWidth) + 1.8;
                $cellY = $iy + 2.2;
                $pdf->Rect($cellX, $cellY, 3.8, 3.8);
            }

            foreach ($stakeholders as $i => $stakeholder) {
                $code = $stakeholder['code'] ?? '';
                $value = $initiative['raci'][$code] ?? '';

                $sx = $raciX + ($i * $raciWidth);

                $pdf->SetFont('helvetica', '', 7);
                $pdf->Text($sx + 2, $iy + 2.5, $value);
            }
        }
    }

    protected function drawStageBands(TCPDF $pdf, OppmData $data, float $timelineX, float $y, float $monthWidth): void
    {
        $pdf->SetFont('helvetica', 'B', 6.5);

        foreach ($data->timeline()['stage_bands'] ?? [] as $band) {
            $start = (int) ($band['start_month'] ?? 1);
            $end = (int) ($band['end_month'] ?? $start);

            $x = $timelineX + (($start - 1) * $monthWidth);
            $w = (($end - $start) + 1) * $monthWidth;

            $pdf->Rect($x, $y, $w, 6);
            $pdf->Text($x + 1, $y + 1.5, $band['label'] ?? '');
        }
    }

    protected function drawTriangle(TCPDF $pdf, OppmData $data): void
    {
        $x = 15;
        $y = 185;
        $w = 105;
        $h = 80;

        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Text($x, $y - 8, 'INVESTMENT THESIS');

        $points = [
            $x + ($w / 2), $y,
            $x + $w, $y + $h,
            $x, $y + $h,
            $x + ($w / 2), $y,
        ];

        $pdf->Polygon($points);
        $pdf->Line($x + 18, $y + 30, $x + $w - 18, $y + 30);
        $pdf->Line($x + 9, $y + 55, $x + $w - 9, $y + 55);

        $triangle = $data->triangle();

        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Text($x + 37, $y + 13, $triangle['top']['label'] ?? 'TOP');

        $pdf->SetFont('helvetica', '', 6.5);
        $pdf->MultiCell(55, 8, $triangle['top']['text'] ?? '', 0, 'C', false, 1, $x + 25, $y + 21);

        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Text($x + 31, $y + 38, $triangle['middle']['label'] ?? 'MIDDLE');

        $pdf->SetFont('helvetica', '', 6.2);
        $pdf->MultiCell(85, 10, $triangle['middle']['text'] ?? '', 0, 'C', false, 1, $x + 10, $y + 45);

        $pdf->SetFont('helvetica', 'B', 7.5);
        $pdf->Text($x + 30, $y + 63, $triangle['bottom']['label'] ?? 'BOTTOM');

        $pdf->SetFont('helvetica', '', 6.2);
        $pdf->MultiCell(95, 10, $triangle['bottom']['text'] ?? '', 0, 'C', false, 1, $x + 5, $y + 70);
    }

    protected function drawKeyResultsPanel(TCPDF $pdf, OppmData $data): void
    {
        $x = 130;
        $y = 185;
        $w = 85;
        $h = 80;

        $pdf->Rect($x, $y, $w, $h);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Text($x + 4, $y + 5, 'KEY RESULTS');

        $pdf->SetFont('helvetica', '', 7);

        foreach ($data->keyResults() as $i => $kr) {
            $rowY = $y + 17 + ($i * 11);

            $pdf->Circle($x + 7, $rowY + 2.2, 2);
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Text($x + 12, $rowY, $kr['id'] ?? '');

            $pdf->SetFont('helvetica', '', 7);
            $pdf->Text($x + 25, $rowY, ($kr['short_label'] ?? '').' — '.($kr['target'] ?? ''));
        }
    }

    protected function drawRisksPanel(TCPDF $pdf, OppmData $data): void
    {
        $x = 225;
        $y = 185;
        $w = 85;
        $h = 80;

        $pdf->Rect($x, $y, $w, $h);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Text($x + 4, $y + 5, 'RISKS');

        $pdf->SetFont('helvetica', '', 6.8);

        foreach ($data->risks() as $i => $risk) {
            $rowY = $y + 17 + ($i * 9);

            $pdf->Circle($x + 7, $rowY + 2, 1.8);
            $pdf->Text($x + 12, $rowY, ($risk['id'] ?? '').'  '.($risk['title'] ?? ''));
        }
    }

    protected function drawDashboard(TCPDF $pdf, OppmData $data): void
    {
        $x = 320;
        $y = 185;
        $w = 90;
        $h = 80;

        $pdf->Rect($x, $y, $w, $h);
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Text($x + 4, $y + 5, 'DASHBOARD');

        $pdf->SetFont('helvetica', '', 6.5);

        foreach (array_slice($data->dashboard(), 0, 8) as $i => $item) {
            $rowY = $y + 16 + ($i * 7.5);

            $pdf->Text($x + 4, $rowY, $item['label'] ?? '');

            for ($j = 0; $j < 5; $j++) {
                $pdf->Rect($x + 50 + ($j * 6), $rowY, 3.5, 3.5);
            }
        }
    }

    protected function drawMasterGrid(TCPDF $pdf, WileyA3Layout $layout, bool $withLabels = false): void
    {
        $pdf->SetDrawColor(0, 0, 0);
        $pdf->SetLineWidth(0.25);

        foreach ($layout->regions() as $region) {
            $this->drawRegion($pdf, $region, $withLabels);
        }
    }

    protected function drawRegion(TCPDF $pdf, Region $region, bool $withLabel = false): void
    {
        $pdf->Rect($region->x, $region->y, $region->width, $region->height);

        if ($withLabel && $region->label) {
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Text($region->x + 2, $region->y + 3, $region->label);
        }
    }

    protected function drawHeaderFromLayout(TCPDF $pdf, OppmData $data, WileyA3Layout $layout): void
    {
        $region = $layout->header();

        $metaWidth = 82;
        $contentWidth = $region->width - $metaWidth;

        $projectHeight = 15;
        $subtitleHeight = 11;
        $wigHeight = $region->height - $projectHeight - $subtitleHeight;

        $contentX = $region->x;
        $metaX = $region->right() - $metaWidth;

        $projectY = $region->y;
        $subtitleY = $projectY + $projectHeight;
        $wigY = $subtitleY + $subtitleHeight;

        $pdf->Rect($contentX, $projectY, $contentWidth, $projectHeight);
        $pdf->Rect($contentX, $subtitleY, $contentWidth, $subtitleHeight);
        $pdf->Rect($contentX, $wigY, $contentWidth, $wigHeight);
        $pdf->Rect($metaX, $region->y, $metaWidth, $region->height);

        $pdf->SetFont('helvetica', 'B', 15.5);
        $pdf->MultiCell(
            $contentWidth - 8,
            $projectHeight,
            $data->project(),
            0,
            'L',
            false,
            1,
            $contentX + 4,
            $projectY,
            true,
            0,
            false,
            true,
            $projectHeight,
            'M'
        );

        $pdf->SetFont('helvetica', '', 9.6);
        $pdf->MultiCell(
            $contentWidth - 8,
            $subtitleHeight,
            $data->subtitle(),
            0,
            'L',
            false,
            1,
            $contentX + 4,
            $subtitleY,
            true,
            0,
            false,
            true,
            $subtitleHeight,
            'M'
        );

        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->Text($contentX + 4, $wigY + 4.5, 'WIG:');

        $pdf->SetFont('helvetica', '', 8);
        $pdf->MultiCell(
            $contentWidth - 20,
            $wigHeight,
            $data->wig(),
            0,
            'L',
            false,
            1,
            $contentX + 17,
            $wigY,
            true,
            0,
            false,
            true,
            $wigHeight,
            'M'
        );

        $header = $data->header();

        $pdf->SetFont('helvetica', 'B', 6.5);
        $pdf->Text($metaX + 4, $region->y + 5, 'PROJECT CONTROL');

        $pdf->SetFont('helvetica', '', 6.4);
        $pdf->Text($metaX + 4, $region->y + 14, 'Leader: '.($header['project_leader'] ?? ''));
        $pdf->Text($metaX + 4, $region->y + 22, 'Role: '.($header['project_leader_role'] ?? ''));
        $pdf->Text($metaX + 4, $region->y + 30, 'Date: '.($header['date'] ?? ''));
    }

    protected function drawMainGridSkeleton(TCPDF $pdf, OppmData $data, WileyA3Layout $layout): void
    {
        $kr = $layout->krStatus();
        $initiatives = $layout->initiatives();
        $timeline = $layout->timeline();
        $raci = $layout->raci();

        $headerHeight = 16;

        $pdf->SetFont('helvetica', 'B', 7);

        $this->drawMainSectionHeader($pdf, $kr, 'KRs', $headerHeight);
        $this->drawMainSectionHeader($pdf, $initiatives, 'Initiatives', $headerHeight);
        $this->drawMainSectionHeader($pdf, $timeline, '', $headerHeight);
        $this->drawMainSectionHeader($pdf, $raci, 'RACI', $headerHeight);

        $this->drawKrHeaderIndicators($pdf, $data, $kr, $headerHeight);
        $this->drawTimelineHeader($pdf, $data, $timeline, $headerHeight);
        $this->drawRaciHeader($pdf, $data, $raci, $headerHeight);
    }

    protected function drawMainGridRows(TCPDF $pdf, OppmData $data, WileyA3Layout $layout): void
    {
        $kr = $layout->krStatus();
        $initiatives = $layout->initiatives();
        $timeline = $layout->timeline();
        $raci = $layout->raci();

        $headerHeight = 16;
        $rows = $data->initiatives();

        if (count($rows) === 0) {
            return;
        }

        $rowHeight = ($initiatives->height - $headerHeight) / count($rows);
        $startY = $initiatives->y + $headerHeight;

        foreach ($rows as $index => $initiative) {
            $y = $startY + ($index * $rowHeight);

            $this->drawInitiativeRow($pdf, $initiative, $initiatives, $y, $rowHeight, $index + 1);
            $this->drawKrRowIndicators($pdf, $data, $initiative, $kr, $y, $rowHeight);
            $this->drawTimelineRowCells($pdf, $data, $initiative, $timeline, $y, $rowHeight);
            $this->drawRaciRowValues($pdf, $data, $initiative, $raci, $y, $rowHeight);
        }
    }

    protected function drawControlPanelGrid(TCPDF $pdf, WileyA3Layout $layout): void
    {
        $panels = [
            $layout->keyResultsPanel(),
            $layout->risksPanel(),
            $layout->dashboardPanel(),
        ];

        $headerHeight = 13;

        foreach ($panels as $panel) {
            $pdf->Rect($panel->x, $panel->y, $panel->width, $panel->height);
            $pdf->Rect($panel->x, $panel->y, $panel->width, $headerHeight);
        }
    }

    protected function drawBottomPanelsFromLayout(TCPDF $pdf, OppmData $data, WileyA3Layout $layout): void
    {
        $this->drawTriangleFromLayout($pdf, $data, $layout->triangle());
        $this->drawControlPanelGrid($pdf, $layout);

        $this->drawKeyResultsPanelFromLayout($pdf, $data, $layout->keyResultsPanel());
        $this->drawRisksPanelFromLayout($pdf, $data, $layout->risksPanel());
        $this->drawDashboardPanelFromLayout($pdf, $data, $layout->dashboardPanel());
    }

    protected function drawMainSectionHeader(TCPDF $pdf, Region $region, string $label, float $height): void
    {
        $pdf->Rect($region->x, $region->y, $region->width, $height);

        if ($label !== '') {
            $pdf->SetFont('helvetica', 'B', 7);
            $pdf->Text($region->x + 2, $region->y + 2.5, $label);
        }
    }

    protected function drawKrHeaderIndicators(TCPDF $pdf, OppmData $data, Region $region, float $headerHeight): void
    {
        $keyResults = $data->keyResults();

        if (count($keyResults) === 0) {
            return;
        }

        $availableWidth = $region->width - 4;
        $gap = $availableWidth / count($keyResults);

        foreach ($keyResults as $index => $keyResult) {
            $cx = $region->x + 2 + ($gap * $index) + ($gap / 2);
            $cy = $region->y + 6;

            $pdf->Circle($cx, $cy, 1.9);

            $pdf->SetFont('helvetica', 'B', 5.3);
            $pdf->Text($cx - 3.2, $cy + 3, $keyResult['id'] ?? '');

            $pdf->SetFont('helvetica', '', 4.6);
            $label = $keyResult['short_label'] ?? '';

            $pdf->StartTransform();
            $pdf->Rotate(90, $cx, $region->y + 14);
            $pdf->Text($cx - 1.5, $region->y + 14, $label);
            $pdf->StopTransform();
        }
    }

    protected function drawTimelineMonthHeader(TCPDF $pdf, OppmData $data, Region $region, float $headerHeight): void
    {
        $timeline = $data->timeline();
        $months = range(1, (int) ($timeline['horizon_months'] ?? 24));

        if (count($months) === 0) {
            return;
        }

        $monthWidth = $region->width / count($months);

        foreach ($months as $index => $month) {
            $x = $region->x + ($monthWidth * $index);

            $pdf->Rect($x, $region->y, $monthWidth, $headerHeight);

            $pdf->SetFont('helvetica', '', 5.5);
            $pdf->MultiCell(
                $monthWidth,
                $headerHeight,
                (string) $month,
                0,
                'C',
                false,
                1,
                $x,
                $region->y,
                true,
                0,
                false,
                true,
                $headerHeight,
                'M'
            );
        }
    }

    protected function drawTimelineStageBands(TCPDF $pdf, OppmData $data, Region $region, float $height): void
    {
        $timeline = $data->timeline();
        $months = (int) ($timeline['horizon_months'] ?? 24);
        $bands = $timeline['stage_bands'] ?? [];

        if ($months <= 0 || count($bands) === 0) {
            return;
        }

        $monthWidth = $region->width / $months;

        foreach ($bands as $band) {
            $start = max(1, (int) ($band['start_month'] ?? 1));
            $end = min($months, (int) ($band['end_month'] ?? $start));

            if ($end < $start) {
                continue;
            }

            $x = $region->x + (($start - 1) * $monthWidth);
            $w = (($end - $start) + 1) * $monthWidth;

            $pdf->Rect($x, $region->y, $w, $height);

            $label = (string) ($band['label'] ?? '');

            $pdf->SetFont('helvetica', 'B', 4.2);
            $pdf->SetXY($x, $region->y);
            $pdf->Cell(
                $w,
                $height,
                $label,
                0,
                0,
                'C',
                false,
                '',
                0,
                false,
                'T',
                'M'
            );
        }
    }

    protected function drawTimelineHeader(TCPDF $pdf, OppmData $data, Region $region, float $headerHeight): void
    {
        $stageBandHeight = 7;
        $monthHeaderHeight = $headerHeight - $stageBandHeight;

        $this->drawTimelineStageBands($pdf, $data, $region, $stageBandHeight);
        $this->drawTimelineMonthHeader(
            $pdf,
            $data,
            new Region(
                $region->x,
                $region->y + $stageBandHeight,
                $region->width,
                $monthHeaderHeight
            ),
            $monthHeaderHeight
        );
    }

    protected function drawRaciHeader(TCPDF $pdf, OppmData $data, Region $region, float $headerHeight): void
    {
        $stakeholders = $data->stakeholders();

        if (count($stakeholders) === 0) {
            return;
        }

        $legendHeight = 5.5;
        $codeHeight = $headerHeight - $legendHeight;
        $columnWidth = $region->width / count($stakeholders);

        $pdf->Rect($region->x, $region->y, $region->width, $legendHeight);

        $pdf->SetFont('helvetica', '', 4.8);
        $pdf->MultiCell(
            $region->width,
            $legendHeight,
            'A=Accountable   R=Responsible   C=Consulted   I=Informed',
            0,
            'C',
            false,
            1,
            $region->x,
            $region->y,
            true,
            0,
            false,
            true,
            $legendHeight,
            'M'
        );

        foreach ($stakeholders as $index => $stakeholder) {
            $x = $region->x + ($columnWidth * $index);
            $y = $region->y + $legendHeight;

            $pdf->Rect($x, $y, $columnWidth, $codeHeight);

            $pdf->SetFont('helvetica', 'B', 6.2);
            $pdf->MultiCell(
                $columnWidth,
                $codeHeight,
                $stakeholder['code'] ?? '',
                0,
                'C',
                false,
                1,
                $x,
                $y,
                true,
                0,
                false,
                true,
                $codeHeight,
                'M'
            );
        }
    }

    protected function drawInitiativeRow(
        TCPDF $pdf,
        array $initiative,
        Region $region,
        float $y,
        float $rowHeight,
        int $number
    ): void {
        $pdf->Rect($region->x, $y, $region->width, $rowHeight);

        $circleX = $region->x + 5;
        $circleY = $y + ($rowHeight / 2);

        $pdf->Circle($circleX, $circleY, 2.1);

        $pdf->SetFont('helvetica', 'B', 5.8);
        $pdf->MultiCell(
            7,
            $rowHeight,
            (string) $number,
            0,
            'C',
            false,
            1,
            $region->x + 8,
            $y,
            true,
            0,
            false,
            true,
            $rowHeight,
            'M'
        );

        $pdf->SetFont('helvetica', '', 6.5);
        $pdf->MultiCell(
            $region->width - 20,
            $rowHeight,
            $initiative['title'] ?? '',
            0,
            'L',
            false,
            1,
            $region->x + 17,
            $y,
            true,
            0,
            false,
            true,
            $rowHeight,
            'M'
        );
    }

    protected function drawKrRowIndicators(
        TCPDF $pdf,
        OppmData $data,
        array $initiative,
        Region $region,
        float $y,
        float $rowHeight
    ): void {
        $keyResults = $data->keyResults();

        if (count($keyResults) === 0) {
            return;
        }

        $pdf->Rect($region->x, $y, $region->width, $rowHeight);

        $availableWidth = $region->width - 6;
        $gap = $availableWidth / count($keyResults);
        $related = $initiative['key_results'] ?? [];

        foreach ($keyResults as $index => $keyResult) {
            $cx = $region->x + 3 + ($gap * $index) + ($gap / 2);
            $cy = $y + ($rowHeight / 2);

            if (in_array($keyResult['id'] ?? null, $related, true)) {
                $pdf->Circle($cx, $cy, 1.8);
            }
        }
    }

    protected function drawTimelineRowCells(
        TCPDF $pdf,
        OppmData $data,
        array $initiative,
        Region $region,
        float $y,
        float $rowHeight
    ): void {
        $timeline = $data->timeline();
        $months = (int) ($timeline['horizon_months'] ?? 24);

        if ($months <= 0) {
            return;
        }

        $pdf->Rect($region->x, $y, $region->width, $rowHeight);

        $monthWidth = $region->width / $months;

        for ($month = 1; $month <= $months; $month++) {
            $x = $region->x + (($month - 1) * $monthWidth);

            $pdf->Rect($x, $y, $monthWidth, $rowHeight);
        }

        $start = max(1, (int) ($initiative['start_month'] ?? 1));
        $end = min($months, (int) ($initiative['end_month'] ?? $start));

        if ($end < $start) {
            return;
        }

        $barPaddingX = 1.2;
        $barHeight = min(4.2, $rowHeight - 3);
        $barX = $region->x + (($start - 1) * $monthWidth) + $barPaddingX;
        $barY = $y + (($rowHeight - $barHeight) / 2);
        $barWidth = (($end - $start) + 1) * $monthWidth - ($barPaddingX * 2);

        $pdf->Rect($barX, $barY, $barWidth, $barHeight);
    }

    protected function drawRaciRowValues(
        TCPDF $pdf,
        OppmData $data,
        array $initiative,
        Region $region,
        float $y,
        float $rowHeight
    ): void {
        $stakeholders = $data->stakeholders();

        if (count($stakeholders) === 0) {
            return;
        }

        $pdf->Rect($region->x, $y, $region->width, $rowHeight);

        $columnWidth = $region->width / count($stakeholders);
        $raci = $initiative['raci'] ?? [];

        foreach ($stakeholders as $index => $stakeholder) {
            $code = $stakeholder['code'] ?? '';
            $value = $raci[$code] ?? '';

            $x = $region->x + ($index * $columnWidth);

            $pdf->Rect($x, $y, $columnWidth, $rowHeight);

            $pdf->SetFont('helvetica', '', 6.4);
            $pdf->MultiCell(
                $columnWidth,
                $rowHeight,
                $value,
                0,
                'C',
                false,
                1,
                $x,
                $y + 1,
                true,
                0,
                false,
                true,
                $rowHeight,
                'M'
            );
        }
    }

    protected function drawTriangleFromLayout(TCPDF $pdf, OppmData $data, Region $region): void
    {
        $triangle = $data->triangle();

        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Text($region->x + 4, $region->y + 5, 'INVESTMENT THESIS');

        $padX = 10;
        $topY = $region->y + 18;
        $bottomY = $region->bottom() - 8;
        $leftX = $region->x + $padX;
        $rightX = $region->right() - $padX;
        $centerX = $region->x + ($region->width / 2);

        $pdf->Polygon([
            $centerX, $topY,
            $rightX, $bottomY,
            $leftX, $bottomY,
            $centerX, $topY,
        ]);

        $section1Y = $topY + (($bottomY - $topY) * 0.38);
        $section2Y = $topY + (($bottomY - $topY) * 0.68);

        $pdf->Line(
            $leftX + 16,
            $section1Y,
            $rightX - 16,
            $section1Y
        );

        $pdf->Line(
            $leftX + 8,
            $section2Y,
            $rightX - 8,
            $section2Y
        );

        $pdf->SetFont('helvetica', 'B', 6.6);
        $pdf->MultiCell(
            45,
            6,
            $triangle['top']['label'] ?? 'TOP',
            0,
            'C',
            false,
            1,
            $centerX - 22.5,
            $topY + 8
        );

        $pdf->SetFont('helvetica', '', 5.8);
        $pdf->MultiCell(
            52,
            8,
            $triangle['top']['text'] ?? '',
            0,
            'C',
            false,
            1,
            $centerX - 26,
            $topY + 15
        );

        $pdf->SetFont('helvetica', 'B', 6.6);
        $pdf->MultiCell(
            70,
            6,
            $triangle['middle']['label'] ?? 'MIDDLE',
            0,
            'C',
            false,
            1,
            $centerX - 35,
            $section1Y + 4
        );

        $pdf->SetFont('helvetica', '', 5.6);
        $pdf->MultiCell(
            82,
            10,
            $triangle['middle']['text'] ?? '',
            0,
            'C',
            false,
            1,
            $centerX - 41,
            $section1Y + 11
        );

        $pdf->SetFont('helvetica', 'B', 6.6);
        $pdf->MultiCell(
            86,
            6,
            $triangle['bottom']['label'] ?? 'BOTTOM',
            0,
            'C',
            false,
            1,
            $centerX - 43,
            $section2Y + 4
        );

        $pdf->SetFont('helvetica', '', 5.6);
        $pdf->MultiCell(
            96,
            10,
            $triangle['bottom']['text'] ?? '',
            0,
            'C',
            false,
            1,
            $centerX - 48,
            $section2Y + 11
        );
    }

    protected function drawKeyResultsPanelFromLayout(TCPDF $pdf, OppmData $data, Region $region): void
    {
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Text($region->x + 4, $region->y + 4, 'KEY RESULTS');

        $keyResults = $data->keyResults();

        if (count($keyResults) === 0) {
            return;
        }

        $startY = $region->y + 16;
        $rowHeight = 14;

        foreach ($keyResults as $index => $keyResult) {
            $y = $startY + ($index * $rowHeight);

            if ($y + $rowHeight > $region->bottom() - 2) {
                break;
            }

            $pdf->Circle($region->x + 7, $y + 4, 2);

            $pdf->SetFont('helvetica', 'B', 6.8);
            $pdf->Text($region->x + 12, $y + 1, $keyResult['id'] ?? '');

            $pdf->SetFont('helvetica', '', 6.4);
            $pdf->MultiCell(
                $region->width - 26,
                8,
                trim(($keyResult['short_label'] ?? '').' — '.($keyResult['target'] ?? '')),
                0,
                'L',
                false,
                1,
                $region->x + 24,
                $y,
                true,
                0,
                false,
                true,
                8,
                'M'
            );
        }
    }

    protected function drawRisksPanelFromLayout(TCPDF $pdf, OppmData $data, Region $region): void
    {
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Text($region->x + 4, $region->y + 4, 'RISKS');

        $risks = $data->risks();

        if (count($risks) === 0) {
            return;
        }

        $startY = $region->y + 16;
        $rowHeight = 10;

        foreach ($risks as $index => $risk) {
            $y = $startY + ($index * $rowHeight);

            if ($y + $rowHeight > $region->bottom() - 2) {
                break;
            }

            $pdf->Circle($region->x + 7, $y + 3, 1.8);

            $pdf->SetFont('helvetica', 'B', 6.4);
            $pdf->Text($region->x + 12, $y, $risk['id'] ?? '');

            $pdf->SetFont('helvetica', '', 6.2);
            $pdf->MultiCell(
                $region->width - 24,
                7,
                $risk['title'] ?? '',
                0,
                'L',
                false,
                1,
                $region->x + 20,
                $y - 1,
                true,
                0,
                false,
                true,
                7,
                'M'
            );
        }
    }

    protected function drawDashboardPanelFromLayout(TCPDF $pdf, OppmData $data, Region $region): void
    {
        $pdf->SetFont('helvetica', 'B', 9);
        $pdf->Text($region->x + 4, $region->y + 4, 'DASHBOARD');

        $items = $data->dashboard();

        if (count($items) === 0) {
            return;
        }

        $startY = $region->y + 16;
        $rowHeight = 11;

        foreach (array_slice($items, 0, 7) as $index => $item) {
            $y = $startY + ($index * $rowHeight);

            if ($y + $rowHeight > $region->bottom() - 2) {
                break;
            }

            $pdf->SetFont('helvetica', '', 6.3);
            $pdf->Text($region->x + 5, $y + 1, $item['label'] ?? '');

            for ($i = 0; $i < 5; $i++) {
                $pdf->Circle($region->right() - 34 + ($i * 6), $y + 3.5, 1.9);
            }
        }
    }
}
