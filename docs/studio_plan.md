# Interactive OPPM implementation plan

[Compass](studio_compass.md) · [Product direction and rendering commands](interactive_oppm.md)

## 1. Visual fidelity

Serve the Task 7 Day 3 YAML through Laravel and Inertia at /studio in local and test environments. Render real SVG text and shapes using the TCPDF grid and content routines. Paper is the default. Focus fits the work area to the viewport width. Support fit, zoom, pan and keyboard navigation. Keep the document read-only during this milestone. Compare an actual browser capture of the sheet with the A4 TCPDF page at equal scale. Inspect the header, 22 rows, six objectives, 21 days, TOR references, role assignments, risk matrix, diagonals, bars and summary. Check narrow screens and preserve PDF tests.

## 2. Interactive grid

Start in Update Progress. Highlight rows and columns on hover or focus. Show accessible cell details. Toggle scheduled squares, derive read-only objective circles from all scheduled work, support contiguous ranges, and recompute status with the existing rules. Preserve work on hold. Add undo and redo. Preview hides editing controls.

## 3. Edit Plan — closed

Task 7 now supports contextual editing of the header, tasks and TOR references, objectives, roles and RACI, timeline periods, risks, dashboard metrics and forecasts. Repeating sections support adding, removing and reordering within the one-page layout. Undo and redo cover structural changes.

Update Progress, Edit Plan and Preview work in both Paper and Focus. Schedule changes preview completion effects and require acknowledgment before completing or reopening tasks. Recorded days cannot be silently dropped. Plan Health opens the relevant inspector for RACI gaps, missing objective links and explicit days outside the timeline. It lists immediate risks separately.

Closure checks passed in both views with the Day 3 simulation. The regression suite passed 94 tests with 2,604 assertions. Edits still live in a server session. Portable drafts belong to Milestone 5.

## 4. Dashboard and risks — closed

- Completed early. Dashboard actuals, targets and receipts are linked. A simulated additional $25,000 keeps startup at 100%, raises total funding to $75,000 (37.5%) and leaves $125,000. Risk notes and status colors follow linked forecast rows.
- First delivery. Generate linked risk commentary from the action, status, Responsible and Accountable roles and an explicit timeline deadline. Verify reassignment, deadline changes, resolution and undo in Paper, Focus and the PDF. Preserve authored notes.
- Plan Health flags stale risk ownership, deadlines, status, funding and progress claims. Authors review suggested corrections. Verified in Paper and Focus with 99 regression tests passing.

## 5. Portability and persistence — in progress

Save local drafts in IndexedDB with reset and deletion controls. Compare with baseline. Validate pasted and uploaded YAML, export YAML, and generate A4/A3 TCPDF after disclosing server processing. Verify an export and reimport preserves all edits.

## 6. Polish and acceptance

Test keyboard, touch, responsive layout, visual regression, unsaved changes and recovery from malformed input. Rehearse Task 12 progress for three days, an additional receipt, resolving hardware risk, reassignment, forecast review, undo, A3 export and YAML round trip. Defer Projects, billing, collaboration and AI integration.
