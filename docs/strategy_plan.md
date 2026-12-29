# OPPM Studio Strategy and Implementation Plan

> This document records the initial renderer milestone. See [Interactive OPPM product direction](interactive_oppm.md) for the next phase.

## 1. Product Direction

The application shall be named:

**OPPM Studio**

The GitHub repository should be named:

**oppm-studio**

The initial scope is intentionally narrow:

> Convert a structured YAML file into a boardroom-ready Wiley-style OPPM PDF.

The application will begin as a command-line rendering tool inside a Laravel 13 application. No web UI, editor, database workflow, or YAML authoring interface will be built yet.

The first milestone is visual quality.

Only after the PDF generation is stable and satisfactory will the project move toward YAML creation, editing, validation, and eventually a browser-based OPPM Studio experience.

---

## 2. Initial Scope

### Input

A YAML file such as:

```text
resources/oppm/hptf_oppm.yaml
```

### Output

A generated PDF such as:

```text
storage/app/oppm/hptf_oppm.pdf
```

### Primary Command

```bash
php artisan oppm:render resources/oppm/hptf_oppm.yaml
```

Optional output path:

```bash
php artisan oppm:render resources/oppm/hptf_oppm.yaml --output=storage/app/oppm/hptf_oppm.pdf
```

---

## 3. Guiding Principle

OPPM Studio is not a spreadsheet exporter.

It is a structured visual rendering system.

The PDF should look like a manually updateable executive boardroom artifact, not like an Excel sheet printed to PDF.

The rendering should use drawing primitives:

- lines
- rectangles
- circles
- polygons
- timeline bands
- outlined cells
- strategic triangle
- precise coordinates

The first implementation may use Laravel and PHP PDF tooling. A Python engine can be introduced later if the rendering layer becomes more suitable for extraction.

---

## 4. Recommended Technical Stack

### Laravel App

```text
oppm-studio
```

### Initial Rendering Options

Preferred:

```text
TCPDF
```

Alternative:

```text
FPDF / tFPDF
```

Avoid at this stage:

```text
HTML-to-PDF
Excel export
Spreadsheet rendering
Browser screenshots
```

The PDF needs precise placement, so direct PDF primitives are preferred.

---

## 5. Proposed Folder Structure

```text
app/
├── Actions/
│   └── RenderOppmPdf.php
│
├── Console/
│   └── Commands/
│       └── RenderOppmCommand.php
│
├── Data/
│   ├── OppmData.php
│   ├── OppmHeaderData.php
│   ├── KeyResultData.php
│   ├── InitiativeData.php
│   ├── StakeholderData.php
│   ├── StageBandData.php
│   ├── RiskData.php
│   └── DashboardItemData.php
│
├── Services/
│   ├── OppmYamlLoader.php
│   ├── OppmValidator.php
│   └── OppmPdfRenderer.php
│
└── Support/
    └── Pdf/
        ├── WileyA3Layout.php
        ├── PdfCanvas.php
        ├── HeaderRenderer.php
        ├── MainGridRenderer.php
        ├── TimelineRenderer.php
        ├── RaciRenderer.php
        ├── TriangleRenderer.php
        ├── KeyResultsRenderer.php
        ├── RisksRenderer.php
        └── DashboardRenderer.php

resources/
└── oppm/
    └── hptf_oppm.yaml

storage/
└── app/
    └── oppm/
```

---

## 6. Core Rendering Architecture

The command should not render the PDF directly.

It should delegate to an action:

```text
RenderOppmCommand
    ↓
RenderOppmPdf
    ↓
OppmYamlLoader
    ↓
OppmData
    ↓
OppmPdfRenderer
    ↓
PDF file
```

This keeps the command thin and allows the same rendering action to be reused later by:

- web controllers
- queued jobs
- tests
- API endpoints
- future UI workflows

---

## 7. Phase 1: Command-Line PDF Generation

### Goal

Generate the first acceptable PDF from `hptf_oppm.yaml`.

### Deliverables

1. Laravel 13 application scaffold
2. YAML loader
3. Data objects for OPPM structure
4. Artisan command
5. PDF renderer
6. A3 landscape layout
7. HPTF sample YAML file
8. Generated PDF output

