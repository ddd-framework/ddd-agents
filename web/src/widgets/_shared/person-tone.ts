/** How many tones the initials of people take (`--agents-chart-01` … `--agents-chart-08`). */
export const PERSON_TONE_COUNT = 8;

/**
 * The tone (1 … {@link PERSON_TONE_COUNT}) of a person's initials, from what names them (an address, else the name):
 * the same person always gets the same tone, in every widget. Styled by the `person-tones` mixin (`data-tone`).
 */
export const readPersonTone = (personKey: string): number => {
  let hash = 0;
  for (const character of personKey.trim().toLowerCase()) {
    hash = (hash * 31 + (character.codePointAt(0) ?? 0)) >>> 0;
  }
  return (hash % PERSON_TONE_COUNT) + 1;
};
