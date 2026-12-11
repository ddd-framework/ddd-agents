# Knowledge check 1.1.5

Version: 1.1.5
Since: v1.1.4

## Changelog entries

- **Clear owner words are no longer answered in the configured language because of a URL or a neighbour language**
  (cleaning shared with the deterministic check, start-and-end sample, margin rule of the written answer, settings
  file `config/app/AI/replyLanguage.php`, `writtenDecidedByMargin` in outcome and trace, `app:agent:decision-fixtures`
  like the live site). — `ddd-module-agents-decisions-and-guards-specialist` › references/decision-sites.md (section
  reply language: "Sees", margin rule, "Words without a language"); `ddd-module-agents-specialist` ›
  references/config-map.md (row `replyLanguage.php`) and source-ownership.tsv; `ddd-module-agents-observability-specialist`
  › references/turn-trace-and-inspect.md (trace field).
- **The cleaning of the owner's words keeps more real words; the sample never splits a word** (bare-host ending,
  inline code after a letter or across a line, word-boundary cut, margin 1.0 off also for a one-answer
  distribution; added by this pass). — `ddd-module-agents-decisions-and-guards-specialist` ›
  references/decision-sites.md (same section).
- **A broken config file no longer hides behind the scan-state default** (`AgentConversationFileStatesService::isScanStateShownToEveryReader()`
  through `Config::getSetting()`, read before the provider's guarded call). — `ddd-module-agents-observability-specialist`
  › references/turn-trace-and-inspect.md (section 10a); `ddd-module-agents-specialist` › references/config-map.md
  (row `conversationFiles.php`).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentReplyLanguageDecision::$writtenProbabilities` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::LANGUAGE_SAMPLE_GAP` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::LANGUAGE_SAMPLE_MAX_CHARACTERS` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::LANGUAGE_SAMPLE_WORDS_AT_END` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::LANGUAGE_SAMPLE_WORDS_AT_START` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::TOKENS_WITHOUT_LANGUAGE_EVIDENCE_PATTERNS` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::buildOwnerWordsSampleForLanguageQuestion()` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::isClearWrittenLeaderByMargin()` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageDecision::removeTokensWithoutLanguageEvidence()` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `AgentReplyLanguageSettings` | src/Domain/AI/Entities/Conversations/Agent/Decisions/AgentReplyLanguageSettings.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `ArgusAgentTurnStartDecision::$writtenProbabilities` | src/Domain/AI/Repo/Argus/Conversations/Decisions/ArgusAgentTurnStartDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |
| `ArgusAgentTurnStartDecision::getLanguageAnswerChoices()` | src/Domain/AI/Repo/Argus/Conversations/Decisions/ArgusAgentTurnStartDecision.php | .claude/skills/ddd-module-agents-decisions-and-guards-specialist/references/decision-sites.md |

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no `description` change needed.
  `ddd-module-agents-decisions-and-guards-specialist` already routes "a reply comes in the wrong language" and
  "tuning a site"; `ddd-module-agents-observability-specialist` already routes "a file lacks its scan state".
- References and READMEs updated: decision-sites.md, config-map.md, source-ownership.tsv, turn-trace-and-inspect.md
  (feature commits). Completed by this pass: decision-sites.md names the bare-host ending rule, inline code that never
  opens after a letter, the word-boundary cut, and that at the default probability (0.8) a valid distribution
  (sum about 1) already leads by about 0.55, so the margin setting only binds when a host lowers the probability
  below about 0.75; CHANGELOG entry for the fixes.
- Checked in the code (adversarial review):
  - (a) Margin rule and mixed messages: it fires only when the written answer is the unique top language with at
    least 0.8 (abstentions removed, no renormalisation), so an English sentence with a German quote decides English
    only when the model itself puts 0.8 on English; a real mix (0.6 / 0.4) stays no answer and falls to directive or
    configured language. Code-heavy messages lose the code before the question and the count; what remains decides
    or is undetermined. Residual: a short ask followed by a long pasted text in another language is read in the
    language of the paste (start 30 + end 30 words), as before with the last 40 words. Defect fixed: a margin of 1.0
    did not switch the rule off for a one-answer distribution (`{"de": 1.0}` with a stated confidence of 0.85 leads by
    exactly 1.0); now an explicit off switch (test).
  - (b) Stripping real words: hyphenated compounds (`E-Mail-Adresse`, `Max-Planck-Institut`), `z.B.`, `d.h.`, `bzw.`,
    `Dr. med.`, `und/oder`, `km/h`, umlauts and ß stay (tests). Defects fixed: the bare-host pattern took any
    lower-case `word.word` (`gut.danke`, `ja.nein`, `fertig.danke` — a missing space after a full stop), so "ok.danke
    dir" became undetermined; now the ending must have two or three letters or be a common longer one (`info`,
    `shop`, `online`, …). The inline-code pattern (already in 1.1.4 for the count, now also before the question)
    took everything between two backtick apostrophes (`hab`s gemacht, geht`s`); now it never opens right after a
    letter and never spans a line (tests). Accepted residual: a token with two slashes counts as a path
    (`ja/nein/vielleicht`, `Mo./Di./Mi.`), and a lower-case typo with a two- or three-letter word after the dot
    (`das.ist`) as a host.
  - (c) Sampling: `mb_substr` never broke a UTF-8 sequence, but a part longer than 300 characters was cut inside a
    word (long German compounds). Fixed: start and end are cut at a word boundary; a single word longer than the
    part is still cut (test, also checks valid UTF-8). A decomposed accent (NFD) can only be split in that single-word
    case.
  - (d) Borderline short messages now undetermined (a lower-case host or identifier no longer counts as a word):
    the written answer and the anchor abstain, a request of the turn still decides, else the newest standing
    directive, else the configured language `AIConversation::resolveUserLanguageCode()` (the confirmed language of
    the conversation or its space, else the application default; a host that keeps the account language elsewhere
    overrides `AgentSpacesService::findKnownUserLanguageCode()`). Safe: such tokens carried country evidence
    (`.lu`), not the owner's language.
  - (e) Per key: `Config::getSetting()` reads the application tier for the full dot path and falls back to the
    package tier when the application has no value, so an application `replyLanguage.php` with one key keeps the
    package value of the other. Confirmed with a real temporary application config root (test).
  - (f) Scan-state switch outside the provider's try: a missing key (the package ships no `conversationFiles.php`)
    answers null and the default true; listing still works without any such file (test with a real config root).
    Only a file that cannot be read now throws — intended.
- `ddd-standards`: the new settings are a config file read with `Config::getSetting()` (no env variable); no token,
  secret or foreign-input sink in the diff.
- Stale knowledge removed: none found (no reference still says "last 40 words" or "never throws" for these sites).
  `AIConversationOwnerTurns::buildRecentOwnerWords()` keeps its default of 40 for its other callers.
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "A German message with a .lu link was answered in English. Why, and which setting decides?" →
    `ddd-module-agents-decisions-and-guards-specialist` (decision-sites.md, reply language: cleaning, margin rule,
    `AI.replyLanguage`).
  - "How do I make the written reply language stricter again in my app?" → `ddd-module-agents-specialist`
    (config-map.md row `replyLanguage.php`) → decisions-and-guards (margin 1.0 switches the rule off).
  - "The file list of a conversation fails with a config error since 1.1.5." →
    `ddd-module-agents-observability-specialist` (turn-trace-and-inspect.md section 10a: a config file that cannot be
    read throws).
