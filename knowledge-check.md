# Knowledge check 1.1.8

Version: 1.1.8
Since: v1.1.7

## Changelog entries

- **On a phone the voice start button sits concentric in the resting composer's pill.** No host step. The action slot of the resting pill is at least one control (40 px) wide and centres what it holds: the 32 px voice start button stood 2 px from the pill's right edge and 6 px from its top and bottom, now 6 px on all three sides. A 40 px control (the send button) keeps its place. — `ddd-module-agents-widgets-specialist` › references/chat-window-parts.md (phone layout, "What the package lays out", the resting composer); web/README.md (phone table, row Composer; added by this pass).

## New symbols

None: no public symbol is new since v1.1.7.

## Knowledge pass (a fresh session, not the one that built the change)

- Skills new or updated, their `description` triggers: no new skill, no description change. The widgets skill's
  description names "runs on a phone" and its task table routes the chat on a phone to chat-window-parts.md.
- References and READMEs updated: chat-window-parts.md (feature commit; this pass names the 32 px as the start
  button's default size, `--agents-voice-start-button-size`, and rewraps the lines); web/README.md phone table, row
  Composer, gets the slot rule (the feature commit left it out).
- Checked in the code: the rule sits in `.phoneComposer[data-agents-composer="rest"] .actions` only; `.actions` is
  a flex row (`display: flex`, `align-items: center`), so `justify-content: center` with `min-width: 40px` centres a
  narrower control. Geometry: the pill is 44 px with 2 px right padding, the slot 40 px, the start button 2rem: 4 + 2 =
  6 px from the right, (44 − 32) / 2 = 6 px from top and bottom. A 40 px control fills the slot and stays where it
  was; several host controls make the slot wider than 40 px and centring changes nothing. The open box is untouched.
- `ddd-standards`: no token, secret, setting or foreign-input sink in the diff.
- Stale knowledge removed (renamed or removed symbols, contradictions, packages that link here): none found; no
  skill, reference or README placed the start button at the pill's edge. The voice skill (adopting-voice.md,
  routes-ring-tools-and-admin.md) and README.md name the start button without its position.
- Public repository: the diff names no application, person or local path.
- Trigger questions (a fresh session picks the right skill):
  - "On a phone the voice button in the empty composer hugs the right edge of the pill; is that the package?" →
    `ddd-module-agents-widgets-specialist` (chat-window-parts.md, phone layout): no, since 1.1.8 it stands
    concentric in the end cap; a host that changed `--agents-voice-start-button-size` gets it centred too.
