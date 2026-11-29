import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createScrollSpeed, parseCount, staggerDelay } from '../home-motion-core.ts';

const VIEWPORT = 900;

test('reading with a mouse wheel, ten notches of 100 px a second, is not a fast scroll', () => {
  const speed = createScrollSpeed();
  speed.reset(0);
  const fast = Array.from({ length: 20 }, (_, i) => speed.sample(i * 100, (i + 1) * 100, VIEWPORT));

  assert.deepEqual(fast.filter(Boolean), []);
});

test('a held wheel, 240 px every 16 ms, is a fast scroll', () => {
  const speed = createScrollSpeed();
  speed.reset(0);
  const fast = Array.from({ length: 20 }, (_, i) => speed.sample(i * 16, (i + 1) * 240, VIEWPORT));

  assert.equal(fast.at(-1), true);
});

test('a jump of more than a screen and a fifth is a fast scroll at once', () => {
  const speed = createScrollSpeed();
  speed.reset(0);

  assert.equal(speed.sample(0, 1200, VIEWPORT), true);
});

test('a long row squeezes its stagger so the last card still starts within the budget', () => {
  const delays = Array.from({ length: 7 }, (_, i) => staggerDelay(i, 7, 85, 300, 1000, 590));

  assert.deepEqual(delays, [0, 50, 100, 150, 200, 250, 300]);
});

test('a long entrance starts early enough to end within the section budget', () => {
  assert.equal(staggerDelay(3, 4, 85, 300, 1000, 820), 180);
});

test('a stat counts up in the locale format and keeps its exact final text', () => {
  const count = parseCount('1 234', 'fr');

  assert.equal(count?.format(count.target), '1 234');
});

test('values that are not plain counts, such as a dash or 1, do not count up', () => {
  assert.deepEqual([parseCount('–', 'en'), parseCount('1', 'en'), parseCount('2.5', 'en')], [null, null, null]);
});
