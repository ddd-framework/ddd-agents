/**
 * Marks a text key the package translates later, where the translate call does not see it as a literal (a table of
 * labels, a helper's argument): returns the key unchanged. `scripts/i18n-keys.mjs` lists every marked key in
 * `i18n-keys.json`, so a host that translates the package's texts finds it there.
 *
 * When a translate call of the same file reaches the marker through a variable, that call tells the key's context.
 * Otherwise (a table another file reads) the marker counts as a use of its own: `context` names the context the key is
 * translated in there, none = the key is asked without a context (what every widget does).
 */
export const textKey = <Key extends string>(key: Key, _context?: string): Key => key;
