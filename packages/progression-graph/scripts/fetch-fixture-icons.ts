// Copies the 36 px item icons the fixture tree needs from a host that serves the item-icons contract
// (scripts/icons/README.md), so the fixture viewer works offline and in CI.
// Usage: node packages/progression-graph/scripts/fetch-fixture-icons.ts <host, e.g. https://staging.arffornia.com> public/progression-fixture
import { mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve, sep } from 'node:path';
import type { Snapshot } from '../src/types.ts';

const [host, outDir] = process.argv.slice(2);
if (!host || !outDir) {
  console.error('usage: fetch-fixture-icons.ts <host> <fixture dir>');
  process.exit(2);
}

const model = JSON.parse(readFileSync(join(outDir, 'model.json'), 'utf8')) as Snapshot;
const items = new Set<string>();
for (const g of model.graphs) if (g.icon_item) items.add(g.icon_item);
for (const m of model.milestones) {
  for (const u of m.unlocks) items.add(u.item);
  if (m.validation?.type === 'deliver') for (const d of m.validation.items) items.add(d.item);
}

const manifest = (await (await fetch(`${host}/icons/manifest.json`)).json()) as { items: Record<string, string> };
const iconDir = join(outDir, 'icons');
rmSync(iconDir, { recursive: true, force: true });

async function copy(path: string) {
  const response = await fetch(`${host}/icons/36/${path}`);
  if (!response.ok) throw new Error(`${path}: ${response.status}`);
  const file = resolve(iconDir, decodeURIComponent(path));
  if (!file.startsWith(resolve(iconDir) + sep)) throw new Error(`${path}: outside ${iconDir}`);
  mkdirSync(dirname(file), { recursive: true });
  writeFileSync(file, Buffer.from(await response.arrayBuffer()));
}

const index: Record<string, string> = {};
const missing: string[] = [];
for (const item of [...items].sort()) {
  const hash = manifest.items[item];
  if (!hash) {
    missing.push(item);
    continue;
  }
  const [ns, path] = item.split(':', 2);
  await copy(`${encodeURIComponent(ns)}/${path.split('/').map(encodeURIComponent).join('/')}.png`);
  index[item] = hash;
}
await copy('_fallback.png');

writeFileSync(join(outDir, 'icons.json'), JSON.stringify({ format: 1, items: index }));
console.log(`${Object.keys(index).length} icons, ${missing.length} not in the manifest${missing.length ? `: ${missing.join(', ')}` : ''}`);
