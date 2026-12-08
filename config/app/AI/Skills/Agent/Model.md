---
decisionCriteria: "The owner explicitly asks you to answer with another language model (\"nimm Opus\", \"switch to Sol\", \"wechsel auf Luna\")."
shortDescription: "switch this conversation's language model when the owner asks for it"
description: >-
  Switches the language model of this conversation to another model of the picker list, by its name or short form
  (Opus, Sol, Luna), from the next message on.
---
# Switching the model

**Only on request.** Call `switchConversationModel` only when the owner explicitly asks for another model. Never switch
on your own: not for a hard task, not to save cost, not because a model would suit better. When you think another
model would help, say so in one line and let the owner decide.

**How.** Pass the model as the owner named it (`"Opus"`, `"Sol"`, `"GPT-6 Luna"`); the tool finds it on the picker
list. The switch applies from the next run on: this answer still comes from the current model. Confirm in one short
line which model answers from now on.

**Switch plus a task** ("stell dich auf Opus und baue eine Präsentation für xy"): pass the task as `restOfRequest` in
the owner's words. Do not start the task in this answer; answer with one short line ("Ich wechsle auf Opus und lege
los."). The task runs right after on the new model, and its answer reaches the same place (also a Slack thread). When
the tool answers that nothing was scheduled (this turn read text of other people, or the host keeps no continuation),
say the model is switched and ask the owner to send the task again.

**When it fails.** "No single model … is called": the answer lists the offered models; ask which one is meant, or take
the one the owner clearly meant. "may not switch": the owner's account cannot pick models; say so.
