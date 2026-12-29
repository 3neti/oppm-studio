# Interactive OPPM Studio

## Decisions

- Serve anyone organizing a project. Assume no familiarity with the book, YAML or project management terminology.
- Let people bring their own AI. Provide a copyable prompt, the supported YAML format and a validated example. A user can describe a project in their preferred assistant and bring the YAML back to Studio. Manual creation must also work without AI.
- Make the one-page plan the primary editing surface. Start with the FASTrAC Task 7 Day 3 simulation before designing a Projects screen.

The [original strategy](strategy_plan.md) describes the PDF milestone. The browser editor described here is proposed work. The existing application renders plans through Artisan.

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

The sample has 22 tasks, 21 relative days, six objectives and six roles. Three tasks are complete, nine are underway and ten have yet to start. The single simulated $50,000 receipt fills the startup bar and one quarter of the $200,000 project target. Risks C and F require immediate attention. The summary is authored text. It can become stale after an edit.

## Interaction ideas to test

1. Open directly on the familiar landscape page. Keep zoom, undo, redo, baseline comparison and export outside the printable area.
2. Select a task name to edit its wording. Select a planned square to record progress. Keep schedule changes separate so a progress update cannot silently move a deadline. Explain filled and outlined symbols on hover, focus and tap.
3. Use a contextual panel for TOR references, assignments, risk actions, funding and long text. Highlight the selected row and column. Provide keyboard navigation and a larger touch target for dense cells.
4. Test a single change end to end. Record a second simulated $25,000 receipt. Startup stays at 100%, total funding becomes $75,000 of $200,000, and the remaining gap becomes $125,000. Flag the summary for review. Undo restores Day 3. This requires linking the two funding measures, which are independent values in the current YAML.
5. Export the updated YAML and one-page PDF. Reopen the YAML and check the same values, positions, colors and labels. Keep references legible and surface overflow before export.

Explore a shared layout model for the interactive browser page and TCPDF. Preserve the approved grid geometry and use existing rendering tests as regression checks. Avoid storing a second independent copy of project state in the page graphics.

## Business questions still open

- Test a free blank template, YAML conversion and monochrome PDF against paid online updates, color exports, branding and history. Compare one-off purchases with subscriptions. Pricing and feature limits remain undecided.
- Explore child plans that inherit a task's owner, schedule and budget. Define how progress rolls up without counting shared work twice.
- Later options include document import, conversational updates, reviewed forecasts, shared workspaces, RACI notifications and portfolios.
- Before public release, review naming, template and font rights, handling of uploaded project data, and which examples may be shared.

## Delivery

See the [Studio compass](studio_compass.md) and [milestone plan](studio_plan.md) for the approved Paper and Focus modes.
