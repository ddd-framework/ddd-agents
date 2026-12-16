#!/usr/bin/env node
// The manifest of the package's text keys (`src/i18n-keys.json`, published as `@mgamadeus/ddd-agents/i18n-keys.json`):
// every interface text the package hands to the translate function (`AgentsEnvironment.texts.translate`), with its
// English default, its `%placeholders%`, the plural contexts it is asked in and the source files that use it. The key is
// the English source text, so the default text is the key with its placeholders substituted.
//
// A key is found where the package translates it:
//   - the first argument of `translateText(…)`, `….translate(…)`, `useTranslatedText(…)` and the marker `textKey(…)`;
//   - a string child of the translating components (`Text`, `WidgetText`, `Button`, `StatusChip`, `DonePill`,
//     `ConversationWidgetButton`) unless the element
//     says `translate={false}`, and the text props of the others (`Tooltip.text`, `StatusBadge.text`, the `label` of
//     `Checkbox`, `TextInput` and `TextArea`);
//   - where such an argument, child or prop is a variable, the strings its declaration, its assignments or its
//     destructuring default hold (a name destructured from an object: the properties of that name in the file): a
//     literal, both sides of a condition, the elements of an array.
// A text that reaches the translate function another way is wrapped in `textKey("…")` (`src/provider/text-key.ts`).
//
// `contexts` lists the contexts a key is asked in. A key asked only without a context has `contexts: []`; a key asked
// with a context in one place and without one in another lists that use as the empty context `""` (first), so an export
// that keys a text with a context as `<text>__<context>` keeps the plain `<text>` too. A marker `textKey(…)` that a
// translate call of the same file reaches takes that call's context; any other marker is a use of its own, in the context
// of its second argument (`textKey("Calendar", "some-context")`), none = without a context. A context the generator
// cannot resolve is none.
//
// `defaultTextOther` is the English text in the context `other` (a count other than one), listed for every key asked in
// `other` or given a plural: a key written as its singular ("%count% contact") takes its plural from
// `src/provider/english-plural-texts.json`, which the package's default texts read as well; any other key is its own
// plural ("%count% files"). The build fails when a key asked in both `one` and `other` has no plural there, when a plural
// names a key the sources do not translate, or when a plural's placeholders differ from its key's.
//
// The admin screens (`src/voice/admin/`) stand on the blocks of `@mgamadeus/ddd-admin-ui`, whose status maps, filters
// and badges translate through that package's own text store. In a file that imports from its `i18n` entry a key is
// the first argument of the marker `m(…)` and of the `t(…)` that `useTranslate()` hands out, its context the `context`
// of the options object beside it. Such a key is listed here like every other, with its contexts; `usedIn` tells which
// store asks for it.
//
// `hint` is the translator's note on a key (where it shows, what it means), from `src/provider/i18n-hints.json` (key =>
// note); a key without a note has none. The build fails when a note names a key the sources do not translate, and when
// a key has no note: every new key needs one. The keys that had none before this rule are listed in
// `scripts/i18n-keys-without-hint.json`; the list only shrinks (`--write` drops the keys that got a note or are gone, it
// never adds one), and `--check` fails when it is not the pruned list.
//
// A key is stored by a host as an app translation key: at most 255 characters (the key column) and no markup like `<id>`
// (the import strips it). The build fails on a key that breaks either rule.
//
// Usage: node scripts/i18n-keys.mjs           (prints the manifest)
//        node scripts/i18n-keys.mjs --write   (writes src/i18n-keys.json)
//        node scripts/i18n-keys.mjs --check   (fails when src/i18n-keys.json is not what the sources give)
//        (both also prune and check scripts/i18n-keys-without-hint.json)
import * as fs from "node:fs";
import * as path from "node:path";
import { fileURLToPath } from "node:url";
import { parseAst, transformWithEsbuild } from "vite";

const packageDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
export const I18N_KEYS_FILE = path.join(packageDir, "src", "i18n-keys.json");
export const ENGLISH_PLURAL_TEXTS_FILE = path.join(packageDir, "src", "provider", "english-plural-texts.json");
/** The keys that had no translator note when notes became mandatory: they may stay without one, no other key may. */
export const KEYS_WITHOUT_HINT_FILE = path.join(packageDir, "scripts", "i18n-keys-without-hint.json");

