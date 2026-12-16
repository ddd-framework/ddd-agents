import {
  describeTraceBackgroundJob,
  describeTraceContextSegment,
  describeTraceDecisionSite,
  describeTraceDecisionSummary,
  describeTraceDetachedCallLine,
  describeTraceSignal,
  describeTraceSignalSource,
  describeTraceSignalText,
  describeTraceWakeCondition,
  isTraceBackgroundJobLabel,
  TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE,
  type TraceLabelTranslate,
} from "./trace-labels";

/** A translate function that marks what went through it, with its replacements filled in. */
const translate: TraceLabelTranslate = (text, replacements) =>
  `«${Object.entries(replacements ?? {}).reduce((filled, [name, value]) => filled.replace(`%${name}%`, String(value)), text)}»`;

describe("the name of a decision site", () => {
  it("is the text key of a known site, whatever the server's label says", () => {
    expect(describeTraceDecisionSite("skillPreload", "Skill preload", translate)).toBe("«Skill preload»");
    expect(describeTraceDecisionSite("planDynamics", "Plan", translate)).toBe("«Working plan»");
    expect(describeTraceDecisionSite("delegationAdmission", null, translate)).toBe("«Sub-agent admission»");
  });

  it("is the server's label for a site it does not know, else the id in words", () => {
    expect(describeTraceDecisionSite("newSite", "New site of the server", translate)).toBe("New site of the server");
    expect(describeTraceDecisionSite("newSiteOfTheLoop", "", translate)).toBe("New site of the loop");
    expect(describeTraceDecisionSite(null, null, translate)).toBeNull();
  });

  it("translates with the chat's texts by default", () => {
    expect(describeTraceDecisionSite("replyLanguage")).toBe("Reply language");
  });
});

describe("the name of a signal", () => {
  it("is named by the tag of a platform note first, then by its source", () => {
    expect(describeTraceSignal("plan", "LOOP_NUDGE", null, translate)).toBe("«Task plan»");
    expect(describeTraceSignal("sub agent run ended", "SUB_AGENT_RUN_ENDED", null, translate)).toBe("«Sub-agent finished»");
    expect(describeTraceSignal(null, "PHONE_CALL_ENDED", null, translate)).toBe("«Call ended»");
  });

  it("names the four ends of a background job by their source", () => {
    expect(describeTraceSignal(null, "BACKGROUND_JOB_ENDED", null, translate)).toBe("«Background job finished»");
    expect(describeTraceSignal(null, "BACKGROUND_JOB_ENDED_WITHOUT_RESUME", null, translate)).toBe("«Background job finished, read later»");
    expect(describeTraceSignal(null, "BACKGROUND_JOB_ENDED_REPLAY", null, translate)).toBe("«Background job finished (repeated)»");
    expect(describeTraceSignal(null, "BACKGROUND_JOB_ENDED_WITHOUT_RESUME_REPLAY", null, translate)).toBe(
      "«Background job finished, read later (repeated)»",
    );
    expect(describeTraceSignal("background job ended", null, null, translate)).toBe("«Background job finished»");
  });

  it("names a step the owner's typed message confirmed after the message, not after a click", () => {
    expect(describeTraceSignal(TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE, "STEP_CONFIRMATION", null, translate)).toBe("«Step confirmed by the owner's message»");
    expect(describeTraceSignal("step confirmation", "STEP_CONFIRMATION", null, translate)).toBe("«Click on a step»");
    expect(describeTraceSignalSource("STEP_CONFIRMATION", TRACE_SIGNAL_KIND_STEP_CONFIRMED_BY_MESSAGE, translate)).toBe("«Step confirmed by the owner's message»");
    expect(describeTraceSignalSource("STEP_CONFIRMATION", "step confirmation", translate)).toBe("«Click on a step»");
    expect(describeTraceSignalSource("LOOP_NUDGE", "plan", translate)).toBe("«Nudge of the loop»");
  });

  it("finds the source in the words the server wrote for it", () => {
    expect(describeTraceSignal("delegations settled", null, null, translate)).toBe("«Sub-agents finished»");
  });

  it("is the server's label, the kind or the source in words for a signal it does not know", () => {
    expect(describeTraceSignal("new-tag", "HOST_SOURCE", "Host signal", translate)).toBe("Host signal");
    expect(describeTraceSignal("new-tag", "HOST_SOURCE", null, translate)).toBe("new-tag");
    expect(describeTraceSignal(null, "HOST_SOURCE", null, translate)).toBe("Host source");
    expect(describeTraceSignal(null, null, null, translate)).toBeNull();
  });
});

