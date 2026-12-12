# Web research: the package's search and page-read tools

**Reader:** host developer

Contents: what ships · switching it on · serving the two endpoints yourself · the host hooks · degrading · testing in a host.

The package ships the agent's live web research: three tools in one package, the skill `Agent.Web.Search`, the reading
prompt and the configuration. Page screenshots are the sibling skill `Agent.Web.Pages` of the package mgamadeus/ddd-agent-browser
(tool `getWebPageAsScreenshot`): a host with that package names `Agent.Web.Pages` in `subSkillNames` of its own copy of
`Agent/Web/Search.md` and binds it (the package's file names no skill of a package it does not require). A host switches it on, names its endpoints and, where it
needs to, decides payer, spend check, fee booking and the default country. It is off by default: nothing is offered and
no request is made until the host's `config/app/AI/webSearch.php` switches it on.

## What ships

| Piece | Where |
|---|---|
| `agent.web.search` (`AgentWebSearchMCPPackage`): `searchTheWeb`, `extractInformationFromWebPagesWithFastLLM`, `getWebPageAsMarkdown` | `src/Presentation/Mcp/Client/Agents/` |
| The service `AIWebSearchService` and the host hooks `WebSearchHostService` | `src/Domain/AI/Services/WebSearch/` |
| Hit lists, merged hits (round robin over the queries) and their renderer, page markdown, readings with checked quotes, excerpts, payer | `src/Domain/AI/Entities/WebSearch/` |
| The Argus repositories (endpoint, cache lifetime, timeout from the configuration) | `src/Domain/AI/Repo/Argus/WebSearch/` |
| Skill `Agent.Web.Search` (right `useWeb`) | `config/app/AI/Skills/Agent/Web/Search.md` |
| The reading prompt `AI.WebSearch.PageExtract` | `config/app/AI/Prompts/AI/WebSearch/PageExtract.md` |
| The configuration `AI.webSearch` | `config/app/AI/webSearch.php` |
| An evaluation template | `templates/web-search/Agent.Web.Search.json` of this skill |
| The two routes a host mounts on its batch API (page to markdown, search provider) | `src/Presentation/Api/Agents/WebSearch/` (trait `WebResearchRoutesTrait`, DTOs), `src/Domain/AI/Services/WebSearch/Routes/` (`WebPageMarkdownService`, `PerplexityWebSearchService`), `src/Domain/AI/Entities/WebSearch/Routes/`, `src/Domain/AI/Exceptions/WebSearch/` |

Tool attributes: every tool reads untrusted content (`MCPToolReturnsUntrustedContent`), the three research results are
never stubbed by the budget, every tool has 45 s; the package requires the right `AgentAccountRights::USE_WEB`. The
search, the page read and the reading may run in parallel.

What the tools fix themselves instead of trusting the wording:

| Rule | Where it is enforced |
|---|---|
| Queries are plain words: `site:`, `-site:`, `OR`, `AND`, `\|`, quotes and `intitle:`-style prefixes are removed; the `site:` domains become the call's `domains` when the call has none and every query named a site, otherwise they are dropped; a note in the platform note says what changed, also for a query of more than 10 words | `WebSearchQueryNormalization`, `WebSearchCallQueries` |
| At most `hits.maxSearchCallsPerTurn` (3) `searchTheWeb` calls per turn; a further call is refused with the next move (answer from the found pages, or read one). Failed and duplicate calls do not count; outside the agent loop there is no limit; 0 switches it off | `AgentWebSearchMCPPackage::throwIfSearchCallsOfTheTurnAreUsedUp()`, `ToolCallsOfTheCurrentTurn` |
| A page URL copied inexactly from a search result (percent escapes decoded, `ß` or an umlaut transliterated, another case) is read as the listed URL when exactly one listed hit matches; the platform note names it. A URL no search listed is read as given | `WebPageUrlCorrection` |

## Switching it on

1. Copy `config/app/AI/webSearch.php` into the host (the host's file replaces the package's whole) and set
   `enabled => true` and an endpoint per capability the host serves:
   ```php
   'endpoints' => [
       'search' => 'POST:/web/search',               // relative = through the Argus gateway
       'urlToMarkdown' => 'POST:/web/urlToMarkdown',
   ],
   ```
   A capability can also be switched off with an endpoint (`capabilities.urlToMarkdown => false`). The wire shapes of
   the two endpoints are in the file's docblock; they are the request and answer shapes of a Perplexity-style search
   API and a url-to-markdown crawler.
2. Bind the skills in the host's `config/app/AI/skillPackages.php` (it replaces the package's):
   `AISkill::AGENT_WEB_SEARCH => [AgentWebSearchMCPPackage::class]`. A package
   whose capabilities are unavailable is left out of the binding (`MCPPackage::isAvailable()`).
