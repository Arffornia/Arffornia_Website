import { test } from 'node:test';
import assert from 'node:assert/strict';
import { graphTags, graphsTagged } from '../src/tags.ts';
import type { Graph } from '../src/types.ts';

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