describe("the wake condition of a delegation", () => {
  it("is a whole sentence for every stored condition", () => {
    expect(describeTraceWakeCondition("ALL", translate)).toBe("«Continues when all sub-agents are done»");
    expect(describeTraceWakeCondition("any", translate)).toBe("«Continues as soon as one sub-agent is done»");
    expect(describeTraceWakeCondition("QUORUM", translate)).toBe("«Continues when enough sub-agents are done»");
    expect(describeTraceWakeCondition("BACKGROUND", translate)).toBe("«Runs in the background, the conversation does not wait»");
  });

  it("names a condition it does not know inside a sentence, and is none without a condition", () => {
    expect(describeTraceWakeCondition("FIRST_FAILURE", translate)).toBe("«Continues on the condition FIRST_FAILURE»");
    expect(describeTraceWakeCondition(" ", translate)).toBeNull();
    expect(describeTraceWakeCondition(null, translate)).toBeNull();
  });
});

describe("the name of a context segment type", () => {
  it("is the text key of a known type, else the server's label, else the type", () => {
    expect(describeTraceContextSegment("BASE_PROMPT", "System prompt", translate)).toBe("«System prompt»");
    expect(describeTraceContextSegment("PURPOSE_DIRECTIVE", "Conversation purpose directive: Support", translate)).toBe("«Directive of the conversation purpose»");
    expect(describeTraceContextSegment("HOST_SEGMENT", "Segment of the host", translate)).toBe("Segment of the host");
    expect(describeTraceContextSegment("HOST_SEGMENT", null, translate)).toBe("HOST_SEGMENT");
    expect(describeTraceContextSegment(null, null, translate)).toBeNull();
  });
});

describe("the label of a background job", () => {
  it("names the tool, given the tool's name or the label the server wrote", () => {
    expect(describeTraceBackgroundJob("Common.Worlds.list", translate)).toBe("«Background job: runs the tool Common.Worlds.list»");
    expect(describeTraceBackgroundJob("Background job: run tool Common.Worlds.list", translate)).toBe("«Background job: runs the tool Common.Worlds.list»");
  });

  it("names another operation after the translated words, and is the plain word without a name", () => {
    expect(describeTraceBackgroundJob("Background job: rebuildIndex", translate)).toBe("«Background job: rebuildIndex»");
    expect(describeTraceBackgroundJob("Background job: run tool ", translate)).toBe("«Background job»");
    expect(describeTraceBackgroundJob(null, translate)).toBe("«Background job»");
  });

  it("recognises a label the server wrote for a background job", () => {
    expect(isTraceBackgroundJobLabel("Background job: run tool Common.Worlds.list")).toBe(true);
    expect(isTraceBackgroundJobLabel("Collect the campaigns of the world")).toBe(false);
    expect(isTraceBackgroundJobLabel(null)).toBe(false);
  });
});

describe("the note of a signal", () => {
  it("quotes the owner's own words of a message sent during the run, without the instruction to the model", () => {
    expect(
      describeTraceSignalText(
        'While you were working, the owner sent: (message 12) "Add today\'s date." · (message 13) "And the "big" one." — take it into account now: answer it.',
        translate,
      ),
    ).toBe(`«Sent during the run: Add today's date. · And the "big" one.»`);
    expect(describeTraceSignalText('The owner typed before your opener was delivered: (message 2) "Hi" — compose ONE message …', translate)).toBe(
      "«Sent before the opening line was delivered: Hi»",
    );
  });

  it("tells a sub-agent's run end in words and leaves its result to the detail", () => {
    expect(describeTraceSignalText("Sub-agent #4 «Count the campaigns» COMPLETED (run 1, 0 s). Result:\n10 campaigns run.", translate)).toBe(
      "«Sub-agent #4 «Count the campaigns» is done (run 1).»",
    );
    expect(describeTraceSignalText("Sub-agent #2 «Prices» FAILED (timedOut — no step for 5 min). No result.", translate)).toBe(
      "«Sub-agent #2 «Prices» failed.»",
    );
    expect(describeTraceSignalText("Sub-agent «Prices» ended. No result.", translate)).toBe("«Sub-agent «Prices» ended.»");
  });

  it("is none for a note in another form", () => {
    expect(describeTraceSignalText("[SIGNAL:plan] Two items are open.", translate)).toBeNull();
    expect(describeTraceSignalText(null, translate)).toBeNull();
  });
});

