import assert from 'node:assert/strict';
import { test } from 'node:test';
import { targetNote, type TargetSituation } from '../progression-target.ts';

const idle: TargetSituation = { pending: null, answered: null, target: null, inTour: false, enabled: true };
const set = { key: 'first', milestone: 'first' };
const clear = { key: 'first', milestone: null };

test('while a goal is being sent, the player is told to wait and what comes next', () => {
  assert.equal(targetNote('first', { ...idle, pending: set, enabled: false }), 'target_pending_next');
});

test('clearing a goal does not announce that one will be set', () => {
  assert.equal(targetNote('first', { ...idle, pending: clear, target: 'first', enabled: false }), null);
});

test('a goal that was set says how to go back to the game', () => {
  assert.equal(targetNote('first', { ...idle, answered: { ...set, accepted: true }, target: 'first' }), 'target_set_next');
});

test('a refused goal says what to try', () => {
  assert.equal(targetNote('first', { ...idle, answered: { ...set, accepted: false } }), 'target_refused');
});

test('a goal set after the game gave up waiting does not ask to click again, which would clear it', () => {
  assert.equal(targetNote('first', { ...idle, answered: { ...set, accepted: false }, target: 'first' }), 'target_set_next');
});

test('a refusal never asks to click a button that does not answer', () => {
  assert.equal(targetNote('first', { ...idle, answered: { ...set, accepted: false }, enabled: false }), null);
});

test('a goal the team finished meanwhile is no longer announced as the target', () => {
  assert.equal(targetNote('first', { ...idle, answered: { ...set, accepted: true }, target: 'first', enabled: false }), null);
});

test('another milestone shows no note', () => {
  assert.equal(targetNote('second', { ...idle, answered: { ...set, accepted: false } }), null);
});
