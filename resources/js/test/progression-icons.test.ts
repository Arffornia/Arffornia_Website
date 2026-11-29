import assert from 'node:assert/strict';
import { test } from 'node:test';
import { iconResolver } from '../progression-icons.ts';

const icon = iconResolver({ format: 1, items: { 'mekanism:crusher': 'abc123', 'ae2:facade/stone': 'def456' } }, '/icons/128/');

test('an item in the manifest resolves to its versioned icon', () => {
  assert.equal(icon('mekanism:crusher'), '/icons/128/mekanism/crusher.png?v=abc123');
});

test('every path segment of an item id is encoded on its own', () => {
  assert.equal(icon('ae2:facade/stone'), '/icons/128/ae2/facade/stone.png?v=def456');
});

test('an item missing from the manifest falls back to the bucket placeholder', () => {
  assert.equal(icon('newmod:unexported'), '/icons/128/_fallback.png');
});
