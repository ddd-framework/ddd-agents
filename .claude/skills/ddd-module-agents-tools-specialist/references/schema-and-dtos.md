# Schema and DTOs — from method and docblock to the tool's JSON-Schema

**Reader:** host developer

Contents
- The pipeline
- Parameter types: what the schema shows, what the executor injects
- How the arguments reach a request DTO
- Properties and their docblocks
- Dates and time zones
- Query options and shared request parameters
- The output side
- The MCP DTOs of the HTTP path

## The pipeline

`MCPPackageDocumentation::createFromClassName()` (or `MCPBundleDocumentation` for a mount) walks the public `MCPTool`
methods; `MCPTool::createFromReflectionMethod()` reads the attributes and the method docblock;
`MCPSchema::createFromReflectionMethod()` builds the input schema from the parameters;
`MCPObjectProperty::createFromReflectionProperty()` and `MCPObjectDefinition` build each property, nested objects
inline or in `$defs`. The schema is generated, never written: a wrong type or docblock yields a wrong schema without
a warning, or a `TypeDefinitionMissingOrWrong` at build time.

## Parameter types: what the schema shows, what the executor injects

| Parameter type | Schema | Execution (`MCPToolExecutorService::buildMethodArguments()`) |
|---|---|---|
| a `RequestDto` subclass | its public properties | built and filled from the call's arguments |
| a `ValueObject` subclass | its public properties | filled from the arguments ONLY when its class declares a static `fromArray(array)` (neither `ValueObject` nor `DefaultObject` declares one); otherwise taken from the container if registered there, else constructed with no data — it arrives EMPTY although the schema advertised its properties |
| a framework `Entity` (`DDD\Domain\Base\Entities\Entity`) | `TypeDefinitionMissingOrWrong`: the builder's entity test is `Doctrine\ORM\Mapping\Entity`, and the framework entity extends `DefaultObject`, not `ValueObject` | — |
| a `Service` subclass | left out | taken from the container |
| the service locator (`DDDService` or an application's subclass, e.g. `AppService`) | `TypeDefinitionMissingOrWrong` naming the parameter and the rule (`MCPSchema::buildServiceLocatorParameterRefusal()`) | `InternalErrorException` with the same sentence — the locator is never injected: fetch it in the method (the locator's own `instance()`) or type the parameter on the `Service` it fetches |
| an `MCPServerProvidedInput` (the `AgentToolCallProvenance`) | left out | the provenance the loop passed; an empty instance on the HTTP path; never filled from the arguments |
| any other class | `TypeDefinitionMissingOrWrong` | must be a public container service, else `InternalErrorException` — the model's arguments never build an arbitrary object |
| a builtin (`int`, `string` …) | `TypeDefinitionMissingOrWrong` | — |
| a union type | `TypeDefinitionMissingOrWrong` | — |

So: a tool's inputs are request DTOs; services are method parameters; the call context is a parameter typed
`AgentToolCallProvenance`. Use a value object as a parameter only when it declares `fromArray()`; as a PROPERTY of a
request DTO it fills normally. The placeholder rule below runs for request DTOs only.

## How the arguments reach a request DTO

- Every request DTO of the method is filled from the SAME flat argument map. The executor builds a synthetic request
  that mirrors the arguments into query, body and route attributes and as JSON body, exposes scalar arguments as
  headers (without overriding real ones), and fills the DTO through `MCPToolExecutorService::hydrateToolRequestDto()`:
  the hydration of `RequestDto::setPropertiesFromRequest()` (the `Parameter` attribute decides source and presence,
  a missing required property is a 400, `Content-Language`, validation at depth 1) WITHOUT its input sanitising. A
  DTO whose class overrides `setPropertiesFromRequest()` (`DtoQueryOptionsTrait`, a host's own step) keeps its
  override: hydrated by it, then each string property the arguments set gets its value as sent back and the DTO is
  validated again (`MCPToolExecutorService::restoreStringArgumentsAsSent()`). Only top-level properties declared
  `string` / `?string` come back as sent; an array, a nested object or a union-typed property of such a DTO keeps the
  framework's purified value (safe, but SVG or HTML inside it arrives mangled: keep markup arguments in a plain string
  property). A header parameter is filled from the argument of the same name, also where the HTTP request around the
  call carries that header: the arguments are the call's JSON body, which the hydration applies last, as before. A
  property declared `in: PATH` therefore fills over MCP too — reuse the controller's own request DTO instead of writing a second one.
  A focused DTO for the tool is justified in two cases only, each named in its docblock: a **whole-entity write
  body** (the controller's DTO carries the whole entity — whitelist the fields the agent may edit, map them onto the
  entity and call the same upsert), and **several near-identical actions** merged into one tool with a selector
  argument. A heavy or cyclic controller response gets a focused response DTO that carries only what the agent needs.
