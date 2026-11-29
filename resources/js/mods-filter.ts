/** What the /mods page knows of a card to filter it. */
export interface ModEntry {
  name: string;
  description: string;
  tags: string[];
}

/** Lowercase, without accents, so "énergie" matches "energie". */
export function normalize(text: string): string {
  return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
}

/** A mod shows when it has the tag (or no tag is picked) and every word of the query is in its name, description or tags. */
export function matchesMod(mod: ModEntry, query: string, tag: string | null): boolean {
  if (tag !== null && !mod.tags.includes(tag)) return false;
  const words = normalize(query).split(/\s+/).filter(Boolean);
  if (words.length === 0) return true;
  const haystack = normalize([mod.name, mod.description, ...mod.tags].join(' '));
  return words.every((word) => haystack.includes(word));
}
