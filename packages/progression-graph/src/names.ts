/** Mod names beside the map: how much room they take, how big they are and where they sit, in screen pixels. */

export interface NameRow {
  /** Top and bottom of the row on screen. */
  top: number;
  bottom: number;
  /** Height of the name as drawn. */
  height: number;
}

const MIN_SIZE = 15;
const MAX_SIZE = 28;

/** Width kept free of milestones on the left of the map. */
export function nameColumn(viewWidth: number): number {
  if (viewWidth >= 1000) return 232;
  if (viewWidth >= 640) return 160;
  return 88;
}

/** Bigger on a tall row, never too small to read however far out the map is zoomed. */
export function nameSize(rowHeight: number, viewWidth: number): number {
  const max = viewWidth >= 1000 ? MAX_SIZE : viewWidth >= 640 ? 18 : 12.5;
  return Math.max(Math.min(MIN_SIZE, max), Math.min(max, rowHeight * 0.42));
}

/**
 * Centre of each name, or null for a row out of view. A name is centred on the part of its row in view, stays
 * inside a row taller than itself, and is pushed off its neighbours when rows are shorter than the names.
 */
export function placeNames(rows: NameRow[], area: { top: number; bottom: number }): (number | null)[] {
  const centres = rows.map((r): number | null => {
    const top = Math.max(r.top, area.top), bottom = Math.min(r.bottom, area.bottom);
    if (bottom <= top) return null;
    const middle = (top + bottom) / 2;
    const half = r.height / 2;
    if (r.bottom - r.top <= r.height) return (r.top + r.bottom) / 2;
    return Math.min(Math.max(middle, r.top + half), r.bottom - half);
  });
  const shown = rows.map((_, i) => i).filter((i) => centres[i] !== null);
  if (shown.length === 0) return centres;
  const half = (i: number) => rows[i].height / 2;
  const last = shown[shown.length - 1];
  let limit = Math.max(area.bottom, centres[last]! + half(last));
  let edge = -Infinity;
  for (const i of shown) {
    centres[i] = Math.max(centres[i]!, edge + half(i));
    edge = centres[i]! + half(i);
  }
  for (const i of shown.reverse()) {
    centres[i] = Math.min(centres[i]!, limit - half(i));
    limit = centres[i]! - half(i);
  }
  return centres;
}