- **An id the model mangles becomes an opaque token.** A structured, path-shaped id is shortened or cut by the model
  ("only the meaningful tail"), and the next call fails as not found. Expose one opaque token instead, decode it at
  EVERY input site that takes the id, let the raw form pass through unchanged, and lock both forms in a test.
- **Nothing else of the client's request reaches the tool.** Over HTTP, `MCPController::handleMcpRequest()` hands the
  executor a new request whose only header is `Authorization` (the bearer, or a token minted for the account); the
  client's other headers, its cookies and uploaded files are gone. In the agent loop there is no request at all. A
  header parameter other than `Authorization` fills only from an argument of the same name; a file upload never
  fills.
- **Arguments arrive byte for byte.** Tool arguments are model output (or an MCP client's), not a
  browser's form: no HTMLPurifier runs over them. Before, every string went through `Datafilter::sanitizeInput()`, and
  an SVG, HTML, XML or JSX string was emptied or mangled without an error (`writeWorkspaceFile` wrote 0 bytes, a shell
  heredoc lost its body). The inbound purifier guarded nothing anyway: it decodes entities after purifying, so
  `&lt;script&gt;` came out as `<script>`. A tool whose argument reaches a markup sink guards it AT OUTPUT with the
  standard (Core skill `ddd-untrusted-input-specialist`): HTML printed raw through `Datafilter::sanitizeHtml()` (the
  mail body, `AgentConnectionMimeMessageBuilder::buildHtmlBody()`; a calendar description,
  `AgentConnectionCalendarEvent::buildDescriptionForProvider()`), a name people read through `UnsafeNameCharacters`,
  Slack text through `SlackAgentConnectionAdapter::escapeText()`, SVG drawn through `SvgRasterizer` or refused, a
  served file through `UntrustedContentResponseDto`, text in the web client through React's escaping (no raw HTML).
  Values of the HTTP request around a call that are no argument (a cookie, a header the arguments do not name) keep
  the framework's sanitising. The HTTP-MCP mount hands the executor the `params.arguments` as the client sent them
  (`MCPController::findToolCallArgumentsAsSent()`), not the purified copy of its JSON-RPC envelope; an HTTP endpoint's
  request DTO is still purified by the framework.
- **Placeholders are dropped first** (`MCPToolExecutorService::withoutPlaceholderArguments()`): a model that fills
  every parameter sends `""` or null for the ones it does not need. On an OPTIONAL property (nullable or with a
  default) such a value counts as not passed: the default stays, a `Choice` validation never sees `""`, a stored
  value is not overwritten. `false` and `0` are values. `MCPEmptyStringIsValue` makes `""` a value on one property.
  An eval-harness call keeps its arguments as they are.
- **A list or object sent as JSON text is that list or object** (every tool, `MCPToolJsonTextArguments`): a model that
  encoded a value twice sends `{"files": "[\"drive/28752\"]"}`; for a request property (or a method parameter) that
  takes an `array`, an `object` or a framework object, a string holding a JSON array or object is decoded before the
  hydration (`MCPToolJsonTextArguments::decodeForRequestClass()`, `MCPToolJsonTextArguments::decodeForParameterType()`,
  `MCPToolJsonTextArguments::decodeJsonArrayOrObjectText()`). A string property keeps its text; any other text stays
  as sent and the hydration refuses it as before. The framework's HTTP hydration is not touched.
- **A call that names none of the tool's arguments is refused** (0.30.0, every tool, both paths): when the top-level
  arguments name no argument the tool takes but at least one other (a wrapped object `{"parameters": {"path": …}}`, a
  misspelt name), the executor answers `Tool '<name>' was NOT executed: it has no argument …` with the arguments it
  takes, before the space fills its own and before any gate (`MCPToolExecutorService::refuseCallWithOnlyUnknownArguments()`).
  The known names come from the method (`MCPToolExecutorService::findArgumentNamesOfToolMethod()`: a builtin parameter
  by name, a request DTO or a framework object by its public properties, the application's name of the space argument;
  server-provided inputs and services add none). A call with a known argument beside unknown ones, a call without
  arguments, a tool without arguments and client meta names (`MCPToolExecutorService::CLIENT_META_ARGUMENT_PREFIX`,
  `_` prefix) run as before, so a recorded call with an extra key keeps its outcome. Before, such a call ran on the
  defaults: `listFiles` listed the root of the own drive.
- In the agent loop, before the gates and the hydration, the arguments the conversation's space fills are added
  (call-context-and-agent-space-defaults.md).
- A list tool that declares `MCPExposedFilterProperties` is refused when its `filters` or `orderBy` names another
  property: the raw arguments are checked before the hydration and the refusal lists the tool's properties; the
  hydrated request objects are checked once more. `MCPExposedSortProperties` adds properties the tool sorts on but
  does not filter on (accepted in `orderBy` only, listed under the `orderBy` parameter as "Sortable properties");
  `MCPContainsFilterProperties` names the text properties that take a contains search `city eq '*Berlin*'` (the
  framework's `*` wildcard, a LIKE without a fulltext index; marked "contains" in the `filters` list) and makes the
  executor refuse a `*` in the value of every other property of the tool
  (`MCPToolExecutorService::refuseWildcardOutsideContainsFilterProperties()`; raw arguments and hydrated objects alike).
  A tool without the two attributes behaves as before. The contains marker needs the filter allow-list beside it, and
  the shared grammar block never mentions `*` — the per-tool list is the only place the model sees the form. A
  subclass that overrides `refusePropertyNamesOutsideExposedFilterProperties()` takes its two new optional parameters
  (the sort-only properties and the sorted names).

## Properties and their docblocks

- Public, non-static properties without `HideProperty` become schema properties. The property docblock's text is its
  description; `@example` lines become its examples.
- **A typed list is `@var T[]`**, never `@var array<T>`: the docblock type reader takes letters, digits, `|`, `_`,
  braces, backslashes, square brackets and parentheses only, so the generic form is read as a plain array and the
  items lose their type.
- A plain `ObjectSet` or `EntitySet` property documents as an array of its element type, read from the set's own
  "@var ElementType[] $elements".
- A `Choice` constraint becomes the property's `enum`.
- A union of builtins is a type list; a union of classes is `oneOf`; a mix of both throws `TypeDefinitionMissingOrWrong`.
- A property of a NESTED object with `SerializeInToonFormat` gets a second string property "<name>InToonFormat"
  (not a top-level property of the request DTO).
- `MCPOutputOnlyProperty` drops a server-filled property from the input schema at every depth.
- **The generated schema carries no `required` list** (`MCPSchema` and `MCPObjectProperty` never fill one). The
  model learns what is required from the description: say "(required)" in the property docblock, and refuse a
  missing value in the tool with a message written for the caller.
- Objects nest down to the build's `maxDepth` (6 by default). Only in `$defs` (`addObjectsToDef`, the HTTP
  `tools/list`) is a class already on the call path cut; inline — the agent's schema — only `maxDepth` ends a cycle,
  so a self-referencing DTO costs six levels of schema. Keep cyclic references out of request DTOs.
- English only, in every docblock and example: the agent answers in the owner's language at run time.

## Dates and time zones

Type a moment with the framework's classes, never PHP's own: `DDD\Infrastructure\Base\DateTime\DateTime` and
`DDD\Infrastructure\Base\DateTime\Date`. A `DateTime` property documents the format `Y-m-d H:i:s` (a wall-clock
time on the conversation's clock), a `Date` `Y-m-d`, each with a FIXED example — a moving example would change the tool schema every day and break the
prompt-cache prefix. In the loop the executor hydrates the arguments with the conversation's zone as input zone (a
local wall-clock `DateTime` becomes a UTC instant; an explicit offset wins; `Date` is untouched), runs the tool body
in UTC, and renders the result for the model in the conversation's zone (`SerializerRegistry::withInputTimezone()`,
`SerializerRegistry::withModelFacingTimezone()`, the `MODEL_FACING_DATETIME` flag). A tool never converts zones
itself; on the HTTP path no zone is set.

