import assert from 'node:assert/strict';
import { test, type TestContext } from 'node:test';
import { Rotator } from '../rotator.ts';

function clock(t: TestContext) {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  return (ms: number) => {
    for (let step = 0; step < ms; step += 100) t.mock.timers.tick(100);
  };
}

function rotator(options: { count?: number; autoplay?: boolean } = {}) {
  const shown: number[] = [];
  const instance = new Rotator({ count: options.count ?? 4, interval: 3500, autoplay: options.autoplay, onShow: (i) => shown.push(i) });
  return { instance, shown };
}

test('it moves on every 3.5 s and loops back to the first item forever', (t) => {
  const tick = clock(t);
  const { shown } = rotator();

  tick(3500 * 9);

  assert.deepEqual(shown, [1, 2, 3, 0, 1, 2, 3, 0, 1]);
});

test('it holds while any pause reason remains', (t) => {
  const tick = clock(t);
  const { instance, shown } = rotator();
  instance.pause('hover');
  instance.pause('focus');

  instance.resume('hover');
  tick(10_000);

  assert.deepEqual(shown, []);
});

test('it starts again with a full wait after the last pause ends', (t) => {
  const tick = clock(t);
  const { instance, shown } = rotator();
  tick(3000);
  instance.pause('hidden');
  instance.resume('hidden');

  tick(3000);

  assert.deepEqual(shown, []);
  tick(500);
  assert.deepEqual(shown, [1]);
});

test('a manual step restarts the wait', (t) => {
  const tick = clock(t);
  const { instance, shown } = rotator();
  tick(3000);

  instance.show(instance.current - 1);
  tick(3000);

  assert.deepEqual(shown, [3]);
});

test('it never moves on its own without autoplay (reduced motion)', (t) => {
  const tick = clock(t);
  const { instance, shown } = rotator({ autoplay: false });

  tick(60_000);

  assert.deepEqual(shown, []);
  assert.equal(instance.running, false);
});
