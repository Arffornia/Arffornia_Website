import type { Graph } from './types.ts';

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
