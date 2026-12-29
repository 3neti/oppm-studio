# OPPM Studio compass

[Product direction](interactive_oppm.md) · [Implementation plan](studio_plan.md)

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

## Decision test

Does the change make the next project decision easier to see on one page? Can the user reverse the change and still print a faithful handout? If a feature needs another screen, first try a contextual panel. Defer Projects, subscriptions, sharing, hosted AI and organizational features until the single-page workflow works.