## Query options and shared request parameters

- A query-option parameter (`filters`, `orderBy`, `expand`, `select`; a DTO with `DtoQueryOptionsTrait` and the
  `DtoQueryOptions` attribute) documents as a string with its endpoint's allowed properties; the grammar itself is
  emitted ONCE — in the agent's system context when any loaded tool uses query options
  (`ToolDefinitions::$usesQueryOptions`), in the HTTP `initialize` instructions (`QueryOptionsSyntax`). Never write
  the grammar into a property description.
- `expand` lists relation names only on the MCP side.
- Properties marked `SharedRequestParameter` (the paging parameters) STAY on every tool's schema with their name and
  type; only their explanation is shared — the per-tool property carries no description, and
  `SharedRequestParametersSyntax` explains them once (agent system context, HTTP `initialize`).
  `MCPObjectProperty::MCP_HIDDEN_SHARED_PARAMETERS` are the exceptions, left out of the MCP schema entirely:
  `outputFormat` (the model cannot switch a tool to the structured shape) and `noCache` (no tool call reads it — the
  framework reads the HTTP request's own query parameter —, so it only cost tokens on every tool and let a model flip
  it to repeat a read). A value a client still sends is hydrated and ignored. Do not mark a property of a host DTO `SharedRequestParameter`: the schema drops its description,
  but the shared block lists only the marked properties of `RequestDto` and `DtoQueryOptionsTrait`
  (`SharedRequestParametersSyntax`), so the model would see the parameter with no explanation at all. A parameter
  that is genuinely universal belongs on the framework's `RequestDto` — a change of `mgamadeus/ddd`.
