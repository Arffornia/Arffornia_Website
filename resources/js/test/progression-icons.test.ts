import assert from 'node:assert/strict';
import { test } from 'node:test';
import { readFileSync } from 'node:fs';
import { gunzipSync } from 'node:zlib';
import { graphIcon, milestoneIcon } from '../../../packages/progression-graph/src/icons.ts';
import type { Snapshot } from '../../../packages/progression-graph/src/types.ts';
import { iconResolver, type IconIndex } from '../progression-icons.ts';

const icon = iconResolver({ format: 1, items: { 'mekanism:crusher': 'abc123', 'ae2:facade/stone': 'def456' } }, '/icons/128/');

test('an item in the manifest resolves to its versioned icon', () => {
  assert.equal(icon('mekanism:crusher'), '/icons/128/mekanism/crusher.png?v=abc123');
});

test('every path segment of an item id is encoded on its own', () => {
  assert.equal(icon('ae2:facade/stone'), '/icons/128/ae2/facade/stone.png?v=def456');
});

test('an item missing from the manifest has no icon, so the viewer can try another item', () => {
  assert.equal(icon('newmod:unexported'), null);
});

// The generator's snapshot with the staging icon manifest restricted to the items it names. Two items
// have no render there (the exporter cannot draw them): their milestones must still get a tile.
const fixtures = new URL('../../../tests/fixtures/progression/', import.meta.url);
const generated = JSON.parse(gunzipSync(readFileSync(new URL('generated-snapshot.json.gz', fixtures))).toString()) as Snapshot;
const stagingIcons = JSON.parse(readFileSync(new URL('generated-snapshot-icons.json', fixtures), 'utf8')) as IconIndex;
const staging = iconResolver(stagingIcons, '/icons/128/');

test('every milestone of a generated snapshot gets a rendered icon', () => {
  const blank = generated.milestones.filter((m) => !milestoneIcon(m, staging)).map((m) => m.key);

  // The viewer draws the title's initials for these: no render exists for any item they name.
  assert.deepEqual(blank, ['rftoolsutility/advanced_charged_porter']);
});

test('a milestone whose unlocked item has no render shows the item it asks for', () => {
  const variable = generated.milestones.find((m) => m.key === 'integrateddynamics/variable')!;

  assert.match(milestoneIcon(variable, staging)!, /integrateddynamics\/crystalized_menril_chunk\.png/);
});

test('every graph of a generated snapshot gets a row icon, or none rather than a blank tile', () => {
  const missing = generated.graphs.filter((g) => !graphIcon(g, generated.milestones, staging)).map((g) => g.key);

  assert.deepEqual(missing, ['rftoolsutility']);
});