describe("the end note of a background job", () => {
  it("tells each end the package writes in words, keeping the job's name and the server's duration", () => {
    expect(describeTraceSignalText("Background job #84 «sleep 120 && echo ui-a» SUCCEEDED (ran 2 min).\nResult:\nexit 0 · 120 s", translate)).toBe(
      "«Background job #84 «sleep 120 && echo ui-a» finished (ran 2 min).»",
    );
    expect(describeTraceSignalText("Background job #5 «npm test» FAILED (ran 4 min 12 s).", translate)).toBe("«Background job #5 «npm test» failed (ran 4 min 12 s).»");
    expect(describeTraceSignalText("Background job #6 «build» TIMED OUT after its limit of 600 s and was stopped.", translate)).toBe(
      "«Background job #6 «build» reached its time limit of 600 s and was stopped.»",
    );
    expect(describeTraceSignalText("Background job #7 «build» was LOST (session gone): its result is not available; what it changed before may persist.", translate)).toBe(
      "«Background job #7 «build» was lost: its result is not available.»",
    );
    expect(describeTraceSignalText("Background job #8 «site download dl-16 of www.ietf.org» was stopped by the owner after 45 s.", translate)).toBe(
      "«Background job #8 «site download dl-16 of www.ietf.org» was stopped by the owner after 45 s.»",
    );
    expect(describeTraceSignalText("Background job #9 «x» was cancelled after 3 s.", translate)).toBe("«Background job #9 «x» was cancelled after 3 s.»");
  });

  it("tells a wake-up that rang with its note, and the sub-agent that started a job", () => {
    expect(describeTraceSignalText("Wake-up #14 (set 10 min ago): Check the import", translate)).toBe("«Wake-up #14 rang (set 10 min ago): Check the import»");
    expect(describeTraceSignalText("Wake-up #15 (set earlier): Look again", translate)).toBe("«Wake-up #15 rang: Look again»");
    expect(describeTraceSignalText("Background job #3 «ls» SUCCEEDED (ran 2 s). Started by sub-agent #2 «Build».", translate)).toBe(
      "«Background job #3 «ls» finished (ran 2 s).» «Started by sub-agent #2 «Build».»",
    );
    expect(describeTraceSignalText("Background job #4 «ls» FAILED (ran 1 s). Started by a sub-agent.", translate)).toBe("«Background job #4 «ls» failed (ran 1 s).» «Started by a sub-agent.»");
  });

  it("is none for an end phrase it does not know", () => {
    expect(describeTraceSignalText("Background job #4 «ls» ended (UNKNOWN).", translate)).toBeNull();
  });

  it("reads the end from the end of the head: a label that holds an end phrase never stands in for the real end", () => {
    expect(describeTraceSignalText("Background job #21 «printf '» SUCCEEDED (ran 1 s). '; exit 1» FAILED (ran 2 s).", translate)).toBe(
      "«Background job #21 «printf '» SUCCEEDED (ran 1 s). '; exit 1» failed (ran 2 s).»",
    );
    expect(describeTraceSignalText("Background job #22 «echo » SUCCEEDED (ran 1 s). Started by a sub-agent.» FAILED (ran 3 s).", translate)).toBe(
      "«Background job #22 «echo » SUCCEEDED (ran 1 s). Started by a sub-agent.» failed (ran 3 s).»",
    );
    expect(describeTraceSignalText("Background job #23 «x» was stopped by the owner after 45 s. Started by a sub-agent.", translate)).toBe(
      "«Background job #23 «x» was stopped by the owner after 45 s.» «Started by a sub-agent.»",
    );
  });

  it("keeps a head whose end after the name's last » is no known form as the server wrote it", () => {
    expect(describeTraceSignalText("Background job #24 «printf '» SUCCEEDED (ran 1 s). '» ended oddly.", translate)).toBeNull();
    expect(describeTraceSignalText("Background job #25 «a» SUCCEEDED (ran 1 s). and more", translate)).toBeNull();
    expect(describeTraceSignalText("Background job #26 «no end of the name", translate)).toBeNull();
  });
});

