import assert from 'node:assert/strict';
import { test } from 'node:test';
import type { Snapshot } from '../../../packages/progression-graph/src/index.ts';
import { nodeStates } from '../../../packages/progression-graph/src/state.ts';
import { tourState, withTourGoals, type Tour } from '../progression-tour.ts';

const text = { en: 'x' };
const milestone = (key: string, requires: string[]) => ({
  key,
  graph: 'g',
  stage: 1,
  title: text,
  requires,
  validation: { type: 'deliver' as const, items: [{ item: 'create:andesite_alloy', count: 190 }] },
  unlocks: [{ item: 'create:water_wheel', gate_mode: 'crafting' as const }],
  source: 'manual' as const,
});
const snapshot: Snapshot = {
  schema_version: 1,
  version: 6,
  status: 'published',
  stages: [{ number: 1, name: text, threshold: 0.8, module: [] }],
  graphs: [{ key: 'g', name: text, branch: 'tech' }],
  milestones: [milestone('first', []), milestone('second', ['first'])],
};
const tour: Tour = { target: null, delivered: [], goals: [{ key: 'first', deliver: [{ item: 'create:andesite_alloy', count: 8 }], unlocks: ['create:hand_crank'] }] };

test('the tour goal is open even when the team has done it in its world', () => {
  assert.equal(nodeStates(withTourGoals(snapshot, tour), tourState(tour, snapshot)).get('first'), 'available');
});

test('a milestone that is no goal of the tour stays locked, even with nothing before it', () => {
  const free = { ...snapshot, milestones: [...snapshot.milestones, milestone('third', [])] };

  assert.equal(nodeStates(free, tourState(tour, free)).get('third'), 'locked');
});

test('a goal delivered in the tour is done there', () => {
  assert.equal(nodeStates(snapshot, tourState({ ...tour, delivered: ['first'] }, snapshot)).get('first'), 'done');
});

test('the tour goal drops the text about what the team unlocks with it', () => {
  const described = { ...snapshot, milestones: [{ ...snapshot.milestones[0], description: { en: 'Unlocks create:water_wheel.' } }] };

  assert.equal(withTourGoals(described, tour).milestones[0].description, undefined);
});

test('the tour goal shows the quantities and the unlock of the plot, and the published model stays untouched', () => {
  const shown = withTourGoals(snapshot, tour).milestones[0];

  assert.deepEqual(shown.validation, { type: 'deliver', items: [{ item: 'create:andesite_alloy', count: 8 }] });
  assert.deepEqual(shown.unlocks, [{ item: 'create:hand_crank', gate_mode: 'crafting' }]);
  assert.equal(snapshot.milestones[0].validation?.items[0].count, 190);
});
