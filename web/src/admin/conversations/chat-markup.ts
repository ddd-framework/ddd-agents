// The link markup of a chat provider (Slack) in a stored text, converted for display: the
// inverse of what the outbound writer produces. The stored text never changes; only the view reads it as markdown
// links and plain mentions. Pure.

const escapeLinkLabel = (label: string): string => label.replace(/[[\]]/g, (bracket) => `\\${bracket}`);

/** Whether a text holds chat link markup (`<https://…|…>`, `<@U…>`, `<#C…|…>`, `<!here>`). */
export const hasChatLinkMarkup = (text: string): boolean => /<(?:https?:\/\/|mailto:|@[A-Z0-9]|#[A-Z0-9]|!)[^<>\s]*[^<>]*>/.test(text);

/**
 * Slack's markup as markdown: `<url|text>` → `[text](url)`, `<url>` → `[url](url)`, `<mailto:a|b>` → `[b](mailto:a)`,
 * `<@U1|name>` → `@name` (`@U1` without a name), `<#C1|name>` → `#name`, `<!here>` → `@here`, `<!subteam^S1|@team>` →
 * `@team`. Anything else stays as it is; code spans and blocks are left alone.
 */
export const convertChatLinkMarkup = (text: string): string => {
  if (!hasChatLinkMarkup(text)) return text;
  // code (fenced blocks and inline spans) keeps its characters
  return text
    .split(/(```[\s\S]*?```|`[^`\n]*`)/)
    .map((part, position) => {
      if (position % 2 === 1) return part;
      return part
        .replace(/<((?:https?:\/\/|mailto:)[^|<>\s]+)\|([^<>]+)>/g, (_match, url: string, label: string) => `[${escapeLinkLabel(label)}](${url})`)
        .replace(/<((?:https?:\/\/|mailto:)[^|<>\s]+)>/g, (_match, url: string) => `[${escapeLinkLabel(url.replace(/^mailto:/, ""))}](${url})`)
        .replace(/<@([A-Z0-9]+)(?:\|([^<>]+))?>/g, (_match, userId: string, name: string | undefined) => `@${name ?? userId}`)
        .replace(/<#([A-Z0-9]+)(?:\|([^<>]*))?>/g, (_match, channelId: string, name: string | undefined) => `#${name || channelId}`)
        .replace(/<!subteam\^[A-Z0-9]+(?:\|([^<>]+))?>/g, (_match, handle: string | undefined) => (handle ? (handle.startsWith("@") ? handle : `@${handle}`) : "@team"))
        .replace(/<!(here|channel|everyone)(?:\|[^<>]*)?>/g, (_match, keyword: string) => `@${keyword}`);
    })
    .join("");
};

/**
 * Slack's markup as plain text, for a text that is not drawn as markdown (the owner's message): `<url|label>` →
 * `label` when the address holds the label, else `label (url)`; `<url>` → `url`; mentions as `convertChatLinkMarkup`.
 */
export const convertChatLinkMarkupToPlain = (text: string): string => {
  if (!hasChatLinkMarkup(text)) return text;
  return text
    .replace(/<((?:https?:\/\/|mailto:)[^|<>\s]+)\|([^<>]+)>/g, (_match, url: string, label: string) => (url.includes(label) ? label : `${label} (${url})`))
    .replace(/<((?:https?:\/\/|mailto:)[^|<>\s]+)>/g, (_match, url: string) => url.replace(/^mailto:/, ""))
    .replace(/<@([A-Z0-9]+)(?:\|([^<>]+))?>/g, (_match, userId: string, name: string | undefined) => `@${name ?? userId}`)
    .replace(/<#([A-Z0-9]+)(?:\|([^<>]*))?>/g, (_match, channelId: string, name: string | undefined) => `#${name || channelId}`)
    .replace(/<!subteam\^[A-Z0-9]+(?:\|([^<>]+))?>/g, (_match, handle: string | undefined) => (handle ? (handle.startsWith("@") ? handle : `@${handle}`) : "@team"))
    .replace(/<!(here|channel|everyone)(?:\|[^<>]*)?>/g, (_match, keyword: string) => `@${keyword}`);
};