describe("the line of a call whose work runs in the background", () => {
  it("says that the command or the call runs on until the job's end is reported", () => {
    expect(describeTraceDetachedCallLine({ id: 84, reportedAt: null, reportKind: null }, true, translate)).toBe("«The command runs in the background as job #84.»");
    expect(describeTraceDetachedCallLine({ id: 85 }, false, translate)).toBe("«Runs in the background as job #85.»");
  });

  it("is none without a job and once its end is reported", () => {
    expect(describeTraceDetachedCallLine(null, true, translate)).toBeNull();
    expect(describeTraceDetachedCallLine({ id: 84, reportedAt: "2026-12-04 06:46:02", reportKind: "NOTIFICATION" }, true, translate)).toBeNull();
    expect(describeTraceDetachedCallLine({ id: 84, reportedAt: null, reportKind: "TURN_STOP" }, true, translate)).toBeNull();
    expect(describeTraceDetachedCallLine({ id: 84, state: "SUCCEEDED", reportedAt: null }, true, translate)).toBeNull();
    expect(describeTraceDetachedCallLine({ id: 84, state: "RUNNING", reportedAt: null }, true, translate)).toBe("«The command runs in the background as job #84.»");
  });
});

describe("the summary of a decision", () => {
  it("counts the admitted sub-agents and keeps what follows a fixed phrase", () => {
    expect(describeTraceDecisionSummary("admitted 2 of 2 sub-agents (lock acquired)", translate)).toBe("«Sub-agents admitted: 2 of 2»");
    expect(describeTraceDecisionSummary("admitted 1 of 1 sub-agent", translate)).toBe("«Sub-agents admitted: 1 of 1»");
    expect(describeTraceDecisionSummary("answer accepted · P(announces) 0.12", translate)).toBe("«Answer accepted» · P(announces) 0.12");
    expect(describeTraceDecisionSummary("message passed", translate)).toBe("«Message passed»");
  });

  it("reads the preload, plan, opening-line and language summaries, keeping names and probabilities", () => {
    expect(describeTraceDecisionSummary("preloaded Agent.Sandbox.Shell", translate)).toBe("«Preloaded: Agent.Sandbox.Shell»");
    expect(describeTraceDecisionSummary("no preload (abstained) · pass 2 under Agent.Sandbox.Shell", translate)).toBe(
      "«No preload» (abstained) · «round 2 under Agent.Sandbox.Shell»",
    );
    expect(describeTraceDecisionSummary("plan first · P 0.95 (not told to the model)", translate)).toBe("«Plan first» · P 0.95 («not told to the model»)");
    expect(describeTraceDecisionSummary("opening line shown · P 0.91", translate)).toBe("«Opening line shown» · P 0.91");
    expect(describeTraceDecisionSummary("de (written by the owner)", translate)).toBe("«de («written by the owner»)»");
    expect(describeTraceDecisionSummary("finished plan with 3 items retired", translate)).toBe("«Finished plan with 3 items retired»");
    expect(describeTraceDecisionSummary("preloaded A, B, C +2 more for the next plan item", translate)).toBe(
      "«Preloaded for the next plan item: A, B, C «+2 more»»",
    );
  });

  it("is none for a summary in another form", () => {
    expect(describeTraceDecisionSummary("result yes", translate)).toBeNull();
    expect(describeTraceDecisionSummary("answer accepted by rule", translate)).toBeNull();
  });
});
