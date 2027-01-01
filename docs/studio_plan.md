# Interactive OPPM implementation plan

[Compass](studio_compass.md) · [Product direction and rendering commands](interactive_oppm.md) · [Marketing plan](marketing_plan.md)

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

## 6. Polish and acceptance — closed

The single-sheet workflow passed acceptance in Paper and Focus in the local environment.

- Created a plan from a blank sheet with setup collapsed. Edited the header, objectives, roles, tasks, schedules, impact and RACI cells, risks, metrics and forecasts directly on the page. Exported A4 and A3 in color and monochrome.
- Repeated creation and updates using only the keyboard. Tested touch in Chrome at phone and tablet sizes. Verified refresh recovery, discard cancellation, blocked storage, invalid inputs and malformed YAML. Physical devices and screen readers remain release checks.
- Compared Task 7 and Community Library browser captures with TCPDF at 360 dpi. Measured long grid lines aligned within 0.1 pt. Tightened the Focus crop to exclude the clipped footer. Corresponding PDF pages matched across views.

### Final Task 7 rehearsal

1. Start from the unchanged Day 3 sample. Set the report to Day 7. Complete Days 5–7 of Task 12. Its three objective circles remain open. Expect 3 complete, 10 in progress and 9 pending.
2. Add $25,000 once. Expect $75,000 received, 37.5% funded and $125,000 remaining. Resolve hardware Risk D. Make the Software lead accountable for Task 12 and Hardware responsible alongside DevOps. Undo and redo the reassignment.
3. Check the forecast and Plan Health. Risks F and C remain urgent, overdue since Days 3 and 4 respectively. No plan warnings appeared.
4. Export A3 color and monochrome plus YAML. Reset to Day 3. Import the file in Paper and paste its contents in Focus. Re-export. All four YAML files matched byte for byte and the SVG primitives matched. All eight PDFs were one page and matched by appearance at 144 dpi.

The Studio and rendering suites passed 118 PHP tests with 3,918 assertions. Three JavaScript review tests passed.

## 7. Guest beta — proposed for discussion

Test whether a first-time visitor can print a useful plan within a minute and return later to update it without help. No public deployment is authorized by this plan.

1. **Separate public and local data.** Keep the existing environment restriction until a guest surface is ready. Start blank and offer Community Library. Verify initial load, reset, expired sessions, prompts, YAML and PDF exports cannot fall back to Task 7. Keep private fixtures out of the public build.
2. **Rehearse on staging.** Verify font availability and embedding, review naming and template permissions, explain server processing and retention, and test session isolation, upload and rendering limits, recovery and rollback. Check physical phones and tablets, keyboard access and a screen reader.
3. **Invite a small pilot group.** Observe time to first useful PDF, where people get stuck and whether they can reopen their plan and report progress a week later. Collect feedback without recording plan contents. Decide on wider access after reviewing the results.

Keep Projects, billing, collaboration and hosted AI outside the proposed pilot. Decide whether to add accounts and history based on return use and requests for cross-device access.

## Hybrid AI roadmap

1. **Bring your own AI, Milestone 5.** Keep prompt exchange available without provider integration. Create through validated YAML and Review through revision-bound findings are in place. Update accepts structured proposals against the current revision. Preview individual changes, approve selected items, refresh derived values and undo the batch. Keep invalid, stale and rejected proposals in regression coverage for both views.
2. **Studio as a service.** Establish persistent project ownership, access controls, version history and expiring draft links. Publish schema, examples, validation, draft and rendering endpoints backed by shared application services.
3. **Agent access.** Expose those services as MCP tools. Add OAuth and least-privilege permissions for reading a specific plan, creating drafts, checking health, proposing changes and rendering PDFs. Require human approval before applying updates. A copied prompt alone grants no access.
4. **Optional integrated AI.** Evaluate hosted inference or user-supplied provider API keys only if demand justifies the cost, credential handling and privacy obligations. Keep subscription value focused on planning, history, collaboration, reporting and automation.

## Execution Map · companion to The One-Page Execution Map

| Stage | Deliverable | Acceptance |
| --- | --- | --- |
| EM1 | Learn on The First 100 Orders, Day 14 | Four selectable explanations highlight evidence on the original SVG in Paper and Focus. Preserve the selection across views, support keyboard, touch, zoom and dismissal. EM2 supersedes the initial Day 14-only preview. |
| EM2 | Day 1, 14 and 21 | Implemented locally. Switch among all three snapshots inside Learn while keeping the same discipline and view. Show the opening targets, the Day 14 gap and the Day 21 pace projection and checkout review. |
| EM3 | Present | Walk through WIG, scoreboard, lead measures, execution, risks, accountability, forecast and decision (seven stops, with forecast and decision together). |
| EM4 | Presentation controls | Full screen, keyboard, remote and touch navigation with an accessible exit. |
| EM5 | Portable execution data | Reference existing objectives, dashboard metrics, checkpoints, tasks and roles by stable identity. Validate optional mappings and preserve older plans. |
| EM6 | Live compass | Recalculate after edits and undo. Show assumptions and missing evidence. |
| EM7 | Print | Generate a clean board copy and a separate annotated presenter copy from one dated snapshot. |
| EM8 | Discovery | Connect Publications and onboarding to the guided example and a route to create a personal plan. |

Choose any unchanged store snapshot → Explore the demo → Execution Map. The selected day opens first. Only the preview changes as the reader compares days. Exit returns to the active draft and working mode. Never export another day’s sheet as the current project. Test each discipline across three days and two views, and ensure edited and personalized plans never receive the scenario’s commentary.
