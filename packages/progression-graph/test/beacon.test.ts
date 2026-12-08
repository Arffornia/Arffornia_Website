import { test } from 'node:test';
import assert from 'node:assert/strict';
import { edgeBeacon, spread } from '../src/beacon.ts';

const area = { left: 0, top: 30, right: 800, bottom: 430 };
const size = { w: 100, h: 40 };

test('a point inside the area needs no beacon', () => {
  assert.equal(edgeBeacon({ x: 400, y: 200 }, area, size, 12), null);
});

test('a point on the border counts as inside', () => {
  assert.equal(edgeBeacon({ x: 800, y: 430 }, area, size, 12), null);
});

test('a point straight to the right pins the beacon on the right edge, pointing right', () => {
  const beacon = edgeBeacon({ x: 5000, y: 230 }, area, size, 12)!;

  assert.deepEqual(beacon, { x: 800 - 12 - 50, y: 230, angle: 0, edge: 'right' });
});

test('a point straight above pins the beacon under the top edge, pointing up', () => {
  const beacon = edgeBeacon({ x: 400, y: -900 }, area, size, 12)!;

  assert.deepEqual(beacon, { x: 400, y: 30 + 12 + 20, angle: -90, edge: 'top' });
});

test('a point to the left and below points down-left and stays inside the margins', () => {
  const beacon = edgeBeacon({ x: -600, y: 1230 }, area, size, 12)!;

  assert.ok(beacon.angle > 90 && beacon.angle < 180);
  assert.ok(beacon.x >= area.left + 12 + size.w / 2 - 1e-9);
  assert.ok(beacon.y <= area.bottom - 12 - size.h / 2 + 1e-9);
});

test('the beacon sits on the line from the centre of the area to the point', () => {
  const point = { x: 1700, y: -300 };

  const beacon = edgeBeacon(point, area, size, 12)!;

  const cross = (beacon.x - 400) * (point.y - 230) - (beacon.y - 230) * (point.x - 400);
  assert.ok(Math.abs(cross) < 1e-6);
});

test('a point beyond a corner clamps to the edge it reaches first', () => {
  const beacon = edgeBeacon({ x: 4000, y: 4000 }, area, size, 12)!;

  assert.equal(beacon.edge, 'bottom');
  assert.equal(beacon.y, 430 - 12 - 20);
  assert.ok(beacon.x <= 800 - 12 - 50);
});

test('an area smaller than the beacon keeps it at the centre', () => {
  const tiny = { left: 0, top: 0, right: 60, bottom: 20 };

  const beacon = edgeBeacon({ x: 500, y: 10 }, tiny, size, 12)!;

  assert.deepEqual({ x: beacon.x, y: beacon.y }, { x: 30, y: 10 });
});

test('a second beacon in the same direction moves along the edge instead of covering the first', () => {
  const a = { ...edgeBeacon({ x: 5000, y: 230 }, area, size, 12)!, ...size };
  const b = { ...edgeBeacon({ x: 5000, y: 240 }, area, size, 12)!, ...size };

  spread([a, b], area, 6);

  assert.ok(Math.abs(b.y - a.y) >= size.h + 6);
});

test('a second beacon near the bottom moves up rather than out of the area', () => {
  const a = { x: 738, y: 390, angle: 30, edge: 'right' as const, ...size };
  const b = { x: 738, y: 395, angle: 31, edge: 'right' as const, ...size };

  spread([a, b], area, 6);

  assert.ok(b.y + size.h / 2 <= area.bottom);
  assert.ok(Math.abs(b.y - a.y) >= size.h + 6);
});
