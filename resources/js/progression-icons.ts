/**
 * The id-keyed manifest of the item-icons bucket (`{format, items: {"ns:path": hash}}`, scripts/icons/README.md),
 * served by the bucket in api mode and by public/progression-fixture/icons in fixture mode.
 */
export type IconIndex = { format: number; items: Record<string, string> };

export function iconResolver(index: IconIndex, base: string): (item: string) => string {
  return (item) => {
    const hash = index.items[item];
    // The bucket's placeholder, as the contract says, for ids the last export does not have yet.
    if (!hash) return `${base}_fallback.png`;
    const [ns, path] = item.split(':', 2);
    return `${base}${encodeURIComponent(ns)}/${path.split('/').map(encodeURIComponent).join('/')}.png?v=${hash}`;
  };
}
