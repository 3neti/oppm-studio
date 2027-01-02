# OPPM Studio TODO

## Planning Service and Day 0

[Inputs, outputs and examples](docs/studio_plan.md#planning-service-inputs-and-outputs) · [Decision principles](docs/studio_compass.md#planning-service-compass)

### Implemented and rehearsed locally

- [x] PS1–4.16 · Versioned schemas, agent guidance, assessment, iterative discovery, provisional plans, resource reporting, recovery and portable history.
- [x] PS4.17–21 · Compare recovery alternatives, record approvals, track funded work and escalate a failed intervention.
- [x] Landing workflow · Turn answers into Day 0 YAML. Review research tasks, edit schedules and assign objectives on the sheet.
- [x] Team and RACI · Reuse team members, review outside AI suggestions individually, detect conflicts and preview workload corrections.
- [x] Effort · Check monthly hours alongside concurrent tasks and availability. Rehearse seven flying bicycle tasks on desktop, tablet and mobile. Preserve assignment and effort data in YAML.

### Next planning work in order

1. [ ] Labor costs · Confirm the currency, person-specific hourly rates and rounding. Show missing rates. Compare task, person, monthly and project totals before and after reassignment. Moving 210 hours from Lina to Sam should change total cost by 210 times the difference in hourly rates.
2. [ ] Non-labor costs · Capture equipment, materials, subscriptions and other expenses. Separate one-time and recurring costs and prevent double counting.
3. [ ] Funding · Compare estimated cost, approved budget, available cash and expected contributions by month. Show the first funding gap and the amount needed.
4. [ ] Acceptance · Rehearse housing, shirts and software from goal through questions, individual review, staffing, effort, Day 0, PDF, YAML round-trip and Day 1. Include missing estimates, old YAML, small screens and keyboard operation.
5. [ ] Release · Verify API limits and error messages, privacy disclosures, handoff data, CI, staging and rollback before publishing. Keep production status separate from local acceptance.

### Remaining service work

- [ ] PS5–7 · Check weekend policy and checkpoint transfer across entry points. Finish browser and agent parity tests and document remaining API gaps. Make printing easy to find as soon as a plan is ready.
- [ ] PS8–9 · Evaluate read-only MCP discovery first. Add tested domain models only when assumptions and evidence are explicit.
- [ ] Decide how approved task-hour estimates should feed actuals and recovery history. Keep effort forecasts separate from reported work.

## One-page execution and management reporting

See the [implementation record](docs/studio_plan.md#implementation-record-through-em32). The method must remain usable with a printed sheet.

### Delivered through EM54

- [x] EM1–6 · Learn, three store reviews, seven-stop presentation controls, separate audience view and portable execution mappings.
- [x] EM7–14 · Execution Health, weekly scoreboard history, commitment reliability, board briefing, decisions and owner follow-up.
- [x] EM15–22 · Meeting summaries, historical packets, change inspector, narrative and archive.
- [x] EM23–32 · Formal books, reusable branding, references, explicit browser-local revision history, comparison reports and dossiers.

- [x] EM33 · Learn scoreboard verified locally with Task 7 and the three store snapshots in Paper and Focus.
- [x] EM34 · Separate count forecasts and trial recovery scenarios from actuals and deadlines.
- [x] EM35–40 · Measure definitions, exceptions, weekly execution meetings, summaries and printable review packets.
- [x] EM41–45 · Executive scoreboard, printable annotations, clean and presenter copies, guided rehearsal and Publications entry point.
- [x] EM46–51 · Local FASTrAC and Task 7 navigation, progress, escalation, recovery plans and evidence review.
- [x] EM52–54 · Consolidated briefings, current PDFs and historical packet comparison for the linked local projects.

### First-use experience

- [x] UX1–UX2.15 · Animated walkthrough, Build my own, guided setup, live landing preview and first-time rehearsal through printing and Day 1.
- [ ] Recheck pause, replay, skip and reduced motion alongside direct editing and blank printing after the planning changes.

### Deferred reporting and release work

- [ ] EM55 · Generate a consolidated executive change narrative covering progress, unresolved issues and the decision requested.
- [ ] Generalize parent and child links beyond FASTrAC and Task 7. Define ownership, dates and rollup rules that prevent double counting.
- [ ] Support multiple child OPPMs per parent and a portfolio scoreboard.
- [ ] Design multi-user collaboration, roles and permissions.
- [ ] Complete structured WIG starting values, units and actuals cutoff. Keep the four-line board summary editable and distinguish the decision requested from the recorded response.
- [ ] Rehearse end to end, including keyboard, touch, responsive layouts, older plans, storage controls, private notes and PDF metadata.
- [ ] Review public release of the newer Execution Map features while keeping private projects isolated. Revisit the Publications path to personal plan creation.
- [ ] Resume 7D.7 database backups and disaster recovery. Verify restoration.

## Personal planning and calendar interoperability

- [x] Mark or reopen one scheduled task period in Studio’s Calendar using the same progress history as the sheet.

- [ ] Rehearse personal health discovery with body measurements, pelvic floor exercises and kidney health. Ask about the underlying goal and professional guidance. Keep sensitive fields optional and private. Avoid endorsing arbitrary measurement targets or generating prescriptions. Design clinician review and an explicit consent step before sharing health details.
- [ ] Preview a selective iCalendar (.ics) export for approved milestones, appointments and recurring reviews. Require a confirmed start, timezone and event dates. Offer neutral event titles, omit sensitive notes by default and check Google Calendar and Apple Calendar imports. Keep live sync separate.