3. Gate the skill as any other (`AI.skillRequirements`: rights, flags), e.g. only for administrators.
4. Restart the workers (the binding and the configuration are read once per process).

## Serving the two endpoints yourself (`WebResearchRoutesTrait`)

The client calls the host's own batch API through the Argus gateway. The package ships both routes; the host mounts
them (no library to install: the routes use Core's untrusted-input helpers only):

1. One batch controller of the host:

   ```php
   #[Route('/web')]
   #[Tag(group: 'AI', name: 'WebResearch', description: 'Web search and page reading for the agent')]
   class BatchWebController extends HttpController
   {
       use WebResearchRoutesTrait;

       protected function throwForbiddenUnlessWebResearchAccessAllowed(): void
       {
           $account = AuthService::instance()->getAccount();
           if ($account === null || !$account->isAdminWithAccessToAllResources()) {
               throw new ForbiddenException('The web research routes are reserved to the batch API.');
           }
       }
   }
   ```

   The hook is called first by both actions, before any service. The package default refuses (403): the page route
   makes the server fetch URLs a model chose, the search route spends the host's key. The host decides who may call
   them; the example admits a signed-in administrator with access to all resources. A host whose administrators include
   partner accounts narrows it (e.g. a platform administrator AND the role its batch firewall requires). The hook
   complements `access_control`, it does not replace it.
2. `config/app/AI/webSearch.php` of the host points the endpoints at the routes, capabilities on:
   ```php
   'endpoints' => [
       'search' => 'POST:/web/perplexity/search',
       'urlToMarkdown' => 'POST:/web/urlToMarkdown',
   ],
   ```
   The settings of the routes are `routes.pages.*` / `routes.search.*`, read per key with
   `Config::getSetting()`: the host's file sets only what it changes and may leave `routes` out.
3. The search needs the secret `AI_WEB_SEARCH_PERPLEXITY_API_KEY` (env only, `PerplexityWebSearchService::ENV_API_KEY`;
   an unresolved `op://` reference counts as none). Without it the route answers 503
   (`WebSearchProviderUnavailableException`) and the client reads the query as unanswered (never cached); the page
   route needs no key.

Page route (`WebPageMarkdownService`): every fetch through Core's `GuardedHttpFetchService` (public-URL guard per hop
and address, pinned connect, no proxy, redirects and meta-refresh forwards re-checked and counted together against
`routes.pages.maxRedirects`, body cap, content-type allow-list, the server's charset, `totalTimeoutSeconds` for the
whole call); several URLs of one call are fetched at once (`fetchMultiple()`, `maxConcurrency`). The page becomes
markdown through Core's `HtmlMarkdownConverter` (main region, escaped text, http(s) links only), cut at `pageCharCap`
with `FetchedWebPage::TRUNCATION_LINE`. Only markdown leaves the service; the client marks it as untrusted when it hands
it to the model. Answers `{data: {page: {url, ok, title, markdown, reason, finalUrl, statusCode, truncated, cached}}}`
(`FetchedWebPage`), reasons BLOCKED, UNRESOLVABLE, NO_CONTENT, TIMEOUT, FETCH_FAILED, UNSUPPORTED_TYPE; `urls` (a list)
answers `pages` (`FetchedWebPages`). Only a page without any text is NO_CONTENT; a short page is delivered as it is
(the client tells an interstitial from it). Stable outcomes are cached in APCu for `cacheTtlSeconds`. The client keeps
`finalUrl` (`WebPageMarkdown::$finalUrl`): a page whose redirects led to another page names the address it was read
from inside the marks (`WebPageMarkdown::findRedirectTargetUrl()`). A reading of the extraction does the same
(`WebPageExtract::applyTitleAndReadAddressOfPage()`, `WebPageExtract::$readFromUrl`): its `Reading n` line, the host
in the label of its facts and the extractor's `READ FROM:` line name the page the text came from.

