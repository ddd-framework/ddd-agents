# Knowledge check 0.21.5

Version: 0.21.5
Since: v0.21.4

## Changelog entries

- **Changed: a document named as the source wins over records whose words match.** —
  `ddd-module-agents-tools-specialist` references/agent-files-and-connected-drives.md (section "The two tool
  packages": the 0.21.5 `decisionCriteria` of `Agent.Files` and the base-prompt rule of `Agentic.md`, section "The
  customer's own records", with `findFiles` by the document's name); the texts themselves live in
  `config/app/AI/Skills/Agent/Files.md` and `config/app/AI/Prompts/AI/Agent/Agentic.md`
- **Added: `AI.documents` `ocrLanguages`** (`AgentDocumentSettings::$ocrLanguages`,
  `AgentDocumentTextExtractionService::buildOcrArguments()`). — `ddd-module-agents-tools-specialist` SKILL.md (section
  Drive mounts, "Documents": the key, `-l deu+eng`, dropped values, one image package per language, an absent language
  reads empty, the installation check warns, the cache key carries the languages); `ddd-module-agents-specialist`
  references/config-map.md (row `documents.php`: key and default), references/installation-check.md (row
  `documentTools`: a WARNING `tesseract:<lang>` per configured language `tesseract --list-langs` does not name)

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| none (no new class) | — | — |

The new PHP members (`AgentDocumentSettings::$ocrLanguages`, the protected `AgentDocumentSettings::readOcrLanguages()`,
the public static `AgentDocumentTextExtractionService::buildOcrArguments()`) are named in the tools specialist's
SKILL.md or the changelog. New config key `AI.documents` `ocrLanguages` (default `[]`, shipped in
`config/app/AI/documents.php`). No web export or wire field changed.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no description change — the tools-specialist description
  already routes `Agent.Files` tools and drive stores (`readDocuments`), the "Documents" paragraph of its SKILL.md now
  names `ocrLanguages` and the language packages of the worker image.
- References and READMEs updated in this pass: tools SKILL.md ("Documents" paragraph: `ocrLanguages`,
  `buildOcrArguments()`, `tesseract-ocr-deu`, empty pages for a missing language, cache key without the languages);
  installation-check.md (`documentTools` warns per missing language pack); agent-files-and-connected-drives.md (the
  0.21.5 criterion and the base-prompt rule, a host `Agentic.md` copies the paragraph). config-map.md was already
  updated with the change. README.md and AGENTS.md need no change (they list neither `AI.documents` keys nor the
  base prompt's rules); the context specialist's what-the-model-sees.md lists the base prompt and its placeholders,
  not its rules, so no change.
- Stale knowledge removed: none found — no reference stated that OCR reads English only or that matching records win
  over a named file.
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "Scanned German PDFs from the drive come back as gibberish through `readDocument` — how do I make OCR read German?"
    -> ddd-module-agents-tools-specialist -> SKILL.md (Drive mounts, "Documents", `ocrLanguages`) and
    ddd-module-agents-specialist -> references/config-map.md (`documents.php`).
  - "We set `ocrLanguages` to `['deu']` but the scans still read empty and the installation check is green — why?"
    -> ddd-module-agents-tools-specialist -> SKILL.md ("Documents": language package in the image, cache lifetime);
    ddd-module-agents-specialist -> references/installation-check.md (`documentTools`).
  - "The owner asks 'laut Teilnehmerliste' and the agent answers from our participants table instead of the file —
    which rule decides that, and what must our own `Agentic.md` keep?" -> ddd-module-agents-tools-specialist ->
    references/agent-files-and-connected-drives.md (`Agent.Files` `decisionCriteria`, base-prompt rule).
- Findings and fixes: the tools SKILL.md listed the `AI.documents` keys without `ocrLanguages` and said nothing about
  language packages (added); the installation-check reference names the language-pack warning (added);
  no reference named the new base-prompt rule or that a host's own `Agentic.md` must carry it (added).

## Open points

Not doc fixes, for the maintainer:
- Fixed before the tag: the cache key carries `ocrLanguages`, and `documentTools` warns for a configured language
  without its pack (`findInstalledOcrLanguages()`, `tesseract --list-langs`).
- `AgentDocumentSettings.php:96`: the pattern `^[a-z]{3}(_[a-z]{3,4})?$` drops a value silently (e.g. `'DEU'`, or
  multi-part codes such as `chi_sim_vert`, `script/Latin`); a dropped value falls back to English without a sign.
  Safe against argument injection (no leading `-`, no `+`), which is its purpose.
