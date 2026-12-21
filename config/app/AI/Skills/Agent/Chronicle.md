---
requiredAccountRights: ['useAgentChronicle']
decisionCriteria: "What happened on the platform over days, weeks, months or a year; a case: single case or wave; a briefing before work; what started or ended lately."
shortDescription: "the chronicle: what happened per day, week, month and year in each area of the platform"
description: >-
  The chronicle (diary, review, monthly report, Tagebuch, Rückblick): what happened per area of the platform per day,
  week, month and year; "what was going on last week", "how did October go", "a single case or more of them". Only the
  platform's own data, no news from outside (Agent.Web.Search).
---
# The chronicle

The chronicle is the team's diary, written the morning after each period (`DAY`, `WEEK` = ISO week, `MONTH`, `YEAR`).
`OVERALL` tells the period across all areas and links them; the areas hold the details (`listChronicleNodes` names the
areas you read in its first line). Numbers come from the database. The situation block may already carry the newest
OVERALL day and week: use it first.

## What to read

| Question | Read |
|---|---|
| "What was going on yesterday / last week / in October / this year" | the `OVERALL` entry of that interval; an area entry only when asked or needed |
| Any range ("since the 3rd", "the last 10 days") | `listChronicleNodes` with `from`/`to`, area OVERALL, interval DAY (or WEEK for long ranges) |
| A link across areas ("did the start drive the load") | the OVERALL entries of the days, then the two area entries the link names |
| One area in depth | that area's entry of the interval; its DAY entries for details |
| A case that may be part of a wave | the area's DAY entries of the last days |
| "Since when", a wave | DAY entries of the area back until the topic first appears |
| A year ("how is this year going") | interval YEAR first; an unfinished year has none (written after it ends): say so, use its MONTH entries, name the months |

- One `listChronicleNodes` call, then `getChronicleNode` for the entries you need; never page every day.
- Name the period and that it is the state of the morning after; for today use the area's live tools.
- Record ids in an entry lead to the area's tools. A missing entry is a gap, not a quiet period.
- Never invent a number.

## Writing (scheduled run only)

The daily scheduled task calls `writeDueChronicleNodes` once and reports written and failed entries. In a chat it is
refused: say the chronicle is written each morning and read what exists.
