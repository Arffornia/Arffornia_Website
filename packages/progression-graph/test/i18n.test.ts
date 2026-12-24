import { test } from 'node:test';
import assert from 'node:assert/strict';
import { translator } from '../src/i18n.ts';

test('a crafting-locked unlock opens with its milestone, not with the stage', () => {
  assert.match(translator('en').t('gate_crafting'), /milestone/);
  assert.doesNotMatch(translator('en').t('gate_crafting'), /stage/);
});

test('in French, a crafting-locked unlock opens with its jalon, not with the étape', () => {
  assert.match(translator('fr').t('gate_crafting'), /jalon/);
  assert.doesNotMatch(translator('fr').t('gate_crafting'), /étape/);
});

test('a big count is shortened without ever rounding an unfinished delivery up', () => {
  const en = translator('en');

  assert.deepEqual([999, 8000, 9_999, 24_999, 274_999, 1_250_000].map(en.shortNumber), ['999', '8k', '9.9k', '24k', '274k', '1.2M']);
});

test('in French, a shortened count uses the decimal comma', () => {
  assert.equal(translator('fr').shortNumber(8_250), '8,2k');
});

test('one milestone left is written in the singular', () => {
  assert.equal(translator('fr').t('path_left_one'), '1 jalon à faire avant celui-ci');
  assert.equal(translator('en').t('path_left_one'), '1 milestone to do before this one');
});

test('the goal says where its items go', () => {
  assert.match(translator('fr').t('validate_deliver'), /ascenseur spatial/);
  assert.match(translator('en').t('validate_deliver'), /Space Elevator/);
});
