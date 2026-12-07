import { type AgentsEnvironment, getAgentsEnvironment, setAgentsEnvironment } from "../../provider/environment";

/** Translates every text as `[t] <text>` with its placeholders filled: a spec sees that a text went through the host's texts. */
export const installMarkingTexts = (): (() => void) => {
  const environmentBefore: AgentsEnvironment = getAgentsEnvironment();
  setAgentsEnvironment({
    texts: {
      translate: (key, replacements) =>
        `[t] ${Object.entries(replacements ?? {}).reduce((text, [name, value]) => text.split(`%${name}%`).join(String(value)), key)}`,
    },
    ownerSettings: { locale: "en-US" },
  });
  return () => setAgentsEnvironment(environmentBefore);
};
