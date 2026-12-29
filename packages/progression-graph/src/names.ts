/** Mod names in the map, in the same units as the milestones: they pan and zoom with them. */

export const NAME_SIZE = 30;
export const NAME_LINE = 33;
/** Between a name and the tile of its row's first milestone: the milestone's caption is wider than the tile. */
export const NAME_GAP = 44;

const ONE_LINE = 12;

/** A long name on two lines as even as its words allow, never cut. */
export function nameLines(name: string): string[] {
  const words = name.split(/\s+/).filter(Boolean);
  if (name.length <= ONE_LINE || words.length < 2) return [words.join(' ')];
  const splits = words.slice(1).map((_, i) => [words.slice(0, i + 1).join(' '), words.slice(i + 1).join(' ')]);
  const longest = (lines: string[]) => Math.max(...lines.map((l) => l.length));
  return splits.reduce((best, split) => (longest(split) < longest(best) ? split : best));
}
