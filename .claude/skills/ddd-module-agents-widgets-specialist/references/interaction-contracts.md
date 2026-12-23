# Interaction contracts

**Reader:** host developer

Contents: what comes back from a widget · the click signal and its endpoint · reaction sentences · the contract fixture · widgets the owner composes · what the client reports about rendering · the flags a component receives · a canvas inside a host's frame · times in the chat and the host's look

## What comes back from a widget

| The owner… | Arrives as | Read by |
|---|---|---|
| clicks a pill | the label as the owner's own TEXT row (a host suffix appended on a widget of another agent space) | `OwnerQuestionConversationWidget::readAnswer()` |
| confirms, declines, picks, connects | a SIGNAL row of `FRONTEND_WIDGET_CLICK` (or another client source) with one sentence | the widget's `readAnswer()` / `isDeclined()`, else the generic rule |
| submits a kit form | a `FRONTEND_WIDGET_CLICK` signal, `ComposedView form "<name>" submitted:` plus one line per field | `ComposedViewConversationWidget::readAnswer()` |
| submits a form widget with its own row | a signal of a host source, or an owner text the form composed | `FormSubmitConversationWidget::isFormSubmitRow()` |
| marks something in the composer | a widget block inside the owner's own message | the skill that declares the type (below) |
| types | the owner's TEXT | the generic rule: it answers the newest widgets |

A widget never sends a canned prompt in the owner's name ("help me improve X"). It shows state and performs real
actions — an endpoint call, a signal, a submit, a canvas — and the model proposes next steps in its prose. Pills whose
labels the model wrote are the model proposing.

## The click signal and its endpoint

`AgentConversationWritesTrait::injectSignal()` serves `POST /{aiConversationId}/injectSignal` with
`AIConversationInjectSignalPostRequestDto` (`signalText`, optional `signalSource`, default `FRONTEND_WIDGET_CLICK`):

- the conversation is read under the caller's rights; a closed conversation refuses (`ConversationClosedException`);
- `AgentConversationControllerHooksTrait::assertSignalSourceIsPostedByTheClient()` refuses every source whose
  `isPostedByTheClient()` is false — a client can never post a work order, a supervisor or a loop signal;
- `AIConversationTurnSignalsService::injectSignal()` sanitizes the text, cuts it to
  `AIConversationMessage::MAX_SIGNAL_TEXT_CHARS`, stores the row, then: a source that owes no work is stored for the
  next turn and nothing else happens; a source a running turn picks up (`isPickedUpByRunningTurn()`) waits for that
  turn's next model call; otherwise the conversation is resumed. The endpoint always resumes; only server code passes
  `resumesConversation: false` (the row without a resume, for a caller that drives the next turn itself).

The signal is stored as a SIGNAL row the owner does not see in the chat and the model reads as
`[SIGNAL:<source>] <text>` (signal sources reference). Sending a click as a TEXT row instead would show the owner a
message they did not write.

## Reaction sentences

The sentence a component sends is a stored contract: rows that carry it live forever, and the class reads them.

1. It names the wire name. The generic rule and `ConversationWidgetReaction::namesWidgetType()` look for it.
2. A decline carries the word of `ConversationWidgetReaction::GENERIC_DECLINE_WORD`; a confirm never does.
3. When two widgets of one type can be on screen, the sentence carries the widget's identifying field (a row id, a
   quoted address), so `isReactionToThisWidget()` can tell them apart. Of the package's widgets, a kit form is told
   apart by its `name`. The pills cannot be told apart: every owner text after them reacts to them;
   `ShownConversationWidget::readNewestAnswer()` returns the pick of the NEWEST one,
   `OwnerQuestionConversationWidget::readPickFromFirstOwnerText()` the pick of the first one.
4. Never reword a sentence once rows carry it. Extend it only by appending a field, and keep the reader accepting the
   old form (the old sentence then belongs to the newest widget of its type before the row).
5. Keep the sentence in a class constant the component's contract fixture and every model-facing text quote — never a
   copy.

## The contract fixture

Every answerable widget has a fixture `<kebab-name>-widget-contract.json` next to its frontend component, read by the
backend reader's test and the frontend composer's test alike. The package's own fixtures belong to its web half,
which is not released yet. The shape:

