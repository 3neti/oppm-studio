export const guidePath = '/agents/OPPM_AGENT_GUIDE.md';
export const schemaPath = '/schemas/v1/oppm.schema.json';

export function authoringPrompt(starter: string) {
    return `Help me build a one-page project plan for OPPM Studio. Ask for my project brief if I have not supplied one. Clarify missing decisions about the goal, lead, time frame, tasks, roles, risks, targets and actual progress. Propose a schedule and assignments for review when needed. Get my approval for assumptions before generating the final plan. Never invent completed work, funding or commitments.

Use the OPPM Studio v1 agent guide and JSON Schema if supplied. Ask for an exact start date when the plan exceeds 36 days.

Return the final plan as raw YAML only, starting with oppm: on its own line. No Markdown fences, signatures, Studio metadata, aliases or additional fields. Follow the fictional example below for structure only. Replace its contents with my project. Quote ambiguous strings and keep numbers and booleans unquoted.

- header: project up to 64 characters, project_leader 36, wig.text 180. Use date "Day D of N" with 1 <= D <= N. D and N count reporting columns, even for months.
- timeline: always use unit: day and periods: N (1–36). For up to 36 undated days use relative: true. For longer projects use relative: false, quoted YYYY-MM-DD start_date and end_date, and period_days of 1, 3, 7, 14 or 31. 31 means calendar months. Use 30 three-day periods for 90 days or 6, 12 or 18 monthly periods for that many full months. Use column numbers in task dates, risk review_day and checkpoints. Optional stage_bands use distinct single periods with start equal to end and labels up to 10 characters.
- key_results: 1–6 objectives with unique IDs like G1. Limit short_label to 24 characters and target to 48 characters of text.
- stakeholders: 1–8 roles. Use unique codes starting with an uppercase letter, up to 3 uppercase letters or digits total. Names up to 24 characters.
- initiatives: 1–22 tasks. Title up to 100 characters. Use inclusive integer start and end within 1..N, at least one existing objective ID in key_results and a nonempty raci map. Include only confirmed, distinct periods within each task in completed_periods. Omit it if none. Studio derives objective completion. Optional on_hold is boolean. Optional tor_references has 1–2 strings up to 80 characters each.
- risks: optional, up to 6. Use unique single uppercase letter IDs, title up to 65 characters, status immediate, pending or resolved, target_or_threshold up to 110 characters and a nonempty raci map. Optional review_day must be within 1..N. Map existing objective IDs to direct or indirect in objective_impact.
- Use existing role codes only in raci. Assign exactly one accountable and at least one responsible role per row. Values are R, A, A/R, C or I.
- dashboard: 1–4 metrics with unique labels up to 18 characters. Use integer current >= 0 and target >= 1, both <= 999999999. For money use currency: true and currency_code such as USD or PHP.
- execution: use outcome and leads with exact dashboard labels. Keep the outcome separate from leads. Include approved interim targets in checkpoints as a list of {metric, period, target} with one entry per metric and period.
- summary: optional Progress note up to 100 characters plus up to three other notes of 160 characters each. Studio supplies progress counts. Use short alphabetic headings up to 12 characters. Avoid Startup and Risk headings, braces and line breaks.

Daily example only
${starter.trim()}`;
}