const JSX_FACTORY = "__agentsJsx";
const TRANSLATE_FUNCTIONS = new Set(["translateText", "useTranslatedText", "textKey"]);
/** Components whose string children are text keys. */
const CHILD_TRANSLATING_COMPONENTS = new Set(["Text", "WidgetText", "Button", "StatusChip", "ConversationWidgetButton", "DonePill"]);
/** Components whose named props are text keys. */
const PROP_TRANSLATING_COMPONENTS = {
  Tooltip: ["text"],
  StatusBadge: ["text"],
  Checkbox: ["label"],
  TextInput: ["label"],
  TextArea: ["label"],
};
/** The text entry of the admin UI package: its marker `m` and the `t` of its `useTranslate()` carry text keys. */
const ADMIN_UI_I18N_MODULE = "@mgamadeus/ddd-admin-ui/i18n";
const SKIPPED_FILE = /(?:^|[./_-])(?:spec|test|stories|story)\.|spec-helper|story-helper|\.d\.ts$|\/client\/testing\//;
const RESOLVE_DEPTH = 4;

/** Every source file below `src` that ships code. */
const readSourceFiles = (sourceDir) =>
  fs
    .readdirSync(sourceDir, { recursive: true })
    .map(String)
    .filter((file) => /\.(ts|tsx)$/.test(file))
    .map((file) => file.split(path.sep).join("/"))
    .filter((file) => !SKIPPED_FILE.test(`/${file}`))
    .sort();

/** Calls `visit` for every node of an ESTree tree. */
const walk = (node, visit) => {
  if (!node || typeof node.type !== "string") return;
  visit(node);
  for (const [key, value] of Object.entries(node)) {
    if (key === "type" || key === "start" || key === "end") continue;
    if (Array.isArray(value)) for (const child of value) walk(child, visit);
    else if (value && typeof value === "object" && typeof value.type === "string") walk(value, visit);
  }
};

const isStringLiteral = (node) => node?.type === "Literal" && typeof node.value === "string";

/** A text key worth listing: it has a letter. */
const isTextLike = (text) => /\p{L}/u.test(text);

/** A string a variable resolved to: a sentence or a word, not an identifier-like token (a role, a tone, a class). */
const isResolvedTextLike = (text) => isTextLike(text) && (/\s/.test(text) || /^\p{Lu}/u.test(text) || /[.…!?:]$/.test(text));

const readPropertyName = (property) =>
  property.key?.type === "Identifier" ? property.key.name : isStringLiteral(property.key) ? property.key.value : undefined;

/** The props object of a JSX call, as `name → value node`. */
const readJsxProps = (propsNode) => {
  const props = new Map();
  if (propsNode?.type !== "ObjectExpression") return props;
  for (const property of propsNode.properties) {
    if (property.type !== "Property") continue;
    const name = readPropertyName(property);
    if (name !== undefined) props.set(name, property.value);
  }
  return props;
};

