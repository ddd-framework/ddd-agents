// An ICU plural message in the chat ("{count, plural, one {# step failed} other {# steps failed}}"): the texts the
// analysis view asks through `@mgamadeus/ddd-admin-ui`'s `t` with a count. The chat translates the same key through the
// app's translate (key and context only) and picks the branch here, so both views read one translation. Pure, no
// import of the admin UI (an optional peer).

const PLURAL_START = /\{\s*[A-Za-z_]\w*\s*,\s*plural\s*,/;
const PLURAL_SELECTOR = /^\s*(=\d+|zero|one|two|few|many|other)\s*\{/;

/** The text between the brace at `start` and its closing brace, and the index after it; null when it never closes. */
const readBraced = (source: string, start: number): { inner: string; end: number } | null => {
  let depth = 0;
  for (let index = start; index < source.length; index += 1) {
    if (source[index] === "{") depth += 1;
    else if (source[index] === "}") {
      depth -= 1;
      if (depth === 0) return { inner: source.slice(start + 1, index), end: index + 1 };
    }
  }
  return null;
};

/** The branches of a plural body (`one {…} other {…}`); null when the body has another shape. */
const readBranches = (body: string): Record<string, string> | null => {
  const branches: Record<string, string> = {};
  let cursor = 0;
  while (cursor < body.length) {
    const selector = PLURAL_SELECTOR.exec(body.slice(cursor));
    if (!selector) return body.slice(cursor).trim() === "" ? branches : null;
    const braced = readBraced(body, cursor + selector[0].length - 1);
    if (!braced) return null;
    branches[selector[1]] = braced.inner;
    cursor = braced.end;
  }
  return branches;
};

/**
 * The message with its one plural block replaced by the branch for `count` (`=N`, then the locale's category, then
 * `other`), `#` written as `formattedCount`. A message without a plural block (a host's translate that already
 * resolved it, or a plain text) comes back unchanged.
 */
export const formatIcuPluralMessage = (message: string, count: number, locale: string | undefined, formattedCount: string): string => {
  const start = PLURAL_START.exec(message);
  if (!start) return message;
  const braced = readBraced(message, start.index);
  if (!braced) return message;
  const head = PLURAL_START.exec(braced.inner.length > 0 ? `{${braced.inner}` : "");
  if (!head) return message;
  const branches = readBranches(braced.inner.slice(head[0].length - 1));
  if (!branches || !("other" in branches)) return message;
  let category: string = "other";
  try {
    category = new Intl.PluralRules(locale).select(count);
  } catch {
    category = "other";
  }
  const branch = branches[`=${count}`] ?? branches[category] ?? branches.other;
  return message.slice(0, start.index) + branch.replace(/#/g, formattedCount) + message.slice(braced.end);
};
