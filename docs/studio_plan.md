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

## 5. Portability and persistence — closed

### Delivered and verified

- **Local recovery.** Save one encrypted IndexedDB copy per browser profile and site. Restore it after session loss, reset the session independently or delete the saved copy. Compare task count, completed tasks and filled squares against the baseline and saved copy. This is a progress comparison, not a field-by-field history.
- **YAML.** Upload or paste an independent relative-day plan matching the [starter](../resources/oppm/studio_example.yaml). Preserve the open plan on validation errors. Signed Studio exports retain editor state, including hidden entries. Reimport requires an unchanged export, the same installation key and a compatible baseline. Undo history starts fresh. Task 7 round trips matched all 821 sheet elements in both views, the PDF page content and the re-exported YAML.
- **Bring your own AI.** [Create, Review and Update](interactive_oppm.md#bring-your-own-ai) work through clipboard exchange. The Task 7 simulation exercised preview, discard, selective and full approval, undo and redo in Paper and Focus. Tests used simulated replies. Live provider behavior remains unverified.
- **PDF.** Export PDF previews and downloads one landscape A4 or A3 page in full color or monochrome. The dialog discloses server rendering and suggests an editable project filename. Paper and Focus produced identical rasterized output for each tested variant.
- **Baseline comparison.** Compare the Day 3 sample or the original imported plan with the session. Changes only filters the progress, funding, dashboard and risk indicators. Saving and restoring a local copy leaves the reference intact.

### Final acceptance rehearsal

Passed in four isolated Chrome sessions. Each project ran in Paper with a file import and Focus with a pasted import. The review and update replies were simulated. No external AI provider was used.

| Scenario | Confirmed changes | Completed tasks | Immediate risks |
| --- | --- | --- | --- |
| Task 7, Day 3 | Add $25,000 to total receipts, complete Task 12 early, resolve Risk C | 3 → 4 of 22 | 2 → 1 |
| Community Library, Day 4 | Catalogue 400 books in total, complete Task 3 early, resolve Risk A | 2 → 3 of 7 | 1 → 0 |

- Review left the sheet unchanged. Approved updates survived undo and redo, local save, reset, recovery and signed YAML reimport. Cancelled replacement and malformed input preserved the session.
- Re-exported YAML matched byte for byte. All 821 Task 7 and 261 library SVG elements matched across views and after recovery. The comparison of progress, funding, dashboard and risk indicators meets the baseline goal. Detailed revision history remains future work.
- All 32 PDF exports were one landscape page. For each project, size and color setting, pages rendered identically at 1,800 pixels across both views before and after import. Separate Task 7 checks hid the startup metric and Risk C forecast. The startup amount still appeared in the linked funding narrative. Hiding a row is not redaction.
- Corrected duplicate punctuation in the library progress forecast and repeated the rehearsal. The Studio and rendering suites passed 109 PHP tests with 3,627 assertions. Three JavaScript review tests passed.

## 6. Polish and acceptance

Test keyboard, touch, responsive layout, visual regression, unsaved changes and recovery from malformed input. Rehearse Task 12 progress for three days, an additional receipt, resolving hardware risk, reassignment, forecast review, undo, A3 export and YAML round trip. Defer Projects, billing, collaboration and hosted AI integration.

## Hybrid AI roadmap

1. **Bring your own AI, Milestone 5.** Keep prompt exchange available without provider integration. Create through validated YAML and Review through revision-bound findings are in place. Update accepts structured proposals against the current revision. Preview individual changes, approve selected items, refresh derived values and undo the batch. Keep invalid, stale and rejected proposals in regression coverage for both views.
2. **Studio as a service.** Establish persistent project ownership, access controls, version history and expiring draft links. Publish schema, examples, validation, draft and rendering endpoints backed by shared application services.
3. **Agent access.** Expose those services as MCP tools. Add OAuth and least-privilege permissions for reading a specific plan, creating drafts, checking health, proposing changes and rendering PDFs. Require human approval before applying updates. A copied prompt alone grants no access.
4. **Optional integrated AI.** Evaluate hosted inference or user-supplied provider API keys only if demand justifies the cost, credential handling and privacy obligations. Keep subscription value focused on planning, history, collaboration, reporting and automation.