- Narrow per tool with `MCPHiddenQueryOptions`, for every consumer of a DTO with `DtoQueryOptions(expose: …)`. The
  narrowing also shrinks the agent's shared QueryOptions grammar: `MCPSchema::markQueryOptionsFamilyShown()` records
  only the families the schema keeps, `markFilterFeaturesShown()` only the fulltext and dot-notation of the filter
  properties offered (after `MCPExposedFilterProperties`); `MCPPackageDocumentation::findQueryOptionsSyntaxScopeOfPackage()`
  merges them per package. The HTTP `initialize` still carries the whole grammar.

## The output side

The output schema is built only on request (`includeOutputSchema`; the HTTP `tools/list` and the agent offer do not
ask for it). It accepts a `RestResponseDto` or `ValueObject` return type; a framework `Entity` return type fails that
build with `TypeDefinitionMissingOrWrong` (the same entity test as for parameters). Return a `RestResponseDto`. What
the model actually reads is the rendering (results-and-their-size.md).

## The MCP DTOs of the HTTP path

| Class | Role |
|---|---|
| `DDD\Presentation\Mcp\Dtos\MCPRequestDto` | the JSON-RPC body: `id`, `method`, `params` |
| `MCPToolCallParams` | `tools/call` params: `name`, `arguments` (an array, so arbitrary JSON objects hydrate; purified with the envelope, so the mount passes the body's own `arguments` instead: `MCPController::findToolCallArgumentsAsSent()`) |
| `MCPToolResponse` | `content` parts (text, image, resource), `structuredContent`, `isError`, `refusalKind`, `preservedFacts`, `resultIdentifiers` (the ids of a markdown result at their paths, `MCPToolResultIdentifiers`; stored, stripped from the model's wire); the platform note, the dictated widget type and the bindable record are protected and never leave the process |
| `JsonRpcResponseDto`, `JsonRpcErrorDto`, `JsonRpcError` | the envelope and the error (codes `JSON_RPC_CODE_PARSE_ERROR` … `JSON_RPC_CODE_SERVER_ERROR`) |
| `McpCapabilitiesResponseDto` | the `initialize` answer |
| `MCPResponseDto` | the HTTP response: one SSE frame or static JSON |

`DDD\Domain\AI\Entities\MCPPackages\MCPRequestDto` (a class with the serializer and validator traits) is read by
nothing in the package; do not confuse it with the presentation class of the same short name.