| Key | Holds |
|---|---|
| "wireName" | the `WIDGET_TYPE` |
| `description` | how the owner answers and which class reads it |
| "exampleBlocks" | blocks as stored: one WITH `emittedBy` when the backend writes the widget, one without |
| "exampleReactions" | each: "exampleBlock" (index), `messageType` (`TEXT` or `SIGNAL`), `signalSource` for a signal, `text`, "expectsAnswer", "expectsDecline", and an optional "expectedAnswer" object: the answer's public fields and their values (the host's test compares them) |

**The package ships no test that reads these fixtures.** A host writes one: for each type of
`ConversationWidgetClasses::getAnswerableWidgetTypes()`, require a fixture; for each example reaction, find the block
with `WidgetBlocks::fromMarkdown()` and `WidgetBlocks::findFirstBlockOfTypes()`, restore it with
`WidgetBlock::buildWidget()`, build the reaction as a plain `ConversationWidgetReaction` value object (message type,
signal source, text, a position), and assert the reader against the expectations. Also fail when two example blocks of
one type would compose the same sentence. The template folder of this skill carries a fixture to start from.

```php
namespace App\Tests\Agent\Widgets;

use DDD\Domain\AI\Entities\Conversations\Messages\AIConversationMessage;
use DDD\Domain\AI\Entities\Conversations\Widgets\AnswerableConversationWidget;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetClasses;
use DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidgetReaction;
use DDD\Domain\AI\Entities\Conversations\Widgets\WidgetBlocks;
use PHPUnit\Framework\TestCase;

class WidgetContractFixturesTest extends TestCase
{
    /** The host's folder of `<kebab-name>-widget-contract.json` files. */
    public const string FIXTURE_DIRECTORY = __DIR__ . '/Fixtures';

    public function testEveryAnswerableWidgetReadsItsFixture(): void
    {
        foreach (ConversationWidgetClasses::getAnswerableWidgetTypes() as $widgetType) {
            $fixtureFile = static::FIXTURE_DIRECTORY . '/' . strtolower((string)preg_replace('/(?<!^)[A-Z]/', '-$0', $widgetType)) . '-widget-contract.json';
            self::assertFileExists($fixtureFile, $widgetType . ' has no contract fixture');
            $fixture = json_decode((string)file_get_contents($fixtureFile), true, 32, JSON_THROW_ON_ERROR);
            foreach ($fixture['exampleReactions'] as $exampleReaction) {
                $exampleBlockMarkdown = $fixture['exampleBlocks'][$exampleReaction['exampleBlock']];
                $conversationWidget = WidgetBlocks::fromMarkdown($exampleBlockMarkdown)->findFirstBlockOfTypes($widgetType)?->buildWidget();
                self::assertInstanceOf(AnswerableConversationWidget::class, $conversationWidget);
                $conversationWidgetReaction = new ConversationWidgetReaction();
                $conversationWidgetReaction->messageType = $exampleReaction['messageType'] === AIConversationMessage::MESSAGE_SIGNAL
                    ? AIConversationMessage::MESSAGE_SIGNAL
                    : AIConversationMessage::MESSAGE_TEXT;
                $conversationWidgetReaction->signalSource = $exampleReaction['signalSource'] ?? null;
                $conversationWidgetReaction->text = $exampleReaction['text'];
                $conversationWidgetReaction->indexInConversation = 1;
                $isReaction = $conversationWidget->isReactionToThisWidget($conversationWidgetReaction);
                $conversationWidgetAnswer = $isReaction ? $conversationWidget->readAnswer($conversationWidgetReaction) : null;
                self::assertSame($exampleReaction['expectsAnswer'], $conversationWidgetAnswer !== null, $exampleReaction['text']);
                self::assertSame($exampleReaction['expectsDecline'], $isReaction && $conversationWidget->isDeclined($conversationWidgetReaction));
                foreach ($exampleReaction['expectedAnswer'] ?? [] as $answerFieldName => $expectedValue) {
                    self::assertSame($expectedValue, $conversationWidgetAnswer?->{$answerFieldName});
                }
            }
        }
    }
}
```

The signal source of a click is `AIConversationMessage::SIGNAL_SOURCE_FRONTEND_WIDGET_CLICK`, as the fixture writes it.
The registry throws its build errors under `APP_ENV=test`, so the same test also fails a broken widget class.

## Widgets the owner composes

