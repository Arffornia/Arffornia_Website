/**
 * The id-keyed manifest of the item-icons bucket (`{format, items: {"ns:path": hash}}`, scripts/icons/README.md),
 * served by the bucket in api mode and by public/progression-fixture/icons in fixture mode.
 */
export type IconIndex = { format: number; items: Record<string, string> };

export function iconResolver(index: IconIndex, base: string): (item: string) => string | null {
  return (item) => {
    const hash = index.items[item];
    // No render (not exported yet, or a model the exporter cannot draw): the viewer tries the milestone's next
    // item, then draws its own fallback. The bucket's blank _fallback.png would only show an empty tile.
    if (!hash) return null;
    const [ns, path] = item.split(':', 2);
    return `${base}${encodeURIComponent(ns)}/${path.split('/').map(encodeURIComponent).join('/')}.png?v=${hash}`;
  };
}
