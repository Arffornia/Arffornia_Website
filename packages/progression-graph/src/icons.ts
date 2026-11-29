import type { Graph, Milestone } from './types.ts';

export type IconOf = (item: string) => string | null;

/** A milestone's tile: its first unlocked item that has a render, else the first delivered item that has one. */
export function milestoneIcon(m: Milestone, iconOf: IconOf): string | null {
  const delivered = m.validation?.type === 'deliver' ? m.validation.items.map((d) => d.item) : [];
  for (const item of [...m.unlocks.map((u) => u.item), ...delivered]) {
    const src = iconOf(item);
    if (src) return src;
  }
  return null;
}

/** A graph's row icon. The old editor gave every graph the grass block: then its earliest milestone's icon. */
export function graphIcon(g: Graph, milestones: Milestone[], iconOf: IconOf): string | null {
  const own = g.icon_item && g.icon_item !== 'minecraft:grass_block' ? iconOf(g.icon_item) : null;
  if (own) return own;
  for (const m of milestones.filter((x) => x.graph === g.key).sort((a, b) => a.stage - b.stage)) {
    const src = milestoneIcon(m, iconOf);
    if (src) return src;
  }
  return null;
}
