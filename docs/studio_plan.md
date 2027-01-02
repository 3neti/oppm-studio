# Interactive OPPM implementation plan

[Planning Service inputs and outputs](#planning-service-inputs-and-outputs) · [Compass](studio_compass.md) · [Product direction and rendering commands](interactive_oppm.md) · [Marketing plan](marketing_plan.md)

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

## 7. Guest beta and release checks

The guest beta launched in 7D.2. Subsequent work added aggregate adoption reporting, browser draft recovery, publications and guided examples. Verify each newer planning change on staging before treating it as public.

1. **Separate public and local data.** Check initial load, reset, expired sessions and return visits. Public guests must never fall back to private projects.
2. **Rehearse on staging.** Check embedded fonts, plan retention notices, session isolation, request limits, mobile controls and rendering time. Verify recovery and rollback.
3. **Observe the guest journey.** Measure first useful PDF and return use without collecting plan contents. Keep private projects, billing, multi-user collaboration and hosted AI separate from the guest journey.

## Hybrid AI roadmap

1. **Bring your own AI, Milestone 5.** Keep prompt exchange available without provider integration. Create through validated YAML and Review through revision-bound findings are in place. Update accepts structured proposals against the current revision. Preview individual changes, approve selected items, refresh derived values and undo the batch. Keep invalid, stale and rejected proposals in regression coverage for both views.
2. **Studio as a service.** Establish persistent project ownership, access controls, version history and expiring draft links. Publish schema, examples, validation, draft and rendering endpoints backed by shared application services.
3. **Agent access.** Expose those services as MCP tools. Add OAuth and least-privilege permissions for reading a specific plan, creating drafts, checking health, proposing changes and rendering PDFs. Require human approval before applying updates. A copied prompt alone grants no access.
4. **Optional integrated AI.** Evaluate hosted inference or user-supplied provider API keys only if demand justifies the cost, credential handling and privacy obligations. Keep subscription value focused on planning, history, collaboration, reporting and automation.

## Execution Map · companion to The One-Page Execution Map

### Implementation record through EM32

The implementation sequence below supersedes the original eight-stage sketch. EM1–32 are on main through `80930e6`. This records implementation and local rehearsals. Public release acceptance is a separate gate.

| Stage | Delivered | Evidence to retain |
| --- | --- | --- |
| EM1–2 | Learn overlay and three store snapshots | Change review day while keeping discipline and view. Exit to the active draft without replacing its data. |
| EM3–4 | Seven-stop Present mode, presenter and audience windows | Rehearse full screen, keyboard, remote, touch and exit. Keep presenter prompts private. |
| EM5–6 | Portable mappings and the on-sheet inspector | Set the outcome, leads, checkpoints and decision for an independent project. Preserve older plans. |
| EM7–10 | Execution Health, weekly commitments, snapshots, trends and presentation history | Review prior commitments and trace the score to the recorded review. |
| EM11–14 | Briefing, board decisions, owner register and follow-up | Carry actions into the next review. Distinguish requests, decisions and completion. |
| EM15–18 | Meeting summaries, PDFs, dated packets and comparison inspector | Retrieve December 21 and 28 separately and identify reconstructed snapshots. |
| EM19–22 | Task 7 progress simulation, executive narrative in Present and packets, reporting archive | Compare delivery, funding, risks and accountability between meetings. |
| EM23–26 | Board book, linked contents, branding and reusable profiles | Reopen the browser and export branded sheets, packets and books. |
| EM27–30 | References, explicit revision numbers, saved originals, notes and automatic comparisons | Recover the exact PDF. Compare recorded facts for matching dates and disclose missing legacy data. |
| EM31–32 | Branded comparison PDF and consolidated revision dossier | Verify linked contents, continuous numbering and original navigation. Task 7 produced 17, 7 and 5 pages for book, packet and sheet in both views. |

Board reporting is feature-complete for this phase. The original EM7 print and EM8 discovery goals remain open below. See the [compass](studio_compass.md#execution-map) and [remaining work](../TODO.md).

### Execution Map through EM54

- **EM33 · Enhanced scoreboard, verified locally.** Show actual, expected at cutoff, signed variance and final target in Learn. Rehearse Task 7 Day 21 and The First 100 Orders Days 1, 14 and 21 in Paper and Focus. A missing checkpoint must stay visible. Keep the selected snapshot separate from the active plan.
- **EM34 · Implemented locally.** The scoreboard compares observed and required pace, projects completion and models recovery separately from the deadline. Verified with Task 7 and The First 100 Orders in Paper and Focus.
- **EM35–40** · Measure definitions, exception handling, scoreboard-led meetings, weekly summaries and branded review packets.
- **EM41–45** · Executive scoreboard, annotated A3 sheet, paired board and presenter copies, timed rehearsal and Publications entry.
- **EM46–54** · Local FASTrAC and Task 7 links, escalations, evidence, verified closure and historical consolidated board reporting. General portfolio support remains open.
- **UX1–UX2.15** · Animated Day 0 walkthrough, guided setup and live landing conversation. The shirt example connects a WIG to pace, lead measures, scheduled tasks, risks, forecast, printing and Day 1.

## PS · Planning Service

[Planning compass](studio_compass.md#planning-service-compass) · [Plan schema](../public/schemas/v1/oppm.schema.json) · [AI Agent Guide](../public/agents/OPPM_AGENT_GUIDE.md)

### Planning Service inputs and outputs

**Current scope.** A person can start with one sentence. The browser turns it into a [Planning Brief](../public/schemas/v1/brief.schema.json). An agent can submit that same document directly. The service can assess an incomplete brief, build an editable Day 0 plan or render a separate provisional proposal. The caller decides whether to import the result. These requests do not update a saved Studio project.

| POST endpoint | Request | Successful response |
| --- | --- | --- |
| `/api/v1/planning/assess` | Raw `application/yaml` with a top-level `brief` containing at least `goal`. Resubmit the brief with new answers. | JSON with normalized `brief`, `readiness`, `questions`, `missing`, `next_question`, `dependencies`, `remaining`, `required_pace` and `feasibility`. Discovery can add `research_guidance`. |
| `/api/v1/planning/draft` | Raw `application/yaml`. After assessment, the brief needs a project leader, start date, duration, completion rule, measure, baseline and target. | JSON with `yaml` (the portable `oppm` document), `elements` (sheet drawing instructions), `timeline`, `forecast`, `open` warnings, `tasks` and `research_tasks`. Open the YAML in Studio for editing and normal PDF export. |
| `/api/v1/planning/preview` | JSON with `brief` and `proposal` as separate YAML **strings** plus `format`. This path requires a discovery brief, confirmed completion and a 1–36 month horizon. | `sheet` returns normalized proposal and drawing elements. `pdf` returns a provisional A3 PDF. `day0` also needs `month` (YYYY-MM) and `leader`, checks the reviewed proposal and returns YAML and elements. |

Send `Accept: application/json` for validation diagnostics. Briefs are limited to 16 KiB. Quote ISO dates and avoid YAML aliases. Assessment and draft reject the wrong media type with 415. Validation errors return 422. The [routes](../routes/api.php) throttle assessment at 90 requests per minute and each rendering route at 15. Responses carry private, no-store headers. See the [assessment](../app/Services/PlanningService.php), [draft builder](../app/Services/GoalPlan.php) and [preview controller](../app/Http/Controllers/PlanningPreviewController.php).

#### Start with a goal

```yaml
brief:
  goal: "I want to build 100 housing units in 18 months"
```

The [goal alone](../public/agents/examples/v1/briefs/housing-goal.yaml) supplies a target and horizon. The assessment reports 11 missing inputs, starts with the completion rule and leaves required pace unknown until the baseline is supplied. The [capacity example](../public/agents/examples/v1/briefs/housing-capacity.yaml) adds signed handover, a zero baseline, two crews and two units per crew per month. Required pace is 5.56 units per month. The modeled 72 handovers leave a 28-unit gap. Partial approvals remain a dependency. Add a project leader before drafting. This capacity model applies to recognized housing goals.

#### Build a Day 0 draft

```yaml
brief:
  goal: "Demonstrate a flying bicycle in 3 years"
  project_leader: "Ana"
  start_date: "2027-01-01"
  duration: {value: 3, unit: year}
  outcome:
    completion: "Demonstrate the prototype to investors"
    measure: "Demos"
    baseline: 0
    target: 1
```

This is a draft request without research. It produces a 36-month starter plan. The builder has starter tasks for housing, sales and software and a general evidence-review sequence. Other domains use discovery questions. A forecast can remain unverified even when a sheet renders.

For domain-specific work, compare the [investor brief with cited tasks](../public/agents/examples/v1/briefs/flying-bicycle-investors.yaml) and the [separate proposal](../public/agents/examples/v1/briefs/flying-bicycle-proposal.yaml). For `draft`, complete the investor brief with the missing leader, date and outcome fields. For `preview`, send the brief and proposal together. The earlier provisional proposal flow and the direct draft flow are alternatives.

#### What runs in Studio

- **Visitor and external AI.** The visitor chooses what to share, copies a prompt to their own assistant and returns research as YAML. Studio checks the structure and source references. The visitor verifies evidence, assumptions and suitability.
- **Task review.** Accept, edit or reject individual tasks. Adjust dates and objective circles directly on the sheet. The browser submits retained tasks for the final draft. The server has no record of the approval clicks.
- **Staffing.** Manage up to eight people including the leader. Assign RACI manually or review optional AI suggestions returned as JSON. The browser checks conflicts, shows defaults, calculates monthly demand and offers owner or schedule alternatives. The visitor previews and saves each correction.
- **Portability.** Brief `discovery.team` becomes plan `stakeholders`. Task owner names map to RACI codes. Task `estimated_hours` and each profile’s `capacity` carry into the OPPM YAML. The interactive workload analysis and AI rankings are browser features. They are not separate web services or stored approvals.

### Roadmap and delivery status

PS1–4 are implemented for the flows above. Parts of PS5–7 shipped in the codebase out of sequence. The draft builder tries one-day, three-day, weekly, fortnightly and calendar-month intervals to fit 36 columns. Research tasks use monthly periods beginning on the first day of a month. Weekend policy, checkpoint parity, broader API coverage, MCP and more domain models remain separate work. Local acceptance does not establish production availability.

| Stage | Deliverable and acceptance gate |
| --- | --- |
| PS1 | Versioned JSON Schema for the independently authored YAML import. Exercise valid files, structural failures and semantic failures against Studio. |
| PS2 | Agent instructions and three fictional reference projects. Import each into Studio, inspect its execution mapping, render a one-page PDF and restore the exported plan. |
| PS3 | Separate brief schema for partially known goals, constraints, assumptions and outstanding questions. |
| PS4 | Centralize brief interpretation, plan construction, validation and diagnostics in a Laravel service. Reuse StudioPlanSchema and StudioYaml. Move guided planning rules behind the same contract with parity tests. |
| PS5 | Select the finest reporting interval that fits the page. Support days, three-day periods, weeks, fortnights and calendar months. Confirm start dates and weekend policy. Carry explicit checkpoints into Day 1. |
| PS6 | Design versioned interpretation, validation and rendering endpoints. Define authentication, request limits, retention and structured error responses before enabling writes. |
| PS7 | Connect the landing conversation to the service. Preserve instant local previews, explicit submission, review and approval. Rehearse on three viewport sizes. |
| PS8 | Offer the same operations through MCP, with read-only schema and example discovery and user-controlled plan changes. |
| PS9 | Expand domain guidance with tested examples, feasibility questions and measurable definitions of completion. |

PS1–2 use static files and existing import routes. Track the following regression cases through every subsequent stage.

- [Sales](../public/agents/examples/v1/shirts.yaml) · 100 shirts in 30 days. Retain 20 already sold and a machine-readable Day 14 checkpoint of 58.
- [Construction](../public/agents/examples/v1/housing.yaml) · 100 accepted units in 90 calendar days. Preserve all 30 three-day periods and distinguish inspections from handovers.
- [Software](../public/agents/examples/v1/web-app.yaml) · deliver a web application in six calendar months. Track acceptance criteria and launch readiness across six monthly periods.

These are import fixtures. Use the brief examples above for longer planning horizons. Keep UX2.15 follow-ups visible. Make printing discoverable when readiness first appears and transfer the guide's agreed checkpoint into the executive scoreboard.

### PS1–2 acceptance

Use the [annual sales plan](../public/agents/examples/v1/shirts-12-months.yaml) and [18-month housing plan](../public/agents/examples/v1/housing-18-months.yaml) to check month boundaries, year rollover and leap day. The five fixtures use existing dated and relative calendars. The version lives in the schema path. Independent YAML stays compatible with the single `oppm` root. The Studio YAML panel offers the guide and schema alongside Copy AI Prompt.

Run `node --experimental-strip-types --test tests/Unit/planningContract.test.mjs` for the Draft 7 contract and `php artisan test --compact tests/Feature/PlanningContractTest.php` for the application checks. Keep both suites green before publishing a new contract or example.

### PS3 · Planning Brief v1

The [brief schema](../public/schemas/v1/brief.schema.json) accepts a goal alone. The landing page recognizes a housing delivery target and duration, asks for the missing inputs and adds an approval follow-up when needed. Rehearse with “I want to build 100 housing units in 18 months”. Choose signed handover, confirm zero, enter a start date, select partial approvals and leave funding open. Pause and resume in the same tab. Download the YAML and compare with the [partial example](../public/agents/examples/v1/briefs/housing-partial.yaml). Run `node --experimental-strip-types --test tests/Unit/planningBrief.test.mjs`.

PS3 derives the open list from answers. Assumptions stay outside the brief. The shared assessment and draft routes now handle assessment and conversion to a dated OPPM.

### PS4 · Shared assessment rehearsal

The browser and direct YAML client use the same stateless Laravel assessment for housing goals. Compare the opening and partial PS3 fixtures using the [agent instructions](../public/agents/OPPM_AGENT_GUIDE.md). Run `php artisan test --compact tests/Feature/PlanningServiceTest.php`. The checklist follows user navigation while the API recommends the first open question. Local SQLite development uses file-backed rate limits to avoid simultaneous counter writes.

Remaining PS4 work includes other project types and constructing finished plans through StudioPlanSchema and StudioYaml. PS5 covers calendar selection. Review access policy, privacy disclosure and operational limits before public deployment.

### PS4.1 · Readiness and feasibility

Assess monthly housing capacity from explicit crew inputs. Compare the browser with the YAML agent client. Use discovery for unfamiliar goals. Future work includes source tracking, evidence review and scenario comparison.

### PS4.2 · Research handoff

Rehearse the three-year flying bicycle goal in discovery. Copy the research prompt, preview the [sample YAML](../public/agents/examples/v1/briefs/flying-bicycle.yaml), reject a changed goal, attach the report and verify citations survive an answer, export and reassessment. Follow up with per-question response tracking and explicit evidence review.

### PS4.3 · Iterative discovery

Rehearse [the investor demonstration](../public/agents/examples/v1/briefs/flying-bicycle-investors.yaml) after the first research round. Reject changes to the audience and confirmed timeline. Preview the new evidence question and changed citations. Verify that the downloaded brief restores the current assessment through the API.

### PS4.4 · Research-to-plan synthesis

Preview an external proposal beside confirmed discovery decisions without replacing the active plan. Use the flying bicycle example with 36 relative months. Compare the browser and A3 PDF, review milestones and validate that altered goals or invented progress fail. Next, support approval and revision of individual proposals before promotion to a Day 0 plan.

### PS4.5 · Proposal review and Day 0 approval

Review objectives, roles, tasks, risks, measures, checkpoints and notes individually. Choose a leader and start month, preview a dated plan and approve the import into Studio. In Update Progress, use Calendar to mark or reopen one task period. The flying bicycle rehearsal uses a fictional January 2027 start and Demo lead. Check that selecting January leaves February open.

### PS4.6 · Conversational schedule refinement

Under Review proposals, expand Refine the schedule with AI. Preview the prepared Month 24 example or copy the schedule prompt and paste a JSON response. Rehearse discard, apply and undo before continuing item review. Test stale rows, month bounds, clearance order and checkpoint conflicts. The example retains the 36-month horizon and leaves Months 26–36 unallocated.

### PS4.7 · Schedule impact review

Preview Month 24 and inspect seven compressed tasks, the design overlap in Months 13–14, the Month 18 venue decision and the clearance handoff. Enter two available design FTE to rehearse a one-FTE gap. Discard to retain Month 35 or apply to the draft and undo.

### PS4.8 · Conversational trade-offs

Preview Month 24 with two available design engineers. Compare uniform loading, a different staffing split and the original demonstration date. Choose what can move and answer the follow-up to prepare a prompt for an external agent. Test one engineer to expose the shortfall.

### PS4.9 · Resource-aware approval

With the flying bicycle Month 24 example and two design FTE, accept Option B into the draft. Inspect the allocation notes on tasks 7 and 8 and six pending risks. Undo before editing another row to restore Month 35. Complete the remaining review and download the Day 0 YAML.

### PS4.10 · Engineering effort

Open Engineering effort in Studio on the approved Option B schedule. Compare the Month 14 on-plan and delayed samples in Paper and Focus. Clear inputs before entering cumulative actuals and remaining estimates for development and evidence. Entries are temporary and do not update the sheet.

### PS4.11 · Monthly engineering history and recovery

Save cumulative monthly reports explicitly in Engineering effort and reopen a month from Forecast history. Test M13 with 7 development and 1 evidence spent, 2 and 4 remaining. At M14 enter 8 and 1 spent, 1 and 5 remaining. Compare M24 with M25. Trial two engineer-months of evidence reuse and confirm the saved M25 forecast remains intact.

### PS4.12 · Recovery approval and execution

From the saved M14 report, trial two engineer-months of evidence savings. Assign the design lead to development and the reviewer to evidence, record how reuse will be verified and approve. Reload and report M15 cumulative actuals of 9 and 2 with 0 and 2 remaining. At M16 compare 9 and 4 actuals with either zero or two evidence months left. Check Paper and Focus. Withdraw the approval before correcting the baseline.

### PS4.13 · Live recovery sheet and standalone PDF

Review Tasks 7 and 8 for approved versus actual monthly effort, Task 14 for the demonstration outlook and the gauge beside Dashboard for effort against 15 engineer-months. The fourth Summary & Forecast row carries the latest report when free. If occupied, remaining effort appears alongside rehearsal. Compare Paper and Focus exports with the M16 completed and delayed cases.

### PS4.14 · Recovery-aware Executive Briefing and Execution Map

Open Execution Map after approving the recovery. Compare the M14 baseline and M16 forecast, then present all seven steps in Paper and Focus. The audience sees the saved report, highlighted tasks, owners and decision. The presenter can open Board briefing and review the private verification cue at step four.

### PS4.15 · Shared resource planning and recovery

Open Resources in Paper or Focus. Select tasks, confirm the accountable roles, enter effort allowances and capacity per period, then save cumulative actuals and fresh estimates. Approve a feasible recovery against the latest report and enter the next report to compare actual and approved effort. The following simulations use the existing public YAML examples.

| Plan | Allowances and capacity | First report (actual / left) | Recovery | Follow-up (actual / left) |
| --- | --- | --- | --- | --- |
| Housing, 18 months | T3 96, T4 40, 12 crew-days per month | M12 60/40 and 12/24 | Avoid 4 crew-days of duplicate staging on T3 | M13 72/24 and 12/24 |
| Shirts, 30 days | T1 46, T2 14, 2 sales hours per day | D14 21/27 and 5/7 | Batch preparation to save 2 hours on T1 | D15 23/23 and 5/7 |
| Web app, 6 months | T3 6, T4 8, 4 developer-weeks per month | M3 4/2 and 4/4 | Reuse a tested component to save 2 developer-weeks on T4 | M4 6/0 and 6/0 |

Keep task completion and business results independent of reporting. The flying bicycle retains its earlier engineering workflow. Cross-device portability of resource history is outstanding.

### PS4.16 · YAML resource history

Export the PS4.15 simulations from Paper and Focus. Import into a clean browser on the same Studio installation, reload and re-export. Compare the OPPM, selected tasks, capacity, task allowances, owners, chronological actuals, remaining estimates, approval baseline, savings and verification note. Recompute allocations, forecast and variance from the saved inputs. Turn off resource inclusion to export only the signed plan. Earlier flying bicycle engineering records still use separate local storage.

### PS4.17–21 · Recovery and corrective action

- **PS4.17–18** · [Resource history](../public/schemas/v1/resources.schema.json), [recovery proposals](../public/schemas/v1/recovery.schema.json) and [alternatives](../public/schemas/v1/alternatives.schema.json) support outside agents. Compare staffing, cost, schedule and risk for housing, shirt sales and software.
- **PS4.19–20** · Approve an alternative, record owners, capacity and funding, then compare the next period’s actuals with the recovery forecast.
- **PS4.21** · Diagnose a failed software recovery, propose a second intervention and escalate it to the accountable owner. Keep the original decision and actuals intact.

### Day 0 acceptance · Flying bicycle

The subsequent landing-page workflow covers discovery through estimated effort. Use seven simulated tasks, a 36-month schedule and 3,290 person-hours. The three layouts must produce equivalent Day 0 YAML.

| Check | Expected result |
| --- | --- |
| Month 3 before balancing | Task 1 needs 210 hours over three months. Task 2 needs 440 over four. Lina has two tasks within her count limit but 180 hours against 160 available. |
| Alternatives | Sam can take the 70 hours. Marco starts in Month 4 and Ana in Month 7. Verify availability over every affected month and recompute hours if duration changes. |
| After saving | Lina has 110 of 160 hours and Sam has 70 of 80. Neither dates nor total effort change. Missing estimates remain visible. |
| Round-trip | Verify team codes, roles, availability, monthly hours, task estimates, dates and assignments after import and export. Execution actuals remain separate. |

### Next delivery gates

1. Define labor rates, currency and rounding, then compare costs before and after reassignment. Unknown rates must produce an incomplete estimate.
2. Add non-labor expenses and reconcile projected cost, available funding and funding gaps. Keep cash timing separate from the approved budget.
3. Repeat the full journey on housing, sales and software, including older files without profiles. Rehearse touch, keyboard, PDF and YAML before any public rollout. Track remaining work in [TODO](../TODO.md).
