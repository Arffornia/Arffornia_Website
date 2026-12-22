import { test } from 'node:test';
import assert from 'node:assert/strict';
import { translator } from '../src/i18n.ts';
import { readableDescription, stageHeading } from '../src/text.ts';

const nameOf = (item: string) => (item === 'create:water_wheel' ? 'Roue à eau' : item);

test('a description drops the closing list of raw item ids, which the panel already shows', () => {
  assert.equal(readableDescription("L'énergie par l'eau. Unlocks create:water_wheel, ae2:cell_component_1k.", nameOf), "L'énergie par l'eau.");
});

test('a raw item id inside a description reads as the item name', () => {
  assert.equal(readableDescription('Pose une create:water_wheel sur l’eau.', nameOf), 'Pose une Roue à eau sur l’eau.');
});

test('a description without item ids stays as written', () => {
  const written = 'Une usine : simple, 3:1 au départ.';

  assert.equal(readableDescription(written, nameOf), written);
});

test('a stage whose name only repeats its number is named once, in the player’s language', () => {
  assert.equal(stageHeading('Étape 1', 1, { en: 'Stage 1' }, 'Stage 1'), 'Étape 1');
});

test('a stage with its own name shows it', () => {
  assert.equal(stageHeading('Étape 2', 2, { en: 'Steam', fr: 'Vapeur' }, 'Vapeur'), 'Étape 2 · Vapeur');
});

test('the French graph says étape and ascenseur spatial, as the game does', () => {
  const fr = translator('fr');

  assert.equal(fr.t('stage', { n: 1 }), 'Étape 1');
  assert.equal(fr.t('elevator'), 'Ascenseur spatial');
});

test('the French name of the tutorial graph is French even when the model only has the English one', () => {
  assert.equal(translator('fr').graph({ key: 'tutorial', name: { en: 'Tutorial' } }), 'Tutoriel');
  assert.equal(translator('fr').graph({ key: 'create', name: { en: 'Create' } }), 'Create');
});
