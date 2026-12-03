# Worked records — which records a writing tool binds to the conversation

**Reader:** host developer

Contents
- What a worked record is
- Rules the loop applies
- Pattern 1: an id argument
- Pattern 2: a list of ids
- Pattern 3: a record known only inside the tool
- Pattern 4: a row that belongs to records (`AIConversationOwnedSubjectInterface`)
- Anti-example: list, find and search tools
- The surface check
- Costs

## What a worked record is

Besides the one subject a conversation is ABOUT (`AIConversationSubjectBinding`), a run may change many records: it
answers three cases, corrects an order, changes a customer's settings. Each record a WRITING call changed (or tried to
change) is a worked record: one row per conversation and record in `AIConversationWorkedSubjects`
(`AIConversationWorkedSubject`, written by `AIConversationWorkedSubjectsService`), and a stamp on the call
(`ToolCall::$workedSubjects`, shown in the trace as `AgentTraceStep::$workedSubjects`). A record page then answers
"which runs worked on this?", a run answers "what did it work on?".

Bound is always the record a person opens to ask "what did the agent do here?" — the customer of an order, not the
order row; the case, not the message written into it.

## Rules the loop applies

- Only a tool with `#[MCPToolEffect]` WRITE or DELETE binds. A read never binds — not through the attribute, not through
  `addWorkedSubject()`.
- Only a call that ran without an error binds (an invented id binds nothing) — or a call that failed or threw after it
  had written (`ToolCall::$recordChanges` not empty: a collective action cut off after 3 of 20). A write held for the
  owner's consent or for the owner's click binds as a try (`heldCallCount`); the owner's click on the stored step
  (`AgentStepConfirmationsService::runStoredStep()`) then binds the change (`writeCallCount`) on the same row: the
  click's provenance carries the step's root conversation and owner, and on a conflict the first `accountId`,
  `rootConversationId` and `agentSpaceId` of the row stay.
- The recording after a throw runs in its own try: it never masks the call's exception, and the call's clean-up (costs,
  duration, journal) always runs. On PostgreSQL the reads of owned rows inside an open transaction run in a savepoint, so
  a failed read never aborts the transaction of the call's write.
- At most `AIConversationWorkedSubjectsService::MAX_SUBJECTS_PER_CALL` (250) records per call; the rest is not bound,
  counted on the call and in the trace (`workedSubjectsOmittedCount`, also the owned rows beyond 250 the read before
  the call skips, `AgentToolCallProvenance::$ownedRecordsOmittedCount`) and logged.
- Reads come in keyset pages of at most 500 rows (`afterId`, `limit`; the routes answer `nextAfterId`); a derivation
  over a whole run reads every page with `findAllWorkedSubjectsOfRun()`. The trace filter `onlySubject` is ignored at
  level RESULT (which turns it keeps would tell a reader of the answers which records the run changed).
- Nothing for a direct call: the HTTP-MCP route, a console call, the evaluation harness bind nothing. A conversation
  without an id (a transient evaluation run) gets the stamp, no row.
- A sub-agent binds under its own conversation; `rootConversationId` groups the run.
- Fail-open: a failure of the recording is logged, the call's answer stays.

## Pattern 1: an id argument

```php
#[MCPTool]
#[MCPToolEffect(MCPToolEffect::WRITE)]
#[MCPToolWorksOnSubject(Customer::class, argument: 'customerId')]
public function setCustomerNewsletter(SetCustomerNewsletterRequestDto $requestDto): CustomerResponseDto
```

The loop reads `customerId` from the call's arguments (a positive whole number, also `"42"` or `"#42"`). The class comes
from the code, never from the model. Repeat the attribute for a second record:
`#[MCPToolWorksOnSubject(Group::class, argument: 'groupId')]`.

Creating a record has no row id yet: point the attribute at the record the new row belongs to
(`#[MCPToolWorksOnSubject(Customer::class, argument: 'customerId')]` on a tool that creates an order for a customer).

## Pattern 2: a list of ids

```php
#[MCPToolEffect(MCPToolEffect::WRITE)]
#[MCPToolWorksOnSubject(SupportCase::class, argument: 'caseIds')]
public function closeCases(CloseCasesRequestDto $requestDto): CasesResponseDto
```

A list binds every id in it. Use it only for a collective action that changes exactly these records.

## Pattern 3: a record known only inside the tool

When the tool learns the record from a row it loaded, report it from the tool body:

```php
public function refundPayment(RefundPaymentRequestDto $requestDto, AgentToolCallProvenance $agentToolCallProvenance): PaymentResponseDto
{
    $payment = $paymentsService->find($requestDto->paymentId);
    // … the refund …
    $agentToolCallProvenance->addWorkedSubject(AIConversationSubject::of(Customer::class, $payment->customerId));
}
```

The loop binds it after the call under the same rules (writing tool, no error).

## Pattern 4: a row that belongs to records (`AIConversationOwnedSubjectInterface`)

When many tools change rows that belong to records (an order belongs to its customer, a membership to the customer
and the group), put the mapping on the row's entity once:

```php
class Order extends Entity implements AIConversationOwnedSubjectInterface
{
    public function findOwningAIConversationSubjects(): AIConversationSubjects
    {
        $aIConversationSubjects = new AIConversationSubjects();
        if (($this->customerId ?? null) !== null) {
            $aIConversationSubjects->addSubjectOnce(AIConversationSubject::of(Customer::class, $this->customerId));
        }
        return $aIConversationSubjects;
    }
}

class Membership extends Entity implements AIConversationOwnedSubjectInterface
{
    // → Customer + Group
}
```

and name the row class in the attribute:

```php
#[MCPToolEffect(MCPToolEffect::DELETE)]
#[MCPToolWorksOnSubject(Order::class, argument: 'orderId')]
public function cancelOrder(CancelOrderRequestDto $requestDto): OrderResponseDto
```

What the loop does with such a declaration:

1. **Before the call** it loads the row by the argument's id through the entity's service (the caller's rights, the
   entity registry cache) and asks `findOwningAIConversationSubjects()` — so a DELETE still knows the owners of the row
   it removes. A row the caller cannot read binds nothing.
2. **Binds only on success** (or as a try when held for the owner), like every other declaration.
3. **After the call** (not for a DELETE) it reads the row once more and binds an owner the call moved it to as a further
   record (an order moved to another customer binds both customers).

The method reads only the row's own columns (its foreign keys): no further query, no rights check.

## Anti-example: list, find and search tools

```php
// WRONG: a list names many records it only looked at
#[MCPToolEffect(MCPToolEffect::READ)]
#[MCPToolWorksOnSubject(Customer::class, argument: 'customerIds')]
public function listCustomers(ListCustomersRequestDto $requestDto): CustomersResponseDto
```

Never on `list*`, `find*`, `search*` or `filter*` tools, never on a tool whose request DTO takes query options, never
on any READ tool (also not on the read of one record): a hit of a list is no work on the record.

## The surface check

A host's test asks `MCPToolWorksOnSubjectDeclarations::findViolations($packageClasses, $allowedSubjectEntityClasses)` and
expects an empty list. It refuses a declaration on a tool that is no WRITE or DELETE, on a list, find, search or
filter tool, with a class that is neither one of `$allowedSubjectEntityClasses` nor implements
`AIConversationOwnedSubjectInterface`, and with an argument the request DTO does not have.

## Costs

- Patterns 1–3: no query; one atomic upsert per bound record after the call.
- Pattern 4 before the call: no extra query when the tool itself loads the row with `find($id)` and the registry cache
  (the loop clears the registry before each tool call, the read before and the tool's read share it); one query per
  row otherwise. After the call (not DELETE): one query per row, since the write takes the row out of the registry.

## Showing them: the admin tab "Worked records"

`describeWorkedSubjects()` turns the rows into `AIConversationWorkedSubjectEntry` (the row plus the describer's name and
link) for the routes. In the web package (`./admin`) the conversation detail draws them in the tab "Worked records":

- The hook `useWorkedSubjectsQuery` of the inspect API reads `GET /{id}/workedSubjects` (types `AgentInspectWorkedSubjectsArg`,
  `AgentInspectWorkedSubjectsResponse`; one row `AgentInspectWorkedSubject`, mapped by `mapAgentInspectWorkedSubjects` /
  `mapAgentInspectWorkedSubject`).
- The kind of a record is the host's label (`describeSubjectKind` of `AgentConversationDetailScreen`, e.g. "Order"),
  else the short class name (`shortAgentInspectSubjectClass`); `subjectKindLabelOf` applies that rule.
- "Show steps" filters the conversation tab to the record's steps: the URL key `subject` holds `<class>#<id>`
  (`writeSubjectFilter` / `readSubjectFilter`, type `AgentInspectSubjectFilter`) and the trace is read with
  `onlySubjectEntityClass` + `onlySubjectEntityId`. A sub-agent's record opens the filter in the sub-agent's
  conversation.
