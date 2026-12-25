# Widget classes and wire names

**Reader:** host developer and package maintainer

Contents: what a widget is · the wire name · the class · the constants · the registry · where a host puts its class · overriding a package widget · the package's own widgets · how the model finds a widget · the frontend half

## What a widget is

A widget is a block in a message text that the chat renders as a component instead of prose: a list, a set of answer
pills, a form, a composed dashboard. The block is JSON inside a fence (see the block syntax reference); its `type` is
the **wire name**, every other field is the widget's payload. The backend never renders a widget. It describes each
type by one class, writes blocks, and reads blocks and the owner's reactions back.

Two data patterns exist and the class does not care which one a type uses:

- **data-complete**: the block carries everything the component shows (the package's `WebSearchResults` and
  `ConversationSearchResults`). Use it for data with no stable way to read it again.
- **self-hydrating**: the block carries ids only, the component reads the data itself through a client endpoint. The
  id it reads by is usually the agent space's key (`$widgetSelfHydrationKey`, below). Preferred whenever such an
  endpoint exists: nothing is copied, nothing goes stale.

The tool behind a data-complete widget returns its response DTO WITHOUT `LlmMarkdownRenderable`: the executor then
hands the model the structured result (`MCPToolExecutorService`), and the model copies fields instead of rebuilding
JSON from prose. It caps its list to what the widget shows (the package's classes document their caps: at most 30
sources, at most 20 conversation groups). Titles and labels the model writes into a block are in the owner's language;
the instruction that teaches the widget stays English. The tool side of such a result is `ddd-module-agents-tools-specialist`.

## The wire name

- `ConversationWidget::WIDGET_TYPE` is the wire name and the frontend registry name of the same component. It is
  **append-only**: stored rows are never rewritten, so a renamed or removed name breaks every conversation that
  carries it.
- A wire name never ends in `Directive` (`ConversationWidgetClasses::LEGACY_WIDGET_TYPE_SUFFIX`). That suffix marks the
  long form older stored rows carry; `ConversationWidgetClasses::getWidgetClassForWidgetType()` strips it once and
  resolves the short name. A doubled suffix does not resolve.
- An unknown name resolves to nothing. The frontend then renders nothing for the block; the backend reads it as a
  block without a class (`WidgetBlock::buildWidget()` returns null).

## The class

One concrete subclass of `DDD\Domain\AI\Entities\Conversations\Widgets\ConversationWidget` per wire name, named `<WIDGET_TYPE>ConversationWidget`, in the domain
of the data it shows. It is a value object that reads nothing: whoever builds it resolves translations and facts and
passes them in.

| Part | Rule |
|---|---|
| Constructor | none with parameters; the registry and `ConversationWidget::fromWidgetBlock()` build it with `new static()` |
| Payload fields | typed public properties; a field the frontend reads is a property of the class |
| `getWidgetFields()` | protected; returns the fields in block order, without `type` and without the space key; `ConversationWidget::withoutNullWidgetFields()` drops optional fields left null |
| `$widgetSelfHydrationKey` | declared on the base; written into the block under the field name the host chose (`WidgetBlockFieldNames::getWidgetSelfHydrationKeyFieldName()`, default `agentSpaceId`) |
| Restore | `ConversationWidget::fromWidgetBlock()` sets every public property the block carries; a value of the wrong type is skipped, never thrown; a numeric string fills an `int` |

`fromWidgetBlock()` is overridable where the fields need more (the package's `ComposedViewConversationWidget` reads
and checks its tree there; `EntityMentionConversationWidget` validates its id).

## The constants

| Constant | Default | Meaning |
|---|---|---|
| `AWAITS_OWNER_INPUT` | false | the widget waits for the owner (a form, a picker, a confirm, pills); a turn that shows it hands the turn to the owner and is exempt from the prose stall shapes, never from the empty one (block syntax reference) |
| `AWAITS_OWNER_INPUT_DEPENDS_ON_CONTENT` | false | the instance decides through `awaitsOwnerInput()` (a `ComposedView` awaits only when its tree holds a `Form`) |
| `OWNER_CONTROL` | empty | what the owner can do on it, in a few words ("answer pills", "none (read-only)"); read by `ConversationWidgetClasses::getOwnerControlOfWidgetType()` |
| `SUMMARY`, `WHEN_TO_USE` | empty | one line each; a class with a `SUMMARY` is an entry of the widget catalog the model searches |
| `IS_WRITABLE_WITHOUT_A_SKILL` | false | the model writes it from what it has, no skill first; the generated kit section teaches its fields, and a closed block of it alone is a delivered answer |
| `EXAMPLE_INTRO_LINE`, `EXAMPLE_FIELDS` | empty | the example answer `ConversationWidget::buildExampleAnswer()` renders for such a widget |
| `DIRECT_WIDGET_WHEN`, `DIRECT_WIDGET_SIGNAL` | empty | the line by which the turn-start decision may pick this widget as the turn's direct answer, and the signal sentence of that choice |
| `READS_WIDGET_SELF_HYDRATION_KEY` | false | the field line the model is taught names the space key as a field |
| `PROPOSES_IDENTITY_OR_CLASS` | false | the owner's next words may reject what the widget proposes |
| `EMBEDDABLE`, `EMBEDDED_SIZE_CLASS` | false, `regular` | the widget may sit in a `ComposedView` slot as a `Widget` node, in a slot of at least that size class |
| `IS_WRITTEN_BY_TOOLS_ONLY` | false | only a tool or the platform writes it, from stored rows (an approval with a button): a block of this type in the MODEL's own text is removed before the row is stored (`ToolOnlyWidgetBlockRemoval`, the replacement `AIConversationMessagesService::prepareRowTextOfRunBeforePersist()` passes to `WidgetBlocks::buildMarkdownWithBlocksReplaced()` — AFTER the `ComposedView` lift, so a `Widget` node of such a type inside a view is removed too), so the model can never show a button over content it wrote itself |
| `EMAIL_RENDERABLE` | false | the host's report mail captures it as an image (`ConversationWidgetClasses::getEmailRenderableWidgetTypes()` is the one list) |

