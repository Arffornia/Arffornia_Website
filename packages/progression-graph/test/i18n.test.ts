import { test } from 'node:test';
import assert from 'node:assert/strict';
import { translator } from '../src/i18n.ts';

test('a crafting-locked unlock opens with its milestone, not with the stage', () => {
  assert.match(translator('en').t('gate_crafting'), /milestone/);
  assert.doesNotMatch(translator('en').t('gate_crafting'), /stage/);
});

test('in French, a crafting-locked unlock opens with its jalon, not with the palier', () => {
  assert.match(translator('fr').t('gate_crafting'), /jalon/);
  assert.doesNotMatch(translator('fr').t('gate_crafting'), /palier/);
});
