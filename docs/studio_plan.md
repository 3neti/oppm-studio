# Interactive OPPM implementation plan

[Compass](studio_compass.md) · [Product direction and rendering commands](interactive_oppm.md)

## 1. Visual fidelity

Serve the Task 7 Day 3 YAML through Laravel and Inertia at /studio in local and test environments. Render real SVG text and shapes using the TCPDF grid and content routines. Paper is the default. Focus fits the work area to the viewport width. Support fit, zoom, pan and keyboard navigation. Keep the document read-only during this milestone. Compare an actual browser capture of the sheet with the A4 TCPDF page at equal scale. Inspect the header, 22 rows, six objectives, 21 days, TOR references, role assignments, risk matrix, diagonals, bars and summary. Check narrow screens and preserve PDF tests.

## 2. Interactive grid

Start in Update Progress. Highlight rows and columns on hover or focus. Show accessible cell details. Toggle scheduled squares, derive read-only objective circles from all scheduled work, support contiguous ranges, and recompute status with the existing rules. Preserve work on hold. Add undo and redo. Preview hides editing controls.

## 3. Edit Plan

Add a contextual panel for header, tasks, objective links, periods, references and roles. Add and remove rows within layout capacity. Warn about missing responsible roles and ambiguous accountability. Separate plan edits from accomplishments. Verify a schedule edit does not silently mark work done.

## 4. Dashboard and risks

Support actuals, targets and linked receipts. Record a simulated $25,000 additional receipt. Startup stays at 100%, total funding becomes $75,000 (37.5%) and $125,000 remains. Link risk actions, owners and dates to summary entries. Distinguish computed text from manual narrative and flag stale statements for review.

## 5. Portability and persistence

Save local drafts in IndexedDB with reset and deletion controls. Compare with baseline. Validate pasted and uploaded YAML, export YAML, and generate A4/A3 TCPDF after disclosing server processing. Verify an export and reimport preserves all edits.

## 6. Polish and acceptance

Test keyboard, touch, responsive layout, visual regression, unsaved changes and recovery from malformed input. Rehearse Task 12 progress for three days, an additional receipt, resolving hardware risk, reassignment, forecast review, undo, A3 export and YAML round trip. Defer Projects, billing, collaboration and AI integration.