Two behaviours are static methods a class overrides only when it needs to:
`ConversationWidget::readOwnerAnswerOnTheNewestWidgetOfThisType()` (the answer a plan gate reads) and
`ConversationWidget::applyOwnerEditAtTurnOpen()` (apply the owner's submitted edit before the first model call of a
turn; see the reference on writing and reading). Which widget ends a purpose is the purpose's answer
(`AIConversationPurpose::getWidgetTypesThatEndThisPurpose()`), never a widget constant
(`ddd-module-agents-skills-and-purposes-specialist`).

## The registry

`ConversationWidgetClasses` maps wire name to class, built once per process by globbing every
`*ConversationWidget.php` below the package's own widget folder and below `Domain/<Domain>/Entities/AI/Conversations/Widgets/`
of every source root (the host's `src/` and every installed module), any depth. Abstract classes and the interfaces in
those folders are skipped. Questions the loop asks it:

| Method | Answer |
|---|---|
| `getWidgetClassForWidgetType()` | the class, after the legacy rule; null for an unknown type |
| `getWidgetTypes()` | every registered type, sorted |
| `isWidgetTypeAwaitingOwnerInput()` | the class's `AWAITS_OWNER_INPUT` |
| `getAnswerableWidgetTypes()` | the types whose class implements `AnswerableConversationWidget` |
| `findFormWidgetTypeSubmittedByRow()` | the form type a row submits (`FormSubmitConversationWidget`) |
| `getDirectWidgetWhenLinesByWidgetType()` | the answer set of the direct-widget question |

**Build errors fail soft in production**: two unrelated classes with one wire name, a short name that is not
`<WIDGET_TYPE>ConversationWidget`, a wire name ending in `Directive`, a class that does not load. The class is logged
as an error and skipped. A class in those files that is no widget (an interface, a helper) is skipped silently. Under `APP_ENV=test`, or with `ConversationWidgetClasses::$throwErrors`, each one throws a
`LogicException` — run a test that builds the registry so a broken class fails the build.

## Where a host puts its class

`src/Domain/<YourDomain>/Entities/AI/Conversations/Widgets/<Name>ConversationWidget.php` below the application root,
namespace `App\Domain\<YourDomain>\Entities\AI\Conversations\Widgets`. A class anywhere else — another folder, or
another root namespace — is not found: blocks of its type parse, `WidgetBlock::buildWidget()` returns null and no reader
of its answer ever runs. A host under another root namespace: `ddd-module-agents-specialist` (override points).

## Overriding a package widget

The registry, not the container, resolves widget classes, so a same-path subclass under the host's
`Domain/AI/Entities/Conversations/Widgets/` is **not** found. Put the subclass into a domain widget folder (for example
the folder Domain/AI/Entities/AI/Conversations/Widgets of the host) with the same short name, extending the package class: of two classes
with one wire name, the one that extends the other wins (`ComposedViewFolderClassFinder::resolveOverridingClassName()`).

The web twin: an app's entry for `registerConversationWidgets()` with `replacesPackageWidget: true` takes the place of
the package's entry of its name (without the flag a name the package registers throws; an app's own name registered
twice always throws). An app that used a wire name before the package shipped a widget of that name keeps its own
fields, answer rules and component this way. In PHP its class either extends the package class (empty `SUMMARY` and
`WHEN_TO_USE` keep it out of the catalog) or, when it must not inherit the package's behaviour (the package class is
`AnswerableConversationWidget` and the app's is not), declares `REPLACES_PACKAGE_WIDGET = true` without extending it:
the registry keeps the app's class and drops the package's, in either order of discovery
(`ConversationWidgetClasses::resolvePackageWidgetReplacingClassName()`; a package widget is a class in the namespace
of `ConversationWidget`). Two application classes of one wire name stay a build error, flag or not. Its web entry sets
`replacesPackageWidget`. The `ComposedView` schema keeps the module's half as the package ships it (built from the
replaced package class, `ConversationWidgetClasses::getReplacedPackageWidgetClassesByWidgetType()`); the application's
part names the type in `replacedPackageWidgets` and carries the app's own embeddable entry, and the frontend drops the
package's embeddable entry of that type when it adds the part.

