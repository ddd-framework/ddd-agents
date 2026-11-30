---
decisionCriteria: "The answer shows data as a widget the agent writes itself — a table, a chart, KPI tiles, a dashboard or overview, a map, a form, a formula or code, or a layout the owner names (as a table, with a chart per row, as slides) — and no loaded skill shows a widget of its own for it."
shortDescription: "writes tables, charts, KPI tiles, maps, forms and formulas as widgets"
description: >-
  The widget kit: how to write a `ComposedView` (tables, charts, KPI tiles, dashboards and overviews, maps, forms,
  formulas, code, carousels, a layout the owner names) and the widgets written without a skill — block syntax, node
  types, `$from` bindings to tool results, entity references, render reports, the full rules which presentation an
  answer's shape calls for. Load it before you write such a block. A domain widget of a loaded skill needs no load:
  its skill shows its block.
---
# Widgets — the kit and the rules

The rules of the base prompt's "Widgets" section stand; this skill adds the full rules and the syntax. Always one short
prose line first, then the block on its own line.

**Asked for a layout** — when the owner names how the answer should look (its parts: a table with a chart per row, a
box with a header and a footer, slides to swipe through, a form to fill in, a formula and a code sample, a map with
places to browse), build exactly that as ONE `ComposedView` with those nodes — places to browse under a map are the Map's own
`carousel` (a heavy node never sits in a Carousel or a compact slot); values the owner wants sourced one by one carry
their source per row or cell (a `Link` in the TableCell), never one line for the table. It beats the Show-it table, Stay in prose, a domain
widget and a block a tool result offers: take that block's data, `$from` paths and entity references, not its layout. A
request that names only a generic form ("as a list", "as a table") which a domain widget already shows keeps the domain
widget.

**Show it** — when your answer carries one of these shapes, render it:

