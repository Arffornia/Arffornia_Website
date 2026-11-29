// Pure parts of the home scroll reveals (resources/js/home-motion.ts), kept apart so they can be unit tested.

// A wheel notch is an instant 100-120 px jump, so speed is judged over a short window, not per event:
// reading with a wheel stays near one screen per second, a held wheel or a trackpad fling goes well past three.
export const FAST_WINDOW_MS = 250;
export const FAST_SCREENS_PER_SECOND = 3;
export const JUMP_SCREENS = 1.2;

export interface ScrollSpeed {
  /** Records a scroll position and tells whether the reader is now moving too fast to watch reveals. */
  sample(time: number, y: number, viewportHeight: number): boolean;
  reset(y: number): void;
}

export function createScrollSpeed(): ScrollSpeed {
  let samples: { time: number; y: number }[] = [];
  let lastY = 0;
  return {
    sample(time, y, viewportHeight) {
      const jump = Math.abs(y - lastY) > viewportHeight * JUMP_SCREENS;
      lastY = y;
      samples.push({ time, y });
      samples = samples.filter((s) => s.time >= time - FAST_WINDOW_MS);
      const travelled = Math.abs(y - samples[0].y);
      return jump || travelled > (viewportHeight * FAST_SCREENS_PER_SECOND * FAST_WINDOW_MS) / 1000;
    },
    reset(y) {
      samples = [];
      lastY = y;
    },
  };
}

/** Delay of the n-th element revealed together in one section: tighter steps for long rows, within the budget. */
export function staggerDelay(index: number, count: number, step: number, maxStagger: number, budget: number, span: number): number {
  const fitted = Math.min(step, maxStagger / Math.max(1, count - 1));
  return Math.round(Math.max(0, Math.min(index * fitted, budget - span)));
}

export interface Count {
  target: number;
  format: (n: number) => string;
}

/** A stat value that can count up: an integer above 1, written the way the locale formats it. */
export function parseCount(text: string, locale: string): Count | null {
  const trimmed = text.trim();
  const target = Number(trimmed.replace(/[\s  .,']/g, ''));
  if (!Number.isInteger(target) || target <= 1) return null;
  const formatter = new Intl.NumberFormat(locale);
  if (formatter.format(target) === trimmed) return { target, format: (n) => formatter.format(n) };
  if (String(target) === trimmed) return { target, format: (n) => String(n) };
  return null;
}
