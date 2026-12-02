import { test } from 'node:test';
import assert from 'node:assert/strict';
import { graphTags, graphsTagged, rowOrder } from '../src/tags.ts';
import type { Graph, Snapshot } from '../src/types.ts';
import { milestone, snapshot } from './fixtures.ts';

const graphs: Graph[] = [
  { key: 'mekanism', name: { en: 'Mekanism' }, branch: 'tech', tags: ['tech', 'power'] },
  { key: 'botania', name: { en: 'Botania' }, branch: 'magic', tags: ['magic', 'farming'] },
  { key: 'create', name: { en: 'Create' }, branch: 'tech', tags: ['tech'] },
  { key: 'arffornia', name: { en: 'Arffornia' }, branch: 'neutral' },
];

test('tags are listed most used first, then by name', () => {
  assert.deepEqual(graphTags(graphs).map((t) => `${t.tag}:${t.count}`), ['tech:2', 'farming:1', 'magic:1', 'power:1']);
});

test('a tag selects only the graphs that carry it', () => {
  assert.deepEqual(graphsTagged(graphs, 'tech'), ['mekanism', 'create']);
});

test('graphs without tags give no tag chips', () => {
  assert.deepEqual(graphTags([graphs[3]]), []);
});

function tree(entries: [graph: Graph, stage: number][]): Snapshot {
  const s = snapshot(entries.map(([g, stage]) => milestone('m', stage, [], g.key)), entries.map(([g]) => g.key));
  return { ...s, graphs: entries.map(([g]) => g) };
}

test('rows start with the tutorial even when another graph also opens at stage 1', () => {
  const tutorial: Graph = { key: 'tutorial', name: { en: 'Tutorial' }, branch: 'neutral' };

  const order = rowOrder(tree([[graphs[2], 1], [tutorial, 1]]));

  assert.deepEqual(order, ['tutorial', 'create']);
});

test('rows are ordered by the stage their graph opens at before anything else', () => {
  const order = rowOrder(tree([[graphs[0], 3], [graphs[1], 2], [graphs[2], 5]]));

  assert.deepEqual(order, ['botania', 'mekanism', 'create']);
});

test('rows opening at the same stage are grouped by their most used tag, magic graphs together', () => {
  const ars: Graph = { key: 'ars', name: { en: 'Ars' }, branch: 'magic', tags: ['tech', 'magic'] };
  const farm: Graph = { key: 'farm', name: { en: 'Farm' }, branch: 'tech', tags: ['farming'] };

  const order = rowOrder(tree([[farm, 2], [graphs[1], 2], [ars, 2], [graphs[2], 2], [graphs[0], 2]]));

  assert.deepEqual(order, ['create', 'mekanism', 'farm', 'ars', 'botania']);
});