### Command

```bash
php artisan oppm:render resources/oppm/hptf_oppm.yaml
```

### Expected Result

```text
storage/app/oppm/hptf_oppm.pdf
```

---

## 8. Phase 2: Wiley A3 Layout Stabilization

### Goal

Make the PDF visually strong enough for boardroom use.

### Rendering Priorities

1. Header inside structured grid
2. Project title more prominent than subtitle
3. Subtitle more prominent than WIG
4. Timeline months 1–24 visible
5. Stage bands visible
6. Timeline cells as empty outlined squares or bars
7. KR indicators as circles
8. Initiative status indicators as circles
9. RACI entries centered
10. Strategic triangle retained
11. Bottom panels clean and printable
12. All manual update areas pen-friendly

### Design Test

The PDF should pass this test:

> Could this be printed on A3 paper and updated manually with colored pens during a project review?

If yes, the visual grammar is working.

---

## 9. Phase 3: Schema Hardening

### Goal

Make the YAML format stable enough for reuse.

### Deliverables

1. Required field validation
2. Friendly error messages
3. YAML schema documentation
4. Example YAML file
5. Test fixtures
6. Support for missing optional sections

### Initial Schema Areas

```text
project
wig
key_results
initiatives
timeline
stage_bands
stakeholders
raci
triangle
risks
dashboard
design
```

---

## 10. Phase 4: Renderer Refactoring

### Goal

Prepare the renderer for multiple OPPM templates.

### Template Names

Initial template:

```text
wiley-a3
```

Future templates:

```text
compact-a4
program-dashboard
strategy-map
board-update
```

### Command Example

```bash
php artisan oppm:render resources/oppm/hptf_oppm.yaml --template=wiley-a3
```

---

## 11. Phase 5: YAML Creation Comes Later

YAML authoring should not be built first.

The first priority is PDF quality.

Once rendering is stable, add YAML creation features:

1. YAML validation command
2. YAML starter template generator
3. Interactive command-line wizard
4. Browser-based YAML editor
5. Preview and regenerate workflow

Possible future command:

```bash
php artisan oppm:init hptf
```

or:

```bash
php artisan oppm:make
```

---

## 12. Testing Strategy

### Unit Tests

- YAML loads correctly
- Data objects hydrate correctly
- Missing fields fail clearly
- Timeline month ranges validate correctly
- RACI stakeholders match declared columns
- Key results are parsed correctly

### Feature Tests

- Artisan command accepts YAML input
- Artisan command writes PDF output
- Invalid YAML returns failure
- Missing output path uses default path

### Snapshot / Golden File Tests

Eventually, generated PDFs can be compared by:

- file existence
- page size
- page count
- presence of key text
- optional visual regression later

---

## 13. Near-Term Implementation Order

### Step 1

Create Laravel 13 app:

```bash
laravel new oppm-studio
```

### Step 2

Install PDF and YAML dependencies.

Suggested:

```bash
composer require symfony/yaml tecnickcom/tcpdf
```

### Step 3

Add sample YAML:

```text
resources/oppm/hptf_oppm.yaml
```

### Step 4

Create data classes.

Start simple. Do not over-model too early.

### Step 5

Create:

```text
OppmYamlLoader
RenderOppmPdf
OppmPdfRenderer
RenderOppmCommand
```

### Step 6

Render a rough A3 PDF.

### Step 7

Iterate layout until the output looks boardroom-ready.

---

## 14. Naming Decision

### Product Name

```text
OPPM Studio
```

### GitHub Repository

```text
oppm-studio
```

### Laravel App Name

```text
OPPM Studio
```

### Internal PHP Namespace

```text
App
```

For future package extraction:

```text
LBHurtado\OppmStudio
```

or:

```text
LBHurtado\Oppm
```

---

## 15. Final Positioning

OPPM Studio should be positioned as:

> A YAML-driven one-page project management rendering studio that turns structured strategy and execution plans into boardroom-ready PDF artifacts.

Initial version:

```text
YAML → PDF
```

Future version:

```text
YAML / JSON / UI → PDF / PNG / SVG / PPTX
```

The first milestone is not a web app.

The first milestone is a beautiful, reliable, command-line generated OPPM PDF.
