# OPPM Studio compass

[Product direction](interactive_oppm.md) · [Implementation plan](studio_plan.md) · [Marketing compass](marketing_compass.md)

## North star

Anyone who needs to organize a project should be able to make a useful, printable plan in the first minute and return to the same page to manage it.

## Decisions

- The page is the primary interface. Open on a white landscape sheet in a quiet workspace. Focus fills the available width with the working grid. Both modes show the same document.
- Start with the [Day 3 simulation](../resources/oppm/fastrac_task_7_partial_progress.yaml). Keep it local to development and testing. Preserve the immutable [baseline](../resources/oppm/fastrac_task_7.yaml). Use a fictional example before public launch.
- One project model feeds the browser and TCPDF. Preserve the approved Option C geometry, text placement, line weights, colors and rotated labels. Keep controls outside the print area.
- A planned period, an accomplishment and a hold are separate facts. Keep schedule edits distinct from progress updates. Never infer a deadline or a completed deliverable from a payment.
- Retain readable labels alongside colors, keyboard access, zoom and adequate touch targets. Reveal details on demand. Show overflow before printing.
- Keep YAML portable. Allow manual entry and bring-your-own AI through a documented prompt and validated YAML. Review imported changes before applying them. No AI service is required for core functionality.
- Tell users where their data lives and when it leaves their device. An account should be optional for first use.

## First use and recovery

- A visitor can start blank, open YAML, use a prompt or explore the fictional Community Library. Keep the blank printable template available without an account.
- The sheet must remain usable with setup collapsed. Support direct editing, keyboard scheduling and touch. Preserve the same work when switching between Paper and Focus.
- Separate temporary recovery, the active session, an explicitly saved local draft and a downloaded YAML backup. The temporary copy of an unfinished sheet lives in session storage in that tab. Warn when storage fails or an editor has unapplied changes. Confirm discard and clear the temporary copy on discard or creation.
- Keep the current plan and undo history intact when validation fails. Show the error where the user can correct it. Explain that signed YAML includes hidden entries and requires a compatible installation.

## Public release direction

Milestone 6 established the local workflow. The proposed next test is a hosted guest utility with a blank sheet and a fictional example. Judge it by first print and successful return to update the plan. Keep real project data out of public defaults, reset paths and examples. Pricing, account requirements for saved projects and a public launch date remain open.

## Work and objective completion

- A filled timeline square records the accomplishment of the work scheduled for that period. Elapsed time never fills a square.
- In Update Progress, timeline squares are the only editable task markers. A circle identifies an assigned objective. An empty cell has no assignment.
- All assigned circles fill together when every scheduled period is complete. Reopening any period outlines all of them again. The assignments and other completed squares stay intact.
- A filled circle means this task has contributed its completed work. Other tasks may still be needed to achieve the overall objective.
- Objective tooltips explain this relationship and remain read-only. Assignment changes belong to Edit Plan. Holds preserve recorded work and keep circles outlined. Risk circles continue to describe direct and indirect impact independently.
- Task 7 stores completed periods only. Existing plans with explicit objective progress retain their imported values for compatibility. Delayed-work indicators are deferred.

## Decision test

Does the change make the next project decision easier to see on one page? Can the user reverse the change and still print a faithful handout? If a feature needs another screen, first try a contextual panel. Defer Projects, subscriptions, sharing, hosted AI and organizational features until the single-page workflow works.

## Working modes and plan health

- Keep Paper and Focus independent of the working mode. Open in Update Progress for accomplishments, actuals and risk updates. Use Edit Plan for structure, scheduling and targets. Preview keeps navigation and PDF access while hiding editing controls.
- Show the effect of a schedule change before applying it. Require acknowledgment if it completes or reopens a task. Preserve recorded work and keep undo available.
- Keep plan warnings separate from urgent project risks. Each finding should lead directly to the relevant inspector. A sound plan can have urgent risks.
- Generate risk commentary from linked facts. Keep manual notes editable and separate. Show missing ownership or deadlines explicitly. Never invent a date or assume a planned action happened. Keep the browser and printed report consistent.
- Flag discrepancies in explicit claims against live facts. Keep suggestions optional and preserve authored text until the user accepts a change.