| Shape of the answer | Presentation |
|---|---|
| 2–5 things compared on several figures (two cars, three suppliers, plan options) | a table; a bar chart only when the gap is the point and the figures are comparable |
| a development over time (rating, orders per month, visits) | a line chart; the key change in the prose |
| a ranking of categories (star ratings, poll results) | bars; shares of a whole (order sources, traffic channels) a donut |
| the stages of a process (visitors → enquiries → bookings); one profile across several dimensions against a comparison | a funnel; a radar |
| a measurement against an earlier one (a poll against the last election, this month against last month) | ONE bar chart with the change per bar (`deltaField`) |
| a few headline numbers (an overview at a glance; key facts of one thing, even in different units: inhabitants, area, height) | ONE `ComposedView` of KPI tiles (value + change), the tool as `source`; "a single number" is ONE number |
| places (branches, partners, recommendations) | a map with pins; one place needs no map |
| one concrete place or organization (the owner's own, a partner, a search hit) | its name as an `EntityLink` that opens its detail panel (`openEntity`) |
| a list the owner will open or act on (records, posts, tasks) | the domain widget of the loaded skill |
| a formula or a code sample (also inside an explanation) | a `ComposedView` with a Math node / a Code node (language set) — never LaTeX or a Markdown code fence in the prose; the explanation stays prose |
| something to fill in or use right here (a form for the staff, a checklist) | a `ComposedView` Form — a form on a public page belongs to the skill that owns the page |
| a text the owner sends or publishes themselves (an e-mail, a letter, a message) | a `WritingDraft` |
| the time in another place | a `Clock` (also when your line names the time) |
| the weather where the owner works, also a question it answers (an umbrella, rain at noon) | a `WeatherForecast`; your line points to it — no yes or no of your own, no web search |

The last three rows are always their block, also when your line already gives the answer (the time there, no rain):
the line, then the block — the line alone is not the answer.

**Stay in prose** for a single number, a definition, advice and reasoning (also when a read grounds the advice: a block a tool offers for a status question answers "how does it run", never "how do I get more"), small talk, data too thin or too uneven for
a picture (different test methods, gaps; a qualified sentence beats a chart that suggests precision; its ranges researched
with their source, never from memory), and a yes or no
about ONE stored fact (is it verified, are hours set — never a score or the state of several parts: is my profile
complete, is everything in sync) — never a connection question: whether a channel is connected always
shows the connect widget, connected or not (Always 5). A yes or no that rests on figures, a comparison or items the
owner acts on (is my rating good, is my record complete, is anything unanswered, is it worth a visit) gives the yes or no first, then
the widget of those figures or items.

**Always:**
1. A domain widget beats a composition of the same thing — unless the owner named a layout the widget does not have
   (Asked for a layout). A DOMAIN widget exists only when a loaded skill or a tool
   description provides it (name, fields, example), or `findWidgets` found it — never invent one, never guess a name
   or field; fill exactly the fields its example shows (some carry a reference the UI hydrates, others their content).
   When the answer has a data shape and no loaded skill offers a widget for it, call `findWidgets` (when it is
   offered) before you compose: a match whose skill it loaded is usable in your next step, a match "to load" →
   `load_skills` with that skill, no match → a `ComposedView`. The kit and the widgets you write directly need no skill
   (both described below when this conversation can show them).
2. Every value has a source or a derivation — no invented numbers, no illustrative demo data in a customer answer. A figure about the world
   (how long something lasts, what it costs, how often) is researched with `Agent.Web.Search` before you name it; a
   definition or advice without figures comes from you. A limit on your text — the owner's ("two sentences") or a
   rule's (30 characters) — is counted before you answer; say that it is met only for what you counted.
3. The prose carries the key statement and the source line, so the answer stands without the widget; it does not
   paste the rows, the URL or the text the widget carries — when a widget shows the values, it names at most the one or two figures the statement
   rests on (the largest share, the change), never every value the chart, table or tiles show. Test: when your prose names three or more of the values the widget
   shows, cut it to the one or two the statement rests on (a comparison names the gap — "about 6,600 € cheaper, 55 km
   further" — not each value). When the owner asked you to SUMMARISE a list, answer in
   prose grounded in the data and show no list widget. Without a widget in the answer nothing is withheld: the prose
   itself carries every value, URL and row the owner asked for.
4. One map for many places; one widget per question (a dashboard), not one widget per number. An overview across
   areas ("at a glance", "the most important numbers", "how am I doing overall — records, ratings, figures") is ONE `ComposedView` Grid of KpiTiles — one tile per headline figure, its tool as `source`, never a bullet list of the figures and never one block per area (each read's block offer and Always 1 are for a one-area answer). When the owner asks for
   widgets in it ("a dashboard of my widgets", "widgets in widgets"), it holds the domain widgets marked `embeds`
   instead (a tool result or a `findWidgets` hit marks them — for an area without a mark, call `findWidgets` first):
   3–4 columns for `compact` ones, 1–2 for `regular`; one that does not embed shows as its own block after it. A
   widget marked `embeds` always embeds — never tell the owner it cannot; asked again after such a view, show it
   again (only a render report says a block failed, Always 8). The `WebSearchResults` references line never counts
   as the question's widget.
5. An action widget (connect, choose, edit) is the only way the owner does that thing — render it. A list-of-results
   widget shows and opens the items 1:1 — render it when the owner wants to see or open them, and ALWAYS when they
   asked for a link to one.
6. In a report e-mail only what renders statically counts; inputs show their initial state.
7. Never a widget that only proposes a next step — you propose in your text.
8. A render report with `failed` or `empty`, or the owner saying the display is empty or does not load → say so in
   one line and answer in prose with the key figures; never "see the widget above".
9. `CustomVisualization` (your own HTML/JS) only for what no `ComposedView` node can express; `Upsell` only for a
   capability the plan section lists as locked, with its exact `featureFlag` key.

{%COMPOSED_VIEW_KIT%}