/** One file: its declarations by name (for resolving a variable) and its keys. */
const extractKeysOfFile = (ast) => {
  const declarationsByName = new Map();
  const addDeclaration = (name, node) => {
    if (!node) return;
    if (!declarationsByName.has(name)) declarationsByName.set(name, []);
    declarationsByName.get(name).push(node);
  };
  // A name destructured from an object (`const { title } = useMemo(() => ({ title: … }))`) resolves to the values of
  // the object properties of the same name in the file.
  const destructuredNames = new Set();
  const propertyValuesByName = new Map();
  walk(ast, (node) => {
    if (node.type === "ObjectPattern") {
      for (const property of node.properties) {
        const target = property.value?.type === "AssignmentPattern" ? property.value.left : property.value;
        if (target?.type === "Identifier") destructuredNames.add(target.name);
      }
    }
    if (node.type === "ObjectExpression") {
      for (const property of node.properties) {
        const name = property.type === "Property" && !property.computed ? readPropertyName(property) : undefined;
        if (name === undefined) continue;
        if (!propertyValuesByName.has(name)) propertyValuesByName.set(name, []);
        propertyValuesByName.get(name).push(property.value);
      }
    }
  });
  walk(ast, (node) => {
    if (node.type === "VariableDeclarator" && node.id?.type === "Identifier") addDeclaration(node.id.name, node.init);
    if (node.type === "AssignmentPattern" && node.left?.type === "Identifier") addDeclaration(node.left.name, node.right);
    if (node.type === "AssignmentExpression" && node.operator === "=" && node.left?.type === "Identifier") {
      addDeclaration(node.left.name, node.right);
    }
  });

  // The names this file calls the admin UI's text functions by: the imported marker `m`, and the `t` destructured from
  // a `useTranslate()` call. Both take `(key, { context })`.
  const adminUiTextFunctions = new Set();
  const adminUiTranslateHooks = new Set();
  walk(ast, (node) => {
    if (node.type !== "ImportDeclaration" || node.source?.value !== ADMIN_UI_I18N_MODULE) return;
    for (const specifier of node.specifiers) {
      if (specifier.type !== "ImportSpecifier") continue;
      if (specifier.imported?.name === "m") adminUiTextFunctions.add(specifier.local.name);
      if (specifier.imported?.name === "useTranslate") adminUiTranslateHooks.add(specifier.local.name);
    }
  });
  walk(ast, (node) => {
    if (node.type !== "VariableDeclarator" || node.id?.type !== "ObjectPattern") return;
    if (node.init?.type !== "CallExpression" || node.init.callee.type !== "Identifier") return;
    if (!adminUiTranslateHooks.has(node.init.callee.name)) return;
    for (const property of node.id.properties) {
      if (property.type === "Property" && readPropertyName(property) === "t" && property.value?.type === "Identifier") {
        adminUiTextFunctions.add(property.value.name);
      }
    }
  });

  const found = [];
  /** The `textKey(…)` calls a translate call, child or prop of this file resolved its key through. */
  const markersReachedByTranslateCalls = new Set();
  /** The strings an expression can be, following variables. */
  const collectStrings = (node, isResolved, depth, sink) => {
    if (!node || depth > RESOLVE_DEPTH) return;
    if (isStringLiteral(node)) {
      if (isResolved ? isResolvedTextLike(node.value) : isTextLike(node.value)) sink.push(node.value);
      return;
    }
    if (node.type === "TemplateLiteral" && node.expressions.length === 0) {
      collectStrings({ type: "Literal", value: node.quasis[0].value.cooked }, isResolved, depth, sink);
      return;
    }
    if (node.type === "ConditionalExpression") {
      collectStrings(node.consequent, isResolved, depth, sink);
      collectStrings(node.alternate, isResolved, depth, sink);
      return;
    }
    if (node.type === "LogicalExpression") {
      collectStrings(node.left, isResolved, depth, sink);
      collectStrings(node.right, isResolved, depth, sink);
      return;
    }
    if (node.type === "ArrayExpression") {
      for (const element of node.elements) collectStrings(element, isResolved, depth, sink);
      return;
    }
    if (node.type === "CallExpression" && node.callee.type === "Identifier" && node.callee.name === "textKey") {
      // a marker a translate call of this file reaches: that call tells the context
      markersReachedByTranslateCalls.add(node);
      collectStrings(node.arguments[0], false, depth, sink);
      return;
    }
    if (node.type === "MemberExpression" && node.computed) {
      collectStrings(node.object, isResolved, depth, sink);
      return;
    }
    if (node.type === "Identifier") {
      for (const declaration of declarationsByName.get(node.name) ?? []) collectStrings(declaration, true, depth + 1, sink);
      if (destructuredNames.has(node.name)) {
        for (const propertyValue of propertyValuesByName.get(node.name) ?? []) collectStrings(propertyValue, true, depth + 1, sink);
      }
    }
  };
  const readContexts = (node) => {
    const contexts = [];
    collectStrings(node, false, 0, contexts);
    return contexts;
  };
  // A call without a context argument (absent, `undefined`, `null`) asks for the key without a context. A context the
  // generator cannot resolve is neither: it adds no context and does not count as a use without one.
  const isAbsentContext = (contextNode) =>
    !contextNode || (contextNode.type === "Identifier" && contextNode.name === "undefined") || (contextNode.type === "Literal" && contextNode.value === null);
  const addKeys = (valueNode, contextNode) => {
    const keys = [];
    collectStrings(valueNode, false, 0, keys);
    const withoutContext = isAbsentContext(contextNode);
    const contexts = withoutContext ? [] : readContexts(contextNode);
    for (const key of keys) found.push({ key, contexts, withoutContext });
  };

  walk(ast, (node) => {
    if (node.type !== "CallExpression") return;
    const { callee } = node;
    if (callee.type === "Identifier" && adminUiTextFunctions.has(callee.name)) {
      // `t(key, { context })` and `m(key, { context })` of the admin UI.
      addKeys(node.arguments[0], readJsxProps(node.arguments[1]).get("context"));
      return;
    }
    const isTranslateCall =
      (callee.type === "Identifier" && TRANSLATE_FUNCTIONS.has(callee.name)) ||
      (callee.type === "MemberExpression" && !callee.computed && callee.property?.name === "translate");
    if (isTranslateCall) {
      // `useTranslatedText(text, translate, replacements, context)`; the others take `(key, replacements, context)`.
      const contextArgument = callee.type === "Identifier" && callee.name === "useTranslatedText" ? node.arguments[3] : node.arguments[2];
      // the marker `textKey(…)` alone is read after this walk (below)
      if (callee.type === "Identifier" && callee.name === "textKey") return;
      addKeys(node.arguments[0], contextArgument);
      return;
    }
    if (callee.type !== "Identifier" || callee.name !== JSX_FACTORY) return;
    const [componentNode, propsNode, ...childNodes] = node.arguments;
    if (componentNode?.type !== "Identifier") return;
    const props = readJsxProps(propsNode);
    if (props.get("translate")?.type === "Literal" && props.get("translate").value === false) return;
    if (CHILD_TRANSLATING_COMPONENTS.has(componentNode.name)) {
      for (const childNode of childNodes) addKeys(childNode, props.get("context"));
    }
    for (const propName of PROP_TRANSLATING_COMPONENTS[componentNode.name] ?? []) {
      if (props.has(propName)) addKeys(props.get(propName), props.get("context"));
    }
  });
  // A marker no translate call of this file reaches names a key that a call elsewhere translates (a table of labels
  // another file reads, a helper's argument), where the generator cannot follow it: the marker's second argument is the
  // context of that call, none = the key is asked without a context. Counting such a marker as no use at all lost the
  // plain key of every text that another file also asks with a context.
  walk(ast, (node) => {
    if (node.type !== "CallExpression" || node.callee.type !== "Identifier" || node.callee.name !== "textKey") return;
    if (markersReachedByTranslateCalls.has(node)) return;
    addKeys(node.arguments[0], node.arguments[1]);
  });
  return found;
};