Search route (`PerplexityWebSearchService`): the client's body (`query`, `max_results`, `max_tokens_per_page`,
`search_type`, `country`, `search_recency_filter`, `search_domain_filter`, `search_language_filter`) or `queries` (a
list, at most `routes.search.maxQueriesPerCall`) is read as a `WebSearchRouteRequest` and becomes one
`WebSearchProviderRequest` per distinct query (`WebSearchProviderRequests`), clamped to what the provider accepts
(`max_tokens_per_page` at most `routes.search.maxTokensPerPageCeiling`), all sent at once and never redirected (the key
goes to `providerApiUrl` only); the answers are `WebSearchQueryAnswers`, the ranked pages of one query `WebSearchResultRows` of
`WebSearchResultRow` (title, url, snippet, date and last update as the provider names them; other fields dropped).
Answers `{data: {results, id, query, cached, billing: {requests, mode, feeUsd}}}`, the fee from
`hits.feeUsdPerRequestByMode` for answered, uncached requests only; `queries` answers `queries[]`
(`WebSearchQueryAnswer`: `query`, `id`, `results`, `failureReason`, `cached`). A query the provider did not answer
carries a reason of the package's own, never the provider's text (`PerplexityWebSearchService::FAILURE_REASON_PROVIDER_STATUS`,
`PerplexityWebSearchService::FAILURE_REASON_NOT_REACHED`). The single-query form answers 503 when the provider did not
answer.

## The host hooks (`WebSearchHostService`)

A host replaces any of them by a same-path subclass `App\Domain\AI\Services\WebSearch\WebSearchHostService`:

| Method | Default | Typical host answer |
|---|---|---|
| `findDefaultCountryCode(?AgentToolCallProvenance)` | null (the engine decides) | the country of the space's location or world |
| `findPayer(?AgentToolCallProvenance): WebSearchPayer` | the signed-in account | the space's account, with the entity the costs are attributed to (project, location) |
| `throwIfWebSearchSpendingIsRefused(WebSearchPayer)` | allows | throw a 4xx framework exception when the AI budget is spent (the model reads the message) |
| `bookWebSearchRequests(WebSearchPayer, WebSearchHitListFilters, int, float)` | books nothing | write the fee into the host's cost ledger: per real request the fee the endpoint reports (`data.billing.feeUsd`) or else `hits.feeUsdPerRequestByMode`; never a cache hit of the package or of the endpoint (`data.cached`), never a failure |
| `buildNoteAfterWebPagesRead(WebPageMarkdowns, AgentToolCallProvenance): ?string` | null | store facts verified on the host's own site; the returned line leads the result |
| `findMaxSearchCallsPerTurn(AgentToolCallProvenance): ?int` | null (`hits.maxSearchCallsPerTurn`, default 3) | more searches for a research sub-agent, fewer in a customer chat; 0 = no limit |

The entities of the research are built as the application's class: a same-path subclass of `WebPageMarkdown`,
`WebSearchHitList` or `WebPageExtract` is what a search, a read or a reading returns (the package maps every Argus
repository with `toEntity(entityInstance: X::newInstance())`; `ArgusRepositoriesAreNeverMappedOntoThePackageClassTest`).
A subclass of `WebPageMarkdown` adds its own lines between the header (`WebPageMarkdown::READING_HEADER_LINE`) and
the page's marked passage (`buildPlatformLinesBelowHeader()`, each line ending in a newline; above the marks, so the page
cannot imitate them)
and words the sentence after a failed read (`buildContinueWithoutThePageSentence(bool $noToolCanReachTheAddress)`) and
after a refused search results page (`buildSentenceAfterSearchResultsPageRefusal()`). A tool parameter typed on
`AIWebSearchService` or `WebSearchHostService` receives the application's same-path subclass; no alias is needed.

A page's title and address are foreign text, whatever their length: every web rendering puts them inside the marks,
where the injection screening reads them, under a fixed source — a page reading under `WebPageMarkdown::PAGE_SOURCE`
(its `# title — url` line opens the marked passage), a search hit under `WebSearchMergedHit::HIT_SOURCE`, a model
reading under `WebPageExtract::READING_SOURCE`, each address in the lines below the readings under
`WebPageExtracts::PAGE_ADDRESS_SOURCE`. Every line of the platform that names a page's address — a failure explanation
(`WebPageMarkdown::buildFailureExplanationForAgent()`), the list of pages to cite and the NOT-read lines of a batch read,
the correction notes of `WebPageUrlCorrection` — marks it with `WebPageMarkdown::buildMarkedAddress()` (source
`WebPageMarkdown::ADDRESS_SOURCE`). A mark's source never carries an address (the screening does not read it). Only
the platform's own structure stays outside: the header, the platform lines, the truncation notice, the reason a page
was not readable. A subclass that renders its own lines keeps to the same rule.

