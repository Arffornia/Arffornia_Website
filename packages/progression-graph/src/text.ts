import type { Text } from './types.ts';

/**
 * A milestone's description without the item ids the published model still carries: the closing "Unlocks a:b, c:d."
 * repeats the panel's own list, and any other id reads as the item's name.
 */
export function readableDescription(text: string, nameOf: (item: string) => string): string {
  return text
    .replace(/\s*Unlocks [a-z0-9_.-]+:[a-z0-9_./-]*[a-z0-9_](?:, [a-z0-9_.-]+:[a-z0-9_./-]*[a-z0-9_])*\.?\s*$/, '')
    .replace(/\b[a-z][a-z0-9_.-]*:[a-z][a-z0-9_./-]*[a-z0-9_]/g, (item) => nameOf(item));
}

/** "Stage 1", followed by the stage's name when it has one of its own. */
export function stageHeading(label: string, number: number, name: Text, shownName: string): string {
  return shownName === '' || name.en === `Stage ${number}` ? label : `${label} · ${shownName}`;
}
