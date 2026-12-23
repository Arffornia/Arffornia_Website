/**
 * A milestone's description without the item ids the published model still carries: the closing "Unlocks a:b, c:d."
 * repeats the panel's own list, and any other id reads as the item's name.
 */
export function readableDescription(text: string, nameOf: (item: string) => string): string {
  return text
    .replace(/\s*Unlocks [a-z0-9_.-]+:[a-z0-9_./-]*[a-z0-9_](?:, [a-z0-9_.-]+:[a-z0-9_./-]*[a-z0-9_])*\.?\s*$/, '')
    .replace(/\b[a-z][a-z0-9_.-]*:[a-z][a-z0-9_./-]*[a-z0-9_]/g, (item) => nameOf(item));
}

/** The stage's own name, or nothing when it only repeats its number. */
export function stageName(label: string, number: number, shownName: string): string {
  return shownName === label || shownName === `Stage ${number}` ? '' : shownName;
}

/** "Stage 1", followed by the stage's name when it has one of its own. */
export function stageHeading(label: string, number: number, shownName: string): string {
  const name = stageName(label, number, shownName);
  return name === '' ? label : `${label} · ${name}`;
}