const readPlaceholders = (key) => [...new Set([...key.matchAll(/%([A-Za-z0-9_]+)%/g)].map((match) => match[1]))].sort();

const readEnglishPluralTexts = (sourceDir) => {
  const file = path.join(sourceDir, "provider", "english-plural-texts.json");
  return fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, "utf-8")) : {};
};

const readTranslatorHints = (sourceDir) => {
  const file = path.join(sourceDir, "provider", "i18n-hints.json");
  return fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, "utf-8")) : {};
};

/** The translator notes that name a key the manifest does not hold (an empty list when every note has its key). */
export const findTranslatorHintProblems = (manifest, translatorHints) => {
  const manifestKeys = new Set(manifest.keys.map((entry) => entry.key));
  return Object.keys(translatorHints)
    .filter((key) => !manifestKeys.has(key))
    .map((key) => `the translator hint of "${key}" names a key the sources do not translate`);
};

const readKeysAllowedWithoutHint = () => (fs.existsSync(KEYS_WITHOUT_HINT_FILE) ? JSON.parse(fs.readFileSync(KEYS_WITHOUT_HINT_FILE, "utf-8")) : []);

/** The keys of the list of keys without a note that still have none: the list as `--write` keeps it (never a new key). */
export const pruneKeysAllowedWithoutHint = (manifest, keysAllowedWithoutHint) => {
  const keysWithoutHint = new Set(manifest.keys.filter((entry) => !entry.hint).map((entry) => entry.key));
  return [...new Set(keysAllowedWithoutHint)].filter((key) => keysWithoutHint.has(key)).sort((first, second) => (first < second ? -1 : first > second ? 1 : 0));
};