## Baselines and reporting

- Compare the working plan with its original sample or imported starting point. Saving a local draft must preserve that baseline. Show changes in context, including urgent risks. Calculate percentage-point changes before rounding.
- Paper and Focus control the workspace. Both must print the full one-page report. Preserve labels, markers and contrast in monochrome. Explain server rendering before preview or download.

## Hybrid AI strategy

- Keep the one-page plan usable without AI. Offer a free, provider-independent copy-and-paste path for Create, Review and Update. Users keep their AI credentials with their chosen provider.
- Create uses a fictional example. Review and Update show the exact project context before copying. Explain what goes to Studio for validation and what users choose to share externally. Never send a project to a provider automatically.
- AI can interview, draft, critique and propose. Studio validates the data and calculates progress. People approve changes. Keep review findings advisory and show before and after values for updates. Reject stale proposals and make an approved batch reversible.
- Use the same domain rules in the browser, future REST endpoints and MCP tools. Give agents scoped, revocable access to projects only with the owner's authorization. Keep hosted AI and provider API keys optional and demand-led.

## Execution Map

Use the WIG as the destination and the scoreboard as the compass. Learn follows FranklinCovey’s four disciplines. Present follows our own seven-stop reporting protocol, putting the score immediately after the goal. Credit the influence without implying endorsement. See the [Execution Map plan](studio_plan.md#execution-map--companion-to-the-one-page-execution-map).

Highlight evidence on the live sheet and keep the surrounding grid visible. Pair every highlight with text and a question a manager can use on paper. Keep guidance optional, read-only and separate from plan data and clean exports. Preserve the selected discipline when changing view.

Distinguish work completed, influenceable behavior and achieved results. A RACI assignment alone cannot establish a commitment. Name the action, owner and review date. Separate observation from causation and a spending ceiling from actual spend. Start with a labeled simulation, then use explicit mappings and deterministic calculations before considering optional AI coaching.

For the store demonstration, hold the discipline constant while changing the review date. Day 1 has no measured reply rate. Compare Day 14 sales to the 40-order checkpoint. On Day 21 project the last seven days’ unrounded pace through Day 30 and explain the assumption. Treat the 50-inquiry sample and 40-order checkpoint as case facts, never defaults for other projects.

### Through EM32

Keep the live page useful before opening any report. Learn explains evidence. Present separates audience facts from private prompts. Weekly review records a promise, owner, date and subsequent result. Board decisions have their own accountability record.

Separate a meeting date from a document revision. Compare meetings to explain progress and revisions to explain corrections. Label reconstructions. Preserve the saved original and never infer changes from a legacy PDF without structured evidence. The archive is local to the browser. Disclose that clearing site data removes it and encourage independent backups. A classification is a label, not access control. Keep original PDFs on the device during dossier assembly.

### Scoreboard rule

Read the outcome first. Compare actual with a documented expectation for that cutoff. Show variance as actual minus expected, in the same unit. Keep the final target visible. Do not interpolate missing checkpoints, backdate today's result, or treat a forecast as a commitment. The task schedule supplies a separate work benchmark. A positive difference does not necessarily mean success. Keep currency amounts separate from spending and preserve sample sizes for rates.

Check both examples after changes. The store can finish its launch and still be 16 orders short on Day 14. Task 7 can reach three demo packages while kits, funding and execution risk remain open. Neither observation alone authorizes sign-off.

## Planning Service compass

[Current service contract and examples](studio_plan.md#planning-service-inputs-and-outputs) · [Delivery priorities](../TODO.md#planning-service-and-day-0)

**The first useful result can be a question.** Accept a goal alone. Ask what success means, what is already complete and what evidence supports a forecast. When enough information exists, give the user an editable one-page proposal with assumptions visible. A useful sheet can still contain unresolved feasibility questions.

A visitor should be able to describe a goal in ordinary language, refine a plan with the guide or their own AI, and carry the same document into execution. Keep the one-page layout, human approval and an AI-free path available throughout.

- **One portable plan.** The [v1 schema](../public/schemas/v1/oppm.schema.json) describes independent unsigned YAML. [Authoring guidance](../public/agents/OPPM_AGENT_GUIDE.md) explains judgment and assumptions. Studio owns reference checks, execution rules and rendering. Keep signed recovery exports separate.
- **Two documents with different jobs.** The Planning Brief preserves unanswered questions. A plan must resolve the required fields. Never silently turn unknown progress, costs, dates, owners or capacity into facts.
- **One planning service.** Share interpretation, calendar selection, tasks, measures, risks, forecasts and validation across guided setup and future agent interfaces. Keep responsibilities explicit. An LLM may propose work. The user confirms commitments. Deterministic code computes dates, progress and geometry.
- **Measure time honestly.** Separate elapsed days from the maximum 36 reporting columns. Preserve deadlines and baseline counts. Store checkpoints as data as well as prose.
- **Open specification, private work.** Publish only the contract and fictional examples. Let visitors bring their own AI. No provider credentials, silent transmissions or automatic application of generated plans. Keep private fixtures and session data out of public materials.
- **Compatibility.** Version published contracts by path. Preserve v1 imports and test old examples before changing validation. Use a new major version for incompatible changes.

A one-year or 18-month project is a first-class acceptance case. Count the calendar months touched by the approved dates, including leap February. A full January–December year uses 12 monthly columns. Never shorten a project to satisfy a column limit.

### PS3 · Ask before scheduling

Preserve the user's own goal and calendar unit. Define completion before counting progress. An omitted count stays unknown. A confirmed zero permits a required pace calculation. Keep that pace separate from demonstrated capacity. Treat pending approvals as dependencies with a follow-up owner and review date. Allow incomplete briefs to travel as YAML. A filled checklist alone cannot establish feasibility.

### PS4 · One assessment for both clients

The landing preview may detect intent locally. On explicit start, send the goal to Studio. The service owns missing fields, question order, dependencies and required pace. Keep the full brief with the caller between requests. No model credentials or third-party inference are needed. Verify equivalent responses for the same facts before adding another client.

### PS4.1 · Readiness and feasibility

Calculate only from confirmed inputs and state assumptions. A recovery choice records an option to investigate. Preserve the original goal. When no supported model applies, ask for evidence and keep feasibility open.

### PS4.2 · Research handoff

The user chooses the external agent. Share only the goal in the prompt. Preview sourced claims separately from decisions and require explicit attachment. A structurally valid citation leaves both evidence review and feasibility open.

### PS4.3 · Iterative discovery

Let the user define success. Carry confirmed answers and the prior report into a reviewable follow-up prompt. Keep new findings provisional until the user attaches them. A prototype demonstration leaves commercial readiness and safety review open.

### PS4.4 · Research-to-plan synthesis

Confirmed scope and provisional work must remain distinguishable in the app and in print. A target is not a reported actual. Keep dates relative until the user chooses a start. Research evidence alone cannot authorize a demonstration or a health intervention.

### PS4.5 · Proposal review and Day 0 approval

Keep review decisions separate from the active plan until approval. Drop rejected links, flag missing assignments and invalidate the preview after edits. Calendar completion and timeline completion use the same scheduled task and period. A single check cannot imply completion of future periods.

### PS4.6 · Conversational schedule refinement

Schedule refinement is a proposal. Show the prior dates, suggested dates and rationale together. Require explicit application, preserve unrelated edits and keep Studio approval separate. A compressed timetable requires renewed capacity and safety review.

### PS4.7 · Schedule impact review

Separate observed dates from modeled staffing. Show the effort assumptions and leave availability unknown until entered. A team may share a role. Parallel staffing cannot guarantee an external clearance date. Keep feasibility and authorization separate from applying draft dates.

### PS4.8 · Conversational trade-offs

Keep design effort constant when redistributing work. Distinguish peak staffing from total effort and budget feasibility. Treat the two-engineer limit and flat budget as scenario inputs. Keep required evidence and clearance intact. Comparing options does not change the plan.

### PS4.9 · Resource-aware approval

Accepting a staffing plan records intended allocations in task references. It does not book people, confirm funding or clear a risk. Keep risk status separate from acceptance of the risk entry. Keep Day 0 approval explicit.

### PS4.10 · Engineering effort

Effort spent does not establish completion. Forecast the earliest handoff from remaining work, the evidence start and two available engineers. Preserve the eight months of downstream work. Flag handoff misses, excess effort and open risks separately. A feasible capacity forecast is not authorization to demonstrate.

### PS4.11 · Persistent reports and recovery planning

Save one cumulative snapshot per month in this browser. Keep simulations and proposed savings separate from actuals. Respect two engineers, the original 15 engineer-month allowance and all review gates. A recovery requires evidence of reduced effort and cost confirmation. Clear my data removes report history.

### PS4.12 · Recovery approval and execution

Keep the approved split and accountable roles with the saved browser report, separate from original task dates and RACI. Measure monthly variance from consecutive cumulative reports. Separate estimated savings from reported completion and preserve the independent review, budget and clearance decisions.

### PS4.13 · Recovery presentation

Use only approved recovery and saved reports on the live sheet. Keep original references, timeline marks and RACI independent of resource estimates. Add the same annotations locally to the standalone TCPDF preview and download. Preserve all four dashboard measures. No recovery basis or report history is sent to the PDF service.

### PS4.14 · Recovery-aware board presentation

Build recovery talking points from saved engineering reports even without two weekly reviews. Keep verification notes private. Distinguish forecast changes, reported completion and actual permission to demonstrate. Keep open risks and the board decision visible.

### PS4.15 · Project-agnostic capacity

Use the project's own tasks, periods and roles with one shared pool of divisible effort. Allocate remaining capacity to the earliest deadline first, never before a task starts. Show the effect of carrying a missed handoff through to the project deadline as a scenario. Confirm dependencies, costs and output separately. Keep saved reports and private verification details in the browser.

### PS4.16 · Portable resource history

Keep the original signed Studio document intact. Append the optional studio-resources-v1 document in JSON-compatible YAML flow syntax. Treat that second document as unsigned user data. Validate and replay reports and approval in order, verify the project, tasks and owners, and confirm replacement of conflicting local history. Do not send the resource document with the plan import. Only export trusted copies if they include private verification notes.

### PS4.17–21 · Decisions and recovery

Compare alternatives on the same scope, deadline, capacity and budget. Show who owns a decision and what remains uncertain. Preserve the original forecast and the approved change. If a funded recovery fails, record actual performance and escalate the unresolved gap before proposing a second intervention.

### From discovery to an approved sheet

The API assesses the brief and constructs the draft. The browser manages task decisions, checks workload and stages changes. The visitor controls the external AI exchange. Show exactly what will be copied, allow manual planning, and treat returned research and recommendations as proposals. A citation is a lead to inspect. It cannot establish that a prototype will work.

Keep each decision reversible until the user saves it. Leaving a role suggestion unapproved preserves the current assignment. Show project-leader defaults separately from explicit assignments. Only Responsible and Accountable may share a person on one task. Organizational titles describe expertise. RACI describes responsibility for a specific task.

### Capacity and effort

Ask two independent questions. Can the person cover these tasks concurrently? Do the estimated hours fit in every affected month? Check both before suggesting a correction. A person outside their availability window has no capacity for that month.

- Full-time starts at two concurrent Responsible tasks and 160 project hours per month. Part-time starts at one and 80. These are editable planning assumptions. An unset hours budget remains unknown.
- Spread estimated task hours evenly over inclusive scheduled months and charge them to the Responsible person. A shorter schedule raises monthly demand. Show missing estimates explicitly. Accountable, Consulted and Informed assignments carry no separate hour estimates in this model.
- Verify corrections against other scheduled work. An external agent may rank the alternatives Studio computes. Preserve the total estimate when moving work and require a human decision before saving.
- Keep Day 0 estimates, actual effort, business outcomes and financial commitments distinct. Timeline completion cannot establish hours spent or money paid.

### Financial planning direction

Start with the cost of approved effort. Make currency, rates and missing inputs visible. Then add non-labor costs and compare the monthly cash requirement with available funds. A projected cost, an authorized budget and cash on hand answer different questions. Keep financial setup optional for someone who only needs a printable sheet.
