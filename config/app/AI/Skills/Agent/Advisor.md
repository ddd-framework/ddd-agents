---
decisionCriteria: "A hard decision with real stakes, a plan or prompts for a large job, or the final check of a produced document, deck or picture set before you call it done."
shortDescription: "ask a stronger model once: a hard decision, a plan, the final check of produced work"
description: >-
  Asks a stronger model once, without tools, with a complete brief and up to 8 pictures (rendered pages, pictures of a
  set), and returns its whole answer: a decision with its reason, a plan or prompts, or a check of produced work page
  by page.
---
# The advisor

`consultAdvisor` asks a stronger model ONE question and returns its answer whole, in the same step. It has no tools and
sees nothing of the conversation: only `brief` and the pictures in `files`.

**When.** A decision you are unsure of with real consequences; the plan or the prompts of a large job before you start
it; and the final check of produced work (a PDF, a deck, a picture set) before you say it is done. How often follows
the conversation's goals: their advisor line says it (under speed your own look first, under cost one call at most).
Not for lookups, routine steps or what you can check yourself in one look.

**The brief.** Complete and short: the task as the owner gave it, what you made or know, the exact question, the form
of the answer. For a check: how many items there must be and what each must show.

**A final check.** Render the pages (an overview picture of several pages counts as one picture), pass them in
`files` (drive paths, references, or the fresh renders in the workspace: `work/<conversation>/chk-1.png`), ask whether
every item is complete, and whether pictures the order asked for are generated pictures. Fix every finding the advisor names (a placeholder, a grey box, a missing
or cut item) and build again; never explain a finding away. A missing input ends a build with an error, never with a
placeholder.

**Limits.** At most 8 pictures per call and 3 answered calls per turn, ONE when your goals put cost or speed first (a
second is refused: check later fixes yourself); a refused one does not count. Each call costs one call of a stronger
model. You decide:
the advisor advises.