/** The keys without a translator note that the list of old keys does not hold (an empty list when every new key has one). */
export const findMissingTranslatorHintProblems = (manifest, keysAllowedWithoutHint) => {
  const allowedKeys = new Set(keysAllowedWithoutHint);
  return manifest.keys
    .filter((entry) => !entry.hint && !allowedKeys.has(entry.key))
    .map((entry) => `"${entry.key}" has no translator hint: add one to src/provider/i18n-hints.json (where it shows, what it means)`);
};

/** The longest key a host stores as an app translation: the key column of its translations holds 255 characters. */
export const MAXIMUM_KEY_LENGTH = 255;

/** Markup in a key (`<id>`, `<b>`, `</p>`): a host's import into its translations strips it, the key arrives changed. */
export const MARKUP_IN_KEY_PATTERN = /<[A-Za-z!/][^<>]*>/;

/** The keys a host cannot store as app translation keys: longer than 255 characters, or holding markup. */
export const findUnstorableKeyProblems = (manifest) =>
  manifest.keys.flatMap((entry) => [
    ...([...entry.key].length > MAXIMUM_KEY_LENGTH
      ? [`"${entry.key}" is longer than ${MAXIMUM_KEY_LENGTH} characters (${[...entry.key].length}): a host cannot store it as a translation key, shorten it`]
      : []),
    ...(MARKUP_IN_KEY_PATTERN.test(entry.key)
      ? [`"${entry.key}" holds markup, which a host's import strips: write ID or a %placeholder% instead`]
      : []),
  ]);

export const serializeKeysAllowedWithoutHint = (keys) => `${JSON.stringify(keys, null, 2)}\n`;

/** What is wrong with the English plurals against the manifest's keys (an empty list when nothing is). */
export const findEnglishPluralProblems = (manifest, pluralTexts) => {
  const problems = [];
  const entriesByKey = new Map(manifest.keys.map((entry) => [entry.key, entry]));
  for (const [key, plural] of Object.entries(pluralTexts)) {
    if (!entriesByKey.has(key)) problems.push(`the plural of "${key}" names a key the sources do not translate`);
    else if (readPlaceholders(plural).join(",") !== readPlaceholders(key).join(",")) {
      problems.push(`the plural "${plural}" has other placeholders than its key "${key}"`);
    }
  }
  for (const entry of manifest.keys) {
    if (entry.contexts.includes("one") && entry.contexts.includes("other") && !Object.hasOwn(pluralTexts, entry.key)) {
      problems.push(`"${entry.key}" is asked in "one" and "other" but has no English plural in src/provider/english-plural-texts.json`);
    }
  }
  return problems;
};

