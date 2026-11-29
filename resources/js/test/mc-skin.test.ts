import assert from 'node:assert/strict';
import { test } from 'node:test';
import { skinTraits } from '../mc-skin.ts';

const opaque = () => 255;
const slimArms = (x: number, y: number) => (x >= 54 && x < 56 && y >= 20 && y < 32 ? 0 : 255);

test('a 64x64 skin with four-pixel arms is a classic modern skin', () => {
  assert.deepEqual(skinTraits(64, 64, opaque), { legacy: false, slim: false, hat: true });
});

test('a skin with an empty strip after the right arm has slim arms', () => {
  assert.equal(skinTraits(64, 64, slimArms).slim, true);
});

test('a 64x32 skin with an opaque hat area is drawn without a hat', () => {
  assert.deepEqual(skinTraits(64, 32, opaque), { legacy: true, slim: false, hat: false });
});

test('a 64x32 skin keeps a hat that has transparent pixels', () => {
  assert.equal(skinTraits(64, 32, (x, y) => (x === 40 && y === 4 ? 0 : 255)).hat, true);
});

test('high resolution skins are read at their own scale', () => {
  assert.equal(skinTraits(128, 128, (x, y) => (x >= 108 && x < 112 && y >= 40 && y < 64 ? 0 : 255)).slim, true);
});