The readings are model calls: ddd-ai's usage recorder books them for the payer set on each reading
(`billAICostsTo()`), under `AgentAIUsageScope::AI_WEB_PAGE_EXTRACT`, inside the tool call's envelope. Without an
account no page is read by a model (the reading fails with "no account to bill the reading to").

The reading model is `reading.modelName` (default: the package's fast model without reasoning). Every limit of the tools
is in the configuration: queries per search (5), pages per read (5), pages per reading (10), the render budget
(48,000 characters), cache lifetimes and timeouts per capability (`cacheTtlSeconds`, `timeoutSeconds`), and whether a
capability's answers are cached in the database too (`cacheInDatabase`).

## A page reader instead of the endpoint (`WebPageTextSource`)

`DDD\Domain\AI\Services\WebSearch\WebPageTextSource` is the port for a page reader of another package or the host
(e.g. a browser that reads over HTTP and renders thin pages). A service implementing it is registered by its tag
(autoconfigured); while one answers `isAvailable()`, `AIWebSearchService::getWebPageAsMarkdown()` and
`getWebPagesAsMarkdown()` read every page through it, and `urlToMarkdown` counts as available without an endpoint.
Without one, or when it throws (logged), the endpoint reads as before.

- The refusals before a read stay first and are never handed to the reader: research or capability switched off, a
  search engine's results page, a host without a DNS record, a private address.
- The reader answers one `WebPageMarkdown` per URL (`url` = the URL asked), a failure on its element, and names how it
  read the page in `WebPageMarkdown::$fetchedVia` (null = the endpoint). A URL it leaves unanswered is a `FETCH_FAILED`.
- The bot-challenge downgrade runs on its answers too. The tool `getWebPageAsMarkdown` stays in this package.

## Degrading

- Off, or a capability without an endpoint: the packages are not offered; a direct call is refused with a sentence the
  model reads; the service answers failures on the returned objects (an unanswered hit list, a page with reason
  `CAPABILITY_OFF`), never an exception.
- A page read refuses before any crawl: a search engine's results page, a host without a DNS record, a private address
  (`PublicUrlGuard`); it uses `PublicUrlGuard::classifyHost()`: a host without a DNS record is `UNRESOLVABLE` ("cannot be resolved (check the
  spelling)"), only a private or reserved address is `NOT_PUBLIC` (page read: `BLOCKED`).
- The reasons a page read shares with the screenshot of the package mgamadeus/ddd-agent-browser have ONE sentence each in
  `WebFetchFailureReasons` (`UNRESOLVABLE`, `UNSUPPORTED_TYPE`, `TOO_LARGE` → retrying is pointless, `NO_CONTENT`,
  `TOO_MANY_REDIRECTS` → no retry); an unknown code is named in the generic sentence. Add a shared code there, a
  capability's own code in its entity.
- A query that names an unambiguous time window without `recency` is searched with that window, and the note says
  so: `today`, `this week`, `this month`, "past N days" in English, German, French, Spanish and Italian
  (`WebSearchCallQueries::RECENCY_WINDOWS_BY_PHRASE`, `PAST_DAYS_PATTERNS`), and the name of the current month in the
  conversation's zone (`November 2026` in November 2026 → month; `may`, `mars`, `mai` only with the year). Another
  month with its year, and news words without a window, get a note suggesting `recency`.
- A page read that fails as if the page did not exist (`FETCH_FAILED`) for a URL no search of the conversation listed
  names the listed pages of the same site (`WebPageUrlCorrection::buildUnlistedFailedUrlNote()`): the model built a
  path segment itself. Two or more pages read: the note asks for every page's URL in the answer. A reading's facts
  end with `[source: site, Reading n]`, so the source travels into a table row.
- A crawl or a search that times out is not cached; the next call asks again.

## Testing in a host

- The schema and attributes: `MCPPackageDocumentation::createFromClassName(AgentWebSearchMCPPackage::class)`.
- The tools call the live internet and bill: run the evaluation template with `--ignore-budget`, translated into the
  host's language and with the host's space key on every case.
- Changed wording of the skill or a tool description is model-facing: rerun the evaluation before release.
- The judge reads the run's text trace, never the pictures: a visual case judges the calls (parts, device, no part
  reopened) and that each opened part was described, never whether a visual statement is right.