/** The manifest the sources give: one entry per key, sorted by key. */
export const buildI18nKeysManifest = async (sourceDir = path.join(packageDir, "src")) => {
  const pluralTexts = readEnglishPluralTexts(sourceDir);
  const translatorHints = readTranslatorHints(sourceDir);
  const entriesByKey = new Map();
  for (const file of readSourceFiles(sourceDir)) {
    const code = fs.readFileSync(path.join(sourceDir, file), "utf-8");
    if (!/translate|textKey|<[A-Z]/.test(code) && !code.includes(ADMIN_UI_I18N_MODULE)) continue;
    const transformed = await transformWithEsbuild(code, file, {
      loader: file.endsWith(".tsx") ? "tsx" : "ts",
      jsx: "transform",
      jsxFactory: JSX_FACTORY,
      jsxFragment: `${JSX_FACTORY}Fragment`,
      target: "es2022",
      sourcemap: false,
      tsconfigRaw: { compilerOptions: { jsx: "react", jsxFactory: JSX_FACTORY } },
    });
    const ast = parseAst(transformed.code);
    for (const { key, contexts, withoutContext } of extractKeysOfFile(ast)) {
      const entry = entriesByKey.get(key) ?? { contexts: new Set(), withoutContext: false, usedIn: new Set() };
      for (const context of contexts) entry.contexts.add(context);
      if (withoutContext) entry.withoutContext = true;
      entry.usedIn.add(`src/${file}`);
      entriesByKey.set(key, entry);
    }
  }
  const keys = [...entriesByKey.entries()]
    .sort(([firstKey], [secondKey]) => (firstKey < secondKey ? -1 : firstKey > secondKey ? 1 : 0))
    .map(([key, entry]) => ({
      key,
      defaultText: key,
      ...(entry.contexts.has("other") || Object.hasOwn(pluralTexts, key) ? { defaultTextOther: pluralTexts[key] ?? key } : {}),
      placeholders: readPlaceholders(key),
      // a key asked with a context AND without one lists the use without as the empty context `""` (first); a key asked
      // only without a context keeps `contexts: []`
      contexts: entry.contexts.size > 0 && entry.withoutContext ? ["", ...[...entry.contexts].sort()] : [...entry.contexts].sort(),
      usedIn: [...entry.usedIn].sort(),
      ...(Object.hasOwn(translatorHints, key) ? { hint: translatorHints[key] } : {}),
    }));
  return { keys };
};

export const serializeI18nKeysManifest = (manifest) => `${JSON.stringify(manifest, null, 2)}\n`;

const isRunDirectly = process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url);
if (isRunDirectly) {
  const manifest = await buildI18nKeysManifest();
  const pluralProblems = [
    ...findEnglishPluralProblems(manifest, readEnglishPluralTexts(path.join(packageDir, "src"))),
    ...findTranslatorHintProblems(manifest, readTranslatorHints(path.join(packageDir, "src"))),
    ...findMissingTranslatorHintProblems(manifest, readKeysAllowedWithoutHint()),
    ...findUnstorableKeyProblems(manifest),
  ];
  if (pluralProblems.length > 0) {
    for (const problem of pluralProblems) console.error(problem);
    process.exit(1);
  }
  const manifestText = serializeI18nKeysManifest(manifest);
  const keysWithoutHintText = serializeKeysAllowedWithoutHint(pruneKeysAllowedWithoutHint(manifest, readKeysAllowedWithoutHint()));
  if (process.argv.includes("--write")) {
    fs.writeFileSync(I18N_KEYS_FILE, manifestText);
    if (fs.existsSync(KEYS_WITHOUT_HINT_FILE)) fs.writeFileSync(KEYS_WITHOUT_HINT_FILE, keysWithoutHintText);
    console.log(`wrote ${path.relative(packageDir, I18N_KEYS_FILE)} (${JSON.parse(manifestText).keys.length} keys)`);
  } else if (process.argv.includes("--check")) {
    const committedText = fs.existsSync(I18N_KEYS_FILE) ? fs.readFileSync(I18N_KEYS_FILE, "utf-8") : "";
    if (committedText !== manifestText) {
      console.error(`${path.relative(packageDir, I18N_KEYS_FILE)} is stale: run \`pnpm i18n-keys\` and commit the result`);
      process.exit(1);
    }
    if (fs.existsSync(KEYS_WITHOUT_HINT_FILE) && fs.readFileSync(KEYS_WITHOUT_HINT_FILE, "utf-8") !== keysWithoutHintText) {
      console.error(`${path.relative(packageDir, KEYS_WITHOUT_HINT_FILE)} lists keys that now have a hint or are gone: run \`pnpm i18n-keys\` and commit the result`);
      process.exit(1);
    }
    console.log(`ok      ${path.relative(packageDir, I18N_KEYS_FILE)} is fresh (${JSON.parse(manifestText).keys.length} keys)`);
  } else {
    process.stdout.write(manifestText);
  }
}
