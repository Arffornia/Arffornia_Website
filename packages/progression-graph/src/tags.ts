import type { Graph, Snapshot } from './types.ts';

export interface TagCount {
  tag: string;
  count: number;
}

/** The mod tags the graphs carry, most used first, then by name. */
export function graphTags(graphs: Graph[]): TagCount[] {
  const counts = new Map<string, number>();
  for (const g of graphs) for (const tag of g.tags ?? []) counts.set(tag, (counts.get(tag) ?? 0) + 1);
  return [...counts].map(([tag, count]) => ({ tag, count })).sort((a, b) => b.count - a.count || a.tag.localeCompare(b.tag));
}

export function graphsTagged(graphs: Graph[], tag: string): string[] {
  return graphs.filter((g) => g.tags?.includes(tag)).map((g) => g.key);
}

/** The tag a graph is grouped under: magic for the magic branch, else its most used tag. */
function groupTag(g: Graph, rank: Map<string, number>): string | null {
  if (g.branch === 'magic') return 'magic';
  const tags = (g.tags ?? []).filter((t) => rank.has(t)).sort((a, b) => rank.get(a)! - rank.get(b)!);
  return tags[0] ?? null;
}

/**
 * Row order: the tutorial, then by the stage a graph starts at, then by tag group (most used tag first),
 * then by name, so the first screen holds what a new player can do. Graphs without milestones come last.
 */
export function rowOrder(snapshot: Snapshot): string[] {
  const entry = new Map<string, number>();
  for (const m of snapshot.milestones) entry.set(m.graph, Math.min(entry.get(m.graph) ?? Infinity, m.stage));
  const rank = new Map(graphTags(snapshot.graphs).map((t, i) => [t.tag, i]));
  const groupRank = (g: Graph) => {
    const tag = groupTag(g, rank);
    return tag === null ? Infinity : (rank.get(tag) ?? Infinity);
  };
  const name = (g: Graph) => g.name.en.toLowerCase();
  return [...snapshot.graphs]
    .sort((a, b) =>
      Number(b.key === 'tutorial') - Number(a.key === 'tutorial') ||
      (entry.get(a.key) ?? Infinity) - (entry.get(b.key) ?? Infinity) ||
      groupRank(a) - groupRank(b) ||
      name(a).localeCompare(name(b)),
    )
    .map((g) => g.key);
}
