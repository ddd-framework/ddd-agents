# Knowledge check 0.22.4

Version: 0.22.4
Since: v0.22.3

## Changelog entries

- **Changed: the voice answer token and the OAuth connect state are purpose JWTs of Core.** — CHANGELOG.md
  (`## Unreleased`: purposes `agents.voice.answer` and `agents.connection-oauth`, unchanged refusals, removed protected
  methods, deprecated `STATE_PURPOSE`; host steps: Core 3.59.0 or later, `JWT_HASH_KEY` a secret of at least 16
  characters and never a public key, delete overrides of the removed methods, in-flight tokens fail once);
  `ddd-module-agents-voice-specialist` references/routes-ring-tools-and-admin.md ("The answer token": purpose, claim
  `callId`, 400 for another call, purpose or a login token, 410 past the deadline);
  `ddd-module-agents-tools-specialist` references/agent-connections.md ("OAuth": state purpose, 15 minutes, a login token
  is refused); `ddd-module-agents-specialist` references/installation.md (`JWT_HASH_KEY` row: the derived keys and the
  length rule); README.md (`JWT_HASH_KEY` row of the reference host, `JWT_HASH_KEY` row of the test kernel).
- **Test only (`7bb5d11a`): by-reference route arguments passed as references in the oversight refusal test.** — no
  knowledge change (no behaviour of the package changed).

## New symbols

| Symbol | Declared in | Knowledge |
|---|---|---|
| `AgentVoiceRingService::ANSWER_TOKEN_CALL_ID_CLAIM` | src/Domain/AI/Services/Voice/AgentVoiceRingService.php | routes-ring-tools-and-admin.md (claim `callId`); CHANGELOG.md |
| `AgentConnectionConnectsService::STATE_JWT_PURPOSE` | src/Domain/AI/Services/Connections/AgentConnectionConnectsService.php | agent-connections.md ("OAuth"); CHANGELOG.md |

Changed value: `AgentVoiceRingService::ANSWER_TOKEN_PURPOSE` (`agent-voice-answer` → `agents.voice.answer`, now the
JWT purpose). Removed: `AgentVoiceRingService::getAnswerTokenSecret()`, `buildAnswerTokenHmac()` (protected; named in
CHANGELOG.md only). Deprecated: `AgentConnectionConnectsService::STATE_PURPOSE`. No config key, route, prompt, server
message or web export changed (`web/` untouched; the answer token stays opaque to the web half). Required Core floor
raised to `^3.59.0`; the test environment sets `JWT_HASH_KEY` and `JWT_HASH_METHOD`.

## Knowledge pass (a fresh session, not the one that built the change)

- Checked against Core's `ddd-standards` (references/signed-tokens.md): purpose names follow `<package>.<area>.<what>`
  and the pattern; the answer token tells expired from forged with `getParametersFromJWTIgnoringExpiry()` and compares
  `expiresAt` itself, never acting on an expired token; the OAuth state reads with `getParametersFromJWT()` and a
  purpose (expired and forged give the same refusal, which the connect flow needs no finer); no own HMAC and no
  `APP_SECRET` signing left (remaining `hash_hmac` / `hash_equals`: Slack's webhook signature, a third-party scheme;
  the browser nonce and the drive range fingerprint, no tokens).
- Skills new or updated, their `description` triggers: no description changed. The voice skill already routes
  "open answers 403, 409, 410" and the ring; the tools skill routes connections and OAuth.
- References and READMEs updated in this pass: README.md (`JWT_HASH_KEY` row of the reference host names the derived
  keys and the length rule; new `JWT_HASH_KEY`, `JWT_HASH_METHOD` row in the test-kernel table, which the test
  environment now sets); references/installation.md (`JWT_HASH_KEY` row); CHANGELOG.md (host steps as a list: Core
  floor, the key rule and the configuration error, deleting overrides of the removed methods, host code that read the
  `purpose` claim, in-flight tokens fail once). web/README.md needs no change (the token is opaque to the client).
- Stale knowledge removed: none found (no doc named `{expiresUnix}.{hmac}`, `getAnswerTokenSecret()`, `APP_SECRET` as
  token key or the `purpose` claim of the state).
- Trigger questions (1–2 per feature, a fresh session picks the right skill):
  - "After updating ddd-agents every answer of a ring gives `400 invalid_answer_token`; what is the token now and what
    must the host configure?" -> ddd-module-agents-voice-specialist -> references/routes-ring-tools-and-admin.md ("The
    answer token") and ddd-module-agents-specialist -> references/installation.md (`JWT_HASH_KEY`).
  - "Our OAuth callback for an agent connection says the connect link is invalid or expired right after the update;
    is the state signed with our APP_SECRET?" -> ddd-module-agents-tools-specialist -> references/agent-connections.md
    ("OAuth": a JWT of the purpose `agents.connection-oauth`, key from `JWT_HASH_KEY`) and CHANGELOG.md (in-flight
    connects fail once).
- Findings and fixes: the README and installation tables described `JWT_HASH_KEY` only as the Argus and login key and
  the test-kernel table lacked it (added); the changelog said a subclass "loses the override" without telling the host
  to delete it (made an explicit host step).

## Open points

Not doc fixes, for the maintainer:
- `src/Domain/AI/Services/Connections/AgentConnectionConnectsService.php:46`: `STATE_PURPOSE` is kept deprecated;
  remove it with the next minor.
- web test fixtures still use the former shape `1767259200.signature` as a sample answer token
  (`web/src/voice/_agent-voice-api.spec.ts:72`, `web/src/voice/ring/_agent-voice-caller-label.spec.ts:16`,
  `web/src/voice/ring/_answer-incoming-agent-voice-call.spec.ts:18`); harmless, the token is opaque to the client.
- `vendor/bin/phpunit` passes (9393 tests, 335 skipped, deprecations and notices as before); no integration run for
  this pass.
