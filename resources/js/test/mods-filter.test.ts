import assert from 'node:assert/strict';
import { test } from 'node:test';
import { matchesMod } from '../mods-filter.ts';

const create = { name: 'Create', description: 'Engrenages, tapis et machines cinétiques', tags: ['tech', 'power'] };

test('an empty query and no tag show every mod', () => {
  assert.equal(matchesMod(create, '  ', null), true);
});

test('a tag hides the mods that do not carry it', () => {
  assert.equal(matchesMod(create, '', 'magic'), false);
});

test('every word of the query must match, ignoring case and accents', () => {
  assert.equal(matchesMod(create, 'CINETIQUES create', null), true);
});

test('a word found nowhere hides the mod', () => {
  assert.equal(matchesMod(create, 'create spells', 'tech'), false);
});
