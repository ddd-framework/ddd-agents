// `@mgamadeus/ddd-agents/contract` — the conversation and message types of the conversation client port.
export * from "../contract/conversation";
// The turn trace (what the agent did in each turn), the context composition of a model call and a stored file diff.
export * from "../contract/conversation-trace";
// The stored search of a `findFiles` call as the viewer may see it (the `FileSearchResults` widget).
export * from "../contract/conversation-file-search";
// What a live update reads, built from the loaded messages: a binding turns it into its own endpoint's filter.
export { buildChangedMessagesRequest } from "../chat/controller/changed-messages-request";