A block can travel from the owner to the agent: the composer puts it into the owner's own message (a marked element of
a page, an entity the owner asks about). The package's such types are `EntityMentionConversationWidget` (`entityType`
and `entityId` name the entity, `label` identifies nothing) and `AttachedFilesConversationWidget` (the files the owner
attached, by reference; a whole folder carries `isFolder: true`, its chip shows the icon `folder`, never a thumbnail).

A skill that handles such a block declares its type in the frontmatter `preloadOnWidgetTypes`; the declaring skills are
loaded for the turn whose owner row carries the block (the package's `Agent.Files` declares `AttachedFiles`). The preload and its gates are
`ddd-module-agents-skills-and-purposes-specialist`.

## What the client reports about rendering

| Source | When the client sends it | Effect |
|---|---|---|
| `FRONTEND_WIDGET_RENDER_REPORT` | a message's blocks did not all mount (`empty`, or `failed` with a code) | owes no work: stored for the next turn, never resumes |
| `FRONTEND_WIDGET_INVALID` | the client found a block it cannot render | **owes work:** each post resumes an idle conversation — a turn of its own in which the model reads the corrective |
| `FRONTEND_NAVIGATION` | the owner opened or returned from a flow outside the chat | **owes work:** each post resumes an idle conversation — a turn (model calls, cost) for every open and return |

Only the render report owes no work (`AIConversationSignalSource::owesWork()`); neither of the other two is picked up
by a running turn, so `injectSignal()` resumes the conversation for each post. A client that posts a navigation on
every page change pays a turn per change: post only the transitions the agent must answer. The package's enum docblock
says the client sends the render report at most once per message and never for a replayed one; that is the web half's
duty, nothing on the backend enforces it.

The codes the frontend adds to the schema's finding codes are `ComposedViewKitSpec::FRONTEND_RENDER_REPORT_CODES`; the
model is taught them with the kit.

## The flags a component receives

These are the web half's (not released yet); the backend does not see them.

| Flag | True when | Use for |
|---|---|---|
| interactive | a message delivered live, or the newest reply after a reload | enabling controls |
| justDelivered | delivered live right now; never after a reload or on replay | one-shot side effects (open a canvas, create a draft) |
| inOpenChat | the message sits in the chat of a conversation that is not closed, whatever its age (false in a read-only transcript, voice captions, previews, image renders, a closed conversation) | controls whose action the SERVER guards, through `mayUseServerGuardedControls(props)` |
| openedByPage | a page mounted the widget by name, without a message | no creation side effects |
| `useIsReadOnlyTranscript()` | the widget renders inside a read-only transcript (section "Widgets in a read-only transcript") | showing the stored answer, never a control |

A widget that acts on mount without checking justDelivered acts again on every replay.

**Server-guarded controls.** A widget whose action the server checks against a stored state — a stored step
(`OwnerStepConfirmation` and every proposal widget in `StepProposalShell`: owner, OPEN, expiry, content hash,
compare-and-set) or a task waiting for its approval (`ScheduleOrderApproval`: the draft's hash) — shows its controls
from that state, not from the age of the message: `mayUseServerGuardedControls(props)` (`interactive || inOpenChat`)
and then the state it read (a step OPEN and not expired). A step waits `openHours` (24 by default); an owner who wrote
past its card, or reloaded, still finds Run and Discard on it while it waits, and none once it expired, ran, failed,
was discarded or replaced. Widgets whose click only posts a sentence into the chat (answer pills, a release approval)
keep `interactive`; one-shot side effects stay on `justDelivered`.

**A step's state changed without a click on this card.** The owner's typed yes runs a step at the start of a turn, a
click in another tab answers it, a step expires: the cards mounted before still hold the step as they read it. The
message list therefore provides a refresh key (`StepConfirmationRefreshContext`, built by
`buildStepConfirmationRefreshKey()` from the ids of the SIGNAL rows of `STEP_STATE_SIGNAL_SOURCES`: `STEP_CONFIRMATION`,
`STEP_NOT_CONFIRMED_BY_MESSAGE`, `STEP_CONFIRMATIONS_ENDED`), and `useStepConfirmation` reads its step again when the
key changes while the step still waits or runs (never an ended step, never during its own action). A host widget bound
to a stored step reads it through `useStepConfirmation` (or reads the context itself) to follow these signals; a list of
its own that renders step cards provides the context.

## Widgets in a read-only transcript

An admin who only looks at a conversation (the inspection, the transcript of a Slack conversation) sees the
messages through the chat's renderer inside `ConversationTranscriptScope` (`./chat`). The live chat renders the same
way for a reader who may only read the conversation (`AgentChatController`'s `isReadOnlyForReader`, default the
conversation read's `isWritableByReader === false`: a colleague's conversation in a space both can see): the
context is true there, every message has `interactive` and `inOpenChat` false, and the chat sends nothing. Every
widget renders there too, so a widget author keeps this contract:

| Rule | How |
|---|---|
| Know where you are | `useIsReadOnlyTranscript()` (`./chat`, `ConversationTranscriptReadOnlyContext`): true inside the scope, false in every chat. `interactive` is false and `justDelivered` false for every message there |
| No action | show no control that writes, answers, sends a signal or starts a turn; show the stored answer instead (who, when, how) and a quiet "View only" mark. Reading stays: open a picture, sort a table, download a file |
| Read through the given client | the scope's `AgentsConversationClient` is a read-only client (`createReadOnlyConversationClient()`, `ReadOnlyConversationReads`): only the reads the view hands it (a stored step, the activity, the change signal) answer, through the reader's own routes; every write and every read it was not given rejects with `forbidden`, code `READ_ONLY_TRANSCRIPT`. A widget that reads catches that and says it cannot be read here |
| Every widget shows | no `WindowedWidget` window in the scope: an older widget is mounted as the newest |
| Foreign text | a name or label from the server goes through `escapePlainTextForText` before it becomes a replacement |
| Ambiguous labels | a one-word label that means something else elsewhere is asked with a context: the header rows of a mail (`From`, `To`, `Cc`, `Bcc`, `Subject`: `mail-header`), the answers to a calendar invitation (`Accept`, `Maybe`, `Decline`: `calendar-invitation`), the answers to a ring (`Accept`, `Decline`: `incoming-call`) — `translateText(key, undefined, context)` with `translate={false}` on the component |
| No one-shot effects | nothing on mount that creates, opens a canvas or reports to the server |

`OwnerStepConfirmation` is the reference: in the scope it reads its stored step through `getStepConfirmation` of the
reader's route and shows "Run by %name% · %time%" / "Discarded by %name% · %time%" (`answeredByName`, `answeredVia`
of the step, filled only by those reads) and "View only" in place of Run and Discard. The views and their routes:
`ddd-module-agents-specialist` › admin-views.md, "Read-only conversation views and the live view".

## A canvas inside a host's frame

A canvas body names itself for the host's tab or head with `useCanvasLabel(label)` (`/renderer`; `null` while loading):
the chat passes it to the host's `SplitView` as `sideLabel`. A host that draws its own card, tabs and close control
switches the package's canvas chrome off with `AgentsEnvironment.canvasLayout` (`showsCloseButton`,
`showsDividerToggle`, `showsNarrowReopenControl`, `showsResizeHandle`, `chatColumnMinWidthPx`, `boxedInsetPx`, `paneSurface: "none"`;
table in the package's web README, "A host that frames the canvas itself"). Trap: never hide package chrome by CSS on
the hashed `agents_…` class names.

A host replaces the body of a package canvas with `registerCanvasBodies({ imageGallery: MyGalleryBody })` (`/`); the
registration overwrites the entry of `canvasBodies` in place. The package's original stays reachable: the frozen map
`packageCanvasBodies` and `getPackageCanvasBody(canvasId)` (`/renderer`) answer the package's own body whatever was
registered, and the gallery's body is exported by name as `ImageGalleryCanvasBody` (`/renderer`; not `/widgets`, which loads without window), so a host body can
wrap the package's (`<MyFrame><ImageGalleryCanvasBody {...props} /></MyFrame>`) instead of copying it.

## Times in the chat and the host's look

`AgentChat` shows when what was written only with `messageTimes` (`"turns"` | `"everyMessage"`; rules in the package's
web README, "Date and time in the message list"): day separators, a time head after a pause of more than 20 min before
a turn, "finished HH:MM" after a turn longer than 20 min, the exact time per row; the moment is the message's
`createdAt` (from `changeHistory.createdTime`). For every host, with or without it: the steps head and the Short chip
name a turn's length only from 30 s (`MIN_SHOWN_TURN_DURATION_MS`), a voice call's length reads `m:ss min`, and the day
separator's text sits in one wrapper `span` of its own (`daySeparatorLabel`): a host that reads or styles these by text
or DOM shape checks them.

A host restyles the chat through the optional `--agents-*` design roles (web README › Stylesheet and theme, "Design
roles"), never by overriding module class names (they carry a build hash).

A host with a design language of its own sets the design-language roles (web README › Stylesheet and theme,
"Design-language roles"); the package never defines them, so each part below keeps today's value while a role is unset
(`web/src/styles/_design-language-roles.spec.ts` compares every fallback with the value before the role):

| Role | Part | Unset |
|---|---|---|
| `--agents-selected`, `--agents-selected-fg` | the own message of the agent chat (`theme="dark"`), the chosen `QuickReplies` pill, a selected `MultiChoice` tile (ring in the same colour), a widget's selected tab | `--agents-chat-user-bubble-background` / `-text`; the CTA fill / surface text; the 8 % CTA tint with CTA ring and label; surface / `--agents-fg` |
| `--agents-control-fill`, `-fill-hover`, `--agents-control-shadow` | the answer pills and option tiles on the chat (pill hover fill and shadow only below `data-agents-design-language`) | `--agents-bg-surface`; pill no shadow, tile the card shadow |
| `--agents-control-edge` | the pill's border, a widget's default button edge and field border (`transparent` = no line) | `--agents-brd-gl`, pill hover `--agents-fg-cta` |
| `--agents-control-tint`, `-tint-hover` | default and muted buttons, fields and the tab track inside `[data-agents-widget-root]` or `[data-surface-level]` | surface / `--agents-bg-var`; 6 % / 10 % of `--agents-fg`; surface; `--agents-bg-var` |
| `--agents-focus-ring`, `--agents-focus-outline` | the focus of pills, tiles and widget controls (the host sets the outline `none` with a ring; the ring of pills and tiles only below `data-agents-design-language`) | today's outline or ring |
| `--agents-card-radius` | top-level widget frames (`WidgetSurface` elevated, a kit node's own tile, entity mention card, canvas launcher) | 16 px |
| `--agents-control-blur` | the backdrop filter (a whole `backdrop-filter` value) of the level switch's track, only below `data-agents-design-language`; there the track also takes `--agents-control-fill` (after `--agents-view-modes-track`) and `--agents-control-shadow` | `none`; today's track, no shadow |
| `--agents-own-message-radius` | the corner of the own message of the agent chat (`theme="dark"`) | 20 px |
| `--agents-proposal-eyebrow-color` | the line above a widget in which the agent proposes a step ("%agentName% suggests", without `agentDisplayName` "Suggested by the agent"; `AgentProposalEyebrow`, today `ExtendConnectionPermission` in both forms); the host hides the line with `AgentsEnvironment.showsProposalEyebrow: false` | `--agents-fg-light` (the muted text colour) |
| `--agents-chat-message-gap` | the rows of the message list and the lines of a turn's trace; set, the trace's margin drops to 0 | 24 px between rows; 8 px between trace lines (compact 6), trace margin 6 px (compact 4) |
| `--agents-plan-running-row-fill`, `-edge` | the running step row of the work plan: fill and 1 px inset line (`transparent` = no line); the marks keep `--agents-plan-running` | 10 % CTA tint, 35 % CTA line |
| `--agents-plan-running-row-fg`, `-radius` | the running step row's text colour and corner, only below `data-agents-design-language` | inherited colour, 12 px |
| `--agents-own-message-fill`, `--agents-own-message-shadow` | the own message on a phone (`phoneLayout`): its glass fill and shadow (blur `--agents-control-blur`) | the bubble colour above; no shadow |
| `--agents-sheet-surface`, `--agents-sheet-shadow`, `--agents-sheet-veil` | the phone layout's bottom sheet (`AgentSheet`) and its veil | the surface; a soft shadow; a 32 % dark veil |
| `--agents-viewer-veil` | the file viewer's veil (`FileViewer`) and the gap around its focus rings | 90 % of `--agents-neutral-950` (the darkest neutral, `#081018` in light and dark, so a host's own `--agents-neutral-900` never lightens it) |
| `--agents-accent-on-dark` | the focus ring of the file viewer's controls on the veil | `--agents-fg-on-dark` |
| `--agents-file-viewer-layer` | the file viewer's `z-index`, above the host's own windows | 1100 (the phone sheets are 1000) |
| `--agents-composer-tiles-padding`, `--agents-composer-tiles-gap` | the room of the composer's file tiles (`AttachedFilesComposerTiles`, the list `[data-slot="attached-files-composer-tiles"]`): its padding and the gap between tiles | 8 px 8 px 0; 10 px |
| `--agents-space-chip-fill`, `-fill-hover` | the space chip in the composer's bottom row (`AgentSpaceChip`): its fill and the button's hover fill | `--agents-bg-var`; `--agents-bg-hover-primary` |
| `--agents-gallery-tile-edge` | the 1 px edge of an `ImageGallery` tile (`[data-slot="image-gallery-tile"]`, `IMAGE_GALLERY_TILE_SLOT`); `transparent` drops the line, the tile keeps its size; the selected tile keeps its CTA edge and ring | `--agents-brd-gl` |

The setup progress stepper is the host's node (`progressStepperSlot`); the package draws none and has no role for it.

Declarations a part had no value for before (pill shadow, hover fill, focus rings, the running plan row's text colour
and corner, the level switch's shadow and backdrop filter) sit below an ancestor with
`data-agents-design-language` (opt-in, e.g. on `body`) at the specificity of the rules they follow: without it a host's
own `button` or surface shadow keeps showing. The frame shadow stays `--agents-card-shadow`. A role that names a host variable resolves where it is set: re-point the
role on the same element where the host re-points its own variable.

Every widget of a reply sits in the widget host's wrapper `[data-agents-widget-root]`. The list rules of the reply's
Markdown (`.agents-markdown` ul/ol/li: markers, indent, margins) skip that subtree (`:not(:where([data-agents-widget-root] *))`,
same specificity as before) and apply again to Markdown a widget renders itself (`:where([data-agents-widget-root]) .agents-markdown`):
a widget's `ul`/`ol` (agenda, connection status, contact lists) keeps its own `list-style: none` from its single class.
Before 0.26.1 the Markdown rules outranked it and the agenda showed numbers. A host's own widget relies on the same
wrapper; a host that renders widgets outside `ConversationMarkdown` but inside `.agents-markdown` adds the attribute.

A host's own `Icon` (`AgentsEnvironment.components.Icon`) receives every name of `AGENTS_ICON_NAMES` (`AgentsIconName`,
`/provider`); the package default draws each. A release that adds a name is breaking for a host whose replacement maps
every name exhaustively (`Record<AgentsIconName, …>`): it no longer compiles until it maps the new name (0.23.0:
`folder`, the chip of an attached folder; 0.37.0: `chevronLeft`, `zoomIn`, `zoomOut` of the file viewer — `chevronLeft`
must draw a left-pointing chevron, not a host caret of another direction). A replacement with a fallback for unknown names (or one that wraps
`DEFAULT_AGENTS_COMPONENTS.Icon`) needs nothing.

## Files pasted into the chat input

A paste of files into the composer (Cmd/Ctrl+V of a screenshot, copied pictures, files copied in the file manager,
several at once) reaches the host only through `onInputFilesPasted` (`AgentChat` / `AgentChatController` /
`ConversationView`; `ConversationMessageInput` takes it as `onFilesPasted`). The host gets a `PastedFiles` (`./chat`):
`files` to attach as it attaches dropped or picked ones, and `unreadableNames` for a pasted folder (a browser hands over
its name only, never its content) for the host to explain. Every pasted file without a type is probed by reading its
first byte (`file.slice(0, 1).arrayBuffer()`): a read that fails marks a folder; the size is no sign (APFS folders
report any size). No text goes into the input then. A copy out of an office
program or a web page (text together with a picture of it) stays text. Without the prop a paste takes its plain text
only, as before. System files (`.DS_Store`, `Thumbs.db`, `desktop.ini`, `.localized`, `._*`) are left out.

The reader (`pasted-files.ts`) is the chat entry's own copy of the paste rules of `@mgamadeus/ddd-admin-ui/files`
(`isPasteOfFiles`, `FILE_INTAKE_IGNORED_NAMES`, the folder probe): the chat loads no optional peer. A change of those rules lands in both
packages. It reads `clipboardData.files` only (no folders, no file limit): a host that wants dropped folders or a limit
uses the admin UI's `readTransferredFiles`.
