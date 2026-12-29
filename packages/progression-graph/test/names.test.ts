import { test } from 'node:test';
import assert from 'node:assert/strict';
import { nameColumn, nameSize, placeNames } from '../src/names.ts';

const area = { top: 30, bottom: 830 };

test('a name sits in the middle of its lanes', () => {
  assert.deepEqual(placeNames([{ top: 100, bottom: 500, height: 30 }], area), [300]);
});

test('a name follows the part of its lanes in view', () => {
  assert.deepEqual(placeNames([{ top: -2000, bottom: 430, height: 30 }], area), [230]);
});

test('a name never leaves its own lanes', () => {
  assert.deepEqual(placeNames([{ top: -400, bottom: 40, height: 30 }], area), [25]);
});

test('lanes out of view have no name on screen', () => {
  assert.deepEqual(placeNames([{ top: -400, bottom: 10, height: 30 }, { top: 900, bottom: 1200, height: 30 }], area), [null, null]);
});

test('names of rows thinner than them do not overlap and stay in view', () => {
  const rows = Array.from({ length: 20 }, (_, i) => ({ top: 700 + i * 6, bottom: 706 + i * 6, height: 16 }));

  const centres = placeNames(rows, area) as number[];

  for (let i = 1; i < centres.length; i++) assert.ok(centres[i] - centres[i - 1] >= 16 - 1e-6);
  assert.ok(centres.at(-1)! + 8 <= area.bottom + 1e-6);
});

test('a name grows with its lanes and stays readable when they are tiny', () => {
  assert.equal(nameSize(4, 1600), 15);
  assert.equal(nameSize(600, 1600), 28);
  assert.ok(nameSize(50, 1600) > 15 && nameSize(50, 1600) < 28);
});

test('a phone keeps most of its width for the map', () => {
  assert.ok(nameColumn(360) < 360 / 4);
});
