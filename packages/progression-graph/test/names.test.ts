import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { NAME_LINE, nameLines } from '../src/names.ts';
import type { GraphLayout } from '../src/types.ts';

const { layout } = JSON.parse(readFileSync(new URL('../../../public/progression-fixture/model.json', import.meta.url), 'utf8')) as { layout: GraphLayout };

test('a short name stays on one line', () => {
  assert.deepEqual(nameLines('Tutoriel'), ['Tutoriel']);
});

test('a long name takes two even lines and loses no word', () => {
  assert.deepEqual(nameLines('Applied Energistics 2'), ['Applied', 'Energistics 2']);
  assert.deepEqual(nameLines('Just Dire Things'), ['Just Dire', 'Things']);
});

test('a long name of one word is not cut', () => {
  assert.deepEqual(nameLines('PneumaticCraft'), ['PneumaticCraft']);
});

test('two lines fit in the shortest row', () => {
  const shortest = Math.min(...Object.values(layout.graphs).map((g) => g.height).filter((h) => h > 0));

  assert.ok(2 * NAME_LINE < shortest);
});

test('no link of a row passes left of its first milestone, where the name is', () => {
  const behind = Object.entries(layout.graphs).filter(([, g]) => {
    const first = Math.min(...Object.values(g.nodes).map((n) => n.x));
    return g.edges.some((e) => e.points.some((p) => p.x < first));
  });

  assert.deepEqual(behind.map(([key]) => key), []);
});