## The package's own widgets

| Wire name | Class | Kind |
|---|---|---|
| `QuickReplies` | `QuickRepliesConversationWidget` | single-choice answer pills of `askOwner`; answerable |
| `MultiChoice` | `MultiChoiceConversationWidget` | multi-choice widget of `askOwner`; answerable |
| `ComposedView` | `ComposedViewConversationWidget` | the composable kit; answerable through its `Form` nodes |
| `CustomVisualization` | `CustomVisualizationConversationWidget` | the model's own sandboxed HTML, CSS and script; last resort |
| `WebSearchResults` | `WebSearchResultsConversationWidget` | the pages a web answer used; data-complete |
| `ConversationSearchResults` | `ConversationSearchResultsConversationWidget` | grouped cross-conversation recall hits; data-complete — `groups` in the block, or `groupsFromToolCallId` and the platform fills them from the stored search result |
| `FileSearchResults` | `FileSearchResultsConversationWidget` | the hits of a `findFiles` call, bound by `hitsFromToolCallId`, loaded with the viewer's rights; the model copies the ready block of the answer ([file search results](file-search-results.md)) |
| `EntityMention` | `EntityMentionConversationWidget` | written by the owner's composer, never by the agent |
| `ToolTrace` | `ToolTraceConversationWidget` | one tool step the chat shows |
| `SuggestedActions` | `SuggestedActionsConversationWidget` | suggested next owner messages; read as a leaf attribute, a fence of it renders nothing |
| `ImageGallery` | `ImageGalleryConversationWidget` | pictures of any file source by reference (`images/901`, `drive/812`, at most 12, letters A–L), inline or on the canvas, selection none / one / many; written by the tool `showImages` (`agent.files`) with `layout: "large"` (`ImageGalleryConversationWidget::$layout`, `ImageGalleryConversationWidget::LAYOUT_LARGE`: the first `LARGE_VISIBLE_FILES` (4) large, a "more" tile that shows the rest, kept inline; a renderer without the field shows tiles); not writable without a skill (the model reaches it through `showImages`, whose read checks it must pass); answerable (`readAnswer()` → `ImageGalleryPick`, a letter counts only under the reference the gallery shows); pick sentences pinned by `image-gallery-widget-contract.json`; the web reads pictures only through the host's `FilePreviewSource` (`readPictureUrl(reference, variant, signal, context)`, `context.agentSpaceKey` = the conversation's agent space) |
| `AttachedFiles` | `AttachedFilesConversationWidget` | the files the owner attached to a message, by reference (a whole folder: `isFolder: true`, `AttachedFile.isFolder`); written by the owner's composer (`buildAttachedFilesComposerWidget()`, the host uploads), never by the agent; at most `AI.fileSources` `attachedFiles.maxFiles` files (default 12, a message with more is refused); loads the skill `Agent.Files` for that turn (`preloadOnWidgetTypes`) |
| `ScheduleOrderApproval` | `ScheduleOrderApprovalConversationWidget` | the approval of a scheduled task's order (`scheduleId`, `draftHash`); written by the task tools only (`IS_WRITTEN_BY_TOOLS_ONLY`); the screen reads `GET …/schedules/{scheduleId}/draft` and approves with the hash it was given (approve, change, discard) — `ddd-module-agents-autonomy-specialist` › mandates |
| `OwnerStepConfirmation` | `OwnerStepConfirmationConversationWidget` | the owner's click on ONE stored step (`stepConfirmationId`, `contentHash`) — or on the list of a bundle it heads: the read's `bundleSteps` (more than one) are drawn as a list with a count header ("%count% steps, run together with one click", each step's two lines and, once run, its own status), "Run all" sends the read's `bundleHash`, a 409 re-reads the list with the notice "The list changed meanwhile. Review it again before you run it." (a joined step writes no widget of its own; `ddd-module-agents-decisions-and-guards-specialist` › owner-consent, "Bundles"); written by a tool's consent step only (`IS_WRITTEN_BY_TOOLS_ONLY`); the screen reads `GET …/{aiConversationId}/stepConfirmations/{id}` and runs or discards it — `ddd-module-agents-decisions-and-guards-specialist` › owner-consent; a step stored with a typed `preview` (`AgentStepPreview`) is drawn by the body of its kind (`registerStepPreviewBody()`) under the head its kind names (`registerStepPreviewHeader()`, else the two lines); the Run button takes the verb the kind names (`registerStepPreviewRunAction()`; a removal in the danger tone); the package draws `DRIVE_ITEM_CHANGE` (`DriveItemChangePreviewBody`: the drive item, old and new name, the folder from → to, a text or comment excerpt, sheet cells, the names of a copy, the provider link once run) and `CHAT_POST` (`ChatPostPreviewBody`: "Post into %channel%" or "Reply in a thread of %channel%" as the head, which sets `includesConsequence` so the consequence line is left out; the whole text as plain text, a note when the server cut it (`isTextCut`), the file names; the button "Post") |
| (proposal base) | `StepProposalConversationWidget` (abstract) | ONE outward step shown as a typed proposal (an event, a contact change), bound to the stored step (`stepConfirmationId`, `contentHash`) or to the approval request (`approvalRequestId`); the tool hands it to the consent request (`OwnerConsentRequest::withStepProposalWidget()`, `AgentConnectionOperation::$stepProposalWidget`), the step-confirmation service writes it instead of `OwnerStepConfirmation`; fields `changeKind`, `readAt` + the subclass's `getProposalFields()`; web frame `StepProposalShell` (Run/Discard through the same port; a `header` slot puts the subclass's head beside the state chip, the body under it at full width); with `OwnerStepConfirmation` it implements `OwnerStepBoundConversationWidget` (`findOwnerStepConfirmationId()`, `findOwnerStepContentHash()`: the step its buttons act on, null without buttons — an approval binding, `MailDraftPreview` other than DRAFT), which the evaluation's click and the simulated owner's transcript read; a host's own step widget implements it to be clickable there (and keeps `IS_WRITTEN_BY_TOOLS_ONLY = true`, as both package classes do, so a block the model writes never names a step) |
| (snapshot base) | `ConnectionSnapshotConversationWidget` (abstract) | what a connection tool READ, data-complete, written by the tool (`IS_WRITTEN_BY_TOOLS_ONLY`): `connectionId`, `connection`, `connectionAddress`, `provider`, `title` (the headline in the owner's words a tool call named, `withTitle()`, at most `MAX_TITLE_CHARACTERS` 120), `readAt` (the "as of" line, web `SnapshotAsOf`) + the subclass's `getSnapshotFields()`; the web reads the connection live once (`useSnapshotConnection`) and under a stored list whose connection expired or lost its grant shows `SnapshotReconnectNotice` ("Connect again") over the dimmed `SnapshotBody` |
| `ConnectionPicker` | `ConnectionPickerConversationWidget` | "which account?": several connections fit a step and none is the default; written by `AgentConnectionsBaseMCPPackage::resolveConnection()` only; answerable (`readAnswer()` → `ConnectionPick`); remember applied at turn open (`applyOwnerEditAtTurnOpen()`); sentences pinned by `connection-picker-widget-contract.json` |
| `ConnectionPermissionRefusal` | `ConnectionPermissionRefusalConversationWidget` | why a connection step was refused in this place (since 0.47.0): the three limits with the one that stops and the ways out, from `AgentConnectionPermissionProfilesService::explain()`; written by the connection gate only (`AgentConnectionOperationsService::buildPermissionRefusalWidget()`); `KIND_REFUSAL`, or `KIND_OWNER_REQUEST_OFFER` (the owner's own refused step: "once through my own account", shown to the owner only); each way out opens the profile's explainer or starts its step |
| `ConnectionReleaseApproval` | `ConnectionReleaseApprovalConversationWidget` | the owner's decision on a release the agent proposed (`proposeConnectionPermission`, since 0.47.0): the connection, the capability, the place and the level asked for; written by tools only; answerable (`readAnswer()` → `ConnectionReleaseDecision`: approved as shown, or declined) |
| `ConnectionStepOutcome` | `ConnectionStepOutcomeConversationWidget` | the one outcome line of a step done on the owner's explicit request (since 0.47.0): the others in the conversation see only this line, never the content; written by the connection gate only |
| `ConnectionStatus` | `ConnectionStatusConversationWidget` | the LIVE state of connections (`connectionIds`, `reason` one of `REASONS`: EXPIRED, GRANT_REVOKED, PAUSED, ERROR, REVOKED, `capability`); written by the connection gate (expired, grant revoked at the provider, paused, failing, disconnected) and by `showConnections` (overview); the screen reads `GET …/{aiConversationId}/connections` (`AgentConversationConnectionsTrait`); reconnect sentence pinned by `connection-status-widget-contract.json`; the web shows a blocked connection as its own head (mark, name over address, status chip), one line why, and the buttons its status allows (PAUSED, ERROR: Settings only; GRANT_REVOKED, REVOKED: Reconnect only), the overview as rows with one Settings in its head and a footnote for a connection lowered in this conversation (`lowerLevelNote`) |
| `CalendarAgenda` | `CalendarAgendaConversationWidget` | the events of a range across the calendars of one connection (a `ConnectionSnapshotConversationWidget`): `fromTime`, `toTime`, `timeZone`, `calendars` (`calendarId`, `name`, `color`; at most `MAX_CALENDARS` 20), `events` (`eventId`, `calendarId`, `title`, `startsAt`, `endsAt`, `isAllDay`, `location`, `attendeeCount`, `selfResponseStatus`, `conferenceLink`, `webLink`, `status`; at most `MAX_EVENTS` 100; times by `formatEventTime()`: a date for an all-day event), `hasMore`; `forRange()`, `addCalendar()`, `addEvent()`; the tools' `title` argument is the headline ("This week"); the web filters by calendar chip and draws the days without events of a range of at most 14 days; written by `listAgenda` and `listCalendarEvents` (attended, once per owner message and `connectionId` + `fromTime` + `toTime`); `omittedCalendars` (`{name, reason}`: `OMITTED_NOT_RELEASED`, `OMITTED_NO_EVENT_ACCESS`; `addOmittedCalendar()`; only an agenda of every calendar); the web marks an event that starts before an earlier one ended as an overlap (from the times, no field); more than 12 events open the package canvas `calendarAgenda` (week columns, `CalendarAgendaCanvasBody`) through `CanvasWidgetSwitch` |
| `CalendarFreeSlots` | `CalendarFreeSlotsConversationWidget` | free slots of one length to pick (a `ConnectionSnapshotConversationWidget`, answerable, `AWAITS_OWNER_INPUT`): `fromTime`, `toTime`, `durationMinutes`, `timeZone`, `dayStartTime`, `dayEndTime`, `calendarsConsidered`, `otherCalendars` (colleagues'), `unreadableCalendars` (free/busy not answered), `busyPeriods` (`startsAt`, `endsAt`, `isOwn`; merged per side, at most 60), `slots` (at most 12; the earliest `isRecommended`, outlined as the suggestion); `forQuery()`, `addSlots()`, `addBusyPeriods()` (per side), `addCalendarConsidered()`, `addUnreadableCalendar()`; the web draws a day timeline; written by `findFreeSlots` (attended, once per owner message and `connectionId` + range + `durationMinutes`); `readAnswer()` → `CalendarSlotPick` (`startsAt`, `endsAt`) from `PICKED_SENTENCE`, pinned by `calendar-free-slots-widget-contract.json`; a pick approves nothing, the agent then proposes the event |
| `CalendarInvitations` | `CalendarInvitationsConversationWidget` | the account's open invitations to answer (a `ConnectionSnapshotConversationWidget`, answerable, `AWAITS_OWNER_INPUT`): `fromTime`, `toTime`, `timeZone`, `invitations` (`eventId`, `calendarId`, `title`, `startsAt`, `endsAt`, `isAllDay`, `location`, `organizer`, `organizerName`, `isRecurring`, `occurrenceCount` of a series, `attendeeCount`, `webLink`; at most `MAX_INVITATIONS` 25; title, place and organizer name one line, cut to `MAX_TEXT_CHARACTERS`, unsafe characters escaped by `escapeForeignText()` through `UnsafeNameCharacters`), `hasMore`; `forRange()`, `addInvitation()`, `formatInvitationTime()`; written by `listCalendarInvitations` (attended, once per owner message and `connectionId` + range); `readAnswer()` → `CalendarInvitationAnswerPick` (`eventId`, `calendarId`, `responseStatus`, `isRecurring`) from `ANSWERED_SENTENCE` (`buildAnswerSentence()`), pinned by `calendar-invitations-widget-contract.json`; a click answers nothing, the agent calls `answerCalendarInvitation` whose step the owner confirms; a host replaces it like any package widget (`REPLACES_PACKAGE_WIDGET` or a subclass; web `replacesPackageWidget`) |
| `CalendarEventProposal` | `CalendarEventProposalConversationWidget` | an event write as it will run (a `StepProposalConversationWidget`), `changeKind` CREATE / UPDATE / DELETE: `connection`, `provider`, `calendarId`, `calendarName`, `eventId`, `title`, `startsAt`, `endsAt`, `isAllDay`, `timeZone`, `location`, `description` (at most 1000), `attendees` (`address`, `name`, `isNew`, `isExternal`; never the connected account itself), `notifyAttendees`, `conflicts` (`title`, `startsAt`, `endsAt`; no title = busy in a calendar not the account's own; at most `MAX_CONFLICTS` 5), `before` (UPDATE, DELETE), `changedFields` (UPDATE); `forEvent()`, `applyConnection()` (marks `isExternal` through `markExternalAttendees()`: another domain than the account's, every address for one of `PERSONAL_MAIL_DOMAINS`), `withCalendarName()`, `addConflict()`; handed to the gate by `createCalendarEvent`, `updateCalendarEvent` and `cancelCalendarEvent` through `AgentConnectionOperation::$stepProposalWidget`; DELETE runs as destructive |
| `ContactsList` | `ContactsListConversationWidget` | the people a contacts search or a label holds (a `ConnectionSnapshotConversationWidget`): `query` or `groupId`/`groupName`, `contacts` (`contactId`, `name`, `primaryEmail` / `primaryEmailType`, `primaryPhone` / `primaryPhoneType`, `organization`, `source`, `connection` per row in a search over every connection, `details` for the inline expand (`buildRowDetails()`, no read of its own), `sameEmailAs` over the listed rows only (`findSameEmailNames()`); at most `MAX_CONTACTS` 25), `hasMore`; written by `findContacts` and `listContactGroupMembers` (attended, once per owner message and connection + search or label: `buildMatchingFields()`) |
| `ContactCard` | `ContactCardConversationWidget` | one person as `getContact` read it (a `ConnectionSnapshotConversationWidget`): `contact` from `buildContactFields()` — name, e-mails, numbers and addresses each with its type by index (`buildTypedListFields()`), organization, job title, addresses, birthday, websites (text, never links), notes (cut at 1000), label names (`findGroupNames()`, without the two system labels every own contact carries), `source`, `webLink` (https only in the web), `hasPhoto` (never shown); `forContact()` |
| `ContactChangeProposal` | `ContactChangeProposalConversationWidget` | a contact write as it will run (a `StepProposalConversationWidget`), `changeKind` CREATE / UPDATE / DELETE / MERGE / LINK / UNLINK: the account (`applyConnection()`), the agent's `reason` (`withReason()`, the write tools' optional `reason`), `contact` (CREATE, DELETE), `changes` before/after per field with the types of a typed list (UPDATE, `forUpdate()`), `donor` / `survivor` with `gains` and `losses` (MERGE, `forMerge()`), `group` with `addContacts` / `removeContacts` / `unnamedMemberCount` (LINK, UNLINK, `forGroupMembers()`, `addMember()`); handed to the gate by the contacts tools through `AgentConnectionOperation::$stepProposalWidget`; DELETE and MERGE run as destructive |
| `MailDraftPreview` | `MailDraftPreviewConversationWidget` | the exact mail of a send step (a `StepProposalConversationWidget`, `CHANGE_KIND_SEND`): the connection's chip (`connectionName`, `connectionAddress`, `provider`; `from` for old blocks), `inReplyToSubject`, to / cc / bcc, subject, body as markdown; `forOperation()` is the one factory (DRAFT, SENT with `sentAt`, SAVED with `draftWebLink` after `draftMail`); bound to the stored step it is the step's proposal (Run "Send", Discard; the stored state dims a discarded, expired or failed step), bound to an approval request "Awaiting approval", unbound DRAFT one send button that posts its label; only a DRAFT row is a consent's evidence; written by the mail tool and the gate only (`IS_WRITTEN_BY_TOOLS_ONLY`); since 0.43.0 also `fromAddress` (the send-as address), `attachments` (`MailDraftPreviewConversationWidget::$attachments`: name, type, size, origin), `signatureText` and `quotedText` (the forwarded mail), empty fields left out (`isFilledField()`) |
| `MailMessages` | `MailMessagesConversationWidget` | the mails one search found (a `ConnectionSnapshotConversationWidget`): `query`, `messages` (at most `MAXIMUM_MESSAGES` 20; per mail sender, `fromName`, `to` at most 5, subject, snippet cut to 300, `sentAt`, `isUnread`, `hasAttachments`, `senderAuthenticated`, `webLink`), `hasMore`; built by `forSearch()` (`withTitle()` from searchMail's `title`), written by `searchMail` once per call and connection, never unattended; answerable, optional (`readAnswer()` → `MailMessagesPick`: the picked `threadId` and the list's connection; `PICKED_SENTENCE` pinned by `mail-messages-widget-contract.json`); foreign text, plain text in the web |
| `MailThread` | `MailThreadConversationWidget` | one thread (a `ConnectionSnapshotConversationWidget`): `threadId`, `subject`, `messages` oldest first (at most `MAXIMUM_MESSAGES` 15, the newest kept; body cut to 4 000 with `isTruncated`, attachments by name, type and size, at most 20), `omittedMessageCount`, `webLink`; built by `forThread()`, written by `readMailThread` once per call and thread, never unattended; the web opens the newest and folds the rest; a long thread (more than 3 mails or a body over 1 500 characters) opens the package canvas `mailThread` (`MailThreadCanvasBody`); since 0.43.0 an attachment row carries `fileReference`, `isInline` (a picture of the text) and `isMessage` (a forwarded mail) |
| `MailSignatureProposal` | `MailSignatureProposalConversationWidget` | the signature found in the owner's sent mails (a `ConnectionSnapshotConversationWidget`): `address`, `mailsRead`, `variants` (the proposed one first, at most `MAXIMUM_VARIANTS` 5; lines, `isProposed`, mails carrying it, first and last use, differences), `notFound`, `providerSignatureText`, `currentSignatureText`; `forDerivation()` from `AgentConnectionMailSignatureVariants`; written by `deriveMailSignature` only (`IS_WRITTEN_BY_TOOLS_ONLY`); nothing stored. Since 0.43.0 |
| `MailSignatureDesign` | `MailSignatureDesignConversationWidget` | the layouts `proposeMailSignatureDesign` built (a `ConnectionSnapshotConversationWidget`): `address`, `designs` (label A, B, C …, layout, html, text, accent colour and its contrast on light and dark, `readsWithoutPictures`, notes); `forDesigns()` from `AgentConnectionMailSignatureDesigns`; the web shows each light and dark in a sandboxed frame and as text; nothing stored. Since 0.43.0 |
| `MailSignatureChange` | `MailSignatureChangeConversationWidget` | a signature change as it will run (a `StepProposalConversationWidget`), `changeKind` SET / REVERT (`CHANGE_KINDS`): the connection, `address`, `source` (GMAIL, MANAGED), `beforeText`, `afterText` (at most `MAXIMUM_TEXT_CHARACTERS`), `afterHtml` (at most `MAXIMUM_HTML_CHARACTERS`, sanitised or the package's own layout), `layout`, `logoFileReference`; `forChange()` from `AgentConnectionMailSignatureChange`, `buildReadableText()`; handed to the gate by `setMailSignature` through `AgentConnectionOperation::$stepProposalWidget`. Since 0.43.0 |

`QuickReplies` and `MultiChoice` share the abstract `OwnerQuestionConversationWidget` and carry no wire name of their
own there.

**Web pieces of the proposal and connection widgets** (exported from `./widgets` unless named otherwise):
`StepProposalShell` with `parseStepProposalBinding()` → `StepProposalBinding` and `readBlockFields()` (the frame of a
proposal widget); `registerStepPreviewBody()` / `findStepPreviewBody()` (a body per `AgentStepPreview` kind, contract
`ConversationStepPreview`, wire `WireStepPreview`, `mapWireStepPreview()` in `./client`); `registerStepPreviewHeader()` / `findStepPreviewHeader()` (the step's head per kind, `StepPreviewHeader` read by a `StepPreviewHeaderReader`); `registerStepPreviewRunAction()` / `findStepPreviewRunAction()` (the Run button's `StepPreviewRunAction` per kind, read by a `StepPreviewRunActionReader`); the package's body `DriveItemChangePreviewBody` for `DRIVE_ITEM_CHANGE` (`PACKAGE_STEP_PREVIEW_BODIES`; its data read by `parseDriveItemChangePreview()`, head test ids `owner-step-confirmation-widget-head`, `-head-account`, `-head-title`; body test ids `owner-step-confirmation-widget-preview-item`, `-from`, `-to`, `-place`, `-excerpt`, `-rows`, `-open`) and `ChatPostPreviewBody` for `CHAT_POST` (its data read by `parseChatPostPreview()`; body test ids `owner-step-confirmation-widget-preview-text`, `-text-cut`, `-files`); a `StepPreviewHeader` with `includesConsequence` leaves the consequence line out; `ConnectionChip` (the
account of a widget's head), `CapabilityMark` (the provider's product mark, else the capability icon), `useSnapshotConnection` (answers a `SnapshotConnectionState`) / `SnapshotBody` / `SnapshotReconnectNotice` (the live state of a snapshot's connection, the dimmed rows and "Connect again"), `SnapshotAsOf`
(the "as of" line of `readAt`). The live read of `ConnectionStatus`: client port `getConversationConnections` →
`ConversationConnectionStatus[]` with `ConversationConnectionCapabilityLevel` (`./contract`; wire
`WireConversationConnectionsResponse`, `WireConnectionStatusView`, `WireConnectionCapabilityLevel`, mapper
`mapWireConversationConnections()`), answered by `AgentConnectionsService::buildStatusViews()` as
`AgentConnectionStatusViews` of `AgentConnectionStatusView` with `AgentConnectionCapabilityLevels`. The environment
hooks (`./provider`): `reconnectConnection` with an `AgentsConnectionReconnectTarget` (`canReconnectConnection()`)
and `openConnectionSettings` (`canOpenConnectionSettings()`). Counted texts: the package ships the English plural of each counted key (`defaultTextOther` in `web/src/i18n-keys.json`); a host translate that falls back to the key reads it with `readEnglishDefaultText(key, context)` (`./provider`, also the root entry).


Two fields of existing widgets came with the permissions management (since 0.47.0):
`StepProposalConversationWidget::$onOwnerRequest` (`{ownerAccountId, ownerLabel?, placeLabel?}`, set by
`StepProposalConversationWidget::markOnOwnerRequest()`): a step on the connection owner's explicit request; the
component shows the proposal to that owner only and the waiting line to everybody else.
`ContinueInPersonalSpaceConversationWidget::$permissionLink`: the deep link into the connection's permission profile
("view the permission").
`ContinueInPersonalSpaceConversationWidget::$workingContextAgentSpaceId`: the application's space the request was asked
in, written only with the personal space beside the application's own spaces; the web hook
`startConversationInPersonalSpace(ownerText, { workingContextAgentSpaceId })` hands it to the start as the new personal
conversation's working context (`ddd-module-agents-specialist` › agent-space-anchors.md).

## How the model finds a widget

A domain widget is written only when the model learned it: a loaded skill or a tool description shows its block, a
tool result dictates it, or the meta tool `findWidgets` finds it. `FindWidgetsTool` searches `ConversationWidgetCatalog`:
every class with a `SUMMARY`, with the skills that bring its data — the skill frontmatter `providesWidgetTypes`
(`AISkill::$providesWidgetTypes`) and every skill whose MCP packages name the widget in their code. A match of at least
`ConversationWidgetCatalog::MIN_SCORE_TO_LOAD_A_SKILL` loads that skill in the same call; a weaker one is listed.
`findWidgets` is offered on screen surfaces only (a root conversation in the chat or an in-app call), never on the phone
line or in a sub-agent, and only while a skill the conversation can reach (its reachable catalog, or a loaded skill)
brings the data of a catalog widget (`AIConversation::hasWidgetsBroughtByReachableSkills()`,
`ConversationWidgetCatalog::hasEntryProvidedByOneOfSkills()`); the widgets written without a skill or by a meta tool do
not count. The reachable set is the same for a whole epoch, so the tool does not come and go with a skill load; a
catalog that cannot be built keeps it offered. A host or a purpose switches it off with `offersFindWidgets: false`;
`teachesWidgets: false` (a consumer that renders no widgets) also leaves out the base prompt's `Widgets` section and
the generated widget parts (`config/app/AI/agentModelInputOptions.php`, context skill). Widgets with
`IS_WRITABLE_WITHOUT_A_SKILL` are listed in the base prompt (`{%DIRECTLY_WRITTEN_WIDGETS%}`); the kit rides the skill
`Agent.Widgets`, which `findWidgets` loads when no match fits (see the composed-view nodes reference). How a skill file declares `providesWidgetTypes` is
`ddd-module-agents-skills-and-purposes-specialist`.

## The frontend half

The Composer release ships no frontend code; the web half is the npm package `@mgamadeus/ddd-agents` (its
`web/README.md`). The frontend that renders blocks must register a component under exactly the class's `WIDGET_TYPE`,
parse the payload the class's `getWidgetFields()` writes, and send back reactions in the shapes of the
interaction-contracts reference. Every wire name of the backend has a component in the npm package
(`_composed-node-schema-widget-renderers.spec.ts` fails for a new one without): the package registers its own, and two
need one call of the host because they read the host's routes:

| Wire name | What the host does |
|---|---|
| `OwnerStepConfirmation` | nothing beyond the chat: the package registers it and reads the step through the conversation client's optional `getStepConfirmation`, `executeStepConfirmation` (its fourth argument `bundleHash` goes into the body), `discardStepConfirmation` (the HTTP client binds them to `AgentConversationStepConfirmationsTrait`; a binding of its own passes `bundleHash` on, or every list of several steps answers 409); without them the widget says the step cannot be confirmed here |
| `ConnectionStatus` | mount `AgentConversationConnectionsTrait` (the live read; the client's optional `getConversationConnections`) and set the environment hooks `reconnectConnection(target)` (resolve true once the provider's flow completed, return nothing when it leaves the page) and `openConnectionSettings(connectionId)`; without them the widget shows the state without the buttons, without the read a line that the state cannot be read here |
| `ScheduleOrderApproval` | `registerScheduleOrderApprovalWidget({ api, … })` of `@mgamadeus/ddd-agents/admin/chat-widgets` once before the first chat (browser code only: the entry loads the widget registry), with `createAgentSchedulesApi(…)` of `@mgamadeus/ddd-agents/admin` on `AdminAgentSchedulesTrait` and its words for the rhythm, the run purpose, the permissions (`describePermission`, or the hook `useDescribePermission(scheduleId)`) and the agent's name; without it the block renders nothing |

A host that registered its own component under one of the names before removes it (`replacesPackageWidget` keeps the
host's `OwnerStepConfirmation` in place; a second registration of `ScheduleOrderApproval` throws). Routes:
`ddd-module-agents-specialist` › host-duties, section 11.

**The widget docs.** Every widget the npm package registers ships its widget doc `<Name>ConversationWidget.md`
(frontmatter `name` = the wire name, `emitter`, `summary`, optional `canvas`, `status`, `featureFlag`): the widgets of
`/widgets` and `/kit` below dist/files/widgets/ and dist/files/kit/, the opt-in widgets of `/admin/chat-widgets`
(`FileSearchResults`, `ScheduleOrderApproval`, frontmatter `registeredBy` = the registration function) below
dist/files/admin-chat-widgets/ (since 3.3.0; before, the opt-in widgets and `AttachedFiles`, `ImageGallery` had none
and the `MailSignature*` docs were not exported). A host that builds a widget index from the shipped docs reads the
`admin-chat-widgets` folder for the opt-in widgets it registers. A new package widget adds its doc and the export in
`package.json`; `src/_widget-docs.spec.ts` fails for a registered widget without an exported doc, an unexported doc, a
doc of an unregistered name, or frontmatter that disagrees with the registry.
