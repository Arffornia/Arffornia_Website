import type { Point } from './types.ts';

export interface Rect {
  left: number;
  top: number;
  right: number;
  bottom: number;
}

export type Edge = 'top' | 'right' | 'bottom' | 'left';

export interface Beacon {
  x: number;
  y: number;
  /** Direction from the marker to the milestone, in degrees: 0 points right, 90 down. */
  angle: number;
  edge: Edge;
}

export function contains(area: Rect, p: Point): boolean {
  return p.x >= area.left && p.x <= area.right && p.y >= area.top && p.y <= area.bottom;
}

// An area too small for the marker collapses to its centre line rather than pushing the marker out of it.
export function edgeBeacon(point: Point, area: Rect, size: { w: number; h: number }, margin: number): Beacon | null {
  if (contains(area, point)) return null;
  const cx = (area.left + area.right) / 2;
  const cy = (area.top + area.bottom) / 2;
  const reachX = Math.max(0, (area.right - area.left) / 2 - margin - size.w / 2);
  const reachY = Math.max(0, (area.bottom - area.top) / 2 - margin - size.h / 2);
  const dx = point.x - cx;
  const dy = point.y - cy;
  const tx = dx === 0 ? Infinity : reachX / Math.abs(dx);
  const ty = dy === 0 ? Infinity : reachY / Math.abs(dy);
  const t = Math.min(tx, ty);
  const edge: Edge = tx <= ty ? (dx > 0 ? 'right' : 'left') : dy > 0 ? 'bottom' : 'top';
  return { x: cx + dx * t, y: cy + dy * t, angle: (Math.atan2(dy, dx) * 180) / Math.PI, edge };
}

export function spread(beacons: (Beacon & { w: number; h: number })[], area: Rect, gap: number): void {
  for (let i = 1; i < beacons.length; i++) {
    const b = beacons[i];
    for (const a of beacons.slice(0, i)) {
      const overlapX = Math.abs(a.x - b.x) < (a.w + b.w) / 2 + gap;
      const overlapY = Math.abs(a.y - b.y) < (a.h + b.h) / 2 + gap;
      if (!overlapX || !overlapY) continue;
      if (b.edge === 'left' || b.edge === 'right') {
        const down = a.y + (a.h + b.h) / 2 + gap;
        b.y = down + b.h / 2 <= area.bottom ? down : a.y - (a.h + b.h) / 2 - gap;
      } else {
        const right = a.x + (a.w + b.w) / 2 + gap;
        b.x = right + b.w / 2 <= area.right ? right : a.x - (a.w + b.w) / 2 - gap;
      }
    }
  }
}
