# Interactive OPPM Studio

## Decisions

- Serve anyone organizing a project. Assume no familiarity with the book, YAML or project management terminology.
- Let people bring their own AI. Provide a copyable prompt, the supported YAML format and a validated example. A user can describe a project in their preferred assistant and bring the YAML back to Studio. Manual creation must also work without AI.
- Make the one-page plan the primary editing surface. Start with the FASTrAC Task 7 Day 3 simulation before designing a Projects screen.

The [original strategy](strategy_plan.md) describes the PDF milestone. The browser editor is available at `/studio` in local and testing environments. Paper and Focus share the same session plan and drawing routines with TCPDF. Artisan also renders YAML files directly.

## Product direction

Help someone produce a useful printable page in the first minute, then make that same page easy to update each week. Start with a hosted utility that can grow into a subscription service. A user should never need to deploy the code.

Proposed entry points include printing a blank template, opening a sample, starting manually, and pasting or uploading YAML. Offer a useful first export without registration. Keep YAML available for backup, transfer and editing in other tools. Validate imported data and point to the exact field when something needs correction. Let users review changes before replacing their work. Use a fictional example for the public site. Keep the Task 7 simulation internal.

## Prototype reference

Use the [Day 3 simulation](../resources/oppm/fastrac_task_7_partial_progress.yaml) as a resettable working copy. Preserve the [baseline](../resources/oppm/fastrac_task_7.yaml). Reproduce the reference PDFs from the repository root with the existing renderer.

```sh
php artisan oppm:render resources/oppm/fastrac_task_7.yaml --no-interaction
php artisan oppm:render resources/oppm/fastrac_task_7_partial_progress.yaml --no-interaction
php artisan oppm:render resources/oppm/fastrac_task_7_partial_progress.yaml --size=A3 --output=storage/app/oppm/fastrac_task_7_partial_progress_a3.pdf --no-interaction
```

The sample has 22 tasks, 21 relative days, six objectives and six roles. Three tasks are complete, nine are underway and ten have yet to start. The single simulated $50,000 receipt fills the startup bar and one quarter of the $200,000 project target. Risks C and F require immediate attention. Linked forecasts update with the plan. Plan Health flags discrepancies in supported written claims for human review.

## Compare, save and export

1. In Update Progress or Edit Plan, choose **Compare baseline**. Use **Changes only** to see changed indicators. The reference is the original imported plan or Day 3 simulation. The table compares management indicators, not every line of prose.
2. **Local draft** keeps one encrypted copy in this browser. Reset returns to the Day 3 sample. Restore replaces the session and clears undo history. Delete copy leaves the open session intact.
3. **YAML → Export YAML** saves the full editor state, including hidden entries. Keep this signed file unchanged and private. Restore it on the same installation with a compatible baseline. For an independently authored plan use the [editable starter](../resources/oppm/studio_example.yaml).
4. **Export PDF** uses applied session changes. Choose landscape A4 or A3, full color or monochrome, and edit the filename if desired. Preview opens a new tab. Download saves the same page content. Both use the Studio server. The current zoom and working view do not crop the report.

## Bring your own AI

Studio works without AI. No provider login or API key is required by Studio. Copying a prompt puts it on the clipboard. Pasting it into an external assistant shares its contents with that provider. Check names, financial figures, notes and procurement details first.

| Workflow | Start in Studio | What comes back |
| --- | --- | --- |
| Create | YAML → Copy AI Prompt. Add your brief in your AI chat. The prompt contains the fictional starter and format rules. | Review the YAML, then paste or upload it. Studio validates it on the server before replacing the session. |
| Review | Plan Health → Review with AI. Inspect the current sheet context, then copy the prompt. | Paste the JSON reply and choose Show findings. Up to six advisory findings link to inspectors. They clear on a plan edit or reload. |
| Update | Update Progress → AI Update. Inspect the prompt, copy it and describe confirmed changes in your AI chat. | Paste the JSON proposal and choose Preview changes. Studio validates the proposal on the server. Check each item to approve it or discard the preview. |

### Task 7 rehearsal

Use the original Day 3 simulation in an isolated session. For a simulated report, tell the assistant that an additional $25,000 arrived, the entire pilot kit task was completed and Risk C was resolved. These are test inputs only.

The response must echo the current prompt's revision and contain 1–12 unique changes. Use the exact row references from that prompt. The example below needs the current revision before use.

```json
{
  "revision": "<copy from current prompt>",
  "changes": [
    {"ref": "metric-2", "value": 75000},
    {"ref": "task-12", "value": [5, 6, 7, 8, 9, 10]},
    {"ref": "risk-3", "value": "resolved"}
  ]
}
```

Metric values are absolute whole-number actuals. The initial $50,000 already counts toward total receipts. Task values add scheduled workdays. Risk statuses are `pending`, `immediate` or `resolved`. The preview flags early completion because the pilot is scheduled for Days 5–10.

| Decision | Total received | Tasks complete | Immediate risks |
| --- | ---: | ---: | ---: |
| Discard | $50,000 | 3 of 22 | 2 |
| Approve funding and Risk C only | $75,000 | 3 of 22 | 1 |
| Approve all three from the original simulation | $75,000 | 4 of 22 | 1 |

Start each case from the same revision. Undo reverses one approval as a batch. Redo restores it. A changed proposal needs a new preview. A changed plan needs a fresh prompt. Edit schedules, targets and assignments separately in Edit Plan.

## Interaction checks

1. Open directly on the familiar landscape page. Keep zoom, undo, redo, baseline comparison and export outside the printable area.
2. Select a task name to edit its wording. Select a planned square to record progress. Keep schedule changes separate so a progress update cannot silently move a deadline. Explain filled and outlined symbols on hover, focus and tap.
3. Use a contextual panel for TOR references, assignments, risk actions, funding and long text. Highlight the selected row and column. Provide keyboard navigation and a larger touch target for dense cells.
4. Test a single change end to end. Record a second simulated $25,000 receipt. Startup stays at 100%, total funding becomes $75,000 of $200,000, and the remaining gap becomes $125,000. Flag the summary for review. Undo restores Day 3. The Task 7 editor links the two funding measures.
5. Export the updated YAML and one-page PDF. Reopen the YAML and check the same values, positions, colors and labels. Keep references legible and surface overflow before export.

Keep the shared layout model for the interactive browser page and TCPDF. Preserve the approved grid geometry and use existing rendering tests as regression checks. Avoid storing a second independent copy of project state in the page graphics.

## Business questions still open

- Test a free blank template, YAML conversion and monochrome PDF against paid online updates, color exports, branding and history. Compare one-off purchases with subscriptions. Pricing and feature limits remain undecided.
- Explore child plans that inherit a task's owner, schedule and budget. Define how progress rolls up without counting shared work twice.
- Later options include document import, connected AI agents, shared workspaces, RACI notifications and portfolios.
- Before public release, review naming, template and font rights, handling of uploaded project data, and which examples may be shared.

## Delivery

See the [Studio compass](studio_compass.md) and [milestone plan](studio_plan.md) for the approved Paper and Focus modes.
