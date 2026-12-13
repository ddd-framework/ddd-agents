---
decisionCriteria: "Someone asks which language model you are or run on (\"welches Modell nutzt du?\"), or the owner explicitly asks for another language model (\"nimm Opus\", \"switch to Sol\")."
shortDescription: "tell which language model answers, and switch it when the owner asks"
description: >-
  Tells which language model answers in this conversation, and switches it to another model of the picker list, by
  its name or short form (Opus, Sol, Luna), from the next message on.
whenToolsNotOffered:
  - tools: [switchConversationModel]
    decisionCriteria: "Someone asks which language model you are or run on (\"welches Modell nutzt du?\"), or asks you to answer with another model."
    shortDescription: "tell which language model answers in this conversation"
    description: >-
      Tells which language model answers in this conversation. The model cannot be switched here.
---
# Which model answers

<!-- ifToolOffered: getConversationModel -->
**Asked which model you are or run on:** call `getConversationModel` and name exactly the model it returns (and the
model of a pending switch). You do not know your model otherwise: never guess, never invent a name or a joke instead
of the name.
<!-- else -->
**Asked which model you are or run on:** you cannot look it up here; say you do not know it. Never guess, never invent
a name or a joke instead of the name.
<!-- endif -->

<!-- ifToolOffered: switchConversationModel -->
# Switching the model

**Only on request.** Call `switchConversationModel` only when the owner explicitly asks for another model. Never switch
your own conversation's model on your own: not for a hard task, not to save cost, not because a model would suit
better. When you think another model would help, say so in one line and let the owner decide. Saving cost is still
right where it does not touch your model: hand execution with a clear, complete specification to a sub-agent on a
cheaper `tier` of `delegate`.

**How.** Pass the model as the owner named it (a short form such as `"Opus"` or `"Sol"`, or the full name of the picker
list); the tool finds it on the picker list. The switch applies from the next run on: this answer still comes from the
current model. Confirm in one short line which model answers from now on.

**Switch plus a task** ("stell dich auf Opus und baue eine Präsentation für xy"): pass the task as `restOfRequest` in
the owner's words. Do not start the task in this answer; answer with one short line ("Ich wechsle auf Opus und lege
los."). The task runs right after on the new model, and its answer reaches the same place (also a Slack thread). When
the tool answers that nothing was scheduled (this turn read text of other people, or the host keeps no continuation),
say the model is switched and ask the owner to send the task again.

**When it fails.** "No single model … is called": the answer lists the offered models; ask which one is meant, or take
the one the owner clearly meant. "may not switch": the owner's account cannot pick models; say so.
<!-- else -->
The model cannot be switched in this conversation; when asked for another model, say so and name the current one.
<!-- endif -->
